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

// Consultar productos activos
$consultaProductos = $conexion->query("
    SELECT id_producto, codigo_producto, nombre, unidad_medida
    FROM productos
    WHERE estado = 'Activo'
    ORDER BY nombre ASC
");

$productos = $consultaProductos->fetchAll();

// Generar código de orden
$consultaUltimaOrden = $conexion->query("
    SELECT MAX(id_orden) AS ultimo_id
    FROM ordenes_produccion
");

$ultimoId = (int)$consultaUltimaOrden->fetchColumn();
$siguienteId = $ultimoId + 1;

$codigoOrden = 'OP-' . str_pad($siguienteId, 3, '0', STR_PAD_LEFT);

// Buscar órdenes por código o producto
$busquedaOrden = trim($_GET['buscar_orden'] ?? '');
$filtroEstadoOrden = trim($_GET['estado_orden'] ?? '');

// Estados permitidos para filtrar
$estadosValidos = [
    'Pendiente',
    'En proceso',
    'Finalizada',
    'Cancelada'
];

if (!in_array($filtroEstadoOrden, $estadosValidos, true)) {
    $filtroEstadoOrden = '';
}

// Construir filtros
$condiciones = [];
$parametros = [];

if ($busquedaOrden !== '') {
    $condiciones[] = "
        (
            o.codigo_orden LIKE :buscar_codigo
            OR p.nombre LIKE :buscar_producto
        )
    ";

    $parametros[':buscar_codigo'] = '%' . $busquedaOrden . '%';
    $parametros[':buscar_producto'] = '%' . $busquedaOrden . '%';
}

if ($filtroEstadoOrden !== '') {
    $condiciones[] = "o.estado = :estado";
    $parametros[':estado'] = $filtroEstadoOrden;
}

$filtroSQL = '';

if (!empty($condiciones)) {
    $filtroSQL = 'WHERE ' . implode(' AND ', $condiciones);
}

// Configurar paginación
$porPaginaOrden = 10;
$paginaOrden = max(1, (int)($_GET['pagina'] ?? 1));

// Consultar total de órdenes
$sqlTotalOrdenes = "
    SELECT COUNT(*)
    FROM ordenes_produccion o
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
    $filtroSQL
";

$consultaTotalOrdenes = $conexion->prepare($sqlTotalOrdenes);

foreach ($parametros as $clave => $valor) {
    $consultaTotalOrdenes->bindValue($clave, $valor);
}

$consultaTotalOrdenes->execute();

$totalOrdenes = (int)$consultaTotalOrdenes->fetchColumn();

// Calcular páginas
$totalPaginasOrden = max(
    1,
    (int)ceil($totalOrdenes / $porPaginaOrden)
);

$paginaOrden = min($paginaOrden, $totalPaginasOrden);

$inicioOrden = ($paginaOrden - 1) * $porPaginaOrden;

// Consultar órdenes de la página actual
$sqlOrdenes = "
    SELECT
        o.id_orden,
        o.codigo_orden,
        p.nombre AS nombre_producto,
        o.cantidad,
        o.fecha_inicio_prevista,
        o.estado
    FROM ordenes_produccion o
    INNER JOIN productos p
        ON o.id_producto = p.id_producto
    $filtroSQL
    ORDER BY o.id_orden DESC
    LIMIT :limite OFFSET :inicio
";

$consultaOrdenes = $conexion->prepare($sqlOrdenes);

foreach ($parametros as $clave => $valor) {
    $consultaOrdenes->bindValue($clave, $valor);
}

$consultaOrdenes->bindValue(':limite', $porPaginaOrden, PDO::PARAM_INT);
$consultaOrdenes->bindValue(':inicio', $inicioOrden, PDO::PARAM_INT);

$consultaOrdenes->execute();

$ordenes = $consultaOrdenes->fetchAll(PDO::FETCH_ASSOC);

// Preparar mensajes de confirmación y error
$mensaje = '';
$tipoMensaje = '';

if (isset($_GET['guardado'])) {

    $mensaje = '¡Orden de producción guardada correctamente!';
    $tipoMensaje = 'exito';

} elseif (isset($_GET['cancelada'])) {

    $mensaje = 'La orden fue cancelada correctamente. Se registró el motivo y se actualizaron las actividades correspondientes.';
    $tipoMensaje = 'exito';

} elseif (isset($_GET['error'])) {

    $tipoMensaje = 'error';

    switch ($_GET['error']) {

        case 'campos':
            $mensaje = 'Por favor, complete todos los campos obligatorios.';
            break;

        case 'fechas':
            $mensaje = 'La fecha de finalización no puede ser anterior a la fecha de inicio.';
            break;
            
            case 'cantidad':
    $mensaje = 'La cantidad solicitada debe ser un número entero mayor o igual a 1.';
    break;

        case 'producto':
            $mensaje = 'El producto seleccionado no existe o está inactivo.';
            break;

        case 'duplicado':
            $mensaje = 'El código de la orden ya existe. Intente nuevamente.';
            break;

        case 'solicitud':
            $mensaje = 'La solicitud no es válida. Actualiza la página e intenta nuevamente.';
            break;

        case 'motivo_largo':
            $mensaje = 'El motivo de cancelación no puede superar los 2.000 caracteres.';
            break;

        case 'estado_cancelacion':
            $mensaje = 'Esta orden no puede cancelarse porque ya está finalizada o cancelada.';
            break;

        case 'no_encontrado':
            $mensaje = 'No se encontró la orden seleccionada.';
            break;

        default:
            $mensaje = 'No fue posible realizar la operación. Intente nuevamente.';
            break;
    }
}

?>


<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Órdenes de producción - ProduControl</title>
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
                <a href="ordenes.php" class="activo">Órdenes de producción</a>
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
                <p>Mi empresa / Órdenes de producción</p>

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

                <span class="etiqueta">Gestión de producción</span>
                <h1>Órdenes de producción</h1>

                <p class="descripcion">
                    Registra las órdenes y consulta los productos que se deben fabricar.
                </p>

                <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>

                <div class="formulario">

                    <h2>Crear orden de producción</h2>
<?php if ($mensaje !== ''): ?>
    <div style="
        padding: 14px;
        margin-bottom: 20px;
        border-radius: 6px;
        background: <?= $tipoMensaje === 'exito' ? '#d4edda' : '#f8d7da' ?>;
        color: <?= $tipoMensaje === 'exito' ? '#155724' : '#721c24' ?>;
        border: 1px solid <?= $tipoMensaje === 'exito' ? '#c3e6cb' : '#f5c6cb' ?>;
    ">
        <?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>
                    <form action="/sistema_produccion/modules/productos/ordenes/guardar_orden.php" method="post">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >
                        <div class="campos">

                            <div class="campo">
                             <label for="codigo_orden">Código de la orden</label>
                                  <input
                                  type="text"
                                  id="codigo_orden"
                                 name="codigo_orden"
                                 value="<?= htmlspecialchars($codigoOrden, ENT_QUOTES, 'UTF-8') ?>"
                                    readonly
                                >
                            </div>

                            <div class="campo">
                                <label for="producto">Producto</label>
                                <select id="producto" name="id_producto" required>
    <option value="">Seleccione un producto</option>

    <?php foreach ($productos as $producto): ?>
        <option value="<?= (int)$producto['id_producto'] ?>">
            <?= htmlspecialchars(
                $producto['codigo_producto'] . ' - ' . $producto['nombre'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </option>
    <?php endforeach; ?>

</select>
                            </div>
<div class="campo">
    <label for="cantidad_solicitada">Cantidad solicitada</label>
    <input
        type="number"
        id="cantidad_solicitada"
        name="cantidad"
        min="1"
        step="1"
        required
        oninput="validarCantidad(this)"
    >
    <small id="errorCantidad" style="color: #c62828; display: none;">
        La cantidad debe ser un número entero mayor o igual a 1.
    </small>
</div>

                            <div class="campo">
                                <label for="fecha_inicio">Fecha de inicio</label>
                                <input
                                    type="date"
                                    id="fecha_inicio"
                                    name="fecha_inicio_prevista"
                                    min="<?= date('Y-m-d') ?>"
                                    required
                                >
                            </div>

                            <div class="campo">
                                <label for="fecha_final">Fecha de finalización</label>
                                <input
                                    type="date"
                                    id="fecha_final"
                                    name="fecha_fin_prevista"
                                        min="<?= date('Y-m-d') ?>"  
                                    required
                                >
                            </div>
                            
                            <script>
                                function validarCantidad(campo) {
    const error = document.getElementById('errorCantidad');
    const valor = campo.value;

    if (valor !== '' && (!Number.isInteger(Number(valor)) || Number(valor) < 1)) {
        error.style.display = 'block';
        campo.setCustomValidity('Ingresa un número entero mayor o igual a 1.');
    } else {
        error.style.display = 'none';
        campo.setCustomValidity('');
    }
}
                                
document.addEventListener('DOMContentLoaded', function () {
    const fechaInicio = document.getElementById('fecha_inicio');
    const fechaFinal = document.getElementById('fecha_final');

    fechaInicio.addEventListener('change', function () {
        fechaFinal.min = fechaInicio.value;

        if (fechaFinal.value && fechaFinal.value < fechaInicio.value) {
            fechaFinal.value = '';
        }
    });

    fechaFinal.addEventListener('change', function () {
        if (fechaInicio.value) {
            fechaFinal.min = fechaInicio.value;
        }
    });
});
</script>

                        </div>
                            <div class="campo">
    <label for="observaciones">Observaciones</label>
    <textarea
        id="observaciones"
        name="observaciones"
        placeholder="Ingrese alguna observación sobre la orden"
        rows="3"
    ></textarea>
</div>


                        <div class="acciones">
                            <button type="submit" class="boton">
                                Guardar orden
                            </button>

                            <button type="reset" class="boton boton-secundario">
                                Limpiar
                            </button>
                        </div>

                    </form>
                </div>
                <?php endif; ?>

                <div class="seccion">

                    <div class="encabezado-seccion">
                        <h2>Órdenes registradas</h2>
                    </div>
<form method="GET" action="ordenes.php" style="
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
    flex-wrap: wrap;
    align-items: center;
">

    <input
        type="text"
        name="buscar_orden"
        placeholder="Buscar por código o producto..."
        value="<?= htmlspecialchars($busquedaOrden, ENT_QUOTES, 'UTF-8') ?>"
        style="
            flex: 1;
            min-width: 220px;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
        "
    >

    <select
        name="estado_orden"
        style="
            min-width: 170px;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
        "
    >
        <option value="">Todos los estados</option>

        <option value="Pendiente"
            <?= $filtroEstadoOrden === 'Pendiente' ? 'selected' : '' ?>>
            Pendiente
        </option>

        <option value="En proceso"
            <?= $filtroEstadoOrden === 'En proceso' ? 'selected' : '' ?>>
            En proceso
        </option>

        <option value="Finalizada"
            <?= $filtroEstadoOrden === 'Finalizada' ? 'selected' : '' ?>>
            Finalizada
        </option>

        <option value="Cancelada"
            <?= $filtroEstadoOrden === 'Cancelada' ? 'selected' : '' ?>>
            Cancelada
        </option>
    </select>

    <button type="submit" class="boton">
        Buscar
    </button>

    <a href="ordenes.php" class="boton boton-secundario">
        Limpiar
    </a>

</form>
                    <div class="tabla-contenedor">
                        <table>
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Producto</th>
                                    <th>Cantidad</th>
                                    <th>Fecha de inicio</th>
                                    <th>Estado</th>
                                    <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>
                                        <th>Acciones</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>

                            <tbody>

    <?php if (count($ordenes) > 0): ?>

        <?php foreach ($ordenes as $orden): ?>

            <tr>
                <td>
                    <?= htmlspecialchars($orden['codigo_orden'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
                    <?= htmlspecialchars($orden['nombre_producto'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
                    <?= htmlspecialchars($orden['cantidad'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <td>
                    <?= $orden['fecha_inicio_prevista']
                        ? date('d/m/Y', strtotime($orden['fecha_inicio_prevista']))
                        : 'Sin fecha' ?>
                </td>

                <td>
                    <?php
                    $claseEstado = 'estado-pendiente';

                    if ($orden['estado'] === 'En proceso') {
                        $claseEstado = 'estado-proceso';
                    } elseif ($orden['estado'] === 'Finalizada') {
                        $claseEstado = 'estado-finalizada';
                    } elseif ($orden['estado'] === 'Cancelada') {
                        $claseEstado = 'estado-cancelada';
                    }
                    ?>

                    <span class="estado <?= $claseEstado ?>">
                        <?= htmlspecialchars($orden['estado'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </td>

                <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>

    <td>

        <?php if (in_array($orden['estado'], ['Pendiente', 'En proceso'], true)): ?>

            <button
                type="button"
                class="boton boton-secundario"
                onclick="abrirModalCancelacion(
                    <?= (int)$orden['id_orden'] ?>,
                    <?= htmlspecialchars(json_encode($orden['codigo_orden']), ENT_QUOTES, 'UTF-8') ?>
                )"
            >
                Cancelar orden
            </button>

        <?php else: ?>

            <span>—</span>

        <?php endif; ?>

    </td>

<?php endif; ?>
            </tr>

        <?php endforeach; ?>

    <?php else: ?>

        <tr>
           <td colspan="<?= (($_SESSION['rol'] ?? '') === 'Administrador') ? 6 : 5 ?>"
    style="text-align: center;">
        </tr>

    <?php endif; ?>

</tbody>
                        </table>
                    </div>
<div style="
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 20px;
">

    <span>
        Mostrando
        <?= $totalOrdenes > 0 ? $inicioOrden + 1 : 0 ?>
        -
        <?= min($inicioOrden + $porPaginaOrden, $totalOrdenes) ?>
        de <?= $totalOrdenes ?> órdenes
    </span>

    <div style="display: flex; gap: 8px; align-items: center;">

        <?php if ($paginaOrden > 1): ?>

            <a
                class="boton boton-secundario"
                href="ordenes.php?<?= htmlspecialchars(http_build_query([
                    'pagina' => $paginaOrden - 1,
                    'buscar_orden' => $busquedaOrden,
                    'estado_orden' => $filtroEstadoOrden
                ]), ENT_QUOTES, 'UTF-8') ?>"
            >
                Anterior
            </a>

        <?php endif; ?>

        <span>
            Página <?= $paginaOrden ?> de <?= $totalPaginasOrden ?>
        </span>

        <?php if ($paginaOrden < $totalPaginasOrden): ?>

            <a
                class="boton boton-secundario"
                href="ordenes.php?<?= htmlspecialchars(http_build_query([
                    'pagina' => $paginaOrden + 1,
                    'buscar_orden' => $busquedaOrden,
                    'estado_orden' => $filtroEstadoOrden
                ]), ENT_QUOTES, 'UTF-8') ?>"
            >
                Siguiente
            </a>

        <?php endif; ?>

    </div>

</div>
                </div>

            </section>
        </main>
    </div>
<!-- Ventana para cancelar una orden -->
<div id="modalCancelarOrden" style="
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
        max-width: 520px;
        padding: 28px;
        border-radius: 12px;
        box-shadow: 0 10px 35px rgba(0,0,0,0.2);
    ">

        <h2>Cancelar orden de producción</h2>

        <p class="descripcion">
            Estás a punto de cancelar la orden:
        </p>

        <p>
            <strong id="codigoOrdenCancelar"></strong>
        </p>

        <form
            action="/sistema_produccion/modules/productos/cancelar_orden.php"
            method="POST"
            onsubmit="return confirm('¿Confirmas la cancelación de esta orden? Esta acción no se puede deshacer.');"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
            >

            <input
                type="hidden"
                name="id_orden"
                id="idOrdenCancelar"
            >

            <div class="campo">

                <label for="motivo_cancelacion">
                    Motivo de cancelación
                </label>

                <textarea
                    id="motivo_cancelacion"
                    name="motivo_cancelacion"
                    rows="5"
                    maxlength="2000"
                    placeholder="Explica por qué se cancela esta orden..."
                    required
                ></textarea>

                <small>
                    Es obligatorio indicar el motivo. Máximo 2.000 caracteres.
                </small>

            </div>

            <div class="acciones">

                <button type="submit" class="boton">
                    Confirmar cancelación
                </button>

                <button
                    type="button"
                    class="boton boton-secundario"
                    onclick="cerrarModalCancelacion()"
                >
                    Volver
                </button>

            </div>

        </form>

    </div>

</div>

<script>

function abrirModalCancelacion(idOrden, codigoOrden) {

    document.getElementById('idOrdenCancelar').value = idOrden;

    document.getElementById('codigoOrdenCancelar').textContent = codigoOrden;

    document.getElementById('motivo_cancelacion').value = '';

    document.getElementById('modalCancelarOrden').style.display = 'flex';

    document.getElementById('motivo_cancelacion').focus();
}

function cerrarModalCancelacion() {

    document.getElementById('modalCancelarOrden').style.display = 'none';

}

document.getElementById('modalCancelarOrden').addEventListener('click', function(evento) {

    if (evento.target === this) {
        cerrarModalCancelacion();
    }

});

document.addEventListener('keydown', function(evento) {

    if (evento.key === 'Escape') {
        cerrarModalCancelacion();
    }

});

</script>

</body>
</html>

