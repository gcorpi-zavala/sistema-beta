<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL para Transferencias (Inventarios).
$id_submodulo_actual = 23; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$pagina_actual = "transferencias.php";

// Variables de estado y datos
$movimientos = []; // <--- CAMBIO: Ahora consultaremos ENTRADAS y SALIDAS
$sedes = []; 
$areas = []; 
$articulos_activos = []; 

$mensaje = "";
$modo_nuevo = false; 
$mensaje_modal = ""; 

// Inicializar variables para el formulario de nueva transferencia
$id_sede_origen_nueva = '';
$id_sede_destino_nueva = '';
$id_area_destino_nueva = '';
$observaciones_encabezado = '';
$detalles_persistencia = [];


// =======================================================
// 2. LÓGICA DE PROCESAMIENTO
// =======================================================

// --- 2.1 Cargar Datos de Catálogo ---
try {
    // Sedes
    $sql_sedes = "SELECT id_sede, nombre_comercial AS nombre FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
    $stmt_sedes = $pdo->query($sql_sedes);
    $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);

    // Áreas
    $sql_areas = "SELECT id_area, area AS nombre FROM tbl_areas WHERE activo = 1 ORDER BY area ASC";
    $stmt_areas = $pdo->query($sql_areas);
    $areas = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);

    // Artículos Activos
    $sql_articulos = "SELECT id_almarticulo, nombre FROM tbl_almarticulos WHERE activo = 1 ORDER BY nombre ASC";
    $stmt_articulos = $pdo->query($sql_articulos);
    $articulos_activos = $stmt_articulos->fetchAll(PDO::FETCH_ASSOC);
    
    // Mapear sedes para uso interno (obtener nombre por ID)
    $sedes_map = array_column($sedes, 'nombre', 'id_sede');

} catch (\PDOException $e) {
    $mensaje = "<p class='error-message'>❌ Error al cargar catálogos: " . $e->getMessage() . "</p>";
}


