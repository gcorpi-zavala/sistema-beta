<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID DEFINITIVO: Usamos un ID placeholder (ej. 37) para un nuevo módulo de CFDI.
$id_submodulo_actual = 40; 

// 🔑 CLAVE 1: INICIAMOS LA SESIÓN aquí (o asegurarnos de que esté en conexion_seguridad.php)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo_logo = "logo.jpg";
$ruta_imagen_logo = "../../images/{$nombre_archivo_logo}";
$ruta_documentos_fisico = "../../documentos/"; 
$ruta_documentos_web = "../../documentos/"; 

// Constantes para el manejo de archivos
$TAMANO_MAXIMO = 5 * 1024 * 1024; // 5 MB
$TIPOS_PERMITIDOS = ['application/pdf']; 

// Variables de estado y datos
$cfdis = [];
$mensaje = "";

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: ACTUALIZACIÓN DE ESTATUS (CANCELAR)
// ----------------------------------------------------
if (isset($_GET['accion']) && $_GET['accion'] == 'cancelar' && isset($_GET['id'])) {
    $id_a_cancelar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    
    if ($id_a_cancelar) {
        try {
            $sql_update_status = "UPDATE tbl_cfdi SET estatus = 'Cancelada' WHERE id_cfdi = ?";
            $stmt_update_status = $pdo->prepare($sql_update_status);
            
            if ($stmt_update_status->execute([$id_a_cancelar])) {
                $_SESSION['mensaje_exito'] = "🗑️ CFDI #{$id_a_cancelar} cancelado correctamente.";
                header("Location: lista_cfdi.php");
                exit();
            } else {
                $mensaje = "<p class='error-message'>❌ Error al cancelar el CFDI.</p>";
            }

        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al cancelar: " . $e->getMessage() . "</p>";
        }
    }
}


// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: SUBIDA/RESUBIDA DE PDF (UPDATE)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'subir_pdf') {
    $id_a_actualizar = filter_input(INPUT_POST, 'id_cfdi_pdf', FILTER_VALIDATE_INT);
    
    if ($id_a_actualizar) {
        
        $documento_borrar = null;
        $documento_subido = false;

        try {
            $sql_get_doc = "SELECT pdf_ruta FROM tbl_cfdi WHERE id_cfdi = ?";
            $stmt_get_doc = $pdo->prepare($sql_get_doc);
            $stmt_get_doc->execute([$id_a_actualizar]);
            $documento_borrar = $stmt_get_doc->fetchColumn();
            
            $ruta_documento_final = $documento_borrar; 

            if (isset($_FILES['pdf_cfdi']) && $_FILES['pdf_cfdi']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['pdf_cfdi'];
                
                if ($file['size'] > $TAMANO_MAXIMO) {
                    $mensaje = "<p class='error-message'>❌ Error de archivo: El archivo es demasiado grande (Máx. 5MB).</p>";
                    goto end_update_pdf; 
                }
                
                if (!in_array($file['type'], $TIPOS_PERMITIDOS)) {
                    $mensaje = "<p class='error-message'>❌ Error de archivo: Tipo de archivo no permitido. Solo PDF.</p>";
                    goto end_update_pdf;
                }

                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $nombre_archivo_unico = uniqid('cfdi_') . '.' . $extension;
                $ruta_destino_fisica = $ruta_documentos_fisico . $nombre_archivo_unico;
                $ruta_documento_final = "documentos/" . $nombre_archivo_unico; 

                if (move_uploaded_file($file['tmp_name'], $ruta_destino_fisica)) {
                    $documento_subido = true;
                    
                    if (!empty($documento_borrar) && strpos($documento_borrar, 'documentos/') === 0) {
                        $nombre_archivo_viejo = basename($documento_borrar);
                        $ruta_completa_fisica_vieja = $ruta_documentos_fisico . $nombre_archivo_viejo;
                        if (file_exists($ruta_completa_fisica_vieja)) {
                            unlink($ruta_completa_fisica_vieja);
                        }
                    }
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al mover el archivo subido al servidor.</p>";
                    goto end_update_pdf;
                }
            } else {
                 $mensaje = "<p class='error-message'>❌ Error: Debe seleccionar un archivo PDF para subir.</p>";
                 goto end_update_pdf;
            }
            
            $sql_update = "
                UPDATE tbl_cfdi 
                SET 
                    pdf_ruta = :pdf_ruta, 
                    pdf_cargado = 'SI'
                WHERE 
                    id_cfdi = :id
            ";

            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->bindParam(':pdf_ruta', $ruta_documento_final); 
            $stmt_update->bindParam(':id', $id_a_actualizar, PDO::PARAM_INT);

            if ($stmt_update->execute()) {
                $_SESSION['mensaje_exito'] = "✅ PDF del CFDI #{$id_a_actualizar} actualizado correctamente.";
                header("Location: lista_cfdi.php");
                exit();
            } else {
                $mensaje = "<p class='error-message'>❌ Error al actualizar la ruta del PDF en la base de datos.</p>";
            }

        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al subir PDF: " . $e->getMessage() . "</p>";
        }
    }
}
end_update_pdf: 

