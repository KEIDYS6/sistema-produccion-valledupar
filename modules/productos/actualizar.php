<?php

require_once __DIR__ . '/../../includes/auth.php';

// Solo el Administrador puede editar productos
exigirRol(['Administrador']);

$rutaProductos = '/sistema_produccion/ProduControl/css/ProduControl/html/productos.php';

// Validar método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $rutaProductos);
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
    header('Location: ' . $rutaProductos . '?error=solicitud');
    exit;
}

// Recibir datos
$id = filter_input(INPUT_POST, 'id_producto', FILTER_VALIDATE_INT);

$codigo = is_string($_POST['codigo_producto'] ?? null)
    ? trim($_POST['codigo_producto'])
    : '';

$nombre = is_string($_POST['nombre'] ?? null)
    ? trim($_POST['nombre'])
    : '';

$descripcion = is_string($_POST['descripcion'] ?? null)
    ? trim($_POST['descripcion'])
    : '';

$unidad = is_string($_POST['unidad_medida'] ?? null)
    ? trim($_POST['unidad_medida'])
    : '';

// Validar campos
if (!$id || $id <= 0 || $codigo === '' || $nombre === '') {
    header('Location: ' . $rutaProductos . '?error=campos');
    exit;
}

if (
    mb_strlen($codigo) > 30 ||
    mb_strlen($nombre) > 120 ||
    mb_strlen($unidad) > 30
) {
    header('Location: ' . $rutaProductos . '?error=datos');
    exit;
}

try {

    $sql = "UPDATE productos
            SET codigo_producto = :codigo,
                nombre = :nombre,
                descripcion = :descripcion,
                unidad_medida = :unidad
            WHERE id_producto = :id";

    $consulta = $conexion->prepare($sql);

    $consulta->execute([
        ':codigo' => $codigo,
        ':nombre' => $nombre,
        ':descripcion' => $descripcion !== '' ? $descripcion : null,
        ':unidad' => $unidad !== '' ? $unidad : null,
        ':id' => $id
    ]);

    header('Location: ' . $rutaProductos . '?actualizado=1');
    exit;

} catch (PDOException $e) {

    if ($e->getCode() === '23000') {
        header('Location: ' . $rutaProductos . '?error=duplicado');
        exit;
    }

    header('Location: ' . $rutaProductos . '?error=general');
    exit;
}