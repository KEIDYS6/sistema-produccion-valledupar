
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

// Consultar órdenes disponibles para planificar
$consultaOrdenes = $conexion->query("
    SELECT
        o.id_orden,
        o.codigo_orden,
        p.nombre AS nombre_producto
    FROM ordenes_produccion o
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
    WHERE o.estado IN ('Pendiente', 'En proceso')
    ORDER BY o.id_orden DESC
");

$ordenesDisponibles = $consultaOrdenes->fetchAll();

// Buscar actividades por orden o producto
$buscarOrden = trim($_GET['buscar_orden'] ?? '');

// Filtro por estado de actividad
$filtroEstadoActividad = $_GET['filtro_estado'] ?? 'activas';

$filtrosPermitidos = [
    'activas',
    'Finalizada',
    'Cancelada',
    'todas'
];

if (!in_array($filtroEstadoActividad, $filtrosPermitidos, true)) {
    $filtroEstadoActividad = 'activas';
}

// Configuración de paginación
$porPagina = 10;
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

// Construir filtros de búsqueda y estado
$condiciones = [];
$parametrosFiltro = [];

if ($buscarOrden !== '') {

    $condiciones[] = "
        (
            o.codigo_orden LIKE :buscar_codigo
            OR p.nombre LIKE :buscar_producto
        )
    ";

    $parametrosFiltro[':buscar_codigo'] = '%' . $buscarOrden . '%';
    $parametrosFiltro[':buscar_producto'] = '%' . $buscarOrden . '%';
}

// Aplicar filtro de estado
if ($filtroEstadoActividad === 'activas') {

    $condiciones[] = "a.estado IN ('Pendiente', 'En proceso')";

} elseif ($filtroEstadoActividad === 'Finalizada') {

    $condiciones[] = "a.estado = 'Finalizada'";

} elseif ($filtroEstadoActividad === 'Cancelada') {

    $condiciones[] = "a.estado = 'Cancelada'";
}

// Construir cláusula WHERE
$filtroSQL = '';

if (!empty($condiciones)) {
    $filtroSQL = 'WHERE ' . implode(' AND ', $condiciones);
}

// Consultar total de actividades
$sqlTotal = "
    SELECT COUNT(*)
    FROM actividades_produccion a
    INNER JOIN ordenes_produccion o
        ON a.id_orden = o.id_orden
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
    $filtroSQL
";

$consultaTotal = $conexion->prepare($sqlTotal);

foreach ($parametrosFiltro as $clave => $valor) {
    $consultaTotal->bindValue($clave, $valor);
}

$consultaTotal->execute();

$totalActividades = (int)$consultaTotal->fetchColumn();

// Calcular páginas
$totalPaginas = max(1, (int)ceil($totalActividades / $porPagina));

if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
}

$inicio = ($pagina - 1) * $porPagina;

// Consultar actividades de la página actual
$sqlActividades = "
    SELECT
        a.id_actividad,
        a.nombre_actividad,
        a.descripcion,
        a.fecha_inicio_prevista,
        a.fecha_fin_prevista,
        a.estado,
        a.prioridad,
        o.estado AS estado_orden,
        o.codigo_orden,
        p.nombre AS nombre_producto,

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
    INNER JOIN ordenes_produccion o
        ON a.id_orden = o.id_orden
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
    $filtroSQL
    ORDER BY a.id_actividad DESC
    LIMIT :limite OFFSET :inicio
";
$consultaActividades = $conexion->prepare($sqlActividades);

foreach ($parametrosFiltro as $clave => $valor) {
    $consultaActividades->bindValue($clave, $valor);
}

$consultaActividades->bindValue(':limite', $porPagina, PDO::PARAM_INT);
$consultaActividades->bindValue(':inicio', $inicio, PDO::PARAM_INT);

$consultaActividades->execute();

$actividades = $consultaActividades->fetchAll();

?>


<!DOCTYPE html>
<html lang="es">
    <style>
    .paginacion-actividades a.boton.boton-secundario:hover {
        background-color: #d3e4d9 !important;
        color: #183d35 !important;
    }
