
<?php
require_once __DIR__ . '/../../../../includes/auth.php';

exigirAutenticacion();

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

foreach ($consultaEstados->fetchAll(PDO::FETCH_ASSOC) as $fila) {
    if (array_key_exists($fila['estado'], $conteoEstados)) {
        $conteoEstados[$fila['estado']] = (int)$fila['total'];
    }
}

// Calcular órdenes activas
$ordenesActivas =
    $conteoEstados['Pendiente'] +
    $conteoEstados['En proceso'];

// Consultar avance general excluyendo órdenes canceladas
$consultaAvance = $conexion->query("
    SELECT
        COUNT(a.id_actividad) AS total_actividades,
        COALESCE(
            SUM(
                CASE
                    WHEN a.estado = 'Finalizada' THEN 1
                    ELSE 0
                END
            ), 0
        ) AS actividades_finalizadas
    FROM actividades_produccion a
    INNER JOIN ordenes_produccion o
        ON a.id_orden = o.id_orden
    WHERE o.estado <> 'Cancelada'
      AND a.estado <> 'Cancelada'
");

$datosAvance = $consultaAvance->fetch(PDO::FETCH_ASSOC);

$totalActividades = (int)$datosAvance['total_actividades'];
$actividadesFinalizadas = (int)$datosAvance['actividades_finalizadas'];

$porcentajeAvance = $totalActividades > 0
    ? round(($actividadesFinalizadas / $totalActividades) * 100)
    : 0;

    // Consultar las 5 órdenes más recientes con información completa
$consultaRecientes = $conexion->query("
    SELECT
        o.id_orden,
        o.codigo_orden,
        p.codigo_producto,
        p.nombre AS nombre_producto,
        p.unidad_medida,
        o.fecha_inicio_prevista,
        o.fecha_fin_prevista,
        o.cantidad,
        o.estado,
        o.observaciones,
        o.fecha_creacion,
        uc.nombre_completo AS usuario_creacion,
        o.motivo_cancelacion,
        o.fecha_cancelacion,
        ux.nombre_completo AS usuario_cancelacion

    FROM ordenes_produccion o

    INNER JOIN productos p
        ON o.id_producto = p.id_producto

    LEFT JOIN usuarios uc
        ON o.id_usuario_creacion = uc.id_usuario

    LEFT JOIN usuarios ux
        ON o.id_usuario_cancelacion = ux.id_usuario

    ORDER BY o.id_orden DESC
    LIMIT 5
");

$ordenesRecientes = $consultaRecientes->fetchAll(PDO::FETCH_ASSOC);


// Preparar actividades de las órdenes recientes
$actividadesPorOrden = [];

foreach ($ordenesRecientes as $orden) {
    $actividadesPorOrden[(int)$orden['id_orden']] = [];
}

if (!empty($ordenesRecientes)) {

    $idsOrdenes = array_map(
        'intval',
        array_column($ordenesRecientes, 'id_orden')
    );

    $marcadores = implode(
        ',',
        array_fill(0, count($idsOrdenes), '?')
    );

    $sqlActividadesRecientes = "
        SELECT
            a.id_orden,
            a.nombre_actividad,
            a.descripcion,
            a.estado,
            a.prioridad,
            a.fecha_inicio_prevista,
            a.fecha_fin_prevista,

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
        WHERE a.id_orden IN ($marcadores)
        ORDER BY a.id_orden, a.id_actividad ASC
    ";

    $consultaActividadesRecientes = $conexion->prepare(
        $sqlActividadesRecientes
    );

    $consultaActividadesRecientes->execute($idsOrdenes);

    foreach (
        $consultaActividadesRecientes->fetchAll(PDO::FETCH_ASSOC)
        as $actividad
    ) {

        $idOrden = (int)$actividad['id_orden'];

        $actividadesPorOrden[$idOrden][] = $actividad;
    }
}
?>


<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel principal - ProduControl</title>
    <link rel="stylesheet" href="../../estilos.css">
</head>
<body>

    <div class="contenedor">

        <aside class="menu-lateral">
            <div class="logo">ProduControl</div>
            <div class="eslogan">PLANIFICA - AGILIZA - PRODUCE</div>

            <p class="titulo-menu">Espacio de trabajo</p>

            <nav>
                <a href="panel.php" class="activo">Panel principal</a>
                <a href="productos.php">Productos</a>
                <a href="ordenes.php">Órdenes de producción</a>
                <a href="planificacion.php">Planificación</a>
                <a href="estado-produccion.php">Estado de producción</a>
                <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>
    <a href="usuarios.php">Usuarios</a>
<?php endif; ?>
                <a href="cerrar_sesion.php">Cerrar sesión</a>
            </nav>
        </aside>

        <main class="area-principal">

            <header class="barra-superior">
                <p>Mi empresa / Panel principal</p>        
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

                <span class="etiqueta">Resumen general</span>
                <h1>Tu producción, bajo control.</h1>

                <p class="descripcion">
                    Esto es lo que está pasando hoy en tu planta.
                </p>

                <div class="resumen">

    <article class="tarjeta">
        <p>Órdenes activas</p>
        <h2><?= $ordenesActivas ?></h2>
        <small><?= $conteoEstados['Pendiente'] ?> pendientes de iniciar</small>
    </article>

    <article class="tarjeta">
    <p>Órdenes canceladas</p>
    <h2><?= $conteoEstados['Cancelada'] ?></h2>
    <small>Órdenes que no continúan en producción</small>
</article>

    <article class="tarjeta">
        <p>En proceso</p>
        <h2><?= $conteoEstados['En proceso'] ?></h2>
        <small>Órdenes en producción</small>
    </article>

    <article class="tarjeta">
        <p>Completadas</p>
        <h2><?= $conteoEstados['Finalizada'] ?></h2>
        <small>Órdenes finalizadas</small>
    </article>

    <article class="tarjeta">
        <p>Avance de producción</p>
        <h2><?= $porcentajeAvance ?>%</h2>
        <small>
            <?= $actividadesFinalizadas ?> de <?= $totalActividades ?>
            actividades finalizadas
        </small>
    </article>

</div>

                <div class="seccion">
                    <div class="encabezado-seccion">
                        <h2>Órdenes recientes</h2>
                        <a href="ordenes.php" class="boton">
                            Ver órdenes
                        </a>
                    </div>

                    <div class="tabla-contenedor">
                        <table>
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Producto</th>
                                    <th>Fecha de inicio</th>
                                    <th>Cantidad</th>
                                    <th>Estado</th>
                                    <th>Resumen</th>
                                </tr>
                            </thead>

                            <tbody>

    <?php if (!empty($ordenesRecientes)): ?>

        <?php foreach ($ordenesRecientes as $orden): ?>

            <?php
            $claseEstadoOrden = 'estado';

            if ($orden['estado'] === 'Pendiente') {
                $claseEstadoOrden .= ' estado-pendiente';

            } elseif ($orden['estado'] === 'En proceso') {
                $claseEstadoOrden .= ' estado-proceso';

            } elseif ($orden['estado'] === 'Finalizada') {
                $claseEstadoOrden .= ' estado-finalizada';

            } elseif ($orden['estado'] === 'Cancelada') {
                $claseEstadoOrden .= ' estado-cancelada';
            }

            $fechaOrden = !empty($orden['fecha_inicio_prevista'])
                ? date('d/m/Y', strtotime($orden['fecha_inicio_prevista']))
                : 'Sin definir';
            ?>

            <tr>
                <td>
                   <?= htmlspecialchars($orden['codigo_orden'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
                    <?= htmlspecialchars($orden['nombre_producto'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
                    <?= $fechaOrden ?>
                </td>

                <td>
                    <?= number_format((float)$orden['cantidad'], 2, ',', '.') ?>
                </td>

                <td>
                    <span class="<?= $claseEstadoOrden ?>">
                        <?= htmlspecialchars($orden['estado'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </td>

                <td>
                    <button
                        type="button"
                        class="boton boton-secundario"
                        onclick="abrirResumenOrden(<?= (int)$orden['id_orden'] ?>)"
                    >
                        Resumen
                    </button>
                </td>
            </tr>

        <?php endforeach; ?>

    <?php else: ?>

        <tr>
            <td colspan="6">
                Todavía no hay órdenes de producción registradas.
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

<?php

// Preparar los datos de las órdenes y sus actividades
$datosResumenOrdenes = [];

foreach ($ordenesRecientes as $ordenResumen) {

    $id = (int)$ordenResumen['id_orden'];

    $ordenResumen['actividades'] =
        $actividadesPorOrden[$id] ?? [];

    $datosResumenOrdenes[] = $ordenResumen;
}

?>

<!-- Ventana emergente de resumen de orden -->
<div id="modalResumenOrden" style="
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.55);
    justify-content: center;
    align-items: center;
    z-index: 99999;
    padding: 20px;
    box-sizing: border-box;
">

    <div style="
        background: white;
        width: 100%;
        max-width: 950px;
        max-height: 90vh;
        overflow-y: auto;
        padding: 28px;
        border-radius: 12px;
        box-shadow: 0 10px 35px rgba(0,0,0,0.2);
        box-sizing: border-box;
    ">

        <div style="
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        ">

            <div>
                <span class="etiqueta">Consulta de producción</span>
                <h2 id="resumenTitulo">Resumen de orden</h2>
            </div>

            <button
                type="button"
                class="boton boton-secundario"
                onclick="cerrarResumenOrden()"
            >
                Cerrar ✕
            </button>

        </div>

        <div id="resumenOrdenContenido"></div>

        <div class="acciones" style="margin-top: 25px;">

            <a
                href="#"
                id="enlacePlanificacionResumen"
                class="boton boton-secundario"
            >
                Ver planificación
            </a>

            <a
                href="#"
                id="enlaceSeguimientoResumen"
                class="boton"
            >
                Ver seguimiento
            </a>

        </div>

    </div>

</div>

<!-- Datos de las órdenes -->
<script type="application/json" id="datosResumenOrdenes"><?=
    json_encode(
        $datosResumenOrdenes,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_AMP |
        JSON_HEX_QUOT |
        JSON_UNESCAPED_UNICODE
    ) ?: '[]'
?></script>

<script>

const datosResumenOrdenes = JSON.parse(
    document.getElementById('datosResumenOrdenes').textContent
);

// Escapar información antes de mostrarla
function escaparResumen(valor) {

    return String(valor ?? '').replace(/[&<>"']/g, function(caracter) {

        const caracteres = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };

        return caracteres[caracter];
    });
}

// Formatear fechas
function formatoFechaResumen(fecha) {

    if (!fecha) {
        return 'Sin definir';
    }

    const partes = String(fecha).split(' ');
    const fechaPartes = partes[0].split('-');

    if (fechaPartes.length !== 3) {
        return fecha;
    }

    const fechaFormateada =
        fechaPartes[2] + '/' +
        fechaPartes[1] + '/' +
        fechaPartes[0];

    return fechaFormateada +
        (partes[1] ? ' ' + partes[1].substring(0, 5) : '');
}

// Obtener clase visual del estado
function claseEstadoResumen(estado) {

    const clases = {
        'Pendiente': 'estado estado-pendiente',
        'En proceso': 'estado estado-proceso',
        'Finalizada': 'estado estado-finalizada',
        'Cancelada': 'estado estado-cancelada'
    };

    return clases[estado] || 'estado';
}

// Abrir resumen de una orden
function abrirResumenOrden(idOrden) {

    const orden = datosResumenOrdenes.find(function(item) {
        return Number(item.id_orden) === Number(idOrden);
    });

    if (!orden) {
        alert('No fue posible encontrar la información de esta orden.');
        return;
    }

    document.getElementById('resumenTitulo').textContent =
        'Resumen ' + orden.codigo_orden;

    const actividades = orden.actividades || [];

    const totalActivas = actividades.filter(function(a) {
        return a.estado !== 'Cancelada';
    });

    const finalizadas = totalActivas.filter(function(a) {
        return a.estado === 'Finalizada';
    }).length;

    const porcentaje = totalActivas.length > 0
        ? Math.round((finalizadas / totalActivas.length) * 100)
        : 0;

    let contenido = `
        <div class="seccion">

            <div class="encabezado-seccion">
                <h2>Información general</h2>

                <span class="${claseEstadoResumen(orden.estado)}">
                    ${escaparResumen(orden.estado)}
                </span>
            </div>

            <div style="
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
                gap: 18px;
                margin-bottom: 22px;
            ">

                <div>
                    <strong>Producto</strong>
                    <p>${escaparResumen(orden.nombre_producto)}</p>
                </div>

                <div>
                    <strong>Código del producto</strong>
                    <p>${escaparResumen(orden.codigo_producto)}</p>
                </div>

                <div>
                    <strong>Cantidad solicitada</strong>
                    <p>
                        ${escaparResumen(
                            Number(orden.cantidad).toLocaleString('es-CO')
                        )}
                        ${escaparResumen(orden.unidad_medida || '')}
                    </p>
                </div>

                <div>
                    <strong>Fecha de inicio</strong>
                    <p>${formatoFechaResumen(orden.fecha_inicio_prevista)}</p>
                </div>

                <div>
                    <strong>Fecha de finalización</strong>
                    <p>${formatoFechaResumen(orden.fecha_fin_prevista)}</p>
                </div>

                <div>
                    <strong>Registrada por</strong>
                    <p>${escaparResumen(orden.usuario_creacion || 'No registrado')}</p>
                </div>

                <div>
                    <strong>Fecha de creación</strong>
                    <p>${formatoFechaResumen(orden.fecha_creacion)}</p>
                </div>

            </div>

            <div>
                <strong>Observaciones de la orden</strong>

                <p style="white-space: pre-wrap; margin-top: 8px;">
                    ${escaparResumen(orden.observaciones || 'Sin observaciones')}
                </p>
            </div>

        </div>
    `;

    // Información de cancelación
    if (orden.estado === 'Cancelada') {

        contenido += `
            <div class="seccion" style="
                background: #fff5f5;
                padding: 18px;
                border-left: 4px solid #b23b3b;
                border-radius: 8px;
                margin-top: 18px;
            ">

                <h2>Información de cancelación</h2>

                <p>
                    <strong>Motivo:</strong><br>
                    ${escaparResumen(
                        orden.motivo_cancelacion || 'Sin motivo registrado'
                    )}
                </p>

                <p>
                    <strong>Cancelada por:</strong><br>
                    ${escaparResumen(
                        orden.usuario_cancelacion || 'No registrado'
                    )}
                </p>

                <p>
                    <strong>Fecha de cancelación:</strong><br>
                    ${formatoFechaResumen(orden.fecha_cancelacion)}
                </p>

            </div>
        `;
    }

    // Avance de producción
    contenido += `
        <div class="seccion" style="margin-top: 20px;">

            <h2>Avance de producción</h2>

            ${
                orden.estado === 'Cancelada'
                ? '<p>Orden cancelada. No participa en el avance de producción.</p>'
                : `
                    <h2>${porcentaje}%</h2>

                    <div class="progreso">
                        <span style="width: ${porcentaje}%;"></span>
                    </div>

                    <p class="descripcion">
                        ${finalizadas} de ${totalActivas.length}
                        actividades no canceladas finalizadas.
                    </p>
                `
            }

        </div>
    `;

    // Actividades de producción
    contenido += `
        <div class="seccion" style="margin-top: 20px;">

            <h2>Actividades de producción</h2>
    `;

    if (actividades.length > 0) {

        contenido += `
            <div class="tabla-contenedor">

                <table>

                    <thead>
                        <tr>
                            <th>Actividad</th>
                            <th>Descripción</th>
                            <th>Prioridad</th>
                            <th>Estado</th>
                            <th>Última observación</th>
                        </tr>
                    </thead>

                    <tbody>
        `;

        actividades.forEach(function(actividad) {

            contenido += `
                <tr>

                    <td>
                        ${escaparResumen(actividad.nombre_actividad)}
                    </td>

                    <td style="white-space: pre-wrap;">
                        ${escaparResumen(
                            actividad.descripcion || 'Sin descripción'
                        )}
                    </td>

                    <td>
                        ${escaparResumen(actividad.prioridad)}
                    </td>

                    <td>
                        <span class="${claseEstadoResumen(actividad.estado)}">
                            ${escaparResumen(actividad.estado)}
                        </span>
                    </td>

                    <td style="white-space: pre-wrap;">
                        ${escaparResumen(
                            actividad.ultima_novedad || 'Sin observaciones'
                        )}
                    </td>

                </tr>
            `;

        });

        contenido += `
                    </tbody>
                </table>

            </div>
        `;

    } else {

        contenido += `
            <p>Esta orden todavía no tiene actividades programadas.</p>
        `;
    }

    contenido += '</div>';

    document.getElementById('resumenOrdenContenido').innerHTML =
        contenido;

    // Enlaces a los módulos existentes
    document.getElementById('enlacePlanificacionResumen').href =
        'planificacion.php?buscar_orden=' +
        encodeURIComponent(orden.codigo_orden);

    document.getElementById('enlaceSeguimientoResumen').href =
        'estado-produccion.php?id_orden=' +
        encodeURIComponent(orden.id_orden) +
        '#detalle-actividades';

    // Mostrar ventana
    document.getElementById('modalResumenOrden').style.display = 'flex';

    document.body.style.overflow = 'hidden';
}

// Cerrar resumen
function cerrarResumenOrden() {

    document.getElementById('modalResumenOrden').style.display = 'none';

    document.body.style.overflow = '';
}

// Cerrar haciendo clic fuera
document.getElementById('modalResumenOrden').addEventListener(
    'click',
    function(evento) {

        if (evento.target === this) {
            cerrarResumenOrden();
        }

    }
);

// Cerrar con Escape
document.addEventListener('keydown', function(evento) {

    if (evento.key === 'Escape') {
        cerrarResumenOrden();
    }

});

</script>

</body>
</html>
