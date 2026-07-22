<?php
    // =======================================================
    // 1. INTEGRACIÓN DE SEGURIDAD
    $id_submodulo_actual = 8; 
    require_once '../conexion_seguridad.php'; 
    // =======================================================

    $nombre_archivo = "logo.jpg";  
    $ruta_imagen = "../../images/{$nombre_archivo}";
    $ruta_asignar_permiso = "asignar_permiso.php"; 

    // Variables de estado y datos
    $permisos = [];
    $mensaje = "";
    $filtro_aplicado = false;
    $id_usuario_seleccionado = 0; // Variable para el ID del usuario seleccionado
    $usuarios = []; // Lista para la lista desplegable

    // ----------------------------------------------------
    // LÓGICA DE PROCESAMIENTO: REVOCAR PERMISO (DELETE)
    // ----------------------------------------------------
    if (isset($_GET['accion']) && $_GET['accion'] == 'eliminar' && isset($_GET['id'])) {
        $id_a_eliminar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        
        if ($id_a_eliminar) {
            try {
                // Borra la fila de la tabla de permisos
                $sql_delete = "DELETE FROM tbl_usuario_permisos WHERE id_usuario_permiso = ?";
                $stmt_delete = $pdo->prepare($sql_delete);
                
                if ($stmt_delete->execute([$id_a_eliminar])) {
                    // Redirigir para limpiar el parámetro GET y mostrar mensaje de éxito
                    header("Location: lista_permisos.php?status=deleted");
                    exit();
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al revocar el permiso.</p>";
                }
            } catch (\PDOException $e) {
                $mensaje = "<p class='error-message'>❌ Error de base de datos al eliminar: " . $e->getMessage() . "</p>";
            }
        } else {
            $mensaje = "<p class='error-message'>❌ ID de permiso inválido para eliminación.</p>";
        }
    }


    // ----------------------------------------------------
    // LÓGICA DE MENSAJES DE ESTADO
    // ----------------------------------------------------
    if (isset($_GET['status'])) {
        if ($_GET['status'] == 'deleted') {
             $mensaje = "<p class='exito-message'>✅ Permiso revocado correctamente.</p>";
        }
    }
    
    // ----------------------------------------------------
    // CONSULTA PARA LISTA DESPLEGABLE DE USUARIOS
    // ----------------------------------------------------
    try {
        // Se incluyen nombre, apellido_p, apellido_m y usuario
        $sql_usuarios = "SELECT id_usuario, nombre, apellido_p, apellido_m, usuario FROM tbl_usuarios WHERE activo = 1 ORDER BY apellido_p ASC";
        $stmt_usuarios = $pdo->query($sql_usuarios);
        $usuarios = $stmt_usuarios->fetchAll(PDO::FETCH_ASSOC);
    } catch (\PDOException $e) {
        $mensaje .= "<p class='error-message'>❌ Error al cargar usuarios para el filtro: " . $e->getMessage() . "</p>";
    }

    // ----------------------------------------------------
    // LÓGICA DE LECTURA (READ): OBTENER PERMISOS FILTRADOS
    // ----------------------------------------------------
    
    // Verificar si se seleccionó un usuario
    if (isset($_GET['id_usuario']) && filter_input(INPUT_GET, 'id_usuario', FILTER_VALIDATE_INT) > 0) {
        $id_usuario_seleccionado = filter_input(INPUT_GET, 'id_usuario', FILTER_VALIDATE_INT);
        $filtro_aplicado = true;
        
        try {
            $sql = "
                SELECT
                    tup.id_usuario_permiso,
                    u.nombre,
                    u.apellido_p,
                    u.apellido_m,
                    u.usuario,
                    m.modulo,
                    s.submodulo
                FROM
                    tbl_usuario_permisos tup
                JOIN
                    tbl_usuarios u ON tup.id_usuario = u.id_usuario
                JOIN
                    tbl_modulos m ON tup.id_modulo = m.id_modulo
                JOIN
                    tbl_submodulos s ON tup.id_submodulo = s.id_submodulo
                WHERE
                    u.id_usuario = :id_usuario_seleccionado 
                ORDER BY
                    m.modulo, s.submodulo;
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':id_usuario_seleccionado', $id_usuario_seleccionado, PDO::PARAM_INT);
            $stmt->execute();
            $permisos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (\PDOException $e) {
            if (empty($mensaje)) {
                $mensaje = "<p class='error-message'>❌ Error de base de datos al buscar permisos: " . $e->getMessage() . "</p>";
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
    <title>Listado de Permisos - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Base */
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
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        
        /* Estilos para la Tabla */
        .table-wrapper { max-width: 1100px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        
        /* Estilos para las Acciones */
        .action-link { text-decoration: none; font-size: 1.2em; display: block; text-align: center; }
        .action-delete { color: #e74c3c; } 
        .action-delete:hover { color: #c0392b; }

        .btn-crear { display: inline-block; background-color: #2ecc71; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; }
        .btn-crear:hover { background-color: #27ae60; }
        .btn-crear i { margin-right: 5px; }

        /* Estilos del Filtro DESPLEGABLE */
        .filter-form { display: flex; gap: 10px; margin-bottom: 20px; align-items: center; justify-content: flex-start; }
        .filter-form select { flex-grow: 1; padding: 10px; border: 1px solid #ccc; border-radius: 4px; min-width: 250px; }
        .filter-form button { background-color: #046240; color: white; padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; transition: background-color 0.2s; }
        .filter-form button:hover { background-color: #034C32; }
        
        /* Responsive */
        @media (max-width: 600px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; }
            .filter-form { flex-direction: column; align-items: stretch; }
        }
    </style>
    
    <script>
        // Función para confirmar la revocación del permiso
        function confirmarEliminacion() {
            return confirm('¿Estás seguro de que deseas revocar este permiso? Esta acción no se puede deshacer.');
        }
    </script>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/permisos.php" class="welcome-text">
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
            <h4>Administración de Permisos</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-user-lock"></i> Permisos Asignados</h1>

        <a href="<?php echo htmlspecialchars($ruta_asignar_permiso); ?>" class="btn-crear">
            <i class="fas fa-users-cog"></i> Asignar Nuevos Permisos
        </a>
        
        <hr style="border: 0; border-top: 1px solid #e0e0e0; margin: 20px 0;">
        
        <form method="GET" class="filter-form">
            <label for="id_usuario" style="margin:0; font-weight: bold; color: #34495e;">Seleccionar Usuario:</label>
            <select id="id_usuario" name="id_usuario" required>
                <option value="0">-- Selecciona un Usuario para filtrar --</option>
                <?php foreach ($usuarios as $user): ?>
                    <option value="<?php echo htmlspecialchars($user['id_usuario']); ?>"
                        <?php echo ($id_usuario_seleccionado == $user['id_usuario']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($user['nombre'] . ' ' . $user['apellido_p'] . ' ' . $user['apellido_m'] . ' (' . $user['usuario'] . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit"><i class="fas fa-filter"></i> Filtrar</button>
            
            </form>
        
        <hr style="border: 0; border-top: 1px solid #e0e0e0; margin: 20px 0;">


        <?php if (!$filtro_aplicado): ?>
            <p style="text-align: center; margin-top: 30px; color: #34495e; font-weight: bold;">
                Selecciona un usuario de la lista desplegable para ver todos sus permisos.
            </p>
        <?php elseif (count($permisos) > 0): 
            // Obtener el nombre del usuario seleccionado para el mensaje
            $nombre_completo = '';
            foreach ($usuarios as $user) {
                if ($user['id_usuario'] == $id_usuario_seleccionado) {
                    $nombre_completo = $user['nombre'] . ' ' . $user['apellido_p'] . ' ' . $user['apellido_m'] . ' (' . $user['usuario'] . ')';
                    break;
                }
            }
        ?>
            <p style="margin-bottom: 15px; color: #34495e;">
                Mostrando **<?php echo count($permisos); ?>** permisos para el usuario: **<?php echo htmlspecialchars($nombre_completo); ?>**
            </p>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID Permiso</th>
                        <th>Usuario (Nombre)</th>
                        <th>Módulo</th>
                        <th>Submódulo (Permiso)</th>
                        <th style="text-align: center;">Revocar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($permisos as $permiso): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($permiso['id_usuario_permiso']); ?></td>
                            <td><?php 
                                // Nombre completo para la tabla (Apellido M se incluyó en la consulta principal)
                                $nombre_tabla = $permiso['nombre'] . ' ' . $permiso['apellido_p'];
                                if (!empty($permiso['apellido_m'])) {
                                    $nombre_tabla .= ' ' . $permiso['apellido_m'];
                                }
                                $nombre_tabla .= ' (' . $permiso['usuario'] . ')';
                                echo htmlspecialchars($nombre_tabla);
                            ?></td>
                            <td><?php echo htmlspecialchars($permiso['modulo']); ?></td>
                            <td><?php echo htmlspecialchars($permiso['submodulo']); ?></td>
                            
                            <td style="text-align: center;">
                                <a 
                                    href="lista_permisos.php?accion=eliminar&id=<?php echo htmlspecialchars($permiso['id_usuario_permiso']); ?>" 
                                    class="action-link action-delete" 
                                    title="Revocar Permiso"
                                    onclick="return confirmarEliminacion();"
                                >
                                    <i class="fas fa-trash-alt"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #e74c3c; font-weight: bold;">
                <i class="fas fa-exclamation-triangle"></i> El usuario seleccionado no tiene permisos asignados.
            </p>
        <?php endif; ?>

    </div>

</body>
</html>