<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL: Usamos 34
$id_submodulo_actual = 34;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";

// ----------------------------------------------------
// 2. LÓGICA DE LECTURA (READ) y CONSULTAS
// ----------------------------------------------------
$prefactura_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$prefactura_data = null;
$detalles_data = [];
$mensaje = "";

if (!$prefactura_id) {
    $mensaje = "<p class='error-message'>❌ Error: ID de Prefactura no especificado o inválido.</p>";
} else {
    try {
        // --- CONSULTA 1: ENCABEZADO DE LA PREFACTURA Y CLIENTE ---
        $sql_encabezado = "
            SELECT
                pf.id_prefactura,
                pf.tipo_factura,
                pf.forma_pago,
                pf.metodo_pago,
                pf.id_cliente,
                pf.incluye_iva, -- 'Sí' o 'No'
                pf.Fecha,
                pf.factura, -- Emisor
                -- Nombre Fiscal del Cliente (Receptor)
                CASE
                    WHEN c.tipo = 'Moral' THEN c.razon_social
                    WHEN c.tipo = 'Fisica' THEN CONCAT(c.nombres, ' ', c.apellido_p, ' ', c.apellido_m)
                    ELSE c.nombre_comercial
                END AS nombre_fiscal,
                c.rfc AS rfc_cliente
            FROM
                tbl_prefacturas pf
            JOIN
                tbl_clientes c ON pf.id_cliente = c.id_cliente
            WHERE
                pf.id_prefactura = :id_prefactura
        ";
        $stmt_encabezado = $pdo->prepare($sql_encabezado);
        $stmt_encabezado->bindParam(':id_prefactura', $prefactura_id, PDO::PARAM_INT);
        $stmt_encabezado->execute();
        $prefactura_data = $stmt_encabezado->fetch(PDO::FETCH_ASSOC);

        if (!$prefactura_data) {
            $mensaje = "<p class='error-message'>❌ Error: Prefactura #{$prefactura_id} no encontrada en la base de datos.</p>";
        } else {
            // --- CONSULTA 2: DETALLES/ITEMS DE LA PREFACTURA ---
            $sql_detalles = "
                SELECT
                    id_dprefactura,
                    producto,
                    cantidad,
                    precio_unitario,
                    subtotal
                FROM
                    tbl_dprefacturas
                WHERE
                    id_prefactura = :id_prefactura
                ORDER BY
                    id_dprefactura ASC
            ";
            $stmt_detalles = $pdo->prepare($sql_detalles);
            $stmt_detalles->bindParam(':id_prefactura', $prefactura_id, PDO::PARAM_INT);
            $stmt_detalles->execute();
            $detalles_data = $stmt_detalles->fetchAll(PDO::FETCH_ASSOC);
        }

    } catch (\PDOException $e) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la prefactura. " . $e->getMessage() . "</p>";
    }
}

// ----------------------------------------------------
// 3. CÁLCULOS Y FORMATO (SI LA DATA EXISTE)
// ----------------------------------------------------
$subtotal_final_calculado = 0.00;
$iva_total_calculado = 0.00;
$total_general = 0.00;
$aplica_iva_encabezado = $prefactura_data['incluye_iva'] ?? 'No';

// Constante IVA (16%)
$TASA_IVA = 0.16;
$FACTOR_IVA = 1.0 + $TASA_IVA;

if ($prefactura_data && count($detalles_data) > 0) {
    
    foreach ($detalles_data as &$detalle) {
        $cantidad = (float)$detalle['cantidad'];
        $precio_bruto = (float)$detalle['precio_unitario']; // Precio Unitario tal como está en la DB
        $subtotal_bruto = $cantidad * $precio_bruto; // Subtotal tal como está en la DB
        
        $precio_base = $precio_bruto;
        $iva_unitario = 0.00;
        $subtotal_base = $subtotal_bruto;
        $iva_total_linea = 0.00;

        if ($aplica_iva_encabezado === 'Sí') {
            // Si incluye IVA, el precio unitario de la DB es el precio final. Debemos desglosarlo.
            // Precio base (sin IVA) = Precio Bruto / 1.16
            $precio_base = round($precio_bruto / $FACTOR_IVA, 2);
            $iva_unitario = round($precio_bruto - $precio_base, 2);
            
            // Subtotal base (sin IVA) = Subtotal Bruto / 1.16
            $subtotal_base = round($subtotal_bruto / $FACTOR_IVA, 2);
            $iva_total_linea = round($subtotal_bruto - $subtotal_base, 2);

        }
        
        // Agregar los nuevos campos al array $detalle para mostrarlos en la tabla
        $detalle['precio_base'] = $precio_base; // Precio Unitario sin IVA
        $detalle['iva_unitario'] = $iva_unitario; // IVA Unitario
        $detalle['subtotal_base'] = $subtotal_base; // Subtotal de la línea sin IVA
        $detalle['iva_total_linea'] = $iva_total_linea; // IVA total de la línea

        // Sumar a los totales generales (Subtotal sin IVA y el IVA acumulado)
        $subtotal_final_calculado += $subtotal_base;
        $iva_total_calculado += $iva_total_linea;
    }
    unset($detalle); // Romper la referencia del último elemento

    // Total General (Subtotal Base + IVA total)
    $total_general = $subtotal_final_calculado + $iva_total_calculado;

} else {
    // Si no hay detalles o no aplica IVA, el subtotal final es 0.00
    $total_general = $subtotal_final_calculado; 
}


