<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ATENCIÓN: DEBES CAMBIAR '10' por el ID real del sub-módulo "Listado de Bancos".
$id_submodulo_actual = 28; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php'; 
// =======================================================

$nombre_archivo = "logo.jpg";  
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_nuevo_banco = "nuevo_banco.php"; // Enlace a la creación de nuevo banco
$nombre_archivo_actual = "lista_bancos.php"; 

// Variables de estado y datos
$bancos = []; 
$mensaje = "";
$modo_edicion = false;
 
// Estructura del banco a editar: Ya no incluye 'id_sede'
$banco_a_editar = [
    'id_banco' => '', 
    'nombre_banco' => '', 
    'numero_cuenta' => '', 
    'nombre_razon_social' => '', 
    'activo' => 0 // ¡NUEVO CAMPO!
]; 

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: EDITAR (UPDATE - Guardar Cambios)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_edicion']) && $_POST['accion_edicion'] == 'guardar_edicion') {
    
    // 1. Obtención y saneamiento de los campos del banco
    $id = filter_input(INPUT_POST, 'id_banco', FILTER_VALIDATE_INT);
    $nombre_banco = trim(filter_input(INPUT_POST, 'nombre_banco_edit', FILTER_SANITIZE_STRING));
    $numero_cuenta = trim(filter_input(INPUT_POST, 'numero_cuenta_edit', FILTER_SANITIZE_STRING)); 
    $nombre_razon_social = trim(filter_input(INPUT_POST, 'nombre_razon_social_edit', FILTER_SANITIZE_STRING));
    $activo = isset($_POST['activo_edit']) ? 1 : 0; // ¡NUEVO CAMPO!

    // Validación de campos obligatorios
    if ($id && !empty($nombre_banco) && !empty($numero_cuenta) && !empty($nombre_razon_social)) {
        try {
            // 2. Sentencia SQL actualizada para tbl_bancos (ya no incluye id_sede)
            $sql_update = "
                UPDATE tbl_bancos 
                SET nombre_banco = ?, numero_cuenta = ?, nombre_razon_social = ?, activo = ? 
                WHERE id_banco = ?
            ";
            $stmt_update = $pdo->prepare($sql_update);
            
            // 3. Ejecución con los nuevos parámetros
            if ($stmt_update->execute([
                $nombre_banco, $numero_cuenta, $nombre_razon_social, $activo, $id
            ])) {
                // Redirigir para limpiar el POST y mostrar el mensaje de éxito
                header("Location: {$nombre_archivo_actual}?status=updated&banco=" . urlencode($nombre_banco));
                exit();
            } else {
                $mensaje = "<p class='error-message'>❌ Error al actualizar el banco.</p>";
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudieron guardar los cambios. " . $e->getMessage() . "</p>";
        }
    } else {
        $mensaje = "<p class='error-message'>❌ Faltan datos obligatorios (Nombre del Banco, Cuenta o Razón Social) para la edición.</p>";
    }
}


// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CARGAR DATOS PARA EDICIÓN (READ para UPDATE)
// ----------------------------------------------------
if (isset($_GET['accion']) && $_GET['accion'] == 'editar' && isset($_GET['id'])) {
    $id_a_editar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    
    if ($id_a_editar) {
        try {
            // Sentencia SQL para cargar los campos editables del banco (ya no incluye id_sede)
            $sql_select = "
                SELECT id_banco, nombre_banco, numero_cuenta, nombre_razon_social, activo 
                FROM tbl_bancos 
                WHERE id_banco = :id
            ";
            $stmt_select = $pdo->prepare($sql_select);
            $stmt_select->bindParam(':id', $id_a_editar, PDO::PARAM_INT);
            $stmt_select->execute();
            
            if ($stmt_select->rowCount() == 1) {
                // NOTA: Se eliminó 'id_sede' del fetch
                $banco_a_editar = $stmt_select->fetch(PDO::FETCH_ASSOC);
                $modo_edicion = true; // Activa la visualización del modal
            } else {
                $mensaje = "<p class='error-message'>❌ Banco no encontrado.</p>";
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error al cargar datos para edición: " . $e->getMessage() . "</p>";
        }
    }
}


// ----------------------------------------------------
// LÓGICA DE MENSAJES DE ESTADO Y LECTURA (READ - Cargar Listado)
// ----------------------------------------------------
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'updated' && isset($_GET['banco'])) {
           $nombre = htmlspecialchars(urldecode($_GET['banco']));
           $mensaje = "<p class='exito-message'>✅ Banco '{$nombre}' actualizado correctamente.</p>";
    }
}

