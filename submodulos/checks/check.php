<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID DEFINITIVO: 41
$id_submodulo_actual = 41;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

// =======================================================
// 🟢 SOLUCIÓN ZONA HORARIA: Ajustar a la hora de Ciudad de México (UTC-6)
// Esto asegura que date("H:i:s") y date("Y-m-d") usen la hora correcta.
date_default_timezone_set('America/Mexico_City');
// =======================================================

// --- CONFIGURACIÓN Y RUTAS ---
$nombre_archivo_logo = "logo.jpg";
$ruta_imagen_logo = "../../images/{$nombre_archivo_logo}";
$ruta_directorio_checks = "../../image_reloj_checador/"; // Directorio para guardar las imágenes
$mensaje = "";

// ----------------------------------------------------
// 2. LÓGICA DE CHEQUEO (Consulta del estado actual del día)
// ----------------------------------------------------
$chequeo_del_dia = null;
$fecha_hoy = date("Y-m-d"); // Fecha correcta ya ajustada
// ...
// Si deseas verificar la zona horaria, puedes usar:
// $zona_horaria = date_default_timezone_get(); 
// $hora_actual_php = date("H:i:s");
// echo "Zona Horaria: $zona_horaria, Hora Actual PHP: $hora_actual_php";
// ...

try {
    // Buscar si ya existe un chequeo de 'entrada' para el usuario logueado en la fecha de hoy.
    // Usamos tipo='entrada' para identificar el registro principal del día.
    $sql_check = "SELECT * FROM tbl_checks WHERE id_usuario = ? AND fecha = ? AND tipo = 'entrada'";
    $stmt_check = $pdo->prepare($sql_check);
    $stmt_check->execute([$id_usuario_logueado, $fecha_hoy]);
    $chequeo_del_dia = $stmt_check->fetch(PDO::FETCH_ASSOC);

} catch (\PDOException $e) {
    $mensaje = "<p class='error-message'>❌ Error al consultar el estado del checador: " . $e->getMessage() . "</p>";
}

// ----------------------------------------------------
// 3. LÓGICA DE PROCESAMIENTO (REGISTRO DE ENTRADA/SALIDA)
// ----------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tipo_chequeo'])) {
    $tipo_chequeo = filter_input(INPUT_POST, 'tipo_chequeo', FILTER_SANITIZE_STRING);
    // Usamos $_FILES['imagen_capturada'] directamente
    $imagen_capturada = $_FILES['imagen_capturada'] ?? null;
    $hora_actual = date("H:i:s"); // Hora correcta ya ajustada
    
    // VALIDACIÓN BÁSICA DE IMAGEN
    if (empty($imagen_capturada) || $imagen_capturada['error'] !== UPLOAD_ERR_OK) {
        $mensaje = "<p class='error-message'>❌ No se ha subido ninguna imagen válida. La imagen es obligatoria.</p>";
    } elseif ($tipo_chequeo !== 'entrada' && $tipo_chequeo !== 'salida') {
        $mensaje = "<p class='error-message'>❌ Tipo de chequeo no válido.</p>";
    } else {
        // Generar nombre único para la imagen
        $extension = pathinfo($imagen_capturada['name'], PATHINFO_EXTENSION);
        $nombre_imagen_unica = uniqid("check_{$id_usuario_logueado}_{$tipo_chequeo}_") . ".{$extension}";
        $ruta_final_imagen = $ruta_directorio_checks . $nombre_imagen_unica;
        
        // 1. Crear el directorio si no existe
        if (!is_dir($ruta_directorio_checks)) {
            // Se utiliza @ para suprimir advertencias en caso de problemas de permisos (aunque no recomendado en prod)
            @mkdir($ruta_directorio_checks, 0777, true);
        }
        
        // 2. Mover la imagen subida al directorio
        if (move_uploaded_file($imagen_capturada['tmp_name'], $ruta_final_imagen)) {
            $ruta_db = $nombre_imagen_unica; // Guardamos solo el nombre del archivo en la DB
            
            try {
                if ($tipo_chequeo === 'entrada') {
                    // --- Lógica de ENTRADA ---
                    if ($chequeo_del_dia) {
                        // Si ya existe una entrada, no se puede registrar otra
                        $mensaje = "<p class='error-message'>⚠️ Ya registraste tu **ENTRADA** hoy a las **{$chequeo_del_dia['hora_entrada']}**.</p>";
                    } else {
                        // Insertar nueva entrada
                        $sql_insert = "INSERT INTO tbl_checks (id_usuario, tipo, fecha, hora_entrada, ruta_imagen_entrada) VALUES (?, 'entrada', ?, ?, ?)";
                        $stmt_insert = $pdo->prepare($sql_insert);
                        if ($stmt_insert->execute([$id_usuario_logueado, $fecha_hoy, $hora_actual, $ruta_db])) {
                            $mensaje = "<p class='exito-message'>✅ ¡**ENTRADA** registrada con éxito a las **{$hora_actual}**!</p>";
                            // Refrescar el estado para deshabilitar el botón
                            $chequeo_del_dia = ['hora_entrada' => $hora_actual, 'ruta_imagen_entrada' => $ruta_db];
                        } else {
                            $mensaje = "<p class='error-message'>❌ Error al guardar la ENTRADA en la base de datos.</p>";
                        }
                    }
                } elseif ($tipo_chequeo === 'salida') {
                    // --- Lógica de SALIDA ---
                    if ($chequeo_del_dia) {
                        // Existe una entrada: Actualizar el registro existente (reemplaza la salida anterior)
                        $sql_update = "UPDATE tbl_checks SET hora_salida = ?, ruta_imagen_salida = ?, tipo = 'entrada' WHERE id_usuario = ? AND fecha = ? AND tipo = 'entrada'";
                        $stmt_update = $pdo->prepare($sql_update);
                        if ($stmt_update->execute([$hora_actual, $ruta_db, $id_usuario_logueado, $fecha_hoy])) {
                             $mensaje = "<p class='exito-message'>✅ **SALIDA** registrada/actualizada con éxito a las **{$hora_actual}**.</p>";
                             // Refrescar el estado
                             $chequeo_del_dia['hora_salida'] = $hora_actual;
                        } else {
                            $mensaje = "<p class='error-message'>❌ Error al actualizar la SALIDA en la base de datos.</p>";
                        }
                    } else {
                        // No existe una entrada previa: Insertamos el registro como 'salida' temporalmente.
                        $sql_insert = "INSERT INTO tbl_checks (id_usuario, tipo, fecha, hora_salida, ruta_imagen_salida) VALUES (?, 'salida', ?, ?, ?)";
                        $stmt_insert = $pdo->prepare($sql_insert);
                        if ($stmt_insert->execute([$id_usuario_logueado, $fecha_hoy, $hora_actual, $ruta_db])) {
                            $mensaje = "<p class='exito-message'>⚠️ **SALIDA** registrada sin entrada previa a las **{$hora_actual}**.</p>";
                        } else {
                             $mensaje = "<p class='error-message'>❌ Error al guardar la SALIDA en la base de datos.</p>";
                        }
                    }
                }
            } catch (\PDOException $e) {
                $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
            }
        } else {
            $mensaje = "<p class='error-message'>❌ Error al subir la imagen al servidor. Verifique permisos de la carpeta: `{$ruta_directorio_checks}`.</p>";
        }
    }
}


