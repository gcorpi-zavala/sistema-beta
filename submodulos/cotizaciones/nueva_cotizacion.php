<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// =======================================================
// ID del Submódulo: 15 (Nueva Cotización)
$id_submodulo_actual = 15;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php'; 
// =======================================================

// ----------------------------------------------------
// VARIABLES DE CONFIGURACIÓN Y MENSAJES
// ----------------------------------------------------
$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_lista_cotizaciones = "lista_cotizaciones.php"; 
$mensaje = "";

// =======================================================
// A. CARGA DE DATOS INICIALES (Sedes y Usuario Logueado)
// =======================================================

$nombre_usuario_logueado = "Usuario Desconocido";

try {
    // 1. Obtener la información del usuario logueado (solo el nombre)
    if (isset($id_usuario_logueado) && $id_usuario_logueado > 0) {
        $sql_usuario = "
            SELECT 
                CONCAT(nombre, ' ', apellido_p, IFNULL(CONCAT(' ', apellido_m), '')) AS nombre_completo 
            FROM tbl_usuarios 
            WHERE id_usuario = :id
        ";
        
        $stmt_usuario = $pdo->prepare($sql_usuario);
        $stmt_usuario->bindParam(':id', $id_usuario_logueado, PDO::PARAM_INT);
        $stmt_usuario->execute();
        $data_usuario = $stmt_usuario->fetch(PDO::FETCH_ASSOC);

        if ($data_usuario) {
            $nombre_usuario_logueado = $data_usuario['nombre_completo'];
        }
    }

    // 2. Obtener la lista de Sedes ACTIVAS para el selector
    $sedes = [];
    $sql_sedes = "SELECT id_sede, nombre_comercial FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
    $stmt_sedes = $pdo->query($sql_sedes);
    $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);
    
} catch (\PDOException $e) {
    $mensaje .= "<p class='error-message'>❌ Error al cargar datos iniciales (Sedes/Usuario): " . $e->getMessage() . "</p>";
    $sedes = []; // Asegura que esté vacío si hay error
}
// =======================================================


