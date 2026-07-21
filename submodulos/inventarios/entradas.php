<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL para Entradas (Inventarios).
$id_submodulo_actual = 22; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$pagina_actual = "entradas.php";

// Variables de estado y datos
$entradas = []; 
$sedes = []; 
$areas = []; 
$articulos_activos = []; 

$mensaje = "";
$modo_nuevo = false; 
$modo_editar = false; // <<< NUEVA VARIABLE
$edit_entrada_data = null; // <<< NUEVA VARIABLE
$mensaje_modal = ""; 

// Inicializar variables para el formulario de nueva entrada (para persistencia de datos en error)
$id_sede_nueva = '';
$id_area_nueva = '';
$observaciones_encabezado = '';
$detalles_persistencia = [];


// =======================================================
// 2. LÓGICA DE PROCESAMIENTO
// =======================================================

// --- 2.1 Cargar Datos de Catálogo (Para SELECTs del formulario) ---
try {
    // Sedes (Usar 'nombre_comercial' con alias 'nombre')
    $sql_sedes = "SELECT id_sede, nombre_comercial AS nombre FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
    $stmt_sedes = $pdo->query($sql_sedes);
    $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);

    // Áreas (Usar 'area' con alias 'nombre')
    $sql_areas = "SELECT id_area, area AS nombre FROM tbl_areas WHERE activo = 1 ORDER BY area ASC";
    $stmt_areas = $pdo->query($sql_areas);
    $areas = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);

    // Artículos Activos
    $sql_articulos = "SELECT id_almarticulo, nombre FROM tbl_almarticulos WHERE activo = 1 ORDER BY nombre ASC";
    $stmt_articulos = $pdo->query($sql_articulos);
    $articulos_activos = $stmt_articulos->fetchAll(PDO::FETCH_ASSOC);
    
} catch (\PDOException $e) {
    $mensaje = "<p class='error-message'>❌ Error al cargar catálogos: " . $e->getMessage() . "</p>";
}


