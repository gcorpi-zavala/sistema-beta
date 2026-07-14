<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ID DE SUBMÓDULO: 30
$id_submodulo_actual = 30;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';

// Iniciar sesión para usar $_SESSION
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
// =======================================================

$nombre_archivo_logo = "logo.jpg";
$ruta_imagen_logo = "../../images/{$nombre_archivo_logo}";
$ruta_documentos_web = "../../documentos/"; // Ruta web base para enlaces de documentos

// ----------------------------------------------------
// 2. LÓGICA DE FILTROS Y VALORES POR DEFECTO
// ----------------------------------------------------
$current_year = date('Y');
$current_month = date('m');

// Obtener o establecer filtros (Por defecto: Año y Mes Actual, Tipo Ingresos)
$filtro_anio = filter_input(INPUT_POST, 'filtro_anio', FILTER_VALIDATE_INT) ?: $current_year;
$filtro_mes = filter_input(INPUT_POST, 'filtro_mes', FILTER_VALIDATE_INT) ?: $current_month;
$filtro_tipo = filter_input(INPUT_POST, 'filtro_tipo', FILTER_SANITIZE_STRING) ?: 'Ingresos';

// Arrays para Selects
$years = range(date('Y'), date('Y') - 5); // Últimos 5 años
$months = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
    7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];

$total_financiero = 0.00;
$registros_detalle = [];
$mensaje = "";

// ----------------------------------------------------
// 3. LÓGICA DE DESCARGA DE XML
// ----------------------------------------------------
if (isset($_GET['download']) && $_GET['download'] === 'xml' && isset($_GET['type']) && isset($_GET['id'])) {
    $type = filter_input(INPUT_GET, 'type', FILTER_SANITIZE_STRING);
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    $table = '';
    $id_col = '';
    $xml_col = 'full_xml_text';
    $uuid_col = 'uuid';
    
    // Determinar tabla y columna ID
    if ($type === 'CFDE') { // Ingresos Facturados
        $table = 'tbl_cfde';
        $id_col = 'id_cfde';
    } elseif ($type === 'CFDI') { // Egresos Facturados
        $table = 'tbl_cfdi';
        $id_col = 'id_cfdi';
    }

    if ($table && $id) {
        try {
            $sql = "SELECT {$xml_col}, {$uuid_col} FROM {$table} WHERE {$id_col} = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result) {
                $xml_content = $result[$xml_col];
                $uuid = $result[$uuid_col];
                $filename = "{$uuid}_{$table}.xml";

                header('Content-Type: application/xml');
                header("Content-Disposition: attachment; filename=\"{$filename}\"");
                echo $xml_content;
                exit;
            } else {
                 $mensaje = "<p class='error-message'>❌ Error: XML no encontrado.</p>";
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al descargar XML.</p>";
        }
    }
}

