<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL para Movimientos (Reporte Entradas/Salidas).
$id_submodulo_actual = 26; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php'; 
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$pagina_actual = "movimientos.php"; 

// Variables de estado y datos
$movimientos = []; 
$mensaje = "";

// Variables de Filtro
$tipo_movimiento = isset($_GET['tipo']) ? $_GET['tipo'] : 'todos'; // 'entrada', 'salida', 'todos'
$folio_filtro = isset($_GET['folio']) ? filter_input(INPUT_GET, 'folio', FILTER_SANITIZE_STRING) : '';
$fecha_inicio = isset($_GET['fecha_inicio']) ? filter_input(INPUT_GET, 'fecha_inicio', FILTER_SANITIZE_STRING) : date('Y-m-01'); 
$fecha_fin = isset($_GET['fecha_fin']) ? filter_input(INPUT_GET, 'fecha_fin', FILTER_SANITIZE_STRING) : date('Y-m-d'); 

// Parámetros de la base de datos para el filtro de Folio
$folio_id = 0;
$is_folio_filter_active = false;

// Array para almacenar los parámetros de la consulta (se usará con execute())
$params = [];

// =======================================================
// 2. LÓGICA DE PROCESAMIENTO
// =======================================================

// --- 2.1 Procesar el Filtro de Folio (ENT/SAL o solo Número) ---
if (!empty($folio_filtro)) {
    $folio_filtro_upper = strtoupper(trim($folio_filtro));
    
    // ------------------------------------------------------------------------------------------------
    // Caso 1: Se introduce el folio completo (Ej: ENT1 o SAL10). Esto tiene la MÁXIMA prioridad.
    // ------------------------------------------------------------------------------------------------
    if (strpos($folio_filtro_upper, 'ENT') === 0) {
        $folio_id = (int)substr($folio_filtro_upper, 3);
        if ($folio_id > 0) {
            $tipo_movimiento = 'entrada'; // Prioriza el tipo según el folio
            $is_folio_filter_active = true;
        }
    } 
    elseif (strpos($folio_filtro_upper, 'SAL') === 0) {
        $folio_id = (int)substr($folio_filtro_upper, 3);
        if ($folio_id > 0) {
            $tipo_movimiento = 'salida'; // Prioriza el tipo según el folio
            $is_folio_filter_active = true;
        }
    } 
    // ------------------------------------------------------------------------------------------------
    // Caso 2: Se introduce solo el número (Ej: 2) Y ya se seleccionó el tipo en el dropdown.
    // ------------------------------------------------------------------------------------------------
    elseif (is_numeric($folio_filtro_upper) && $tipo_movimiento != 'todos') {
        $folio_id = (int)$folio_filtro_upper;
        if ($folio_id > 0) {
            // $tipo_movimiento ya está fijado por el GET ('entrada' o 'salida'),
            // por lo que solo necesitamos activar el filtro.
            $is_folio_filter_active = true;
        }
    }
}