// --- 2.2 Procesamiento de "Registrar Nueva Entrada" (INSERT con múltiples detalles) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_nuevo']) && $_POST['accion_nuevo'] == 'crear_entrada_multiple') {
    
    // 1. Capturar y sanear datos
    $id_sede_nueva = filter_input(INPUT_POST, 'id_sede', FILTER_VALIDATE_INT);
    $id_area_nueva = filter_input(INPUT_POST, 'id_area', FILTER_VALIDATE_INT);
    $detalles = $_POST['detalle'] ?? [];
    $observaciones_encabezado = trim(filter_input(INPUT_POST, 'observaciones_encabezado', FILTER_SANITIZE_STRING));
    
    // 2. Validación
    if (!$id_sede_nueva || !$id_area_nueva || empty($detalles)) {
        $mensaje_modal = "<p class='error-message'>❌ La Sede y el Área Destino son obligatorias, y debes agregar al menos un artículo a la entrada.</p>";
        $modo_nuevo = true; 
        
        // Persistencia de los detalles si hay un error de validación
        foreach ($detalles as $detalle) {
            if (isset($detalle['id_almarticulo']) && isset($detalle['cantidad'])) {
                $detalles_persistencia[] = [
                    'id_almarticulo' => filter_var($detalle['id_almarticulo'], FILTER_VALIDATE_INT),
                    'cantidad' => filter_var($detalle['cantidad'], FILTER_VALIDATE_FLOAT),
                ];
            }
        }
        
    } else {
        try {
            // 3. (Lógica de Conteo eliminada)
            
            // 4. Inserción de todos los detalles en una sola transacción
            $pdo->beginTransaction();

            $sql_insert_entrada = "
                INSERT INTO tbl_entradas 
                (id_sede, id_area, id_usuario, id_almarticulo, cantidad, observaciones) 
                VALUES (?, ?, ?, ?, ?, ?)";
            
            $stmt_insert_entrada = $pdo->prepare($sql_insert_entrada);
            $total_articulos_insertados = 0;

            foreach ($detalles as $detalle) {
                $id_articulo = filter_var($detalle['id_almarticulo'], FILTER_VALIDATE_INT);
                $cantidad = filter_var($detalle['cantidad'], FILTER_VALIDATE_FLOAT);
                
                // Validación estricta por detalle
                if ($id_articulo > 0 && $cantidad > 0) {
                    
                    // 4a. Insertar en tbl_entradas
                    if ($stmt_insert_entrada->execute([
                        $id_sede_nueva, 
                        $id_area_nueva, 
                        $id_usuario_logueado, 
                        $id_articulo, 
                        $cantidad, 
                        $observaciones_encabezado
                    ])) {
                        $total_articulos_insertados++;

                        // 5. Lógica de Actualización de Stock (UPSERT en tbl_stock)
                        
                        // 5a. Intentar actualizar el stock existente (UPSERT - 1: UPDATE)
                        $sql_update_stock = "
                            UPDATE tbl_stock 
                            SET stock = stock + :cantidad
                            WHERE id_sede = :id_sede AND id_almarticulo = :id_almarticulo";
                            
                        $stmt_update_stock = $pdo->prepare($sql_update_stock);
                        $stmt_update_stock->execute([
                            ':cantidad' => $cantidad,
                            ':id_sede' => $id_sede_nueva,
                            ':id_almarticulo' => $id_articulo
                        ]);

                        // 5b. Si no se actualizó ninguna fila (es decir, el stock no existía), insertar una nueva fila (UPSERT - 2: INSERT)
                        if ($stmt_update_stock->rowCount() === 0) {
                            $sql_insert_stock = "
                                INSERT INTO tbl_stock (id_sede, id_almarticulo, stock) 
                                VALUES (:id_sede, :id_almarticulo, :cantidad)";
                                
                            $stmt_insert_stock = $pdo->prepare($sql_insert_stock);
                            $stmt_insert_stock->execute([
                                ':id_sede' => $id_sede_nueva,
                                ':id_almarticulo' => $id_articulo,
                                ':cantidad' => $cantidad
                            ]);
                        }
                    }
                } else {
                    // Si un detalle falla la validación, abortamos la transacción y reportamos.
                    $pdo->rollBack();
                    $mensaje_modal = "<p class='error-message'>❌ Error de validación: La cantidad o el artículo de un detalle no es válido.</p>";
                    $modo_nuevo = true;
                    // Recargar los detalles para persistencia
                    $detalles_persistencia = $detalles;
                    $observaciones_encabezado = $_POST['observaciones_encabezado']; // Recargar la obs general
                    break; // Salir del foreach
                }
            }
            
            // Si todo salió bien y se insertó al menos 1 artículo
            if ($total_articulos_insertados > 0 && $modo_nuevo === false) {
                $pdo->commit();
                // Redirección sin 'conteo'
                header("Location: {$pagina_actual}?status=created&qty=" . $total_articulos_insertados);
                exit();
            } elseif ($modo_nuevo === false) {
                   // Si se entró aquí, ningún detalle pasó la validación.
                $pdo->rollBack();
                $mensaje_modal = "<p class='error-message'>❌ Error: Ningún artículo en la lista de detalles pudo ser validado e ingresado.</p>";
                $modo_nuevo = true;
            }
            
        } catch (\PDOException $e) {
            $pdo->rollBack();
            $mensaje_modal = "<p class='error-message'>❌ Error de base de datos al registrar: " . $e->getMessage() . "</p>";
            $modo_nuevo = true;
        }
    }
}

