
<?php
require_once __DIR__ . '/../../../../includes/auth.php';

exigirAutenticacion();

// Generar token de seguridad CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../../../config/database.php';

$nombreUsuario = $_SESSION['nombre_completo'] ?? 'Usuario';
$rolUsuario = $_SESSION['rol'] ?? 'Sin rol';

// Consultar cantidad de órdenes según su estado
$consultaEstados = $conexion->query("
    SELECT
        estado,
        COUNT(*) AS total
    FROM ordenes_produccion
    GROUP BY estado
");

$conteoEstados = [
    'Pendiente' => 0,
    'En proceso' => 0,
    'Finalizada' => 0,
    'Cancelada' => 0
];

foreach ($consultaEstados->fetchAll() as $fila) {
    if (array_key_exists($fila['estado'], $conteoEstados)) {
        $conteoEstados[$fila['estado']] = (int) $fila['total'];
    }
}
// Consultar actividades atrasadas
$consultaAtrasadas = $conexion->query("
    SELECT COUNT(*)
    FROM actividades_produccion
    WHERE fecha_fin_prevista IS NOT NULL
    AND fecha_fin_prevista < CURDATE()
    AND estado NOT IN ('Finalizada', 'Cancelada')
");

$actividadesAtrasadas = (int) $consultaAtrasadas->fetchColumn();

// Buscar órdenes por código o nombre del producto
$buscarOrden = trim($_GET['buscar'] ?? '');
$filtroEstado = trim($_GET['estado'] ?? '');

$estadosPermitidos = [
    'Pendiente',
    'En proceso',
    'Finalizada',
    'Cancelada'
];

if (!in_array($filtroEstado, $estadosPermitidos, true)) {
    $filtroEstado = '';
}

// Preparar filtros
$condiciones = [];
$parametros = [];

if ($buscarOrden !== '') {
    $condiciones[] = "
        (o.codigo_orden LIKE :buscar_codigo
        OR p.nombre LIKE :buscar_producto)
    ";

    $parametros[':buscar_codigo'] = '%' . $buscarOrden . '%';
    $parametros[':buscar_producto'] = '%' . $buscarOrden . '%';
}

if ($filtroEstado !== '') {
    $condiciones[] = "o.estado = :estado";
    $parametros[':estado'] = $filtroEstado;
}

$whereSQL = !empty($condiciones)
    ? 'WHERE ' . implode(' AND ', $condiciones)
    : '';

// Contar órdenes encontradas
$sqlTotal = "
    SELECT COUNT(*)
    FROM ordenes_produccion o
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
    $whereSQL
";

$consultaTotal = $conexion->prepare($sqlTotal);
$consultaTotal->execute($parametros);

$totalOrdenes = (int) $consultaTotal->fetchColumn();

// Configurar paginación
$porPagina = 10;
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

$totalPaginas = max(1, (int)ceil($totalOrdenes / $porPagina));

if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
}

$inicio = ($pagina - 1) * $porPagina;

// Consultar órdenes y calcular su avance
$sqlAvances = "
    SELECT
        o.id_orden,
        o.codigo_orden,
        p.nombre AS nombre_producto,
        o.estado,
        COUNT(a.id_actividad) AS total_actividades,
        COALESCE(
            SUM(
                CASE
                    WHEN a.estado = 'Finalizada' THEN 1
                    ELSE 0
                END
            ), 0
        ) AS actividades_finalizadas
    FROM ordenes_produccion o
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
   LEFT JOIN actividades_produccion a
    ON o.id_orden = a.id_orden
    AND o.estado <> 'Cancelada'
    AND a.estado <> 'Cancelada'
    $whereSQL
    GROUP BY
        o.id_orden,
        o.codigo_orden,
        p.nombre,
        o.estado
    ORDER BY o.id_orden DESC
    LIMIT :limite OFFSET :inicio
";

$consultaAvances = $conexion->prepare($sqlAvances);

foreach ($parametros as $nombre => $valor) {
    $consultaAvances->bindValue($nombre, $valor);
}

$consultaAvances->bindValue(':limite', $porPagina, PDO::PARAM_INT);
$consultaAvances->bindValue(':inicio', $inicio, PDO::PARAM_INT);

$consultaAvances->execute();

$avancesOrdenes = $consultaAvances->fetchAll(PDO::FETCH_ASSOC);

// Identificar la orden seleccionada
$idOrdenSeleccionada = filter_var(
    $_GET['id_orden'] ?? '',
    FILTER_VALIDATE_INT
);

$ordenSeleccionada = null;
$actividadesOrdenSeleccionada = [];

// Consultar información de la orden seleccionada
if ($idOrdenSeleccionada) {

    $consultaOrdenSeleccionada = $conexion->prepare("
    SELECT
        o.id_orden,
        o.codigo_orden,
        o.estado,
        o.motivo_cancelacion,
        o.fecha_cancelacion,
        u.nombre_completo AS usuario_cancelacion,
        p.nombre AS nombre_producto
    FROM ordenes_produccion o
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
    LEFT JOIN usuarios u
        ON o.id_usuario_cancelacion = u.id_usuario
    WHERE o.id_orden = :id_orden
");

    $consultaOrdenSeleccionada->execute([
        ':id_orden' => $idOrdenSeleccionada
    ]);

    $ordenSeleccionada = $consultaOrdenSeleccionada->fetch(PDO::FETCH_ASSOC);

    // Consultar sus actividades
    if ($ordenSeleccionada) {

        $consultaDetalle = $conexion->prepare("
    SELECT
        a.id_actividad,
        a.nombre_actividad,
        a.descripcion,
        a.fecha_inicio_prevista,
        a.fecha_fin_prevista,
        a.estado,
        a.prioridad,

        (
            SELECT r.novedad
            FROM registros_seguimiento r
            WHERE r.id_actividad = a.id_actividad
            AND r.novedad IS NOT NULL
            AND r.novedad <> ''
            ORDER BY r.fecha_registro DESC, r.id_seguimiento DESC
            LIMIT 1
        ) AS ultima_novedad

    FROM actividades_produccion a
    WHERE a.id_orden = :id_orden
    ORDER BY a.id_actividad DESC
");

        $consultaDetalle->execute([
            ':id_orden' => $idOrdenSeleccionada
        ]);

        $actividadesOrdenSeleccionada = $consultaDetalle->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>


<!DOCTYPE html>
<html lang="es">
    <style>
.form-actualizar-actividad {
    width: 100%;
    min-width: 190px;
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.form-actualizar-actividad textarea {
    width: 100%;
    min-height: 58px;
    padding: 10px;
    border: 1px solid #d6e3da;
    border-radius: 7px;
    background: #fbfdfb;
    color: #183d35;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
    box-sizing: border-box;
    resize: vertical;
}

.form-actualizar-actividad textarea:focus,
.controles-estado select:focus {
    outline: 2px solid #b5ddc5;
    border-color: #286b58;
}

.controles-estado {
    display: flex;
    align-items: center;
    gap: 8px;
}

.controles-estado select {
    flex: 1;
    min-width: 0;
    padding: 10px;
    border: 1px solid #d6e3da;
    border-radius: 7px;
    background: #fbfdfb;
    color: #183d35;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
}

.controles-estado button {
    white-space: nowrap;
}
</style>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estado de producción - ProduControl</title>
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
                <a href="estado-produccion.php" class="activo">Estado de producción</a>
                <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>
                    <a href="usuarios.php">Usuarios</a>
                <?php endif; ?>
                <a href="cerrar_sesion.php">Cerrar sesión</a>
            </nav>
        </aside>

        <main class="area-principal">

            <header class="barra-superior">
                <p>Mi empresa / Estado de producción</p>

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

                <span class="etiqueta">Seguimiento de producción</span>
                <h1>Estado de producción</h1>

                <p class="descripcion">
                    Consulta el avance de las órdenes y revisa el estado de las actividades.
                </p>

                <div class="resumen">

                    <article class="tarjeta">
                        <p>Órdenes en proceso</p>
                        <h2><?= $conteoEstados['En proceso'] ?></h2>
                        <small>En producción</small>
                    </article>

                    <article class="tarjeta">
                        <p>Órdenes pendientes</p>
                        <h2><?= $conteoEstados['Pendiente'] ?></h2>
                        <small>Por iniciar</small>
                    </article>

                    <article class="tarjeta">
                        <p>Órdenes finalizadas</p>
                        <h2><?= $conteoEstados['Finalizada'] ?></h2>
                        <small>Completadas</small>
                    </article>

                    <article class="tarjeta">
                            <p>Órdenes canceladas</p>
                            <h2><?= $conteoEstados['Cancelada'] ?></h2>
                            <small>No continúan en producción</small>
                        </article>

                    <article class="tarjeta">
                        <p>Actividades atrasadas</p>
                        <h2><?= $actividadesAtrasadas ?></h2>
                        <small>Requieren atención</small>
                    </article>

                </div>
<form method="GET" action="estado-produccion.php" class="formulario filtros-ordenes">

    <div class="campos">

        <div class="campo">
            <label for="buscar">Buscar orden o producto</label>
            <input
                type="text"
                id="buscar"
                name="buscar"
                placeholder="Ejemplo: OP-001 o Estantería"
                value="<?= htmlspecialchars($buscarOrden, ENT_QUOTES, 'UTF-8') ?>"
            >
        </div>

        <div class="campo">
            <label for="estado">Filtrar por estado</label>

            <select id="estado" name="estado">
                <option value="">Todos los estados</option>

                <option value="Pendiente" <?= $filtroEstado === 'Pendiente' ? 'selected' : '' ?>>
                    Pendiente
                </option>

                <option value="En proceso" <?= $filtroEstado === 'En proceso' ? 'selected' : '' ?>>
                    En proceso
                </option>

                <option value="Finalizada" <?= $filtroEstado === 'Finalizada' ? 'selected' : '' ?>>
                    Finalizada
                </option>

                <option value="Cancelada" <?= $filtroEstado === 'Cancelada' ? 'selected' : '' ?>>
                    Cancelada
                </option>
            </select>
        </div>

    </div>

    <div class="acciones">
        <button type="submit" class="boton">
            Buscar
        </button>

        <a href="estado-produccion.php" class="boton boton-secundario">
            Limpiar filtros
        </a>
    </div>

</form>
                <div class="seccion">

                    <h2>Avance de las órdenes</h2>

                    <div class="formulario">

   <?php if (count($avancesOrdenes) > 0): ?>

    <?php foreach ($avancesOrdenes as $orden): ?>

        <?php
        $totalActividades = (int)$orden['total_actividades'];
        $actividadesFinalizadas = (int)$orden['actividades_finalizadas'];

        $porcentaje = $totalActividades > 0
            ? round(($actividadesFinalizadas / $totalActividades) * 100)
            : 0;

        $ordenCancelada = $orden['estado'] === 'Cancelada';
        ?>

        <div class="tarjeta-progreso">

            <p>
                <strong>
                    <?= htmlspecialchars($orden['codigo_orden'], ENT_QUOTES, 'UTF-8') ?>
                    -
                    <?= htmlspecialchars($orden['nombre_producto'], ENT_QUOTES, 'UTF-8') ?>
                </strong>

                <?php if ($ordenCancelada): ?>

                    <span class="estado estado-cancelada">
                        Cancelada
                    </span>

                <?php else: ?>

                    <span><?= $porcentaje ?>%</span>

                <?php endif; ?>
            </p>

            <?php if ($ordenCancelada): ?>

                <p class="descripcion">
                    Esta orden fue cancelada y no participa en el cálculo del avance de producción.
                </p>

            <?php else: ?>

                <div class="progreso">
                    <span style="width: <?= $porcentaje ?>%;"></span>
                </div>

            <?php endif; ?>

            <div class="acciones">

                <a
                    class="boton boton-secundario"
                    href="?<?= htmlspecialchars(http_build_query([
                        'buscar' => $buscarOrden,
                        'estado' => $filtroEstado,
                        'pagina' => $pagina,
                        'id_orden' => $orden['id_orden']
                    ]), ENT_QUOTES, 'UTF-8') ?>"
                >
                    Ver actividades
                </a>

            </div>

        </div>

    <?php endforeach; ?>

<?php else: ?>

    <p>No hay órdenes de producción registradas.</p>

<?php endif; ?>

</div>
<?php
$desdeOrdenes = $totalOrdenes > 0 ? $inicio + 1 : 0;
$hastaOrdenes = min($inicio + $porPagina, $totalOrdenes);

$parametrosAnterior = http_build_query([
    'buscar' => $buscarOrden,
    'estado' => $filtroEstado,
    'pagina' => max(1, $pagina - 1)
]);

$parametrosSiguiente = http_build_query([
    'buscar' => $buscarOrden,
    'estado' => $filtroEstado,
    'pagina' => min($totalPaginas, $pagina + 1)
]);
?>

<div class="paginacion-actividades">

    <span>
        Mostrando <?= $desdeOrdenes ?> - <?= $hastaOrdenes ?>
        de <?= $totalOrdenes ?> órdenes
    </span>

    <div class="botones-paginacion">

        <?php if ($pagina > 1): ?>
            <a class="boton boton-secundario"
               href="?<?= htmlspecialchars($parametrosAnterior, ENT_QUOTES, 'UTF-8') ?>">
                Anterior
            </a>
        <?php endif; ?>

        <span class="pagina-actual">
            Página <?= $pagina ?> de <?= $totalPaginas ?>
        </span>

        <?php if ($pagina < $totalPaginas): ?>
            <a class="boton"
               href="?<?= htmlspecialchars($parametrosSiguiente, ENT_QUOTES, 'UTF-8') ?>">
                Siguiente
            </a>
        <?php endif; ?>

    </div>
</div>
                </div>

                <div class="seccion" id="detalle-actividades">

                 <div class="encabezado-seccion">
                    <h2>Detalle de actividades</h2>
                 </div>

    <?php if ($idOrdenSeleccionada && $ordenSeleccionada): ?>

        <div class="formulario">

            <h2>
                <?= htmlspecialchars($ordenSeleccionada['codigo_orden']) ?>
                -
                <?= htmlspecialchars($ordenSeleccionada['nombre_producto']) ?>
            </h2>

            <p class="descripcion">
                Actividades programadas para esta orden.
            </p>

            <?php if ($ordenSeleccionada['estado'] === 'Cancelada'): ?>

    <div class="seccion" style="
        margin: 20px 0;
        padding: 20px;
        border-left: 4px solid #b23b3b;
        background: #fff5f5;
        border-radius: 8px;
    ">

        <h3>Información de cancelación</h3>

        <p>
            <strong>Motivo:</strong><br>
            <?= !empty($ordenSeleccionada['motivo_cancelacion'])
                ? nl2br(htmlspecialchars($ordenSeleccionada['motivo_cancelacion'], ENT_QUOTES, 'UTF-8'))
                : 'No se registró el motivo de cancelación.' ?>
        </p>

        <p>
            <strong>Cancelada por:</strong><br>
            <?= htmlspecialchars(
                $ordenSeleccionada['usuario_cancelacion'] ?? 'No registrado',
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </p>

        <p>
            <strong>Fecha de cancelación:</strong><br>
            <?= !empty($ordenSeleccionada['fecha_cancelacion'])
                ? date('d/m/Y H:i', strtotime($ordenSeleccionada['fecha_cancelacion']))
                : 'No registrada' ?>
        </p>

    </div>

<?php endif; ?>

            <?php if (!empty($actividadesOrdenSeleccionada)): ?>

                <div class="tabla-contenedor">
                    <table>
                        <thead>
                            <tr>
                                <th>Actividad</th>
                                <th>Descripción</th>
                                <th>Fechas previstas</th>
                                <th>Prioridad</th>
                                <th>Última observación</th>
                                <th>Estado</th>
                                <th>Historial</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($actividadesOrdenSeleccionada as $actividad): ?>

                                <?php
                                $claseEstadoActividad = 'estado';

                                if ($actividad['estado'] === 'Pendiente') {
                                    $claseEstadoActividad .= ' estado-pendiente';
                                } elseif ($actividad['estado'] === 'En proceso') {
                                    $claseEstadoActividad .= ' estado-proceso';
                                } elseif ($actividad['estado'] === 'Cancelada') {
                                    $claseEstadoActividad .= ' estado-cancelada';
                                }
                                ?>

                                <tr>
                                    <td>
                                        <?= htmlspecialchars($actividad['nombre_actividad']) ?>
                                    </td>

                                    <td>
                                        <?= !empty($actividad['descripcion'])
                                            ? htmlspecialchars($actividad['descripcion'])
                                            : 'Sin descripción' ?>
                                    </td>

                                    <td>
                                        Inicio:
                                        <?= !empty($actividad['fecha_inicio_prevista'])
                                            ? date('d/m/Y', strtotime($actividad['fecha_inicio_prevista']))
                                            : 'Sin definir' ?>
                                        <br>
                                        Fin:
                                        <?= !empty($actividad['fecha_fin_prevista'])
                                            ? date('d/m/Y', strtotime($actividad['fecha_fin_prevista']))
                                            : 'Sin definir' ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($actividad['prioridad']) ?>
                                    </td>
                                        <td>
                                            <?= !empty($actividad['ultima_novedad'])
                                                ? htmlspecialchars($actividad['ultima_novedad'], ENT_QUOTES, 'UTF-8')
                                                : 'Sin observaciones' ?>
                                        </td>

                                    <td>

    <?php if ($ordenSeleccionada['estado'] === 'Cancelada'): ?>

        <span class="<?= $claseEstadoActividad ?>">
            <?= htmlspecialchars($actividad['estado'], ENT_QUOTES, 'UTF-8') ?>
        </span>

    <?php else: ?>

        <form
            class="form-actualizar-actividad"
            action="/sistema_produccion/modules/productos/ordenes/planificacion/actualizar_estado.php"
            method="POST"
        >

            <input
                type="hidden"
                name="id_actividad"
                value="<?= (int)$actividad['id_actividad'] ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <input type="hidden" name="origen" value="estado-produccion">

            <input
                type="hidden"
                name="id_orden"
                value="<?= (int)$idOrdenSeleccionada ?>"
            >

            <input type="hidden" name="pagina" value="<?= $pagina ?>">

            <input
                type="hidden"
                name="buscar_orden"
                value="<?= htmlspecialchars($buscarOrden, ENT_QUOTES, 'UTF-8') ?>"
            >

            <input
                type="hidden"
                name="filtro_estado"
                value="<?= htmlspecialchars($filtroEstado, ENT_QUOTES, 'UTF-8') ?>"
            >

            <textarea
                name="novedad"
                rows="2"
                maxlength="2000"
                placeholder="Observación o novedad (opcional)"
            ></textarea>

            <div class="controles-estado">

                <select name="estado_nuevo" required>
                    <option value="Pendiente" <?= $actividad['estado'] === 'Pendiente' ? 'selected' : '' ?>>Pendiente</option>
                    <option value="En proceso" <?= $actividad['estado'] === 'En proceso' ? 'selected' : '' ?>>En proceso</option>
                    <option value="Finalizada" <?= $actividad['estado'] === 'Finalizada' ? 'selected' : '' ?>>Finalizada</option>
                    <option value="Cancelada" <?= $actividad['estado'] === 'Cancelada' ? 'selected' : '' ?>>Cancelada</option>
                </select>

                <button type="submit" class="boton">
                    Actualizar
                </button>

            </div>

        </form>

    <?php endif; ?>

</td>

                                    <td>
                                        <a
                                            class="boton boton-secundario"
                                            href="/sistema_produccion/modules/productos/ordenes/planificacion/historial_actividad.php?<?= htmlspecialchars(http_build_query([
    'id_actividad' => (int)$actividad['id_actividad'],
    'origen' => 'estado-produccion',
    'id_orden' => $idOrdenSeleccionada,
    'buscar' => $buscarOrden,
    'estado' => $filtroEstado,
    'pagina' => $pagina
]), ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                            Ver historial
                                        </a>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>
                </div>

            <?php else: ?>

                <p>Esta orden todavía no tiene actividades programadas.</p>

            <?php endif; ?>

            <div class="acciones">
                <a
                    class="boton boton-secundario"
                    href="estado-produccion.php?buscar=<?= urlencode($buscarOrden) ?>&estado=<?= urlencode($filtroEstado) ?>&pagina=<?= (int)$pagina ?>&id_orden=<?= (int)$orden['id_orden'] ?>#detalle-actividades"
                         >
                    Ver actividades
                </a>
            </div>

        </div>

    <?php elseif ($idOrdenSeleccionada): ?>

        <p>No se encontró la orden seleccionada.</p>

    <?php else: ?>

        <p>
            Selecciona el botón «Ver actividades» de una orden
            para consultar sus actividades programadas.
        </p>

    <?php endif; ?>

</div>

            </section>
        </main>
    </div>

    <script>
document.addEventListener('DOMContentLoaded', function () {

    const parametros = new URLSearchParams(window.location.search);

    if (parametros.has('id_orden')) {

        const detalle = document.getElementById('detalle-actividades');

        if (detalle) {
            detalle.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    }

});
</script>

</body>
</html>
