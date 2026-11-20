<?php

require_once __DIR__ . '/../../../../includes/auth.php';
exigirAutenticacion();

require_once __DIR__ . '/../../../../config/database.php';

// Verificar que la solicitud sea POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método no permitido.');
}

// Verificar token de seguridad CSRF
if (
    !isset($_SESSION['csrf_token']) ||
    !isset($_POST['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
) {
    http_response_code(403);
    exit('Solicitud no válida. Actualiza la página e inténtalo nuevamente.');
}

// Datos de navegación
$pagina = max(1, (int)($_POST['pagina'] ?? 1));
$buscarOrden = trim($_POST['buscar_orden'] ?? '');

// Datos recibidos
$idActividad = filter_var(
    $_POST['id_actividad'] ?? '',
    FILTER_VALIDATE_INT
);

$estadoNuevo = trim($_POST['estado_nuevo'] ?? '');

$idUsuario = filter_var(
    $_SESSION['id_usuario'] ?? '',
    FILTER_VALIDATE_INT
);

// Obtener observación
$novedadRecibida = $_POST['novedad'] ?? '';

if (!is_string($novedadRecibida)) {
    volverPlanificacion('error', $pagina, $buscarOrden);
}

$novedad = trim($novedadRecibida);

// Validar longitud de observación
if (mb_strlen($novedad) > 2000) {
    volverPlanificacion('error', $pagina, $buscarOrden);
}

function volverPlanificacion($resultado, $pagina, $buscarOrden)
{
    // Si el cambio se realizó desde Estado de producción
    if (($_POST['origen'] ?? '') === 'estado-produccion') {

        $parametros = [
            'pagina' => $pagina,
            'resultado' => $resultado
        ];

        $idOrden = filter_var(
            $_POST['id_orden'] ?? '',
            FILTER_VALIDATE_INT
        );

        if ($idOrden) {
            $parametros['id_orden'] = $idOrden;
        }

        if ($buscarOrden !== '') {
            $parametros['buscar'] = $buscarOrden;
        }

        $filtroEstado = trim($_POST['filtro_estado'] ?? '');

        if (in_array($filtroEstado, [
            'Pendiente',
            'En proceso',
            'Finalizada',
            'Cancelada'
        ], true)) {
            $parametros['estado'] = $filtroEstado;
        }

        $destino = '/sistema_produccion/ProduControl/css/ProduControl/html/estado-produccion.php?';

    } else {

        // Si el cambio se realizó desde Planificación
        $parametros = [
            'pagina' => $pagina,
            'resultado' => $resultado
        ];

        if ($buscarOrden !== '') {
            $parametros['buscar_orden'] = $buscarOrden;
        }

        $destino = '/sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?';
    }

    header('Location: ' . $destino . http_build_query($parametros));
    exit;
}

// Estados permitidos
$estadosPermitidos = [
    'Pendiente',
    'En proceso',
    'Finalizada',
    'Cancelada'
];

// Validaciones
if (!$idActividad || !$idUsuario || !in_array($estadoNuevo, $estadosPermitidos, true)) {
    volverPlanificacion('error', $pagina, $buscarOrden);
}

try {

    $conexion->beginTransaction();

    // Obtener la orden asociada a la actividad
$consultaIdOrden = $conexion->prepare("
    SELECT id_orden
    FROM actividades_produccion
    WHERE id_actividad = :id_actividad
");

$consultaIdOrden->execute([
    ':id_actividad' => $idActividad
]);

$idOrdenAsociada = $consultaIdOrden->fetchColumn();

if (!$idOrdenAsociada) {
    $conexion->rollBack();
    volverPlanificacion('no_encontrada', $pagina, $buscarOrden);
}

$idOrden = (int)$idOrdenAsociada;


// Bloquear y consultar la orden
$consultaOrdenBloqueada = $conexion->prepare("
    SELECT estado
    FROM ordenes_produccion
    WHERE id_orden = :id_orden
    FOR UPDATE
");

$consultaOrdenBloqueada->execute([
    ':id_orden' => $idOrden
]);

$ordenBloqueada = $consultaOrdenBloqueada->fetch(PDO::FETCH_ASSOC);

if (!$ordenBloqueada) {
    $conexion->rollBack();
    volverPlanificacion('no_encontrada', $pagina, $buscarOrden);
}


// Impedir modificaciones de órdenes canceladas
if ($ordenBloqueada['estado'] === 'Cancelada') {

    $conexion->rollBack();

    volverPlanificacion(
        'orden_cancelada',
        $pagina,
        $buscarOrden
    );
}


// Consultar y bloquear la actividad
$consulta = $conexion->prepare("
    SELECT id_orden, estado
    FROM actividades_produccion
    WHERE id_actividad = :id_actividad
      AND id_orden = :id_orden
    FOR UPDATE
");

$consulta->execute([
    ':id_actividad' => $idActividad,
    ':id_orden' => $idOrden
]);

$actividad = $consulta->fetch(PDO::FETCH_ASSOC);

if (!$actividad) {
    $conexion->rollBack();
    volverPlanificacion('no_encontrada', $pagina, $buscarOrden);
}

$estadoAnterior = $actividad['estado'];

   // Evitar registros vacíos cuando no cambia el estado
if ($estadoAnterior === $estadoNuevo && $novedad === '') {
    $conexion->commit();
    volverPlanificacion('sin_cambios', $pagina, $buscarOrden);
}

    // Actualizar estado de la actividad
    $actualizar = $conexion->prepare("
        UPDATE actividades_produccion
        SET estado = :estado
        WHERE id_actividad = :id_actividad
    ");

    $actualizar->execute([
        ':estado' => $estadoNuevo,
        ':id_actividad' => $idActividad
    ]);

    // Sincronizar automáticamente el estado de la orden
$idOrden = (int)$actividad['id_orden'];

// Consultar el estado actual de la orden
$consultaEstadoOrden = $conexion->prepare("
    SELECT estado
    FROM ordenes_produccion
    WHERE id_orden = :id_orden
    FOR UPDATE
");

$consultaEstadoOrden->execute([
    ':id_orden' => $idOrden
]);

$ordenActual = $consultaEstadoOrden->fetch(PDO::FETCH_ASSOC);

// No modificar una orden cancelada por el administrador
if ($ordenActual && $ordenActual['estado'] !== 'Cancelada') {

    // Contar las actividades según su estado
    $consultaResumen = $conexion->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN estado = 'Finalizada' THEN 1 ELSE 0 END) AS finalizadas,
            SUM(CASE WHEN estado = 'En proceso' THEN 1 ELSE 0 END) AS en_proceso
        FROM actividades_produccion
        WHERE id_orden = :id_orden
    ");

    $consultaResumen->execute([
        ':id_orden' => $idOrden
    ]);

    $resumen = $consultaResumen->fetch(PDO::FETCH_ASSOC);

    $total = (int)$resumen['total'];
    $finalizadas = (int)$resumen['finalizadas'];
    $enProceso = (int)$resumen['en_proceso'];

    // Determinar el nuevo estado general
    if ($total > 0 && $finalizadas === $total) {
        $nuevoEstadoOrden = 'Finalizada';

    } elseif ($enProceso > 0 || $finalizadas > 0) {
        $nuevoEstadoOrden = 'En proceso';

    } else {
        $nuevoEstadoOrden = 'Pendiente';
    }

    // Actualizar la orden
    $actualizarOrden = $conexion->prepare("
        UPDATE ordenes_produccion
        SET estado = :estado
        WHERE id_orden = :id_orden
    ");

    $actualizarOrden->execute([
        ':estado' => $nuevoEstadoOrden,
        ':id_orden' => $idOrden
    ]);
}

    // Registrar el cambio en el historial
$historial = $conexion->prepare("
    INSERT INTO registros_seguimiento (
        id_actividad,
        id_usuario,
        estado_anterior,
        estado_nuevo,
        novedad
    ) VALUES (
        :id_actividad,
        :id_usuario,
        :estado_anterior,
        :estado_nuevo,
        :novedad
    )
");

$historial->execute([
    ':id_actividad' => $idActividad,
    ':id_usuario' => $idUsuario,
    ':estado_anterior' => $estadoAnterior,
    ':estado_nuevo' => $estadoNuevo,
    ':novedad' => $novedad !== '' ? $novedad : null
]);

    $conexion->commit();

    volverPlanificacion('actualizado', $pagina, $buscarOrden);

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    volverPlanificacion('error', $pagina, $buscarOrden);
}