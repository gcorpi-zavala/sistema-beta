<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL para Artículos (Inventarios).
$id_submodulo_actual = 21; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$pagina_actual = "articulos.php"; 

// Variables de estado y datos
$articulos = [];
$mensaje = "";
$modo_edicion = false;
$modo_nuevo = false;
$articulo_a_editar = ['id_almarticulo' => '', 'nombre' => '', 'activo' => 0];

// Inicializar variables para el formulario de nuevo artículo
$nombre_articulo_nuevo = '';
$mensaje_modal = ""; // 💡 Variable para errores DENTRO del modal

// =======================================================
// 2. LÓGICA DE PROCESAMIENTO
// =======================================================

// --- 2.1 Procesamiento de "Inactivar/Activar" (Toggle Status) ---
if (isset($_GET['accion']) && $_GET['accion'] == 'toggle' && isset($_GET['id'])) {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if ($id) {
        try {
            // 1. Obtener el estado actual
            $sql_select = "SELECT nombre, activo FROM tbl_almarticulos WHERE id_almarticulo = ?";
            $stmt_select = $pdo->prepare($sql_select);
            $stmt_select->execute([$id]);
            $articulo_actual = $stmt_select->fetch(PDO::FETCH_ASSOC);

            if ($articulo_actual) {
                $nuevo_estado = ($articulo_actual['activo'] == 1) ? 0 : 1;
                $accion_desc = ($nuevo_estado == 1) ? 'activado' : 'inactivado';
                
                // 2. Actualizar el estado
                $sql_update = "UPDATE tbl_almarticulos SET activo = ? WHERE id_almarticulo = ?";
                $stmt_update = $pdo->prepare($sql_update);
                
                if ($stmt_update->execute([$nuevo_estado, $id])) {
                    header("Location: {$pagina_actual}?status=toggle_success&item=" . urlencode($articulo_actual['nombre']) . "&accion=" . $accion_desc);
                    exit();
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al cambiar el estado del artículo.</p>";
                }
            } else {
                 $mensaje = "<p class='error-message'>❌ Artículo no encontrado.</p>";
            }

        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al cambiar estado: " . $e->getMessage() . "</p>";
        }
    }
}


// --- 2.2 Procesamiento de "Guardar Edición" (UPDATE) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_edicion']) && $_POST['accion_edicion'] == 'guardar_edicion') {
    $id = filter_input(INPUT_POST, 'id_almarticulo', FILTER_VALIDATE_INT);
    $nombre = trim(filter_input(INPUT_POST, 'nombre_articulo_edit', FILTER_SANITIZE_STRING));
    $activo = isset($_POST['activo_edit']) ? 1 : 0;
    
    if ($id && !empty($nombre)) {
        try {
            // Verificar duplicidad (excepto para el artículo actual)
            $check_sql = "SELECT COUNT(*) FROM tbl_almarticulos WHERE nombre = ? AND id_almarticulo != ?";
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->execute([$nombre, $id]);
            
            if ($check_stmt->fetchColumn() > 0) {
                $mensaje = "<p class='error-message'>❌ Error: El artículo **{$nombre}** ya existe.</p>";
                // Forzar el modal de edición a reabrirse con los datos ingresados
                $modo_edicion = true;
                $articulo_a_editar = ['id_almarticulo' => $id, 'nombre' => $nombre, 'activo' => $activo];
            } else {
                // Proceder con el UPDATE
                $sql_update = "UPDATE tbl_almarticulos SET nombre = ?, activo = ? WHERE id_almarticulo = ?";
                $stmt_update = $pdo->prepare($sql_update);
                
                if ($stmt_update->execute([$nombre, $activo, $id])) {
                    header("Location: {$pagina_actual}?status=updated&item=" . urlencode($nombre));
                    exit();
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al actualizar el artículo.</p>";
                }
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al editar: " . $e->getMessage() . "</p>";
        }
    } else {
        $mensaje = "<p class='error-message'>❌ ID o nombre de artículo inválido/faltante para edición.</p>";
    }
}


