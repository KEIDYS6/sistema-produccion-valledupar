<?php

require_once __DIR__ . '/../../../../includes/auth.php';

exigirAutenticacion();

// Solo Administradores pueden editar usuarios
if (($_SESSION['rol'] ?? '') !== 'Administrador') {
    header('Location: panel.php');
    exit;
}

require_once __DIR__ . '/../../../../config/database.php';

// Proteger el formulario contra solicitudes externas
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Obtener ID del usuario
$idUsuario = filter_var(
    $_GET['id'] ?? $_POST['id_usuario'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$idUsuario) {
    header('Location: usuarios.php?error=no_encontrado');
    exit;
}

// Función para regresar a la edición con un mensaje
function volverEdicion($id, $error)
{
    header('Location: editar_usuario.php?' . http_build_query([
        'id' => $id,
        'error' => $error
    ]));
    exit;
}

// Procesar actualización
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token'] ?? ''
    )) {
        volverEdicion($idUsuario, 'solicitud');
    }

    $nombre = trim($_POST['nombre'] ?? '');
$correo = trim($_POST['correo'] ?? '');
$rol = trim($_POST['rol'] ?? '');

$contrasenaNueva = $_POST['contrasena_nueva'] ?? '';
$confirmarContrasenaNueva = $_POST['confirmar_contrasena_nueva'] ?? '';

    if ($nombre === '' || $correo === '') {
        volverEdicion($idUsuario, 'campos');
    }

    if (
        mb_strlen($nombre) > 120 ||
        mb_strlen($correo) > 150 ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL)
    ) {
        volverEdicion($idUsuario, 'datos');
    }

    if (!in_array($rol, [
        'Administrador',
        'Responsable de producción'
    ], true)) {
        volverEdicion($idUsuario, 'rol');
    }
    // Validar cambio de contraseña, si se proporcionó
