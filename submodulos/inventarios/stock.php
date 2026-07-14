<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL para Stock (Inventarios).
$id_submodulo_actual = 23; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php'; 
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$pagina_actual = "stock.php"; 

// Variables de estado y datos
$stock_total = []; 
$sedes = []; 
$id_sede_seleccionada = 0; // 0 significa "Todos"
$mensaje = "";


// =======================================================
// 2. LÓGICA DE PROCESAMIENTO
// =======================================================

// --- 2.1 Capturar y Sanear el Filtro de Sede ---
if (isset($_GET['id_sede'])) {
    $id_sede_seleccionada = filter_input(INPUT_GET, 'id_sede', FILTER_VALIDATE_INT);
    if ($id_sede_seleccionada === false || $id_sede_seleccionada === null) {
        $id_sede_seleccionada = 0;
    }
}


// --- 2.2 Cargar Catálogo de Sedes (Para el filtro desplegable) ---
try {
    $sql_sedes = "SELECT id_sede, nombre_comercial AS nombre FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
    $stmt_sedes = $pdo->query($sql_sedes);
    $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);
    
} catch (\PDOException $e) {
    $mensaje = "<p class='error-message'>❌ Error al cargar sedes para el filtro: " . $e->getMessage() . "</p>";
}


// --- 2.3 Consulta Principal (READ) - Stock Actual ---
try {
    // La consulta no requiere cambios, solo la forma en que se presentan los datos.
    $sql = "
        SELECT 
            s.id_stock,
            s.stock,
            sd.nombre_comercial AS sede,
            a.nombre AS articulo
        FROM 
            tbl_stock s
        JOIN 
            tbl_sedes sd ON s.id_sede = sd.id_sede
        JOIN 
            tbl_almarticulos a ON s.id_almarticulo = a.id_almarticulo
        WHERE
            s.stock != 0 " . 
            ($id_sede_seleccionada > 0 ? "AND s.id_sede = :id_sede_filtro" : "") . "
        ORDER BY 
            a.nombre ASC, sd.nombre_comercial ASC 
    ";
    
    $stmt = $pdo->prepare($sql);

    if ($id_sede_seleccionada > 0) {
        $stmt->bindParam(':id_sede_filtro', $id_sede_seleccionada, PDO::PARAM_INT);
    }

    $stmt->execute();
    $stock_total = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar el stock. " . $e->getMessage() . "</p>";
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Stock Actual de Almacén - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Base */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        .welcome-text { text-decoration: none; color: #3498db; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        /* FIN Estilos Base */

        /* INICIO Estilos para la tabla de Stock */
        .data-table {
            width: 100%;
            border-collapse: collapse; 
            margin-top: 15px;
            font-size: 0.9em;
            min-width: 600px; 
        }

        .data-table thead tr {
            background-color: #34495e; 
            color: white; 
            text-align: left;
            font-weight: bold;
            border-bottom: 2px solid #2c3e50;
        }

        .data-table th {
            padding: 12px 15px; 
        }

        .data-table td {
            padding: 10px 15px; 
            border-bottom: 1px solid #dddddd; 
            vertical-align: top;
        }

        .data-table tbody tr:nth-of-type(even) {
            background-color: #f7f7f7; 
        }

        .data-table tbody tr:hover {
            background-color: #ecf0f1; 
            cursor: default;
            box-shadow: 0 0 5px rgba(0, 0, 0, 0.05);
        }

        /* ---------------------------------------------------- */
        /* ESTILOS ESPECÍFICOS SOLICITADOS (ORDEN: 1. Stock, 2. Artículo, 3. Sede) */
        
        /* Columna Stock Actual (Columna 1) - Alineación Derecha, Color Condicional */
        .data-table td:nth-child(1) {
            text-align: right; 
            font-weight: bold;
            font-size: 1.1em;
            width: 25%; /* Ajuste de ancho */
        }
        
        /* Columna Artículo (Columna 2) - Alineación Izquierda */
        .data-table td:nth-child(2) {
            text-align: left; 
            width: 50%; /* Ajuste de ancho */
        }

        /* Columna Sede (Columna 3) - Alineación Izquierda */
        .data-table td:nth-child(3) {
            text-align: left; 
            width: 25%; /* Ajuste de ancho */
        }

        /* Clase para stock positivo o cero */
        .stock-positivo {
            color: #2ecc71; /* Verde */
        }
        /* Clase para stock negativo */
        .stock-negativo {
            color: #e74c3c; /* Rojo */
        }
        /* ---------------------------------------------------- */
        
        /* Estilos para el filtro */
        .filter-control {
            margin: 20px 0;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .filter-control label {
            font-weight: bold;
            color: #34495e;
            flex-shrink: 0;
        }
        .filter-control select {
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 1em;
            max-width: 300px;
        }
    </style>
    <script>
        function applyFilter() {
            const select = document.getElementById('sede-filter');
            const id_sede = select.value;
            
            // Construir la URL con el filtro
            let url = '<?php echo $pagina_actual; ?>';
            if (id_sede > 0) {
                url += '?id_sede=' + id_sede;
            } else {
                // Si es 'todos', quitamos el parámetro de la URL
                url = '<?php echo $pagina_actual; ?>';
            }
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
            <h4>Stock Actual de Almacén</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de error de base de datos o de proceso ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-cubes"></i> Stock Actual por Sede</h1>

        <div class="filter-control">
            <label for="sede-filter"><i class="fas fa-filter"></i> Filtrar por Sede:</label>
            <select id="sede-filter" onchange="applyFilter()">
                <option value="0">Todos</option>
                <?php foreach ($sedes as $sede): ?>
                    <option 
                        value="<?php echo htmlspecialchars($sede['id_sede']); ?>" 
                        <?php echo ($id_sede_seleccionada == $sede['id_sede']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($sede['nombre']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <?php if (count($stock_total) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 25%; text-align: right;">Stock Actual</th>
                        <th style="width: 50%;">Artículo</th>
                        <th style="width: 25%;">Sede</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    foreach ($stock_total as $stock_item): 
                        $stock_value = (float)$stock_item['stock'];
                        // Determinar la clase CSS basada en el valor del stock
                        $stock_class = ($stock_value >= 0) ? 'stock-positivo' : 'stock-negativo';
                    ?>
                        <tr>
                            <td class="<?php echo $stock_class; ?>">
                                <?php echo number_format($stock_value, 2); ?>
                            </td>
                            
                            <td><?php echo htmlspecialchars($stock_item['articulo']); ?></td>
                            
                            <td><?php echo htmlspecialchars($stock_item['sede']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No se encontró stock activo con el filtro seleccionado.</p>
        <?php endif; ?>

    </div>

</body>
</html>