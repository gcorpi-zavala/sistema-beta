<?php
    // =======================================================
    // 1. INTEGRACIÓN DE SEGURIDAD
    // ⚠️ ID TEMPORAL: Usamos 0. Esto probablemente forzará la restricción por permiso.
    $id_submodulo_actual = 11; // CORREGIDO a 0
    
    // Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
    require_once '../conexion_seguridad.php'; 
    // =======================================================

    // Nota: El script conexion_seguridad.php ya incluye la conexión $pdo.
    
    $nombre_archivo = "logo.jpg";  
    $ruta_imagen = "../../images/{$nombre_archivo}"; 
    $ruta_lista_roles = "lista_roles.php"; // Ruta actualizada a lista_roles
    $mensaje = "";  
    $nombre_rol = ''; // Variable para mantener el valor en el formulario
    
    // ----------------------------------------------------
    // LÓGICA DE PROCESAMIENTO: CREAR NUEVO ROL
    // ----------------------------------------------------
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nombre_rol'])) {
        $nombre_rol_post = trim(filter_input(INPUT_POST, 'nombre_rol', FILTER_SANITIZE_STRING));
        $activo = isset($_POST['activo']) ? 1 : 0;
        
        if (empty($nombre_rol_post)) {
            $mensaje = "<p class='error-message'>❌ El nombre del rol no puede estar vacío.</p>";
        } else {
            try {
                // 1. Verificar si el rol ya existe (UNIQUE constraint)
                $check_sql = "SELECT COUNT(*) FROM tbl_roles WHERE rol = ?";
                $check_stmt = $pdo->prepare($check_sql);
                $check_stmt->execute([$nombre_rol_post]);
                
                if ($check_stmt->fetchColumn() > 0) {
                    $mensaje = "<p class='error-message'>❌ El rol **{$nombre_rol_post}** ya existe.</p>";
                    $nombre_rol = $nombre_rol_post; // Mantener valor en el formulario
                } else {
                    // 2. Insertar nuevo rol
                    $sql_insert = "INSERT INTO tbl_roles (rol, activo) VALUES (?, ?)";
                    $stmt_insert = $pdo->prepare($sql_insert);
                    
                    if ($stmt_insert->execute([$nombre_rol_post, $activo])) {
                        $mensaje = "<p class='exito-message'>✅ Rol **{$nombre_rol_post}** creado con éxito.</p>";
                        $nombre_rol = ''; // Limpiar campo al éxito
                    } else {
                        $nombre_rol = $nombre_rol_post;
                        $mensaje = "<p class='error-message'>❌ Error al crear el rol. Inténtalo de nuevo.</p>";
                    }
                }
            } catch (\PDOException $e) {
                $nombre_rol = $nombre_rol_post;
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
    <title>Crear Nuevo Rol - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos de Tu Plantilla Original (sin cambios significativos en el layout) */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        
        /* Botón de Regreso (Izquierda) */
        .welcome-text { text-decoration: none; color: #046240; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .welcome-text i { margin-right: 5px; }
        .welcome-text:hover { color: #034C32; background-color: #ecf0f1; }

        /* Botón de Cerrar Sesión (Derecha) */
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logout-link:hover { background-color: #e74c3c; color: white; }
        
        /* LOGO SEPARADOR */
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }

        /* Estilos de Mensajes */
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 600px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 600px; }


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
        .form-area label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-area input[type="text"] { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        .form-area .checkbox-group { display: flex; align-items: center; margin-bottom: 25px; }
        .form-area .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }
        
        /* Estilo del botón de Guardar */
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
            
            <a href="../../modulos/roles.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php
        // Verificación de la ruta del logo
        if (!file_exists($ruta_imagen)) {
            echo "<p class='error-message'>⚠️ Error: El archivo **{$nombre_archivo}** no se encontró en la carpeta **images/**. </p>";
        }
    ?>

    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Crear Nuevo Rol</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        <form method="POST" class="form-area">
            
            <label for="nombre_rol">Nombre del Rol:</label>
            <input type="text" id="nombre_rol" name="nombre_rol" value="<?php echo htmlspecialchars($nombre_rol); ?>" required autofocus>
            
            <div class="checkbox-group">
                <input type="checkbox" id="activo" name="activo" value="1" checked>
                <label for="activo">Activo (Disponible para asignar a usuarios)</label>
            </div>
            
            <button type="submit" class="btn-submit">
                <i class="fas fa-save"></i> Guardar Rol
            </button>
        </form>
        
        <a href="<?php echo htmlspecialchars($ruta_lista_roles); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Roles
        </a>
    </div>

</body>
</html>