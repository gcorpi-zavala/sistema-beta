<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID ACTUALIZADO
$id_submodulo_actual = 35; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
// NOTA: Reemplaza '../conexion_seguridad.php' con la ruta correcta si es necesario
require_once '../conexion_seguridad.php'; 
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_lista_prefacturas = "lista_prefacturas.php"; 
$mensaje = "";

// Definición de las opciones de Emisor
$opciones_emisor = [
    'David Alberto Corpi Zavala',
    'GRUPO MULTISERVICIOS DE TELECOMUNICACIONES Y TECNOLOGICOS CORPI S.A.S.'
];

// ----------------------------------------------------
// VARIABLES PARA CARGA DE DATOS EXISTENTES
// ----------------------------------------------------
$id_prefactura = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$prefactura_data = null;
$detalles_data = [];

// Variables para mantener los datos del formulario (se cargarán con los datos de DB si existen)
$tipo_factura_seleccionada = '';
$forma_pago_seleccionada = '';
$metodo_pago_seleccionado = '';
$id_cliente_seleccionado = 0;
// Inicializado vacío para forzar la selección
$iva_seleccionado_db = ''; 
$emisor_seleccionado = ''; 

// =======================================================
// 2. DATOS FIJOS Y CONSULTAS
// =======================================================

// Opciones de Tipos de Factura (ENUM)
$tipos_factura = ['Ingreso', 'Egreso', 'Traslado'];

// Opciones de Método de Pago (ENUM)
$metodos_pago = [
    'PUE' => 'Pago en una sola exhibición',
    'PPD' => 'Pago en parcialidades o diferido',
];

// Opciones de IVA
$opciones_iva = ['Sí', 'No'];

// Opciones de Forma de Pago (SAT)
$formas_pago = [
    '01' => 'Efectivo', '02' => 'Cheque Nominativo', '03' => 'Transferencia electrónica de fondos (incluye SPEI)',
    '04' => 'Tarjeta de crédito', '05' => 'Monedero electrónico', '06' => 'Dinero electrónico',
    '08' => 'Vales de despensa', '28' => 'Tarjeta de débito', '29' => 'Tarjeta de servicios',
    '15' => 'Condonación', '17' => 'Compensación', '24' => 'Novación',
    '25' => 'Confusión', '26' => 'Remisión de deuda', '27' => 'Prescripción o caducidad',
    '30' => 'A satisfacción del acreedor', '31' => 'Aplicación de anticipos', '99' => 'Por definir',
    '12' => 'Dación en pago', '13' => 'Pago por subrogación', '14' => 'Pago por consignación',
    '23' => 'Intermediario pagos',
];

// 3. CONSULTAR CLIENTES
$clientes = [];
$error_clientes = "";
try {
    $sql_clientes = "
        SELECT
            id_cliente,
            CASE
                WHEN tipo = 'Moral' THEN razon_social
                WHEN tipo = 'Fisica' THEN CONCAT(nombres, ' ', apellido_p, ' ', apellido_m)
                ELSE nombre_comercial
            END AS nombre_fiscal
        FROM
            tbl_clientes
        WHERE
            activo = 1
        ORDER BY
            nombre_fiscal ASC";

    $stmt_clientes = $pdo->query($sql_clientes);
    $clientes = $stmt_clientes->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $error_clientes = "<p class='error-message'>❌ Error al cargar clientes: " . $e->getMessage() . "</p>";
}

