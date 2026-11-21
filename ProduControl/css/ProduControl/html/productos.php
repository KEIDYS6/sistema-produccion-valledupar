
<?php
require_once __DIR__ . '/../../../../includes/auth.php';
require_once __DIR__ . '/../../../../config/database.php';
exigirAutenticacion();

// Generar token de seguridad CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$nombreUsuario = $_SESSION['nombre_completo'] ?? 'Usuario';
$rolUsuario = $_SESSION['rol'] ?? 'Sin rol';

// Consultar el siguiente código de producto
$sqlSiguienteCodigo = "
    SELECT MAX(CAST(SUBSTRING(codigo_producto, 6) AS UNSIGNED))
    FROM productos
    WHERE codigo_producto REGEXP '^PROD-[0-9]+$'
";

$ultimoCodigo = (int)$conexion->query($sqlSiguienteCodigo)->fetchColumn();

$siguienteCodigo = 'PROD-' . str_pad(
    $ultimoCodigo + 1,
    3,
    '0',
    STR_PAD_LEFT
);

$mensaje = '';
$tipoMensaje = '';

if (isset($_GET['guardado'])) {
    $mensaje = '¡Producto guardado correctamente!';
    $tipoMensaje = 'exito';

} elseif (isset($_GET['actualizado'])) {
    $mensaje = '¡Producto actualizado correctamente!';
    $tipoMensaje = 'exito';

} elseif (isset($_GET['error'])) {
    $tipoMensaje = 'error';

    switch ($_GET['error']) {
        case 'campos':
            $mensaje = 'Debes completar el código y el nombre del producto.';
            break;

        case 'duplicado':
            $mensaje = 'El código del producto ya está registrado.';
            break;

        case 'id':
            $mensaje = 'El identificador del producto no es válido.';
            break;

        case 'no_encontrado':
            $mensaje = 'No se encontró el producto solicitado.';
            break;

        default:
            $mensaje = 'No fue posible realizar la operación. Intenta nuevamente.';
    }
}


?>

<?php if ($mensaje !== ''): ?>
    <div style="
        padding: 12px 16px;
        margin-bottom: 18px;
        border-radius: 6px;
        background-color: <?= $tipoMensaje === 'exito' ? '#e4f5e8' : '#fde8e8' ?>;
        color: <?= $tipoMensaje === 'exito' ? '#216b35' : '#a12626' ?>;
        border: 1px solid <?= $tipoMensaje === 'exito' ? '#a5d6af' : '#efb0b0' ?>;
    ">
        <?= htmlspecialchars($mensaje, ENT_QUOTES, 'UTF-8') ?>
    </div>
<?php endif; ?>

<?php

$busqueda = trim($_GET['buscar'] ?? '');

// Configuración de paginación
$porPagina = 10;
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

// Contar los productos que cumplen la búsqueda
if ($busqueda !== '') {
    $sqlTotal = "SELECT COUNT(*) FROM productos
                 WHERE codigo_producto LIKE :busqueda
                    OR nombre LIKE :busqueda
                    OR descripcion LIKE :busqueda";

    $consultaTotal = $conexion->prepare($sqlTotal);
    $consultaTotal->execute([
        ':busqueda' => '%' . $busqueda . '%'
    ]);
} else {
    $consultaTotal = $conexion->query(
        "SELECT COUNT(*) FROM productos"
    );
}

$totalProductos = (int)$consultaTotal->fetchColumn();

// Calcular páginas
$totalPaginas = max(1, (int)ceil($totalProductos / $porPagina));
$pagina = min($pagina, $totalPaginas);
$inicio = ($pagina - 1) * $porPagina;

// Consultar solamente los productos de la página actual
if ($busqueda !== '') {
    $sql = "SELECT id_producto, codigo_producto, nombre,
                   descripcion, unidad_medida, estado
            FROM productos
            WHERE codigo_producto LIKE :busqueda
               OR nombre LIKE :busqueda
               OR descripcion LIKE :busqueda
            ORDER BY id_producto DESC
            LIMIT :limite OFFSET :inicio";

    $consulta = $conexion->prepare($sql);
    $consulta->bindValue(':busqueda', '%' . $busqueda . '%');
    $consulta->bindValue(':limite', $porPagina, PDO::PARAM_INT);
    $consulta->bindValue(':inicio', $inicio, PDO::PARAM_INT);
    $consulta->execute();
} else {
    $sql = "SELECT id_producto, codigo_producto, nombre,
                   descripcion, unidad_medida, estado
            FROM productos
            ORDER BY id_producto DESC
            LIMIT :limite OFFSET :inicio";

    $consulta = $conexion->prepare($sql);
    $consulta->bindValue(':limite', $porPagina, PDO::PARAM_INT);
    $consulta->bindValue(':inicio', $inicio, PDO::PARAM_INT);
    $consulta->execute();
}

