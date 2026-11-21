<?php

require_once __DIR__ . '/../../includes/auth.php';

// Solo el Administrador puede registrar productos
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

// Recibir y validar datos
$nombre = is_string($_POST['nombre'] ?? null)
    ? trim($_POST['nombre'])
    : '';

$descripcion = is_string($_POST['descripcion'] ?? null)
    ? trim($_POST['descripcion'])
    : '';

$unidad = is_string($_POST['unidad_medida'] ?? null)
    ? trim($_POST['unidad_medida'])
    : '';

if ($nombre === '') {
    header('Location: ' . $rutaProductos . '?error=campos');
    exit;
}

if (
    mb_strlen($nombre) > 120 ||
    mb_strlen($unidad) > 30
) {
    header('Location: ' . $rutaProductos . '?error=datos');
    exit;
}

try {

    require_once __DIR__ . '/../../config/database.php';

    // Obtener el último consecutivo utilizado
    $sqlCodigo = "
        SELECT MAX(CAST(SUBSTRING(codigo_producto, 6) AS UNSIGNED))
        FROM productos
        WHERE codigo_producto REGEXP '^PROD-[0-9]+$'
    ";

    $consultaCodigo = $conexion->query($sqlCodigo);
    $ultimoNumero = (int)$consultaCodigo->fetchColumn();

    // Generar automáticamente el siguiente código
    $codigo = 'PROD-' . str_pad(
        $ultimoNumero + 1,
        3,
        '0',
        STR_PAD_LEFT
    );

    // Registrar producto
    $sql = "INSERT INTO productos
            (codigo_producto, nombre, descripcion, unidad_medida)
            VALUES (:codigo, :nombre, :descripcion, :unidad)";

    $consulta = $conexion->prepare($sql);

    $consulta->execute([
        ':codigo' => $codigo,
        ':nombre' => $nombre,
        ':descripcion' => $descripcion !== '' ? $descripcion : null,
        ':unidad' => $unidad !== '' ? $unidad : null
    ]);

    header('Location: ' . $rutaProductos . '?guardado=1');
    exit;

} catch (PDOException $e) {

    if ($e->getCode() === '23000') {
        header('Location: ' . $rutaProductos . '?error=duplicado');
        exit;
    }

    header('Location: ' . $rutaProductos . '?error=general');
    exit;
}


