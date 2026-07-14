<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID DEFINITIVO: Usamos un ID placeholder (ej. 37) para un nuevo módulo de CFDI.
$id_submodulo_actual = 38; 

// 🔑 CLAVE 1: INICIAMOS LA SESIÓN aquí (o asegurarnos de que esté en conexion_seguridad.php)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
// NOTA: Esta ruta es asumida en base al archivo proporcionado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo_logo = "logo.jpg";
$ruta_imagen_logo = "../../images/{$nombre_archivo_logo}";
$ruta_documentos_fisico = "../../documentos/"; // Directorio físico para documentos
$ruta_documentos_web = "../../documentos/"; // Ruta web base para enlaces de documentos

// Constantes para el manejo de archivos
$TAMANO_MAXIMO = 5 * 1024 * 1024; // 5 MB
$TIPOS_PERMITIDOS = ['application/pdf']; // Para CFDI, solo PDF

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
            // Actualizar el estatus del CFDI a 'Cancelada'
            $sql_update_status = "UPDATE tbl_cfde SET estatus = 'Cancelada' WHERE id_cfde = ?";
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
    $id_a_actualizar = filter_input(INPUT_POST, 'id_cfde_pdf', FILTER_VALIDATE_INT);
    
    if ($id_a_actualizar) {
        
        $documento_borrar = null;
        $documento_subido = false;

        try {
            // 1. Obtener la ruta del documento existente (si la hay)
            $sql_get_doc = "SELECT pdf_ruta FROM tbl_cfde WHERE id_cfde = ?";
            $stmt_get_doc = $pdo->prepare($sql_get_doc);
            $stmt_get_doc->execute([$id_a_actualizar]);
            $documento_borrar = $stmt_get_doc->fetchColumn();
            
            // Si no se sube un archivo nuevo, mantendremos la ruta actual
            $ruta_documento_final = $documento_borrar; 

            // 2. Manejar la subida de un nuevo archivo PDF
            if (isset($_FILES['pdf_cfdi']) && $_FILES['pdf_cfdi']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['pdf_cfdi'];
                
                if ($file['size'] > $TAMANO_MAXIMO) {
                    $mensaje = "<p class='error-message'>❌ Error de archivo: El archivo es demasiado grande (Máx. 5MB).</p>";
                    goto end_update_pdf; // Saltar al final del bloque de actualización
                }
                
                if (!in_array($file['type'], $TIPOS_PERMITIDOS)) {
                    $mensaje = "<p class='error-message'>❌ Error de archivo: Tipo de archivo no permitido. Solo PDF.</p>";
                    goto end_update_pdf;
                }

                // Generar un nombre único para el nuevo archivo
                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $nombre_archivo_unico = uniqid('cfdi_') . '.' . $extension;
                $ruta_destino_fisica = $ruta_documentos_fisico . $nombre_archivo_unico;
                $ruta_documento_final = "documentos/" . $nombre_archivo_unico; // Ruta para la base de datos (relativa)

                if (move_uploaded_file($file['tmp_name'], $ruta_destino_fisica)) {
                    $documento_subido = true;
                    
                    // Si se subió uno nuevo y existía uno viejo, borrar el viejo
                    if (!empty($documento_borrar) && strpos($documento_borrar, 'documentos/') === 0) {
                        $nombre_archivo_viejo = basename($documento_borrar);
                        $ruta_completa_fisica_vieja = $ruta_documentos_fisico . $nombre_archivo_viejo;
                        if (file_exists($ruta_completa_fisica_vieja)) {
                            // Intentar eliminar el archivo viejo
                            if (!unlink($ruta_completa_fisica_vieja)) {
                                error_log("Advertencia: No se pudo eliminar el archivo viejo: " . $ruta_completa_fisica_vieja);
                                // No detenemos la ejecución, solo registramos el error.
                            }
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
            
            // 3. Ejecutar la sentencia SQL UPDATE
            $sql_update = "
                UPDATE tbl_cfde 
                SET 
                    pdf_ruta = :pdf_ruta, 
                    pdf_cargado = 'SI'
                WHERE 
                    id_cfde = :id
            ";

            $stmt_update = $pdo->prepare($sql_update);
            // $ruta_documento_final siempre será una ruta válida o la ruta existente si falló la subida (pero por el 'goto' solo será la ruta nueva)
            $stmt_update->bindParam(':pdf_ruta', $ruta_documento_final); 
            $stmt_update->bindParam(':id', $id_a_actualizar, PDO::PARAM_INT);

            if ($stmt_update->execute()) {
                $_SESSION['mensaje_exito'] = "✅ PDF del CFDI #{$id_a_actualizar} actualizado/subido correctamente.";
                header("Location: lista_cfdi.php");
                exit();
            } else {
                $mensaje = "<p class='error-message'>❌ Error al actualizar la ruta del PDF en la base de datos.</p>";
            }

        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al subir PDF: " . $e->getMessage() . "</p>";
        }
    } else {
        $mensaje = "<p class='error-message'>❌ Error: ID del CFDI inválido para subir PDF.</p>";
    }
}
end_update_pdf: // Etiqueta para el salto (goto) en caso de error de subida de archivo

// ----------------------------------------------------
// LÓGICA DE MENSAJE FLASH
// ----------------------------------------------------
if (isset($_SESSION['mensaje_exito'])) {
    $mensaje = "<p class='exito-message'>" . $_SESSION['mensaje_exito'] . "</p>";
    unset($_SESSION['mensaje_exito']);
}

// ----------------------------------------------------
// LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
// ----------------------------------------------------
try {
    // IMPORTANTE: Mantenemos la selección de 'uuid'
    $sql = "
        SELECT 
            uuid, 
            id_cfde, 
            folio, 
            DATE_FORMAT(fecha, '%Y/%m/%d') AS fecha_formato, 
            emisor_nombre,
            pdf_cargado,
            pdf_ruta,
            estatus
        FROM 
            tbl_cfde
        ORDER BY 
            fecha DESC, id_cfde DESC
    ";
    $stmt = $pdo->query($sql);
    $cfdis = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de CFDI. " . $e->getMessage() . "</p>";
    }
}

/**
 * Función auxiliar para obtener la ruta completa del PDF.
 */
function get_pdf_path($pdf_ruta) {
    if (empty($pdf_ruta) || $pdf_ruta == 'NO') {
        return null;
    }
    // Asumiendo que pdf_ruta en la DB es algo como 'documentos/archivo.pdf'
    $nombre_archivo = basename($pdf_ruta);
    return $GLOBALS['ruta_documentos_web'] . $nombre_archivo;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de CFDI - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* --- ESTILOS COMPARTIDOS (COPIADOS DE lista_egresos_sinsoporte.php) --- */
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
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        
        /* --- ESTILOS DE TABLA Y BOTONES ESPECÍFICOS --- */
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; vertical-align: top; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        
        .action-link { text-decoration: none; font-size: 1.2em; display: inline-block; text-align: center; margin: 0 5px; }
        .action-delete { color: #e74c3c; } /* Usado para CANCELAR */
        .action-edit { color: #f1c40f; } /* No usado directamente, pero mantenido por consistencia */
        .action-view { color: #3498db; cursor: pointer; } 
        .action-upload { color: #2ecc71; cursor: pointer; } 

        .status-button {
            padding: 5px 10px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 0.9em;
            cursor: pointer;
            border: none;
            transition: opacity 0.2s;
        }
        .status-button:hover { opacity: 0.8; }
        .status-timbrada { background-color: #2ecc71; color: white; }
        .status-cancelada { background-color: #e74c3c; color: white; cursor: default; }

        .btn-crear { 
            display: inline-block; 
            background-color: #b8860b; 
            color: white; 
            padding: 10px 15px; 
            border-radius: 4px; 
            text-decoration: none; 
            font-weight: bold; 
            margin-bottom: 20px; 
            transition: background-color 0.2s; 
        }
        .btn-crear:hover { background-color: #a3750a; }
        .btn-crear i { margin-right: 5px; }

        .documento-icon { text-align: center; }

        @media (max-width: 600px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; }
            .data-table { font-size: 0.8em; }
            .action-link { font-size: 1em; }
        }

        /* --- ESTILOS DEL MODAL DE PREVISUALIZACIÓN (VISOR) (COPIADOS) --- */
        .modal-overlay {
            position: fixed;
            z-index: 2000; 
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto; 
            background-color: rgba(0,0,0,0.7); 
            display: none; 
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background-color: #fefefe;
            padding: 0;
            border: 1px solid #888;
            width: 90%; 
            max-width: 1000px; 
            box-shadow: 0 4px 8px 0 rgba(0,0,0,0.2), 0 6px 20px 0 rgba(0,0,0,0.19);
            animation-name: animatetop;
            animation-duration: 0.4s;
            position: relative; 
        }
        
        @keyframes animatetop {
            from {top: -300px; opacity: 0}
            to {top: 0; opacity: 1}
        }

        .modal-close-btn {
            color: #aaa;
            position: absolute; 
            top: 5px;
            right: 10px;
            font-size: 35px;
            font-weight: bold;
            z-index: 2001; 
            padding: 5px 10px;
        }

        .modal-close-btn:hover,
        .modal-close-btn:focus {
            color: black;
            text-decoration: none;
            cursor: pointer;
        }

        /* Contenido del Visor de Documentos */
        #docViewer {
            width: 100%;
            height: 80vh; 
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        #docViewer iframe, #docViewer img {
            width: 100%;
            height: 100%;
            display: block;
            margin: auto;
            object-fit: contain;
        }
        
        /* --- ESTILOS DEL MODAL DE SUBIDA DE PDF y CANCELACIÓN (COPIADOS Y ADAPTADOS) --- */
        #pdfModalContent, #cancelModalContent {
            max-width: 500px; 
            position: relative;
            padding: 20px;
        }
        
        .modal-body {
            text-align: left;
        }

        .modal-body h2 {
            text-align: center;
            color: #b8860b;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
            margin-top: 0;
        }
        
        /* Nuevo estilo para mostrar el UUID */
        .modal-uuid-display {
            font-size: 0.9em;
            color: #555;
            word-break: break-all;
            text-align: center;
            margin-bottom: 15px;
            padding: 5px 10px;
            background-color: #f0f0f0;
            border-radius: 4px;
        }

        .form-area {
            display: grid;
            grid-template-columns: 1fr;
            gap: 15px;
        }
        .form-area label { display: block; margin: 0 0 5px; font-weight: bold; color: #34495e; }
        .form-area input[type="file"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 1em;
        }
        
        .btn-submit-pdf {
            background-color: #2ecc71; 
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            width: 100%;
            font-size: 1.1em;
            margin-top: 15px;
        }
        .btn-submit-pdf:hover { background-color: #27ae60; }
        
        /* Estilos del modal de confirmación de cancelación (Adaptado de Eliminación) */
        .modal-overlay-cancelar { 
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
            z-index: 1500; 
            display: none;
            justify-content: center;
            align-items: center;
        }

        .modal-content-cancelar { 
            background-color: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            max-width: 450px;
            width: 90%;
            position: relative;
            text-align: center;
        }
        
        .modal-content-cancelar h2 {
            color: #e74c3c;
            margin-top: 0;
            border-bottom: 2px solid #ecf0f1;
            padding-bottom: 10px;
        }

        .modal-buttons {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-top: 20px;
        }

        .btn-confirmar-cancelar, .btn-cancelar-modal {
            flex-grow: 1;
            padding: 10px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            font-size: 1em;
            text-align: center;
            display: block;
            text-decoration: none;
            line-height: normal;
        }
        
        .btn-confirmar-cancelar {
            background-color: #e74c3c;
            color: white;
        }
        .btn-confirmar-cancelar:hover { background-color: #c0392b; }

        .btn-cancelar-modal {
            background-color: #95a5a6;
            color: white;
        }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/egresos.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen_logo)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen_logo; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Listado de Comprobantes Fiscales (CFDI)</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-file-invoice-dollar"></i> CFDI Registrados</h1>

        <?php if (count($cfdis) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Fecha</th>
                        <th>Emisor</th>
                        <th style="text-align: center;">PDF Cargado</th>
                        <th style="text-align: center;">Acciones</th> 
                        <th style="text-align: center;">Estatus</th> 
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cfdis as $cfdi): 
                        $pdf_cargado = $cfdi['pdf_cargado'] === 'SI';
                        $pdf_path = get_pdf_path($cfdi['pdf_ruta']);
                        $estatus = htmlspecialchars($cfdi['estatus']);
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cfdi['folio'] ?? 'N/A'); ?></td> 
                            <td><?php echo htmlspecialchars($cfdi['fecha_formato']); ?></td>
                            <td><?php echo htmlspecialchars($cfdi['emisor_nombre'] ?? 'N/A'); ?></td>
                            
                            <td style="text-align: center;">
                                <span style="color: <?php echo $pdf_cargado ? '#2ecc71' : '#e74c3c'; ?>; font-weight: bold;">
                                    <?php echo $pdf_cargado ? 'SÍ' : 'NO'; ?>
                                </span>
                            </td>

                            <td style="text-align: center;">
                                <?php if ($pdf_cargado): ?>
                                    <a href="#" 
                                        class="action-link action-view" 
                                        title="Ver PDF"
                                        onclick="abrirModalDocumento('<?php echo htmlspecialchars($pdf_path); ?>'); return false;">
                                        <i class="fas fa-eye"></i> Ver
                                    </a>
                                    <a href="#" 
                                        class="action-link action-upload" 
                                        title="Re-subir PDF"
                                        onclick="abrirModalPdf(<?php echo htmlspecialchars($cfdi['id_cfde']); ?>, '<?php echo htmlspecialchars($cfdi['uuid'] ?? 'N/A'); ?>', 'Re-subir'); return false;">
                                        <i class="fas fa-redo"></i> Re-subir
                                    </a>
                                <?php else: ?>
                                    <a href="#" 
                                        class="action-link action-upload" 
                                        title="Subir PDF"
                                        onclick="abrirModalPdf(<?php echo htmlspecialchars($cfdi['id_cfde']); ?>, '<?php echo htmlspecialchars($cfdi['uuid'] ?? 'N/A'); ?>', 'Subir'); return false;">
                                        <i class="fas fa-upload"></i> Subir
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;">
                                <?php if ($estatus === 'Timbrada'): ?>
                                    <button 
                                        class="status-button status-timbrada" 
                                        title="Haga clic para iniciar la cancelación"
                                        onclick="confirmarCancelar(<?php echo htmlspecialchars($cfdi['id_cfde']); ?>, '<?php echo htmlspecialchars($cfdi['folio'] ?? 'N/A'); ?>');">
                                        Timbrada
                                    </button>
                                <?php elseif ($estatus === 'Cancelada'): ?>
                                    <span class="status-button status-cancelada">
                                        Cancelada
                                    </span>
                                <?php else: ?>
                                     <span class="status-button" style="background-color: #f39c12; color: white; cursor: default;">
                                        <?php echo $estatus; ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay CFDI registrados.</p>
        <?php endif; ?>

    </div>

    <div id="docModalOverlay" class="modal-overlay">
        <div id="docModalContent" class="modal-content" style="max-width: 1000px;">
             <span class="modal-close-btn" onclick="cerrarModalDocumento()">&times;</span>
            
            <div id="docViewer">
                </div>
        </div>
    </div>
    
    <div id="pdfModalOverlay" class="modal-overlay">
        <div id="pdfModalContent" class="modal-content">
            <span class="modal-close-btn" onclick="cerrarModalPdf()">&times;</span>
            <div class="modal-body">
                <h2 id="pdfModalTitle"><i class="fas fa-upload"></i> <span id="pdfActionTitle">Subir</span> PDF para CFDI #<span id="pdfCfdiIdDisplay"></span></h2>

                <p class="modal-uuid-display">UUID: <strong id="pdfCfdiUuidDisplay"></strong></p>

                <form id="formPdfCfdi" method="POST" class="form-area" enctype="multipart/form-data" action="lista_cfdi.php">

                    <input type="hidden" name="id_cfde_pdf" id="id_cfde_pdf">
                    <input type="hidden" name="accion" value="subir_pdf"> 
                    
                    <div class="form-group full-width">
                        <label for="pdf_cfdi">Seleccionar Archivo PDF (Máx. 5MB):</label>
                        <input type="file" id="pdf_cfdi" name="pdf_cfdi" accept="application/pdf" required>
                    </div>

                    <div class="form-group full-width">
                        <button type="submit" class="btn-submit-pdf" id="btnSubmitPdf">
                            <i class="fas fa-cloud-upload-alt"></i> Subir PDF
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>


    <div class="modal-overlay-cancelar" id="modalConfirmarCancelar">
        <div class="modal-content-cancelar">
            <h2><i class="fas fa-exclamation-triangle"></i> Confirmar Cancelación</h2>
            <p>¿Estás seguro de que deseas **CANCELAR** el CFDI con Folio: <strong id="folioCfdiCancelarDisplay"></strong>? Esta acción es **permanente** y cambiará el estatus a "Cancelada".</p>

            <div class="modal-buttons">
                <a href="#" class="btn-cancelar-modal" onclick="cerrarModalCancelar(); return false;">No, Mantener</a>
                <a id="btnConfirmarCancelar" href="#" class="btn-confirmar-cancelar">Sí, Cancelar CFDI</a>
            </div>
        </div>
    </div>

    <script>
        const docModalOverlay = document.getElementById('docModalOverlay');
        const docViewer = document.getElementById('docViewer');
        const pdfModalOverlay = document.getElementById('pdfModalOverlay');
        const modalConfirmarCancelar = document.getElementById('modalConfirmarCancelar');
        
        // ==========================================================
        // LÓGICA DEL MODAL DE PREVISUALIZACIÓN DE DOCUMENTOS (VISOR)
        // ==========================================================
        function abrirModalDocumento(path) {
            docViewer.innerHTML = ''; // Limpiar contenido anterior
            
            // Asumimos que es PDF, como es típico para CFDI
            const iframe = document.createElement('iframe');
            iframe.src = path;
            iframe.setAttribute('loading', 'lazy');
            iframe.setAttribute('title', 'Visor de Documento PDF');
            docViewer.appendChild(iframe);
            docModalOverlay.style.display = 'flex';
        }

        function cerrarModalDocumento() {
            docModalOverlay.style.display = 'none';
            docViewer.innerHTML = '';
        }

        // ==========================================================
        // LÓGICA DEL MODAL DE SUBIDA/RESUBIDA DE PDF
        // ==========================================================
        // FUNCIÓN MODIFICADA: Acepta el UUID como segundo argumento
        function abrirModalPdf(id_cfde, uuid, accion) {
            // 1. Mostrar el ID en el título y la acción
            document.getElementById('pdfCfdiIdDisplay').textContent = id_cfde;
            document.getElementById('pdfActionTitle').textContent = accion;
            
            // 2. MOSTRAR EL UUID EN EL CUERPO DEL MODAL (Petición del usuario)
            document.getElementById('pdfCfdiUuidDisplay').textContent = uuid;

            // 3. Cargar el ID en el formulario
            document.getElementById('id_cfde_pdf').value = id_cfde;
            
            // 4. Modificar el texto del botón
            document.getElementById('btnSubmitPdf').innerHTML = `<i class="fas fa-cloud-upload-alt"></i> ${accion} PDF`;

            // 5. Limpiar el input file y mostrar el modal
            document.getElementById('pdf_cfdi').value = ''; 
            pdfModalOverlay.style.display = 'flex';
        }

        function cerrarModalPdf() {
            pdfModalOverlay.style.display = 'none';
            document.getElementById('formPdfCfdi').reset();
        }

        // ==========================================================
        // LÓGICA DEL MODAL DE CANCELACIÓN
        // ==========================================================
        function confirmarCancelar(id_cfde, folio) {
            // Establecer el Folio en el display del modal
            document.getElementById('folioCfdiCancelarDisplay').textContent = folio;
            
            // Establecer el enlace de confirmación
            const btnConfirmar = document.getElementById('btnConfirmarCancelar');
            btnConfirmar.href = `lista_cfdi.php?accion=cancelar&id=${id_cfde}`;
            
            // Mostrar el modal
            modalConfirmarCancelar.style.display = 'flex';
        }

        function cerrarModalCancelar() {
            // Ocultar el modal de cancelación
            modalConfirmarCancelar.style.display = 'none';
        }

        // ----------------------------------------------------------
        // LÓGICA DE CIERRE DE MODALES AL HACER CLICK FUERA O ESC
        // ----------------------------------------------------------
        window.onclick = function(event) {
            if (event.target == docModalOverlay) {
                cerrarModalDocumento();
            } else if (event.target == pdfModalOverlay) { 
                cerrarModalPdf();
            } else if (event.target == modalConfirmarCancelar) {
                cerrarModalCancelar();
            }
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                if (docModalOverlay.style.display === 'flex') {
                    cerrarModalDocumento();
                } else if (pdfModalOverlay.style.display === 'flex') { 
                    cerrarModalPdf();
                } else if (modalConfirmarCancelar.style.display === 'flex') {
                    cerrarModalCancelar();
                }
            }
        });
    </script>

</body>
</html>