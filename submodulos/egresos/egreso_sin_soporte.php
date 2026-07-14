<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID DEFINITIVO: Usamos 6 (ID del sub-módulo "Egreso Sin Soporte").
$id_submodulo_actual = 6;

// 🔑 CLAVE 1: INICIAMOS LA SESIÓN aquí (o asegurarnos de que esté en conexion_seguridad.php)
// Nota: Si ya está en conexion_seguridad.php, esta línea es redundante pero segura.
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}


// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

// Nota: El script conexion_seguridad.php ya incluye la conexión $pdo.

$nombre_archivo_logo = "logo.jpg";
$ruta_imagen_logo = "../../images/{$nombre_archivo_logo}";
// Directorio donde se guardarán los documentos (../ para salir de egresos, ../ para salir de submodulos)
$ruta_documentos_fisico = "../../documentos/";
$ruta_lista_egresos = "lista_egresos_sinsoporte.php"; // Redirección al listado (AJUSTAR SEGÚN TU RUTA REAL)
$mensaje = "";

// Constantes y variables para el manejo de archivos
$TAMANO_MAXIMO = 5 * 1024 * 1024; // 5 MB
$TIPOS_PERMITIDOS = ['image/jpeg', 'image/png', 'application/pdf', 'image/gif', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

// Inicialización de variables para mantener los datos en el formulario en caso de error
$fecha = date('Y-m-d'); // Fecha actual por defecto
$monto = '';
$descripcion = '';
$justificacion = '';

// ----------------------------------------------------------------------
// 🔑 CLAVE 2: MANEJO DEL MENSAJE FLASH (Muestra el mensaje post-redirección y limpia)
// ----------------------------------------------------------------------
if (isset($_SESSION['mensaje_exito'])) {
    $mensaje = "<p class='exito-message'>" . $_SESSION['mensaje_exito'] . "</p>";

    // Eliminar el mensaje para que no se muestre en futuras recargas (F5)
    unset($_SESSION['mensaje_exito']);

    // Limpiar campos y restablecer valores al éxito (se ejecuta después de la redirección GET)
    $fecha = date('Y-m-d');
    $monto = $descripcion = $justificacion = '';
}
// ----------------------------------------------------------------------


// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: REGISTRAR NUEVO EGRESO SIN SOPORTE
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['monto'])) {

    // 1. Sanitizar y obtener datos del POST
    $fecha_post = trim(filter_input(INPUT_POST, 'fecha', FILTER_SANITIZE_STRING));

    // ⚠️ NUEVO: Aseguramos que el monto se procese como un número válido.
    // Si el usuario usa coma (,), la quitamos antes de la validación.
    $monto_sanitizado = str_replace(',', '', $_POST['monto']);
    $monto_input = filter_var($monto_sanitizado, FILTER_VALIDATE_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

    $descripcion_post = trim(filter_input(INPUT_POST, 'descripcion', FILTER_SANITIZE_STRING));
    $justificacion_post = trim(filter_input(INPUT_POST, 'justificacion', FILTER_SANITIZE_STRING));

    // Aquí forzamos el monto a dos decimales para la inserción en BD (punto como separador decimal)
    $monto_post = $monto_input !== false ? number_format($monto_input, 2, '.', '') : false;

    // Mantener valores para el formulario en caso de error
    $fecha = $fecha_post;

    // ⭐️ CORRECCIÓN CLAVE: El valor que se repuebla en el input type="number"
    // DEBE ser un número válido (sin comas ni signos $).
    $monto = $monto_input !== false ? $monto_input : '';

    $descripcion = $descripcion_post;
    $justificacion = $justificacion_post;

    $ruta_documento_bd = NULL;
    $monto_valido = is_numeric($monto_post) && $monto_post > 0;

    // 2. Validación mínima de campos obligatorios
    if (empty($fecha_post) || !$monto_valido || empty($descripcion_post) || empty($justificacion_post)) {
        $mensaje = "<p class='error-message'>❌ Los campos **Fecha**, **Monto**, **Descripción** y **Justificación** son obligatorios y el monto debe ser un número positivo.</p>";
    } else {
        $errores_archivo = false;

        // 3. Manejo de la subida de Archivo (Documento)
        if (isset($_FILES['documento']) && $_FILES['documento']['error'] !== UPLOAD_ERR_NO_FILE) {

            if ($_FILES['documento']['error'] === UPLOAD_ERR_OK) {
                $file_name = $_FILES['documento']['name'];
                $file_tmp_name = $_FILES['documento']['tmp_name'];
                $file_size = $_FILES['documento']['size'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                // Asegurar que esta función exista: requiere la extensión fileinfo de PHP
                $file_type = mime_content_type($file_tmp_name);

                // A. Validación de tamaño
                if ($file_size > $TAMANO_MAXIMO) {
                    $mensaje = "<p class='error-message'>❌ El archivo es demasiado grande. Máximo " . round($TAMANO_MAXIMO / 1024 / 1024, 1) . " MB.</p>";
                    $errores_archivo = true;
                }

                // B. Validación de tipo
                if (!in_array($file_type, $TIPOS_PERMITIDOS)) {
                    $mensaje = "<p class='error-message'>❌ Tipo de archivo no permitido. Tipos aceptados: JPG, PNG, PDF, GIF, DOC, DOCX.</p>";
                    $errores_archivo = true;
                }

                if (!$errores_archivo) {
                    $nombre_seguro = uniqid('egr_') . '.' . $file_ext;
                    $ruta_final = $ruta_documentos_fisico . $nombre_seguro;

                    if (!is_dir($ruta_documentos_fisico)) {
                        mkdir($ruta_documentos_fisico, 0777, true);
                    }

                    if (move_uploaded_file($file_tmp_name, $ruta_final)) {
                        $ruta_documento_bd = "documentos/{$nombre_seguro}";
                    } else {
                        $mensaje = "<p class='error-message'>❌ Error al mover el archivo subido.</p>";
                        $errores_archivo = true;
                    }
                }
            } else {
                 $mensaje = "<p class='error-message'>❌ Error de subida de archivo (Código: **{$_FILES['documento']['error']}**). </p>";
                 $errores_archivo = true;
            }
        }

        // 4. INSERTAR nuevo egreso
        if (!$errores_archivo) {
            try {
                // Monto es $monto_post (ya formateado a 2 decimales para la BD)
                $sql_insert = "
                    INSERT INTO tbl_egresos_sinsop (fecha, monto, descripcion, justificacion, ruta_documento)
                    VALUES (?, ?, ?, ?, ?)
                ";
                $stmt_insert = $pdo->prepare($sql_insert);

                $params = [
                    $fecha_post,
                    $monto_post, // Ya tiene 2 decimales para la BD
                    $descripcion_post,
                    $justificacion_post,
                    $ruta_documento_bd
                ];

                if ($stmt_insert->execute($params)) {
                    // 🔑 CLAVE 3: Implementación del patrón PRG (Post/Redirect/Get)

                    // 1. Guardar el mensaje de éxito en la sesión
                    $_SESSION['mensaje_exito'] = "✅ Egreso por **$" . number_format($monto_post, 2, '.', ',') . "** registrado con éxito.";

                    // 2. Redirigir al mismo script como una solicitud GET limpia
                    header('Location: ' . $_SERVER['PHP_SELF']);
                    exit; // Detiene la ejecución para asegurar la redirección

                } else {
                    $mensaje = "<p class='error-message'>❌ Error al registrar el egreso. Inténtalo de nuevo.</p>";
                }
            } catch (\PDOException $e) {
                // Captura de errores de BD
                $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
            }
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
    <title>Registrar Egreso Sin Soporte - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* Estilos de Tu Plantilla Original (NO MODIFICADOS) */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }

        /* Botón de Regreso (Izquierda) */
        .welcome-text { text-decoration: none; color: #3498db; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .welcome-text i { margin-right: 5px; }
        .welcome-text:hover { color: #2980b9; background-color: #ecf0f1; }

        /* Botón de Cerrar Sesión (Derecha) */
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logout-link:hover { background-color: #e74c3c; color: white; }

        /* LOGO SEPARADOR */
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }

        /* Estilos de Mensajes */
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 90%; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 90%; }


        /* Estilos Específicos del Formulario */
        .form-area-wrapper {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            text-align: left;
        }
        .form-area {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }
        .form-area label { display: block; margin: 0 0 5px; font-weight: bold; color: #34495e; }

        /* Añadir soporte para input[type="file"], textarea, y asegurar estilos uniformes para number/date */
        .form-area input[type="text"],
        .form-area input[type="number"],
        .form-area input[type="date"],
        .form-area textarea,
        .form-area input[type="file"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 1em;
            /* --- AJUSTE CLAVE 1 (FECHA/MÓVIL): Reinicia la apariencia nativa --- */
            -webkit-appearance: none;
            -moz-appearance: none;
            appearance: none;
        }

        /* --- AJUSTE CLAVE 2 (FECHA/MÓVIL): Estilos específicos para el ícono de calendario --- */
        .form-area input[type="date"]::-webkit-calendar-picker-indicator {
            opacity: 0.7;
            filter: invert(0.5);
            padding: 0 5px;
        }

        /* Ajuste para el campo de archivo */
        .form-area input[type="file"] {
            padding: 10px 12px;
        }

        .form-area textarea {
            resize: vertical;
            min-height: 100px;
        }

        /* Estilo para campos que ocupan la fila completa (se mantiene para consistencia) */
        .full-width {
            grid-column: 1 / -1;
        }

        /* ✨ ESTILO DEL BOTÓN DE GUARDAR ✨ */
        .btn-submit {
            background-color: #b8860b; /* Mostaza Oscuro Profundo */
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            width: 100%;
            font-size: 1.1em;
        }
        .btn-submit:hover {
            background-color: #a3750a; /* Tono más oscuro al pasar el ratón */
        }

        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #3498db; text-decoration: none; font-weight: bold; }
        .btn-lista i { margin-right: 5px; }

        /* Para que el wrapper no estorbe con el padding general del body en móviles */
        @media (max-width: 650px) {
            .form-area {
                grid-template-columns: 1fr;
            }
            .form-area-wrapper {
                padding: 15px;
            }
            .full-width {
                grid-column: auto;
            }
        }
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

    <?php
        // Verificación de la ruta del logo
        if (!file_exists($ruta_imagen_logo)) {
            echo "<p class='error-message'>⚠️ Error: El archivo **{$nombre_archivo_logo}** no se encontró en la carpeta **images/**. </p>";
        }
    ?>

    <?php if (file_exists($ruta_imagen_logo)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen_logo; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Registrar Egreso Sin Soporte</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        <form method="POST" class="form-area" enctype="multipart/form-data">

            <div class="form-group full-width">
                <label for="fecha">Fecha del Egreso:</label>
                <input type="date" id="fecha" name="fecha" value="<?php echo htmlspecialchars($fecha); ?>" required>
            </div>

            <div class="form-group full-width">
                <label for="monto">Monto:</label>
                <input type="number" step="any" id="monto" name="monto"
                        value="<?php echo htmlspecialchars($monto); ?>" required>
            </div>

            <div class="form-group full-width">
                <label for="descripcion">Descripción Breve:</label>
                <input type="text" id="descripcion" name="descripcion" value="<?php echo htmlspecialchars($descripcion); ?>" required>
            </div>

            <div class="form-group full-width">
                <label for="justificacion">Justificación/Detalle (¿Por qué no tiene soporte?):</label>
                <textarea id="justificacion" name="justificacion" required><?php echo htmlspecialchars($justificacion); ?></textarea>
            </div>

            <div class="form-group full-width">
                <label for="documento">Documento de Respaldo (Opcional - Imagen, PDF, DOC. Máx. 5MB):</label>
                <input type="file" id="documento" name="documento" accept="image/jpeg,image/png,application/pdf,image/gif,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document">
            </div>

            <div class="form-group full-width">
                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-money-bill-transfer"></i> Registrar Egreso
                </button>
            </div>
        </form>

        <a href="<?php echo htmlspecialchars($ruta_lista_egresos); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Egresos Sin Soporte
        </a>
    </div>

</body>
</html>