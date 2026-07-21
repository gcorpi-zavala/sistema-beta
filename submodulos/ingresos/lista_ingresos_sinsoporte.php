<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID DEFINITIVO: Usamos 37 (ID del sub-módulo "Ingreso Sin Soporte" - Ajustar si es diferente).
$id_submodulo_actual = 37; 

// 🔑 CLAVE 1: INICIAMOS LA SESIÓN aquí (o asegurarnos de que esté en conexion_seguridad.php)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo_logo = "logo.jpg";
$ruta_imagen_logo = "../../images/{$nombre_archivo_logo}";
// La ruta de la edición la mantendremos apuntando al mismo listado.
$ruta_nuevo_ingreso = "ingreso_sin_soporte.php"; // La ruta del script para CREAR un nuevo ingreso
$ruta_documentos_fisico = "../../documentos/"; // Directorio físico para documentos
$ruta_documentos_web = "../../documentos/"; // Ruta web base para enlaces de documentos

// Constantes para el manejo de archivos
$TAMANO_MAXIMO = 5 * 1024 * 1024; // 5 MB
$TIPOS_PERMITIDOS = ['image/jpeg', 'image/png', 'application/pdf', 'image/gif', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

// Variables de estado y datos
$ingresos = [];
$mensaje = "";

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: ELIMINACIÓN (DELETE)
// ----------------------------------------------------
if (isset($_GET['accion']) && $_GET['accion'] == 'eliminar' && isset($_GET['id'])) {
    $id_a_eliminar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    
    if ($id_a_eliminar) {
        try {
            // 1. Obtener la ruta del archivo para eliminarlo físicamente
            $sql_select_doc = "SELECT ruta_documento FROM tbl_ingresos_sinsop WHERE id_ingreso_sinsop = ?";
            $stmt_select_doc = $pdo->prepare($sql_select_doc);
            $stmt_select_doc->execute([$id_a_eliminar]);
            $documento = $stmt_select_doc->fetchColumn();

            // 2. Eliminar el registro de la base de datos
            $sql_delete = "DELETE FROM tbl_ingresos_sinsop WHERE id_ingreso_sinsop = ?";
            $stmt_delete = $pdo->prepare($sql_delete);
            
            if ($stmt_delete->execute([$id_a_eliminar])) {
                // 3. Eliminar el archivo físico si existe
                if (!empty($documento) && strpos($documento, 'documentos/') === 0) {
                    $nombre_archivo_doc = basename($documento);
                    $ruta_completa_fisica = $ruta_documentos_fisico . $nombre_archivo_doc;
                    
                    if (file_exists($ruta_completa_fisica)) {
                        if (!unlink($ruta_completa_fisica)) {
                            $mensaje .= "<p class='error-message'>⚠️ Advertencia: No se pudo eliminar el archivo físico asociado: {$nombre_archivo_doc}</p>";
                        }
                    }
                }

                header("Location: lista_ingresos_sinsoporte.php?status=deleted");
                exit();
            } else {
                $mensaje = "<p class='error-message'>❌ Error al eliminar el ingreso.</p>";
            }

        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al eliminar: " . $e->getMessage() . "</p>";
        }
    }
}

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: ACTUALIZACIÓN (UPDATE)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] == 'actualizar') {
    $id_a_actualizar = filter_input(INPUT_POST, 'id_ingreso_sinsop_edit', FILTER_VALIDATE_INT);
    $fecha = filter_input(INPUT_POST, 'fecha_edit', FILTER_SANITIZE_STRING);
    $monto = filter_input(INPUT_POST, 'monto_edit', FILTER_VALIDATE_FLOAT);
    $descripcion = filter_input(INPUT_POST, 'descripcion_edit', FILTER_SANITIZE_STRING);
    $justificacion = filter_input(INPUT_POST, 'justificacion_edit', FILTER_SANITIZE_STRING);

    if ($id_a_actualizar && $fecha && $monto !== false && $descripcion && $justificacion) {
        
        $documento_borrar = null;
        $documento_subido = false;

        try {
            // 1. Obtener la ruta del documento existente (si la hay)
            $sql_get_doc = "SELECT ruta_documento FROM tbl_ingresos_sinsop WHERE id_ingreso_sinsop = ?";
            $stmt_get_doc = $pdo->prepare($sql_get_doc);
            $stmt_get_doc->execute([$id_a_actualizar]);
            $documento_borrar = $stmt_get_doc->fetchColumn();
            
            // Si no se sube un archivo nuevo, mantendremos la ruta actual
            $ruta_documento_final = $documento_borrar; 

            // 2. Manejar la subida de un nuevo archivo (para reemplazar o añadir)
            if (isset($_FILES['documento_edit']) && $_FILES['documento_edit']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['documento_edit'];
                
                if ($file['size'] > $TAMANO_MAXIMO) {
                    $mensaje = "<p class='error-message'>❌ Error de archivo: El archivo es demasiado grande (Máx. 5MB).</p>";
                    goto end_update; // Saltar al final del bloque de actualización
                }
                
                if (!in_array($file['type'], $TIPOS_PERMITIDOS)) {
                    $mensaje = "<p class='error-message'>❌ Error de archivo: Tipo de archivo no permitido. Solo JPG, PNG, GIF, PDF, DOCX/DOC.</p>";
                    goto end_update;
                }

                // Generar un nombre único para el nuevo archivo
                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $nombre_archivo_unico = uniqid('ingreso_') . '.' . $extension;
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
                    goto end_update;
                }
            } 
            
            // 3. Ejecutar la sentencia SQL UPDATE
            $sql_update = "
                UPDATE tbl_ingresos_sinsop 
                SET 
                    fecha = :fecha, 
                    monto = :monto, 
                    descripcion = :descripcion, 
                    justificacion = :justificacion, 
                    ruta_documento = :ruta_documento 
                WHERE 
                    id_ingreso_sinsop = :id
            ";

            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->bindParam(':fecha', $fecha);
            $stmt_update->bindParam(':monto', $monto);
            $stmt_update->bindParam(':descripcion', $descripcion);
            $stmt_update->bindParam(':justificacion', $justificacion);
            // $ruta_documento_final puede ser una ruta o null si no hay documento (aunque en este caso mantendría el anterior)
            $stmt_update->bindParam(':ruta_documento', $ruta_documento_final); 
            $stmt_update->bindParam(':id', $id_a_actualizar, PDO::PARAM_INT);

            if ($stmt_update->execute()) {
                $_SESSION['mensaje_exito'] = "✅ Ingreso #{$id_a_actualizar} actualizado correctamente." . ($documento_subido ? " Se subió un nuevo documento." : "");
                header("Location: lista_ingresos_sinsoporte.php");
                exit();
            } else {
                $mensaje = "<p class='error-message'>❌ Error al actualizar el ingreso en la base de datos.</p>";
            }

        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al actualizar: " . $e->getMessage() . "</p>";
        }
    } else {
        $mensaje = "<p class='error-message'>❌ Error: Todos los campos obligatorios del formulario deben estar llenos y ser válidos.</p>";
    }
}
end_update: // Etiqueta para el salto (goto) en caso de error de subida de archivo