// --- 2.3 Procesamiento de "Crear Nuevo Artículo" (INSERT) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_nuevo']) && $_POST['accion_nuevo'] == 'crear_nuevo') {
    $nombre_articulo_post = trim(filter_input(INPUT_POST, 'nombre_articulo_nuevo', FILTER_SANITIZE_STRING));
    $activo = isset($_POST['activo_nuevo']) ? 1 : 0; // El checkbox por defecto está en 1 (activo)

    // Restaurar valor en caso de error de validación
    $nombre_articulo_nuevo = $nombre_articulo_post;
    
    if (empty($nombre_articulo_post)) {
        // ⚠️ CORRECCIÓN 1: Capturar mensaje de error sin redireccionar.
        $mensaje_modal = "<p class='error-message'>❌ El nombre del artículo no puede estar vacío.</p>";
        $modo_nuevo = true; // Mantener el modal abierto
    } else {
        try {
            // Verificar si el Artículo ya existe
            $check_sql = "SELECT COUNT(*) FROM tbl_almarticulos WHERE nombre = ?";
            $check_stmt = $pdo->prepare($check_sql);
            $check_stmt->execute([$nombre_articulo_post]);

            if ($check_stmt->fetchColumn() > 0) {
                // ⚠️ CORRECCIÓN 1: Capturar mensaje de error sin redireccionar.
                $mensaje_modal = "<p class='error-message'>❌ El artículo **{$nombre_articulo_post}** ya existe.</p>";
                $modo_nuevo = true; // Mantener el modal abierto
            } else {
                // Insertar nuevo artículo
                $sql_insert = "INSERT INTO tbl_almarticulos (nombre, activo) VALUES (?, ?)";
                $stmt_insert = $pdo->prepare($sql_insert);

                if ($stmt_insert->execute([$nombre_articulo_post, $activo])) {
                    // Si es éxito, SÍ debe redireccionar 
                    header("Location: {$pagina_actual}?status=created&item=" . urlencode($nombre_articulo_post));
                    exit();
                } else {
                    // ⚠️ CORRECCIÓN 1: Capturar mensaje de error sin redireccionar.
                    $mensaje_modal = "<p class='error-message'>❌ Error al crear el artículo. Inténtalo de nuevo.</p>";
                    $modo_nuevo = true; // Mantener el modal abierto
                }
            }
        } catch (\PDOException $e) {
            // ⚠️ CORRECCIÓN 1: Capturar mensaje de error sin redireccionar.
            $mensaje_modal = "<p class='error-message'>❌ Error de base de datos al crear: " . $e->getMessage() . "</p>";
            $modo_nuevo = true; // Mantener el modal abierto
        }
    }
}


// --- 2.4 Cargar Datos para Edición (Activa Modal) ---
if (isset($_GET['accion']) && $_GET['accion'] == 'editar' && isset($_GET['id'])) {
    $id_a_editar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    
    if ($id_a_editar) {
        try {
            $sql_select = "SELECT id_almarticulo, nombre, activo FROM tbl_almarticulos WHERE id_almarticulo = :id";
            $stmt_select = $pdo->prepare($sql_select);
            $stmt_select->bindParam(':id', $id_a_editar, PDO::PARAM_INT);
            $stmt_select->execute();
            
            if ($stmt_select->rowCount() == 1) {
                $articulo_a_editar = $stmt_select->fetch(PDO::FETCH_ASSOC);
                $modo_edicion = true;
            } else {
                $mensaje = "<p class='error-message'>❌ Artículo no encontrado para edición.</p>";
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error al cargar datos para edición: " . $e->getMessage() . "</p>";
        }
    }
}

// --- 2.5 Cargar Datos para Nuevo (Activa Modal - Botón "Nuevo Artículo") ---
if (isset($_GET['accion']) && $_GET['accion'] == 'nuevo') {
    $modo_nuevo = true;
}


// --- 2.6 Mostrar Mensajes de Éxito/Fallo por Redirección ---
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'updated' && isset($_GET['item'])) {
            $nombre = htmlspecialchars(urldecode($_GET['item']));
            $mensaje = "<p class='exito-message'>✅ Artículo '{$nombre}' actualizado correctamente.</p>";
    } elseif ($_GET['status'] == 'created' && isset($_GET['item'])) {
            $nombre = htmlspecialchars(urldecode($_GET['item']));
            $mensaje = "<p class='exito-message'>✅ Artículo **{$nombre}** creado con éxito.</p>";
    } elseif ($_GET['status'] == 'toggle_success' && isset($_GET['item']) && isset($_GET['accion'])) {
            $nombre = htmlspecialchars(urldecode($_GET['item']));
            $accion = htmlspecialchars(urldecode($_GET['accion']));
            $mensaje = "<p class='exito-message'>✅ Artículo '{$nombre}' ha sido **{$accion}** correctamente.</p>";
    }
}