try {
    // Seleccionamos los campos para el listado principal (ya no incluye id_sede)
    $sql = "SELECT id_banco, nombre_banco, numero_cuenta, nombre_razon_social, activo FROM tbl_bancos ORDER BY nombre_banco ASC";
    $stmt = $pdo->query($sql);
    $bancos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de bancos. " . $e->getMessage() . "</p>";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de Bancos - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Base (Se mantienen) */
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
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        
        /* Estilos para la Tabla */
        .table-wrapper { max-width: 1000px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 10px 12px; border: 1px solid #ddd; text-align: left; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        
        /* Estilos para las Acciones y Estado */
        .action-link { text-decoration: none; font-size: 1.2em; display: block; text-align: center; }
        .action-edit { color: #046240; }
        .btn-crear { display: inline-block; background-color: #2ecc71; color: white; padding: 10px 15px; border-radius: 44px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; }
        .btn-crear:hover { background-color: #27ae60; }
        .btn-crear i { margin-right: 5px; }
        .status-icon { font-size: 1.5em; text-align: center; display: block; }
        .status-active { color: #2ecc71; }
        .status-inactive { color: #e74c3c; }
        
        /* Responsive */
        @media (max-width: 700px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; }
            /* Ocultamos Razón Social en móvil para priorizar el nombre del banco y la cuenta */
            .data-table th:nth-child(3), .data-table td:nth-child(3) {
                display: none;
            }
        }

        /* ------------------------------------------- */
        /* ESTILOS DEL MODAL (Ajustados con Scroll) */
        /* ------------------------------------------- */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
            background-color: rgba(0, 0, 0, 0.7); z-index: 1050; display: flex;
            justify-content: center; align-items: center;
        }

        .modal-content {
            background-color: white; 
            padding: 30px; 
            border-radius: 8px; 
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3); 
            max-width: 500px; 
            width: 90%; 
            position: relative; 
            text-align: left;
            
            max-height: 90vh; 
            overflow-y: auto; 
        }
        
        .modal-content h2 {
            color: #34495e; margin-top: 0; border-bottom: 2px solid #ecf0f1; 
            padding-bottom: 10px;
        }

        .form-edit label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-edit input[type="text"], .form-edit input[type="email"] { 
            width: 100%; padding: 10px; margin-bottom: 5px; border: 1px solid #ccc; 
            border-radius: 4px; box-sizing: border-box; font-size: 1em; 
        }

        .form-edit .checkbox-group { display: flex; align-items: center; margin-top: 15px; margin-bottom: 25px; }
        .form-edit .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }

        .modal-buttons {
            display: flex; justify-content: space-between; gap: 10px; margin-top: 20px;
        }

        .btn-guardar-modal, .btn-cancelar-modal { 
            flex-grow: 1; padding: 10px 15px; border: none; border-radius: 4px; 
            cursor: pointer; font-weight: bold; transition: background-color 0.2s; 
            font-size: 1em; text-align: center; display: block; 
        }
        
        .btn-guardar-modal { background-color: #034C32; color: white; }
        .btn-guardar-modal:hover { background-color: #8c6407; }

        .btn-cancelar-modal { background-color: #95a5a6; color: white; text-decoration: none; line-height: normal; }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/bancos.php" class="welcome-text">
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
            <h4>Listado de Bancos</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fa-solid fa-building-columns"></i> Bancos Registrados</h1>

        <a href="<?php echo htmlspecialchars($ruta_nuevo_banco); ?>" class="btn-crear">
            <i class="fas fa-plus"></i> Nuevo Banco
        </a>
        
        <?php if (count($bancos) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre del Banco</th>
                        <th>Razón Social (Titular)</th>
                        <th>Número de Cuenta/CLABE</th>
                        <th style="text-align: center;">Activo</th>
                        <th style="text-align: center;">Editar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bancos as $banco): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($banco['id_banco']); ?></td>
                            <td><?php echo htmlspecialchars($banco['nombre_banco']); ?></td>
                            <td><?php echo htmlspecialchars($banco['nombre_razon_social']); ?></td>
                            <td><?php echo htmlspecialchars($banco['numero_cuenta']); ?></td>
                            
                            <td style="text-align: center;">
                                <?php if ($banco['activo'] == 1): ?>
                                    <span class="status-icon status-active" title="Activo"><i class="fas fa-check-circle"></i></span>
                                <?php else: ?>
                                    <span class="status-icon status-inactive" title="Inactivo"><i class="fas fa-times-circle"></i></span>
                                <?php endif; ?>
                            </td>

                            
                            <td style="text-align: center;">
                                <a href="<?php echo $nombre_archivo_actual; ?>?accion=editar&id=<?php echo htmlspecialchars($banco['id_banco']); ?>" class="action-link action-edit" title="Editar Banco">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay bancos registrados. ¡Crea uno nuevo para empezar!</p>
        <?php endif; ?>

    </div>
    
    <?php if ($modo_edicion): ?>
        <div class="modal-overlay">
            <div class="modal-content">
                <h2><i class="fas fa-edit"></i> Editar Banco: ID <?php echo htmlspecialchars($banco_a_editar['id_banco']); ?></h2>
                
                <form method="POST" class="form-edit" action="<?php echo $nombre_archivo_actual; ?>">
                    <input type="hidden" name="accion_edicion" value="guardar_edicion">
                    <input type="hidden" name="id_banco" value="<?php echo htmlspecialchars($banco_a_editar['id_banco']); ?>">
                    
                    <label for="nombre_banco_edit">Nombre del Banco:</label>
                    <input type="text" id="nombre_banco_edit" name="nombre_banco_edit" 
                                        value="<?php echo htmlspecialchars($banco_a_editar['nombre_banco']); ?>" required autofocus>
                    
                    <label for="numero_cuenta_edit">Número de Cuenta/CLABE:</label>
                    <input type="text" id="numero_cuenta_edit" name="numero_cuenta_edit" 
                                        value="<?php echo htmlspecialchars($banco_a_editar['numero_cuenta']); ?>" required>

                    <label for="nombre_razon_social_edit">Nombre o Razón Social (Titular):</label>
                    <input type="text" id="nombre_razon_social_edit" name="nombre_razon_social_edit" 
                                        value="<?php echo htmlspecialchars($banco_a_editar['nombre_razon_social']); ?>" required>
                    
                    <div class="checkbox-group">
                        <input type="checkbox" id="activo_edit" name="activo_edit" value="1" 
                                        <?php echo ($banco_a_editar['activo'] == 1) ? 'checked' : ''; ?>>
                        <label for="activo_edit">Activo (Habilitado para operaciones)</label>
                    </div>

                    <div class="modal-buttons">
                        <button type="submit" class="btn-guardar-modal">
                            <i class="fas fa-save"></i> Guardar Cambios
                        </button>
                        
                        <a href="<?php echo $nombre_archivo_actual; ?>" class="btn-cancelar-modal">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

</body>
</html>