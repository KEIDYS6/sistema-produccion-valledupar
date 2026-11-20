<?php

require_once __DIR__ . '/../../../../includes/auth.php';
exigirAutenticacion();

require_once __DIR__ . '/../../../../config/database.php';

// Verificar que el formulario se haya enviado correctamente
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php');
    exit;
}

// Validar token de seguridad CSRF
$tokenSesion = $_SESSION['csrf_token'] ?? '';
$tokenFormulario = $_POST['csrf_token'] ?? '';

if (
    !is_string($tokenSesion) ||
    !is_string($tokenFormulario) ||
    $tokenSesion === '' ||
    !hash_equals($tokenSesion, $tokenFormulario)
) {
    http_response_code(403);
    exit('Solicitud no válida. Actualiza la página e inténtalo nuevamente.');
}

// Recibir datos del formulario
$idOrden = filter_var($_POST['id_orden'] ?? '', FILTER_VALIDATE_INT);

$nombreActividad = trim($_POST['nombre_actividad'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');

$fechaInicio = trim($_POST['fecha_inicio_prevista'] ?? '');
$fechaFin = trim($_POST['fecha_fin_prevista'] ?? '');

$prioridad = trim($_POST['prioridad'] ?? 'Media');

// Validar los datos obligatorios
if (!$idOrden || $nombreActividad === '' || strlen($nombreActividad) > 150) {
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?error=campos');
    exit;
}

// Validar prioridad
if (!in_array($prioridad, ['Baja', 'Media', 'Alta'], true)) {
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?error=prioridad');
    exit;
}

// Validar formato de fechas
function fechaPlanificacionValida($fecha) {
    if ($fecha === '') {
        return true;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        return false;
    }

    $partes = explode('-', $fecha);

    return checkdate((int)$partes[1], (int)$partes[2], (int)$partes[0]);
}

if (
    !fechaPlanificacionValida($fechaInicio) ||
    !fechaPlanificacionValida($fechaFin)
) {
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?error=fechas');
    exit;
}

// Comprobar que la fecha de inicio no sea posterior a la finalización
if ($fechaInicio !== '' && $fechaFin !== '' && $fechaInicio > $fechaFin) {
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?error=fechas');
    exit;
}

try {

    // Verificar que la orden exista y esté disponible
    $consultaOrden = $conexion->prepare("
        SELECT id_orden
        FROM ordenes_produccion
        WHERE id_orden = :id_orden
        AND estado IN ('Pendiente', 'En proceso')
    ");

    $consultaOrden->execute([
        ':id_orden' => $idOrden
    ]);

    if (!$consultaOrden->fetch()) {
        header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?error=orden');
        exit;
    }

    // Guardar la actividad
    $consulta = $conexion->prepare("
        INSERT INTO actividades_produccion (
            id_orden,
            nombre_actividad,
            descripcion,
            fecha_inicio_prevista,
            fecha_fin_prevista,
            estado,
            prioridad
        ) VALUES (
            :id_orden,
            :nombre_actividad,
            :descripcion,
            :fecha_inicio,
            :fecha_fin,
            'Pendiente',
            :prioridad
        )
    ");

    $consulta->execute([
        ':id_orden' => $idOrden,
        ':nombre_actividad' => $nombreActividad,
        ':descripcion' => $descripcion !== '' ? $descripcion : null,
        ':fecha_inicio' => $fechaInicio !== '' ? $fechaInicio : null,
        ':fecha_fin' => $fechaFin !== '' ? $fechaFin : null,
        ':prioridad' => $prioridad
    ]);

    // Sincronizar el estado general de la orden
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

if ($total > 0 && $finalizadas === $total) {
    $nuevoEstadoOrden = 'Finalizada';
} elseif ($enProceso > 0 || $finalizadas > 0) {
    $nuevoEstadoOrden = 'En proceso';
} else {
    $nuevoEstadoOrden = 'Pendiente';
}

// Actualizar estado de la orden
$actualizarOrden = $conexion->prepare("
    UPDATE ordenes_produccion
    SET estado = :estado
    WHERE id_orden = :id_orden
    AND estado <> 'Cancelada'
");

$actualizarOrden->execute([
    ':estado' => $nuevoEstadoOrden,
    ':id_orden' => $idOrden
]);

    // Regresar al módulo con confirmación
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?guardado=1');
    exit;

} catch (PDOException $e) {

    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php?error=general');
    exit;
}