// --- 2.2 Consulta Principal (Reporte de Movimientos) ---
try {
    // ------------------ Construcción de la cláusula WHERE base (Usamos ?) ------------------
    $where_date = " WHERE DATE(TABLE_ALIAS.fecha_creacion) BETWEEN ? AND ?";
    // ---------------------------------------------------------------------------------------

    // --- Parte 1: Consultar Entradas (Usa alias t1) ---
    $where_entradas = str_replace('TABLE_ALIAS.', 't1.', $where_date);
    
    if ($is_folio_filter_active && $tipo_movimiento == 'entrada') {
        $where_entradas .= " AND t1.id_entrada = ?"; // Nuevo ? para el ID de entrada
    }

    $sql_entradas = "
        SELECT 
            'ENTRADA' AS tipo_movimiento,
            CONCAT('ENT', t1.id_entrada) AS folio,
            t1.fecha_creacion,
            t1.id_entrada AS sort_id, -- Añadimos ID para ordenación secundaria
            a.nombre AS articulo,
            t1.cantidad,
            sd.nombre_comercial AS sede,
            us.nombre AS usuario,
            t1.observaciones,
            '' AS recibe
        FROM 
            tbl_entradas t1
        JOIN tbl_almarticulos a ON t1.id_almarticulo = a.id_almarticulo
        JOIN tbl_sedes sd ON t1.id_sede = sd.id_sede
        JOIN tbl_usuarios us ON t1.id_usuario = us.id_usuario
        {$where_entradas}
    ";


    // --- Parte 2: Consultar Salidas (Usa alias t2) ---
    $where_salidas = str_replace('TABLE_ALIAS.', 't2.', $where_date);
    
    if ($is_folio_filter_active && $tipo_movimiento == 'salida') {
        $where_salidas .= " AND t2.id_salida = ?"; // Nuevo ? para el ID de salida
    }

    $sql_salidas = "
        SELECT 
            'SALIDA' AS tipo_movimiento,
            CONCAT('SAL', t2.id_salida) AS folio,
            t2.fecha_creacion,
            t2.id_salida AS sort_id, -- Añadimos ID para ordenación secundaria
            a.nombre AS articulo,
            (t2.cantidad * -1) AS cantidad, 
            sd.nombre_comercial AS sede,
            us.nombre AS usuario,
            t2.observaciones,
            t2.recibe
        FROM 
            tbl_salidas t2
        JOIN tbl_almarticulos a ON t2.id_almarticulo = a.id_almarticulo
        JOIN tbl_sedes sd ON t2.id_sede = sd.id_sede
        JOIN tbl_usuarios us ON t2.id_usuario = us.id_usuario
        {$where_salidas}
    ";


    // Construir la consulta final y el array de parámetros
    if ($tipo_movimiento == 'entrada') {
        $sql = "{$sql_entradas}";
        $params = [$fecha_inicio, $fecha_fin];
        if ($is_folio_filter_active) {
            $params[] = $folio_id;
        }
    } elseif ($tipo_movimiento == 'salida') {
        $sql = "{$sql_salidas}";
        $params = [$fecha_inicio, $fecha_fin];
        if ($is_folio_filter_active) {
            $params[] = $folio_id;
        }
    } else { // 'todos'
        $sql = " {$sql_entradas} UNION ALL {$sql_salidas} ";
        // El UNION requiere que los 2 parámetros de fecha se repitan por cada parte del UNION
        $params = [$fecha_inicio, $fecha_fin, $fecha_inicio, $fecha_fin];
    }
    
    // Añadir el ORDER BY final, usando el ID como desempate (sort_id DESC)
    $sql .= " ORDER BY fecha_creacion DESC, sort_id DESC";


    $stmt = $pdo->prepare($sql);
    // Ejecutar la consulta pasando el array de parámetros
    $stmt->execute($params);
    $movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos al cargar movimientos: " . $e->getMessage() . "</p>";
    }
}

