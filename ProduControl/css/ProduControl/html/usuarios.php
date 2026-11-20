
<?php
require_once __DIR__ . '/../../../../includes/auth.php';

exigirAutenticacion();

// Solo el Administrador puede gestionar usuarios
if (($_SESSION['rol'] ?? '') !== 'Administrador') {
    header('Location: panel.php');
    exit;
}

require_once __DIR__ . '/../../../../config/database.php';

$nombreUsuario = $_SESSION['nombre_completo'] ?? 'Usuario';
$rolUsuario = $_SESSION['rol'] ?? 'Sin rol';

// Procesar registro de usuario
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nombre = trim($_POST['nombre'] ?? '');
    $correo = trim($_POST['correo'] ?? '');
    $contrasena = $_POST['contrasena'] ?? '';
    $confirmarContrasena = $_POST['confirmar_contrasena'] ?? '';
    $rol = trim($_POST['rol'] ?? '');
    $estado = trim($_POST['estado'] ?? '');

    // Validar campos obligatorios
    if (
        $nombre === '' ||
        $correo === '' ||
        $contrasena === '' ||
        $confirmarContrasena === ''
    ) {
        header('Location: usuarios.php?error=campos');
        exit;
    }

    // Validar nombre y correo
    if (
        mb_strlen($nombre) > 120 ||
        mb_strlen($correo) > 150 ||
        !filter_var($correo, FILTER_VALIDATE_EMAIL)
    ) {
        header('Location: usuarios.php?error=datos');
        exit;
    }

    // Validar contraseña
    if (strlen($contrasena) < 8) {
        header('Location: usuarios.php?error=contrasena');
        exit;
    }

    if ($contrasena !== $confirmarContrasena) {
        header('Location: usuarios.php?error=confirmacion');
        exit;
    }

    // Validar rol y estado
    if (!in_array($rol, [
        'Administrador',
        'Responsable de producción'
    ], true)) {
        header('Location: usuarios.php?error=rol');
        exit;
    }


    // Generar hash seguro de la contraseña
    $passwordHash = password_hash($contrasena, PASSWORD_DEFAULT);

    try {

        $consulta = $conexion->prepare("
    INSERT INTO usuarios (
        nombre_completo,
        correo,
        password_hash,
        rol,
        estado
    ) VALUES (
        :nombre,
        :correo,
        :password_hash,
        :rol,
        'Activo'
    )
");

        $consulta->execute([
            ':nombre' => $nombre,
            ':correo' => $correo,
            ':password_hash' => $passwordHash,
            ':rol' => $rol,
        ]);

        header('Location: usuarios.php?registro=exitoso');
        exit;

    } catch (PDOException $e) {

        if ($e->getCode() === '23000') {
            header('Location: usuarios.php?error=correo');
            exit;
        }

        header('Location: usuarios.php?error=general');
        exit;
    }
}

