<?php

require_once __DIR__ . '/../../../../includes/auth.php';
require_once __DIR__ . '/../../../../config/database.php';

// Procesar inicio de sesión
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $correo = trim($_POST['correo'] ?? '');
    $contrasena = $_POST['contrasena'] ?? '';

    if ($correo === '' || $contrasena === '') {
        header('Location: login.php?error=campos');
        exit;
    }

    try {

        // Buscar usuario en MariaDB
        $consulta = $conexion->prepare("
            SELECT
                id_usuario,
                nombre_completo,
                correo,
                password_hash,
                rol,
                estado
            FROM usuarios
            WHERE correo = :correo
            LIMIT 1
        ");

        $consulta->execute([
            ':correo' => $correo
        ]);

        $usuario = $consulta->fetch(PDO::FETCH_ASSOC);

        // Verificar credenciales
        if (
            !$usuario ||
            !password_verify($contrasena, $usuario['password_hash'])
        ) {
            header('Location: login.php?error=credenciales');
            exit;
        }

        // Verificar estado de la cuenta
        if ($usuario['estado'] !== 'Activo') {
            header('Location: login.php?error=inactivo');
            exit;
        }

        // Proteger la sesión
        session_regenerate_id(true);

        // Guardar datos del usuario
        $_SESSION['id_usuario'] = (int)$usuario['id_usuario'];
        $_SESSION['nombre_completo'] = $usuario['nombre_completo'];
        $_SESSION['correo'] = $usuario['correo'];
        $_SESSION['rol'] = $usuario['rol'];

        // Entrar al panel principal
        header('Location: panel.php');
        exit;

    } catch (Throwable $e) {

        header('Location: login.php?error=general');
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicio de sesión - ProduControl</title>
    <link rel="stylesheet" href="../../estilos.css">
</head>
<body>

    <main class="pantalla-acceso">

        <section class="presentacion">
            <div>
                <div class="logo">ProduControl</div>

                <h1>
                    Más orden.
                    <span>Mejor producción.</span>
                </h1>

                <p>
                    Planifica, organiza y da seguimiento a tu producción.
                    Todo tu equipo, conectado en un mismo lugar.
                </p>
            </div>

            <div class="panel-presentacion">
                <p>Tu operación, en un vistazo</p>
                <h2>Todo fluye. Todo avanza.</h2>

                <div class="dato-produccion">
                    <small>Avance de producción</small>
                    <strong>72%</strong>
                    <small>14.400 unidades producidas</small>
                </div>

                <div class="dato-produccion">
                    <p>✓ Planifica tu semana</p>
                    <p>✓ Visualiza tu avance</p>
                    <p>✓ Cumple tus objetivos</p>
                </div>
            </div>
        </section>

        <section class="formulario-acceso">
            <form action="login.php" method="POST">

                <span class="etiqueta">Bienvenido a ProduControl</span>
                <h1>Inicia sesión</h1>

                <p class="descripcion">
                    Accede a tu cuenta y pon tu producción en marcha.
                </p>

                <?php if (isset($_GET['error'])): ?>

    <div class="estado estado-cancelada">

        <?php
        $mensajesLogin = [
            'campos' => 'Ingresa tu correo electrónico y contraseña.',
            'credenciales' => 'El correo o la contraseña son incorrectos.',
            'inactivo' => 'Tu cuenta está desactivada. Contacta al Administrador.',
            'general' => 'No fue posible iniciar sesión. Intenta nuevamente.'
        ];

        echo htmlspecialchars(
            $mensajesLogin[$_GET['error']] ?? 'Ocurrió un error.',
            ENT_QUOTES,
            'UTF-8'
        );
        ?>

    </div>

<?php endif; ?>

                <div class="campo">
                    <label for="correo">Correo electrónico</label>
                    <input
                        type="email"
                        id="correo"
                        name="correo"
                        placeholder="nombre@miempresa.com"
                        required
                    >
                </div>

                <div class="campo">
                    <label for="contrasena">Contraseña</label>
                    <input
                        type="password"
                        id="contrasena"
                        name="contrasena"
                        placeholder="Ingresa tu contraseña"
                        required
                    >
                </div>

                <button type="submit" class="boton">
                    Ingresar a mi cuenta
                </button>

                <p class="descripcion" style="text-align:center; margin-top:25px;">
                    Acceso seguro para tu equipo de trabajo
                </p>

            </form>
        </section>

    </main>

</body>
</html>
