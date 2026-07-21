<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ID del submódulo para Cotizaciones (ej. 42 según lo indicado)
$id_submodulo_actual = 42; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_nueva_cotizacion = "nueva_cotizacion.php";

// Variables de estado y datos
$cotizaciones = [];
$mensaje = "";

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: ACTUALIZAR ESTATUS
// ----------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] == 'update_status' && isset($_GET['id']) && isset($_GET['nuevo_estatus'])) {
    $id_coti = intval($_GET['id']);
    $nuevo_est = $_GET['nuevo_estatus'];
    
    // Validamos que el estatus sea uno de los permitidos
    if (in_array($nuevo_est, ['Aceptada', 'Rechazada', 'Pendiente'])) {
        try {
            $sql_update = "UPDATE tbl_cotizaciones SET estatus_am = :estatus WHERE id_cotizacion = :id";
            $stmt_update = $pdo->prepare($sql_update);
            $stmt_update->execute([':estatus' => $nuevo_est, ':id' => $id_coti]);
            $mensaje = "<p class='exito-message'>✅ Estatus de la cotización #$id_coti actualizado a <b>$nuevo_est</b>.</p>";
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error al actualizar: " . $e->getMessage() . "</p>";
        }
    }
}

// ----------------------------------------------------
// LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
// ----------------------------------------------------
try {
    // Consulta PRINCIPAL: Agregamos t1.estatus_am
    $sql = "
        SELECT 
            t1.id_cotizacion, 
            t1.dc_empresa, 
            t1.total, 
            t1.fecha,
            t1.estatus_am,
            CONCAT(t2.nombre, ' ', t2.apellido_p, ' ', t2.apellido_m) AS nombre_solicitante 
        FROM 
            tbl_cotizaciones t1
        LEFT JOIN 
            tbl_usuarios t2 ON t1.id_usuario = t2.id_usuario
        ORDER BY 
            t1.id_cotizacion DESC
    ";
    $stmt = $pdo->query($sql);
    $cotizaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista.</p>"; 
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Gestión de Estatus - Grupo Corpi</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* ESTILOS RESPETADOS */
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
        .table-wrapper { max-width: 1300px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        
        /* ESTILOS DE ACCIONES Y ESTATUS */
        .action-link { text-decoration: none; font-size: 1.2em; margin: 0 5px; }
        .action-pdf { color: #e74c3c; } 
        .status-pill { padding: 4px 8px; border-radius: 12px; font-size: 0.85em; font-weight: bold; color: white; display: inline-block; }
        .status-pendiente { background-color: #f39c12; }
        .status-aceptada { background-color: #2ecc71; }
        .status-rechazada { background-color: #e74c3c; }
        
        .btn-status-action { font-size: 1.1em; transition: transform 0.2s; }
        .btn-status-action:hover { transform: scale(1.2); }
        .color-win { color: #2ecc71; }
        .color-loss { color: #e74c3c; }
        .color-wait { color: #f39c12; }
        
        .monto-total { font-weight: bold; color: #046240; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            <a href="../../modulos/cotizaciones.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>
            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo'>
            <h4>Control de Estatus de Cotizaciones</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-tasks"></i> Gestión de Estatus</h1>

        <?php if (count($cotizaciones) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Empresa</th>
                        <th>Fecha</th>
                        <th>Total</th>
                        <th style="text-align: center;">PDF</th>
                        <th style="text-align: center;">Estatus Actual</th>
                        <th style="text-align: center;">Cambiar Estatus</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cotizaciones as $coti): 
                        // Lógica de etiquetas
                        $current_status = $coti['estatus_am'] ?: 'Pendiente';
                        $class_status = 'status-pendiente';
                        if($current_status == 'Aceptada') $class_status = 'status-aceptada';
                        if($current_status == 'Rechazada') $class_status = 'status-rechazada';
                    ?>
                        <tr>
                            <td><b>#<?php echo htmlspecialchars($coti['id_cotizacion']); ?></b></td>
                            <td><?php echo htmlspecialchars($coti['dc_empresa']); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($coti['fecha'])); ?></td>
                            <td class="monto-total"><?php echo '$' . number_format($coti['total'], 2); ?></td>
                            
                            <td style="text-align: center;">
                                <a href="pdf_cotizacion.php?id=<?php echo htmlspecialchars($coti['id_cotizacion']); ?>" class="action-link action-pdf" title="Generar PDF" target="_blank">
                                    <i class="fas fa-file-pdf"></i>
                                </a>
                            </td>

                            <td style="text-align: center;">
                                <span class="status-pill <?php echo $class_status; ?>">
                                    <?php echo $current_status; ?>
                                </span>
                            </td>

                            <td style="text-align: center;">
                                <a href="?action=update_status&id=<?php echo $coti['id_cotizacion']; ?>&nuevo_estatus=Aceptada" 
                                   class="action-link btn-status-action color-win" title="Marcar como Aceptada">
                                    <i class="fas fa-check-circle"></i>
                                </a>

                                <a href="?action=update_status&id=<?php echo $coti['id_cotizacion']; ?>&nuevo_estatus=Pendiente" 
                                   class="action-link btn-status-action color-wait" title="Regresar a Pendiente">
                                    <i class="fas fa-clock"></i>
                                </a>

                                <a href="?action=update_status&id=<?php echo $coti['id_cotizacion']; ?>&nuevo_estatus=Rechazada" 
                                   class="action-link btn-status-action color-loss" title="Marcar como Rechazada">
                                    <i class="fas fa-times-circle"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay datos para mostrar.</p>
        <?php endif; ?>
    </div>
    
</body>
</html>