if ($contrasenaNueva !== '' || $confirmarContrasenaNueva !== '') {

    if ($contrasenaNueva === '' || $confirmarContrasenaNueva === '') {
        volverEdicion($idUsuario, 'contrasena_campos');
    }

    if (mb_strlen($contrasenaNueva) < 8) {
        volverEdicion($idUsuario, 'contrasena_corta');
    }

    if ($contrasenaNueva !== $confirmarContrasenaNueva) {
        volverEdicion($idUsuario, 'contrasena_diferente');
    }
}

    try {

        $conexion->beginTransaction();

        // Consultar usuario actual
        $consulta = $conexion->prepare("
            SELECT id_usuario, rol, estado
            FROM usuarios
            WHERE id_usuario = :id
            FOR UPDATE
        ");

        $consulta->execute([
            ':id' => $idUsuario
        ]);

        $usuarioActual = $consulta->fetch(PDO::FETCH_ASSOC);

        if (!$usuarioActual) {
            $conexion->rollBack();
            volverEdicion($idUsuario, 'no_encontrado');
        }

        // Impedir que el Administrador cambie su propio rol
        if (
            $idUsuario === (int)$_SESSION['id_usuario'] &&
            $rol !== 'Administrador'
        ) {
            $conexion->rollBack();
            volverEdicion($idUsuario, 'propio');
        }

        // Proteger al último Administrador activo
        if (
            $usuarioActual['rol'] === 'Administrador' &&
            $usuarioActual['estado'] === 'Activo' &&
            $rol !== 'Administrador'
        ) {

            $consultaAdmins = $conexion->prepare("
                SELECT COUNT(*)
                FROM usuarios
                WHERE rol = 'Administrador'
                AND estado = 'Activo'
                AND id_usuario <> :id
            ");

            $consultaAdmins->execute([
                ':id' => $idUsuario
            ]);

            if ((int)$consultaAdmins->fetchColumn() === 0) {
                $conexion->rollBack();
                volverEdicion($idUsuario, 'ultimo_admin');
            }
        }

        // Actualizar información del usuario
if ($contrasenaNueva !== '') {

    $passwordHash = password_hash(
        $contrasenaNueva,
        PASSWORD_DEFAULT
    );

    $actualizar = $conexion->prepare("
        UPDATE usuarios
        SET
            nombre_completo = :nombre,
            correo = :correo,
            rol = :rol,
            password_hash = :password_hash
        WHERE id_usuario = :id
    ");

    $actualizar->execute([
        ':nombre' => $nombre,
        ':correo' => $correo,
        ':rol' => $rol,
        ':password_hash' => $passwordHash,
        ':id' => $idUsuario
    ]);

} else {

    $actualizar = $conexion->prepare("
        UPDATE usuarios
        SET
            nombre_completo = :nombre,
            correo = :correo,
            rol = :rol
        WHERE id_usuario = :id
    ");

    $actualizar->execute([
        ':nombre' => $nombre,
        ':correo' => $correo,
        ':rol' => $rol,
        ':id' => $idUsuario
    ]);
}

        $conexion->commit();

        header('Location: usuarios.php?edicion=exitoso');
        exit;

    } catch (PDOException $e) {

        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }

        if ($e->getCode() === '23000') {
            volverEdicion($idUsuario, 'correo');
        }

        volverEdicion($idUsuario, 'general');

    } catch (Throwable $e) {

        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }

        volverEdicion($idUsuario, 'general');
    }
}

// Consultar datos del usuario
$consultaUsuario = $conexion->prepare("
    SELECT
        id_usuario,
        nombre_completo,
        correo,
        rol,
        estado
    FROM usuarios
    WHERE id_usuario = :id
");

$consultaUsuario->execute([
    ':id' => $idUsuario
]);

$usuario = $consultaUsuario->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    header('Location: usuarios.php?error=no_encontrado');
    exit;
}

$mensajes = [
    'campos' => 'Completa todos los campos.',
    'datos' => 'Verifica el nombre y el correo electrónico.',
    'rol' => 'El rol seleccionado no es válido.',
    'correo' => 'Ese correo electrónico ya está registrado.',
    'propio' => 'No puedes cambiar tu propio rol de Administrador.',
    'ultimo_admin' => 'No puedes cambiar el rol del último Administrador activo.',
    'no_encontrado' => 'No se encontró el usuario.',
    'solicitud' => 'La solicitud no es válida. Intenta nuevamente.',
    'general' => 'No fue posible actualizar el usuario.',
    'contrasena_campos' => 'Debes completar ambos campos de contraseña.',
    'contrasena_corta' => 'La nueva contraseña debe tener mínimo 8 caracteres.',
    'contrasena_diferente' => 'Las contraseñas no coinciden.'
];

$error = $_GET['error'] ?? '';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar usuario - ProduControl</title>
    <link rel="stylesheet" href="../../estilos.css">
</head>

<body>

<div class="contenedor">

    <aside class="menu-lateral">

        <div class="logo">ProduControl</div>
        <div class="eslogan">PLANIFICA - AGILIZA - PRODUCE</div>

        <p class="titulo-menu">Espacio de trabajo</p>

        <nav>
            <a href="panel.php">Panel principal</a>
            <a href="productos.php">Productos</a>
            <a href="ordenes.php">Órdenes de producción</a>
            <a href="planificacion.php">Planificación</a>
            <a href="estado-produccion.php">Estado de producción</a>
            <a href="usuarios.php" class="activo">Usuarios</a>
            <a href="cerrar_sesion.php">Cerrar sesión</a>
        </nav>

    </aside>

    <main class="area-principal">

        <header class="barra-superior">
            <p>Mi empresa / Usuarios / Editar usuario</p>

            <div class="datos-usuario">
                <strong>
                    <?= htmlspecialchars($_SESSION['nombre_completo'], ENT_QUOTES, 'UTF-8') ?>
                </strong>
                <span>Administrador</span>
            </div>
        </header>

        <section class="contenido">

            <span class="etiqueta">Administración del sistema</span>

            <h1>Editar usuario</h1>

            <p class="descripcion">
                Modifica la información y los permisos de acceso del usuario.
            </p>

            <?php if (isset($mensajes[$error])): ?>

                <div class="estado estado-cancelada">
                    <?= htmlspecialchars($mensajes[$error], ENT_QUOTES, 'UTF-8') ?>
                </div>

            <?php endif; ?>

            <div class="formulario">

                <h2>Información del usuario</h2>

                <form action="editar_usuario.php" method="POST">

                    <input
                        type="hidden"
                        name="id_usuario"
                        value="<?= (int)$usuario['id_usuario'] ?>"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <div class="campos">

                        <div class="campo">
                            <label for="nombre">Nombre completo</label>

                            <input
                                type="text"
                                id="nombre"
                                name="nombre"
                                maxlength="120"
                                value="<?= htmlspecialchars($usuario['nombre_completo'], ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="campo">
                            <label for="correo">Correo electrónico</label>

                            <input
                                type="email"
                                id="correo"
                                name="correo"
                                maxlength="150"
                                value="<?= htmlspecialchars($usuario['correo'], ENT_QUOTES, 'UTF-8') ?>"
                                required
                            >
                        </div>

                        <div class="campo">
                            <label for="rol">Rol del usuario</label>

                            <select id="rol" name="rol" required>

                                <option value="Administrador"
                                    <?= $usuario['rol'] === 'Administrador' ? 'selected' : '' ?>>
                                    Administrador
                                </option>

                                <option value="Responsable de producción"
                                    <?= $usuario['rol'] === 'Responsable de producción' ? 'selected' : '' ?>>
                                    Responsable de producción
                                </option>

                            </select>
                        </div>

                        <div class="campo">
                            <label>Estado actual</label>

                            <input
                                type="text"
                                value="<?= htmlspecialchars($usuario['estado'], ENT_QUOTES, 'UTF-8') ?>"
                                disabled
                            >

                            <small>
                                El estado se administra desde la tabla de usuarios.
                            </small>
                        </div>

                    </div>
<h2>Seguridad de la cuenta</h2>

<p class="descripcion">
    Si deseas cambiar la contraseña del usuario, completa ambos campos.
    Si los dejas vacíos, conservará su contraseña actual.
</p>

<div class="campos">

    <div class="campo">
        <label for="contrasena_nueva">Nueva contraseña</label>

        <input
            type="password"
            id="contrasena_nueva"
            name="contrasena_nueva"
            minlength="8"
            autocomplete="new-password"
            placeholder="Mínimo 8 caracteres"
        >
    </div>

    <div class="campo">
        <label for="confirmar_contrasena_nueva">Confirmar nueva contraseña</label>

        <input
            type="password"
            id="confirmar_contrasena_nueva"
            name="confirmar_contrasena_nueva"
            minlength="8"
            autocomplete="new-password"
            placeholder="Repita la nueva contraseña"
        >

        <small id="mensaje-contrasena"></small>
    </div>

</div>
                    <div class="acciones">

                        <button type="submit" class="boton">
                            Guardar cambios
                        </button>

                        <a href="usuarios.php" class="boton boton-secundario">
                            Cancelar
                        </a>

                    </div>

                </form>

            </div>

        </section>

    </main>

</div>
<script>
document.addEventListener('DOMContentLoaded', function () {

    const nueva = document.getElementById('contrasena_nueva');
    const confirmar = document.getElementById('confirmar_contrasena_nueva');
    const mensaje = document.getElementById('mensaje-contrasena');

    const formulario = nueva.closest('form');

    function validarContrasenas() {

        confirmar.setCustomValidity('');

        if (nueva.value === '' && confirmar.value === '') {
            mensaje.textContent = '';
            mensaje.className = '';
            return true;
        }

        if (nueva.value === '' || confirmar.value === '') {
            mensaje.textContent = 'Completa ambos campos de contraseña.';
            mensaje.className = 'mensaje-confirmacion error';
            confirmar.setCustomValidity('Debes completar ambos campos.');
            return false;
        }

        if (nueva.value !== confirmar.value) {
            mensaje.textContent = '✖ Las contraseñas no coinciden.';
            mensaje.className = 'mensaje-confirmacion error';
            confirmar.setCustomValidity('Las contraseñas no coinciden.');
            return false;
        }

        if (nueva.value.length < 8) {
            mensaje.textContent = 'La contraseña debe tener mínimo 8 caracteres.';
            mensaje.className = 'mensaje-confirmacion error';
            confirmar.setCustomValidity('La contraseña es demasiado corta.');
            return false;
        }

        mensaje.textContent = '✔ Las contraseñas coinciden.';
        mensaje.className = 'mensaje-confirmacion exito';

        return true;
    }

    nueva.addEventListener('input', validarContrasenas);
    confirmar.addEventListener('input', validarContrasenas);

    formulario.addEventListener('submit', function (event) {
        if (!validarContrasenas() || !formulario.checkValidity()) {
            event.preventDefault();
            formulario.reportValidity();
        }
    });

});
</script>
</body>
</html>