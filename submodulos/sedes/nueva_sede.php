<?php
    // =======================================================
    // 1. INTEGRACIÓN DE SEGURIDAD
    // ⚠️ ID TEMPORAL: Usamos 9. Verifica si tu sub-módulo de Sedes tiene un ID específico.
    $id_submodulo_actual = 9; 
    
    // Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
    require_once '../conexion_seguridad.php'; 
    // =======================================================

    // Nota: El script conexion_seguridad.php ya incluye la conexión $pdo.
    
    $nombre_archivo = "logo.jpg";  
    $ruta_imagen = "../../images/{$nombre_archivo}"; 
    $ruta_lista_sedes = "lista_sedes.php"; 
    $mensaje = "";  

    // Inicialización de variables para mantener los datos en el formulario en caso de error
    $razon_social = '';
    $nombre_comercial = '';
    $nombre_corto = '';
    $rfc = '';
    $regimen_fiscal = '';
    $region = '';
    $direccion = '';
    $correo = '';
    $celular = '';
    $activa_checked = true; // Por defecto, la sede está activa
    
    // ----------------------------------------------------
    // LÓGICA DE PROCESAMIENTO: CREAR NUEVA SEDE
    // ----------------------------------------------------
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['razon_social'])) {
        
        // 1. Sanitizar y obtener datos del POST
        $razon_social_post = trim(filter_input(INPUT_POST, 'razon_social', FILTER_SANITIZE_STRING));
        $nombre_comercial_post = trim(filter_input(INPUT_POST, 'nombre_comercial', FILTER_SANITIZE_STRING));
        $nombre_corto_post = trim(filter_input(INPUT_POST, 'nombre_corto', FILTER_SANITIZE_STRING));
        $rfc_post = trim(filter_input(INPUT_POST, 'rfc', FILTER_SANITIZE_STRING));
        $regimen_fiscal_post = trim(filter_input(INPUT_POST, 'regimen_fiscal', FILTER_SANITIZE_STRING));
        $region_post = trim(filter_input(INPUT_POST, 'region', FILTER_SANITIZE_STRING));
        $direccion_post = trim(filter_input(INPUT_POST, 'direccion', FILTER_SANITIZE_STRING));
        $correo_post = trim(filter_input(INPUT_POST, 'correo', FILTER_SANITIZE_EMAIL));
        $celular_post = trim(filter_input(INPUT_POST, 'celular', FILTER_SANITIZE_STRING));
        $activa_post = isset($_POST['activa']) ? 1 : 0;
        
        // Mantener valores para el formulario en caso de error
        $razon_social = $razon_social_post;
        $nombre_comercial = $nombre_comercial_post;
        $nombre_corto = $nombre_corto_post;
        $rfc = $rfc_post;
        $regimen_fiscal = $regimen_fiscal_post;
        $region = $region_post;
        $direccion = $direccion_post;
        $correo = $correo_post;
        $celular = $celular_post;
        $activa_checked = ($activa_post == 1); // Para el checkbox
        
        // 2. Validación mínima de campos obligatorios
        if (empty($razon_social_post) || empty($nombre_corto_post) || empty($rfc_post)) {
            $mensaje = "<p class='error-message'>❌ Los campos **Razón Social**, **Nombre Corto** y **RFC** son obligatorios.</p>";
        } else {
            try {
                // 3. INSERTAR nueva sede (Se ELIMINÓ la verificación de duplicidad)
                $sql_insert = "INSERT INTO tbl_sedes (razon_social, nombre_comercial, nombre_corto, rfc, regimen_fiscal, region, direccion, correo, celular, activa) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_insert = $pdo->prepare($sql_insert);
                
                $params = [
                    $razon_social_post,
                    $nombre_comercial_post,
                    $nombre_corto_post,
                    $rfc_post,
                    $regimen_fiscal_post,
                    $region_post,
                    $direccion_post,
                    $correo_post,
                    $celular_post,
                    $activa_post
                ];

                if ($stmt_insert->execute($params)) {
                    $mensaje = "<p class='exito-message'>✅ Sede **{$nombre_corto_post}** creada con éxito.</p>";
                    // Limpiar campos al éxito
                    $razon_social = $nombre_comercial = $nombre_corto = $rfc = $regimen_fiscal = $region = $direccion = $correo = $celular = '';
                    $activa_checked = true;
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al crear la sede. Inténtalo de nuevo.</p>";
                }
                
            } catch (\PDOException $e) {
                // Si la BD sigue enviando un error de DUPLICIDAD, el problema está en los Índices UNIQUE de la tabla.
                $mensaje = "<p class='error-message'>❌ Error de base de datos (Verifica los índices UNIQUE en la tabla 'tbl_sedes'): " . $e->getMessage() . "</p>";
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
    <title>Crear Nueva Sede - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos de Tu Plantilla Original */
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
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 90%; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 90%; }


        /* Estilos Específicos del Formulario */
        .form-area-wrapper { 
            max-width: 800px; /* Ancho ajustado para más campos */
            margin: 0 auto; 
            background: white; 
            padding: 30px; 
            border-radius: 8px; 
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); 
            text-align: left; 
        }
        .form-area {
            display: grid;
            grid-template-columns: 1fr 1fr; /* Dos columnas para campos largos */
            gap: 20px;
        }
        .form-area label { display: block; margin: 0 0 5px; font-weight: bold; color: #34495e; }
        .form-area input[type="text"], 
        .form-area input[type="email"] { 
            width: 100%; 
            padding: 12px; 
            border: 1px solid #ccc; 
            border-radius: 4px; 
            box-sizing: border-box; 
            font-size: 1em; 
        }

        /* Estilo para campos que ocupan la fila completa */
        .full-width {
            grid-column: 1 / -1; 
        }

        .form-area .checkbox-group { display: flex; align-items: center; margin-bottom: 5px; }
        .form-area .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }
        
        /* ✨ ESTILO DEL BOTÓN DE GUARDAR ✨ */
        .btn-submit { 
            background-color: #046240; /* Mostaza Oscuro Profundo */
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
            background-color: #034C32; /* Tono más oscuro al pasar el ratón */
        }

        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #046240; text-decoration: none; font-weight: bold; }
        .btn-lista i { margin-right: 5px; }

        /* Para que el wrapper no estorbe con el padding general del body en móviles */
        @media (max-width: 850px) {
            .form-area {
                grid-template-columns: 1fr; /* Una columna en móvil */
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
            
            <a href="../../modulos/sedes.php" class="welcome-text">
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
            <h4>Crear Nueva Sede</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        <form method="POST" class="form-area">
            
            <div class="form-group full-width">
                <label for="razon_social">Razón Social:</label>
                <input type="text" id="razon_social" name="razon_social" value="<?php echo htmlspecialchars($razon_social); ?>" required autofocus>
            </div>
            
            <div class="form-group">
                <label for="nombre_comercial">Nombre Comercial:</label>
                <input type="text" id="nombre_comercial" name="nombre_comercial" value="<?php echo htmlspecialchars($nombre_comercial); ?>">
            </div>
            
            <div class="form-group">
                <label for="nombre_corto">Nombre Corto:</label>
                <input type="text" id="nombre_corto" name="nombre_corto" value="<?php echo htmlspecialchars($nombre_corto); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="rfc">RFC:</label>
                <input type="text" id="rfc" name="rfc" value="<?php echo htmlspecialchars($rfc); ?>" required maxlength="13">
            </div>
            
            <div class="form-group">
                <label for="regimen_fiscal">Régimen Fiscal:</label>
                <input type="text" id="regimen_fiscal" name="regimen_fiscal" value="<?php echo htmlspecialchars($regimen_fiscal); ?>">
            </div>

            <div class="form-group">
                <label for="region">Región:</label>
                <input type="text" id="region" name="region" value="<?php echo htmlspecialchars($region); ?>">
            </div>
            
            <div class="form-group">
                <label for="celular">Celular:</label>
                <input type="text" id="celular" name="celular" value="<?php echo htmlspecialchars($celular); ?>" maxlength="15">
            </div>
            
            <div class="form-group full-width">
                <label for="correo">Correo:</label>
                <input type="email" id="correo" name="correo" value="<?php echo htmlspecialchars($correo); ?>">
            </div>

            <div class="form-group full-width">
                <label for="direccion">Dirección Completa:</label>
                <input type="text" id="direccion" name="direccion" value="<?php echo htmlspecialchars($direccion); ?>">
            </div>

            <div class="form-group full-width checkbox-group-container">
                <div class="checkbox-group">
                    <input type="checkbox" id="activa" name="activa" value="1" <?php echo $activa_checked ? 'checked' : ''; ?>>
                    <label for="activa">Activa (Operando en el sistema)</label>
                </div>
            </div>
            
            <div class="form-group full-width">
                <button type="submit" class="btn-submit">
                    <i class="fas fa-save"></i> Guardar Sede
                </button>
            </div>
        </form>
        
        <a href="<?php echo htmlspecialchars($ruta_lista_sedes); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Sedes
        </a>
    </div>

</body>
</html>