// ----------------------------------------------------
// LÓGICA DE MENSAJE FLASH
// ----------------------------------------------------
if (isset($_SESSION['mensaje_exito'])) {
    $mensaje = "<p class='exito-message'>" . $_SESSION['mensaje_exito'] . "</p>";
    unset($_SESSION['mensaje_exito']);
}

if (isset($_GET['status'])) {
    if ($_GET['status'] == 'deleted') {
        $_SESSION['mensaje_exito'] = "🗑️ Ingreso eliminado correctamente.";
        header("Location: lista_ingresos_sinsoporte.php");
        exit();
    }
}

// ----------------------------------------------------
// LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
// ----------------------------------------------------
try {
    $sql = "
        SELECT 
            id_ingreso_sinsop, 
            fecha, 
            monto, 
            descripcion, 
            ruta_documento,
            justificacion
        FROM 
            tbl_ingresos_sinsop
        ORDER BY 
            fecha DESC, id_ingreso_sinsop DESC
    ";
    $stmt = $pdo->query($sql);
    $ingresos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de ingresos. " . $e->getMessage() . "</p>";
    }
}

/**
 * Función auxiliar para determinar el tipo de archivo y el icono correspondiente.
 */
function get_file_info($ruta_documento) {
    if (empty($ruta_documento)) {
        return ['type' => 'none', 'icon_class' => 'fas fa-minus-circle', 'color' => '#ccc', 'path' => ''];
    }

    $extension = strtolower(pathinfo($ruta_documento, PATHINFO_EXTENSION));
    $nombre_archivo = basename($ruta_documento);
    $full_path = $GLOBALS['ruta_documentos_web'] . $nombre_archivo;

    if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
        return [
            'type' => 'image', 
            'icon_class' => 'fas fa-image', 
            'color' => '#046240',
            'path' => $full_path
        ];
    } elseif ($extension === 'pdf') {
        return [
            'type' => 'pdf', 
            'icon_class' => 'fas fa-file-pdf', 
            'color' => '#e74c3c',
            'path' => $full_path
        ];
    } else {
        return [
            'type' => 'download', 
            'icon_class' => 'fas fa-download', 
            'color' => '#2ecc71',
            'path' => $full_path
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de Ingresos Sin Soporte - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* --- ESTILOS COMPARTIDOS --- */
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
        .action-delete { color: #e74c3c; }
        .action-edit { color: #f1c40f; /* Color amarillo para el lápiz de editar */ }
        .action-view { cursor: pointer; } 

        .btn-crear { 
            display: inline-block; 
            background-color: #046240; 
            color: white; 
            padding: 10px 15px; 
            border-radius: 4px; 
            text-decoration: none; 
            font-weight: bold; 
            margin-bottom: 20px; 
            transition: background-color 0.2s; 
        }
        .btn-crear:hover { background-color: #034C32; }
        .btn-crear i { margin-right: 5px; }

        .monto-col { text-align: right; font-weight: bold; color: #2ecc71; }
        .documento-icon { text-align: center; }

        @media (max-width: 600px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; }
            .data-table { font-size: 0.8em; }
            .action-link { font-size: 1em; }
        }

        /* --- ESTILOS DEL MODAL DE PREVISUALIZACIÓN (VISOR) y EDICIÓN --- */
        .modal-overlay {
            position: fixed;
            z-index: 2000; 
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto; 
            background-color: rgba(0,0,0,0.7); 
            display: none; /* Oculto por defecto */
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background-color: #fefefe;
            padding: 0;
            border: 1px solid #888;
            width: 90%; 
            max-width: 1000px; /* Tamaño máximo */
            box-shadow: 0 4px 8px 0 rgba(0,0,0,0.2), 0 6px 20px 0 rgba(0,0,0,0.19);
            animation-name: animatetop;
            animation-duration: 0.4s;
            position: relative; /* Para posicionar el botón de cierre */
        }
        
        @keyframes animatetop {
            from {top: -300px; opacity: 0}
            to {top: 0; opacity: 1}
        }

        .modal-close-btn {
            color: #aaa;
            position: absolute; /* Posición absoluta dentro de .modal-content */
            top: 5px;
            right: 10px;
            font-size: 35px;
            font-weight: bold;
            z-index: 2001; /* Asegura que esté sobre el contenido */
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
            height: 80vh; /* Altura del visor, 80% del viewport */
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

        /* Contenido del Formulario de Edición */
        #editModalContent {
            max-height: 90vh; /* Altura máxima para permitir scroll */
            overflow-y: auto; /* Habilitar la barra de desplazamiento vertical */
        }
        
        #editModalContent .modal-body {
            padding: 20px;
            text-align: left;
        }

        #editModalContent h2 {
            text-align: center;
            color: #046240;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
            margin-top: 0;
        }

        /* Estilos del Formulario de Edición (Copiados de egreso_sin_soporte.php) */
        .form-area {
            display: grid;
            grid-template-columns: 1fr;
            gap: 15px;
        }
        .form-area label { display: block; margin: 0 0 5px; font-weight: bold; color: #34495e; }
        .form-area input[type="text"],
        .form-area input[type="number"],
        .form-area input[type="date"],
        .form-area textarea,
        .form-area input[type="file"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 1em;
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
        }
        .form-area textarea { resize: vertical; min-height: 80px; }

        .btn-submit-edit {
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
            margin-top: 15px;
        }
        .btn-submit-edit:hover { background-color: #034C32; }
        
        /* --- ESTILOS DEL MODAL DE CONFIRMACIÓN DE ELIMINACIÓN --- */
        .modal-overlay-eliminar { /* Nuevo nombre para evitar conflicto */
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

        .modal-content-eliminar { 
            background-color: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            max-width: 450px;
            width: 90%;
            position: relative;
            text-align: center;
        }
        
        .modal-content-eliminar h2 {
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

        .btn-confirmar-eliminar, .btn-cancelar-modal {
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
        
        .btn-confirmar-eliminar {
            background-color: #e74c3c;
            color: white;
        }
        .btn-confirmar-eliminar:hover { background-color: #c0392b; }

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
            
            <a href="../../modulos/ingresos.php" class="welcome-text">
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
            <h4>Listado de Ingresos Sin Soporte</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-clipboard-list"></i> Ingresos Sin Soporte Registrados</h1>

        <a href="<?php echo htmlspecialchars($ruta_nuevo_ingreso); ?>" class="btn-crear">
            <i class="fas fa-plus"></i> Registrar Nuevo Ingreso
        </a>
        
        <?php if (count($ingresos) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Fecha</th>
                        <th style="text-align: right;">Monto</th>
                        <th>Descripción</th>
                        <th style="text-align: center;">Documento</th>
                        <th style="text-align: center;">Editar</th> 
                        <th style="text-align: center;">Eliminar</th> 
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ingresos as $ingreso): 
                        $file_info = get_file_info($ingreso['ruta_documento']);
                        // Codificamos el ingreso completo para pasarlo de forma segura al JavaScript
                        $ingreso_json = json_encode([
                            'id' => $ingreso['id_ingreso_sinsop'],
                            'fecha' => $ingreso['fecha'],
                            'monto' => number_format($ingreso['monto'], 2, '.', ''), // Sin comas para el input number
                            'descripcion' => $ingreso['descripcion'],
                            'justificacion' => $ingreso['justificacion'],
                            'ruta_documento' => $ingreso['ruta_documento'],
                            'documento_nombre' => basename($ingreso['ruta_documento'] ?? ''),
                        ]);
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($ingreso['id_ingreso_sinsop']); ?></td> 
                            <td><?php echo htmlspecialchars($ingreso['fecha']); ?></td>
                            <td class="monto-col">$<?php echo number_format($ingreso['monto'], 2, '.', ','); ?></td>
                            <td><?php echo htmlspecialchars(substr($ingreso['descripcion'], 0, 120)) . (strlen($ingreso['descripcion']) > 120 ? '...' : ''); ?></td>
                            
                            <td class="documento-icon">
                                <?php if ($file_info['type'] !== 'none'): ?>
                                    <a href="#" 
                                        class="action-link action-view" 
                                        title="<?php echo $file_info['type'] === 'download' ? 'Descargar Documento' : 'Ver Documento'; ?>"
                                        onclick="abrirModalDocumento('<?php echo htmlspecialchars($file_info['path']); ?>', '<?php echo htmlspecialchars($file_info['type']); ?>'); return false;"
                                        style="color: <?php echo $file_info['color']; ?>;">
                                        <i class="<?php echo $file_info['icon_class']; ?>"></i>
                                    </a>
                                <?php else: ?>
                                    <span style="color: #ccc;" title="Sin Documento"><i class="fas fa-minus-circle"></i></span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align: center;">
                                <a href="#" 
                                    class="action-link action-edit" 
                                    title="Editar Ingreso (ID: <?php echo htmlspecialchars($ingreso['id_ingreso_sinsop']); ?>)"
                                    onclick="abrirModalEdicion(<?php echo htmlspecialchars($ingreso_json, ENT_QUOTES, 'UTF-8'); ?>); return false;">
                                    <i class="fas fa-edit"></i> 
                                </a>
                            </td>

                            <td style="text-align: center;">
                                <a href="#" onclick="confirmarEliminar(<?php echo htmlspecialchars($ingreso['id_ingreso_sinsop']); ?>); return false;" class="action-link action-delete" title="Eliminar Ingreso">
                                    <i class="fas fa-trash-alt"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay ingresos sin soporte registrados. ¡Comienza registrando uno nuevo!</p>
        <?php endif; ?>

    </div>

    <div id="docModalOverlay" class="modal-overlay">
        <div id="docModalContent" class="modal-content" style="max-width: 1000px;">
             <span class="modal-close-btn" onclick="cerrarModalDocumento()">&times;</span>
            
            <div id="docViewer">
                </div>
        </div>
    </div>

    <div id="editModalOverlay" class="modal-overlay">
        <div id="editModalContent" class="modal-content" style="max-width: 650px;">
            <span class="modal-close-btn" onclick="cerrarModalEdicion()">&times;</span>
            <div class="modal-body">
                <h2 id="editModalTitle"><i class="fas fa-edit"></i> Editando Ingreso #<span id="editIngresoIdDisplay"></span></h2>

                <form id="formEdicionIngreso" method="POST" class="form-area" enctype="multipart/form-data" action="lista_ingresos_sinsoporte.php">

                    <input type="hidden" name="id_ingreso_sinsop_edit" id="id_ingreso_sinsop_edit">
                    <input type="hidden" name="accion" value="actualizar"> <div class="form-group full-width">
                        <label for="fecha_edit">Fecha del Ingreso:</label>
                        <input type="date" id="fecha_edit" name="fecha_edit" required>
                    </div>

                    <div class="form-group full-width">
                        <label for="monto_edit">Monto:</label>
                        <input type="number" step="any" id="monto_edit" name="monto_edit" required>
                    </div>

                    <div class="form-group full-width">
                        <label for="descripcion_edit">Descripción Breve:</label>
                        <input type="text" id="descripcion_edit" name="descripcion_edit" required>
                    </div>

                    <div class="form-group full-width">
                        <label for="justificacion_edit">Justificación/Detalle (¿Por qué no tiene soporte?):</label>
                        <textarea id="justificacion_edit" name="justificacion_edit" required></textarea>
                    </div>

                    <div class="form-group full-width">
                        <label for="documento_edit">Subir/Reemplazar Documento (Opcional - Máx. 5MB):</label>
                        <input type="file" id="documento_edit" name="documento_edit" accept="image/jpeg,image/png,application/pdf,image/gif,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
                        <small style="display: block; color: #777; margin-top: 5px;">Si selecciona un archivo, el anterior será reemplazado.</small>
                    </div>
                    <div class="form-group full-width">
                        <button type="submit" class="btn-submit-edit">
                            <i class="fa-solid fa-save"></i> Guardar Cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>


    <div class="modal-overlay-eliminar" id="modalConfirmarEliminar">
        <div class="modal-content-eliminar">
            <h2><i class="fas fa-exclamation-triangle"></i> Confirmar Eliminación</h2>
            <p>¿Estás seguro de que deseas eliminar este ingreso (ID: <strong id="idIngresoEliminarDisplay"></strong>)? Esta acción es **permanente** y eliminará el registro y el documento asociado (si existe).</p>

            <div class="modal-buttons">
                <a href="#" class="btn-cancelar-modal" onclick="cerrarModalEliminar(); return false;">Cancelar</a>
                <a id="btnConfirmar" href="#" class="btn-confirmar-eliminar">Eliminar Permanentemente</a>
            </div>
        </div>
    </div>

    <script>
        const docModalOverlay = document.getElementById('docModalOverlay');
        const docViewer = document.getElementById('docViewer');
        const modalConfirmarEliminar = document.getElementById('modalConfirmarEliminar');
        
        // Referencias al nuevo modal de edición
        const editModalOverlay = document.getElementById('editModalOverlay');
        const formEdicionIngreso = document.getElementById('formEdicionIngreso');

        // ==========================================================
        // LÓGICA DEL MODAL DE PREVISUALIZACIÓN DE DOCUMENTOS (VISOR)
        // ==========================================================
        function abrirModalDocumento(path, type) {
            docViewer.innerHTML = ''; // Limpiar contenido anterior
            
            if (type === 'image') {
                const img = document.createElement('img');
                img.src = path;
                img.alt = 'Documento de Respaldo';
                docViewer.appendChild(img);
                docModalOverlay.style.display = 'flex';
            } else if (type === 'pdf') {
                const iframe = document.createElement('iframe');
                iframe.src = path;
                iframe.setAttribute('loading', 'lazy');
                iframe.setAttribute('title', 'Visor de Documento PDF');
                docViewer.appendChild(iframe);
                docModalOverlay.style.display = 'flex';
            } else if (type === 'download') {
                // Si es otro tipo (DOCX, ZIP, etc.), iniciamos la descarga y no abrimos el modal.
                window.location.href = path;
            }
        }

        function cerrarModalDocumento() {
            docModalOverlay.style.display = 'none';
            docViewer.innerHTML = '';
        }

        // ==========================================================
        // LÓGICA DEL MODAL DE EDICIÓN
        // ==========================================================
        function abrirModalEdicion(ingreso) {
            // 1. Mostrar el ID en el título
            document.getElementById('editIngresoIdDisplay').textContent = ingreso.id;

            // 2. Cargar los datos del ingreso en el formulario
            document.getElementById('id_ingreso_sinsop_edit').value = ingreso.id;
            document.getElementById('fecha_edit').value = ingreso.fecha;
            document.getElementById('monto_edit').value = ingreso.monto;
            document.getElementById('descripcion_edit').value = ingreso.descripcion;
            document.getElementById('justificacion_edit').value = ingreso.justificacion;
            
            // 3. Limpiar el input file para evitar que se envíen datos de archivos viejos
            document.getElementById('documento_edit').value = ''; 

            // 4. Mostrar el modal
            editModalOverlay.style.display = 'flex';
        }

        function cerrarModalEdicion() {
            editModalOverlay.style.display = 'none';
            // Limpiar el formulario y el input file 
            formEdicionIngreso.reset();
        }

        // ==========================================================
        // LÓGICA DEL MODAL DE ELIMINACIÓN
        // ==========================================================
        function confirmarEliminar(id_ingreso) {
            // Establecer el ID en el display del modal
            document.getElementById('idIngresoEliminarDisplay').textContent = id_ingreso;
            
            // Establecer el enlace de confirmación
            const btnConfirmar = document.getElementById('btnConfirmar');
            btnConfirmar.href = `lista_ingresos_sinsoporte.php?accion=eliminar&id=${id_ingreso}`;
            
            // Mostrar el modal
            modalConfirmarEliminar.style.display = 'flex';
        }

        function cerrarModalEliminar() {
            // Ocultar el modal de eliminación
            modalConfirmarEliminar.style.display = 'none';
        }

        // ----------------------------------------------------------
        // LÓGICA DE CIERRE DE MODALES AL HACER CLICK FUERA O ESC
        // ----------------------------------------------------------
        window.onclick = function(event) {
            if (event.target == docModalOverlay) {
                cerrarModalDocumento();
            } else if (event.target == modalConfirmarEliminar) {
                cerrarModalEliminar();
            } else if (event.target == editModalOverlay) { 
                cerrarModalEdicion();
            }
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                if (docModalOverlay.style.display === 'flex') {
                    cerrarModalDocumento();
                } else if (modalConfirmarEliminar.style.display === 'flex') {
                    cerrarModalEliminar();
                } else if (editModalOverlay.style.display === 'flex') { 
                    cerrarModalEdicion();
                }
            }
        });
    </script>

</body>
</html>