// ----------------------------------------------------
// 4. LÓGICA DE CONSULTA DE DATOS (SUMMARY & DETAIL)
// ----------------------------------------------------
try {
    // Definición de fechas para la consulta
    $fecha_inicio_mes = sprintf('%04d-%02d-01', $filtro_anio, $filtro_mes);
    $fecha_fin_mes = date('Y-m-t', strtotime($fecha_inicio_mes)); // Último día del mes

    // Se usa un array de 4 valores para los 4 placeholders posicionales (?)
    $bind_values = [
        $fecha_inicio_mes, $fecha_fin_mes, // Para la tabla de facturación
        $fecha_inicio_mes, $fecha_fin_mes  // Para la tabla sin soporte
    ];

    $sql_total = '';
    $sql_detalle = '';

    if ($filtro_tipo === 'Ingresos') {
        // --- Consulta de TOTAL (Ingresos) - CORRECCIÓN: Suma de subconsultas independientes ---
        $sql_total = "
            SELECT (
                (SELECT COALESCE(SUM(total_cfde), 0) FROM tbl_cfde WHERE estatus = 'Timbrada' AND fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
                +
                (SELECT COALESCE(SUM(monto), 0) FROM tbl_ingresos_sinsop WHERE fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
            ) AS total
        ";
        
        // --- Consulta de DETALLE (Ingresos) ---
        $sql_detalle = "
            (SELECT 
                fecha, 
                CONVERT(emisor_nombre USING utf8mb4) COLLATE utf8mb4_general_ci AS nombre_tercero, 
                total_cfde AS total, 
                'CFDE' AS tipo_origen, 
                id_cfde AS id_doc, 
                CONVERT(full_xml_text USING utf8mb4) COLLATE utf8mb4_general_ci AS xml_data, 
                CONVERT(pdf_ruta USING utf8mb4) COLLATE utf8mb4_general_ci AS doc_ruta, 
                (CASE WHEN pdf_cargado = 'SI' THEN 1 ELSE 0 END) AS doc_cargado
            FROM 
                tbl_cfde 
            WHERE 
                estatus = 'Timbrada' AND fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
            
            UNION ALL
            
            (SELECT 
                fecha, 
                descripcion COLLATE utf8mb4_general_ci AS nombre_tercero, 
                monto AS total, 
                'INGSOP' AS tipo_origen, 
                id_ingreso_sinsop AS id_doc, 
                NULL AS xml_data, 
                ruta_documento COLLATE utf8mb4_general_ci AS doc_ruta, 
                (ruta_documento IS NOT NULL) AS doc_cargado
            FROM 
                tbl_ingresos_sinsop 
            WHERE 
                fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
            
            ORDER BY fecha DESC
        ";
        
    } elseif ($filtro_tipo === 'Egresos') {
        // --- Consulta de TOTAL (Egresos) - CORRECCIÓN: Suma de subconsultas independientes ---
        $sql_total = "
            SELECT (
                (SELECT COALESCE(SUM(total_cfdi), 0) FROM tbl_cfdi WHERE estatus = 'Timbrada' AND fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
                +
                (SELECT COALESCE(SUM(monto), 0) FROM tbl_egresos_sinsop WHERE fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
            ) AS total
        ";

        // --- Consulta de DETALLE (Egresos) ---
        $sql_detalle = "
            (SELECT 
                fecha, 
                receptor_nombre COLLATE utf8mb4_general_ci AS nombre_tercero, 
                total_cfdi AS total, 
                'CFDI' AS tipo_origen, 
                id_cfdi AS id_doc, 
                full_xml_text COLLATE utf8mb4_general_ci AS xml_data, 
                pdf_ruta COLLATE utf8mb4_general_ci AS doc_ruta, 
                (CASE WHEN pdf_cargado = 'SI' THEN 1 ELSE 0 END) AS doc_cargado
            FROM 
                tbl_cfdi 
            WHERE 
                estatus = 'Timbrada' AND fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
            
            UNION ALL
            
            (SELECT 
                fecha, 
                descripcion COLLATE utf8mb4_general_ci AS nombre_tercero, 
                monto AS total, 
                'EGRSOP' AS tipo_origen, 
                id_egreso_sinsop AS id_doc, 
                NULL AS xml_data, 
                ruta_documento COLLATE utf8mb4_general_ci AS doc_ruta, 
                (ruta_documento IS NOT NULL) AS doc_cargado
            FROM 
                tbl_egresos_sinsop 
            WHERE 
                fecha >= ? AND fecha < DATE_ADD(?, INTERVAL 1 DAY))
            
            ORDER BY fecha DESC
        ";
    }

    // Ejecutar consulta de TOTAL
    $stmt_total = $pdo->prepare($sql_total);
    $stmt_total->execute($bind_values);
    $total_financiero = $stmt_total->fetchColumn() ?: 0.00; 

    // Ejecutar consulta de DETALLE
    $stmt_detalle = $pdo->prepare($sql_detalle);
    $stmt_detalle->execute($bind_values);
    $registros_detalle = $stmt_detalle->fetchAll(PDO::FETCH_ASSOC);

} catch (\PDOException $e) {
    $mensaje = "<p class='error-message'>❌ Error de base de datos al obtener el reporte: " . $e->getMessage() . "</p>";
}

/**
 * Función auxiliar para obtener la ruta web completa del documento.
 */
function get_doc_path($doc_ruta) {
    if (empty($doc_ruta) || $doc_ruta == 'NO') {
        return null;
    }
    $nombre_archivo = basename($doc_ruta);
    return $GLOBALS['ruta_documentos_web'] . $nombre_archivo;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Reporte Financiero Mensual - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* --- ESTILOS BASE --- */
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
        
        /* --- ESTILOS ESPECÍFICOS DEL REPORTE --- */
        .report-container { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; }
        .filter-form { display: flex; gap: 15px; align-items: flex-end; justify-content: center; margin-bottom: 25px; padding: 15px; border: 1px solid #ddd; border-radius: 4px; background-color: #f4f4f4; }
        .filter-group { flex-grow: 1; max-width: 200px; }
        .filter-form label { display: block; margin-bottom: 5px; font-weight: bold; color: #34495e; text-align: left; }
        .filter-form select, .filter-form button { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        .btn-filter { background-color: #003366; color: white; font-weight: bold; transition: background-color 0.2s; cursor: pointer; }
        .btn-filter:hover { background-color: #002244; }
        .summary-total { text-align: center; padding: 20px; margin-bottom: 25px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.15); color: white; }
        .summary-total h2 { margin: 0; font-size: 1.5em; }
        .summary-total p { margin: 5px 0 0; font-size: 2.5em; font-weight: bold; }
        .ingresos-color { background-color: #2ecc71; }
        .egresos-color { background-color: #e74c3c; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; vertical-align: middle; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .action-icon { font-size: 1.3em; margin: 0 5px; cursor: pointer; text-decoration: none; }
        .xml-available { color: #2ecc71; }
        .doc-available { color: #e74c3c; }
        .view-available { color: #3498db; }
        .doc-unavailable { color: #bdc3c7; cursor: default; }

        /* --- MODAL --- */
        .modal-overlay { position: fixed; z-index: 2000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.7); display: none; align-items: center; justify-content: center; }
        .modal-content { background-color: #fefefe; padding: 0; border: 1px solid #888; width: 90%; max-width: 1000px; box-shadow: 0 4px 8px 0 rgba(0,0,0,0.2); position: relative; }
        .modal-close-btn { color: #aaa; position: absolute; top: 5px; right: 10px; font-size: 35px; font-weight: bold; z-index: 2001; padding: 5px 10px; cursor: pointer; }
        #docViewer { width: 100%; height: 80vh; border: none; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        #docViewer iframe, #docViewer img { width: 100%; height: 100%; display: block; object-fit: contain; }

        @media (max-width: 768px) {
            .filter-form { flex-direction: column; align-items: stretch; }
            .filter-group { max-width: 100%; margin-bottom: 10px; }
            .data-table { overflow-x: auto; display: block; white-space: nowrap; }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            <a href="../../modulos/reportes.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>
            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen_logo)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen_logo; ?>' alt='Logo'>
            <h4>Reporte Financiero Mensual</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="report-container">
        <h1 style="text-align: center; color: #003366;"><i class="fas fa-chart-line"></i> Reporte de <?php echo htmlspecialchars($filtro_tipo); ?></h1>

        <form method="POST" class="filter-form">
            <div class="filter-group">
                <label for="filtro_anio">Año:</label>
                <select name="filtro_anio" id="filtro_anio">
                    <?php foreach ($years as $year): ?>
                        <option value="<?php echo $year; ?>" <?php echo ($filtro_anio == $year) ? 'selected' : ''; ?>>
                            <?php echo $year; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label for="filtro_mes">Mes:</label>
                <select name="filtro_mes" id="filtro_mes">
                    <?php foreach ($months as $num => $name): ?>
                        <option value="<?php echo $num; ?>" <?php echo ($filtro_mes == $num) ? 'selected' : ''; ?>>
                            <?php echo $name; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <label for="filtro_tipo">Tipo:</label>
                <select name="filtro_tipo" id="filtro_tipo">
                    <option value="Ingresos" <?php echo ($filtro_tipo == 'Ingresos') ? 'selected' : ''; ?>>Ingresos</option>
                    <option value="Egresos" <?php echo ($filtro_tipo == 'Egresos') ? 'selected' : ''; ?>>Egresos</option>
                </select>
            </div>

            <div class="filter-group" style="flex-grow: 0; min-width: 100px;">
                <button type="submit" class="btn-filter">
                    <i class="fas fa-filter"></i> Filtrar
                </button>
            </div>
        </form>

        <div class="summary-total <?php echo ($filtro_tipo == 'Ingresos') ? 'ingresos-color' : 'egresos-color'; ?>">
            <h2>Total de <?php echo htmlspecialchars($filtro_tipo); ?> Filtrado</h2>
            <p>$<?php echo number_format($total_financiero, 2); ?></p>
        </div>

        <?php if (!empty($registros_detalle)): ?>
            <div style="overflow-x: auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th><?php echo ($filtro_tipo == 'Ingresos') ? 'Receptor / Descripción' : 'Emisor / Descripción'; ?></th>
                            <th class="text-right">Total</th>
                            <th class="text-center">XML</th>
                            <th class="text-center">Doc</th>
                            <th class="text-center">Ver</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($registros_detalle as $registro): 
                            $es_factura = in_array($registro['tipo_origen'], ['CFDE', 'CFDI']);
                            $doc_ruta = get_doc_path($registro['doc_ruta']);
                            $xml_disponible = $es_factura && !empty($registro['xml_data']);
                            $doc_disponible = !empty($doc_ruta) && ($registro['doc_cargado'] == 1 || $registro['doc_cargado'] === 'SI');
                        ?>
                        <tr>
                            <td><?php echo date('d/m/Y', strtotime($registro['fecha'])); ?></td>
                            <td><?php echo htmlspecialchars($registro['nombre_tercero'] ?? 'Sin Nombre'); ?></td>
                            <td class="text-right">$<?php echo number_format($registro['total'], 2); ?></td>
                            
                            <td class="text-center">
                                <?php if ($xml_disponible): ?>
                                    <a href="?download=xml&type=<?php echo htmlspecialchars($registro['tipo_origen']); ?>&id=<?php echo htmlspecialchars($registro['id_doc']); ?>" 
                                       class="action-icon xml-available" title="Descargar XML">
                                        <i class="fas fa-file-code"></i>
                                    </a>
                                <?php else: ?>
                                    <span class="action-icon doc-unavailable"><i class="fas fa-file-code"></i></span>
                                <?php endif; ?>
                            </td>

                            <td class="text-center">
                                <?php if ($doc_disponible): ?>
                                    <a href="<?php echo htmlspecialchars($doc_ruta); ?>" class="action-icon doc-available" download title="Descargar PDF/IMG">
                                        <i class="fas fa-file-pdf"></i>
                                    </a>
                                <?php else: ?>
                                    <span class="action-icon doc-unavailable"><i class="fas fa-file-pdf"></i></span>
                                <?php endif; ?>
                            </td>
                            
                            <td class="text-center">
                                <?php if ($doc_disponible): ?>
                                    <span class="action-icon view-available" onclick="abrirModalDocumento('<?php echo htmlspecialchars($doc_ruta); ?>');">
                                        <i class="fas fa-eye"></i>
                                    </span>
                                <?php else: ?>
                                    <span class="action-icon doc-unavailable"><i class="fas fa-eye"></i></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No se encontraron <?php echo htmlspecialchars($filtro_tipo); ?> para el periodo seleccionado.</p>
        <?php endif; ?>
    </div>
    
    <div id="docModalOverlay" class="modal-overlay">
        <div class="modal-content">
             <span class="modal-close-btn" onclick="cerrarModalDocumento()">&times;</span>
            <div id="docViewer"></div>
        </div>
    </div>

    <script>
        const docModalOverlay = document.getElementById('docModalOverlay');
        const docViewer = document.getElementById('docViewer');
        
        function abrirModalDocumento(path) {
            docViewer.innerHTML = '';
            const fileExtension = path.split('.').pop().toLowerCase();
            
            if (fileExtension === 'pdf') {
                const iframe = document.createElement('iframe');
                iframe.src = path;
                docViewer.appendChild(iframe);
            } else if (['jpg', 'jpeg', 'png', 'gif'].includes(fileExtension)) {
                const img = document.createElement('img');
                img.src = path;
                docViewer.appendChild(img);
            } else {
                 docViewer.innerHTML = `<p style="padding: 20px; color: #e74c3c;">Tipo de archivo no compatible.</p>`;
            }
            docModalOverlay.style.display = 'flex';
        }

        function cerrarModalDocumento() {
            docModalOverlay.style.display = 'none';
            docViewer.innerHTML = '';
        }

        window.onclick = function(event) {
            if (event.target == docModalOverlay) cerrarModalDocumento();
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') cerrarModalDocumento();
        });
    </script>
</body>
</html>