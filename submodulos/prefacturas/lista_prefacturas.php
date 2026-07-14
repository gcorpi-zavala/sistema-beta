<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID ACTUALIZADO
$id_submodulo_actual = 33;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_nueva_prefactura = "nueva_prefactura.php";
$ruta_editar_prefactura = "editar_prefactura.php"; // <--- RUTA DE EDICIÓN
$ruta_ver_prefactura = "ver_prefactura.php"; 

// Variables de estado y datos
$prefacturas = [];
$mensaje = "";
// $modo_edicion = false; // <--- ELIMINADO: Ya no se usa para el modal

// Array para clientes (solo se necesita si se carga algo para la tabla o el modal)
$clientes = [];

// ----------------------------------------------------
// FUNCIÓN AUXILIAR: Obtener Clientes (Mantenido por si es necesario en el futuro)
// ----------------------------------------------------
try {
    // Consulta para obtener la lista de clientes (ID y Nombre Fiscal)
    $sql_clientes = "
        SELECT
            id_cliente,
            CASE
                WHEN tipo = 'Moral' THEN razon_social
                WHEN tipo = 'Fisica' THEN CONCAT(nombres, ' ', apellido_p, ' ', apellido_m)
                ELSE nombre_comercial
            END AS nombre_fiscal
        FROM
            tbl_clientes
        ORDER BY nombre_fiscal ASC
    ";
    $stmt_clientes = $pdo->query($sql_clientes);
    $clientes = $stmt_clientes->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    // Si falla la carga de clientes, no se bloquea la página
    $mensaje .= "<p class='error-message'>❌ Error al cargar la lista de clientes: " . $e->getMessage() . "</p>";
}

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: EDITAR (UPDATE - ELIMINADA)
// LÓGICA DE CARGAR DATOS PARA EDICIÓN (Modal) (ELIMINADA)
// ----------------------------------------------------


// ----------------------------------------------------
// LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
// ----------------------------------------------------
// Mensajes de estado (Ahora solo 'created')
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'created' && isset($_GET['id'])) {
        $id_nueva = htmlspecialchars($_GET['id']);
        $mensaje = "<p class='exito-message'>✅ Prefactura **#{$id_nueva}** creada correctamente.</p>";
    } elseif ($_GET['status'] == 'updated' && isset($_GET['id'])) {
          $id_actualizada = htmlspecialchars($_GET['id']);
          // Este mensaje ahora viene desde editar_prefactura.php
          $mensaje = "<p class='exito-message'>✅ Prefactura **#{$id_actualizada}** actualizada correctamente.</p>";
    }
}

try {
    // Consulta PRINCIPAL: Sin 'descuento' y con 'incluye_iva' (ENUM 'Sí'/'No')
    $sql = "
        SELECT
            pf.id_prefactura,
            pf.tipo_factura,
            pf.forma_pago,
            pf.metodo_pago,
            pf.incluye_iva,
            pf.factura,  
            pf.Fecha,    
            -- Subconsulta para calcular el subtotal
            (SELECT SUM(dpf.subtotal)
             FROM tbl_dprefacturas dpf
             WHERE dpf.id_prefactura = pf.id_prefactura) AS subtotal_calculado,
            -- Nombre Fiscal del Cliente (Receptor)
            CASE
                WHEN c.tipo = 'Moral' THEN c.razon_social
                WHEN c.tipo = 'Fisica' THEN CONCAT(c.nombres, ' ', c.apellido_p, ' ', c.apellido_m)
                ELSE c.nombre_comercial
            END AS nombre_fiscal
        FROM
            tbl_prefacturas pf
        JOIN
            tbl_clientes c ON pf.id_cliente = c.id_cliente
        ORDER BY
            pf.id_prefactura DESC
    ";
    $stmt = $pdo->query($sql);
    $prefacturas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        // Muestra el error de base de datos si ocurre alguno.
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de prefacturas. " . $e->getMessage() . "</p>";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de Prefacturas - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* Estilos CSS (Simplificados) */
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
        .action-link { text-decoration: none; font-size: 1.2em; display: inline-block; margin: 0 5px; }
        .action-view { color: #2ecc71; } 
        .action-edit { color: #f1c40f; } 
        .btn-crear { display: inline-block; background-color: #b8860b; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; }
        .btn-crear:hover { background-color: #a3750a; }
        .btn-crear i { margin-right: 5px; }
        .monto-cell { text-align: right; font-weight: bold; }

        @media (max-width: 600px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="../../modulos/prefacturas.php" class="welcome-text">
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
            <h4>Listado de Prefacturas</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-file-invoice"></i> Prefacturas Generadas</h1>

        <a href="<?php echo htmlspecialchars($ruta_nueva_prefactura); ?>" class="btn-crear">
            <i class="fas fa-plus"></i> Generar Nueva Prefactura
        </a>

        <?php if (count($prefacturas) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Fecha</th>
                        <th>Cliente</th>
                        <th>Emisor</th>
                        <th class="monto-cell">Total</th>
                        <th style="text-align: center;">Ver</th>
                        <th style="text-align: center;">Editar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($prefacturas as $pf):
                        // CÁLCULO DEL TOTAL 
                        $subtotal = (float)($pf['subtotal_calculado'] ?? 0.00);
                        
                        // Si 'incluye_iva' es 'Sí', se aplica una tasa de IVA (ej. 16%) al subtotal.
                        if ($pf['incluye_iva'] === 'Sí') {
                            $iva_tasa = 0.16; // Asumo 16% de IVA
                            $total_calculado = $subtotal * (1 + $iva_tasa);
                        } else {
                            $total_calculado = $subtotal;
                        }

                        $total_formato = number_format($total_calculado, 2, '.', ',');

                        // Formatear la fecha a DD/MM/YYYY
                        $fecha_formato = 'N/A';
                        if (!empty($pf['Fecha'])) {
                            try {
                                $dateTime = new DateTime($pf['Fecha']);
                                $fecha_formato = $dateTime->format('d/m/Y');
                            } catch (Exception $e) {
                                $fecha_formato = 'Inválida';
                            }
                        }
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($pf['id_prefactura']); ?></td>
                            <td><?php echo htmlspecialchars($fecha_formato); ?></td>
                            <td><?php echo htmlspecialchars($pf['nombre_fiscal']); ?></td>
                            <td><?php echo htmlspecialchars($pf['factura']); ?></td>
                            <td class="monto-cell">$ <?php echo htmlspecialchars($total_formato); ?></td>

                            <td style="text-align: center; white-space: nowrap;">
                                <a href="<?php echo htmlspecialchars($ruta_ver_prefactura); ?>?id=<?php echo htmlspecialchars($pf['id_prefactura']); ?>"
                                   class="action-link action-view" title="Ver Detalles">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                            <td style="text-align: center; white-space: nowrap;">
                                <a href="<?php echo htmlspecialchars($ruta_editar_prefactura); ?>?id=<?php echo htmlspecialchars($pf['id_prefactura']); ?>"
                                   class="action-link action-edit" title="Editar Prefactura">
                                    <i class="fas fa-pen"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay prefacturas registradas. ¡Crea una nueva para empezar!</p>
        <?php endif; ?>

    </div>

    </body>
</html>