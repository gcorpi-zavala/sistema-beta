<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD (Asegúrate de que este archivo exista)
$id_submodulo_actual = 3; 
    
// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php'; 
// =======================================================

$nombre_archivo = "logo.jpg";  
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_lista_usuarios = "lista_usuarios.php";
$mensaje = ""; 

// Variables para repoblar el formulario en caso de error o recarga
$nombre = ''; 
$apellido_p = ''; 
$apellido_m = ''; 
$usuario = ''; 
$correo = ''; 
$celular = ''; 
$id_sede_seleccionada = 0; // Mantenemos para repoblar el formulario
$id_area_seleccionada = 0; // Mantenemos para repoblar el formulario
$id_rol_seleccionado = 0; 

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: Manejo de POST (Guardar o Recargar)
// ----------------------------------------------------
    
// Si la solicitud es POST, recuperamos todos los datos del formulario para repoblar
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
    // Recolección y saneamiento de datos para repoblar o guardar
    $nombre_post = trim(filter_input(INPUT_POST, 'nombre', FILTER_SANITIZE_STRING));
    $apellido_p_post = trim(filter_input(INPUT_POST, 'apellido_p', FILTER_SANITIZE_STRING));
    $apellido_m_post = trim(filter_input(INPUT_POST, 'apellido_m', FILTER_SANITIZE_STRING));
        
    // *******************************************************************
    // ✅ MODIFICACIÓN CLAVE: CONVERTIR EL USUARIO A MAYÚSCULAS ANTES DE USARLO
    // *******************************************************************
    $usuario_post = trim(filter_input(INPUT_POST, 'usuario', FILTER_SANITIZE_STRING));
    $usuario_post = strtoupper($usuario_post); // <-- ¡Aquí está el truco!
    // *******************************************************************
        
    $contrasena_post = $_POST['contrasena'] ?? ''; 
    $correo_post = trim(filter_input(INPUT_POST, 'correo', FILTER_SANITIZE_EMAIL));
    $celular_post = trim(filter_input(INPUT_POST, 'celular', FILTER_SANITIZE_STRING));
    $id_sede_post = filter_input(INPUT_POST, 'id_sede', FILTER_VALIDATE_INT); 
    $id_area_post = filter_input(INPUT_POST, 'id_area', FILTER_VALIDATE_INT);
    $id_rol_post = filter_input(INPUT_POST, 'id_rol', FILTER_VALIDATE_INT);
    $activo = isset($_POST['activo']) ? 1 : 0;
        
    // **IMPORTANTE**: Repoblamos las variables con los datos del POST
    $nombre = $nombre_post; $apellido_p = $apellido_p_post; $apellido_m = $apellido_m_post;
    // Mantenemos el input original del formulario (no en mayúsculas)
    $usuario = trim(filter_input(INPUT_POST, 'usuario', FILTER_SANITIZE_STRING)); 
        
    $correo = $correo_post; $celular = $celular_post;
    $id_sede_seleccionada = $id_sede_post; 
    $id_area_seleccionada = $id_area_post; 
    $id_rol_seleccionado = $id_rol_post;

    // Si se presionó el botón de Guardar
    if (isset($_POST['guardar_usuario'])) {
        // VALIDACIONES
        if (empty($nombre_post) || empty($apellido_p_post) || empty($usuario_post) || empty($contrasena_post)) {
            $mensaje = "<p class='error-message'>❌ Los campos Nombre, Apellido Paterno, Usuario y Contraseña son obligatorios.</p>";
        // ❌ ELIMINADA: Validación que decía: "elseif (!$id_sede_post || $id_sede_post <= 0) { ... La Sede es obligatoria. }"
        // ❌ ELIMINADA: Validación que decía: "elseif (!$id_area_post || $id_area_post <= 0) { ... El Área es obligatoria. }"
        } elseif (!$id_rol_post || $id_rol_post <= 0) {
            $mensaje = "<p class='error-message'>❌ El Rol es obligatorio.</p>";
        } 
        // ⚠️ Nota: Mantenemos la validación de Sede y Área si la tabla tbl_usuarios requiere estos campos NOT NULL.
        // Si la tabla permite NULL, puedes eliminar estos elseif, pero los mantendré forzados.
        elseif (!$id_sede_post || $id_sede_post <= 0) {
            $mensaje = "<p class='error-message'>❌ La Sede es obligatoria.</p>";
        } elseif (!$id_area_post || $id_area_post <= 0) {
            $mensaje = "<p class='error-message'>❌ El Área es obligatoria.</p>";
        } 
        
        else {
            $hashed_password = password_hash($contrasena_post, PASSWORD_DEFAULT);

            // ==========================================================
            //  MODIFICACIÓN: Usamos el try-catch para capturar el error UNIQUE
            // ==========================================================
            try {
                // 1. Insertar nuevo usuario (La BD valida la unicidad)
                $sql_insert = "INSERT INTO tbl_usuarios (nombre, apellido_p, apellido_m, usuario, contrasena, correo, celular, id_sede, id_area, id_rol, activo) 
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_insert = $pdo->prepare($sql_insert);
                    
                if ($stmt_insert->execute([
                    $nombre_post, 
                    $apellido_p_post, 
                    $apellido_m_post, 
                    $usuario_post, // Valor en MAYÚSCULAS
                    $hashed_password, 
                    $correo_post, 
                    $celular_post, 
                    $id_sede_post, 
                    $id_area_post, 
                    $id_rol_post, 
                    $activo
                ])) {
                    $mensaje = "<p class='exito-message'>✅ Usuario **{$nombre_post} {$apellido_p_post}** creado con éxito.</p>";
                    // Limpiar campos al éxito
                    $nombre = $apellido_p = $apellido_m = $usuario = $correo = $celular = ''; 
                    $id_sede_seleccionada = $id_area_seleccionada = $id_rol_seleccionado = 0;
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al crear el usuario. Inténtalo de nuevo.</p>";
                }
            } catch (\PDOException $e) {
                // Código 23000 es la violación de integridad (UNIQUE Key o NOT NULL)
                if ($e->getCode() == '23000') { 
                    // El error es por duplicidad en el campo 'usuario'
                    $mensaje = "<p class='error-message'>❌ Error: El nombre de usuario **{$usuario_post}** ya existe. Por favor, elige otro.</p>";
                } else {
                    // Otro error de base de datos
                    $mensaje = "<p class='error-message'>❌ Error desconocido al guardar el usuario: " . $e->getMessage() . "</p>";
                }
            }
            // ==========================================================
        }
    }
}