// Consultar usuarios registrados
$consultaUsuarios = $conexion->query("
    SELECT
        id_usuario,
        nombre_completo,
        correo,
        rol,
        estado,
        fecha_creacion
    FROM usuarios
    ORDER BY id_usuario DESC
");

$usuarios = $consultaUsuarios->fetchAll(PDO::FETCH_ASSOC);
?>


<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Usuarios - ProduControl</title>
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
                <p>Mi empresa / Usuarios</p>

                <div class="datos-usuario">
    <strong>
        <?= htmlspecialchars($nombreUsuario, ENT_QUOTES, 'UTF-8') ?>
    </strong>
    <span>
        <?= htmlspecialchars($rolUsuario, ENT_QUOTES, 'UTF-8') ?>
    </span>
</div>
            </header>

            <section class="contenido">

                <span class="etiqueta">Administración del sistema</span>
                <h1>Usuarios</h1>

                <p class="descripcion">
                    Consulta y registra las personas que tendrán acceso al sistema.
                </p>
<?php if (isset($_GET['registro']) && $_GET['registro'] === 'exitoso'): ?>

    <div class="estado">
        Usuario registrado correctamente.
    </div>

<?php elseif (isset($_GET['estado_actualizado'])): ?>

    <div class="estado">
        Estado del usuario actualizado correctamente.
    </div>

<?php elseif (isset($_GET['error'])): ?>

    <div class="estado estado-cancelada">

        <?php
        $mensajes = [
            'campos' => 'Completa todos los campos obligatorios.',
            'datos' => 'Verifica el nombre y el correo electrónico.',
            'contrasena' => 'La contraseña debe tener mínimo 8 caracteres.',
            'confirmacion' => 'Las contraseñas no coinciden.',
            'rol' => 'El rol seleccionado no es válido.',
            'correo' => 'Este correo electrónico ya está registrado.',
            'general' => 'No fue posible realizar la operación.',
            'propio' => 'No puedes desactivar tu propio usuario.',
            'ultimo_admin' => 'No puedes desactivar al último Administrador activo.',
            'no_encontrado' => 'No se encontró el usuario seleccionado.'
        ];

        echo htmlspecialchars(
            $mensajes[$_GET['error']] ?? 'Ocurrió un error.',
            ENT_QUOTES,
            'UTF-8'
        );
        ?>

    </div>

<?php endif; ?>
                <div class="formulario">

                    <h2>Registrar usuario</h2>

                   <form action="usuarios.php" method="POST">

                        <div class="campos">

                            <div class="campo">
                                <label for="nombre">Nombre completo</label>
                                <input
                                    type="text"
                                    id="nombre"
                                    name="nombre"
                                    placeholder="Nombre y apellidos"
                                    required
                                >
                            </div>

                            <div class="campo">
                                <label for="correo">Correo electrónico</label>
                                <input
                                    type="email"
                                    id="correo"
                                    name="correo"
                                    placeholder="nombre@empresa.com"
                                    required
                                >
                            </div>

                            <div class="campo">
                                <label for="contrasena">Contraseña</label>
                                <input
                                    type="password"
                                    id="contrasena"
                                    name="contrasena"
                                    placeholder="Mínimo 8 caracteres"
                                    minlength="8"
                                    required
                                >
                            </div>

                                <div class="campo">
                                    <label for="confirmar_contrasena">Confirmar contraseña</label>

                                    <input
                                        type="password"
                                        id="confirmar_contrasena"
                                        name="confirmar_contrasena"
                                        placeholder="Repita la contraseña"
                                        minlength="8"
                                        required
                                    >

                                    <small id="mensaje-confirmacion" class="mensaje-confirmacion"></small>
                                </div>

                            <div class="campo">
                                <label for="rol">Rol del usuario</label>
                                <select id="rol" name="rol" required>
                                    <option value="">Seleccione un rol</option>
                                    <option value="Administrador">Administrador</option>
                                    <option value="Responsable de producción">Responsable de producción</option>
                                </select>
                            </div>


                        </div>

                        <div class="acciones">
                            <button type="submit" class="boton">
                                Guardar usuario
                            </button>

                            <button type="reset" class="boton boton-secundario">
                                Limpiar
                            </button>
                        </div>

                    </form>
                </div>

                <div class="seccion">

                    <div class="encabezado-seccion">
                        <h2>Usuarios registrados</h2>
                    </div>

                    <div class="tabla-contenedor">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nombre</th>
                                    <th>Correo electrónico</th>
                                    <th>Rol</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>

                            <tbody>

    <?php if (!empty($usuarios)): ?>

        <?php foreach ($usuarios as $usuario): ?>

            <?php
            $claseEstadoUsuario = 'estado';

            if ($usuario['estado'] === 'Inactivo') {
                $claseEstadoUsuario .= ' estado-cancelada';
            }
            ?>

            <tr>
                <td>
                    <?= htmlspecialchars($usuario['nombre_completo'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
                    <?= htmlspecialchars($usuario['correo'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
                    <?= htmlspecialchars($usuario['rol'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
    <span class="<?= $claseEstadoUsuario ?>">
        <?= htmlspecialchars($usuario['estado'], ENT_QUOTES, 'UTF-8') ?>
    </span>
</td>

<td>
    <div class="acciones-usuario">

        <a
            href="editar_usuario.php?id=<?= (int)$usuario['id_usuario'] ?>"
            class="boton boton-secundario"
        >
            Editar
        </a>

        <?php if ((int)$usuario['id_usuario'] === (int)$_SESSION['id_usuario']): ?>

            <span>Tu cuenta</span>

        <?php else: ?>

            <form
                action="cambiar_estado_usuario.php"
                method="POST"
                onsubmit="return confirm('¿Estás seguro de cambiar el estado de este usuario?');"
            >

                <input type="hidden" name="id_usuario"
                       value="<?= (int)$usuario['id_usuario'] ?>">

                <?php if ($usuario['estado'] === 'Activo'): ?>

                    <input type="hidden" name="estado_nuevo" value="Inactivo">

                    <button type="submit" class="boton boton-secundario">
                        Desactivar
                    </button>

                <?php else: ?>

                    <input type="hidden" name="estado_nuevo" value="Activo">

                    <button type="submit" class="boton">
                        Activar
                    </button>

                <?php endif; ?>

            </form>

        <?php endif; ?>

    </div>
</td>
            </tr>

        <?php endforeach; ?>

    <?php else: ?>

        <tr>
            <td colspan="5">
                Todavía no hay usuarios registrados.
            </td>
        </tr>

    <?php endif; ?>

</tbody>
                        </table>
                    </div>

                </div>

            </section>
        </main>
    </div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const contrasena = document.getElementById('contrasena');
    const confirmar = document.getElementById('confirmar_contrasena');
    const mensaje = document.getElementById('mensaje-confirmacion');
    const formulario = document.querySelector('form');

    function validarContrasenas() {

        if (confirmar.value === '') {
            confirmar.setCustomValidity('');
            mensaje.textContent = '';
            mensaje.className = 'mensaje-confirmacion';
            return;
        }

        if (contrasena.value !== confirmar.value) {

            confirmar.setCustomValidity('Las contraseñas no coinciden.');

            mensaje.textContent = '✖ Las contraseñas no coinciden.';
            mensaje.className = 'mensaje-confirmacion error';

        } else {

            confirmar.setCustomValidity('');

            mensaje.textContent = '✔ Las contraseñas coinciden.';
            mensaje.className = 'mensaje-confirmacion exito';
        }
    }

    contrasena.addEventListener('input', validarContrasenas);
    confirmar.addEventListener('input', validarContrasenas);

    formulario.addEventListener('submit', function (event) {
        validarContrasenas();

        if (!formulario.checkValidity()) {
            event.preventDefault();
            formulario.reportValidity();
        }
    });

});
</script>

</body>
</html>
