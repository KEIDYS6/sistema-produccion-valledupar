
<?php
require_once __DIR__ . '/../../../includes/auth.php';

// Solo el Administrador puede registrar órdenes
exigirRol(['Administrador']);

require_once __DIR__ . '/../../../config/database.php';

// Solo aceptar envíos POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/ordenes.php');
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
    header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/ordenes.php?error=solicitud');
    exit;
}
// Recibir los datos del formulario
$idProducto = filter_input(INPUT_POST, 'id_producto', FILTER_VALIDATE_INT);

$cantidad = filter_input(INPUT_POST, 'cantidad', FILTER_VALIDATE_INT);

$fechaInicio = $_POST['fecha_inicio_prevista'] ?? '';
$fechaFin = $_POST['fecha_fin_prevista'] ?? '';

$observaciones = trim($_POST['observaciones'] ?? '');

$direccion = '/sistema_produccion/ProduControl/css/ProduControl/html/ordenes.php';

// Validar campos obligatorios
if (
    !$idProducto ||
    $cantidad === false ||
    $cantidad === null ||
    !$fechaInicio ||
    !$fechaFin
) {
    header("Location: $direccion?error=campos");
    exit;
}

// Validar que la cantidad sea un entero mayor o igual a 1
if ($cantidad < 1) {
    header("Location: $direccion?error=cantidad");
    exit;
}

// Validar formato y existencia de las fechas
$inicioValido = DateTime::createFromFormat('!Y-m-d', $fechaInicio);
$finValido = DateTime::createFromFormat('!Y-m-d', $fechaFin);

if (
    !$inicioValido ||
    !$finValido ||
    $inicioValido->format('Y-m-d') !== $fechaInicio ||
    $finValido->format('Y-m-d') !== $fechaFin
) {
    header("Location: $direccion?error=fechas");
    exit;
}

// Validar que la fecha final no sea anterior a la inicial
if ($fechaFin < $fechaInicio) {
    header("Location: $direccion?error=fechas");
    exit;
}

try {
    // Verificar que el producto exista y esté activo
    $consultaProducto = $conexion->prepare("
        SELECT id_producto
        FROM productos
        WHERE id_producto = :id_producto
          AND estado = 'Activo'
    ");

    $consultaProducto->execute([
        ':id_producto' => $idProducto
    ]);

    if (!$consultaProducto->fetch()) {
        header("Location: $direccion?error=producto");
        exit;
    }

    // Generar el siguiente código de orden
    $consultaUltima = $conexion->query("
        SELECT MAX(id_orden) FROM ordenes_produccion
    ");

    $siguienteId = (int)$consultaUltima->fetchColumn() + 1;

    $codigoOrden = 'OP-' . str_pad(
        $siguienteId,
        3,
        '0',
        STR_PAD_LEFT
    );

    // Registrar la orden con estado inicial Pendiente
    $sql = "INSERT INTO ordenes_produccion (
                codigo_orden,
                id_producto,
                id_usuario_creacion,
                cantidad,
                fecha_inicio_prevista,
                fecha_fin_prevista,
                estado,
                observaciones
            ) VALUES (
                :codigo_orden,
                :id_producto,
                :id_usuario,
                :cantidad,
                :fecha_inicio,
                :fecha_fin,
                'Pendiente',
                :observaciones
            )";

    $consulta = $conexion->prepare($sql);

    $consulta->execute([
        ':codigo_orden' => $codigoOrden,
        ':id_producto' => $idProducto,
        ':id_usuario' => $_SESSION['id_usuario'],
        ':cantidad' => $cantidad,
        ':fecha_inicio' => $fechaInicio,
        ':fecha_fin' => $fechaFin,
        ':observaciones' => $observaciones !== '' ? $observaciones : null
    ]);

    header("Location: $direccion?guardado=1");
    exit;

} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        header("Location: $direccion?error=duplicado");
        exit;
    }

    error_log($e->getMessage());
    header("Location: $direccion?error=general");
    exit;
}


    error_log($e->getMessage());
    header("Location: $direccion?error=general");
    exit;
}