// --- 2.2 Procesamiento de "Registrar Nueva Transferencia" ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_nuevo']) && $_POST['accion_nuevo'] == 'crear_transferencia_multiple') {
    
    // 1. Capturar y sanear datos
    $id_sede_origen_nueva = filter_input(INPUT_POST, 'id_sede_origen', FILTER_VALIDATE_INT);
    $id_sede_destino_nueva = filter_input(INPUT_POST, 'id_sede_destino', FILTER_VALIDATE_INT);
    $id_area_destino_nueva = filter_input(INPUT_POST, 'id_area_destino', FILTER_VALIDATE_INT);
    $detalles = $_POST['detalle'] ?? [];
    $observaciones_encabezado = trim(filter_input(INPUT_POST, 'observaciones_encabezado', FILTER_SANITIZE_STRING));
    
    $nombre_sede_destino = $sedes_map[$id_sede_destino_nueva] ?? 'Desconocida';
    $nombre_sede_origen = $sedes_map[$id_sede_origen_nueva] ?? 'Desconocida';
    
    // 2. Validación
    if (!$id_sede_origen_nueva || !$id_sede_destino_nueva || !$id_area_destino_nueva || empty($detalles)) {
        $mensaje_modal = "<p class='error-message'>❌ La Sede Origen, Sede Destino, Área Destino son obligatorias, y debes agregar al menos un artículo a la transferencia.</p>";
        $modo_nuevo = true; 
    } elseif ($id_sede_origen_nueva == $id_sede_destino_nueva) {
        $mensaje_modal = "<p class='error-message'>❌ Error: La Sede Origen y la Sede Destino no pueden ser la misma.</p>";
        $modo_nuevo = true; 
    } else {
        try {
            
            // 3. Lógica del Conteo (AHORA ELIMINADA, utilizaremos los IDs de inserción)
            // Ya no es necesario calcular un nuevo conteo/folio, usaremos el ID generado.

            // 4. Inserción de todos los detalles en una sola transacción
            $pdo->beginTransaction();
            
            // --- MODIFICACIÓN 1: Eliminado 'conteo' de la cláusula INSERT de tbl_salidas ---
            $sql_insert_salida = "
                INSERT INTO tbl_salidas 
                (id_sede, id_area, id_usuario, id_almarticulo, cantidad, recibe, observaciones) 
                VALUES (?, ?, ?, ?, ?, ?, ?)"; 
            
            // --- MODIFICACIÓN 2: Eliminado 'conteo' de la cláusula INSERT de tbl_entradas ---
            $sql_insert_entrada = "
                INSERT INTO tbl_entradas 
                (id_sede, id_area, id_usuario, id_almarticulo, cantidad, observaciones) 
                VALUES (?, ?, ?, ?, ?, ?)"; 
            
            $stmt_insert_salida = $pdo->prepare($sql_insert_salida);
            $stmt_insert_entrada = $pdo->prepare($sql_insert_entrada);
            $total_articulos_insertados = 0;
            
            // Variables para persistir los IDs y mostrarlos al final. Se inicializan a 0.
            $last_id_salida_origen = 0;
            $last_id_entrada_destino = 0;

            foreach ($detalles as $detalle) {
                $id_articulo = filter_var($detalle['id_almarticulo'], FILTER_VALIDATE_INT);
                $cantidad = filter_var($detalle['cantidad'], FILTER_VALIDATE_FLOAT);
                
                // Validación estricta por detalle
                if ($id_articulo > 0 && $cantidad > 0) {
                    
                    // =======================================================
                    // 4a. VERIFICACIÓN DE STOCK EN ORIGEN (CRUCIAL)
                    // =======================================================
                    $sql_check_stock = "SELECT stock FROM tbl_stock WHERE id_sede = :id_sede AND id_almarticulo = :id_almarticulo";
                    $stmt_check = $pdo->prepare($sql_check_stock);
                    $stmt_check->execute([
                        ':id_sede' => $id_sede_origen_nueva,
                        ':id_almarticulo' => $id_articulo
                    ]);
                    $current_stock = $stmt_check->fetchColumn();

                    $articulo_nombre = array_column($articulos_activos, 'nombre', 'id_almarticulo')[$id_articulo] ?? 'Artículo Desconocido';
                    $stock_disponible = ($current_stock === false) ? 0 : (float)$current_stock;
                    
                    if ($stock_disponible < $cantidad) {
                        // Stock insuficiente o inexistente, abortar la transacción
                        $pdo->rollBack();
                        
                        if ($current_stock === false) {
                            // Caso 1: El artículo NO EXISTE en tbl_stock para esta sede. (Respuesta al usuario)
                            $mensaje_modal = "<p class='error-message'>❌ Error de inventario en Origen: El artículo **{$articulo_nombre}** no existe en el inventario de la sede **{$nombre_sede_origen}**.</p>";
                        } else {
                            // Caso 2: El artículo existe, pero no hay suficiente stock.
                            $mensaje_modal = "<p class='error-message'>❌ Error de stock: El artículo **{$articulo_nombre}** requiere {$cantidad}, pero solo hay {$stock_disponible} disponible en **{$nombre_sede_origen}**.</p>";
                        }
                        
                        $modo_nuevo = true;
                        // Recargar los detalles para persistencia
                        $detalles_persistencia = $detalles;
                        $observaciones_encabezado = $_POST['observaciones_encabezado'] ?? ''; 
                        break; // Salir del foreach
                    }
                    
                    // Si hay stock, procedemos a insertar y actualizar

                    // 4b. Insertar en tbl_salidas (ORIGEN)
                    // --- MODIFICACIÓN 3: Eliminado el argumento $new_conteo_salida del array de execute ---
                    if ($stmt_insert_salida->execute([
                        $id_sede_origen_nueva, 
                        $id_area_destino_nueva, 
                        $id_usuario_logueado, 
                        $id_articulo, 
                        $cantidad, 
                        $nombre_sede_destino, 
                        "TRANSFERENCIA A {$nombre_sede_destino}. " . $observaciones_encabezado 
                    ])) {
                        
                        // Capturar el ID de la salida (que ahora es el único identificador)
                        $last_id_salida_origen = $pdo->lastInsertId();
                        
                        // 4c. Insertar en tbl_entradas (DESTINO)
                        // --- MODIFICACIÓN 4: Eliminado el argumento $new_conteo_entrada del array de execute y ajustado la observación ---
                        if ($stmt_insert_entrada->execute([
                            $id_sede_destino_nueva, 
                            $id_area_destino_nueva, 
                            $id_usuario_logueado, 
                            $id_articulo, 
                            $cantidad, 
                            "TRANSFERENCIA DESDE {$nombre_sede_origen}. ID Salida Origen: {$last_id_salida_origen}. " . $observaciones_encabezado 
                        ])) {
                            $last_id_entrada_destino = $pdo->lastInsertId();
                            $total_articulos_insertados++;

                            // =======================================================
                            // 5. Lógica de Actualización de Stock (Estado Actual)
                            // =======================================================
                            
                            // 5a. [ORIGEN] Restar Stock (Ya validamos que es suficiente)
                            $sql_update_origen = "
                                UPDATE tbl_stock 
                                SET stock = stock - :cantidad
                                WHERE id_sede = :id_sede AND id_almarticulo = :id_almarticulo";
                            $stmt_update_origen = $pdo->prepare($sql_update_origen);
                            $stmt_update_origen->execute([
                                ':cantidad' => $cantidad,
                                ':id_sede' => $id_sede_origen_nueva,
                                ':id_almarticulo' => $id_articulo
                            ]);


                            // 5b. [DESTINO] Sumar Stock (UPSERT)
                            // Intenta actualizar
                            $sql_update_destino = "
                                UPDATE tbl_stock 
                                SET stock = stock + :cantidad
                                WHERE id_sede = :id_sede AND id_almarticulo = :id_almarticulo";
                            $stmt_update_destino = $pdo->prepare($sql_update_destino);
                            $stmt_update_destino->execute([
                                ':cantidad' => $cantidad,
                                ':id_sede' => $id_sede_destino_nueva,
                                ':id_almarticulo' => $id_articulo
                            ]);

                            // Si no se actualizó ninguna fila (stock no existía en destino), inserta
                            if ($stmt_update_destino->rowCount() === 0) {
                                $sql_insert_destino = "
                                    INSERT INTO tbl_stock (id_sede, id_almarticulo, stock) 
                                    VALUES (:id_sede, :id_almarticulo, :cantidad)";
                                $stmt_insert_destino = $pdo->prepare($sql_insert_destino);
                                $stmt_insert_destino->execute([
                                    ':id_sede' => $id_sede_destino_nueva,
                                    ':id_almarticulo' => $id_articulo,
                                    ':cantidad' => $cantidad
                                ]);
                            }
                        }
                    }
                } else {
                    // Si un detalle falla la validación, abortamos la transacción y reportamos.
                    $pdo->rollBack();
                    $mensaje_modal = "<p class='error-message'>❌ Error de validación: La cantidad o el artículo de un detalle no es válido.</p>";
                    $modo_nuevo = true;
                    // Recargar los detalles para persistencia
                    $detalles_persistencia = $detalles;
                    $observaciones_encabezado = $_POST['observaciones_encabezado'] ?? ''; 
                    break; // Salir del foreach
                }
            }
            
            // Si todo salió bien y se insertó al menos 1 artículo
            if ($total_articulos_insertados > 0 && $modo_nuevo === false) {
                $pdo->commit();
                // --- MODIFICACIÓN 5: La redirección usa el último ID de salida y entrada para el mensaje de éxito ---
                header("Location: {$pagina_actual}?status=created&id_salida=" . $last_id_salida_origen . "&id_entrada=" . $last_id_entrada_destino . "&qty=" . $total_articulos_insertados);
                exit();
            } elseif ($modo_nuevo === false) {
                    // Si se entró aquí, ningún detalle pasó la validación.
                $pdo->rollBack();
                $mensaje_modal = "<p class='error-message'>❌ Error: Ningún artículo en la lista de detalles pudo ser validado y transferido.</p>";
                $modo_nuevo = true;
            }
            
        } catch (\PDOException $e) {
            $pdo->rollBack();
            $mensaje_modal = "<p class='error-message'>❌ Error de base de datos al registrar: " . $e->getMessage() . "</p>";
            $modo_nuevo = true;
        }
    }
    
    // Persistencia de los detalles si hay un error de validación 
    if ($modo_nuevo && empty($detalles_persistencia)) {
        foreach ($detalles as $detalle) {
            if (isset($detalle['id_almarticulo']) && isset($detalle['cantidad'])) {
                $detalles_persistencia[] = [
                    'id_almarticulo' => filter_var($detalle['id_almarticulo'], FILTER_VALIDATE_INT),
                    'cantidad' => filter_var($detalle['cantidad'], FILTER_VALIDATE_FLOAT),
                ];
            }
        }
    }
}