// =======================================================
// 2. LÓGICA DE PROCESAMIENTO (GUARDAR COTIZACIÓN)
// =======================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['guardar_cotizacion'])) {
    
    // --- 2.1. Sanitización y Recolección de Datos Principales ---
    $id_usuario = filter_input(INPUT_POST, 'id_usuario', FILTER_VALIDATE_INT);
    // IMPORTANTE: id_sede ahora se obtiene directamente del SELECT
    $id_sede_post = filter_input(INPUT_POST, 'id_sede', FILTER_VALIDATE_INT); 

    $dc_empresa = filter_input(INPUT_POST, 'dc_empresa', FILTER_SANITIZE_STRING);
    $dc_rfc = filter_input(INPUT_POST, 'dc_rfc', FILTER_SANITIZE_STRING);
    $dc_direccion = filter_input(INPUT_POST, 'dc_direccion', FILTER_SANITIZE_STRING);
    $dc_telefono = filter_input(INPUT_POST, 'dc_telefono', FILTER_SANITIZE_STRING);
    
    // Datos Numéricos (Financieros)
    $subtotal_neto = filter_input(INPUT_POST, 'subtotal', FILTER_VALIDATE_FLOAT);
    $pordescuento = filter_input(INPUT_POST, 'pordescuento', FILTER_VALIDATE_FLOAT);
    $iva_aplica = filter_input(INPUT_POST, 'iva_aplica', FILTER_VALIDATE_INT);
    $total = filter_input(INPUT_POST, 'total', FILTER_VALIDATE_FLOAT);
    $anticipo = filter_input(INPUT_POST, 'anticipo_monto', FILTER_VALIDATE_FLOAT);
    
    // Arrays de Detalle
    $productos = $_POST['producto'] ?? [];
    $unidades = $_POST['unidad'] ?? [];
    $precios_unitarios = $_POST['pu'] ?? [];
    $precios_totales = $_POST['precio_total'] ?? [];

    // Validaciones básicas antes de la transacción
    if ($id_usuario === false || $subtotal_neto === false || $total === false || $subtotal_neto < 0 || $total < 0) {
        $mensaje .= "<p class='error-message'>❌ Error de validación en datos numéricos o usuario. Por favor, revise los campos.</p>";
        goto end_of_post_processing;
    }
    
    if ($id_sede_post === false || $id_sede_post <= 0) {
        $mensaje .= "<p class='error-message'>❌ Debe seleccionar una Sede válida para esta cotización. No se puede guardar.</p>";
        goto end_of_post_processing;
    }

    // Se asegura que haya al menos un producto con descripción
    if (empty(array_filter($productos))) {
         $mensaje .= "<p class='error-message'>❌ La cotización debe tener al menos un producto o servicio con descripción.</p>";
         goto end_of_post_processing;
    }

    try {
        // --- 2.2. Iniciar Transacción ---
        $pdo->beginTransaction();

        // --- 2.3. CÁLCULO DEL CONTEO (Numeración secuencial por sede) ---
        // Se busca el conteo más alto en la tabla de cotizaciones SOLO para la sede seleccionada
        $sql_conteo = "SELECT IFNULL(MAX(conteo), 0) + 1 AS nuevo_conteo FROM tbl_cotizaciones WHERE id_sede = :id_sede_post";
        $stmt_conteo = $pdo->prepare($sql_conteo);
        $stmt_conteo->bindParam(':id_sede_post', $id_sede_post, PDO::PARAM_INT);
        $stmt_conteo->execute();
        $nuevo_conteo = $stmt_conteo->fetchColumn();


        // --- 2.4. Insertar en tbl_cotizaciones (Encabezado) ---
        // Se incluyen id_sede y conteo a la consulta
        $sql_encabezado = "INSERT INTO tbl_cotizaciones (
                                id_usuario, dc_empresa, dc_rfc, dc_direccion, dc_telefono, 
                                subtotal, pordescuento, iva_aplica, total, anticipo, fecha, activo, 
                                id_sede, conteo 
                            ) VALUES (
                                :id_usuario, :dc_empresa, :dc_rfc, :dc_direccion, :dc_telefono, 
                                :subtotal, :pordescuento, :iva_aplica, :total, :anticipo, CURDATE(), 1,
                                :id_sede, :conteo 
                            )";
        
        $stmt_encabezado = $pdo->prepare($sql_encabezado);
        
        $stmt_encabezado->bindParam(':id_usuario', $id_usuario, PDO::PARAM_INT);
        $stmt_encabezado->bindParam(':dc_empresa', $dc_empresa, PDO::PARAM_STR);
        $stmt_encabezado->bindParam(':dc_rfc', $dc_rfc, PDO::PARAM_STR);
        $stmt_encabezado->bindParam(':dc_direccion', $dc_direccion, PDO::PARAM_STR);
        $stmt_encabezado->bindParam(':dc_telefono', $dc_telefono, PDO::PARAM_STR);
        $stmt_encabezado->bindParam(':subtotal', $subtotal_neto);
        $stmt_encabezado->bindParam(':pordescuento', $pordescuento);
        $stmt_encabezado->bindParam(':iva_aplica', $iva_aplica, PDO::PARAM_INT);
        $stmt_encabezado->bindParam(':total', $total);
        $stmt_encabezado->bindParam(':anticipo', $anticipo);
        // Bindings para las nuevas columnas
        $stmt_encabezado->bindParam(':id_sede', $id_sede_post, PDO::PARAM_INT);
        $stmt_encabezado->bindParam(':conteo', $nuevo_conteo, PDO::PARAM_INT);


        $stmt_encabezado->execute();

        $id_cotizacion = $pdo->lastInsertId(); // Obtener el ID del encabezado

        // --- 2.5. Insertar en tbl_dcotizaciones (Detalle) ---
        $sql_detalle = "INSERT INTO tbl_dcotizaciones (
                            id_cotizacion, producto, unidad, pu, precio_total
                        ) VALUES (
                            :id_cotizacion, :producto, :unidad, :pu, :precio_total
                        )";
        
        $stmt_detalle = $pdo->prepare($sql_detalle);

        for ($i = 0; $i < count($productos); $i++) {
            // Solo procesar si el producto no está vacío
            if (!empty($productos[$i])) {
                // Sanitización del detalle
                $producto_item = filter_var($productos[$i], FILTER_SANITIZE_STRING);
                $unidad_item = filter_var($unidades[$i], FILTER_VALIDATE_FLOAT);
                $pu_item = filter_var($precios_unitarios[$i], FILTER_VALIDATE_FLOAT);
                $precio_total_item = filter_var($precios_totales[$i], FILTER_VALIDATE_FLOAT);
                
                if ($unidad_item !== false && $pu_item !== false) {
                    $stmt_detalle->bindParam(':id_cotizacion', $id_cotizacion, PDO::PARAM_INT);
                    $stmt_detalle->bindParam(':producto', $producto_item, PDO::PARAM_STR);
                    $stmt_detalle->bindParam(':unidad', $unidad_item);
                    $stmt_detalle->bindParam(':pu', $pu_item);
                    $stmt_detalle->bindParam(':precio_total', $precio_total_item);
                    $stmt_detalle->execute();
                }
            }
        }

        // --- 2.6. Commit de la Transacción ---
        $pdo->commit();
        
        // Redirigir para limpiar el POST y mostrar mensaje de éxito limpio
        header("Location: nueva_cotizacion.php?success=true&id={$id_cotizacion}&sede_id={$id_sede_post}");
        exit();
        
    } catch (\PDOException $e) {
        // --- 2.7. Rollback en caso de error ---
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $mensaje .= "<p class='error-message'>❌ Error de base de datos al guardar la cotización: " . $e->getMessage() . "</p>";
    }
}

