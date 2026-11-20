<?php

require_once __DIR__ . '/../../../../includes/auth.php';

exigirAutenticacion();

// Solo el Administrador puede cambiar estados
if (($_SESSION['rol'] ?? '') !== 'Administrador') {
    header('Location: panel.php');
    exit;
}

require_once __DIR__ . '/../../../../config/database.php';

// Recibir datos
$idUsuario = filter_var(
    $_POST['id_usuario'] ?? '',
    FILTER_VALIDATE_INT
);

$estadoNuevo = trim($_POST['estado_nuevo'] ?? '');

$idAdministrador = (int)($_SESSION['id_usuario'] ?? 0);

// Validar datos
if (
    !$idUsuario ||
    !in_array($estadoNuevo, ['Activo', 'Inactivo'], true)
) {
    header('Location: usuarios.php?error=estado');
    exit;
}

try {

    $conexion->beginTransaction();

    // Consultar usuario
    $consulta = $conexion->prepare("
        SELECT id_usuario, rol, estado
        FROM usuarios
        WHERE id_usuario = :id_usuario
        FOR UPDATE
    ");

    $consulta->execute([
        ':id_usuario' => $idUsuario
    ]);

    $usuario = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$usuario) {
        $conexion->rollBack();
        header('Location: usuarios.php?error=no_encontrado');
        exit;
    }

    // Impedir que el administrador se desactive a sí mismo
    if (
        $idUsuario === $idAdministrador &&
        $estadoNuevo === 'Inactivo'
    ) {
        $conexion->rollBack();
        header('Location: usuarios.php?error=propio');
        exit;
    }

    // Impedir desactivar al último administrador activo
    if (
        $usuario['rol'] === 'Administrador' &&
        $usuario['estado'] === 'Activo' &&
        $estadoNuevo === 'Inactivo'
    ) {

        $consultaAdministradores = $conexion->prepare("
            SELECT COUNT(*)
            FROM usuarios
            WHERE rol = 'Administrador'
            AND estado = 'Activo'
            AND id_usuario <> :id_usuario
        ");

        $consultaAdministradores->execute([
            ':id_usuario' => $idUsuario
        ]);

        $otrosAdministradores = (int)$consultaAdministradores->fetchColumn();

        if ($otrosAdministradores === 0) {
            $conexion->rollBack();
            header('Location: usuarios.php?error=ultimo_admin');
            exit;
        }
    }

    // Actualizar estado
    $actualizar = $conexion->prepare("
        UPDATE usuarios
        SET estado = :estado
        WHERE id_usuario = :id_usuario
    ");

    $actualizar->execute([
        ':estado' => $estadoNuevo,
        ':id_usuario' => $idUsuario
    ]);

    $conexion->commit();

    header('Location: usuarios.php?estado_actualizado=1');
    exit;

} catch (Throwable $e) {

    if ($conexion->inTransaction()) {
        $conexion->rollBack();
    }

    header('Location: usuarios.php?error=general');
    exit;
}