// ----------------------------------------------------
// CONSULTAS PARA DROPDOWNS
// ----------------------------------------------------
$sedes = [];
$roles = [];
$areas = [];

// 1. Obtener Sedes (Tabla: tbl_sedes, Columna: nombre_comercial)
$error_sedes = "";
try {
    $sql_sedes = "SELECT id_sede, nombre_comercial FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
    $stmt_sedes = $pdo->query($sql_sedes);
    $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $error_sedes = "<p class='error-message'>❌ Error al cargar sedes: " . $e->getMessage() . "</p>";
}

// 2. Obtener Roles (Tabla CORREGIDA: tbl_roles, Columna CORREGIDA: rol)
$error_roles = "";
try {
    $sql_roles = "SELECT id_rol, rol FROM tbl_roles WHERE activo = 1 ORDER BY rol ASC";
    $stmt_roles = $pdo->query($sql_roles);
    $roles = $stmt_roles->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $error_roles = "<p class='error-message'>❌ Error al cargar roles: " . $e->getMessage() . "</p>";
}

// 3. Obtener Áreas (TABLA CORREGIDA: tbl_areas - SIN FILTRO DE SEDE)
// ❌ Eliminada la condición 'if ($id_sede_seleccionada > 0)'
try {
    // Se cambia tbl_area a tbl_areas y se elimina la condición id_sede
    $sql_areas = "SELECT id_area, area FROM tbl_areas WHERE activo = 1 ORDER BY area ASC";
    $stmt_areas = $pdo->prepare($sql_areas);
    // ❌ Se eliminó el binding: $stmt_areas->bindParam(':id_sede', $id_sede_seleccionada, PDO::PARAM_INT);
    $stmt_areas->execute();
    $areas = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) { 
    $mensaje .= "<p class='error-message'>❌ Error al cargar áreas: " . $e->getMessage() . "</p>";
}

