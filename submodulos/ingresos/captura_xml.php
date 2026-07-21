<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ID DE SUBMÓDULO: 39
$id_submodulo_actual = 39;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';

// Iniciar sesión para usar $_SESSION
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_regresar = "../../modulos/ingresos.php"; 
$mensaje = "";
$xml_data_preview = null;
$step = 1; // 1: Carga, 2: Previsualización

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: GUARDA CONFIRMADA (Paso 2)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_save') {
    $step = 2; 

    if (!isset($_SESSION['cfdi_data_to_save'])) {
        $mensaje = "<p class='error-message'>❌ Error de sesión: Los datos del CFDI no se encontraron.</p>";
        $step = 1;
    } else {
        $data = $_SESSION['cfdi_data_to_save'];

        // Validar Duplicidad (UUID)
        $check_sql = "SELECT COUNT(*) FROM tbl_cfdi WHERE uuid = ?";
        $check_stmt = $pdo->prepare($check_sql);
        $check_stmt->execute([$data['uuid']]);

        if ($check_stmt->fetchColumn() > 0) {
            $mensaje = "<p class='error-message'>❌ El CFDI con UUID **{$data['uuid']}** ya existe en el sistema.</p>";
            unset($_SESSION['cfdi_data_to_save']);
            $step = 1;
        } else {
            try {
                $pdo->beginTransaction();

                // a) Insertar Encabezado (tbl_cfdi)
                $sql_insert_cfdi = "INSERT INTO tbl_cfdi 
                    (folio, uuid, fecha, receptor_rfc, receptor_nombre, moneda, total_cfdi, total_subtotales, total_impuestos, full_xml_text, tipodecomprobante) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                
                $stmt_cfdi = $pdo->prepare($sql_insert_cfdi);
                $stmt_cfdi->execute([
                    $data['folio'], $data['uuid'], $data['fecha'], $data['receptor_rfc'], 
                    $data['receptor_nombre'], $data['moneda'], $data['total_cfdi'], 
                    $data['subtotal'], $data['total_impuestos'], $data['xml_content'], $data['tipodecomprobante']
                ]);
                
                $id_cfdi = $pdo->lastInsertId();

                // b) Insertar Detalles (tbl_dcfdi)
                foreach ($data['conceptos'] as $concepto) {
                    $sql_insert_dcfdi = "INSERT INTO tbl_dcfdi 
                        (id_cfdi, cantidad, unidad, descripcion, claveprodserv, valor_unitario, subtotal_concepto, tasa_impuesto, importe_impuesto, total_concepto) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt_dcfdi = $pdo->prepare($sql_insert_dcfdi);
                    $stmt_dcfdi->execute([
                        $id_cfdi,
                        $concepto['cantidad'], 
                        $concepto['unitad'], 
                        $concepto['descripcion'], 
                        $concepto['claveprodserv'], 
                        $concepto['valor_unitario'], 
                        $concepto['subtotal_concepto'], 
                        $concepto['tasa_impuesto'],     
                        $concepto['impuesto_importe'],  
                        $concepto['total_concepto']
                    ]);
                }

                $pdo->commit();
                $mensaje = "<p class='exito-message'>✅ CFDI guardado con éxito (UUID: {$data['uuid']}).</p>";
                unset($_SESSION['cfdi_data_to_save']);
                $step = 1;

            } catch (\Exception $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
                $step = 2;
            }
        }
    }
}

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CARGAR XML PARA PREVIEW (Paso 1)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['archivo_xml'])) {
    unset($_SESSION['cfdi_data_to_save']);
    $file = $_FILES['archivo_xml'];
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        $xml_content = file_get_contents($file['tmp_name']);
        try {
            libxml_use_internal_errors(true); 
            $xml = simplexml_load_string($xml_content);
            if ($xml === false) throw new \Exception("XML no válido.");

            $ns = $xml->getNamespaces(true);
            $xml->registerXPathNamespace('cfdi', $ns['cfdi'] ?? 'http://www.sat.gob.mx/cfd/4');
            $xml->registerXPathNamespace('tfd', 'http://www.sat.gob.mx/TimbreFiscalDigital');

            $timbre = $xml->xpath('//tfd:TimbreFiscalDigital')[0];
            $emisor = $xml->xpath('//cfdi:Emisor')[0];
            $receptor = $xml->xpath('//cfdi:Receptor')[0];
            
            $impuestos_nodes = $xml->xpath('/cfdi:Comprobante/cfdi:Impuestos');
            $total_impuestos = (isset($impuestos_nodes[0]['TotalImpuestosTrasladados'])) ? (float)$impuestos_nodes[0]['TotalImpuestosTrasladados'] : 0.00;

            $conceptos_list = [];
            foreach ($xml->xpath('//cfdi:Concepto') as $con) {
                $tasa = 0; $imp_val = 0;
                $traslado = $con->xpath('.//cfdi:Traslado');
                if(!empty($traslado)) {
                    $tasa = (float)$traslado[0]['TasaOCuota'];
                    $imp_val = (float)$traslado[0]['Importe'];
                }

                $conceptos_list[] = [
                    'cantidad'          => (float)$con['Cantidad'],
                    'unidad'            => (string)$con['Unidad'] ?: ((string)$con['ClaveUnidad'] ?: 'N/A'),
                    'descripcion'       => (string)$con['Descripcion'],
                    'claveprodserv'     => (string)$con['ClaveProdServ'],
                    'valor_unitario'    => (float)$con['ValorUnitario'],
                    'subtotal_concepto' => (float)$con['Importe'],
                    'tasa_impuesto'     => $tasa,
                    'impuesto_importe'  => $imp_val,
                    'total_concepto'    => (float)$con['Importe'] + $imp_val
                ];
            }

            // --- Lógica mejorada para la asignación del Folio ---
            $folio_xml = (string)$xml['Folio'];
            if (empty($folio_xml)) {
                // Si no hay folio, usamos los últimos 8 caracteres del UUID para que sea único
                $uuid_completo = (string)$timbre['UUID'];
                $folio_xml = "TEMP-" . substr($uuid_completo, -8);
            }

            $_SESSION['cfdi_data_to_save'] = [
                'uuid' => (string)$timbre['UUID'],
                'folio' => $folio_xml, // Ahora siempre será único
                'fecha' => (string)$xml['Fecha'],
                'emisor_rfc' => (string)$emisor['Rfc'],
                'emisor_nombre' => (string)$emisor['Nombre'],
                'receptor_rfc' => (string)$receptor['Rfc'],
                'receptor_nombre' => (string)$receptor['Nombre'],
                'moneda' => (string)$xml['Moneda'],
                'total_cfdi' => (float)$xml['Total'],
                'subtotal' => (float)$xml['SubTotal'],
                'total_impuestos' => $total_impuestos,
                'tipodecomprobante' => (string)$xml['TipoDeComprobante'],
                'conceptos' => $conceptos_list,
                'xml_content' => $xml_content
            ];
            $step = 2;
        } catch (\Exception $e) {
            $mensaje = "<p class='error-message'>❌ " . $e->getMessage() . "</p>";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title><?php echo ($step == 2) ? 'Previsualizar CFDI' : 'Cargar CFDI'; ?> - Grupo Corpi</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    <style>
        body { font-family: Arial, sans-serif; padding: 70px 20px; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; background: #fff; box-shadow: 0 2px 5px rgba(0,0,0,0.1); padding: 15px 0; z-index: 1000; }
        .header-content-wrapper { display: flex; justify-content: space-between; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        .welcome-text { text-decoration: none; color: #046240; font-weight: bold; }
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; border: 1px solid #e74c3c; padding: 5px 10px; border-radius: 4px; }
        .form-area-wrapper, .preview-wrapper { max-width: 900px; margin: 20px auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); text-align: left; }
        .error-message { background: #e74c3c; color: white; padding: 10px; border-radius: 4px; margin: 20px auto; max-width: 900px; text-align: center; }
        .exito-message { background: #2ecc71; color: white; padding: 10px; border-radius: 4px; margin: 20px auto; max-width: 900px; text-align: center; }
        .preview-header { display: flex; justify-content: space-between; border-bottom: 1px solid #ddd; padding-bottom: 10px; }
        .preview-col { width: 48%; }
        .preview-col strong { display: block; margin-top: 10px; color: #34495e; }
        .preview-col span { color: #000; }
        .conceptos-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.85em; }
        .conceptos-table th { background: #003366; color: white; padding: 10px; }
        .conceptos-table td { border: 1px solid #ddd; padding: 8px; text-align: center; }
        .summary-footer { text-align: right; margin-top: 20px; font-weight: bold; font-size: 1.1em; border-top: 1px solid #ddd; padding-top: 10px; }
        .summary-footer span { color: #003366; }
        .action-buttons { display: flex; gap: 20px; margin-top: 30px; }
        .btn-confirm, .btn-submit { background: #046240; color: white; border: none; padding: 12px; border-radius: 4px; cursor: pointer; font-weight: bold; width: 100%; font-size: 1.1em; }
        .btn-cancel { background: #95a5a6; color: white; text-decoration: none; padding: 12px; border-radius: 4px; text-align: center; width: 100%; font-weight: bold; font-size: 1.1em; display: block;}
        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #046240; text-decoration: none; font-weight: bold; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            <a href="<?= $ruta_regresar ?>" class="welcome-text"><i class="fas fa-arrow-left"></i> Regresar</a>
            <a href="../../logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Cerrar Sesión</a>
        </div>
    </div>

    <div class="logo-module-separator">
        <img src="<?= $ruta_imagen ?>" style="max-width:180px;">
        <h4><?= ($step == 2) ? 'Previsualizar y Confirmar CFDI' : 'Cargar CFDI (XML) - Ingresos' ?></h4>
    </div>

    <?= $mensaje ?>

    <?php if ($step == 1): ?>
        <div class="form-area-wrapper">
            <form method="POST" enctype="multipart/form-data">
                <label>Seleccionar Archivo CFDI (XML):</label><br><br>
                <input type="file" name="archivo_xml" accept=".xml" required>
                <br><br>
                <button type="submit" class="btn-submit"><i class="fas fa-search"></i> Previsualizar Datos del XML</button>
            </form>
            <a href="lista_cfdi.php" class="btn-lista"><i class="fas fa-list"></i> Ir a Listado de CFDI</a>
        </div>

    <?php elseif ($step == 2 && isset($_SESSION['cfdi_data_to_save'])): 
        $preview = $_SESSION['cfdi_data_to_save'];
    ?>
        <div class="preview-wrapper">
            <h3>Datos de la Factura (CFDI)</h3>
            <div class="preview-header">
                <div class="preview-col">
                    <strong>Tipo de Comprobante:</strong> <span><?= htmlspecialchars($preview['tipodecomprobante']) ?></span>
                    <strong>Folio:</strong> <span><?= htmlspecialchars($preview['folio']) ?></span>
                    <strong>UUID:</strong> <span><?= htmlspecialchars($preview['uuid']) ?></span>
                    <strong>Fecha:</strong> <span><?= date('d/m/Y H:i', strtotime($preview['fecha'])) ?></span>
                </div>
                <div class="preview-col">
                    <strong>Proveedor (Emisor):</strong> <span><?= htmlspecialchars($preview['emisor_nombre']) ?></span>
                    <strong>RFC (Emisor):</strong> <span><?= htmlspecialchars($preview['emisor_rfc']) ?></span>
                    <strong>Receptor (Nosotros):</strong> <span><?= htmlspecialchars($preview['receptor_nombre']) ?></span>
                    <strong>RFC (Receptor):</strong> <span><?= htmlspecialchars($preview['receptor_rfc']) ?></span>
                </div>
            </div>

            <table class="conceptos-table">
                <thead>
                    <tr>
                        <th>Cantidad</th>
                        <th>Unidad</th>
                        <th>Descripción</th>
                        <th>Valor Unitario</th>
                        <th>Subtotal</th>
                        <th>Total Concepto</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($preview['conceptos'] as $c): ?>
                    <tr>
                        <td><?= number_format($c['cantidad'], 2) ?></td>
                        <td><?= htmlspecialchars($c['unidad']) ?></td>
                        <td style="text-align:left;"><?= htmlspecialchars($c['descripcion']) ?></td>
                        <td>$<?= number_format($c['valor_unitario'], 2) ?></td>
                        <td>$<?= number_format($c['subtotal_concepto'], 2) ?></td>
                        <td>$<?= number_format($c['total_concepto'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="summary-footer">
                <p>Subtotal: <span>$<?= number_format($preview['subtotal'], 2) ?></span></p>
                <p>Impuestos: <span>$<?= number_format($preview['total_impuestos'], 2) ?></span></p>
                <p>Total de la Factura: <span>$<?= number_format($preview['total_cfdi'], 2) ?> <?= $preview['moneda'] ?></span></p>
            </div>

            <div class="action-buttons">
                <div style="flex:1"><a href="captura_xml.php" class="btn-cancel"><i class="fas fa-times-circle"></i> Cancelar</a></div>
                <div style="flex:2">
                    <form method="POST">
                        <input type="hidden" name="action" value="confirm_save">
                        <button type="submit" class="btn-confirm"><i class="fas fa-check-circle"></i> Confirmar y Guardar</button>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

</body>
</html>