// --- LÓGICA DE VISUALIZACIÓN ---
$entrada_registrada = $chequeo_del_dia !== false && $chequeo_del_dia !== null;

// Obtener nombre del usuario logueado (ejemplo, asumiendo que está en la sesión)
$nombre_usuario = $_SESSION['nombre_usuario'] ?? 'Desconocido';

// Modificación para el requisito de "Regístrate"
$titulo_registro = ($nombre_usuario == 'Desconocido') ? 'Regístrate' : 'Registra tu Check, ' . htmlspecialchars($nombre_usuario);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Reloj Checador - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* Estilos Base del Archivo Original */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        
        /* CABECERA CORREGIDA - BASADA EN TU CÓDIGO ORIGINAL */
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        .welcome-text { text-decoration: none; color: #3498db; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .welcome-text i { margin-right: 5px; }
        .welcome-text:hover { color: #2980b9; background-color: #ecf0f1; }
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logout-link:hover { background-color: #e74c3c; color: white; }
        
        /* Contenido y Mensajes */
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 600px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 600px; }

        /* --- ESTILOS ESPECÍFICOS DEL CHECADOR --- */
        .checador-container {
            max-width: 450px;
            margin: 0 auto;
            background: white;
            padding: 30px 20px;
            border-radius: 8px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
            text-align: center;
        }

        .checador-camera-box {
            position: relative;
            width: 100%;
            padding-top: 100%; /* Hace que sea un cuadrado */
            margin-bottom: 20px;
            background-color: #ecf0f1;
            border: 2px solid #ccc;
            border-radius: 4px;
            overflow: hidden;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .checador-camera-box img {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .camera-input-trigger {
            position: absolute;
            bottom: 15px;
            right: 15px;
            background-color: #3498db;
            color: white;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 1.5em;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
            transition: background-color 0.2s;
        }

        .camera-input-trigger:hover {
            background-color: #2980b9;
        }

        .checador-buttons {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-top: 20px;
        }

        .checador-btn {
            flex-grow: 1;
            padding: 15px 10px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.1em;
            font-weight: bold;
            color: white;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: opacity 0.2s, background-color 0.2s;
            line-height: 1.4;
        }
        
        .checador-btn i {
            font-size: 2em;
            margin-bottom: 5px;
        }

        .btn-entrada { background-color: #2ecc71; }
        .btn-salida { background-color: #e74c3c; }

        .btn-entrada:hover:not(:disabled) { background-color: #27ae60; }
        .btn-salida:hover:not(:disabled) { background-color: #c0392b; }

        .checador-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        #current-photo-preview {
            display: none;
        }
        
        /* --- ESTILOS DEL MODAL DE CARGA (SPINNER) --- */
        #loading-modal {
            display: none; /* Inicia oculto */
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7); /* Fondo oscuro semitransparente */
            z-index: 2000; /* Asegura que esté por encima de todo */
            justify-content: center;
            align-items: center;
            flex-direction: column;
            color: white;
            font-size: 1.2em;
        }

        .spinner {
            border: 8px solid #f3f3f3; /* Light grey */
            border-top: 8px solid #3498db; /* Blue */
            border-radius: 50%;
            width: 60px;
            height: 60px;
            animation: spin 2s linear infinite;
            margin-bottom: 15px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="../../modulos/checks.php" class="welcome-text">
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
            <h4>Reloj Checador</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="checador-container">
        
        <h4 style="margin-top: 0; font-size: 1.2em; color: #34495e;"><?php echo $titulo_registro; ?></h4>

        <div class="checador-camera-box">
            <img id="current-photo-preview" src="" alt="Vista previa de la captura" style="display: none;">
            
            <div id="default-camera-icon" style="color: #bdc3c7; font-size: 4em;">
                <i class="fas fa-camera"></i>
            </div>

            <div class="camera-input-trigger" onclick="document.getElementById('imagen_capturada_input').click()">
                <i class="fas fa-camera"></i>
            </div>
        </div>

        <form id="check-form" method="POST" enctype="multipart/form-data">
            
            <input 
                type="file" 
                id="imagen_capturada_input" 
                name="imagen_capturada" 
                accept="image/*" 
                required 
                capture="user" 
                style="display: none;"
            >
            
            <input type="hidden" id="tipo_chequeo_input" name="tipo_chequeo" value="">

            <div class="checador-buttons">
                <button 
                    type="button" 
                    id="btn-entrada" 
                    class="checador-btn btn-entrada" 
                    data-tipo="entrada" 
                    <?php echo $entrada_registrada ? 'disabled' : ''; ?>
                >
                    <i class="fas fa-arrow-right-to-bracket"></i> 
                    Entrada
                    <?php if($entrada_registrada): ?>
                        <small style="font-weight: normal; margin-top: 5px;">(Reg. <?php echo htmlspecialchars($chequeo_del_dia['hora_entrada']); ?>)</small>
                    <?php endif; ?>
                </button>

                <button 
                    type="button" 
                    id="btn-salida" 
                    class="checador-btn btn-salida" 
                    data-tipo="salida"
                >
                    <i class="fas fa-arrow-right-from-bracket"></i> 
                    Salida
                    <?php if($entrada_registrada && isset($chequeo_del_dia['hora_salida'])): ?>
                        <small style="font-weight: normal; margin-top: 5px;">(Última Reg. <?php echo htmlspecialchars($chequeo_del_dia['hora_salida']); ?>)</small>
                    <?php endif; ?>
                </button>
            </div>
        </form>

    </div>

    <div id="loading-modal">
        <div class="spinner"></div>
        <p>Guardando registro, por favor espere...</p>
    </div>

<script>
    // --- LÓGICA JAVASCRIPT ---
    
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('check-form');
        const tipoChequeoInput = document.getElementById('tipo_chequeo_input');
        const imagenInput = document.getElementById('imagen_capturada_input');
        const imgPreview = document.getElementById('current-photo-preview');
        const defaultIcon = document.getElementById('default-camera-icon');
        const loadingModal = document.getElementById('loading-modal');

        // Función para manejar el clic en los botones
        document.querySelectorAll('.checador-btn').forEach(button => {
            // Se cambió el type="submit" a type="button" en el HTML
            button.addEventListener('click', function(e) {
                // Previene el submit por defecto del botón
                e.preventDefault(); 
                
                // Si el botón está deshabilitado (solo aplica a ENTRADA después de registrarla), no hacemos nada
                if (button.disabled) {
                    return;
                }
                
                // 1. Asignar el tipo de chequeo
                const tipo = this.getAttribute('data-tipo');
                tipoChequeoInput.value = tipo;
                
                // 2. Comprobar si hay un archivo seleccionado
                if (imagenInput.files.length === 0) {
                    alert(`Por favor, capture o seleccione una imagen antes de registrar la ${tipo}.`);
                    // Forzar el clic en el input de archivo (abre la cámara/galería, que ahora intenta abrir la cámara directamente)
                    imagenInput.click();
                } else {
                    // 3. Mostrar el modal de carga
                    loadingModal.style.display = 'flex'; // Usamos 'flex' para centrar el contenido

                    // 4. Enviar el formulario después de un breve momento (para asegurar que el modal se muestre)
                    setTimeout(() => {
                        form.submit();
                    }, 50); // Pequeño delay de 50ms
                }
            });
        });
        
        // Función para mostrar la vista previa de la imagen seleccionada
        imagenInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    imgPreview.src = e.target.result;
                    imgPreview.style.display = 'block';
                    defaultIcon.style.display = 'none'; // Ocultar el icono de cámara
                };
                reader.readAsDataURL(this.files[0]);
            } else {
                imgPreview.style.display = 'none';
                defaultIcon.style.display = 'block'; // Mostrar el icono de cámara
            }
        });

    });

</script>

</body>
</html>