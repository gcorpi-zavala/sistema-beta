<?php
    // =======================================================
    // 1. INTEGRACIÓN DE SEGURIDAD
    // ID para el submódulo de Usuarios
    $id_submodulo_actual = 4; 

    // Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo.
    require_once '../conexion_seguridad.php'; 
    // =======================================================

    $nombre_archivo = "logo.jpg";  
    $ruta_imagen = "../../images/{$nombre_archivo}";
    $ruta_nuevo_usuario = "nuevo_usuario.php"; 

    // Variables de estado y datos
    $usuarios = [];
    $roles = [];
    $sedes = [];
    $areas = []; 
    $mensaje = ""; // Mensaje global (para éxito o errores de carga)
    $mensaje_modal = ""; // Mensaje específico para mostrar DENTRO del modal
    $modo_edicion = false;
    
    // Estructura de datos del usuario a editar, basada en tbl_usuarios
    $usuario_a_editar = [
        'id_usuario' => '', 'usuario' => '', 'nombre' => '', 'apellido_p' => '', 
        'apellido_m' => '', 'correo' => '', 'celular' => '', // <-- Campos agregados
        'id_rol' => 0, 'id_sede' => 0, 'id_area' => 0, 'activo' => 0
    ];

    // ----------------------------------------------------
    // LÓGICA: Cargar Opciones de SELECT (Roles, Sedes y Áreas)
    // ----------------------------------------------------
    try {
        // Cargar Roles (tbl_roles)
        $sql_roles = "SELECT id_rol, rol FROM tbl_roles WHERE activo = 1 ORDER BY rol ASC";
        $stmt_roles = $pdo->query($sql_roles);
        $roles = $stmt_roles->fetchAll(PDO::FETCH_ASSOC);

        // Cargar Sedes (tbl_sedes)
        $sql_sedes = "SELECT id_sede, nombre_comercial FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
        $stmt_sedes = $pdo->query($sql_sedes);
        $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);

        // Cargar Áreas (tbl_areas)
        $sql_areas = "SELECT id_area, area FROM tbl_areas WHERE activo = 1 ORDER BY area ASC";
        $stmt_areas = $pdo->query($sql_areas);
        $areas = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);

    } catch (\PDOException $e) {
        $mensaje = "<p class='error-message'>❌ Error al cargar opciones (Roles/Sedes/Áreas): " . $e->getMessage() . "</p>";
    }

    // ----------------------------------------------------
    // LÓGICA DE PROCESAMIENTO: EDITAR (UPDATE - Guardar Cambios)
    // ----------------------------------------------------
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_edicion']) && $_POST['accion_edicion'] == 'guardar_edicion') {
        
        // 1. Recolección y saneamiento de datos
        $id = filter_input(INPUT_POST, 'id_usuario', FILTER_VALIDATE_INT);
        $usuario = trim(filter_input(INPUT_POST, 'usuario_edit', FILTER_SANITIZE_STRING));
        $nombre = trim(filter_input(INPUT_POST, 'nombre_edit', FILTER_SANITIZE_STRING));
        $apellido_p = trim(filter_input(INPUT_POST, 'apellido_p_edit', FILTER_SANITIZE_STRING));
        $apellido_m = trim(filter_input(INPUT_POST, 'apellido_m_edit', FILTER_SANITIZE_STRING));
        $correo = trim(filter_input(INPUT_POST, 'correo_edit', FILTER_SANITIZE_EMAIL)); // <-- Nuevo
        $celular = trim(filter_input(INPUT_POST, 'celular_edit', FILTER_SANITIZE_STRING)); // <-- Nuevo
        $id_rol = filter_input(INPUT_POST, 'id_rol_edit', FILTER_VALIDATE_INT);
        $id_sede = filter_input(INPUT_POST, 'id_sede_edit', FILTER_VALIDATE_INT);
        $id_area = filter_input(INPUT_POST, 'id_area_edit', FILTER_VALIDATE_INT);
        $contrasena_nueva = trim($_POST['contrasena_nueva'] ?? ''); 
        $activo = isset($_POST['activo_edit']) ? 1 : 0;
        
        // 2. Repoblar $usuario_a_editar y mantener el modal abierto si hay error
        $usuario_a_editar = [
            'id_usuario' => $id, 
            'usuario' => $usuario, 
            'nombre' => $nombre, 
            'apellido_p' => $apellido_p, 
            'apellido_m' => $apellido_m,
            'correo' => $correo, // <-- Repoblado
            'celular' => $celular, // <-- Repoblado
            'id_rol' => $id_rol, 
            'id_sede' => $id_sede, 
            'id_area' => $id_area, 
            'activo' => $activo
        ];
        $modo_edicion = true; // Forzar que el modal permanezca abierto

        // 3. Validación de campos obligatorios
        if (!$id || empty($usuario) || empty($nombre) || empty($apellido_p) || $id_rol <= 0 || $id_sede <= 0 || $id_area <= 0) {
             // Mensaje de error DENTRO del modal
             $mensaje_modal = "<p class='error-message'>❌ Campos obligatorios (Usuario, Nombre, Apellido Paterno, Rol, Sede o Área) están vacíos o ID inválido.</p>";
        } else {
            // 4. Construcción dinámica del SQL de UPDATE
            $campos_update = "usuario = ?, nombre = ?, apellido_p = ?, apellido_m = ?, correo = ?, celular = ?, id_rol = ?, id_sede = ?, id_area = ?, activo = ?";
            $parametros = [$usuario, $nombre, $apellido_p, $apellido_m, $correo, $celular, $id_rol, $id_sede, $id_area, $activo];

            if (!empty($contrasena_nueva)) {
                $contrasena_hash = password_hash($contrasena_nueva, PASSWORD_DEFAULT);
                $campos_update .= ", contrasena = ?";
                $parametros[] = $contrasena_hash;
            }
            
            $parametros[] = $id; 

            try {
                $sql_update = "UPDATE tbl_usuarios SET {$campos_update} WHERE id_usuario = ?";
                $stmt_update = $pdo->prepare($sql_update);
                
                if ($stmt_update->execute($parametros)) {
                    // Éxito: Redirigir para limpiar el POST y cerrar el modal
                    header("Location: lista_usuarios.php?status=updated&user=" . urlencode($usuario));
                    exit();
                } else {
                    // Mensaje de error DENTRO del modal
                    $mensaje_modal = "<p class='error-message'>❌ Error al actualizar el usuario. No se modificó ningún registro.</p>";
                }
            } catch (\PDOException $e) {
                // 5. Verificación de Error de unicidad (23000)
                if ($e->getCode() == '23000') { 
                    $error_found = false;

                    // 5a. Verificar duplicidad de USUARIO
                    $sql_check_user = "SELECT id_usuario FROM tbl_usuarios WHERE usuario = ? AND id_usuario != ?";
                    $stmt_check_user = $pdo->prepare($sql_check_user);
                    $stmt_check_user->execute([$usuario, $id]);
                    if ($stmt_check_user->rowCount() > 0) {
                        $mensaje_modal = "<p class='modal-error-message'>❌ Error: El nombre de usuario **{$usuario}** ya existe.</p>";
                        $error_found = true;
                    }
                    
                    // 5b. Verificar duplicidad de CORREO (Solo si el campo no está vacío)
                    if (!$error_found && !empty($correo)) {
                        $sql_check_email = "SELECT id_usuario FROM tbl_usuarios WHERE correo = ? AND id_usuario != ?";
                        $stmt_check_email = $pdo->prepare($sql_check_email);
                        $stmt_check_email->execute([$correo, $id]);
                        if ($stmt_check_email->rowCount() > 0) {
                            $mensaje_modal = "<p class='modal-error-message'>❌ Error: El correo electrónico **{$correo}** ya está registrado.</p>";
                            $error_found = true;
                        }
                    }

                    if (!$error_found) {
                        // Si es 23000 pero no fue por usuario/correo, dar un mensaje genérico.
                        $mensaje_modal = "<p class='modal-error-message'>❌ Error de base de datos desconocido (23000). Posible violación de otra restricción única.</p>";
                    }

                } else {
                    $mensaje_modal = "<p class='modal-error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
                }
            }
        }
    }

    // ----------------------------------------------------
    // LÓGICA DE PROCESAMIENTO: CARGAR DATOS PARA EDICIÓN (READ para UPDATE)
    // ----------------------------------------------------
    if (isset($_GET['accion']) && $_GET['accion'] == 'editar' && isset($_GET['id']) && !$modo_edicion) {
        $id_a_editar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        
        if ($id_a_editar) {
            try {
                // Se agregan CORREO y CELULAR al SELECT
                $sql_select = "SELECT id_usuario, usuario, nombre, apellido_p, apellido_m, correo, celular, id_rol, id_sede, id_area, activo FROM tbl_usuarios WHERE id_usuario = :id";
                $stmt_select = $pdo->prepare($sql_select);
                $stmt_select->bindParam(':id', $id_a_editar, PDO::PARAM_INT);
                $stmt_select->execute();
                
                if ($stmt_select->rowCount() == 1) {
                    $usuario_a_editar = $stmt_select->fetch(PDO::FETCH_ASSOC);
                    $modo_edicion = true; // Activa la visualización del modal
                } else {
                    $mensaje = "<p class='error-message'>❌ Usuario no encontrado.</p>";
                }
            } catch (\PDOException $e) {
                $mensaje = "<p class='error-message'>❌ Error al cargar datos para edición: " . $e->getMessage() . "</p>";
            }
        }
    }
    
    // ----------------------------------------------------
    // LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
    // ----------------------------------------------------
    if (isset($_GET['status'])) {
        if ($_GET['status'] == 'updated' && isset($_GET['user'])) {
             $nombre = htmlspecialchars(urldecode($_GET['user']));
             $mensaje = "<p class='exito-message'>✅ Usuario '{$nombre}' actualizado correctamente.</p>";
        }
    }
    
    try {
        $sql = "SELECT u.id_usuario, u.usuario, u.nombre, u.apellido_p, u.apellido_m, u.activo, r.rol, s.nombre_comercial AS sede, a.area
                FROM tbl_usuarios u
                LEFT JOIN tbl_roles r ON u.id_rol = r.id_rol
                LEFT JOIN tbl_sedes s ON u.id_sede = s.id_sede
                LEFT JOIN tbl_areas a ON u.id_area = a.id_area
                ORDER BY u.nombre ASC";
        $stmt = $pdo->query($sql);
        $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (\PDOException $e) {
         if (empty($mensaje)) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al cargar la lista de usuarios. " . $e->getMessage() . "</p>";
        }
    }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de Usuarios - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Adaptados de lista_areas.php */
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
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        /* Estilo para el error en el modal (más oscuro para contraste) */
        .modal-error-message { color: white; background-color: #c0392b; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 10px 0 20px 0; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        .action-link { text-decoration: none; font-size: 1.2em; display: block; text-align: center; }
        .action-edit { color: #a3750a; }
        .btn-crear { display: inline-block; background-color: #2ecc71; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; }
        .btn-crear:hover { background-color: #27ae60; }
        .btn-crear i { margin-right: 5px; }
        .status-icon { font-size: 1.5em; text-align: center; display: block; }
        .status-active { color: #2ecc71; }
        .status-inactive { color: #e74c3c; }
        
        /* Estilos del Modal */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
            background-color: rgba(0, 0, 0, 0.7); z-index: 1050; 
            display: flex; justify-content: center; align-items: center; 
        }
        .modal-content {
            background-color: white; padding: 30px; border-radius: 8px; 
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3); max-width: 650px; 
            width: 90%; position: relative; text-align: left;
            max-height: 90vh; overflow-y: auto;
        }
        .form-row { display: flex; gap: 20px; margin-bottom: 10px; }
        .form-group { flex: 1; }
        .form-edit input, .form-edit select { width: 100%; padding: 10px; margin-top: 5px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; }
        .form-edit label { display: block; margin-bottom: 5px; font-weight: bold; color: #34495e; }
        .modal-buttons { display: flex; justify-content: space-between; gap: 10px; margin-top: 20px; }
        .btn-guardar-modal, .btn-cancelar-modal { padding: 10px 15px; border-radius: 4px; text-decoration: none; flex-grow: 1; text-align: center; }
        .btn-guardar-modal { background-color: #b8860b; color: white; border: none; cursor: pointer; }
        .btn-cancelar-modal { background-color: #95a5a6; color: white; }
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
    
    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Listado de Usuarios</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-users"></i> Usuarios Registrados</h1>

        <a href="<?php echo htmlspecialchars($ruta_nuevo_usuario); ?>" class="btn-crear">
            <i class="fas fa-user-plus"></i> Nuevo Usuario
        </a>
        
        <?php if (count($usuarios) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Usuario</th>
                        <th>Nombre Completo</th>
                        <th>Rol</th>
                        <th>Sede</th>
                        <th>Área</th>
                        <th style="text-align: center;">Estado</th>
                        <th style="text-align: center;">Editar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usuarios as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['id_usuario']); ?></td>
                            <td><?php echo htmlspecialchars($user['usuario']); ?></td>
                            <td><?php echo htmlspecialchars($user['nombre'] . ' ' . $user['apellido_p'] . ' ' . $user['apellido_m']); ?></td>
                            <td><?php echo htmlspecialchars($user['rol'] ?: 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($user['sede'] ?: 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($user['area'] ?: 'N/A'); ?></td>
                            
                            <td style="text-align: center;">
                                <?php if ($user['activo'] == 1): ?>
                                    <span class="status-icon status-active" title="Activo"><i class="fas fa-check-circle"></i></span>
                                <?php else: ?>
                                    <span class="status-icon status-inactive" title="Inactivo"><i class="fas fa-times-circle"></i></span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align: center;">
                                <a href="lista_usuarios.php?accion=editar&id=<?php echo htmlspecialchars($user['id_usuario']); ?>" class="action-link action-edit" title="Editar Usuario">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay usuarios registrados.</p>
        <?php endif; ?>

    </div>
    
    <?php if ($modo_edicion): ?>
        <div class="modal-overlay">
            <div class="modal-content">
                <h2><i class="fas fa-user-edit"></i> Editar Usuario: <?php echo htmlspecialchars($usuario_a_editar['usuario']); ?></h2>
                
                <?php if (!empty($mensaje_modal)): ?>
                    <?php echo $mensaje_modal; ?>
                <?php endif; ?>

                <form method="POST" class="form-edit" action="lista_usuarios.php" autocomplete="off">
                    <input type="hidden" name="accion_edicion" value="guardar_edicion">
                    <input type="hidden" name="id_usuario" value="<?php echo htmlspecialchars($usuario_a_editar['id_usuario']); ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="usuario_edit">Usuario (ID de Acceso):</label>
                            <input type="text" id="usuario_edit" name="usuario_edit" value="<?php echo htmlspecialchars($usuario_a_editar['usuario']); ?>" required autofocus>
                        </div>
                        <div class="form-group">
                            <label for="nombre_edit">Nombre(s):</label>
                            <input type="text" id="nombre_edit" name="nombre_edit" value="<?php echo htmlspecialchars($usuario_a_editar['nombre']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="apellido_p_edit">Apellido Paterno:</label>
                            <input type="text" id="apellido_p_edit" name="apellido_p_edit" value="<?php echo htmlspecialchars($usuario_a_editar['apellido_p']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="apellido_m_edit">Apellido Materno:</label>
                            <input type="text" id="apellido_m_edit" name="apellido_m_edit" value="<?php echo htmlspecialchars($usuario_a_editar['apellido_m']); ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="correo_edit">Correo Electrónico:</label>
                            <input type="email" id="correo_edit" name="correo_edit" value="<?php echo htmlspecialchars($usuario_a_editar['correo']); ?>">
                        </div>
                        <div class="form-group">
                            <label for="celular_edit">Teléfono Celular:</label>
                            <input type="text" id="celular_edit" name="celular_edit" value="<?php echo htmlspecialchars($usuario_a_editar['celular']); ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="id_rol_edit">Rol de Usuario:</label>
                            <select id="id_rol_edit" name="id_rol_edit" required>
                                <option value="">-- Seleccione un Rol --</option>
                                <?php foreach ($roles as $rol): ?>
                                    <option value="<?php echo htmlspecialchars($rol['id_rol']); ?>" 
                                            <?php echo ($usuario_a_editar['id_rol'] == $rol['id_rol']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($rol['rol']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="id_sede_edit">Sede Asignada:</label>
                            <select id="id_sede_edit" name="id_sede_edit" required>
                                <option value="">-- Seleccione una Sede --</option>
                                <?php foreach ($sedes as $sede): ?>
                                    <option value="<?php echo htmlspecialchars($sede['id_sede']); ?>" 
                                            <?php echo ($usuario_a_editar['id_sede'] == $sede['id_sede']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($sede['nombre_comercial']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="id_area_edit">Área de Trabajo:</label>
                            <select id="id_area_edit" name="id_area_edit" required>
                                <option value="">-- Seleccione un Área --</option>
                                <?php foreach ($areas as $area): ?>
                                    <option value="<?php echo htmlspecialchars($area['id_area']); ?>" 
                                            <?php echo ($usuario_a_editar['id_area'] == $area['id_area']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($area['area']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                         <div class="form-group">
                            <label for="contrasena_nueva">Nueva Contraseña (Dejar vacío para no cambiar):</label>
                            <input type="password" id="contrasena_nueva" name="contrasena_nueva" placeholder="**********">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group" style="flex: none;">
                            <label for="activo_edit" style="display: inline-flex; align-items: center; margin-top: 5px;">
                                <input type="checkbox" id="activo_edit" name="activo_edit" value="1" 
                                    <?php echo ($usuario_a_editar['activo'] == 1) ? 'checked' : ''; ?> style="width: auto; margin-right: 8px;">
                                Usuario Activo
                            </label>
                        </div>
                    </div>

                    <div class="modal-buttons">
                        <button type="submit" class="btn-guardar-modal">
                            <i class="fas fa-save"></i> Guardar Cambios
                        </button>
                        
                        <a href="lista_usuarios.php" class="btn-cancelar-modal">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

</body>
</html>