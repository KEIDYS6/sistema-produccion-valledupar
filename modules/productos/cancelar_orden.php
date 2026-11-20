<?php

require_once __DIR__ . '/../../includes/auth.php';
exigirRol(['Administrador']);

require_once __DIR__ . '/../../config/database.php';

$rutaOrdenes = '/sistema_produccion/ProduControl/css/ProduControl/html/ordenes.php';

// Verificar que la solicitud sea POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $rutaOrdenes);
    exit;
}

// Validar token CSRF
$tokenSesion = $_SESSION['csrf_token'] ?? '';
$tokenFormulario = $_POST['csrf_token'] ?? '';

if (
    !is_string($tokenSesion) ||
    !is_string($tokenFormulario) ||
    $tokenSesion === '' ||
    !hash_equals($tokenSesion, $tokenFormulario)
) {
    header('Location: ' . $rutaOrdenes . '?error=solicitud');
    exit;
}

// Recibir datos
$idOrden = filter_var(
    $_POST['id_orden'] ?? '',
    FILTER_VALIDATE_INT
);

$motivo = $_POST['motivo_cancelacion'] ?? '';

if (!is_string($motivo)) {
    header('Location: ' . $rutaOrdenes . '?error=campos');
    exit;
}

$motivo = trim($motivo);

// Validar identificador y motivo
if (!$idOrden || $idOrden <= 0 || $motivo === '') {
    header('Location: ' . $rutaOrdenes . '?error=campos');
    exit;
}

if (mb_strlen($motivo) > 2000) {
    header('Location: ' . $rutaOrdenes . '?error=motivo_largo');
    exit;
}

$idUsuario = (int)$_SESSION['id_usuario'];

try {

    $conexion->beginTransaction();

    // Consultar y bloquear la orden
    $consultaOrden = $conexion->prepare("
        SELECT id_orden, codigo_orden, estado
        FROM ordenes_produccion
        WHERE id_orden = :id_orden
        FOR UPDATE
    ");

    $consultaOrden->execute([
        ':id_orden' => $idOrden
    ]);

    $orden = $consultaOrden->fetch(PDO::FETCH_ASSOC);

    if (!$orden) {
        $conexion->rollBack();

        header('Location: ' . $rutaOrdenes . '?error=no_encontrado');
        exit;
    }

    // Solo permitir cancelar órdenes pendientes o en proceso
    if (!in_array($orden['estado'], ['Pendiente', 'En proceso'], true)) {

        $conexion->rollBack();

        header('Location: ' . $rutaOrdenes . '?error=estado_cancelacion');
        exit;
    }

    // Consultar actividades que deben cancelarse
    $consultaActividades = $conexion->prepare("
        SELECT id_actividad, estado
        FROM actividades_produccion
        WHERE id_orden = :id_orden
        AND estado IN ('Pendiente', 'En proceso')
        FOR UPDATE
    ");

    $consultaActividades->execute([
        ':id_orden' => $idOrden
    ]);

    $actividades = $consultaActividades->fetchAll(PDO::FETCH_ASSOC);

    // Cambiar estado de la orden y guardar sus datos de cancelación
    $actualizarOrden = $conexion->prepare("
        UPDATE ordenes_produccion
        SET
            estado = 'Cancelada',
            motivo_cancelacion = :motivo,
            id_usuario_cancelacion = :id_usuario,
            fecha_cancelacion = NOW()
        WHERE id_orden = :id_orden
    ");

    $actualizarOrden->execute([
        ':motivo' => $motivo,
        ':id_usuario' => $idUsuario,
        ':id_orden' => $idOrden
    ]);

    // Preparar actualización e historial de actividades
    $actualizarActividad = $conexion->prepare("
        UPDATE actividades_produccion
        SET estado = 'Cancelada'
        WHERE id_actividad = :id_actividad
    ");

    $registrarHistorial = $conexion->prepare("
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
            'Cancelada',
            :novedad
        )
    ");

    // Cancelar las actividades pendientes o en proceso
    foreach ($actividades as $actividad) {

        $actualizarActividad->execute([
            ':id_actividad' => $actividad['id_actividad']
        ]);

        $registrarHistorial->execute([
            ':id_actividad' => $actividad['id_actividad'],
            ':id_usuario' => $idUsuario,
            ':estado_anterior' => $actividad['estado'],
            ':novedad' => 'Cancelación de la orden '
                . $orden['codigo_orden']
                . '. Motivo: '
                . $motivo
        ]);
    }

    // Confirmar todas las operaciones
    $conexion->commit();

    header('Location: ' . $rutaOrdenes . '?cancelada=1');
    exit;

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    error_log($e->getMessage());

    header('Location: ' . $rutaOrdenes . '?error=general');
    exit;
}