// --- 2.3 Procesamiento de "Editar Entrada" (UPDATE de una sola fila) <<< NUEVO BLOQUE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_editar']) && $_POST['accion_editar'] == 'guardar_edicion') {
    
    // 1. Capturar y sanear datos
    $id_entrada_a_editar = filter_input(INPUT_POST, 'id_entrada', FILTER_VALIDATE_INT);
    $id_sede_modificada = filter_input(INPUT_POST, 'id_sede', FILTER_VALIDATE_INT);
    $id_area_modificada = filter_input(INPUT_POST, 'id_area', FILTER_VALIDATE_INT);
    // Se espera que los campos de detalle sean simples, no arrays (ver cambio en el modal)
    $id_articulo_modificado = filter_input(INPUT_POST, 'id_almarticulo', FILTER_VALIDATE_INT);
    $cantidad_modificada = filter_input(INPUT_POST, 'cantidad', FILTER_VALIDATE_FLOAT);
    $observaciones_modificadas = trim(filter_input(INPUT_POST, 'observaciones_encabezado', FILTER_SANITIZE_STRING));

    // 2. Validación
    if (!$id_entrada_a_editar || !$id_sede_modificada || !$id_area_modificada || !$id_articulo_modificado || $cantidad_modificada <= 0) {
        $mensaje = "<p class='error-message'>❌ Error de validación: Todos los campos obligatorios deben ser válidos.</p>";
        // Recargar la data de edición si falla la validación
        header("Location: {$pagina_actual}?accion=editar&id={$id_entrada_a_editar}&error=validation");
        exit();
    } else {
        try {
            // 3. Obtener los valores originales para calcular la diferencia de stock.
            $sql_original = "SELECT id_sede, id_almarticulo, cantidad FROM tbl_entradas WHERE id_entrada = :id_entrada";
            $stmt_original = $pdo->prepare($sql_original);
            $stmt_original->bindParam(':id_entrada', $id_entrada_a_editar, PDO::PARAM_INT);
            $stmt_original->execute();
            $original_data = $stmt_original->fetch(PDO::FETCH_ASSOC);

            if (!$original_data) {
                 $mensaje = "<p class='error-message'>❌ Error: Entrada a editar no encontrada.</p>";
            } else {

                $pdo->beginTransaction();

                // 4. Ajustar el stock original (revertir la entrada anterior)
                $old_sede = $original_data['id_sede'];
                $old_articulo = $original_data['id_almarticulo'];
                $old_cantidad = $original_data['cantidad'];

                // 4a. Revertir el stock en la sede y artículo original
                $sql_revert_stock = "
                    UPDATE tbl_stock 
                    SET stock = stock - :cantidad_vieja
                    WHERE id_sede = :id_sede_vieja AND id_almarticulo = :id_almarticulo_viejo";
                $stmt_revert = $pdo->prepare($sql_revert_stock);
                $stmt_revert->execute([
                    ':cantidad_vieja' => $old_cantidad,
                    ':id_sede_vieja' => $old_sede,
                    ':id_almarticulo_viejo' => $old_articulo
                ]);


                // 5. Actualizar la fila en tbl_entradas
                $sql_update_entrada = "
                    UPDATE tbl_entradas 
                    SET id_sede = ?, id_area = ?, id_almarticulo = ?, cantidad = ?, observaciones = ?
                    WHERE id_entrada = ?";

                $stmt_update_entrada = $pdo->prepare($sql_update_entrada);
                $stmt_update_entrada->execute([
                    $id_sede_modificada,
                    $id_area_modificada,
                    $id_articulo_modificado,
                    $cantidad_modificada,
                    $observaciones_modificadas,
                    $id_entrada_a_editar
                ]);


                // 6. Actualizar stock para la nueva entrada/modificación
                
                // 6a. Intentar actualizar el stock en la nueva ubicación/artículo (UPSERT - 1: UPDATE)
                $sql_update_stock_new = "
                    UPDATE tbl_stock 
                    SET stock = stock + :cantidad_nueva
                    WHERE id_sede = :id_sede_nueva AND id_almarticulo = :id_almarticulo_nuevo";
                $stmt_update_stock_new = $pdo->prepare($sql_update_stock_new);
                $stmt_update_stock_new->execute([
                    ':cantidad_nueva' => $cantidad_modificada,
                    ':id_sede_nueva' => $id_sede_modificada,
                    ':id_almarticulo_nuevo' => $id_articulo_modificado
                ]);

                // 6b. Si no se actualizó ninguna fila (stock no existía en la nueva combinación), insertar una nueva fila (UPSERT - 2: INSERT)
                if ($stmt_update_stock_new->rowCount() === 0) {
                    $sql_insert_stock_new = "
                        INSERT INTO tbl_stock (id_sede, id_almarticulo, stock) 
                        VALUES (:id_sede, :id_almarticulo, :cantidad)";
                    $stmt_insert_stock_new = $pdo->prepare($sql_insert_stock_new);
                    $stmt_insert_stock_new->execute([
                        ':id_sede' => $id_sede_modificada,
                        ':id_almarticulo' => $id_articulo_modificado,
                        ':cantidad' => $cantidad_modificada
                    ]);
                }

                $pdo->commit();
                header("Location: {$pagina_actual}?status=updated");
                exit();
            }
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mensaje = "<p class='error-message'>❌ Error de base de datos al actualizar: " . $e->getMessage() . "</p>";
        }
    }
}
// --- FIN NUEVO BLOQUE ---

