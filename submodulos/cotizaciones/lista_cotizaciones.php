<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ID del submódulo para Cotizaciones (ej. 16)
$id_submodulo_actual = 16; 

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
// LÓGICA DE PROCESAMIENTO: ELIMINAR (DELETE) - Se elimina el bloque de 'inactivar'
// ----------------------------------------------------
// *** BLOQUE DE INACTIVAR ELIMINADO ***

// ----------------------------------------------------
// LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
// ----------------------------------------------------
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'created' && isset($_GET['id'])) {
        $id = htmlspecialchars(urldecode($_GET['id']));
        $mensaje = "<p class='exito-message'>✅ Cotización **#{$id}** creada correctamente.</p>";
    }
}
// Mensaje de éxito si viene de editar_cotizacion.php (se redirige con 'update_success')
if (isset($_GET['update_success']) && $_GET['update_success'] == 'true' && isset($_GET['id'])) {
    $id = htmlspecialchars(urldecode($_GET['id']));
    $mensaje = "<p class='exito-message'>✅ Cotización **N° {$id}** actualizada con éxito.</p>";
}

try {
    // Consulta PRINCIPAL: Une tbl_cotizaciones (t1) con tbl_usuarios (t2)
    $sql = "
        SELECT 
            t1.id_cotizacion, 
            t1.dc_empresa, 
            t1.total, 
            t1.fecha,
            -- COLUMNAS PARA EL NOMBRE COMPLETO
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
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de cotizaciones.</p>"; 
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de Cotizaciones - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* ESTILOS CSS REUTILIZADOS */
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
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        .action-link { text-decoration: none; font-size: 1.2em; display: block; text-align: center; }
        .action-pdf { color: #e74c3c; } 
        .action-edit { color: #a3750a; } 
        /* .action-delete { color: #c0392b; } */ /* ELIMINADO */
        .btn-crear { display: inline-block; background-color: #2ecc71; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; }
        .btn-crear:hover { background-color: #27ae60; }
        .btn-crear i { margin-right: 5px; }
        .monto-total { font-weight: bold; color: #3498db; }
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
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Listado de Cotizaciones</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-file-invoice"></i> Cotizaciones Generadas</h1>

        <a href="<?php echo htmlspecialchars($ruta_nueva_cotizacion); ?>" class="btn-crear">
            <i class="fas fa-plus"></i> Nueva Cotización
        </a>
        
        <?php if (count($cotizaciones) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Empresa / Cliente</th>
                        <th>Solicitante</th>
                        <th>Fecha</th>
                        <th>Monto Total</th>
                        <th style="text-align: center;">PDF</th>
                        <th style="text-align: center;">Editar</th>
                        </tr>
                </thead>
                <tbody>
                    <?php foreach ($cotizaciones as $coti): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($coti['id_cotizacion']); ?></td>
                            
                            <td><?php echo htmlspecialchars($coti['dc_empresa']); ?></td>
                            
                            <td><?php echo htmlspecialchars($coti['nombre_solicitante'] ?: 'N/A'); ?></td>
                            
                            <td><?php echo date('d/m/Y', strtotime($coti['fecha'])); ?></td>
                            
                            <td class="monto-total"><?php echo '$' . number_format($coti['total'], 2, '.', ','); ?></td>
                            
                            <td style="text-align: center;">
                                <a href="pdf_cotizacion.php?id=<?php echo htmlspecialchars($coti['id_cotizacion']); ?>" class="action-link action-pdf" title="Generar PDF" target="_blank">
                                    <i class="fas fa-file-pdf"></i>
                                </a>
                            </td>

                            <td style="text-align: center;">
                                <a href="editar_cotizacion.php?id=<?php echo htmlspecialchars($coti['id_cotizacion']); ?>" class="action-link action-edit" title="Editar Cotización">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </td>

                            </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay cotizaciones registradas. ¡Crea una nueva para empezar!</p>
        <?php endif; ?>

    </div>
    
</body>
</html>