<?php

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';

// Solo el administrador puede realizar esta operación
exigirRol(['Administrador']);

$rutaProductos = '/sistema_produccion/ProduControl/css/ProduControl/html/productos.php';

// Validar que la solicitud sea POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $rutaProductos);
    exit;
}

// Validar token de seguridad
$tokenSesion = $_SESSION['csrf_token'] ?? '';
$tokenFormulario = $_POST['csrf_token'] ?? '';

if (
    !is_string($tokenSesion) ||
    !is_string($tokenFormulario) ||
    $tokenSesion === '' ||
    !hash_equals($tokenSesion, $tokenFormulario)
) {
    header('Location: ' . $rutaProductos . '?error=solicitud');
    exit;
}

// Validar identificador
$idProducto = filter_input(INPUT_POST, 'id_producto', FILTER_VALIDATE_INT);

if (!$idProducto || $idProducto <= 0) {
    header('Location: ' . $rutaProductos . '?error=id');
    exit;
}

try {

    $conexion->beginTransaction();

    // Consultar producto
    $consulta = $conexion->prepare(
        "SELECT id_producto FROM productos
         WHERE id_producto = :id FOR UPDATE"
    );

    $consulta->execute([':id' => $idProducto]);

    if (!$consulta->fetch()) {
        $conexion->rollBack();
        header('Location: ' . $rutaProductos . '?error=no_encontrado');
        exit;
    }

    // Comprobar órdenes asociadas
    $consultaOrdenes = $conexion->prepare(
        "SELECT COUNT(*) FROM ordenes_produccion
         WHERE id_producto = :id"
    );

    $consultaOrdenes->execute([':id' => $idProducto]);

    $totalOrdenes = (int)$consultaOrdenes->fetchColumn();

    if ($totalOrdenes > 0) {

        // Si tiene órdenes, conservarlo y desactivarlo
        $actualizar = $conexion->prepare(
            "UPDATE productos
             SET estado = 'Inactivo'
             WHERE id_producto = :id"
        );

        $actualizar->execute([':id' => $idProducto]);

        $conexion->commit();

        header('Location: ' . $rutaProductos . '?desactivado=1');
        exit;

    } else {

        // Si no tiene órdenes, eliminarlo definitivamente
        $eliminar = $conexion->prepare(
            "DELETE FROM productos
             WHERE id_producto = :id"
        );

        $eliminar->execute([':id' => $idProducto]);

        $conexion->commit();

        header('Location: ' . $rutaProductos . '?eliminado=1');
        exit;
    }

} catch (PDOException $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    header('Location: ' . $rutaProductos . '?error=general');
    exit;
}
