
<?php

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

$error = '';

if (usuarioAutenticado()) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['token_csrf'])) {
    $_SESSION['token_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';
    $token = $_POST['token_csrf'] ?? '';

    if (!hash_equals($_SESSION['token_csrf'], $token)) {
        $error = 'Solicitud no válida. Intenta nuevamente.';
    } else {
        $consulta = $conexion->prepare(
            "SELECT id_usuario, nombre_completo, correo,
                    password_hash, rol, estado
             FROM usuarios
             WHERE correo = :correo
             LIMIT 1"
        );

        $consulta->execute(['correo' => $correo]);
        $usuario = $consulta->fetch();

        if (
            $usuario &&
            $usuario['estado'] === 'Activo' &&
            password_verify($password, $usuario['password_hash'])
        ) {
            session_regenerate_id(true);

            $_SESSION['id_usuario'] = $usuario['id_usuario'];
            $_SESSION['nombre_completo'] = $usuario['nombre_completo'];
            $_SESSION['correo'] = $usuario['correo'];
            $_SESSION['rol'] = $usuario['rol'];

            header('Location: index.php');
            exit;
        } else {
            $error = 'Correo o contraseña incorrectos.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar sesión | Sistema de Producción</title>
</head>
<body>

    <h1>Sistema de Producción</h1>
    <h2>Iniciar sesión</h2>

    <?php if ($error !== ''): ?>
        <p style="color: red;">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="login.php">

        <input
            type="hidden"
            name="token_csrf"
            value="<?= htmlspecialchars($_SESSION['token_csrf'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <label for="correo">Correo electrónico</label>
        <br>
        <input
            type="email"
            id="correo"
            name="correo"
            required
        >

        <br><br>

        <label for="password">Contraseña</label>
        <br>
        <input
            type="password"
            id="password"
            name="password"
            required
        >

        <br><br>

        <button type="submit">Ingresar</button>

    </form>

</body>
</html>