// --- 2.3 Cargar Datos para Nuevo (Activa Modal - Botón "Nueva Transferencia") ---
if (isset($_GET['accion']) && $_GET['accion'] == 'nuevo') {
    $modo_nuevo = true;
    if (empty($detalles_persistencia)) {
        // Inicializar con un detalle vacío si es el primer acceso
        $detalles_persistencia[] = ['id_almarticulo' => '', 'cantidad' => ''];
    }
}


// --- 2.4 Mostrar Mensajes de Éxito/Fallo por Redirección ---
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'created' && isset($_GET['id_salida']) && isset($_GET['id_entrada']) && isset($_GET['qty'])) {
        $id_salida = htmlspecialchars(urldecode($_GET['id_salida']));
        $id_entrada = htmlspecialchars(urldecode($_GET['id_entrada']));
        $qty = htmlspecialchars(urldecode($_GET['qty']));
        // --- MODIFICACIÓN 6: Mensaje de éxito usa ID Salida/Entrada en lugar de Folio/Conteo ---
        $mensaje = "<p class='exito-message'>✅ Transferencia registrada con éxito. Se movieron **{$qty} artículos**. ID Salida Origen: **{$id_salida}**, ID Entrada Destino: **{$id_entrada}**.</p>"; 
    }
}


// --- 2.5 Consulta Principal (READ) - Historial de Movimientos de Transferencia ---
$where_clause = "s.observaciones LIKE 'TRANSFERENCIA A%'";
if (isset($_GET['buscar']) && !empty($_GET['buscar'])) {
    $termino = "%" . trim($_GET['buscar']) . "%";
    // Si la búsqueda es numérica (posiblemente un ID), la priorizamos
    // --- MODIFICACIÓN 7: Búsqueda por ID Salida en lugar de conteo ---
    if (is_numeric(trim($_GET['buscar']))) {
        $where_clause .= " AND (s.id_salida = " . intval(trim($_GET['buscar'])) . " OR a.nombre LIKE :termino)";
    } else {
        $where_clause .= " AND (a.nombre LIKE :termino OR sd_ori.nombre_comercial LIKE :termino OR s.recibe LIKE :termino OR u.nombre LIKE :termino OR s.observaciones LIKE :termino)";
    }
}

