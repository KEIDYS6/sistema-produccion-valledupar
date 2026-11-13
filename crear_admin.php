
<?php

require_once __DIR__ . '/config/database.php';

session_start();

$mensaje = '';

$consulta = $conexion->query("SELECT COUNT(*) FROM usuarios");
$hayUsuarios = (int) $consulta->fetchColumn() > 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$hayUsuarios) {

    $nombre = trim($_POST['nombre'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $mensaje = 'Ingresa un nombre y correo válidos.';
    } elseif (strlen($password) < 10) {
        $mensaje = 'La contraseña debe tener al menos 10 caracteres.';
    } else {

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $insertar = $conexion->prepare(
            "INSERT INTO usuarios
            (nombre_completo, correo, password_hash, rol, estado)
            VALUES (:nombre, :correo, :password, 'Administrador', 'Activo')"
        );

        try {
            $insertar->execute([
                'nombre' => $nombre,
                'correo' => $correo,
                'password' => $passwordHash
            ]);

            $mensaje = 'Administrador creado correctamente. Ya puedes iniciar sesión.';

        } catch (PDOException $e) {
            $mensaje = 'No se pudo crear el administrador. Verifica los datos.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Crear administrador</title>
</head>
<body>

<h1>Crear primer administrador</h1>

<?php if ($hayUsuarios): ?>

    <p>Ya existen usuarios registrados. No es posible crear otro administrador desde esta página.</p>

<?php else: ?>

    <?php if ($mensaje !== ''): ?>
        <p><?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif; ?>

    <form method="POST">

        <label>Nombre completo</label><br>
        <input type="text" name="nombre" required><br><br>

        <label>Correo electrónico</label><br>
        <input type="email" name="correo" required><br><br>

        <label>Contraseña (mínimo 10 caracteres)</label><br>
        <input type="password" name="password" minlength="10" required><br><br>

        <button type="submit">Crear administrador</button>

    </form>

<?php endif; ?>

</body>
</html>
