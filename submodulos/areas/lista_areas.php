<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL: Usamos 0.
$id_submodulo_actual = 2;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_nueva_area = "nueva_area.php";

// Variables de estado y datos
$areas = [];
$mensaje = "";
$modo_edicion = false;
// Se elimina 'id_sede'
$area_a_editar = ['id_area' => '', 'area' => '', 'nombre_corto' => '', 'activo' => 0];

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: EDITAR (UPDATE - Guardar Cambios)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_edicion']) && $_POST['accion_edicion'] == 'guardar_edicion') {
    $id = filter_input(INPUT_POST, 'id_area', FILTER_VALIDATE_INT);
    $nombre_area = trim(filter_input(INPUT_POST, 'nombre_area_edit', FILTER_SANITIZE_STRING));
    $nombre_corto = trim(filter_input(INPUT_POST, 'nombre_corto_edit', FILTER_SANITIZE_STRING));
    $activo = isset($_POST['activo_edit']) ? 1 : 0;
    
    // Se elimina la validación de la sede de la condición
    if ($id && !empty($nombre_area)) {
        try {
            // ===================================================
            // INICIO DE LA VERIFICACIÓN DE DUPLICIDAD (Solo por nombre de área)
            // ===================================================
            // Se cambia tbl_area a tbl_areas y se elimina la condición y el parámetro de id_sede
            $check_sql = "SELECT COUNT(*) FROM tbl_areas WHERE area = ? AND id_area != ?";
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->execute([$nombre_area, $id]);
            
            if ($check_stmt->fetchColumn() > 0) {
                // Error: El área ya existe
                $mensaje = "<p class='error-message'>❌ Error: El área **{$nombre_area}** ya existe.</p>";
                
            } else {
                // ===================================================
                // FIN DE LA VERIFICACIÓN DE DUPLICIDAD - Procede el UPDATE
                // ===================================================
                // Se cambia tbl_area a tbl_areas y se elimina la columna id_sede
                $sql_update = "UPDATE tbl_areas SET area = ?, nombre_corto = ?, activo = ? WHERE id_area = ?";
                $stmt_update = $pdo->prepare($sql_update);
                
                // Se elimina el parámetro id_sede_update
                if ($stmt_update->execute([$nombre_area, $nombre_corto, $activo, $id])) {
                    header("Location: lista_areas.php?status=updated&area=" . urlencode($nombre_area));
                    exit();
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al actualizar el área.</p>";
                }
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
        }
    } else {
        // Se ajusta el mensaje de error por la sede eliminada
        $mensaje = "<p class='error-message'>❌ ID o nombre de área inválido/faltante para edición.</p>";
    }
}


// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CARGAR DATOS PARA EDICIÓN
// ----------------------------------------------------
if (isset($_GET['accion']) && $_GET['accion'] == 'editar' && isset($_GET['id'])) {
    $id_a_editar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    
    if ($id_a_editar) {
        try {
            // Se cambia tbl_area a tbl_areas y se elimina id_sede de la selección
            $sql_select = "SELECT id_area, area, nombre_corto, activo FROM tbl_areas WHERE id_area = :id";
            $stmt_select = $pdo->prepare($sql_select);
            $stmt_select->bindParam(':id', $id_a_editar, PDO::PARAM_INT);
            $stmt_select->execute();
            
            if ($stmt_select->rowCount() == 1) {
                $area_a_editar = $stmt_select->fetch(PDO::FETCH_ASSOC);
                $modo_edicion = true;
            } else {
                $mensaje = "<p class='error-message'>❌ Área no encontrada.</p>";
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
    if ($_GET['status'] == 'updated' && isset($_GET['area'])) {
           $nombre = htmlspecialchars(urldecode($_GET['area']));
           $mensaje = "<p class='exito-message'>✅ Área '{$nombre}' actualizada correctamente.</p>";
    }
}

try {
    // Consulta PRINCIPAL SIMPLIFICADA (sin JOIN a tbl_sedes)
    // Se ha limpiado la consulta de cualquier espacio de no separación
    $sql = "
        SELECT 
            id_area, 
            area, 
            nombre_corto, 
            activo
        FROM 
            tbl_areas
        ORDER BY 
            area ASC
    ";
    $stmt = $pdo->query($sql);
    $areas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de áreas. " . $e->getMessage() . "</p>";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de Áreas - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Omitidos por brevedad */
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
        @media (max-width: 600px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; }
            .data-table th:nth-child(4), .data-table td:nth-child(4), .data-table th:nth-child(5), .data-table td:nth-child(5) { text-align: center; width: 5%; }
        }
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
            z-index: 1050;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .modal-content {
            background-color: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
            max-width: 450px;
            width: 90%;
            position: relative;
            text-align: left;
        }
        
        .modal-content h2 {
            color: #34495e;
            margin-top: 0;
            border-bottom: 2px solid #ecf0f1;
            padding-bottom: 10px;
        }

        .form-edit label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-edit input[type="text"], .form-edit select { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        
        .form-edit .checkbox-group { display: flex; align-items: center; margin-bottom: 25px; }
        .form-edit .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }

        .modal-buttons {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-top: 20px;
        }

        .btn-guardar-modal, .btn-cancelar-modal {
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
        }
        
        .btn-guardar-modal {
            background-color: #a3750a;
            color: white;
        }
        .btn-guardar-modal:hover { background-color: #8c6407; }

        .btn-cancelar-modal {
            background-color: #95a5a6;
            color: white;
            text-decoration: none;
            line-height: normal;
        }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }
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
    
    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Listado de Áreas</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-list"></i> Áreas Registradas</h1>

        <a href="<?php echo htmlspecialchars($ruta_nueva_area); ?>" class="btn-crear">
            <i class="fas fa-plus"></i> Nueva Área
        </a>
        
        <?php if (count($areas) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre del Área</th>
                        <th>Nombre Corto</th>
                        <th style="text-align: center;">Estado</th>
                        <th style="text-align: center;">Editar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($areas as $area): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($area['id_area']); ?></td>
                            
                            <td><?php echo htmlspecialchars($area['area']); ?></td>
                            <td><?php echo htmlspecialchars($area['nombre_corto'] ?: 'N/A'); ?></td>
                            
                            <td style="text-align: center;">
                                <?php if ($area['activo'] == 1): ?>
                                    <span class="status-icon status-active" title="Activo"><i class="fas fa-check-circle"></i></span>
                                <?php else: ?>
                                    <span class="status-icon status-inactive" title="Inactivo"><i class="fas fa-times-circle"></i></span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align: center;">
                                <a href="lista_areas.php?accion=editar&id=<?php echo htmlspecialchars($area['id_area']); ?>" class="action-link action-edit" title="Editar Área">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay áreas registradas. ¡Crea una nueva para empezar!</p>
        <?php endif; ?>

    </div>
    
    <?php if ($modo_edicion): ?>
        <div class="modal-overlay">
            <div class="modal-content">
                <h2><i class="fas fa-edit"></i> Editar Área: ID <?php echo htmlspecialchars($area_a_editar['id_area']); ?></h2>
                
                <form method="POST" class="form-edit" action="lista_areas.php">
                    <input type="hidden" name="accion_edicion" value="guardar_edicion">
                    <input type="hidden" name="id_area" value="<?php echo htmlspecialchars($area_a_editar['id_area']); ?>">

                    <label for="nombre_area_edit">Nombre del Área:</label>
                    <input type="text" id="nombre_area_edit" name="nombre_area_edit"
                                       value="<?php echo htmlspecialchars($area_a_editar['area']); ?>" required autofocus>
                    
                    <label for="nombre_corto_edit">Nombre Corto (Máx. 10 chars):</label>
                    <input type="text" id="nombre_corto_edit" name="nombre_corto_edit"
                                       value="<?php echo htmlspecialchars($area_a_editar['nombre_corto']); ?>" maxlength="10">

                    <div class="checkbox-group">
                        <input type="checkbox" id="activo_edit" name="activo_edit" value="1"
                                       <?php echo ($area_a_editar['activo'] == 1) ? 'checked' : ''; ?>>
                        <label for="activo_edit">Activo (Visible en el sistema)</label>
                    </div>
                    
                    <div class="modal-buttons">
                        <button type="submit" class="btn-guardar-modal">
                            <i class="fas fa-save"></i> Guardar Cambios
                        </button>
                        
                        <a href="lista_areas.php" class="btn-cancelar-modal">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

</body>
</html>