if (isset($_SESSION['mensaje_exito'])) {
    $mensaje = "<p class='exito-message'>" . $_SESSION['mensaje_exito'] . "</p>";
    unset($_SESSION['mensaje_exito']);
}

// ----------------------------------------------------
// LÓGICA DE LECTURA (READ)
// ----------------------------------------------------
try {
    $sql = "
        SELECT 
            id_cfdi, 
            folio, 
            uuid,
            DATE_FORMAT(fecha, '%Y/%m/%d') AS fecha_formato, 
            receptor_nombre,
            pdf_cargado,
            pdf_ruta,
            estatus
        FROM 
            tbl_cfdi
        ORDER BY 
            fecha DESC, id_cfdi DESC
    ";
    $stmt = $pdo->query($sql);
    $cfdis = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
    }
}

function get_pdf_path($pdf_ruta) {
    if (empty($pdf_ruta) || $pdf_ruta == 'NO') {
        return null;
    }
    $nombre_archivo = basename($pdf_ruta);
    return $GLOBALS['ruta_documentos_web'] . $nombre_archivo;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Listado de CFDI</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" />
    <style>
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        .welcome-text { text-decoration: none; color: #3498db; font-weight: bold; }
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; border: 1px solid #e74c3c; padding: 5px 10px; border-radius: 4px; }
        .logo-module-separator img { max-width: 180px; margin-bottom: 10px; }
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; max-width: 1200px; margin: 20px auto; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; max-width: 1200px; margin: 20px auto; }
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th, .data-table td { padding: 12px; border: 1px solid #ddd; }
        .data-table th { background-color: #34495e; color: white; }
        .action-link { text-decoration: none; margin: 0 5px; font-size: 1.1em; }
        .action-view { color: #3498db; }
        .action-upload { color: #2ecc71; cursor: pointer; }
        .status-button { padding: 5px 10px; border-radius: 4px; font-weight: bold; border: none; color: white; }
        .status-timbrada { background-color: #2ecc71; }
        .status-cancelada { background-color: #e74c3c; }

        .modal-overlay { position: fixed; z-index: 2000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.7); display: none; align-items: center; justify-content: center; }
        .modal-content { background-color: #fff; padding: 20px; border-radius: 8px; width: 90%; max-width: 500px; position: relative; }
        .modal-close-btn { position: absolute; top: 10px; right: 15px; font-size: 25px; cursor: pointer; }
        #docViewer iframe { width: 100%; height: 80vh; }
        .btn-submit-pdf { background-color: #2ecc71; color: white; padding: 12px; border: none; border-radius: 4px; width: 100%; cursor: pointer; font-weight: bold; margin-top: 15px; }
        
        /* Estilo para el UUID en el modal */
        .uuid-display { background: #f4f4f4; padding: 10px; border-radius: 4px; font-family: monospace; font-size: 0.9em; color: #555; border-left: 4px solid #b8860b; margin: 10px 0; word-break: break-all; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            <a href="../../modulos/ingresos.php" class="welcome-text"><i class="fas fa-arrow-left"></i> Regresar</a>
            <a href="../../logout.php" class="logout-link">Cerrar Sesión</a>
        </div>
    </div>
    
    <div class="logo-module-separator">
        <?php if (file_exists($ruta_imagen_logo)): ?>
            <img src='<?php echo $ruta_imagen_logo; ?>' alt='Logo'>
        <?php endif; ?>
        <h4>Listado de Comprobantes Fiscales (CFDI)</h4>
    </div>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Folio</th>
                    <th>Fecha</th>
                    <th>Emisor</th>
                    <th style="text-align: center;">PDF</th>
                    <th style="text-align: center;">Acciones</th> 
                    <th style="text-align: center;">Estatus</th> 
                </tr>
            </thead>
            <tbody>
                <?php foreach ($cfdis as $cfdi): 
                    $pdf_cargado = $cfdi['pdf_cargado'] === 'SI';
                    $pdf_path = get_pdf_path($cfdi['pdf_ruta']);
                ?>
                    <tr>
                        <td><?php echo htmlspecialchars($cfdi['folio'] ?? 'N/A'); ?></td> 
                        <td><?php echo htmlspecialchars($cfdi['fecha_formato']); ?></td>
                        <td><?php echo htmlspecialchars($cfdi['receptor_nombre'] ?? 'N/A'); ?></td>
                        <td style="text-align: center; font-weight: bold; color: <?php echo $pdf_cargado ? '#2ecc71' : '#e74c3c'; ?>;">
                            <?php echo $pdf_cargado ? 'SÍ' : 'NO'; ?>
                        </td>
                        <td style="text-align: center;">
                            <?php if ($pdf_cargado): ?>
                                <a href="#" class="action-link action-view" onclick="abrirModalDocumento('<?php echo $pdf_path; ?>'); return false;"><i class="fas fa-eye"></i></a>
                                <a href="#" class="action-link action-upload" onclick="abrirModalPdf(<?php echo $cfdi['id_cfdi']; ?>, 'Resubir', '<?php echo $cfdi['uuid']; ?>'); return false;"><i class="fas fa-redo"></i></a>
                            <?php else: ?>
                                <a href="#" class="action-link action-upload" onclick="abrirModalPdf(<?php echo $cfdi['id_cfdi']; ?>, 'Subir', '<?php echo $cfdi['uuid']; ?>'); return false;"><i class="fas fa-upload"></i></a>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: center;">
                            <span class="status-button <?php echo ($cfdi['estatus'] == 'Timbrada') ? 'status-timbrada' : 'status-cancelada'; ?>">
                                <?php echo htmlspecialchars($cfdi['estatus']); ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div id="pdfModalOverlay" class="modal-overlay">
        <div class="modal-content">
            <span class="modal-close-btn" onclick="cerrarModalPdf()">&times;</span>
            <h2 id="pdfModalTitle"><i class="fas fa-file-pdf"></i> <span id="pdfActionTitle">Subir</span> PDF</h2>
            
            <div style="text-align: left; margin-bottom: 15px;">
                <label style="font-weight: bold; color: #34495e;">Folio Fiscal (UUID):</label>
                <div id="uuidDisplayContainer" class="uuid-display">Cargando...</div>
            </div>

            <form id="formPdfCfdi" method="POST" enctype="multipart/form-data" action="lista_cfdi.php">
                <input type="hidden" name="id_cfdi_pdf" id="id_cfdi_pdf">
                <input type="hidden" name="accion" value="subir_pdf"> 
                <div style="text-align: left;">
                    <label>Seleccionar Archivo PDF:</label>
                    <input type="file" name="pdf_cfdi" accept="application/pdf" required style="width: 100%; margin-top: 5px;">
                </div>
                <button type="submit" class="btn-submit-pdf">Confirmar Subida</button>
            </form>
        </div>
    </div>

    <div id="docModalOverlay" class="modal-overlay">
        <div class="modal-content" style="max-width: 900px;">
             <span class="modal-close-btn" onclick="cerrarModalDocumento()">&times;</span>
             <div id="docViewer"></div>
        </div>
    </div>

    <script>
        // Lógica de Modales
        function abrirModalPdf(id, accion, uuid) {
            document.getElementById('id_cfdi_pdf').value = id;
            document.getElementById('pdfActionTitle').textContent = accion;
            // Insertamos el UUID en el contenedor
            document.getElementById('uuidDisplayContainer').textContent = uuid ? uuid : 'Sin UUID registrado';
            document.getElementById('pdfModalOverlay').style.display = 'flex';
        }

        function cerrarModalPdf() {
            document.getElementById('pdfModalOverlay').style.display = 'none';
        }

        function abrirModalDocumento(path) {
            const viewer = document.getElementById('docViewer');
            viewer.innerHTML = `<iframe src="${path}"></iframe>`;
            document.getElementById('docModalOverlay').style.display = 'flex';
        }

        function cerrarModalDocumento() {
            document.getElementById('docModalOverlay').style.display = 'none';
        }

        window.onclick = function(e) {
            if (e.target.className === 'modal-overlay') {
                cerrarModalPdf();
                cerrarModalDocumento();
            }
        }
    </script>
</body>
</html>