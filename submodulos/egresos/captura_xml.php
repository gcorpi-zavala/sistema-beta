<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ID DE SUBMÓDULO: 5
$id_submodulo_actual = 5;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';

// Iniciar sesión para usar $_SESSION
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_regresar = "../../modulos/egresos.php"; // RUTA CONFIRMADA
$mensaje = "";
$xml_data_preview = null;
$step = 1; // 1: Carga, 2: Previsualización

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: GUARDA CONFIRMADA (Paso 2)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_save') {
    $step = 2; // Aseguramos que se mantenga en el paso 2

    // Verificar si los datos están en la sesión
    if (!isset($_SESSION['cfdi_data_to_save'])) {
        $mensaje = "<p class='error-message'>❌ Error de sesión: Los datos del CFDI no se encontraron. Por favor, vuelve a subir el XML.</p>";
        $step = 1;
    } else {
        $data = $_SESSION['cfdi_data_to_save'];

        // --- 3. Validar Duplicidad (UUID) - Doble Check ---
        $check_sql = "SELECT COUNT(*) FROM tbl_cfde WHERE uuid = ?";
        $check_stmt = $pdo->prepare($check_sql);
        $check_stmt->execute([$data['uuid']]);

        if ($check_stmt->fetchColumn() > 0) {
            $mensaje = "<p class='error-message'>❌ El CFDI con UUID **{$data['uuid']}** ya fue guardado previamente.</p>";
            unset($_SESSION['cfdi_data_to_save']);
            $step = 1;
        } else {
            try {
                // --- Iniciar Transacción y Guardar Datos ---
                $pdo->beginTransaction();

                // a) Insertar Encabezado (tbl_cfde)
                $sql_insert_cfde = "INSERT INTO tbl_cfde 
                    (folio, uuid, fecha, emisor_rfc, emisor_nombre, moneda, total_cfde, total_subtotales, total_impuestos, full_xml_text, tipodecomprobante) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_cfde = $pdo->prepare($sql_insert_cfde);
                
                if (!$stmt_cfde->execute([
                    $data['folio'], 
                    $data['uuid'], 
                    $data['fecha'], 
                    $data['emisor_rfc'], 
                    $data['emisor_nombre'], 
                    $data['moneda'], 
                    $data['total_cfde'], 
                    $data['subtotal'], 
                    $data['total_impuestos'], 
                    $data['xml_content'], 
                    $data['tipodecomprobante']
                ])) {
                    throw new \PDOException("Error al insertar el encabezado CFDI.");
                }
                
                $id_cfde = $pdo->lastInsertId();

                // b) Insertar Detalles (tbl_dcfde) - AJUSTADO a tu estructura
                $sql_insert_dcfde = "INSERT INTO tbl_dcfde 
                    (id_cfde, cantidad, unidad, descripcion, claveprodserv, valor_unitario, subtotal_concepto, tasa_impuesto, importe_impuesto, total_concepto) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_dcfde = $pdo->prepare($sql_insert_dcfde);

                foreach ($data['conceptos'] as $concepto) {
                    
                    if (!$stmt_dcfde->execute([
                        $id_cfde, 
                        $concepto['cantidad'], 
                        $concepto['unidad'], 
                        $concepto['descripcion'], 
                        $concepto['claveprodserv'], 
                        // Cambio: Se usan los nuevos nombres de columna/array
                        $concepto['valorunitario'], // Corresponde a valor_unitario en DB
                        $concepto['importe'],       // Corresponde a subtotal_concepto en DB
                        $concepto['impuesto_tasa'], // Corresponde a tasa_impuesto en DB
                        $concepto['impuesto_importe'], // Corresponde a importe_impuesto en DB
                        $concepto['total_concepto']
                    ])) {
                        throw new \PDOException("Error al insertar los detalles del CFDI.");
                    }
                }

                // --- Commit y Éxito ---
                $pdo->commit();
                $mensaje = "<p class='exito-message'>✅ CFDI (UUID: **{$data['uuid']}**) cargado y guardado con éxito. Total: $ **" . number_format($data['total_cfde'], 2) . "** {$data['moneda']}.</p>";
                // Limpiar la sesión
                unset($_SESSION['cfdi_data_to_save']);
                $step = 1; // Volver al paso de carga

            } catch (\PDOException $e) {
                // Manejo de errores de DB
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $mensaje = "<p class='error-message'>❌ Error de base de datos al guardar CFDI: " . $e->getMessage() . "</p>";
            } catch (\Exception $e) {
                $mensaje = "<p class='error-message'>❌ Error inesperado: " . $e->getMessage() . "</p>";
            }
        }
    }
}

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CARGAR XML PARA PREVIEW (Paso 1)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['archivo_xml'])) {
    
    // Limpiar sesión previa
    unset($_SESSION['cfdi_data_to_save']);

    // --- 1. Manejo del archivo subido y validación ---
    $file = $_FILES['archivo_xml'];
    
    if ($file['error'] !== UPLOAD_ERR_OK || $file['type'] !== 'text/xml' && pathinfo($file['name'], PATHINFO_EXTENSION) !== 'xml') {
        $mensaje = "<p class='error-message'>❌ Error: Asegúrate de que el archivo sea un XML y se haya subido correctamente.</p>";
    } else {
        $xml_content = file_get_contents($file['tmp_name']);
        
        try {
            // Suprimir errores de XML mal formado
            libxml_use_internal_errors(true); 
            $xml = simplexml_load_string($xml_content);
            libxml_use_internal_errors(false);

            if ($xml === false) {
                    throw new \Exception("El archivo XML está mal formado o no es válido.");
            }

            // Registrar namespaces para compatibilidad con CFDI 4.0
            $xml->registerXPathNamespace('cfdi', 'http://www.sat.gob.mx/cfd/4');
            $xml->registerXPathNamespace('tfd', 'http://www.sat.gob.mx/TimbreFiscalDigital');

            $timbre_nodes = $xml->xpath('//cfdi:Complemento/tfd:TimbreFiscalDigital');
            
            if (empty($timbre_nodes)) {
                    throw new \Exception("No se encontró el nodo de Timbre Fiscal Digital (UUID) en el XML. Verifique la versión.");
            }

            $cfdi_data = $xml->xpath('/cfdi:Comprobante')[0];
            $emisor_data = $xml->xpath('/cfdi:Comprobante/cfdi:Emisor')[0];
            $receptor_data = $xml->xpath('/cfdi:Comprobante/cfdi:Receptor')[0]; 
            $timbre = $timbre_nodes[0];
            
            // Extracción de datos
            $uuid = (string)$timbre['UUID'];
            $folio = (string)$cfdi_data['Folio'] ?: 'N/A';
            $fecha_cfdi = (string)$cfdi_data['Fecha'];
            $emisor_rfc = (string)$emisor_data['Rfc'];
            $emisor_nombre = (string)$emisor_data['Nombre'] ?: 'N/A';
            $receptor_rfc = (string)$receptor_data['Rfc']; 
            $receptor_nombre = (string)$receptor_data['Nombre'] ?: 'N/A'; 
            $moneda = (string)$cfdi_data['Moneda'];
            $total_cfde = (float)$cfdi_data['Total'];
            $subtotal = (float)$cfdi_data['SubTotal'] ?: 0.00;
            $tipodecomprobante = (string)$cfdi_data['TipoDeComprobante'];
            
            $impuestos_nodes = $xml->xpath('/cfdi:Comprobante/cfdi:Impuestos');
            $total_impuestos = (!empty($impuestos_nodes) && isset($impuestos_nodes[0]['TotalImpuestosTrasladados'])) ? (float)$impuestos_nodes[0]['TotalImpuestosTrasladados'] : 0.00;

            // --- 3. Validar Duplicidad (UUID) ---
            $check_sql = "SELECT COUNT(*) FROM tbl_cfde WHERE uuid = ?";
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->execute([$uuid]);

            if ($check_stmt->fetchColumn() > 0) {
                // Error: El XML ya existe.
                $mensaje = "<p class='error-message'>❌ El CFDI con UUID **{$uuid}** ya fue guardado previamente.</p>";
                $step = 1;
            } else {
                
                // --- 4. Extraer Conceptos para Previsualización ---
                $conceptos_list = [];
                $conceptos_nodes = $xml->xpath('/cfdi:Comprobante/cfdi:Conceptos/cfdi:Concepto');

                foreach ($conceptos_nodes as $concepto) {
                    $concepto_data = [
                        'cantidad' => (float)$concepto['Cantidad'],
                        'unidad' => (string)$concepto['ClaveUnidad'] ?: 'N/A',
                        'descripcion' => (string)$concepto['Descripcion'],
                        'claveprodserv' => (string)$concepto['ClaveProdServ'] ?: 'N/A',
                        'valorunitario' => (float)$concepto['ValorUnitario'], // Se mapea a valor_unitario en DB
                        'importe' => (float)$concepto['Importe'],             // Se mapea a subtotal_concepto en DB
                        'impuesto_tasa' => 0.0000,                           // Se mapea a tasa_impuesto en DB
                        'impuesto_importe' => 0.00,                          // Se mapea a importe_impuesto en DB
                    ];

                    $traslados_concepto = $concepto->xpath('cfdi:Impuestos/cfdi:Traslados/cfdi:Traslado');
                    if (!empty($traslados_concepto)) {
                        $traslado = $traslados_concepto[0];
                        $concepto_data['impuesto_tasa'] = (float)$traslado['TasaOCuota'] ?: 0.0000;
                        $concepto_data['impuesto_importe'] = (float)$traslado['Importe'] ?: 0.00;
                    }
                    $concepto_data['total_concepto'] = $concepto_data['importe'] + $concepto_data['impuesto_importe'];
                    $conceptos_list[] = $concepto_data;
                }
                
                // Almacenar todos los datos necesarios en el array para Previsualización
                $xml_data_preview = [
                    'uuid' => $uuid,
                    'folio' => $folio,
                    'fecha' => $fecha_cfdi,
                    'emisor_rfc' => $emisor_rfc,
                    'emisor_nombre' => $emisor_nombre,
                    'receptor_rfc' => $receptor_rfc,
                    'receptor_nombre' => $receptor_nombre,
                    'moneda' => $moneda,
                    'total_cfde' => $total_cfde,
                    'subtotal' => $subtotal,
                    'total_impuestos' => $total_impuestos,
                    'tipodecomprobante' => $tipodecomprobante,
                    'conceptos' => $conceptos_list,
                    'xml_content' => $xml_content,
                ];

                // Almacenar en sesión para el Paso 2 (Guardar)
                $_SESSION['cfdi_data_to_save'] = $xml_data_preview;

                $step = 2; // Pasar al paso de previsualización
            }

        } catch (\Exception $e) {
            // Manejo de errores de XML
            $mensaje = "<p class='error-message'>❌ Error al procesar el archivo XML: " . $e->getMessage() . "</p>";
            $step = 1;
        }
    }
}
// ----------------------------------------------------
// FIN DE LA LÓGICA
// ----------------------------------------------------
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title><?php echo ($step == 2) ? 'Previsualizar CFDI' : 'Cargar CFDI'; ?> - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* Estilos CSS Base */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        .welcome-text { text-decoration: none; color: #3498db; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .welcome-text i { margin-right: 5px; }
        .welcome-text:hover { color: #2980b9; background-color: #ecf0f1; }
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logout-link:hover { background-color: #e74c3c; color: white; }
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        
        .form-area-wrapper {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            text-align: left;
        }
        
        /* Estilos de la Tabla de Previsualización */
        .preview-wrapper {
            max-width: 900px;
            margin: 20px auto;
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            text-align: left;
        }
        .preview-header { 
            display: flex; 
            justify-content: space-between; 
            align-items: flex-start; 
            margin-bottom: 20px; 
            padding-bottom: 10px; 
            border-bottom: 1px solid #ddd;
        }
        .preview-col { width: 48%; }
        
        /* Estilos para etiquetas (strong) */
        .preview-header strong { 
            display: block; 
            margin-top: 10px; 
            color: #34495e; 
            font-weight: bold; 
        }
        /* Ajuste: Valor en negro y sin negritas (span) */
        .preview-header span { 
            color: #000000; /* Negro puro */
            font-weight: normal; 
        }
        
        .conceptos-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.85em; }
        .conceptos-table th, .conceptos-table td { border: 1px solid #ddd; padding: 8px; text-align: center; }
        /* Fondo Azul Rey a las cabeceras */
        .conceptos-table th { 
            background-color: #003366; 
            color: white; 
        }
        .conceptos-table .totals td { 
            font-weight: bold; 
            background-color: #ecf0f1;
            text-align: right; 
        }
        .conceptos-table .totals td:first-child { 
            text-align: left; 
            background-color: #fff;
            border-color: #fff;
        }
        
        .summary-footer { 
            text-align: right; 
            margin-top: 20px; 
            padding-top: 10px; 
            border-top: 1px solid #ddd; 
            font-weight: bold; 
            font-size: 1.1em;
        }
        .summary-footer p { margin: 5px 0; }
        /* CAMBIO SOLICITADO: Color Azul Rey para los valores del resumen */
        .summary-footer span { color: #003366; } 

        /* Contenedor de botones para la separación y ancho desigual */
        .action-buttons {
            display: flex;
            justify-content: space-between;
            gap: 20px; 
            margin-top: 30px; 
        }
        
        /* Ajuste clave para forzar el ancho: Usar flex-basis: 0 y diferentes flex-grow */
        /* Contenedor CANCELAR: flex-grow: 1 (Más corto) */
        .action-buttons > a { 
            flex: 1 1 0; 
        }
        /* Contenedor CONFIRMAR: flex-grow: 2 (Más ancho, relación 2:1) */
        .action-buttons > form { 
            flex: 2 1 0; 
        }

        .btn-submit, .btn-confirm {
            background-color: #b8860b;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            width: 100%; /* El botón ocupa todo el contenedor flex asignado */
            font-size: 1.1em;
        }
        .btn-confirm:hover, .btn-submit:hover {
            background-color: #a3750a;
        }
        
        .btn-cancel {
            display: block; 
            text-align: center;
            background-color: #95a5a6;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            width: 100%; /* El link ocupa todo el contenedor flex asignado */
            font-size: 1.1em;
            text-decoration: none; 
        }
        .btn-cancel:hover {
            background-color: #7f8c8d;
        }

        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #3498db; text-decoration: none; font-weight: bold; }
        .btn-lista i { margin-right: 5px; }

        @media (max-width: 900px) {
            .preview-header { flex-direction: column; }
            .preview-col { width: 100%; margin-bottom: 10px; }
            .conceptos-table { display: block; overflow-x: auto; white-space: nowrap; }
            .conceptos-table th, .conceptos-table td { min-width: 100px; }
            .preview-wrapper { padding: 15px; }
            .form-area-wrapper { padding: 15px; }
            /* En móvil, los botones se apilan y vuelven a ocupar el 100% de ancho */
            .action-buttons { flex-direction: column; gap: 10px; } 
            .action-buttons > a, .action-buttons > form {
                flex-grow: 1; /* Reset a tamaño igual */
                flex-basis: auto; /* Reset a auto */
            }
        }
    </style>

    <script>
        function showFileName() {
            var input = document.getElementById('archivo_xml');
            var label = document.getElementById('file_name_label');
            if (input.files.length > 0) {
                label.innerText = 'Archivo seleccionado: ' + input.files[0].name;
                label.style.display = 'block';
            } else {
                label.innerText = '';
                label.style.display = 'none';
            }
        }
    </script>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="<?php echo htmlspecialchars($ruta_regresar); ?>" class="welcome-text">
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
            <h4><?php echo ($step == 2 && $xml_data_preview) ? 'Previsualizar y Confirmar CFDI' : 'Cargar CFDI (XML) - Egresos'; ?></h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>
    
    <?php if ($step == 1): // Formulario de carga de XML ?>
        <div class="form-area-wrapper">
            <form method="POST" class="form-area" enctype="multipart/form-data">

                <label for="archivo_xml">Seleccionar Archivo CFDI (XML):</label>
                <input type="file" id="archivo_xml" name="archivo_xml" accept=".xml" onchange="showFileName()" required>
                <br><br>
                <p id="file_name_label" style="margin-top:-10px; font-size:0.9em; color:#34495e; display:none;"></p>

                <button type="submit" class="btn-submit">
                    <i class="fas fa-search"></i> Previsualizar Datos del XML
                </button>
            </form>

            <a href="lista_cfdi.php" class="btn-lista">
                <i class="fas fa-list"></i> Ir a Listado de CFDI
            </a>
        </div>

    <?php elseif ($step == 2 && $xml_data_preview): // Previsualización ?>

        <div class="preview-wrapper">
            <h3>Datos de la Factura (CFDI)</h3>

            <div class="preview-header">
                <div class="preview-col">
                    <strong>Tipo de Comprobante:</strong> <span><?php echo htmlspecialchars($xml_data_preview['tipodecomprobante']); ?></span>
                    <strong>Folio:</strong> <span><?php echo htmlspecialchars($xml_data_preview['folio']); ?></span>
                    <strong>UUID:</strong> <span><?php echo htmlspecialchars($xml_data_preview['uuid']); ?></span>
                    <strong>Fecha:</strong> <span><?php echo htmlspecialchars(date('d/m/Y H:i:s', strtotime($xml_data_preview['fecha']))); ?></span>
                </div>
                <div class="preview-col">
                    <strong>Proveedor (Emisor):</strong> <span><?php echo htmlspecialchars($xml_data_preview['emisor_nombre']); ?></span>
                    <strong>RFC (Emisor):</strong> <span><?php echo htmlspecialchars($xml_data_preview['emisor_rfc']); ?></span>
                    <strong>Receptor (Nosotros):</strong> <span><?php echo htmlspecialchars($xml_data_preview['receptor_nombre']); ?></span>
                    <strong>RFC (Receptor):</strong> <span><?php echo htmlspecialchars($xml_data_preview['receptor_rfc']); ?></span>
                </div>
            </div>

            <h4>Conceptos</h4>
            <div style="overflow-x: auto;">
                <table class="conceptos-table">
                    <thead>
                        <tr>
                            <th>Cantidad</th>
                            <th>Unidad</th>
                            <th>Descripción</th>
                            <th>Clave Prod.</th>
                            <th style="text-align: right;">Valor Unitario</th>
                            <th style="text-align: right;">Subtotal</th>
                            <th style="text-align: center;">Tasa Imp.</th>
                            <th style="text-align: right;">Importe Imp.</th>
                            <th style="text-align: right;">Total Concepto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_conceptos_sum = 0;
                        foreach ($xml_data_preview['conceptos'] as $concepto): 
                            $total_conceptos_sum += $concepto['total_concepto'];
                        ?>
                        <tr>
                            <td><?php echo number_format($concepto['cantidad'], 2); ?></td>
                            <td><?php echo htmlspecialchars($concepto['unidad']); ?></td>
                            <td style="text-align: left;"><?php echo htmlspecialchars($concepto['descripcion']); ?></td>
                            <td><?php echo htmlspecialchars($concepto['claveprodserv']); ?></td>
                            <td style="text-align: right;">$<?php echo number_format($concepto['valorunitario'], 4); ?></td>
                            <td style="text-align: right;">$<?php echo number_format($concepto['importe'], 2); ?></td>
                            <td style="text-align: center;"><?php echo number_format($concepto['impuesto_tasa'] * 100, 2); ?>%</td>
                            <td style="text-align: right;">$<?php echo number_format($concepto['impuesto_importe'], 2); ?></td>
                            <td style="text-align: right;">$<?php echo number_format($concepto['total_concepto'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <tr class="totals">
                            <td colspan="5" style="text-align: left; font-weight: normal; background-color: white; border: none;"></td>
                            <td style="text-align: right;">$<?php echo number_format($xml_data_preview['subtotal'], 2); ?></td>
                            <td style="text-align: left; font-weight: normal; background-color: white; border: none;"></td>
                            <td style="text-align: right;">$<?php echo number_format($xml_data_preview['total_impuestos'], 2); ?></td>
                            <td style="text-align: right;">$<?php echo number_format($total_conceptos_sum, 2); ?></td> 
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="summary-footer">
                <p>Moneda: <span><?php echo htmlspecialchars($xml_data_preview['moneda']); ?></span></p>
                <p>Total de la Factura (XML): <span>$<?php echo number_format($xml_data_preview['total_cfde'], 2); ?></span></p>
            </div>
            
            <div class="action-buttons">
                
                <a href="captura_xml.php" class="btn-cancel">
                    <i class="fas fa-times-circle"></i> Cancelar y Volver a Cargar
                </a>

                <form method="POST">
                    <input type="hidden" name="action" value="confirm_save">
                    <button type="submit" class="btn-confirm">
                        <i class="fas fa-check-circle"></i> Confirmar y Guardar CFDI en DB
                    </button>
                </form>
            </div>
            </div>
    <?php endif; ?>

</body>
</html>