$productos = $consulta->fetchAll();

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Productos - ProduControl</title>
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
                <a href="productos.php" class="activo">Productos</a>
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
                <p>Mi empresa / Productos</p>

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

                <span class="etiqueta">Gestión de productos</span>
                <h1>Productos</h1>

                <p class="descripcion">
                    Consulta y registra los productos que se fabrican en la empresa.
                </p>
<?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>
                <div class="formulario">

                    <h2>Registrar nuevo producto</h2>
         
<form action="/sistema_produccion/modules/productos/guardar.php" method="post">
<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
>
    <div class="campos">

    <div class="campo">
        <label for="codigo">Código del producto</label>
        <input
            type="text"
            id="codigo"
            value="<?= htmlspecialchars($siguienteCodigo, ENT_QUOTES, 'UTF-8') ?>"
            readonly
        >
    </div>

    <div class="campo">
        <label for="nombre">Nombre del producto</label>
        <input
            type="text"
            id="nombre"
            name="nombre"
            maxlength="120"
            placeholder="Nombre del producto"
            required
        >
    </div>
   
    
        <div class="campo">
            <label for="unidad">Unidad de medida</label>
            <input
                type="text"
                id="unidad"
                name="unidad_medida"
                maxlength="30"
                placeholder="Ejemplo: Unidad"
            >
        </div>

        <div class="campo">
            <label for="descripcion_producto">Descripción</label>
            <textarea
                id="descripcion_producto"
                name="descripcion"
                placeholder="Escriba una descripción del producto"
            ></textarea>
        </div>

    </div>

    <div class="acciones">
        <button type="submit" class="boton">
            Guardar producto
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
    <h2>Productos registrados</h2>
</div>

<form method="GET" action="productos.php" style="
    display: flex;
    gap: 10px;
    margin-bottom: 20px;
    flex-wrap: wrap;
">
    <input
        type="text"
        name="buscar"
        placeholder="Buscar por código, nombre o descripción..."
        value="<?= htmlspecialchars($busqueda, ENT_QUOTES, 'UTF-8') ?>"
        style="
            flex: 1;
            min-width: 220px;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
        "
    >

    <button type="submit" class="boton">
        Buscar
    </button>

    <a href="productos.php" class="boton boton-secundario">
        Limpiar búsqueda
    </a>
</form>


                    <div class="tabla-contenedor">
                        
<table>
    <thead>
        <tr>
            <th>Código</th>
            <th>Nombre</th>
            <th>Unidad</th>
            <th>Descripción</th>
            <th>Estado</th>
            <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>
    <th>Acciones</th>