// ----------------------------------------------------
// LÓGICA DE CARGA: OBTENER DATOS DE LA PREFACTURA EXISTENTE
// ----------------------------------------------------
if ($id_prefactura && $id_prefactura > 0) {
    try {
        // Cargar Encabezado
        $sql_encabezado = "SELECT * FROM tbl_prefacturas WHERE id_prefactura = ? LIMIT 1";
        $stmt_encabezado = $pdo->prepare($sql_encabezado);
        $stmt_encabezado->execute([$id_prefactura]);
        $prefactura_data = $stmt_encabezado->fetch(PDO::FETCH_ASSOC);

        if (!$prefactura_data) {
            // Si la prefactura no existe, redirigir o mostrar error
            $mensaje = "<p class='error-message'>❌ Error: La Prefactura con ID **#{$id_prefactura}** no existe.</p>";
            $id_prefactura = 0; // Invalidar ID
        } else {
            // Cargar Detalles
            $sql_detalles = "SELECT * FROM tbl_dprefacturas WHERE id_prefactura = ? ORDER BY id_dprefactura ASC";
            $stmt_detalles = $pdo->prepare($sql_detalles);
            $stmt_detalles->execute([$id_prefactura]);
            $detalles_data = $stmt_detalles->fetchAll(PDO::FETCH_ASSOC);

            // Asignar valores a las variables de selección del formulario
            $tipo_factura_seleccionada = $prefactura_data['tipo_factura'];
            $forma_pago_seleccionada = $prefactura_data['forma_pago'];
            $metodo_pago_seleccionado = $prefactura_data['metodo_pago'];
            $id_cliente_seleccionado = $prefactura_data['id_cliente'];
            $iva_seleccionado_db = $prefactura_data['incluye_iva'];
            $emisor_seleccionado = $prefactura_data['factura'];
            // $fecha_creacion = $prefactura_data['Fecha']; // Se usará para mostrar
        }

    } catch (\PDOException $e) {
        $mensaje = "<p class='error-message'>❌ Error al cargar los datos de la prefactura: " . $e->getMessage() . "</p>";
        $id_prefactura = 0; // Invalidar ID en caso de error
    }
} else {
    // Si no hay ID válido en la URL
    $mensaje = "<p class='error-message'>❌ Error: ID de prefactura no válido en la URL.</p>";
}


// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: ACTUALIZAR PREFACTURA
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_prefactura_post']) && $id_prefactura > 0) {
    
    // Captura del ID a actualizar (debe coincidir con el cargado)
    $id_prefactura_post = filter_input(INPUT_POST, 'id_prefactura_post', FILTER_VALIDATE_INT);

    if ($id_prefactura_post !== $id_prefactura) {
         $mensaje = "<p class='error-message'>❌ Error de seguridad: ID de prefactura no coincide con el cargado.</p>";
    } else {
        // 4. Captura y limpieza de datos del encabezado
        $tipo_factura_post = filter_input(INPUT_POST, 'tipo_factura', FILTER_SANITIZE_STRING);
        $forma_pago_post = filter_input(INPUT_POST, 'forma_pago', FILTER_SANITIZE_STRING);
        $metodo_pago_post = filter_input(INPUT_POST, 'metodo_pago', FILTER_SANITIZE_STRING);
        $id_cliente_post = filter_input(INPUT_POST, 'id_cliente', FILTER_VALIDATE_INT);
        $incluye_iva_post = filter_input(INPUT_POST, 'incluye_iva', FILTER_SANITIZE_STRING);
        $emisor_post = filter_input(INPUT_POST, 'factura', FILTER_SANITIZE_STRING);
        
        $incluye_iva_db_valor = $incluye_iva_post;

        // Restaurar valores en caso de error de validación
        $tipo_factura_seleccionada = $tipo_factura_post;
        $forma_pago_seleccionada = $forma_pago_post;
        $metodo_pago_seleccionado = $metodo_pago_post;
        $id_cliente_seleccionado = $id_cliente_post;
        $iva_seleccionado_db = $incluye_iva_post;
        $emisor_seleccionado = $emisor_post;


        // 5. VALIDACIÓN BÁSICA DEL ENCABEZADO
        if (empty($emisor_post)) {
            $mensaje = "<p class='error-message'>❌ Debes seleccionar un **Emisor**.</p>";
        } elseif (!$id_cliente_post || $id_cliente_post <= 0) {
            $mensaje = "<p class='error-message'>❌ Debes seleccionar un **Cliente**.</p>";
        } elseif (empty($tipo_factura_post) || !in_array($tipo_factura_post, $tipos_factura)) {
            $mensaje = "<p class='error-message'>❌ Debes seleccionar un **Tipo de factura**.</p>";
        } elseif (empty($forma_pago_post) || !array_key_exists($forma_pago_post, $formas_pago)) {
            $mensaje = "<p class='error-message'>❌ Debes seleccionar una **Forma de pago**.</p>";
        } elseif (empty($metodo_pago_post) || !array_key_exists($metodo_pago_post, $metodos_pago)) {
            $mensaje = "<p class='error-message'>❌ Debes seleccionar un **Método de pago**.</p>";
        } elseif (empty($incluye_iva_post) || !in_array($incluye_iva_post, $opciones_iva)) {
            $mensaje = "<p class='error-message'>❌ Debes seleccionar si **Aplica IVA**.</p>";
        }
        else {
            try {
                // 6. INICIAR TRANSACCIÓN
                $pdo->beginTransaction();

                // 7. Actualizar encabezado de la prefactura (tbl_prefacturas)
                $sql_update_encabezado = "
                    UPDATE tbl_prefacturas SET
                        tipo_factura = ?, forma_pago = ?, metodo_pago = ?, 
                        id_cliente = ?, incluye_iva = ?, factura = ?
                    WHERE id_prefactura = ?";
                $stmt_update_encabezado = $pdo->prepare($sql_update_encabezado);

                // 8. Ejecutar la sentencia de actualización
                if ($stmt_update_encabezado->execute([
                    $tipo_factura_post,
                    $forma_pago_post,
                    $metodo_pago_post,
                    $id_cliente_post,
                    $incluye_iva_db_valor,
                    $emisor_post,
                    $id_prefactura_post
                ])) {
                    // 9. Eliminar detalles existentes (para reinsertarlos)
                    $sql_delete_detalle = "DELETE FROM tbl_dprefacturas WHERE id_prefactura = ?";
                    $stmt_delete_detalle = $pdo->prepare($sql_delete_detalle);
                    $stmt_delete_detalle->execute([$id_prefactura_post]);
                    
                    // 10. Procesamiento de los nuevos detalles (Partidas)
                    if (isset($_POST['producto']) && is_array($_POST['producto'])) {
                        $productos = $_POST['producto'];
                        $cantidades = $_POST['cantidad'];
                        $precios = $_POST['precio_unitario'];

                        $detalle_ok = true;
                        $lineas_insertadas = 0;

                        $sql_insert_detalle = "
                            INSERT INTO tbl_dprefacturas
                                (id_prefactura, producto, cantidad, precio_unitario, subtotal)
                            VALUES
                                (?, ?, ?, ?, ?)";
                        $stmt_insert_detalle = $pdo->prepare($sql_insert_detalle);

                        for ($i = 0; $i < count($productos); $i++) {
                            // Validaciones y sanitización
                            $prod = trim($productos[$i] ?? '');
                            $cant = filter_var($cantidades[$i] ?? 0, FILTER_VALIDATE_FLOAT);
                            $prec = filter_var($precios[$i] ?? 0, FILTER_VALIDATE_FLOAT);

                            if (empty($prod) || $cant <= 0 || $prec < 0) {
                                continue;
                            }

                            $subtotal_calculado = round($cant * $prec, 2);

                            if (!$stmt_insert_detalle->execute([
                                $id_prefactura_post,
                                $prod,
                                $cant,
                                $prec,
                                $subtotal_calculado
                            ])) {
                                $detalle_ok = false;
                                break; 
                            }
                            $lineas_insertadas++;
                        }

                        if ($lineas_insertadas == 0) {
                            $pdo->rollBack();
                            $mensaje = "<p class='error-message'>❌ La prefactura debe contener al menos un producto válido.</p>";
                        }
                        elseif ($detalle_ok) {
                            // 11. COMETER TRANSACCIÓN
                            $pdo->commit();
                            
                            // REDIRECCIÓN PARA MOSTRAR MENSAJE DE ÉXITO Y EVITAR DOBLE ENVÍO
                            header("Location: editar_prefactura.php?id={$id_prefactura_post}&msg=ok");
                            exit;


                        } else {
                            // 12. REVERTIR TRANSACCIÓN
                            $pdo->rollBack();
                            $mensaje = "<p class='error-message'>❌ Error al insertar un detalle de la prefactura. La prefactura fue revertida.</p>";
                        }

                    } else {
                        // 12. REVERTIR TRANSACCIÓN (si no se enviaron detalles)
                        $pdo->rollBack();
                        $mensaje = "<p class='error-message'>❌ La prefactura debe contener al menos una línea de detalle.</p>";
                    }

                } else {
                    // Fallo al actualizar encabezado
                    $pdo->rollBack();
                    $mensaje = "<p class='error-message'>❌ Error al actualizar el encabezado de la prefactura. Inténtalo de nuevo.</p>";
                }
            } catch (\PDOException $e) {
                // Capturar cualquier excepción de la base de datos
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
            }
        }
    }
} 

