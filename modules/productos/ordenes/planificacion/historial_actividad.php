<?php

require_once __DIR__ . '/../../../../includes/auth.php';
exigirAutenticacion();

require_once __DIR__ . '/../../../../config/database.php';

$idActividad = filter_var(
    $_GET['id_actividad'] ?? '',
    FILTER_VALIDATE_INT
);

if (!$idActividad) {
    exit('Identificador de actividad no válido.');
}
// Identificar desde qué módulo se abrió el historial
$origen = $_GET['origen'] ?? 'planificacion';

$urlRegreso = '/sistema_produccion/ProduControl/css/ProduControl/html/planificacion.php';
$textoRegreso = 'Volver a planificación';

if ($origen === 'estado-produccion') {

    $parametrosRegreso = [];

    $idOrdenRegreso = filter_var(
        $_GET['id_orden'] ?? '',
        FILTER_VALIDATE_INT
    );

    if ($idOrdenRegreso) {
        $parametrosRegreso['id_orden'] = $idOrdenRegreso;
    }

    $buscarRegreso = trim($_GET['buscar'] ?? '');

    if ($buscarRegreso !== '') {
        $parametrosRegreso['buscar'] = $buscarRegreso;
    }

    $estadosPermitidos = [
        'Pendiente',
        'En proceso',
        'Finalizada',
        'Cancelada'
    ];

    $estadoRegreso = $_GET['estado'] ?? '';

    if (in_array($estadoRegreso, $estadosPermitidos, true)) {
        $parametrosRegreso['estado'] = $estadoRegreso;
    }

    $parametrosRegreso['pagina'] = max(
        1,
        (int)($_GET['pagina'] ?? 1)
    );

    $urlRegreso = '/sistema_produccion/ProduControl/css/ProduControl/html/estado-produccion.php?'
        . http_build_query($parametrosRegreso);

    $textoRegreso = 'Volver a Estado de producción';
}
// Consultar la información de la actividad
$consultaActividad = $conexion->prepare("
    SELECT
    a.nombre_actividad,
    a.id_orden,
    o.codigo_orden,
    p.nombre AS nombre_producto
FROM actividades_produccion a
INNER JOIN ordenes_produccion o
    ON a.id_orden = o.id_orden
INNER JOIN productos p
    ON o.id_producto = p.id_producto
WHERE a.id_actividad = :id
");

$consultaActividad->execute([':id' => $idActividad]);

$actividad = $consultaActividad->fetch(PDO::FETCH_ASSOC);

if (!$actividad) {
    exit('La actividad no existe.');
}

// Consultar historial de cambios
$consultaHistorial = $conexion->prepare("
    SELECT
        r.fecha_registro,
        r.estado_anterior,
        r.estado_nuevo,
        r.novedad,
        u.nombre_completo
    FROM registros_seguimiento r
    INNER JOIN usuarios u
        ON r.id_usuario = u.id_usuario
    WHERE r.id_actividad = :id
    ORDER BY r.fecha_registro DESC, r.id_seguimiento DESC
");

$consultaHistorial->execute([':id' => $idActividad]);

$historial = $consultaHistorial->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Historial de actividad</title>

    <link rel="stylesheet" href="/sistema_produccion/ProduControl/css/estilos.css">
</head>

<body>

<main class="contenido">

    <span class="etiqueta">ProduControl</span>

    <h1>Historial de actividad</h1>

    <p class="descripcion">
        Consulta los cambios realizados durante el seguimiento de la actividad.
    </p>

    <div class="formulario">

        <h2>
    <?= htmlspecialchars($actividad['nombre_actividad'], ENT_QUOTES, 'UTF-8') ?>
</h2>

<div class="datos-historial" style="
    display: flex;
    flex-wrap: wrap;
    gap: 25px;
    margin: 15px 0 25px;
">

    <p>
        <strong>Orden de producción:</strong><br>
        <?= htmlspecialchars($actividad['codigo_orden'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <p>
        <strong>Producto:</strong><br>
        <?= htmlspecialchars($actividad['nombre_producto'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <p>
        <strong>Identificador de actividad:</strong><br>
        <?= (int)$idActividad ?>
    </p>

</div>

        <div class="seccion">

            <div class="encabezado-seccion">
                <h2>Registro de cambios</h2>
            </div>

            <div class="tabla-contenedor">

                <table>
                    <thead>
                        <tr>
                            <th>Fecha y hora</th>
                            <th>Usuario</th>
                            <th>Estado anterior</th>
                            <th>Estado nuevo</th>
                            <th>Novedad</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (!empty($historial)): ?>

                            <?php foreach ($historial as $registro): ?>

                                <tr>
                                    <td>
                                        <?= date(
                                            'd/m/Y H:i',
                                            strtotime($registro['fecha_registro'])
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($registro['nombre_completo']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($registro['estado_anterior'] ?? 'Sin estado anterior') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($registro['estado_nuevo']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($registro['novedad'] ?? 'Sin novedad') ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5">
                                    Esta actividad todavía no tiene cambios registrados.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </div>

        <div class="acciones">
            <a href="<?= htmlspecialchars($urlRegreso, ENT_QUOTES, 'UTF-8') ?>"
                class="boton boton-secundario">
                    <?= htmlspecialchars($textoRegreso, ENT_QUOTES, 'UTF-8') ?>
            </a>
        </div>

    </div>

</main>

</body>
</html>