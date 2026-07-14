<?php
    // =======================================================
    // 1. INTEGRACIÓN DE SEGURIDAD
    // ⚠️ ID TEMPORAL: Usamos 19 para este submódulo.
    $id_submodulo_actual = 19; 
    
    // Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
    require_once '../conexion_seguridad.php'; 
    // =======================================================

    // Nota: El script conexion_seguridad.php ya incluye la conexión $pdo.
    
    $nombre_archivo = "logo.jpg";  
    $ruta_imagen = "../../images/{$nombre_archivo}"; 
    $ruta_lista_alcances = "lista_alcances.php"; 
    $mensaje = ""; 
    
    // Variables de selección
    $id_usuario_seleccionado = isset($_POST['id_usuario']) ? (int)$_POST['id_usuario'] : (isset($_GET['usuario']) ? (int)$_GET['usuario'] : ''); 
    
    $alcances_existentes = []; // Almacenará los ID de Sedes que el usuario ya tiene asignados
    
    // ----------------------------------------------------
    // LÓGICA DE CARGA DE DATOS PARA SELECTS
    // ----------------------------------------------------
    try {
        // Cargar Usuarios
        $stmt_users = $pdo->query("SELECT id_usuario, nombre, apellido_p, usuario FROM tbl_usuarios WHERE activo = 1 ORDER BY apellido_p, nombre");
        $usuarios = $stmt_users->fetchAll(PDO::FETCH_ASSOC);

        // Cargar TODAS las Sedes (Alcances)
        // 🚨 CORRECCIÓN: Usamos 'nombre_comercial' y 'nombre_corto' en lugar de 'sede'.
        $stmt_sedes_all = $pdo->query("SELECT id_sede, nombre_comercial, nombre_corto FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial");
        $sedes_all = $stmt_sedes_all->fetchAll(PDO::FETCH_ASSOC);

    } catch (\PDOException $e) {
        $usuarios = $sedes_all = [];
        // ⚠️ El mensaje de error ahora se manejará aquí si falla la conexión o la consulta por otros motivos
        $mensaje = "<p class='error-message'>❌ Error al cargar datos de la base de datos: " . $e->getMessage() . "</p>";
    }

    // ----------------------------------------------------
    // LÓGICA DE PROCESAMIENTO
    // ----------------------------------------------------

    $is_save_post = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_alcances');
    
    // Si ya tenemos Usuario seleccionado, cargamos los alcances (sedes) actuales
    if ($id_usuario_seleccionado) {
        try {
            // La tabla de alcances es tbl_alcances con columnas id_usuario y id_sede
            $sql_current = "SELECT id_sede FROM tbl_alcances WHERE id_usuario = ?";
            $stmt_current = $pdo->prepare($sql_current);
            $stmt_current->execute([$id_usuario_seleccionado]);
            $alcances_existentes = array_column($stmt_current->fetchAll(PDO::FETCH_ASSOC), 'id_sede');
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error al cargar alcances actuales: " . $e->getMessage() . "</p>";
        }
    }


    if ($is_save_post) {
        $alcances_marcados = isset($_POST['alcances']) ? $_POST['alcances'] : []; 
        $alcances_marcados = array_map('intval', $alcances_marcados);
        
        $alcances_a_insertar = array_diff($alcances_marcados, $alcances_existentes);
        $alcances_a_eliminar = array_diff($alcances_existentes, $alcances_marcados);

        $pdo->beginTransaction();
        $success = true;

        try {
            // 1. ELIMINAR alcances (sedes) que fueron desmarcados
            if (!empty($alcances_a_eliminar)) {
                $placeholders = str_repeat('?,', count($alcances_a_eliminar) - 1) . '?';
                $sql_delete = "DELETE FROM tbl_alcances WHERE id_usuario = ? AND id_sede IN ($placeholders)";
                $params = array_merge([$id_usuario_seleccionado], $alcances_a_eliminar);
                $stmt_delete = $pdo->prepare($sql_delete);
                if (!$stmt_delete->execute($params)) {
                     $success = false;
                }
            }
            
            // 2. INSERTAR alcances (sedes) que fueron marcados (y no existían)
            if (!empty($alcances_a_insertar)) {
                $sql_insert = "INSERT INTO tbl_alcances (id_usuario, id_sede) VALUES (?, ?)";
                $stmt_insert = $pdo->prepare($sql_insert);
                
                foreach ($alcances_a_insertar as $id_sede) {
                    if (!$stmt_insert->execute([$id_usuario_seleccionado, $id_sede])) {
                        $success = false;
                        break;
                    }
                }
            }

            if ($success) {
                $pdo->commit();
                $mensaje = "<p class='exito-message'>✅ Alcances (Sedes) actualizados con éxito.</p>";
                $alcances_existentes = $alcances_marcados; 
            } else {
                $pdo->rollBack();
                $mensaje = "<p class='error-message'>❌ Error al guardar los cambios de alcances. Revise el log.</p>";
            }

        } catch (\PDOException $e) {
            $pdo->rollBack();
            $mensaje = "<p class='error-message'>❌ Error de base de datos durante la actualización: " . $e->getMessage() . "</p>";
        }
    }
    
    // Obtener nombre del usuario para el encabezado
    $usuario_nombre = '';
    foreach ($usuarios as $u) {
        if ($u['id_usuario'] == $id_usuario_seleccionado) {
            $usuario_nombre = $u['nombre'] . ' ' . $u['apellido_p'];
            break;
        }
    }

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Asignar Alcances - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos de Tu Plantilla Original (CSS) */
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
        .form-area select { 
             width: 100%; 
             padding: 12px; 
             margin-bottom: 15px; 
             border: 1px solid #ccc; 
             border-radius: 4px; 
             box-sizing: border-box; 
             font-size: 1em;
        }

        /* Contenedor de Checkboxes */
        .checkbox-container {
            border: 1px solid #ccc;
            padding: 15px;
            border-radius: 4px;
            max-height: 250px;
            overflow-y: auto;
            background-color: #fafafa;
            margin-bottom: 20px;
        }
        .checkbox-item {
            display: flex;
            align-items: center;
            padding: 5px 0;
            border-bottom: 1px dotted #eee;
        }
        .checkbox-item:last-child {
            border-bottom: none;
        }
        .checkbox-item input[type="checkbox"] {
            margin-right: 10px;
            min-width: 20px;
            min-height: 20px;
        }
        .checkbox-item label {
            margin: 0;
            font-weight: normal;
            cursor: pointer;
            flex-grow: 1;
        }

        /* Estilo del botón de Guardar (Mostaza Oscuro) */
        .btn-submit { 
            background-color: #b8860b; 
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
            background-color: #a3750a;
        }
        
        /* Estilo para el botón de Seleccionar (Azul, para distinguirlo del guardar) */
        .btn-select {
            background-color: #3498db;
            color: white;
            padding: 10px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            width: 100%;
            margin-top: 10px;
        }
        .btn-select:hover {
            background-color: #2980b9;
        }


        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #3498db; text-decoration: none; font-weight: bold; }
        .btn-lista i { margin-right: 5px; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/alcances.php" class="welcome-text"> <i class="fas fa-arrow-left"></i> Regresar
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Asignar Alcances (Sedes) por Usuario</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        
        <form method="GET" class="form-area"> 
            <label for="id_usuario">Seleccionar Usuario:</label>
            <select id="id_usuario" name="usuario" required>
                <option value="">-- Seleccione un usuario --</option>
                <?php foreach ($usuarios as $usuario): ?>
                    <option 
                        value="<?php echo $usuario['id_usuario']; ?>" 
                        <?php echo ($id_usuario_seleccionado == $usuario['id_usuario']) ? 'selected' : ''; ?>
                    >
                        <?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellido_p'] . ' (' . $usuario['usuario'] . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <button type="submit" class="btn-select">
                <i class="fas fa-search"></i> Buscar Alcances (Sedes)
            </button>
        </form>
        
        <hr style="margin: 30px 0;">

        <?php if ($id_usuario_seleccionado): ?>

            <h5 style="text-align: center; color: #2c3e50;">
                Asignar Sedes (Alcances) a: **<?php echo htmlspecialchars($usuario_nombre); ?>**
            </h5>
            
            <form method="POST" class="form-area">
                <input type="hidden" name="action" value="save_alcances">
                <input type="hidden" name="id_usuario" value="<?php echo $id_usuario_seleccionado; ?>">
                
                <label>Seleccionar Sedes (Alcances):</label>
                <div class="checkbox-container">
                    <?php 
                        $has_sedes = !empty($sedes_all);
                        foreach ($sedes_all as $sede): 
                            // Comprobar si el id_sede ya está en el array de alcances_existentes
                            $checked = in_array($sede['id_sede'], $alcances_existentes) ? 'checked' : '';
                    ?>
                        <div class="checkbox-item">
                            <input 
                                type="checkbox" 
                                id="sede_<?php echo $sede['id_sede']; ?>" 
                                name="alcances[]" 
                                value="<?php echo $sede['id_sede']; ?>"
                                <?php echo $checked; ?>
                            >
                            <label for="sede_<?php echo $sede['id_sede']; ?>">
                                <?php echo htmlspecialchars($sede['nombre_comercial'] . ' (' . $sede['nombre_corto'] . ')'); ?>
                            </label>
                        </div>
                    <?php 
                        endforeach; 

                        if (!$has_sedes):
                    ?>
                        <p style="text-align: center; color: #95a5a6;">No hay sedes activas para asignar.</p>
                    <?php endif; ?>

                </div>
                
                <?php if ($has_sedes): ?>
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-save"></i> Guardar Cambios de Alcances
                    </button>
                <?php endif; ?>
            </form>
        <?php endif; ?>
        
        <a href="<?php echo htmlspecialchars($ruta_lista_alcances); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Alcances
        </a>
    </div>

</body>
</html>