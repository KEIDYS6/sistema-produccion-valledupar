
<?php

// Iniciar sesión si todavía no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Comprobar si existe un usuario autenticado
function usuarioAutenticado(): bool
{
    return isset($_SESSION['id_usuario']);
}

// Exigir que el usuario haya iniciado sesión
function exigirAutenticacion(): void
{
    if (!usuarioAutenticado()) {
        header('Location: /sistema_produccion/login.php');
        exit;
    }
}

// Comprobar el rol del usuario
function exigirRol(array $roles): void
{
    exigirAutenticacion();

    if (!in_array($_SESSION['rol'], $roles, true)) {
        http_response_code(403);
        exit('No tienes permisos para acceder a esta sección.');
    }
}