// Función para formatear la fecha a un formato más legible
function format_timestamp($timestamp) {
    if (!$timestamp) return '';
    return date('d/M/Y H:i', strtotime($timestamp));
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Reporte de Movimientos de Almacén - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Base (Copiados del ejemplo) */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        .welcome-text { text-decoration: none; color: #046240; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        /* FIN Estilos Base */

        /* INICIO Estilos para la tabla de Movimientos y Filtros */
        .data-table {
            width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 0.9em; min-width: 900px; 
        }
        .data-table thead tr {
            background-color: #34495e; color: white; text-align: left; font-weight: bold; border-bottom: 2px solid #2c3e50;
        }
        .data-table th, .data-table td {
            padding: 10px 15px; border-bottom: 1px solid #dddddd; vertical-align: top;
        }
        .data-table tbody tr:nth-of-type(even) { background-color: #f7f7f7; }
        .cantidad-entrada { color: #2ecc71; font-weight: bold; text-align: right; } /* Verde */
        .cantidad-salida { color: #e74c3c; font-weight: bold; text-align: right; } /* Rojo */
        
        .filter-control {
            margin: 20px 0;
            display: flex;
            flex-wrap: wrap; 
            align-items: center;
            gap: 20px; /* Espacio entre los grupos principales */
            background-color: #ecf0f1;
            padding: 15px;
            border-radius: 6px;
        }
        .filter-group {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .filter-group-combined {
            /* Contenedor para Folio + Fechas, simulando un único "control" */
            display: flex;
            gap: 15px; 
            padding: 0 10px; /* Separación visual del grupo de Tipo */
            border-left: 1px solid #bdc3c7; 
        }
        .filter-control label {
            font-weight: bold;
            color: #34495e;
            flex-shrink: 0;
        }
        .filter-control select, .filter-control input[type="date"], .filter-control input[type="text"], .filter-control button {
            padding: 8px 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 1em;
        }
        .filter-control button {
            background-color: #046240;
            color: white;
            border: none;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .filter-control button:hover {
            background-color: #034C32;
        }
    </style>
    <script>
        function applyFilter() {
            const tipo = document.getElementById('tipo-movimiento').value;
            const folio = document.getElementById('folio-filter').value;
            const fecha_inicio = document.getElementById('fecha-inicio').value;
            const fecha_fin = document.getElementById('fecha-fin').value;

            // Construir la URL con los filtros
            let url = '<?php echo $pagina_actual; ?>?';
            
            url += 'tipo=' + tipo;
            url += '&folio=' + folio;
            url += '&fecha_inicio=' + fecha_inicio;
            url += '&fecha_fin=' + fecha_fin;

            window.location.href = url;
        }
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
            <h4>Reporte de Movimientos de Almacén</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de error de base de datos o de proceso ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-exchange-alt"></i> Movimientos (Entradas/Salidas)</h1>

        <div class="filter-control">
            <div class="filter-group">
                <label for="tipo-movimiento"><i class="fas fa-sign-in-alt"></i> Tipo:</label>
                <select id="tipo-movimiento">
                    <option value="todos" <?php echo ($tipo_movimiento == 'todos' && empty($folio_filtro)) ? 'selected' : ''; ?>>Todos</option>
                    <option value="entrada" <?php echo ($tipo_movimiento == 'entrada') ? 'selected' : ''; ?>>Entradas</option>
                    <option value="salida" <?php echo ($tipo_movimiento == 'salida') ? 'selected' : ''; ?>>Salidas</option>
                </select>
            </div>
            
             <div class="filter-group-combined">
                 <div class="filter-group">
                    <label for="folio-filter"><i class="fas fa-barcode"></i> Folio:</label>
                    <input type="text" id="folio-filter" value="<?php echo htmlspecialchars($folio_filtro); ?>" placeholder="Ej: 2 o ENT2">
                 </div>

                 <div class="filter-group">
                     <label for="fecha-inicio"><i class="fas fa-calendar-alt"></i> Desde:</label>
                     <input type="date" id="fecha-inicio" value="<?php echo htmlspecialchars($fecha_inicio); ?>">
                 </div>
                 <div class="filter-group">
                     <label for="fecha-fin">Hasta:</label>
                     <input type="date" id="fecha-fin" value="<?php echo htmlspecialchars($fecha_fin); ?>">
                 </div>
             </div>
            
            <button onclick="applyFilter()"><i class="fas fa-search"></i> Aplicar Filtros</button>
        </div>
        
        <?php if (count($movimientos) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th class="col-tipo">Tipo</th>
                        <th>Folio</th>
                        <th>Fecha y Hora</th>
                        <th>Sede</th>
                        <th>Artículo</th>
                        <th class="col-cantidad" style="text-align: right;">Cantidad</th>
                        <th>Registró</th>
                        <th>Observaciones / Recibe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    foreach ($movimientos as $mov): 
                        $es_entrada = ($mov['tipo_movimiento'] == 'ENTRADA');
                        $cantidad_class = $es_entrada ? 'cantidad-entrada' : 'cantidad-salida';
                        $cantidad_simbolo = $es_entrada ? '+' : '';
                    ?>
                        <tr>
                            <td><?php echo $mov['tipo_movimiento']; ?></td>
                            <td><?php echo htmlspecialchars($mov['folio']); ?></td>
                            <td><?php echo format_timestamp($mov['fecha_creacion']); ?></td>
                            <td><?php echo htmlspecialchars($mov['sede']); ?></td>
                            <td><?php echo htmlspecialchars($mov['articulo']); ?></td>
                            <td class="<?php echo $cantidad_class; ?>">
                                <?php echo $cantidad_simbolo . number_format(abs((float)$mov['cantidad']), 2); ?>
                            </td>
                            <td><?php echo htmlspecialchars($mov['usuario']); ?></td>
                            <td>
                                <?php 
                                    // Muestra Observaciones para Entrada y Nombre del que Recibe para Salida
                                    if ($es_entrada) {
                                        echo 'Obs: ' . htmlspecialchars($mov['observaciones']);
                                    } else {
                                        echo 'Recibe: ' . htmlspecialchars($mov['recibe']);
                                    }
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No se encontraron movimientos con los filtros seleccionados.</p>
        <?php endif; ?>

    </div>

</body>
</html>