end_of_post_processing:

// =======================================================
// 3. LÓGICA DE CARGA DE DATOS PARA EL FORMULARIO (POST-PROCESAMIENTO)
// =======================================================

// A. OBTENER CLIENTES ACTIVOS PARA EL SELECT (No se modifica)
try {
    $sql_clientes = "SELECT 
                        id_cliente, 
                        rfc,
                        IF(tipo = 'Moral', razon_social, CONCAT(nombres, ' ', apellido_p)) AS nombre_completo,
                        CONCAT(
                            calle, 
                            IF(no_ext IS NOT NULL AND no_ext != '', CONCAT(' #Ext: ', no_ext), ''),
                            IF(no_int IS NOT NULL AND no_int != '', CONCAT(' #Int: ', no_int), ''),
                            IF(colonia IS NOT NULL AND colonia != '', CONCAT(', ', colonia), ''),
                            IF(cp IS NOT NULL AND cp != '', CONCAT(' C.P. ', cp), ''),
                            IF(ciudad IS NOT NULL AND ciudad != '', CONCAT(', ', ciudad), ''),
                            IF(estado IS NOT NULL AND estado != '', CONCAT(', ', estado), ''),
                            IF(pais IS NOT NULL AND pais != '', CONCAT(', ', pais), '')
                        ) AS dc_direccion_completa, 
                        telefono_principal
                    FROM tbl_clientes 
                    WHERE activo = 1 
                    ORDER BY nombre_completo ASC";
    
    $stmt_clientes = $pdo->query($sql_clientes);
    $clientes = $stmt_clientes->fetchAll(PDO::FETCH_ASSOC);

} catch (\PDOException $e) {
    $mensaje .= "<p class='error-message'>❌ Error al cargar clientes: " . $e->getMessage() . "</p>";
    $clientes = []; 
}

// B. Lógica para mostrar mensaje de éxito al redirigir
if (isset($_GET['success']) && $_GET['success'] == 'true' && isset($_GET['id'])) {
    $id_cotizacion = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    // Opcional: Podrías buscar el nombre comercial de la sede para el mensaje de éxito
    $sede_id_success = filter_var($_GET['sede_id'], FILTER_VALIDATE_INT);
    $mensaje .= "<p class='exito-message'>✅ ¡Cotización **N° {$id_cotizacion} (Sede ID: {$sede_id_success})** guardada con éxito!</p>";
}
// =======================================================
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Crear Nueva Cotización - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

