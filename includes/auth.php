
<?php

// Iniciar sesión si todavía no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cargar conexión a la base de datos
require_once __DIR__ . '/../config/database.php';

// Comprobar si existe un usuario autenticado
function usuarioAutenticado(): bool
{
    return isset($_SESSION['id_usuario']);
}

// Exigir autenticación y comprobar que el usuario siga activo
function exigirAutenticacion(): void
{
    global $conexion;

    if (!usuarioAutenticado()) {
        header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/login.php');
        exit;
    }

    try {

        // Consultar el estado actual del usuario
        $consulta = $conexion->prepare("
            SELECT
                nombre_completo,
                rol,
                estado
            FROM usuarios
            WHERE id_usuario = :id_usuario
            LIMIT 1
        ");

        $consulta->execute([
            ':id_usuario' => $_SESSION['id_usuario']
        ]);

        $usuario = $consulta->fetch(PDO::FETCH_ASSOC);

        // Cerrar sesión si el usuario no existe o está inactivo
        if (!$usuario || $usuario['estado'] !== 'Activo') {

            $_SESSION = [];

            if (ini_get('session.use_cookies')) {

                $parametros = session_get_cookie_params();

                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $parametros['path'],
                    $parametros['domain'],
                    $parametros['secure'],
                    $parametros['httponly']
                );
            }

            session_destroy();

            header('Location: /sistema_produccion/ProduControl/css/ProduControl/html/login.php?error=inactivo');
            exit;
        }

        // Actualizar información del usuario en la sesión
        $_SESSION['nombre_completo'] = $usuario['nombre_completo'];
        $_SESSION['rol'] = $usuario['rol'];

    } catch (Throwable $e) {

        http_response_code(503);
        exit('No fue posible verificar el acceso. Intenta nuevamente.');
    }
}

// Comprobar el rol del usuario
function exigirRol(array $roles): void
{
    exigirAutenticacion();

    if (!in_array($_SESSION['rol'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('No tienes permisos para acceder a esta sección.');
    }
}