// ----------------------------------------------------
// Nota: Se elimina el evento onchange="this.form.submit()" del select de Sede
// Ya no es necesario recargar el formulario al cambiar de Sede
// ----------------------------------------------------
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Crear Nuevo Usuario - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos de Tu Plantilla Original (CSS) */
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
        .form-area input[type="text"], .form-area input[type="password"], .form-area input[type="email"], .form-area select { 
            width: 100%; 
            padding: 12px; 
            margin-bottom: 15px; 
            border: 1px solid #ccc; 
            border-radius: 4px; 
            box-sizing: border-box; 
            font-size: 1em; 
        }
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

        .required-star { color: #e74c3c; margin-left: 5px; }
        .divider { border-top: 1px solid #e0e0e0; margin: 30px 0; }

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
            
            <a href="../../modulos/usuarios.php" class="welcome-text">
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
            <h4>Crear Nuevo Usuario</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>
    <?php echo $error_sedes; // Mostrar error si falló la carga de sedes ?>
    <?php echo $error_roles; // Mostrar error si falló la carga de roles ?>

    <div class="form-area-wrapper">
        <form method="POST" class="form-area" id="form_nuevo_usuario">
            
            <label for="nombre">Nombre:<span class="required-star">*</span></label>
            <input type="text" id="nombre" name="nombre" value="<?php echo htmlspecialchars($nombre); ?>" required autofocus>
            
            <label for="apellido_p">Apellido Paterno:<span class="required-star">*</span></label>
            <input type="text" id="apellido_p" name="apellido_p" value="<?php echo htmlspecialchars($apellido_p); ?>" required>
            
            <label for="apellido_m">Apellido Materno:</label>
            <input type="text" id="apellido_m" name="apellido_m" value="<?php echo htmlspecialchars($apellido_m); ?>">

            <div class="divider"></div>

            <label for="usuario">Nombre de Usuario:<span class="required-star">*</span></label>
            <input type="text" id="usuario" name="usuario" value="<?php echo htmlspecialchars($usuario); ?>" required>
            
            <label for="contrasena">Contraseña:<span class="required-star">*</span></label>
            <input type="password" id="contrasena" name="contrasena" required>
            
            <label for="correo">Correo Electrónico:</label>
            <input type="email" id="correo" name="correo" value="<?php echo htmlspecialchars($correo); ?>">
            
            <label for="celular">Celular:</label>
            <input type="text" id="celular" name="celular" value="<?php echo htmlspecialchars($celular); ?>">
            
            <div class="divider"></div>

            <label for="id_rol">Rol de Usuario:<span class="required-star">*</span></label>
            <select id="id_rol" name="id_rol" required>
                <option value="">-- Selecciona un Rol --</option>
                <?php foreach ($roles as $rol): ?>
                    <option value="<?php echo htmlspecialchars($rol['id_rol']); ?>"
                            <?php echo ($id_rol_seleccionado == $rol['id_rol']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($rol['rol']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <label for="id_sede">Sede Asignada:<span class="required-star">*</span></label>
            <select id="id_sede" name="id_sede" required>
                <option value="">-- Selecciona una Sede --</option>
                <?php foreach ($sedes as $sede): ?>
                    <option value="<?php echo htmlspecialchars($sede['id_sede']); ?>" 
                            <?php echo ($id_sede_seleccionada == $sede['id_sede']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($sede['nombre_comercial']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <label for="id_area">Área:<span class="required-star">*</span></label>
            <select id="id_area" name="id_area" required>
                <option value="">-- Selecciona un Área --</option>
                <?php if (count($areas) == 0): ?>
                    <option value="" disabled>No hay Áreas activas disponibles.</option>
                <?php else: ?>
                    <?php foreach ($areas as $area): ?>
                        <option value="<?php echo htmlspecialchars($area['id_area']); ?>"
                                <?php echo ($id_area_seleccionada == $area['id_area']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($area['area']); ?>
                        </option>
                    <?php endforeach; ?>
                <?php endif; ?>
            </select>
            
            
            <div class="checkbox-group">
                <input type="checkbox" id="activo" name="activo" value="1" <?php echo (isset($_POST['activo']) || $nombre === '') ? 'checked' : ''; ?>>
                <label for="activo">Activo (Visible en el sistema)</label>
            </div>
            
            <button type="submit" name="guardar_usuario" class="btn-submit">
                <i class="fas fa-save"></i> Guardar Usuario
            </button>
        </form>
        
        <a href="<?php echo htmlspecialchars($ruta_lista_usuarios); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Usuarios
        </a>
    </div>
</body>
</html>