<style>
    /* [ ... ESTILOS CSS BASE ... ] */
    body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
    .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
    .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
    .welcome-text { text-decoration: none; color: #3498db; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
    .welcome-text i { margin-right: 5px; }
    .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
    .error-message, .exito-message { color: white; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
    .error-message { background-color: #e74c3c; }
    .exito-message { background-color: #2ecc71; }
    
    /* Contenedor principal y Fieldset/Legend */
    .form-area-wrapper {
        max-width: 900px;
        margin: 0 auto;
        background: white;
        padding: 30px;
        border-radius: 8px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        text-align: left;
    }
    fieldset {
        border: 1px solid #ddd;
        padding: 20px;
        margin-bottom: 25px;
        border-radius: 6px;
    }
    legend {
        font-size: 1.1em;
        font-weight: bold;
        color: #34495e;
        padding: 0 10px;
        margin-left: -10px;
    }
    
    /* Estructura de Formularios (form-row, form-group) */
    .form-row {
        display: flex;
        gap: 20px;
        margin-bottom: 10px;
    }
    .form-group {
        flex: 1;
        display: flex;
        flex-direction: column;
    }
    .form-area label {
        display: block;
        margin: 5px 0;
        font-weight: bold;
        color: #555;
        font-size: 0.95em;
    }
    .form-area input, .form-area select {
        width: 100%;
        padding: 10px;
        border: 1px solid #ccc;
        border-radius: 4px;
        box-sizing: border-box;
        font-size: 1em;
    }
    /* Estilo para campos solo lectura (se aplica por JS) */
    .form-area input[readonly] { 
        background-color: #f0f0f0;
        color: #555;
        cursor: default;
    }

    .input-readonly {
        background-color: #f0f0f0;
        color: #555;
        cursor: default;
    }
    .client-toggle {
        display: flex;
        gap: 20px;
        margin-bottom: 15px;
        align-items: center;
    }
    .rfc-options {
        display: flex;
        gap: 15px;
        margin-top: 5px;
        font-size: 0.9em;
        font-weight: normal;
        align-items: center;
    }
    
    /* Estilos de la tabla de productos (versión Desktop) */
    .productos-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 15px;
    }
    .productos-table th, .productos-table td {
        padding: 8px;
        border: 1px solid #eee;
        text-align: center;
    }
    .productos-table th {
        background-color: #f5f5f5;
        font-size: 0.9em;
        color: #333;
    }
    .productos-table .input-producto { width: 95%; text-align: left; }
    .productos-table .input-unidad { width: 70px; text-align: center; }
    .productos-table .input-precio { width: 100px; text-align: right; }
    .productos-table .input-total { width: 100px; text-align: right; background-color: #f9f9f9; color: #34495e; font-weight: bold; }

    .btn-add-row {
        margin-top: 10px;
        padding: 8px 15px;
        background-color: #2ecc71;
        color: white;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: bold;
    }
    .btn-remove-row {
        color: #e74c3c;
        cursor: pointer;
        font-size: 1.2em;
    }

    /* Estilos para la tabla de Totales */
    .totales-container {
        display: flex;
        gap: 20px;
        justify-content: flex-end;
        align-items: flex-start;
    }
    .config-inputs {
        flex: 1;
        max-width: 300px;
    }
    .totales-table {
        width: 300px;
        border-collapse: collapse;
        margin-top: 10px;
    }
    .totales-table td {
        padding: 5px 10px;
        font-size: 1em;
    }
    .totales-table .label {
        text-align: right;
        font-weight: bold;
        color: #555;
        width: 70%;
    }
    .totales-table .value {
        text-align: right;
        font-weight: bold;
        width: 30%;
        border: 1px solid #ddd;
        background-color: #f7f7f7;
    }
    .totales-table .grand-total {
        background-color: #b8860b;
        color: white;
        font-size: 1.1em;
    }

    /* Estilo del enlace de lista (CORREGIDO: Borde Blanco, sin hover azul) */
    .btn-lista { 
        display: block; 
        text-align: center; 
        margin-top: 20px; 
        color: #3498db; /* Color de texto azul (visible sobre fondo blanco) */
        text-decoration: none; 
        font-weight: bold; 
        padding: 10px;
        border: 1px solid #ffffff; /* Borde Blanco */
        border-radius: 4px;
        transition: none; /* Desactivar la transición */
    }
    .btn-lista:hover {
        background-color: transparent; /* Fondo transparente al pasar el mouse */
        color: #3498db; /* Mantener el color del texto */
        border: 1px solid #ffffff; /* Mantener el borde blanco */
    }
    /* Limita el tamaño del logo en PC */
    .logo-module-separator img {
        max-width: 250px; /* Tamaño máximo deseado para PC */
        height: auto; 
        margin-bottom: 10px;
    }

    /* ================================================= */
    /* 📱 MEDIA QUERY PARA DISPOSITIVOS MÓVILES (Menos de 768px) */
    /* ================================================= */
    @media (max-width: 768px) {
        
        /* Contenedor y Filas: Estructura vertical */
        .form-area-wrapper {
            padding: 15px;
        }
        .form-row {
            flex-direction: column;
            gap: 0;
        }
        .form-group {
            margin-bottom: 15px;
        }

        /* TABLA DE PRODUCTOS - Responsive */
        .productos-table {
            border: none;
            width: 100%;
        }
        
        /* Ocultar encabezados de columna */
        .productos-table thead {
            display: none;
        }
        
        /* Celdas y Filas: Cambiar a estructura de bloque */
        .productos-table tr {
            display: block;
            margin-bottom: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            padding: 10px;
        }
        .productos-table td {
            /* Forzar el display a bloque para que se apilen */
            display: block;
            text-align: right;
            border: none;
            /* **AJUSTE FINAL:** Más padding para bajar el input y separarlo de la etiqueta */
            padding: 18px 0 5px 0; 
            position: relative;
        }
        
        /* Pseudo-elemento para mostrar la etiqueta del encabezado */
        .productos-table td::before {
            content: attr(data-label);
            position: absolute;
            left: 0;
            width: 50%; /* Espacio para la etiqueta */
            padding-left: 5px;
            font-weight: bold;
            text-align: left;
            color: #555;
            /* AJUSTE FINAL: Bajar la etiqueta un poco más dentro del nuevo padding */
            top: 2px; 
        }

        /* Etiquetas específicas para cada columna (Necesarias para el data-label del JS) */
        .productos-table tr td:nth-child(1)::before { content: 'No.'; }
        .productos-table tr td:nth-child(2)::before { content: 'Descripción'; }
        .productos-table tr td:nth-child(3)::before { content: 'Unidad'; }
        .productos-table tr td:nth-child(4)::before { content: 'P. Unitario'; }
        .productos-table tr td:nth-child(5)::before { content: 'Total'; }
        .productos-table tr td:nth-child(6) { text-align: left; padding-top: 0; } /* Columna del tacho (eliminar) */
        .productos-table tr td:nth-child(6)::before { content: ''; } 

        /* Asegurar que los inputs usen el 100% del espacio dentro de la celda */
        .productos-table td input {
            width: 100%; 
            text-align: right;
        }
        .productos-table .input-producto { 
            text-align: left; 
        }

        /* Totales: Pasa a ser una columna simple */
        .totales-container {
            flex-direction: column;
            align-items: center; /* Centrar elementos */
        }
        .config-inputs, .totales-table {
            width: 100%;
            max-width: none;
            margin-top: 15px;
        }
        
        /* Botones y Texto */
        .btn-add-row {
            width: 100%;
            box-sizing: border-box;
        }
        .header-content-wrapper {
            padding: 0 10px;
        }
        .logo-module-separator img {
            max-width: 120px;
        }
    }
</style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="../../modulos/cotizaciones.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>

    <?php
        if (!file_exists($ruta_imagen)) {
            echo "<p class='error-message'>⚠️ Error: El archivo **{$nombre_archivo}** no se encontró en la carpeta **images/**. </p>";
        }
    ?>

    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Crear Nueva Cotización</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        <form method="POST" class="form-area" action="nueva_cotizacion.php">
            <input type="hidden" name="id_cliente" id="id_cliente" value="0"> 
            
            <fieldset>
                <legend>Datos Generales y Cliente</legend>
                
                <div class="form-row">
                    <div class="form-group" style="flex: 2;">
                        <label for="id_sede">Sede que realiza la cotización <span style="color:red;">*</span></label>
                        <select id="id_sede" name="id_sede" required>
                            <option value="">-- Seleccione una Sede --</option>
                            <?php foreach ($sedes as $sede): ?>
                                <option value="<?php echo htmlspecialchars($sede['id_sede']); ?>">
                                    <?php echo htmlspecialchars($sede['nombre_comercial']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="flex: 2;">
                        <label for="realiza">Realiza</label>
                        <input type="text" id="realiza" name="realiza" 
                               value="<?php echo htmlspecialchars($nombre_usuario_logueado); ?>" 
                               class="input-readonly" readonly>
                        <input type="hidden" name="id_usuario" value="<?php echo htmlspecialchars($id_usuario_logueado ?? 0); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Tipo de Cliente</label>
                        <div class="client-toggle">
                            <label>
                                <input type="radio" name="cliente_mode" value="existente" id="mode_existente" checked>
                                Cliente Guardado
                            </label>
                            <label>
                                <input type="radio" name="cliente_mode" value="nuevo" id="mode_nuevo">
                                Cliente Nuevo
                            </label>
                        </div>
                    </div>
                    
                </div>

                <div class="form-row" id="row_select_cliente">
                    <div class="form-group" style="flex: 3;">
                        <label for="select_cliente">Seleccionar Cliente Guardado <span style="color:red;">*</span></label>
                        <select id="select_cliente" name="select_cliente" required>
                            <option value="">-- Seleccione un Cliente --</option>
                            <?php foreach ($clientes as $cliente): ?>
                                <option 
                                    value="<?php echo htmlspecialchars($cliente['id_cliente']); ?>"
                                    data-rfc="<?php echo htmlspecialchars($cliente['rfc']); ?>"
                                    data-direccion="<?php echo htmlspecialchars($cliente['dc_direccion_completa'] ?? 'N/A'); ?>"
                                    data-telefono="<?php echo htmlspecialchars($cliente['telefono_principal'] ?? 'N/A'); ?>"
                                >
                                    <?php echo htmlspecialchars($cliente['nombre_completo']); ?> (<?php echo htmlspecialchars($cliente['rfc']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>


                <div id="cliente-data-inputs">
                    <div class="form-row">
                        <div class="form-group" style="flex: 2;">
                            <label for="dc_empresa">Empresa / Razón Social <span style="color:red;">*</span></label>
                            <input type="text" id="dc_empresa" name="dc_empresa" required> 
                        </div>
                        <div class="form-group">
                            <label for="dc_rfc">RFC <span style="color:red;">*</span></label>
                            <input type="text" id="dc_rfc" name="dc_rfc" required maxlength="13"> 
                            
                            <div class="rfc-options">
                                <label>
                                    <input type="checkbox" id="rfc_nacional"> Nacional (XAXX)
                                </label>
                                <label>
                                    <input type="checkbox" id="rfc_extranjero"> Extranjero (XEXX)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group" style="flex: 2;">
                            <label for="dc_direccion">Dirección Fiscal</label>
                            <input type="text" id="dc_direccion" name="dc_direccion">
                        </div>
                        <div class="form-group">
                            <label for="dc_telefono">Teléfono</label>
                            <input type="text" id="dc_telefono" name="dc_telefono" maxlength="20">
                        </div>
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend>Productos y Servicios</legend>
                
                <table class="productos-table">
                    <thead>
                        <tr>
                            <th style="width: 5%;">#</th>
                            <th style="width: 45%;">Producto / Descripción</th>
                            <th style="width: 15%;">Unidad</th>
                            <th style="width: 15%;">P. Unitario</th>
                            <th style="width: 15%;">Total</th>
                            <th style="width: 5%;"></th> </tr>
                    </thead>
                    <tbody id="items-container">
                        </tbody>
                </table>

                <button type="button" class="btn-add-row" onclick="agregarFilaProducto()">
                    <i class="fas fa-plus-circle"></i> Agregar Producto
                </button>
            </fieldset>

            <fieldset>
                <legend>Configuración y Totales</legend>
                
                <div class="totales-container">
                    <div class="config-inputs">
                        <div class="form-group">
                            <label for="tasa_iva">Tasa IVA (%)</label>
                            <input type="number" id="tasa_iva" name="tasa_iva" value="16" min="0" step="0.01" oninput="calcularTotales()">
                            <input type="hidden" name="iva_aplica" id="iva_aplica_input" value="1">
                        </div>
                        <div class="form-group">
                            <label for="pordescuento">Descuento (%)</label>
                            <input type="number" id="pordescuento" name="pordescuento" value="0.00" min="0" max="100" step="0.01" oninput="calcularTotales()">
                        </div>
                        <div class="form-group">
                            <label for="anticipo_monto">Anticipo ($)</label>
                            <input type="number" id="anticipo_monto" name="anticipo_monto" value="0.00" min="0" step="0.01" oninput="calcularTotales()">
                        </div>
                    </div>

                    <table class="totales-table">
                        <tr>
                            <td class="label">Subtotal Bruto:</td>
                            <td class="value" id="subtotal_bruto_display">$0.00</td>
                        </tr>
                        <tr>
                            <td class="label">Descuento aplicado:</td>
                            <td class="value" id="descuento_monto_display">$0.00</td>
                        </tr>
                        <tr>
                            <td class="label">Subtotal Neto:</td>
                            <td class="value" id="subtotal_neto_display">$0.00</td>
                            <input type="hidden" name="subtotal" id="subtotal_input" value="0.00"> </div>
                        <tr>
                            <td class="label">IVA:</td>
                            <td class="value" id="iva_display">$0.00</td>
                            <input type="hidden" name="iva" id="iva_input" value="0.00">
                        </tr>
                        <tr>
                            <td class="label grand-total">TOTAL:</td>
                            <td class="value grand-total" id="total_display">$0.00</td>
                            <input type="hidden" name="total" id="total_input" value="0.00"> </div>
                    </table>
                </div>
            </fieldset>
            
            <div style="margin-top: 25px; text-align: center;">
                <button type="submit" name="guardar_cotizacion" class="btn-add-row" style="padding: 12px 30px; background-color: #b8860b;">
                    <i class="fas fa-save"></i> **Guardar Cotización**
                </button>
            </div>
        </form>

        <a href="<?php echo htmlspecialchars($ruta_lista_cotizaciones); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Cotizaciones
        </a>
    </div>

    <script>
        // Contador global para dar IDs únicos a las filas de productos
        let filaCounter = 0;

        // ===============================================
        // FUNCIONES GLOBALES DE PRODUCTOS Y TOTALES
        // ===============================================

        window.agregarFilaProducto = function() {
            filaCounter++;
            const container = document.getElementById('items-container');
            const newRow = document.createElement('tr');
            const currentId = filaCounter;
            newRow.setAttribute('id', 'row-' + currentId);
            
            // ATENCIÓN: Se agregaron los atributos data-label aquí para la visualización responsive
            newRow.innerHTML = `
                <td data-label="No.">${currentId}</td>
                <td data-label="Descripción">
                    <input type="text" 
                           name="producto[]" 
                           class="input-producto" 
                           placeholder="Descripción del producto o servicio" 
                           required>
                </td>
                <td data-label="Unidad">
                    <input type="number" 
                           name="unidad[]" 
                           class="input-unidad" 
                           min="1" 
                           step="1" 
                           value="1" 
                           oninput="calcularTotalFila(${currentId})" 
                           required>
                </td>
                <td data-label="P. Unitario">
                    <input type="number" 
                           name="pu[]" 
                           class="input-precio" 
                           min="0" 
                           step="0.01" 
                           value="0.00" 
                           oninput="calcularTotalFila(${currentId})" 
                           required>
                </td>
                <td data-label="Total">
                    <input type="text" 
                           id="total-${currentId}" 
                           class="input-total" 
                           value="0.00" 
                           readonly>
                    <input type="hidden" name="precio_total[]" id="total_val-${currentId}" value="0.00">
                </td>
                <td data-label="">
                    <i class="fas fa-trash-alt btn-remove-row" onclick="eliminarFilaProducto(${currentId})"></i>
                </td>
            `;
            container.appendChild(newRow);
            
            reindexarFilas();
            // newRow.querySelector('.input-producto').focus(); // Línea comentada para quitar el focus automático
            calcularTotales();
        }

        window.eliminarFilaProducto = function(id) {
            const row = document.getElementById('row-' + id);
            if (row) {
                row.remove();
                reindexarFilas();
                calcularTotales();
            }
        }

        function reindexarFilas() {
            const rows = document.getElementById('items-container').getElementsByTagName('tr');
            // Nota: filaCounter no se usa aquí para determinar el número de filas,
            // sino para asegurar IDs únicos en la función agregarFilaProducto.
            // Aquí solo reindexamos visualmente y actualizamos eventos.
            Array.from(rows).forEach((row, index) => {
                const newIndex = index + 1;
                const oldId = row.id.split('-')[1];
                
                // 1. Actualizar ID de la fila y el contador visual
                row.id = 'row-' + newIndex;
                row.querySelector('td:first-child').textContent = newIndex;
                
                // 2. Actualizar IDs de inputs y eventos oninput/onclick
                const inputs = row.querySelectorAll('input, i');
                inputs.forEach(input => {
                    if (input.id && input.id.includes(oldId)) {
                        input.id = input.id.replace(oldId, newIndex);
                    }
                    if (input.getAttribute('oninput')) {
                        input.setAttribute('oninput', input.getAttribute('oninput').replace(oldId, newIndex));
                    }
                    if (input.getAttribute('onclick') && input.classList.contains('btn-remove-row')) {
                        input.setAttribute('onclick', `eliminarFilaProducto(${newIndex})`);
                    }
                });
            });
            
            // Si no quedan filas, agregamos la primera de nuevo
            if (rows.length === 0) {
                // Reiniciamos filaCounter si es necesario
                filaCounter = 0; 
                agregarFilaProducto();
            }
        }

        window.calcularTotalFila = function(id) {
            const row = document.getElementById('row-' + id);
            if (!row) return;

            const unidadInput = row.querySelector('input[name="unidad[]"]');
            const puInput = row.querySelector('input[name="pu[]"]');
            const totalDisplay = row.querySelector(`#total-${id}`);
            const totalInput = row.querySelector(`#total_val-${id}`);
            
            let unidad = parseFloat(unidadInput.value) || 0;
            let pu = parseFloat(puInput.value) || 0;
            
            if (unidad < 0) unidad = 0;
            if (pu < 0) pu = 0;

            const total = unidad * pu;
            
            totalDisplay.value = total.toFixed(2);
            totalInput.value = total.toFixed(2);
            
            calcularTotales();
        }
        
        window.calcularTotales = function() {
            const totalInputs = document.querySelectorAll('input[name="precio_total[]"]');
            let subtotalBruto = 0;
            
            totalInputs.forEach(input => {
                subtotalBruto += parseFloat(input.value) || 0;
            });
            
            const pordescuento = parseFloat(document.getElementById('pordescuento').value) || 0;
            const tasaIva = parseFloat(document.getElementById('tasa_iva').value) || 0;
            const anticipoMonto = parseFloat(document.getElementById('anticipo_monto').value) || 0;

            // 1. Calcular Descuento y Subtotal Neto
            const descuentoMonto = subtotalBruto * (pordescuento / 100);
            const subtotalNeto = subtotalBruto - descuentoMonto;

            // 2. Calcular IVA y Total
            const iva = subtotalNeto * (tasaIva / 100);
            const total = subtotalNeto + iva;
            
            // 3. Actualizar displays de totales
            document.getElementById('subtotal_bruto_display').textContent = '$' + subtotalBruto.toFixed(2);
            document.getElementById('descuento_monto_display').textContent = '$' + descuentoMonto.toFixed(2);
            document.getElementById('subtotal_neto_display').textContent = '$' + subtotalNeto.toFixed(2);
            document.getElementById('iva_display').textContent = '$' + iva.toFixed(2);
            document.getElementById('total_display').textContent = '$' + total.toFixed(2);

            // 4. Actualizar inputs ocultos para el envío (tbl_cotizaciones)
            document.getElementById('subtotal_input').value = subtotalNeto.toFixed(2); // Guardamos el neto
            document.getElementById('iva_input').value = iva.toFixed(2);
            document.getElementById('total_input').value = total.toFixed(2);
            document.getElementById('iva_aplica_input').value = (tasaIva > 0) ? '1' : '0';

            // Validar anticipo no mayor al total
            if (anticipoMonto > total) {
                alert("El anticipo no puede ser mayor al TOTAL de la cotización.");
                document.getElementById('anticipo_monto').value = total.toFixed(2);
            }
        }

        // ===============================================
        // FUNCIONES DE CLIENTE Y RFC 
        // ===============================================

        document.addEventListener('DOMContentLoaded', function() {
            // Referencias de elementos de Cliente
            const modeExistente = document.getElementById('mode_existente');
            const modeNuevo = document.getElementById('mode_nuevo');
            const selectCliente = document.getElementById('select_cliente');
            const idClienteHidden = document.getElementById('id_cliente');
            const rowSelectCliente = document.getElementById('row_select_cliente');
            
            // Referencias de elementos de RFC
            const rfcInput = document.getElementById('dc_rfc');
            const rfcNacional = document.getElementById('rfc_nacional');
            const rfcExtranjero = document.getElementById('rfc_extranjero');

            const RFC_NACIONAL_GENERICO = 'XAXX010101000';
            const RFC_EXTRANJERO_GENERICO = 'XEXX010101000';
            
            const camposCliente = {
                empresa: document.getElementById('dc_empresa'),
                rfc: rfcInput,
                direccion: document.getElementById('dc_direccion'),
                telefono: document.getElementById('dc_telefono')
            };

            // Asegurar que haya una fila de producto al cargar
            if (filaCounter === 0) {
                agregarFilaProducto();
            }

            function toggleClientMode(mode) {
                const isExistente = (mode === 'existente');

                rowSelectCliente.style.display = isExistente ? 'flex' : 'none';
                selectCliente.disabled = !isExistente;
                selectCliente.required = isExistente; 

                for (const key in camposCliente) {
                    // *** CAMBIO CLAVE: Usar readOnly en lugar de disabled para permitir el envío ***
                    camposCliente[key].readOnly = isExistente; 
                    camposCliente[key].disabled = false; // Asegura que NUNCA esté disabled para poder enviar
                    
                    camposCliente[key].removeAttribute('required');
                    
                    if (!isExistente) {
                        if (key === 'empresa' || key === 'rfc') {
                            camposCliente[key].setAttribute('required', 'required');
                        }
                    }
                    
                    if (!isExistente && modeNuevo.checked) {
                        camposCliente[key].value = '';
                    }
                }
                
                if (!isExistente) {
                    idClienteHidden.value = 0;
                    selectCliente.value = ''; 
                    
                    if (!rfcNacional.checked && !rfcExtranjero.checked) {
                        rfcInput.readOnly = false; // Asegura que sea editable si no hay RFC genérico
                        rfcInput.value = ''; 
                    } else if (rfcNacional.checked) {
                        rfcInput.value = RFC_NACIONAL_GENERICO;
                        rfcInput.readOnly = true; // Solo lectura si es genérico
                        rfcInput.disabled = false;
                    } else if (rfcExtranjero.checked) {
                        rfcInput.value = RFC_EXTRANJERO_GENERICO;
                        rfcInput.readOnly = true; // Solo lectura si es genérico
                        rfcInput.disabled = false;
                    }
                    camposCliente.empresa.focus();

                } else {
                    rfcNacional.checked = false;
                    rfcExtranjero.checked = false;
                    updateClientFields();
                }
            }

            function updateClientFields() {
                const selectedOption = selectCliente.options[selectCliente.selectedIndex];
                const mode = modeExistente.checked ? 'existente' : 'nuevo';

                if (selectedOption && selectedOption.value && mode === 'existente') {
                    idClienteHidden.value = selectedOption.value; 

                    const nombreCompleto = selectedOption.textContent.substring(0, selectedOption.textContent.lastIndexOf('(')).trim();
                    
                    camposCliente.empresa.value = nombreCompleto;
                    camposCliente.rfc.value = selectedOption.getAttribute('data-rfc');
                    camposCliente.direccion.value = selectedOption.getAttribute('data-direccion');
                    camposCliente.telefono.value = selectedOption.getAttribute('data-telefono');
                    
                } else if (mode === 'existente') {
                    idClienteHidden.value = 0;
                    for (const key in camposCliente) {
                        camposCliente[key].value = '';
                    }
                }
            }

            function handleRfcCheck(checkedBox, genericRfc, companionBox) {
                if (checkedBox.checked && modeExistente.checked) {
                    modeNuevo.checked = true;
                    toggleClientMode('nuevo');
                }

                if (checkedBox.checked) {
                    companionBox.checked = false;
                    rfcInput.value = genericRfc;
                    // *** CAMBIO: Usar readOnly para permitir el envío ***
                    rfcInput.readOnly = true; 
                    rfcInput.disabled = false;
                } else {
                    if (rfcInput.value === genericRfc) {
                        rfcInput.value = '';
                    }
                    if (modeNuevo.checked && !companionBox.checked) {
                        // *** CAMBIO: Quitar readOnly para que sea editable si no se elige genérico ***
                        rfcInput.readOnly = false; 
                    }
                }
            }

            // LISTENERS DE INICIALIZACIÓN
            modeExistente.addEventListener('change', () => toggleClientMode('existente'));
            modeNuevo.addEventListener('change', () => toggleClientMode('nuevo'));
            selectCliente.addEventListener('change', updateClientFields);

            rfcNacional.addEventListener('change', () => {
                handleRfcCheck(rfcNacional, RFC_NACIONAL_GENERICO, rfcExtranjero);
            });

            rfcExtranjero.addEventListener('change', () => {
                handleRfcCheck(rfcExtranjero, RFC_EXTRANJERO_GENERICO, rfcNacional);
            });

            // Inicialización de modo de cliente
            toggleClientMode(modeExistente.checked ? 'existente' : 'nuevo');
        });
    </script>
</body>
</html>