<?php endif; ?>
        </tr>
    </thead>

    <tbody>
        <?php if (count($productos) > 0): ?>

            <?php foreach ($productos as $producto): ?>
                <tr>
                    <td>
                        <?= htmlspecialchars($producto['codigo_producto'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($producto['nombre'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($producto['unidad_medida'] ?? 'No definida', ENT_QUOTES, 'UTF-8') ?>
                    </td>
                     <td>
                     <?= htmlspecialchars($producto['descripcion'] ?? 'Sin descripción', ENT_QUOTES, 'UTF-8') ?>
                    </td>
                    <td>
                        <span class="estado">
                            <?= htmlspecialchars($producto['estado'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </td>

                    <td>
                        <?php if (($_SESSION['rol'] ?? '') === 'Administrador'): ?>

                            <button
                                type="button"
                                class="boton boton-secundario"
                                onclick="abrirEdicion(this)"
                                data-id="<?= (int)$producto['id_producto'] ?>"
                                data-codigo="<?= htmlspecialchars($producto['codigo_producto'], ENT_QUOTES, 'UTF-8') ?>"
                                data-nombre="<?= htmlspecialchars($producto['nombre'], ENT_QUOTES, 'UTF-8') ?>"
                                data-unidad="<?= htmlspecialchars($producto['unidad_medida'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                data-descripcion="<?= htmlspecialchars($producto['descripcion'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                            >
                                Editar
                            </button>

                            <form action="/sistema_produccion/modules/productos/eliminar.php"
                                  method="POST"
                                  style="display:inline;"
                                  onsubmit="return confirmarEliminacion();">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_producto"
                                    value="<?= (int)$producto['id_producto'] ?>"
                                >

                                <button type="submit" class="boton boton-secundario">
                                    Eliminar
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>

        <?php else: ?>
            <tr>
                <td colspan="6">No hay productos registrados.</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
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
        <?= $totalProductos > 0 ? $inicio + 1 : 0 ?>
        -
        <?= min($inicio + $porPagina, $totalProductos) ?>
        de <?= $totalProductos ?> productos
    </span>

    <div style="display: flex; gap: 8px;">

        <?php if ($pagina > 1): ?>
            <a class="boton boton-secundario"
               href="?pagina=<?= $pagina - 1 ?>&buscar=<?= urlencode($busqueda) ?>">
                Anterior
            </a>
        <?php endif; ?>

        <span style="padding: 10px;">
            Página <?= $pagina ?> de <?= $totalPaginas ?>
        </span>

        <?php if ($pagina < $totalPaginas): ?>
            <a class="boton boton-secundario"
               href="?pagina=<?= $pagina + 1 ?>&buscar=<?= urlencode($busqueda) ?>">
                Siguiente
            </a>
        <?php endif; ?>

    </div>
</div>

                    </div>

                </div>

<!-- Ventana emergente para editar productos -->
<div id="modalEditar" class="modal-edicion" style="
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.55);
    justify-content: center;
    align-items: center;
    z-index: 99999;
    padding: 20px;
    box-sizing: border-box;
">

    <div class="contenido-modal" style="
    background: white;
    width: 100%;
    max-width: 600px;
    padding: 28px;
    border-radius: 12px;
    box-shadow: 0 10px 35px rgba(0,0,0,0.2);
    max-height: 90vh;
    overflow-y: auto;
">

        <div class="encabezado-modal">
            <h2>Editar producto</h2>
            <button type="button" onclick="cerrarEdicion()">×</button>
        </div>

        <form action="/sistema_produccion/modules/productos/actualizar.php" method="post">
<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
>
            <input type="hidden" name="id_producto" id="editar_id">

            <div class="campos">

                <div class="campo">
                    <label for="editar_codigo">Código del producto</label>
                    <input type="text" id="editar_codigo" name="codigo_producto" maxlength="30" required>
                </div>

                <div class="campo">
                    <label for="editar_nombre">Nombre del producto</label>
                    <input type="text" id="editar_nombre" name="nombre" maxlength="120" required>
                </div>

                <div class="campo">
                    <label for="editar_unidad">Unidad de medida</label>
                    <input type="text" id="editar_unidad" name="unidad_medida" maxlength="30">
                </div>

                <div class="campo">
                    <label for="editar_descripcion">Descripción</label>
                    <textarea id="editar_descripcion" name="descripcion"></textarea>
                </div>

            </div>

            <div class="acciones">
                <button type="submit" class="boton">Guardar cambios</button>
                <button type="button" class="boton boton-secundario" onclick="cerrarEdicion()">Cancelar</button>
            </div>

        </form>

    </div>

</div>

            </section>
        </main>
    </div>


<script>
function abrirEdicion(boton) {
    document.getElementById('editar_id').value = boton.dataset.id;
    document.getElementById('editar_codigo').value = boton.dataset.codigo;
    document.getElementById('editar_nombre').value = boton.dataset.nombre;
    document.getElementById('editar_unidad').value = boton.dataset.unidad;
    document.getElementById('editar_descripcion').value = boton.dataset.descripcion;

    document.getElementById('modalEditar').style.display = 'flex';
}

function cerrarEdicion() {
    document.getElementById('modalEditar').style.display = 'none';
}
    
    function confirmarEliminacion() {
    return confirm(
        '¿Estás seguro de eliminar este producto? Si tiene órdenes asociadas, será desactivado para conservar su historial.'
    );
}
</script>


</body>
</html>