</style>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Planificación - ProduControl</title>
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
                <a href="planificacion.php" class="activo">Planificación</a>
                <a href="estado-produccion.php">Estado de producción</a>
                <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>
                <a href="usuarios.php">Usuarios</a>
                <?php endif; ?>  
                <a href="cerrar_sesion.php">Cerrar sesión</a>
            </nav>
        </aside>

        <main class="area-principal">

            <header class="barra-superior">
                <p>Mi empresa / Planificación</p>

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

                <span class="etiqueta">Organización del trabajo</span>
                <h1>Planificación de producción</h1>

                <p class="descripcion">
                    Organiza las actividades necesarias para cumplir las órdenes de producción.
                </p>

                <div class="formulario">

                    <h2>Programar una actividad</h2>

                    <form action="/sistema_produccion/modules/productos/ordenes/planificacion/guardar_actividad.php" method="POST">
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >
                        <div class="campos">

<div class="campo">

    <label for="orden_busqueda">Orden de producción</label>

    <div class="selector-orden" id="selectorOrden">

        <div class="control-selector-orden">

            <input
                type="text"
                id="orden_busqueda"
                placeholder="Seleccione o busque una orden..."
                autocomplete="off"
            >

            <button
                type="button"
                id="abrirListaOrdenes"
                aria-label="Mostrar órdenes"
            >
                ▾
            </button>

        </div>

        <div class="lista-ordenes" id="listaOrdenes" hidden>

            <?php foreach ($ordenesDisponibles as $orden): ?>

                <button
                    type="button"
                    class="opcion-orden"
                    data-id="<?= (int)$orden['id_orden'] ?>"
                    data-text="<?= htmlspecialchars(
                        $orden['codigo_orden'] . ' - ' . $orden['nombre_producto'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >
                    <?= htmlspecialchars(
                        $orden['codigo_orden'] . ' - ' . $orden['nombre_producto'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </button>

            <?php endforeach; ?>

            <div class="sin-resultados" hidden>
                No se encontraron órdenes.
            </div>

        </div>

    </div>

    <input type="hidden" name="id_orden" id="id_orden">

</div>


                            <div class="campo">
    <label for="nombre_actividad">Nombre de la actividad</label>
    <input
        type="text"
        id="nombre_actividad"
        name="nombre_actividad"
        placeholder="Ejemplo: Corte de material"
        required
    >
</div>

                           <div class="campo">
    <label for="fecha_inicio_prevista">Fecha de inicio prevista</label>
    <input
        type="date"
        id="fecha_inicio_prevista"
        name="fecha_inicio_prevista"
        min="<?= date('Y-m-d') ?>"
        required
    >
</div>

<div class="campo">
    <label for="fecha_fin_prevista">Fecha de finalización prevista</label>
    <input
        type="date"
        id="fecha_fin_prevista"
        name="fecha_fin_prevista"
        min="<?= date('Y-m-d') ?>"
        required
    >
</div>



                            <div class="campo">
                                <label for="prioridad">Prioridad</label>
                               <select id="prioridad" name="prioridad" required>
                                    <option value="">Seleccione una prioridad</option>
                                    <option value="Alta">Alta</option>
                                    <option value="Media">Media</option>
                                    <option value="Baja">Baja</option>
                                </select>
                            </div>

                        </div>


                        <div class="campo">
    <label for="descripcion">Descripción de la actividad</label>
    <textarea
        id="descripcion"
        name="descripcion"
        rows="3"
        placeholder="Describe brevemente las tareas que se deben realizar..."
    ></textarea>
</div>

                        <div class="acciones">
                            <button type="submit" class="boton">
                                Guardar actividad
                            </button>

                            <button type="reset" class="boton boton-secundario">
                                Limpiar
                            </button>
                        </div>

                    </form>
                </div>

                <div class="seccion">

                    <div class="encabezado-seccion">
                        <h2>Actividades programadas</h2>
                    </div>
<form method="GET" action="planificacion.php" class="busqueda-actividades">

    <div class="campo">
        <label for="buscar_orden">Buscar actividades por orden o producto</label>

        <input
            type="text"
            id="buscar_orden"
            name="buscar_orden"
            placeholder="Ejemplo: OP-001 o Estantería"
            value="<?= htmlspecialchars($buscarOrden, ENT_QUOTES, 'UTF-8') ?>"
        >
    </div>

    <div class="campo">
        <label for="filtro_estado">Filtrar por estado</label>

        <select id="filtro_estado" name="filtro_estado">

            <option value="activas"
                <?= $filtroEstadoActividad === 'activas' ? 'selected' : '' ?>>
                Pendientes y en proceso
            </option>

            <option value="Finalizada"
                <?= $filtroEstadoActividad === 'Finalizada' ? 'selected' : '' ?>>
                Finalizadas
            </option>

            <option value="Cancelada"
                <?= $filtroEstadoActividad === 'Cancelada' ? 'selected' : '' ?>>
                Canceladas
            </option>

            <option value="todas"
                <?= $filtroEstadoActividad === 'todas' ? 'selected' : '' ?>>
                Todos los estados
            </option>

        </select>
    </div>

    <button type="submit" class="boton">
        Buscar
    </button>

    <a href="planificacion.php" class="boton boton-secundario">
        Limpiar filtros
    </a>

</form>
        <div class="tabla-contenedor">
<table>
    <thead>
        <tr>
            <th>Orden</th>
            <th>Actividad</th>
            <th>Descripción actividad</th>
            <th>Fechas previstas</th>
            <th>Prioridad</th>
            <th>Estado</th>
            <th>Última observación</th>
            <th>Historial</th>
    </thead>

    <tbody>
        <?php if (!empty($actividades)): ?>

            <?php foreach ($actividades as $actividad): ?>

                <?php
                $fechaInicio = !empty($actividad['fecha_inicio_prevista'])
                    ? date('d/m/Y', strtotime($actividad['fecha_inicio_prevista']))
                    : 'Sin definir';

                $fechaFin = !empty($actividad['fecha_fin_prevista'])
                    ? date('d/m/Y', strtotime($actividad['fecha_fin_prevista']))
                    : 'Sin definir';

                $claseEstado = 'estado';

                if ($actividad['estado'] === 'Pendiente') {
                    $claseEstado .= ' estado-pendiente';
                } elseif ($actividad['estado'] === 'En proceso') {
                    $claseEstado .= ' estado-proceso';
                } elseif ($actividad['estado'] === 'Cancelada') {
                    $claseEstado .= ' estado-cancelada';
                }
                ?>

                <tr>
                    <td>
                        <strong><?= htmlspecialchars($actividad['codigo_orden']) ?></strong><br>
                        <small><?= htmlspecialchars($actividad['nombre_producto']) ?></small>
                    </td>

                    <td>
    <?= htmlspecialchars($actividad['nombre_actividad'], ENT_QUOTES, 'UTF-8') ?>
</td>

<td style="max-width: 280px; white-space: normal; overflow-wrap: anywhere;">
    <?= !empty($actividad['descripcion'])
        ? htmlspecialchars($actividad['descripcion'], ENT_QUOTES, 'UTF-8')
        : 'Sin descripción' ?>
</td>

                    <td>
                        Inicio: <?= $fechaInicio ?><br>
                        Fin: <?= $fechaFin ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($actividad['prioridad']) ?>
                    </td>

                    <td>

    <?php if ($actividad['estado_orden'] === 'Cancelada'): ?>

        <span class="<?= $claseEstado ?>">
            <?= htmlspecialchars(
                $actividad['estado'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </span>

        <small style="display:block; margin-top:8px; color:#777;">
            Solo consulta
        </small>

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
                value="<?= htmlspecialchars(
                    $_SESSION['csrf_token'],
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <input
                type="hidden"
                name="pagina"
                value="<?= $pagina ?>"
            >

            <input
                type="hidden"
                name="buscar_orden"
                value="<?= htmlspecialchars(
                    $buscarOrden,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >

            <textarea
                name="novedad"
                rows="2"
                maxlength="2000"
                placeholder="Agregar una nueva observación..."
            ></textarea>

            <div class="controles-estado">

                <select name="estado_nuevo" required>

                    <option value="Pendiente"
                        <?= $actividad['estado'] === 'Pendiente' ? 'selected' : '' ?>>
                        Pendiente
                    </option>

                    <option value="En proceso"
                        <?= $actividad['estado'] === 'En proceso' ? 'selected' : '' ?>>
                        En proceso
                    </option>

                    <option value="Finalizada"
                        <?= $actividad['estado'] === 'Finalizada' ? 'selected' : '' ?>>
                        Finalizada
                    </option>

                    <option value="Cancelada"
                        <?= $actividad['estado'] === 'Cancelada' ? 'selected' : '' ?>>
                        Cancelada
                    </option>

                </select>

                <button type="submit" class="boton">
                    Actualizar
                </button>

            </div>

        </form>

    <?php endif; ?>

</td>
<td>
    <?= !empty($actividad['ultima_novedad'])
        ? htmlspecialchars($actividad['ultima_novedad'], ENT_QUOTES, 'UTF-8')
        : 'Sin observaciones' ?>
</td>
<td>
    <a
        class="boton boton-secundario"
        href="/sistema_produccion/modules/productos/ordenes/planificacion/historial_actividad.php?id_actividad=<?= (int)$actividad['id_actividad'] ?>"
    >
        Ver historial
    </a>
</td>
                </tr>

            <?php endforeach; ?>

        <?php else: ?>

            <tr>
                <td colspan="8">Todavía no hay actividades registradas.</td>
            </tr>

        <?php endif; ?>
    </tbody>
</table>
                    </div>
<?php
$paginaAnterior = max(1, $pagina - 1);
$paginaSiguiente = min($totalPaginas, $pagina + 1);

$parametrosAnterior = http_build_query([
    'buscar_orden' => $buscarOrden,
    'filtro_estado' => $filtroEstadoActividad,
    'pagina' => $paginaAnterior
]);

$parametrosSiguiente = http_build_query([
    'buscar_orden' => $buscarOrden,
    'filtro_estado' => $filtroEstadoActividad,
    'pagina' => $paginaSiguiente
]);

$desde = $totalActividades > 0 ? $inicio + 1 : 0;
$hasta = min($inicio + $porPagina, $totalActividades);
?>

<div class="paginacion-actividades">

    <span>
        Mostrando <?= $desde ?> - <?= $hasta ?>
        de <?= $totalActividades ?> actividades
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

            </section>
        </main>
    </div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const selector = document.getElementById('selectorOrden');
    const campo = document.getElementById('orden_busqueda');
    const idOrden = document.getElementById('id_orden');
    const lista = document.getElementById('listaOrdenes');
    const boton = document.getElementById('abrirListaOrdenes');
    const mensaje = document.getElementById('mensajeOrden');
    const opciones = Array.from(
        lista.querySelectorAll('.opcion-orden')
    );

    const sinResultados = lista.querySelector('.sin-resultados');
    const formulario = campo.closest('form');
    
    // Validación de fechas de la actividad
const fechaInicio = document.getElementById('fecha_inicio_prevista');
const fechaFin = document.getElementById('fecha_fin_prevista');

fechaInicio.addEventListener('change', function () {

    fechaFin.min = fechaInicio.value;

    if (fechaFin.value && fechaFin.value < fechaInicio.value) {
        fechaFin.value = '';
    }
});

    function normalizar(texto) {
        return texto.toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    }

    function filtrar() {

    const busqueda = normalizar(campo.value);
    let encontrados = 0;

    opciones.forEach(function(opcion) {

        const textoOrden = normalizar(
            opcion.dataset.text || opcion.textContent
        );

        const coincide = textoOrden.includes(busqueda);

        // Mostrar únicamente las coincidencias
        opcion.hidden = !coincide;

        opcion.style.setProperty(
            'display',
            coincide ? 'block' : 'none',
            'important'
        );

        if (coincide) {
            encontrados++;
        }
    });

    sinResultados.hidden = encontrados > 0;

    if (encontrados === 0) {
        sinResultados.textContent = 'No se encontraron órdenes.';
    }

    lista.hidden = false;
}

    function abrirLista() {
        filtrar();
        boton.setAttribute('aria-expanded', 'true');
    }

    function cerrarLista() {
        lista.hidden = true;
        boton.setAttribute('aria-expanded', 'false');
    }

    campo.addEventListener('focus', abrirLista);

    campo.addEventListener('input', function() {

        idOrden.value = '';
        abrirLista();

        mensaje.textContent = 'Selecciona una orden de la lista.';
    });

    boton.addEventListener('click', function() {

        if (lista.hidden) {
            abrirLista();
        } else {
            cerrarLista();
        }

        campo.focus();
    });

    opciones.forEach(function(opcion) {

        opcion.addEventListener('click', function() {

            campo.value = opcion.dataset.text;
            idOrden.value = opcion.dataset.id;

            mensaje.textContent = 'Orden seleccionada correctamente.';

            cerrarLista();
        });

    });

    document.addEventListener('click', function(evento) {

        if (!selector.contains(evento.target)) {
            cerrarLista();
        }

    });

    formulario.addEventListener('submit', function(evento) {

        if (!idOrden.value) {

            evento.preventDefault();

            mensaje.textContent = 'Debes seleccionar una orden válida.';

            campo.focus();
            abrirLista();
        }

    });

    campo.addEventListener('keydown', function(evento) {

        if (evento.key === 'Escape') {
            cerrarLista();
        }

    });

    formulario.addEventListener('reset', function() {

        setTimeout(function() {
            campo.value = '';
            idOrden.value = '';
            cerrarLista();
            mensaje.textContent = 'Selecciona una orden o escribe para buscarla.';
        }, 0);

    });

});
</script>

</body>
</html>

</script>

</body>
</html>
