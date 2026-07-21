<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL: Usamos 0.
$id_submodulo_actual = 1;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_lista_areas = "lista_areas.php";
$mensaje = "";
$nombre_area = '';
$nombre_corto = '';
// CAMBIO: Se elimina la variable $id_sede_seleccionada
// $id_sede_seleccionada = 0;

// =======================================================
// 2. CONSULTAR SEDES PARA EL DROPDOWN
// CAMBIO: SE ELIMINA toda la sección de consulta de sedes.
// =======================================================
// $sedes = [];
// $error_sedes = "";
// try {
//      $sql_sedes = "SELECT id_sede, nombre_comercial FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
//      $stmt_sedes = $pdo->query($sql_sedes);
//      $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);
// } catch (\PDOException $e) {
//      $error_sedes = "<p class='error-message'>❌ Error al cargar sedes: " . $e->getMessage() . "</p>";
// }

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CREAR NUEVA ÁREA
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nombre_area'])) {
    $nombre_area_post = trim(filter_input(INPUT_POST, 'nombre_area', FILTER_SANITIZE_STRING));
    $nombre_corto_post = trim(filter_input(INPUT_POST, 'nombre_corto', FILTER_SANITIZE_STRING));
    // CAMBIO: Se elimina la captura de $id_sede_post
    // $id_sede_post = filter_input(INPUT_POST, 'id_sede', FILTER_VALIDATE_INT);
    $activo = isset($_POST['activo']) ? 1 : 0;

    // Restaurar valores por defecto en caso de error de validación
    $nombre_area = $nombre_area_post;
    $nombre_corto = $nombre_corto_post;
    // CAMBIO: Se elimina la restauración de la variable de sede
    // $id_sede_seleccionada = $id_sede_post;

    // VALIDACIÓN BÁSICA
    if (empty($nombre_area_post)) {
        $mensaje = "<p class='error-message'>❌ El nombre del área no puede estar vacío.</p>";
    }
    // CAMBIO: Se elimina la validación de la sede
    /*
    elseif (!$id_sede_post || $id_sede_post <= 0) {
        $mensaje = "<p class='error-message'>❌ La sede es obligatoria. Por favor, selecciona una.</p>";
    }
    */
    else {
        // CAMBIO: Se elimina la variable de sede
        // $id_sede_insert = $id_sede_post;

        try {
            // 1. Verificar si el Área ya existe (solo por nombre, ya no por sede)
            // CAMBIO: Se cambia tbl_area a tbl_areas y se elimina la condición de id_sede
            $check_sql = "SELECT COUNT(*) FROM tbl_areas WHERE area = ?";
            $check_stmt = $pdo->prepare($check_sql);
            // CAMBIO: Se elimina $id_sede_insert del execute
            $check_stmt->execute([$nombre_area_post]);

            if ($check_stmt->fetchColumn() > 0) {
                // Error: El área ya existe.
                $mensaje = "<p class='error-message'>❌ El área **{$nombre_area_post}** ya existe.</p>";
            } else {
                // 2. Insertar nueva área
                // CAMBIO: Se cambia tbl_area a tbl_areas y se elimina la columna id_sede
                $sql_insert = "INSERT INTO tbl_areas (area, nombre_corto, activo) VALUES (?, ?, ?)";
                $stmt_insert = $pdo->prepare($sql_insert);

                // CAMBIO: Se elimina la variable $id_sede_insert del execute
                if ($stmt_insert->execute([$nombre_area_post, $nombre_corto_post, $activo])) {
                    $mensaje = "<p class='exito-message'>✅ Área **{$nombre_area_post}** creada con éxito.</p>";
                    // Limpiar campos al éxito
                    $nombre_area = '';
                    $nombre_corto = '';
                    // CAMBIO: Se elimina la limpieza de la variable de sede
                    // $id_sede_seleccionada = 0;
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al crear el área. Inténtalo de nuevo.</p>";
                    // Mantener datos en caso de error de ejecución
                }
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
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
    <title>Crear Nueva Área - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* Estilos Omitidos por brevedad */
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
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 600px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 600px; }
        .form-area-wrapper {
            max-width: 600px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            text-align: left;
        }
        .form-area label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-area input[type="text"], .form-area select { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        .form-area .checkbox-group { display: flex; align-items: center; margin-bottom: 25px; }
        .form-area .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }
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
        }
        .btn-submit:hover {
            background-color: #034C32;
        }

        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #046240; text-decoration: none; font-weight: bold; }
        .btn-lista i { margin-right: 5px; }

        @media (max-width: 600px) {
            .form-area-wrapper {
                padding: 15px;
            }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="../../modulos/areas.php" class="welcome-text">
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
            <h4>Crear Nueva Área</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

            <div class="form-area-wrapper">
        <form method="POST" class="form-area">

            <label for="nombre_area">Nombre del Área:</label>
            <input type="text" id="nombre_area" name="nombre_area" value="<?php echo htmlspecialchars($nombre_area); ?>" required autofocus>

            <label for="nombre_corto">Nombre Corto (Máx. 10 chars):</label>
            <input type="text" id="nombre_corto" name="nombre_corto" value="<?php echo htmlspecialchars($nombre_corto); ?>" maxlength="10">


            <div class="checkbox-group">
                <input type="checkbox" id="activo" name="activo" value="1" checked>
                <label for="activo">Activo (Visible en el sistema)</label>
            </div>

            <button type="submit" class="btn-submit">
                <i class="fas fa-save"></i> Guardar Área
            </button>
        </form>

        <a href="<?php echo htmlspecialchars($ruta_lista_areas); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Áreas
        </a>
    </div>

</body>
</html>