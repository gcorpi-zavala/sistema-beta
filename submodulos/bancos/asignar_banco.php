<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
$id_submodulo_actual = 29; // ⚠️ ID de Submódulo actualizado a 29
 
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_bancos_menu = "../../modulos/bancos.php"; 
$nombre_archivo_actual = "asignar_banco.php";
$mensaje = "";
 
// Variables de selección
// Seleccionamos el BANCO primero.
$id_banco_seleccionado = isset($_POST['id_banco']) ? (int)$_POST['id_banco'] : (isset($_GET['banco']) ? (int)$_GET['banco'] : '');
 
// Arrays de datos
$bancos = []; // Todos los bancos activos
$sedes_disponibles = []; // Todas las sedes activas
$sedes_asignadas_a_banco_ids = []; // IDs de las sedes ya asignadas a este banco
$banco_nombre = '';

// ----------------------------------------------------
// LÓGICA DE CARGA DE DATOS INICIALES
// ----------------------------------------------------
try {
    // 1. Cargar Bancos Activos
    // CAMBIO AQUI: Se añade nombre_razon_social
    $stmt_bancos = $pdo->query("SELECT id_banco, nombre_banco, numero_cuenta, nombre_razon_social FROM tbl_bancos WHERE activo = 1 ORDER BY nombre_banco");
    $bancos = $stmt_bancos->fetchAll(PDO::FETCH_ASSOC);

} catch (\PDOException $e) {
    $mensaje = "<p class='error-message'>❌ Error al cargar bancos: " . $e->getMessage() . "</p>";
}

// ----------------------------------------------------
// LÓGICA DE CARGA DE SEDES (si se seleccionó un banco)
// ----------------------------------------------------
if ($id_banco_seleccionado) {
    
    // Obtener el nombre del banco
    foreach ($bancos as $b) {
        if ($b['id_banco'] == $id_banco_seleccionado) {
            // Se actualiza el nombre del banco seleccionado para incluir la razón social
            $banco_nombre = $b['nombre_banco'] . ' (' . $b['nombre_razon_social'] . ' / Cta: ' . $b['numero_cuenta'] . ')';
            break;
        }
    }

    try {
        // 1. Cargamos sedes que están SIN ASIGNAR o ASIGNADAS AL BANCO ACTUAL.
        // Esto oculta las sedes que ya están asignadas a *otros* bancos.
        $sql_sedes = "
             SELECT id_sede, nombre_comercial, id_banco
             FROM tbl_sedes 
             WHERE activa = 1 
              AND (id_banco IS NULL OR id_banco = :current_banco_id) 
             ORDER BY nombre_comercial
         ";
        
        $stmt_sedes = $pdo->prepare($sql_sedes);
        $stmt_sedes->bindValue(':current_banco_id', $id_banco_seleccionado, PDO::PARAM_INT);
        $stmt_sedes->execute();
        $sedes_disponibles = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);

        // 2. Obtenemos las IDs de las sedes asignadas al banco actual para marcarlas en la vista.
        foreach ($sedes_disponibles as $sede) {
            if ((int)$sede['id_banco'] === (int)$id_banco_seleccionado) {
                $sedes_asignadas_a_banco_ids[] = (int)$sede['id_sede'];
            }
        }
        
    } catch (\PDOException $e) {
        $mensaje = "<p class='error-message'>❌ Error al cargar sedes: " . $e->getMessage() . "</p>";
    }
}

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: GUARDAR ASIGNACIÓN MÚLTIPLE
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_assignment' && $id_banco_seleccionado) {
    
    $sedes_marcadas = isset($_POST['sedes']) ? $_POST['sedes'] : []; 
    $sedes_marcadas_ids = array_map('intval', $sedes_marcadas);
    
    $pdo->beginTransaction();
    $success = true;

    try {
        // --- PARTE 1: LIBERAR SEDES (Desasignar) ---
        // Desasigna todas las sedes que *antes* estaban asignadas a este banco pero *no* están en la lista de marcadas.
        
        $marcadas_placeholders = implode(',', array_fill(0, count($sedes_marcadas_ids), '?'));
        $params_desasignar = array_merge([$id_banco_seleccionado], $sedes_marcadas_ids);

        if (!empty($sedes_marcadas_ids)) {
             $sql_desasignar = "
                 UPDATE tbl_sedes 
                 SET id_banco = NULL 
                 WHERE id_banco = ? 
                   AND id_sede NOT IN ({$marcadas_placeholders})
             ";
        } else {
            // Si la lista de marcadas está vacía, se desasignan TODAS las sedes de este banco
            $sql_desasignar = "UPDATE tbl_sedes SET id_banco = NULL WHERE id_banco = ?";
            $params_desasignar = [$id_banco_seleccionado];
        }
        
        $stmt_desasignar = $pdo->prepare($sql_desasignar);
        if (!$stmt_desasignar->execute($params_desasignar)) {
            $success = false;
        }

        // --- PARTE 2: ASIGNAR SEDES (Marcar) ---
        if ($success && !empty($sedes_marcadas_ids)) {
            $sql_asignar = "UPDATE tbl_sedes SET id_banco = ? WHERE id_sede = ?";
            $stmt_asignar = $pdo->prepare($sql_asignar);
            
            foreach ($sedes_marcadas_ids as $id_sede_marcada) {
                if (!$stmt_asignar->execute([$id_banco_seleccionado, $id_sede_marcada])) {
                    $success = false;
                    break; 
                }
            }
        }

        if ($success) {
            $pdo->commit();
            header("Location: {$nombre_archivo_actual}?banco={$id_banco_seleccionado}&status=success_n");
            exit();
        } else {
            $pdo->rollBack();
            $mensaje = "<p class='error-message'>❌ Error al guardar los cambios de asignación. Revise el log.</p>";
        }

    } catch (\PDOException $e) {
        $pdo->rollBack();
        $mensaje = "<p class='error-message'>❌ Error de base de datos durante la actualización: " . $e->getMessage() . "</p>";
    }
}