// Función para obtener el texto descriptivo para Forma y Método de Pago (Ajustar según tus constantes si las tienes)
function get_forma_pago_texto($codigo) {
    $formas = [
        '01' => 'Efectivo', '02' => 'Cheque Nominativo', '03' => 'Transferencia electrónica',
        '04' => 'Tarjeta de crédito', '05' => 'Monedero electrónico', '06' => 'Dinero electrónico',
        '08' => 'Vales de despensa', '12' => 'Dación en pago', '13' => 'Pago por subrogación',
        '14' => 'Pago por consignación', '15' => 'Condonación', '17' => 'Compensación',
        '20' => 'Novación', '21' => 'Confusión', '22' => 'Remisión de deuda',
        '23' => 'Prescripción o caducidad', '24' => 'A satisfacción del acreedor',
        '25' => 'Tarjeta de servicios', '26' => 'Aplicación de anticipos',
        '27' => 'Intermediario pagos', '99' => 'Por definir'
    ];
    return $formas[$codigo] ?? $codigo;
}

function get_metodo_pago_texto($codigo) {
    $metodos = [
        'PUE' => 'Pago en una sola exhibición',
        'PPD' => 'Pago en parcialidades o diferido'
    ];
    return $metodos[$codigo] ?? $codigo;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Ver Prefactura #<?php echo htmlspecialchars($prefactura_id ?? 'N/A'); ?> - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* ESTILOS BASE COPIADOS DEL ARCHIVO ORIGINAL */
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
        .data-container { max-width: 1200px; margin: 0 auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; }

        /* ESTILOS ESPECÍFICOS DE VISTA */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
            border: 1px solid #eee;
            padding: 15px;
            border-radius: 6px;
            background-color: #f7f9fb;
        }
        .info-item h5 {
            margin: 0 0 5px 0;
            color: #7f8c8d;
            font-size: 0.85em;
            font-weight: normal;
            text-transform: uppercase;
        }
        .info-item p {
            margin: 0;
            color: #34495e;
            font-weight: bold;
            font-size: 1em;
        }

        .details-table { width: 100%; border-collapse: collapse; margin-top: 30px; font-size: 0.9em; }
        .details-table th, .details-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        .details-table th { background-color: #34495e; color: white; font-weight: bold; }
        
        /* 🟢 CLASE UNIFORME: Color para Subtotal SIN IVA y Subtotal CON IVA */
        .details-table .subtotal-resaltado {
            background-color: #fff0e6; /* Dorado/marrón claro */
            font-weight: bold;
            color: #046240; /* Color del total */
        }
        
        .details-table td:nth-child(3), .details-table td:nth-child(4), .details-table td:nth-child(5), .details-table td:nth-child(6), .details-table td:nth-child(7) { text-align: right; }
        .details-table tr:nth-child(even) { background-color: #f9f9f9; }

        /* ESTILOS PARA TOTALES FINALES */
        .final-summary-box {
            width: 350px;
            margin-top: 20px;
            margin-left: auto;
            border-top: 3px solid #34495e;
            padding-top: 10px;
            text-align: right;
        }
        .final-summary-row {
            display: flex;
            justify-content: space-between;
            padding: 5px 0;
        }
        .final-summary-row strong {
            color: #34495e;
        }
        /* 🟢 CLASE DE TOTAL GENERAL: Comparte color de fondo con los subtotales resaltados */
        .final-summary-total {
            font-size: 1.2em;
            font-weight: bold;
            color: #046240; 
            border-top: 1px dashed #ccc;
            padding: 10px 5px; 
            margin-top: 5px;
            background-color: #fff0e6; /* Dorado/marrón claro */
            border-radius: 4px;
        }
        .text-right { text-align: right; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="lista_prefacturas.php" class="welcome-text">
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
            <h4>Detalle de Prefactura</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="data-container">
        <?php if ($prefactura_data): ?>
            <h1 style="text-align: center; color: #34495e; border-bottom: 2px solid #ecf0f1; padding-bottom: 10px;">
                <i class="fas fa-file-invoice-dollar"></i> Prefactura #<?php echo htmlspecialchars($prefactura_data['id_prefactura']); ?>
            </h1>

            <div class="info-grid">
                <div class="info-item">
                    <h5>Fecha de Creación</h5>
                    <p><?php
                        try {
                             $dateTime = new DateTime($prefactura_data['Fecha']);
                             echo $dateTime->format('d/m/Y');
                        } catch (Exception $e) {
                             echo 'Inválida';
                        }
                    ?></p>
                </div>
                <div class="info-item">
                    <h5>Tipo de Factura</h5>
                    <p><?php echo htmlspecialchars($prefactura_data['tipo_factura']); ?></p>
                </div>
                <div class="info-item">
                    <h5>Emisor (Referencia)</h5>
                    <p><?php echo htmlspecialchars($prefactura_data['factura'] ?: 'N/A'); ?></p>
                </div>

                <div class="info-item">
                    <h5>Cliente (Receptor)</h5>
                    <p><?php echo htmlspecialchars($prefactura_data['nombre_fiscal']); ?></p>
                </div>
                <div class="info-item">
                    <h5>RFC del Cliente</h5>
                    <p><?php echo htmlspecialchars($prefactura_data['rfc_cliente'] ?: 'N/A'); ?></p>
                </div>
                 <div class="info-item">
                    <h5>ID Cliente</h5>
                    <p><?php echo htmlspecialchars($prefactura_data['id_cliente']); ?></p>
                </div>

                <div class="info-item">
                    <h5>Forma de Pago</h5>
                    <p><?php echo htmlspecialchars(get_forma_pago_texto($prefactura_data['forma_pago'])); ?></p>
                </div>
                <div class="info-item">
                    <h5>Método de Pago</h5>
                    <p><?php echo htmlspecialchars(get_metodo_pago_texto($prefactura_data['metodo_pago'])); ?></p>
                </div>
                <div class="info-item">
                    <h5>Aplica IVA</h5>
                    <p><?php echo htmlspecialchars($prefactura_data['incluye_iva'] . ($prefactura_data['incluye_iva'] === 'Sí' ? ' (Incluido en precio unitario)' : '')); ?></p>
                </div>
            </div>

            <h2><i class="fas fa-clipboard-list"></i> Detalles de Servicios/Productos</h2>

            <?php if (count($detalles_data) > 0): ?>
                <table class="details-table">
                    <thead>
                        <tr>
                            <th style="width: 5%;">ID</th>
                            <th style="width: 35%;">Producto/Servicio</th>
                            <th style="width: 10%;" class="text-right">Cantidad</th>
                            <th style="width: 10%;" class="text-right">P. Unitario (IVA Incl.)</th>
                            <th style="width: 10%;" class="text-right subtotal-resaltado">Subtotal sin IVA</th>
                            <th style="width: 10%;" class="text-right">IVA (16%)</th>
                            <th style="width: 10%;" class="text-right">Subtotal con IVA</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($detalles_data as $detalle): 
                            $subtotal_final_linea = ($aplica_iva_encabezado === 'Sí') ? (float)$detalle['subtotal'] : (float)$detalle['subtotal_base'];
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($detalle['id_dprefactura']); ?></td>
                                <td><?php echo htmlspecialchars($detalle['producto']); ?></td>
                                <td class="text-right"><?php echo htmlspecialchars(number_format($detalle['cantidad'], 2, '.', ',')); ?></td>
                                <td class="text-right">$ <?php echo htmlspecialchars(number_format($detalle['precio_unitario'], 2, '.', ',')); ?></td>
                                <td class="text-right subtotal-resaltado">$ <?php echo htmlspecialchars(number_format($detalle['subtotal_base'], 2, '.', ',')); ?></td>
                                <td class="text-right">$ <?php echo htmlspecialchars(number_format($detalle['iva_total_linea'], 2, '.', ',')); ?></td>
                                <td class="text-right">$ <?php echo htmlspecialchars(number_format($subtotal_final_linea, 2, '.', ',')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="text-align: center; margin-top: 30px; color: #e74c3c;">⚠️ Esta prefactura no contiene detalles registrados.</p>
            <?php endif; ?>


            <div class="final-summary-box">
                <div class="final-summary-row">
                    <span>Subtotal Base (Sin IVA):</span>
                    <strong class="text-right">$ <?php echo htmlspecialchars(number_format($subtotal_final_calculado, 2, '.', ',')); ?></strong>
                </div>
                 <div class="final-summary-row">
                    <span>IVA Total (16%):</span>
                    <strong class="text-right">$ <?php echo htmlspecialchars(number_format($iva_total_calculado, 2, '.', ',')); ?></strong>
                </div>
                <div class="final-summary-row final-summary-total">
                    <span>TOTAL GENERAL:</span>
                    <strong class="text-right">$ <?php echo htmlspecialchars(number_format($total_general, 2, '.', ',')); ?></strong>
                </div>
            </div>

        <?php elseif (!$mensaje): ?>
            <p class="error-message">❌ No se encontró la prefactura solicitada (ID: <?php echo htmlspecialchars($prefactura_id); ?>).</p>
        <?php endif; ?>

    </div>

</body>
</html>