// --- 2.7 Consulta Principal (READ) ---
try {
    $sql = "
        SELECT 
            id_almarticulo, 
            nombre, 
            activo 
        FROM 
            tbl_almarticulos
        ORDER BY 
            nombre ASC
    ";
    $stmt = $pdo->query($sql);
    $articulos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de artículos. " . $e->getMessage() . "</p>";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Gestión de Artículos de Almacén - Grupo Corpi de México</title>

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
        
        /* Estilos Tabla */
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        
        /* Botones de acción de la tabla */
        .action-link { text-decoration: none; font-size: 1.2em; display: block; text-align: center; }
        .action-edit { color: #046240; } /* Color para editar */
        .action-toggle { color: #e74c3c; } /* Color para inactivar */
        .action-toggle.active { color: #2ecc71; } /* Color para activar */
        
        /* Botón Crear/Nuevo */
        .btn-crear { display: inline-block; background-color: #2ecc71; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; border: none; cursor: pointer; }
        .btn-crear:hover { background-color: #27ae60; }
        .btn-crear i { margin-right: 5px; }
        
        /* Iconos de Estado */
        .status-icon { font-size: 1.5em; text-align: center; display: block; }
        .status-active { color: #2ecc71; }
        .status-inactive { color: #e74c3c; }
        
        /* Estilos Modal (Ventana Flotante) */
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

        .form-modal label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-modal input[type="text"] { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        
        .form-modal .checkbox-group { display: flex; align-items: center; margin-bottom: 25px; }
        .form-modal .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }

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
            background-color: #046240; /* Marrón/Dorado para guardar */
            color: white;
        }
        .btn-guardar-modal:hover { background-color: #034C32; }

        .btn-cancelar-modal {
            background-color: #95a5a6;
            color: white;
            text-decoration: none;
            line-height: normal;
        }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }

        /* Media Queries */
        @media (max-width: 600px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; }
        }
    </style>
    <script>
        function openNewModal() {
            window.location.href = 'articulos.php?accion=nuevo';
        }
        function closeNewModal() {
            // Elimina el parámetro 'accion=nuevo' de la URL sin recargar
            const url = new URL(window.location.href);
            url.searchParams.delete('accion');
            // Eliminar también el status si existe (para quitar mensajes de error del form)
            url.searchParams.delete('status');
            window.history.pushState({}, '', url.toString());
            document.getElementById('modal-nuevo').style.display = 'none';
        }
        function closeEditModal() {
             // Redirecciona a la misma página sin los parámetros de edición para cerrar el modal
             window.location.href = 'articulos.php';
        }
        // Función para manejar el modal en carga de página si es forzado por PHP
        window.onload = function() {
            // Si el modo_nuevo está activo (ej: por error de validación), asegurar que se muestre
            <?php if ($modo_nuevo): ?>
                document.getElementById('modal-nuevo').style.display = 'flex';
            <?php endif; ?>
            // Si el modo_edicion está activo, asegurar que se muestre
            <?php if ($modo_edicion): ?>
                document.getElementById('modal-edicion').style.display = 'flex';
            <?php endif; ?>
        };
    </script>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/inventarios.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar a Módulos
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Gestión de Artículos de Almacén</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error (Solo los de redirección) ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-warehouse"></i> Artículos Registrados</h1>

        <button type="button" class="btn-crear" onclick="openNewModal()">
            <i class="fas fa-plus"></i> Nuevo Artículo
        </button>
        
        <?php if (count($articulos) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre del Artículo</th>
                        <th style="text-align: center;">Estado</th>
                        <th style="text-align: center;">Editar</th>
                        <th style="text-align: center;">Inactivar/Activar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($articulos as $articulo): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($articulo['id_almarticulo']); ?></td>
                            <td><?php echo htmlspecialchars($articulo['nombre']); ?></td>
                            
                            <td style="text-align: center;">
                                <?php if ($articulo['activo'] == 1): ?>
                                    <span class="status-icon status-active" title="Activo"><i class="fas fa-check-circle"></i></span>
                                <?php else: ?>
                                    <span class="status-icon status-inactive" title="Inactivo"><i class="fas fa-times-circle"></i></span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align: center;">
                                <a href="articulos.php?accion=editar&id=<?php echo htmlspecialchars($articulo['id_almarticulo']); ?>" class="action-link action-edit" title="Editar Artículo">
                                    <i class="fas fa-pencil-alt"></i>
                                </a>
                            </td>

                            <td style="text-align: center;">
                                <?php 
                                    $clase = ($articulo['activo'] == 1) ? 'action-toggle' : 'action-toggle active';
                                    $icono = ($articulo['activo'] == 1) ? 'fa-ban' : 'fa-check';
                                    $titulo = ($articulo['activo'] == 1) ? 'Inactivar Artículo' : 'Activar Artículo';
                                ?>
                                <a href="articulos.php?accion=toggle&id=<?php echo htmlspecialchars($articulo['id_almarticulo']); ?>" class="action-link <?php echo $clase; ?>" title="<?php echo $titulo; ?>" onclick="return confirm('¿Está seguro de que desea cambiar el estado del artículo: <?php echo htmlspecialchars($articulo['nombre']); ?>?');">
                                    <i class="fas <?php echo $icono; ?>"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay artículos registrados. ¡Crea uno nuevo para empezar!</p>
        <?php endif; ?>

    </div>
    
    <?php if ($modo_edicion): ?>
        <div class="modal-overlay" id="modal-edicion"> 
            <div class="modal-content">
                <h2><i class="fas fa-edit"></i> Editar Artículo: ID <?php echo htmlspecialchars($articulo_a_editar['id_almarticulo']); ?></h2>
                
                <?php echo $mensaje; // El mensaje de error de edición se queda aquí, ya que el POST se maneja sin redirección. ?>
                
                <form method="POST" class="form-modal" action="articulos.php">
                    <input type="hidden" name="accion_edicion" value="guardar_edicion">
                    <input type="hidden" name="id_almarticulo" value="<?php echo htmlspecialchars($articulo_a_editar['id_almarticulo']); ?>">

                    <label for="nombre_articulo_edit">Nombre del Artículo:</label>
                    <input type="text" id="nombre_articulo_edit" name="nombre_articulo_edit"
                            value="<?php echo htmlspecialchars($articulo_a_editar['nombre']); ?>" required autofocus>
                    
                    <div class="checkbox-group">
                        <input type="checkbox" id="activo_edit" name="activo_edit" value="1"
                                <?php echo ($articulo_a_editar['activo'] == 1) ? 'checked' : ''; ?>>
                        <label for="activo_edit">Activo (Disponible en inventario)</label>
                    </div>
                    
                    <div class="modal-buttons">
                        <button type="submit" class="btn-guardar-modal">
                            <i class="fas fa-save"></i> Guardar Cambios
                        </button>
                        
                        <a href="javascript:void(0);" onclick="closeEditModal()" class="btn-cancelar-modal">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <div class="modal-overlay" id="modal-nuevo" style="display: <?php echo ($modo_nuevo) ? 'flex' : 'none'; ?>;">
        <div class="modal-content">
            <h2><i class="fas fa-box"></i> Crear Nuevo Artículo</h2>
            
            <?php echo $mensaje_modal; // 💡 Aquí se muestra el error de duplicidad/campo vacío. ?>
            
            <form method="POST" class="form-modal" action="articulos.php">
                <input type="hidden" name="accion_nuevo" value="crear_nuevo">

                <label for="nombre_articulo_nuevo">Nombre del Artículo:</label>
                <input type="text" id="nombre_articulo_nuevo" name="nombre_articulo_nuevo"
                        value="<?php echo htmlspecialchars($nombre_articulo_nuevo); ?>" required autofocus>
                
                <div class="checkbox-group">
                    <input type="checkbox" id="activo_nuevo" name="activo_nuevo" value="1" checked>
                    <label for="activo_nuevo">Activo (Disponible en inventario)</label>
                </div>
                
                <div class="modal-buttons">
                    <button type="submit" class="btn-guardar-modal">
                        <i class="fas fa-plus-circle"></i> Crear Artículo
                    </button>
                    
                    <a href="javascript:void(0);" onclick="closeNewModal()" class="btn-cancelar-modal">
                        <i class="fas fa-times"></i> Cancelar
                    </a>
                </div>
            </form>
        </div>
    </div>

</body>
</html>