// Lógica para mostrar mensaje de éxito tras redirección
if (isset($_GET['status']) && $_GET['status'] == 'success_n') {
    $mensaje = "<p class='exito-message'>✅ Asignación de sedes al banco guardada con éxito.</p>";
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Asignar Sedes a Banco (Múltiple) - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos CSS (Mantenidos) */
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
        .form-area select { 
            width: 100%; 
            padding: 12px; 
            margin-bottom: 15px; 
            border: 1px solid #ccc; 
            border-radius: 4px; 
            box-sizing: border-box; 
            font-size: 1em;
        }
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
        .label-sede-details {
            font-size: 0.9em;
            color: #7f8c8d;
            display: block;
            margin-top: 2px;
        }
        .label-assigned {
            color: #2ecc71;
            font-weight: bold;
        }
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
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="<?php echo htmlspecialchars($ruta_bancos_menu); ?>" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar a Módulo Bancos
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Asignar Sedes a Banco (Múltiple)</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        
        <form method="GET" class="form-area">
            <label for="id_banco">Seleccionar Banco (Cuenta):</label>
            <select id="id_banco" name="banco" required>
                <option value="">-- Seleccione un Banco --</option>
                <?php foreach ($bancos as $banco): ?>
                    <option 
                        value="<?php echo $banco['id_banco']; ?>" 
                        <?php echo ($id_banco_seleccionado == $banco['id_banco']) ? 'selected' : ''; ?>
                    >
                        <?php 
                        // Muestra: Nombre del Banco (Razón Social / Cta: Número de Cuenta)
                        echo htmlspecialchars(
                            $banco['nombre_banco'] . 
                            ' (' . $banco['nombre_razon_social'] . ' / Cta: ' . $banco['numero_cuenta'] . ')'
                        ); 
                        ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn-select">
                <i class="fas fa-search"></i> Buscar Sedes
            </button>
        </form>
        
        <hr style="margin: 30px 0;">

        <?php if ($id_banco_seleccionado && !empty($banco_nombre)): ?>

            <h5 style="text-align: center; color: #2c3e50;">
                Asignar Sedes a: <?php echo htmlspecialchars($banco_nombre); ?>
            </h5>
            
            <form method="POST" class="form-area" id="assignment-form">
                <input type="hidden" name="action" value="save_assignment">
                <input type="hidden" name="id_banco" value="<?php echo $id_banco_seleccionado; ?>">
                
                <label>Seleccione las Sedes a asignar:</label>
                <div class="checkbox-container">
                    <?php 
                        $has_sedes_to_show = false;
                        if (!empty($sedes_disponibles)):
                            $has_sedes_to_show = true;
                            
                            foreach ($sedes_disponibles as $sede):
                                $id_sede_actual = (int)$sede['id_sede'];
                                $id_banco_asignado = (int)$sede['id_banco'];
                                $is_checked = in_array($id_sede_actual, $sedes_asignadas_a_banco_ids) ? 'checked' : '';
                                
                                $status_class = '';
                                
                                // Determinar el estado para el formato visual
                                if ($is_checked) {
                                    $status_class = 'label-assigned';
                                }
                    ?>
                        <div class="checkbox-item">
                            <input 
                                type="checkbox" 
                                id="sede_<?php echo $id_sede_actual; ?>" 
                                name="sedes[]" 
                                value="<?php echo $id_sede_actual; ?>"
                                <?php echo $is_checked; ?>
                                class="sede-checkbox"
                            >
                            <label for="sede_<?php echo $id_sede_actual; ?>">
                                <span class="<?php echo $status_class; ?>">
                                    <?php echo htmlspecialchars($sede['nombre_comercial']); ?>
                                </span>
                            </label>
                        </div>
                    <?php 
                            endforeach; 
                        endif;
                    ?>

                    <?php if (!$has_sedes_to_show): ?>
                        <p style="text-align: center; color: #95a5a6;">No hay sedes activas o disponibles para mostrar.</p>
                    <?php endif; ?>

                </div>
                
                <?php if ($has_sedes_to_show): ?>
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-save"></i> Guardar Asignación Múltiple
                    </button>
                    <p style="text-align: center; font-size: 0.9em; margin-top: 10px; color: #7f8c8d;">**Todas las sedes que desmarque serán liberadas de este banco.**</p>
                <?php endif; ?>
            </form>
        <?php elseif ($id_banco_seleccionado && empty($banco_nombre)): ?>
            <p class='error-message'>❌ El banco seleccionado no fue encontrado o está inactivo.</p>
        <?php else: ?>
             <p style="text-align: center; color: #7f8c8d;">Seleccione un banco y presione "Buscar Sedes" para comenzar la asignación de múltiples sedes.</p>
        <?php endif; ?>
        
    </div>
</body>
</html>