try {
    $sql = "
        SELECT 
            s.id_salida,
            a.nombre AS articulo,
            sd_ori.nombre_comercial AS sede_origen,
            s.recibe AS sede_destino_nombre,
            ar.area AS area_destino, 
            u.nombre AS usuario,
            s.cantidad,
            s.id_salida AS folio_origen,
            s.fecha_creacion,
            s.observaciones
        FROM 
            tbl_salidas s
        JOIN 
            tbl_almarticulos a ON s.id_almarticulo = a.id_almarticulo
        JOIN 
            tbl_sedes sd_ori ON s.id_sede = sd_ori.id_sede
        JOIN 
            tbl_areas ar ON s.id_area = ar.id_area
        JOIN 
            tbl_usuarios u ON s.id_usuario = u.id_usuario
        WHERE
            {$where_clause}
        ORDER BY 
            s.fecha_creacion DESC
        LIMIT 50 
    ";
    
    $stmt = $pdo->prepare($sql);
    if (isset($termino)) {
        // Enlazar solo si se usó el término de búsqueda en la consulta
        if (!is_numeric(trim($_GET['buscar']))) {
             $stmt->bindParam(':termino', $termino);
        } else {
            // Si es numérico, solo se enlaza una vez si se usa la cláusula LIKE
            $stmt->bindParam(':termino', $termino);
        }
    }
    
    // Si se usó el término de búsqueda numérico, necesitamos re-enlazar si se repite.
    if (isset($termino) && is_numeric(trim($_GET['buscar']))) {
        // Simplemente ejecutamos sin re-enlazar si el conteo es lo primero y no se usa :termino para el conteo
        $stmt->execute();
    } else {
         $stmt->execute();
    }
    
    $movimientos = $stmt->fetchAll(PDO::FETCH_ASSOC); 
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar el historial de transferencias. " . $e->getMessage() . "</p>";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Registro de Transferencias de Almacén - Grupo Corpi de México</title>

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
        .exito-message { color: white; background-color: #f39c12; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; } 
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .btn-crear { display: inline-block; background-color: #f39c12; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; border: none; cursor: pointer; } 
        .btn-crear:hover { background-color: #e67e22; }
        /* FIN Estilos Base */

        /* INICIO Estilos para la tabla de Historial de Transferencias */
        .data-table {
            width: 100%;
            border-collapse: collapse; 
            margin-top: 15px;
            font-size: 0.9em;
            min-width: 1100px; 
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
            vertical-align: middle;
        }

        .data-table tbody tr {
            border-top: 1px solid #f3f3f3; 
        }

        .data-table tbody tr:nth-of-type(even) {
            background-color: #f7f7f7; 
        }

        .data-table tbody tr:hover {
            background-color: #ecf0f1; 
            cursor: default;
            box-shadow: 0 0 5px rgba(0, 0, 0, 0.05);
        }

        .data-table td:nth-child(8) {
            color: #3498db;
            font-weight: bold;
        }

        .data-table td:nth-child(6) {
            text-align: right;
            font-weight: bold;
            color: #f39c12; 
        }

        .data-table td:nth-child(10) {
            max-width: 150px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        /* FIN Estilos para la tabla de Historial de Transferencias */


        /* Estilos Modal (Ventana Flotante) */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background-color: rgba(0, 0, 0, 0.7); z-index: 1050;
            display: flex; justify-content: center; align-items: center;
        }

        .modal-content {
            background-color: white; padding: 30px; border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3); max-width: 650px; 
            width: 90%; position: relative; text-align: left;
            max-height: 90vh; 
            overflow-y: auto; 
        }

        .form-modal label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-modal select, 
        .form-modal input[type="number"], 
        .form-modal textarea { 
            width: 100%; padding: 12px; margin-bottom: 15px; 
            border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; 
            font-size: 1em; 
        }

        /* Contenedor de las dos sedes */
        .sede-selection-group {
            display: flex;
            gap: 20px;
        }

        .sede-selection-group > div {
            flex-basis: 50%;
        }

        .sede-selection-group select {
            width: 100%;
        }
        
        .btn-guardar-modal { background-color: #f39c12; color: white; } 
        .btn-guardar-modal:hover { background-color: #e67e22; }

        /* Estilos de detalle omitidos por ser idénticos a los anteriores */
        .detalle-section { border: 1px solid #ddd; padding: 15px; margin-top: 20px; border-radius: 4px; }
        .detalle-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .detalle-table th, .detalle-table td { padding: 8px; text-align: left; vertical-align: top; }
        .detalle-table th { background-color: #f2f2f2; }
        .detalle-table input[type="number"] { padding: 5px; }
        .detalle-table select { padding: 5px; width: 100%; }
        .detalle-table .input-cantidad { width: 80px; }
        .detalle-list-container { max-height: 300px; overflow-y: auto; border: 1px solid #eee; margin-bottom: 10px; }
        .btn-remove { background-color: #e74c3c; color: white; border: none; padding: 5px 10px; border-radius: 3px; cursor: pointer; font-weight: bold; transition: background-color 0.2s; }
        .btn-remove:hover { background-color: #c0392b; }
        .btn-add-detalle { background-color: #3498db; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-weight: bold; transition: background-color 0.2s; margin-top: 10px; }
        .btn-add-detalle:hover { background-color: #2980b9; }
        .modal-buttons { display: flex; justify-content: space-between; gap: 10px; margin-top: 20px; }
        .btn-guardar-modal, .btn-cancelar-modal { flex-grow: 1; padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; transition: background-color 0.2s; font-size: 1em; text-align: center; display: block; }
        .btn-cancelar-modal { background-color: #95a5a6; color: white; text-decoration: none; line-height: normal; }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }
        .detalle-row td { border-bottom: 1px solid #eee; }
        .detalle-row:last-child td { border-bottom: none; }
    </style>
    <script>
        function openNewModal() {
            window.location.href = '<?php echo $pagina_actual; ?>?accion=nuevo';
        }
        function closeNewModal() {
            const url = new URL(window.location.href);
            url.searchParams.delete('accion');
            url.searchParams.delete('status');
            window.history.pushState({}, '', url.toString());
            document.getElementById('modal-nuevo').style.display = 'none';
        }
        
        let detalleCounter = 0;
        
        document.addEventListener('DOMContentLoaded', () => {
            detalleCounter = document.querySelectorAll('.detalle-row').length;
            
            <?php if ($modo_nuevo): ?>
                document.getElementById('modal-nuevo').style.display = 'flex';
            <?php endif; ?>
            
            const btnAdd = document.getElementById('btn-add-detalle');
            if (btnAdd) {
                btnAdd.addEventListener('click', addDetalleRow);
            }

            document.querySelectorAll('.btn-remove').forEach(btn => {
                btn.addEventListener('click', removeDetalleRow);
            });
        });

        function removeDetalleRow(event) {
            const row = event.target.closest('.detalle-row');
            if (row) {
                row.remove();
            }
        }

        function addDetalleRow() {
            const container = document.getElementById('detalles-container'); 
            const newRow = document.createElement('tr');
            newRow.classList.add('detalle-row');
            
            const index = detalleCounter++;

            newRow.innerHTML = `
                <td style="width: 50%;">
                    <select name="detalle[${index}][id_almarticulo]" required class="select-with-scroll">
                        <option value="">Seleccione Artículo *</option>
                        <?php foreach ($articulos_activos as $articulo): ?>
                            <option value="<?php echo htmlspecialchars($articulo['id_almarticulo']); ?>">
                                <?php echo htmlspecialchars($articulo['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <td style="width: 20%;">
                    <input type="number" name="detalle[${index}][cantidad]" step="0.01" min="0.01" required class="input-cantidad">
                </td>
                <td style="width: 10%; text-align: center;">
                    <button type="button" class="btn-remove">X</button>
                </td>
            `;

            container.appendChild(newRow);
            newRow.querySelector('.btn-remove').addEventListener('click', removeDetalleRow);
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
            <h4>Registro de Transferencias de Almacén</h4> 
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error (Solo los de redirección) ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-exchange-alt"></i> Historial de Transferencias (Salidas)</h1> 

        <button type="button" class="btn-crear" onclick="openNewModal()">
            <i class="fas fa-dolly"></i> Registrar Nueva Transferencia 
        </button>
        
        <?php if (count($movimientos) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID Salida</th>
                        <th>Fecha</th>
                        <th>Artículo</th>
                        <th>Sede Origen</th>
                        <th>Sede Destino</th>
                        <th style="text-align: right;">Cantidad</th>
                        <th>Área/Uso (Destino)</th>
                        <th style="text-align: center;">ID Salida</th> 
                        <th>Usuario Registra</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movimientos as $movimiento): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($movimiento['id_salida']); ?></td>
                            <td><?php echo date('Y-m-d H:i', strtotime($movimiento['fecha_creacion'])); ?></td>
                            <td><?php echo htmlspecialchars($movimiento['articulo']); ?></td>
                            <td><?php echo htmlspecialchars($movimiento['sede_origen']); ?></td>
                            <td><?php echo htmlspecialchars($movimiento['sede_destino_nombre']); ?></td>
                            <td style="text-align: right; font-weight: bold;"><?php echo number_format($movimiento['cantidad'], 2); ?></td>
                            <td><?php echo htmlspecialchars($movimiento['area_destino']); ?></td>
                            <td style="text-align: center; font-weight: bold; color: #3498db;"><?php echo htmlspecialchars($movimiento['folio_origen']); ?></td>
                            <td><?php echo htmlspecialchars($movimiento['usuario']); ?></td>
                            <td><?php echo htmlspecialchars($movimiento['observaciones'] ?: '-'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay transferencias registradas (No se encontraron salidas con el marcador "TRANSFERENCIA A").</p>
        <?php endif; ?>

    </div>
    
    <div class="modal-overlay" id="modal-nuevo" style="display: none;">
        <div class="modal-content">
            <h2><i class="fas fa-dolly"></i> Registrar Nueva Transferencia</h2> 
            
            <?php echo $mensaje_modal; // Mostrar errores de validación/duplicidad aquí ?>
            
            <form method="POST" class="form-modal" action="<?php echo $pagina_actual; ?>">
                <input type="hidden" name="accion_nuevo" value="crear_transferencia_multiple">

                <div class="sede-selection-group">
                    <div>
                        <label for="id_sede_origen">Sede Origen <span style="color: #e74c3c;">*</span>:</label>
                        <select id="id_sede_origen" name="id_sede_origen" required autofocus>
                            <option value="">Seleccione Sede Origen</option>
                            <?php foreach ($sedes as $sede): ?>
                                <option value="<?php echo htmlspecialchars($sede['id_sede']); ?>" 
                                        <?php echo ($id_sede_origen_nueva == $sede['id_sede']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sede['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="id_sede_destino">Sede Destino <span style="color: #e74c3c;">*</span>:</label>
                        <select id="id_sede_destino" name="id_sede_destino" required>
                            <option value="">Seleccione Sede Destino</option>
                            <?php foreach ($sedes as $sede): ?>
                                <option value="<?php echo htmlspecialchars($sede['id_sede']); ?>" 
                                        <?php echo ($id_sede_destino_nueva == $sede['id_sede']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sede['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <label for="id_area_destino">Área Destino (en la Sede Destino) <span style="color: #e74c3c;">*</span>:</label>
                <select id="id_area_destino" name="id_area_destino" required>
                    <option value="">Seleccione un Área Destino</option>
                    <?php foreach ($areas as $area): ?>
                        <option value="<?php echo htmlspecialchars($area['id_area']); ?>" 
                                <?php echo ($id_area_destino_nueva == $area['id_area']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($area['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div class="detalle-section">
                    <h3><i class="fas fa-list"></i> Artículos a Transferir</h3>
                    
                    <div class="detalle-list-container">
                        <table class="detalle-table">
                            <thead>
                                <tr>
                                    <th style="width: 60%;">Artículo</th> 
                                    <th style="width: 20%;">Cantidad</th> 
                                    <th style="width: 10%;">Acción</th>
                                </tr>
                            </thead>
                            <tbody id="detalles-container">
                                <?php 
                                $index_counter = 0;
                                foreach ($detalles_persistencia as $detalle): 
                                    $id_articulo = htmlspecialchars($detalle['id_almarticulo'] ?? '');
                                    $cantidad = htmlspecialchars($detalle['cantidad'] ?? '');
                                ?>
                                <tr class="detalle-row">
                                    <td>
                                        <select name="detalle[<?php echo $index_counter; ?>][id_almarticulo]" required class="select-with-scroll">
                                            <option value="">Seleccione Artículo *</option>
                                            <?php foreach ($articulos_activos as $articulo): ?>
                                                <option value="<?php echo htmlspecialchars($articulo['id_almarticulo']); ?>"
                                                            <?php echo ($id_articulo == $articulo['id_almarticulo']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($articulo['nombre']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" name="detalle[<?php echo $index_counter; ?>][cantidad]" step="0.01" min="0.01" 
                                                    value="<?php echo $cantidad; ?>" required class="input-cantidad">
                                    </td>
                                    <td style="text-align: center;">
                                        <button type="button" class="btn-remove">X</button>
                                    </td>
                                </tr>
                                <?php 
                                $index_counter++;
                                endforeach; 
                                ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <button type="button" class="btn-add-detalle" id="btn-add-detalle">
                        <i class="fas fa-plus"></i> Agregar Otro Artículo
                    </button>

                </div>
                
                <label for="observaciones_encabezado">Observaciones Generales (Opcional):</label>
                <textarea id="observaciones_encabezado" name="observaciones_encabezado" rows="3" placeholder="Observaciones que aplican a toda esta transferencia."><?php echo htmlspecialchars($observaciones_encabezado); ?></textarea>
                
                <div class="modal-buttons">
                    <button type="submit" class="btn-guardar-modal">
                        <i class="fas fa-exchange-alt"></i> Registrar Transferencia(s)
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