// Muestra mensaje de éxito DESPUÉS de la redirección
if (isset($_GET['msg']) && $_GET['msg'] === 'ok' && $id_prefactura > 0) {
     // Si viene el parámetro 'msg=ok', cargamos el mensaje de éxito.
     // Se verifica que $id_prefactura > 0 para seguridad.
     $mensaje = "<p class='exito-message'>✅ Prefactura **#{$id_prefactura}** actualizada con éxito.</p>";
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Editar Prefactura #<?php echo htmlspecialchars($id_prefactura); ?> - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* Estilos CSS (Sin cambios, ya optimizados) */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        .welcome-text { text-decoration: none; color: #046240; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .welcome-text i { margin-right: 5px; }
        .welcome-text:hover { color: #034C32; background-color: #ecf0f1; }
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logout-link:hover { background-color: #e74c3c; color: white; }
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .form-area-wrapper {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            text-align: left;
        }
        .form-area label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-area input[type="text"],
        .form-area input[type="number"],
        .form-area select {
            width: 100%;
            padding: 12px;
            margin-bottom: 15px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 1em;
        }
        .header-fields {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .header-fields > div {
            padding: 5px;
        }
        .header-fields > div.field-full { 
            grid-column: span 1;
        }


        /* Estilos para la tabla de detalles */
        #detalles_container {
            border: 1px solid #ccc;
            padding: 15px;
            border-radius: 4px;
            margin-top: 25px;
        }
        #detalles_container h5 {
            margin-top: 0;
            color: #2c3e50;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
        }
        .detalle-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr 40px; 
            gap: 10px;
            align-items: center;
            margin-bottom: 10px;
            border-bottom: 1px dotted #eee;
            padding-bottom: 10px;
        }
        .detalle-row input {
            margin: 0;
            padding: 8px;
        }
        .remove-btn {
            background-color: #e74c3c;
            color: white;
            border: none;
            padding: 8px;
            border-radius: 4px;
            cursor: pointer;
            transition: background-color 0.2s;
            line-height: 1;
        }
        .remove-btn:hover { background-color: #c0392b; }
        .add-btn {
            background-color: #046240;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 4px;
            cursor: pointer;
            transition: background-color 0.2s;
            margin-top: 15px;
        }
        .add-btn:hover { background-color: #034C32; }

        /* Estilos para la sección de Totales */
        #totales_container {
            margin-top: 20px;
            border-top: 2px solid #34495e;
            padding-top: 10px;
            text-align: right;
        }
        #totales_container table {
            width: 50%; 
            margin-left: auto; 
            border-collapse: collapse;
        }
        #totales_container td {
            padding: 8px 15px;
            font-weight: bold;
        }
        #totales_container .label {
            text-align: left;
            font-weight: normal;
        }
        #totales_container .total-final {
            font-size: 1.3em;
            color: #046240;
            border-top: 3px double #34495e;
        }


        .btn-submit {
            background-color: #046240;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            width: 100%;
            font-size: 1.1em;
            margin-top: 30px;
        }
        .btn-submit:hover { background-color: #034C32; }

        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #046240; text-decoration: none; font-weight: bold; }
        .btn-lista i { margin-right: 5px; }

        @media (max-width: 950px) {
            .form-area-wrapper { padding: 15px; }
            .header-fields { grid-template-columns: 1fr; }
            .detalle-row { grid-template-columns: 1fr; }
            #totales_container table { width: 100%; }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="lista_prefacturas.php" class="welcome-text">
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

    <?php if (file_exists($ruta_imagen) && $id_prefactura > 0): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Editar Prefactura #<?php echo htmlspecialchars($id_prefactura); ?> <i class="fa-solid fa-file-pen"></i></h4>
        </div>
    <?php endif; ?>

    <?php
        echo $mensaje; // Mostrar mensajes de éxito o error
        echo $error_clientes; // Mostrar error si falló la carga de clientes
    ?>

    <?php if ($id_prefactura > 0 && $prefactura_data): // Solo mostrar si la prefactura fue cargada ?>
        <div class="form-area-wrapper">
            <form method="POST" class="form-area" id="form_prefactura">
                
                <input type="hidden" name="id_prefactura_post" value="<?php echo htmlspecialchars($id_prefactura); ?>">

                <fieldset>
                    <legend><h5>Datos Generales de la Prefactura</h5></legend>
                    <div class="header-fields">

                        <div>
                            <label for="factura">Emisor:</label>
                            <select id="factura" name="factura" required onchange="calcularTotalesGenerales()">
                                <option value="" disabled <?php if (empty($emisor_seleccionado)) echo 'selected'; ?>>-- Selecciona una opción --</option>
                                <?php foreach ($opciones_emisor as $emisor): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($emisor); ?>"
                                        <?php if ($emisor_seleccionado == $emisor) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($emisor); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="id_cliente">Cliente:</label>
                            <select id="id_cliente" name="id_cliente" required onchange="calcularTotalesGenerales()">
                                <option value="0" disabled <?php if ($id_cliente_seleccionado == 0) echo 'selected'; ?>>-- Selecciona una opción --</option>
                                <?php foreach ($clientes as $cliente): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($cliente['id_cliente']); ?>"
                                        <?php if ($id_cliente_seleccionado == $cliente['id_cliente']) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($cliente['nombre_fiscal']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="tipo_factura">Tipo de Factura:</label>
                            <select id="tipo_factura" name="tipo_factura" required onchange="calcularTotalesGenerales()">
                                 <option value="" disabled <?php if (empty($tipo_factura_seleccionada)) echo 'selected'; ?>>-- Selecciona una opción --</option>
                                <?php foreach ($tipos_factura as $tipo): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($tipo); ?>"
                                        <?php if ($tipo_factura_seleccionada == $tipo) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($tipo); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="forma_pago">Forma de Pago:</label>
                            <select id="forma_pago" name="forma_pago" required onchange="calcularTotalesGenerales()">
                                 <option value="" disabled <?php if (empty($forma_pago_seleccionada)) echo 'selected'; ?>>-- Selecciona una opción --</option>
                                <?php foreach ($formas_pago as $clave => $descripcion): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($clave); ?>"
                                        <?php if ($forma_pago_seleccionada == $clave) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars("{$clave} - {$descripcion}"); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="metodo_pago">Método de Pago:</label>
                            <select id="metodo_pago" name="metodo_pago" required onchange="calcularTotalesGenerales()">
                                <option value="" disabled <?php if (empty($metodo_pago_seleccionado)) echo 'selected'; ?>>-- Selecciona una opción --</option>
                                <?php foreach ($metodos_pago as $clave => $descripcion): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($clave); ?>"
                                        <?php if ($metodo_pago_seleccionado == $clave) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars("{$clave} - {$descripcion}"); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="incluye_iva">¿Aplica IVA?</label>
                            <select id="incluye_iva" name="incluye_iva" required onchange="calcularTotalesGenerales()">
                                <option value="" disabled <?php if (empty($iva_seleccionado_db)) echo 'selected'; ?>>-- Selecciona una opción --</option>
                                <?php foreach ($opciones_iva as $opcion): ?>
                                    <option
                                        value="<?php echo htmlspecialchars($opcion); ?>"
                                        <?php if ($iva_seleccionado_db == $opcion) echo 'selected'; ?>>
                                        <?php echo htmlspecialchars($opcion); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="field-full">
                            <label>Fecha de Creación:</label>
                            <input type="text" value="<?php echo htmlspecialchars(date('d/m/Y', strtotime($prefactura_data['Fecha']))); ?>" readonly style="background-color: #f0f0f0;">
                        </div>
                        
                    </div>
                </fieldset>

                <div id="detalles_container">
                    <h5>Detalles de la Prefactura</h5>

                    <div class="detalle-row">
                        <label style="font-weight: bold;">Producto</label>
                        <label style="font-weight: bold;">Cantidad</label>
                        <label style="font-weight: bold;">Precio Unitario</label>
                        <label style="font-weight: bold;">Subtotal</label>
                        <div></div> </div>

                    <div id="detalle_filas">
                        <?php if (empty($detalles_data)): // Si no hay detalles cargados, poner una línea por defecto ?>
                            <div class="detalle-row">
                                <input type="text" name="producto[]" placeholder="Descripción del producto/servicio" required>
                                <input type="number" name="cantidad[]" value="1.00" step="0.0001" min="0.0001" oninput="calcularSubtotal(this.parentNode); calcularTotalesGenerales();" required>
                                <input type="number" name="precio_unitario[]" value="0.00" step="0.01" min="0.00" oninput="calcularSubtotal(this.parentNode); calcularTotalesGenerales();" required>
                                <input type="number" name="subtotal[]" value="0.00" step="0.01" readonly style="background-color: #f0f0f0;">
                                <button type="button" class="remove-btn" onclick="eliminarFila(this.parentNode)"><i class="fas fa-trash"></i></button>
                            </div>
                        <?php else: // Cargar detalles existentes ?>
                            <?php foreach ($detalles_data as $detalle): ?>
                                <div class="detalle-row">
                                    <input type="text" name="producto[]" placeholder="Descripción del producto/servicio" value="<?php echo htmlspecialchars($detalle['producto']); ?>" required>
                                    <input type="number" name="cantidad[]" value="<?php echo htmlspecialchars(number_format($detalle['cantidad'], 4, '.', '')); ?>" step="0.0001" min="0.0001" oninput="calcularSubtotal(this.parentNode); calcularTotalesGenerales();" required>
                                    <input type="number" name="precio_unitario[]" value="<?php echo htmlspecialchars(number_format($detalle['precio_unitario'], 2, '.', '')); ?>" step="0.01" min="0.00" oninput="calcularSubtotal(this.parentNode); calcularTotalesGenerales();" required>
                                    <input type="number" name="subtotal[]" value="<?php echo htmlspecialchars(number_format($detalle['subtotal'], 2, '.', '')); ?>" step="0.01" readonly style="background-color: #f0f0f0;">
                                    <button type="button" class="remove-btn" onclick="eliminarFila(this.parentNode)"><i class="fas fa-trash"></i></button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <button type="button" class="add-btn" onclick="agregarFilaDetalle(); calcularTotalesGenerales();">
                        <i class="fas fa-plus"></i> Agregar Producto/Servicio
                    </button>
                </div>
                
                <div id="totales_container">
                    <table>
                        <tr>
                            <td class="label">Subtotal:</td>
                            <td id="subtotal_productos">$ 0.00</td>
                        </tr>
                        <tr>
                            <td class="label">IVA:</td>
                            <td id="iva_status_value" style="font-weight: bold; color: #034C32;">No Aplica</td>
                        </tr>
                        <tr class="total-final">
                            <td class="label">TOTAL GENERAL:</td>
                            <td id="total_general">$ 0.00</td>
                        </tr>
                    </table>
                </div>


                <button type="submit" class="btn-submit">
                    <i class="fas fa-save"></i> Actualizar Prefactura
                </button>
            </form>

            <a href="<?php echo htmlspecialchars($ruta_lista_prefacturas); ?>" class="btn-lista">
                <i class="fa-solid fa-list-check"></i> Ir a Listado de Prefacturas
            </a>
        </div>
    <?php endif; ?>

    <script>
        /**
         * Función para agregar una nueva fila de detalle al formulario.
         */
        function agregarFilaDetalle() {
            const container = document.getElementById('detalle_filas');
            const newRow = document.createElement('div');
            newRow.className = 'detalle-row';
            newRow.innerHTML = `
                <input type="text" name="producto[]" placeholder="Descripción del producto/servicio" required>
                <input type="number" name="cantidad[]" value="1.00" step="0.0001" min="0.0001" oninput="calcularSubtotal(this.parentNode); calcularTotalesGenerales();" required>
                <input type="number" name="precio_unitario[]" value="0.00" step="0.01" min="0.00" oninput="calcularSubtotal(this.parentNode); calcularTotalesGenerales();" required>
                <input type="number" name="subtotal[]" value="0.00" step="0.01" readonly style="background-color: #f0f0f0;">
                <button type="button" class="remove-btn" onclick="eliminarFila(this.parentNode)"><i class="fas fa-trash"></i></button>
            `;
            container.appendChild(newRow);
        }

        /**
         * Función para eliminar una fila de detalle del formulario.
         */
        function eliminarFila(rowElement) {
            const detalleFilas = document.getElementById('detalle_filas');
            if (detalleFilas.children.length > 1) {
                rowElement.remove();
                calcularTotalesGenerales(); 
            } else {
                alert("La prefactura debe tener al menos un producto.");
            }
        }

        /**
         * Función para calcular el subtotal de una fila de detalle.
         */
        function calcularSubtotal(rowElement) {
            const cantidadInput = rowElement.querySelector('input[name="cantidad[]"]');
            const precioInput = rowElement.querySelector('input[name="precio_unitario[]"]');
            const subtotalInput = rowElement.querySelector('input[name="subtotal[]"]');

            const cantidad = parseFloat(cantidadInput.value) || 0;
            const precio = parseFloat(precioInput.value) || 0;

            const subtotal = cantidad * precio;

            subtotalInput.value = subtotal.toFixed(2);
        }

        /**
         * Función PRINCIPAL para sumar todos los detalles y mostrar el estado del IVA.
         */
        function calcularTotalesGenerales() {
            const subtotalInputs = document.querySelectorAll('#detalle_filas input[name="subtotal[]"]');
            const incluyeIvaSelect = document.getElementById('incluye_iva');
            // La comprobación es necesaria si la prefactura no se cargó o no se ha seleccionado nada.
            const aplicaIva = incluyeIvaSelect ? incluyeIvaSelect.value === 'Sí' : false;
            
            let subtotalGlobal = 0.00;

            // 1. Sumar todos los subtotales de las líneas
            subtotalInputs.forEach(input => {
                // Forzamos el recálculo de la línea si no está actualizado (al cargar la página)
                const rowElement = input.parentNode;
                calcularSubtotal(rowElement); 
                subtotalGlobal += parseFloat(input.value) || 0.00;
            });
            
            // 2. Determinar el estado del IVA (solo texto)
            let ivaStatusText = "";
            
            if (aplicaIva) {
                ivaStatusText = "Aplica IVA (16.00%)";
            } else {
                 ivaStatusText = "No Aplica IVA (0.00%)";
            }

            // 3. El Total General es igual al Subtotal
            const totalGeneral = subtotalGlobal;
            
            // 4. Mostrar los resultados en el HTML
            document.getElementById('subtotal_productos').textContent = formatCurrency(subtotalGlobal);
            document.getElementById('iva_status_value').textContent = ivaStatusText;
            document.getElementById('total_general').textContent = formatCurrency(totalGeneral);
        }

        /**
         * Función auxiliar para formatear a moneda.
         */
        function formatCurrency(value) {
            return new Intl.NumberFormat('es-MX', {
                style: 'currency',
                currency: 'MXN',
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(value);
        }


        // Ejecutar cálculo inicial al cargar la página
        document.addEventListener('DOMContentLoaded', () => {
            // Recalcular al cargar para asegurar que los totales reflejen los datos cargados de DB
            calcularTotalesGenerales();
        });

    </script>
</body>
</html>