// --- 2.4 Cargar Datos para Nuevo (Activa Modal - Botón "Nueva Entrada") y Carga de Edición <<< MODIFICADO
if (isset($_GET['accion'])) {
    if ($_GET['accion'] == 'nuevo') {
        $modo_nuevo = true;
        if (empty($detalles_persistencia)) {
            // Inicializar con un detalle vacío si es el primer acceso
            $detalles_persistencia[] = ['id_almarticulo' => '', 'cantidad' => ''];
        }
    } elseif ($_GET['accion'] == 'editar' && isset($_GET['id'])) {
        $id_entrada_edit = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if ($id_entrada_edit) {
            try {
                $sql_edit = "
                    SELECT id_entrada, id_sede, id_area, id_almarticulo, cantidad, observaciones
                    FROM tbl_entradas
                    WHERE id_entrada = :id_entrada";
                $stmt_edit = $pdo->prepare($sql_edit);
                $stmt_edit->bindParam(':id_entrada', $id_entrada_edit, PDO::PARAM_INT);
                $stmt_edit->execute();
                $edit_entrada_data = $stmt_edit->fetch(PDO::FETCH_ASSOC);

                if ($edit_entrada_data) {
                    $modo_editar = true;
                    // Pre-llenar variables de persistencia para el formulario de edición
                    $id_sede_nueva = $edit_entrada_data['id_sede'];
                    $id_area_nueva = $edit_entrada_data['id_area'];
                    $observaciones_encabezado = $edit_entrada_data['observaciones'];
                    // Para el formulario de edición, necesitamos un detalle_persistencia con los datos.
                    $detalles_persistencia = [[
                        'id_almarticulo' => $edit_entrada_data['id_almarticulo'],
                        'cantidad' => $edit_entrada_data['cantidad'],
                    ]];
                } else {
                    $mensaje = "<p class='error-message'>❌ Entrada a editar no encontrada.</p>";
                }
            } catch (\PDOException $e) {
                $mensaje = "<p class='error-message'>❌ Error al cargar datos para edición: " . $e->getMessage() . "</p>";
            }
        } else {
            $mensaje = "<p class='error-message'>❌ ID de entrada a editar no válido.</p>";
        }
    }
}


// --- 2.5 Mostrar Mensajes de Éxito/Fallo por Redirección <<< MODIFICADO
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'created' && isset($_GET['qty'])) {
        $qty = htmlspecialchars(urldecode($_GET['qty']));
        // Mensaje de éxito sin conteo
        $mensaje = "<p class='exito-message'>✅ Entrada registrada con éxito. Se ingresaron **{$qty} artículos**.</p>";
    } elseif ($_GET['status'] == 'updated') { // <<< NUEVO MENSAJE
        $mensaje = "<p class='exito-message'>✅ Entrada actualizada con éxito.</p>";
    }
}


// --- 2.6 Consulta Principal (READ) - Historial de Entradas <<< MODIFICADO
try {
    $sql = "
        SELECT 
            e.id_entrada,
            a.nombre AS articulo,
            s.nombre_comercial AS sede,
            ar.area AS area, 
            e.cantidad,
            e.fecha_creacion,
            e.observaciones
        FROM 
            tbl_entradas e
        JOIN 
            tbl_almarticulos a ON e.id_almarticulo = a.id_almarticulo
        JOIN 
            tbl_sedes s ON e.id_sede = s.id_sede
        JOIN 
            tbl_areas ar ON e.id_area = ar.id_area
        ORDER BY 
            e.fecha_creacion DESC
        LIMIT 50 
    ";
    $stmt = $pdo->query($sql);
    $entradas = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar el historial de entradas. " . $e->getMessage() . "</p>";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Registro de Entradas de Almacén - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Base */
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
        .btn-crear { display: inline-block; background-color: #2ecc71; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; border: none; cursor: pointer; }
        .btn-crear:hover { background-color: #27ae60; }
        /* FIN Estilos Base */

        /* INICIO Estilos para la tabla de Historial de Entradas (MEJORADOS) */
        .data-table {
            width: 100%;
            border-collapse: collapse; 
            margin-top: 15px;
            font-size: 0.9em;
            min-width: 900px; 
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

        .data-table td:nth-child(3) { /* Columna Cantidad */
            text-align: right;
            font-weight: bold;
            color: #2ecc71; 
        }

        .data-table td:nth-child(7) { /* Columna Observaciones */
            max-width: 200px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Estilo para el botón de Editar en la tabla */
        .btn-edit-inline {
            text-decoration: none;
            cursor: pointer;
            font-size: 1.2em;
            display: inline-block;
            transition: transform 0.1s;
        }
        .btn-edit-inline:hover {
            transform: scale(1.1);
        }
        /* FIN Estilos para la tabla de Historial de Entradas */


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

        /* Estilo para el Scroll en Selects */
        .select-with-scroll {
            max-height: 200px; 
            overflow-y: auto; 
        }

        /* Estilos para la sección de Detalles */
        .detalle-section {
            border: 1px solid #ddd;
            padding: 15px;
            margin-top: 20px;
            border-radius: 4px;
        }

        .detalle-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .detalle-table th, .detalle-table td {
            padding: 8px;
            text-align: left;
            vertical-align: top;
        }
        .detalle-table th {
            background-color: #f2f2f2;
        }
        .detalle-table input[type="number"] {
            padding: 5px;
        }
        .detalle-table select {
             padding: 5px;
             width: 100%;
        }
        .detalle-table .input-cantidad {
             width: 80px;
        }

        /* Contenedor de lista para aplicar el scroll */
        .detalle-list-container {
            max-height: 300px; 
            overflow-y: auto;
            border: 1px solid #eee;
            margin-bottom: 10px;
        }
        
        /* Botón de Remover Detalle */
        .btn-remove {
            background-color: #e74c3c;
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 3px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
        }
        .btn-remove:hover {
            background-color: #c0392b;
        }
        
        /* Botón de Agregar Detalle */
        .btn-add-detalle {
            background-color: #046240;
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            margin-top: 10px;
        }
        .btn-add-detalle:hover {
            background-color: #034C32;
        }
        
        /* Estilos para el pie de formulario */
        .modal-buttons {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            margin-top: 20px;
        }
        .btn-guardar-modal, .btn-cancelar-modal {
            flex-grow: 1; padding: 10px 15px; border: none; border-radius: 4px;
            cursor: pointer; font-weight: bold; transition: background-color 0.2s;
            font-size: 1em; text-align: center; display: block;
        }
        .btn-guardar-modal { background-color: #2ecc71; color: white; }
        .btn-guardar-modal:hover { background-color: #27ae60; }
        .btn-cancelar-modal { background-color: #95a5a6; color: white; text-decoration: none; line-height: normal; }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }

        /* Estilo para filas de detalle dinámico */
        .detalle-row td {
            border-bottom: 1px solid #eee;
        }
        .detalle-row:last-child td {
            border-bottom: none;
        }
    </style>
    <script>
        function openNewModal() {
            window.location.href = '<?php echo $pagina_actual; ?>?accion=nuevo';
        }
        
        function closeModals() {
            const url = new URL(window.location.href);
            url.searchParams.delete('accion');
            url.searchParams.delete('id'); // Limpiar ID de edición
            url.searchParams.delete('status'); // Limpiar estado (status)
            window.history.pushState({}, '', url.toString());
            document.getElementById('modal-nuevo').style.display = 'none';
        }
        
        let detalleCounter = 0;
        
        document.addEventListener('DOMContentLoaded', () => {
            const isEditing = <?php echo $modo_editar ? 'true' : 'false'; ?>;
            const isNewMode = <?php echo $modo_nuevo ? 'true' : 'false'; ?>;

            // Inicializar el contador si hay persistencia (usando el número de filas PHP renderizadas)
            detalleCounter = document.querySelectorAll('.detalle-row').length;
            
            // Abrir modal si es modo nuevo o edición
            if (isNewMode || isEditing) {
                document.getElementById('modal-nuevo').style.display = 'flex';
            }

            // Lógica de añadir/remover solo en modo nuevo
            if (isNewMode) {
                // Adjuntar listener para el botón de agregar detalle
                const btnAdd = document.getElementById('btn-add-detalle');
                if (btnAdd) {
                    btnAdd.addEventListener('click', addDetalleRow);
                }

                // Adjuntar listeners de remover a filas existentes (por persistencia)
                document.querySelectorAll('.btn-remove').forEach(btn => {
                    btn.addEventListener('click', removeDetalleRow);
                });
            }
        });

        function removeDetalleRow(event) {
            const row = event.target.closest('.detalle-row');
            if (row) {
                row.remove();
            }
        }

        function addDetalleRow() {
            const container = document.getElementById('detalles-container'); // Esto es el <tbody>
            const newRow = document.createElement('tr');
            newRow.classList.add('detalle-row');
            
            const index = detalleCounter++;

            // Crear el HTML de la nueva fila de detalle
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

            // Agregar la nueva fila al tbody
            container.appendChild(newRow);
            
            // Añadir el listener al botón "X" de la nueva fila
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
            <h4>Registro de Entradas de Almacén</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error (Solo los de redirección) ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-arrow-alt-circle-right"></i> Historial de Entradas</h1>

        <button type="button" class="btn-crear" onclick="openNewModal()">
            <i class="fas fa-plus"></i> Registrar Nueva Entrada
        </button>
        
        <?php if (count($entradas) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Fecha (AAAA/MM/DD)</th>
                        <th style="text-align: right;">Cantidad</th>
                        <th>Artículo</th>
                        <th>Sede</th>
                        <th>Área</th>
                        <th>Observaciones</th>
                        <th style="text-align: center;">Editar</th> </tr>
                </thead>
                <tbody>
                    <?php foreach ($entradas as $entrada): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($entrada['id_entrada']); ?></td>
                            <td><?php echo date('Y/m/d', strtotime($entrada['fecha_creacion'])); ?></td> 
                            <td style="text-align: right; font-weight: bold; color: #2ecc71;"><?php echo number_format($entrada['cantidad'], 2); ?></td>
                            <td><?php echo htmlspecialchars($entrada['articulo']); ?></td>
                            <td><?php echo htmlspecialchars($entrada['sede']); ?></td>
                            <td><?php echo htmlspecialchars($entrada['area']); ?></td>
                            <td><?php echo htmlspecialchars($entrada['observaciones'] ?: '-'); ?></td> 
                            <td style="text-align: center;">
                                <a href="?accion=editar&id=<?php echo htmlspecialchars($entrada['id_entrada']); ?>" class="btn-edit-inline" title="Editar entrada">
                                    ✏️
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay entradas registradas. ¡Registra la primera!</p>
        <?php endif; ?>

    </div>
    
    <div class="modal-overlay" id="modal-nuevo" style="display: none;">
        <div class="modal-content">
            
            <?php if ($modo_nuevo): ?>
                <h2><i class="fas fa-plus-circle"></i> Registrar Nueva Entrada</h2>
                <form method="POST" class="form-modal" action="<?php echo $pagina_actual; ?>">
                    <input type="hidden" name="accion_nuevo" value="crear_entrada_multiple">
            <?php elseif ($modo_editar && $edit_entrada_data): ?>
                <h2><i class="fas fa-edit"></i> Editar Entrada #<?php echo htmlspecialchars($edit_entrada_data['id_entrada']); ?></h2>
                <form method="POST" class="form-modal" action="<?php echo $pagina_actual; ?>">
                    <input type="hidden" name="accion_editar" value="guardar_edicion">
                    <input type="hidden" name="id_entrada" value="<?php echo htmlspecialchars($edit_entrada_data['id_entrada']); ?>">
            <?php endif; ?>
            
            <?php echo $mensaje_modal; // Mostrar errores de validación/duplicidad aquí ?>
            
            <label for="id_sede">Sede (Ubicación) <span style="color: #e74c3c;">*</span>:</label>
            <select id="id_sede" name="id_sede" required autofocus>
                <option value="">Seleccione una Sede</option>
                <?php foreach ($sedes as $sede): ?>
                    <option value="<?php echo htmlspecialchars($sede['id_sede']); ?>" 
                                <?php echo ($id_sede_nueva == $sede['id_sede']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sede['nombre']); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label for="id_area">Área Destino <span style="color: #e74c3c;">*</span>:</label>
            <select id="id_area" name="id_area" required>
                <option value="">Seleccione un Área Destino</option>
                <?php foreach ($areas as $area): ?>
                    <option value="<?php echo htmlspecialchars($area['id_area']); ?>" 
                                <?php echo ($id_area_nueva == $area['id_area']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($area['nombre']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <div class="detalle-section">
                <h3><i class="fas fa-list"></i> Artículo <?php echo $modo_editar ? 'a Modificar' : 's a Ingresar'; ?></h3>
                
                <div class="detalle-list-container">
                    <table class="detalle-table">
                        <thead>
                            <tr>
                                <th style="width: 60%;">Artículo</th> 
                                <th style="width: 20%;">Cantidad</th> 
                                <th style="width: 10%;"><?php echo $modo_nuevo ? 'Acción' : ''; ?></th>
                            </tr>
                        </thead>
                        <tbody id="detalles-container">
                            <?php 
                            $detalles_render = $detalles_persistencia;
                            $index_counter = 0;
                            foreach ($detalles_render as $detalle): 
                                $id_articulo = htmlspecialchars($detalle['id_almarticulo'] ?? '');
                                $cantidad = htmlspecialchars($detalle['cantidad'] ?? '');
                                // Nombres de campo: array si es nuevo, simple si es edición (para solo 1 item)
                                $name_articulo = $modo_nuevo ? "detalle[{$index_counter}][id_almarticulo]" : "id_almarticulo";
                                $name_cantidad = $modo_nuevo ? "detalle[{$index_counter}][cantidad]" : "cantidad";
                            ?>
                            <tr class="detalle-row">
                                <td>
                                    <select name="<?php echo $name_articulo; ?>" required class="select-with-scroll">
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
                                    <input type="number" name="<?php echo $name_cantidad; ?>" step="0.01" min="0.01" 
                                                    value="<?php echo $cantidad; ?>" required class="input-cantidad">
                                </td>
                                <td style="text-align: center;">
                                    <?php if ($modo_nuevo): // Solo en modo nuevo, permitir remover ?>
                                    <button type="button" class="btn-remove">X</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php 
                            // En modo edición, solo mostramos/permitimos el primer (y único) detalle
                            if ($modo_editar) break; 
                            $index_counter++;
                            endforeach; 
                            ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if ($modo_nuevo): ?>
                <button type="button" class="btn-add-detalle" id="btn-add-detalle">
                    <i class="fas fa-plus"></i> Agregar Otro Artículo
                </button>
                <?php endif; ?>

            </div>
            
            <label for="observaciones_encabezado">Observaciones Generales (Opcional):</label>
            <textarea id="observaciones_encabezado" name="observaciones_encabezado" rows="3" placeholder="Observaciones que aplican a toda esta entrada."><?php echo htmlspecialchars($observaciones_encabezado); ?></textarea>
            
            <div class="modal-buttons">
                <button type="submit" class="btn-guardar-modal">
                    <i class="fas fa-save"></i> <?php echo $modo_nuevo ? 'Registrar Entrada(s)' : 'Guardar Cambios'; ?>
                </button>
                
                <a href="javascript:void(0);" onclick="closeModals()" class="btn-cancelar-modal">
                    <i class="fas fa-times"></i> Cancelar
                </a>
            </div>
            </form>
        </div>
    </div>

</body>
</html>