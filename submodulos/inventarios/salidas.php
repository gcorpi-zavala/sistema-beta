<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL para Salidas (Inventarios).
$id_submodulo_actual = 24; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$pagina_actual = "salidas.php"; // Nombre del archivo

// Variables de estado y datos
$salidas = []; 
$sedes = []; 
$areas = []; 
$articulos_activos = []; 

$mensaje = "";
$modo_nuevo = false; 
$modo_editar = false; 
$edit_id_salida = null; 
$mensaje_modal = ""; 

// Inicializar variables para el formulario (para persistencia de datos en error)
$id_sede_nueva = '';
$id_area_nueva = '';
$observaciones_encabezado = '';
$recibe_nueva = ''; // Campo: Nombre de quien recibe
$detalles_persistencia = [];


// =======================================================
// 2. LÓGICA DE PROCESAMIENTO
// =======================================================

// --- 2.1 Cargar Datos de Catálogo (Para SELECTs del formulario) ---
try {
    $sql_sedes = "SELECT id_sede, nombre_comercial AS nombre FROM tbl_sedes WHERE activa = 1 ORDER BY nombre_comercial ASC";
    $stmt_sedes = $pdo->query($sql_sedes);
    $sedes = $stmt_sedes->fetchAll(PDO::FETCH_ASSOC);

    $sql_areas = "SELECT id_area, area AS nombre FROM tbl_areas WHERE activo = 1 ORDER BY area ASC";
    $stmt_areas = $pdo->query($sql_areas);
    $areas = $stmt_areas->fetchAll(PDO::FETCH_ASSOC);

    $sql_articulos = "SELECT id_almarticulo, nombre FROM tbl_almarticulos WHERE activo = 1 ORDER BY nombre ASC";
    $stmt_articulos = $pdo->query($sql_articulos);
    $articulos_activos = $stmt_articulos->fetchAll(PDO::FETCH_ASSOC);
    
} catch (\PDOException $e) {
    $mensaje = "<p class='error-message'>❌ Error al cargar catálogos: " . $e->getMessage() . "</p>";
}

// --- 2.2 Procesamiento de "Registrar Nueva Salida" (INSERT) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_nuevo']) && $_POST['accion_nuevo'] == 'crear_salida_multiple') {
    
    $id_sede_nueva = filter_input(INPUT_POST, 'id_sede', FILTER_VALIDATE_INT);
    $id_area_nueva = filter_input(INPUT_POST, 'id_area', FILTER_VALIDATE_INT);
    $recibe_nueva = trim(filter_input(INPUT_POST, 'recibe_nombre', FILTER_SANITIZE_STRING)); 
    $detalles = $_POST['detalle'] ?? [];
    $observaciones_encabezado = trim(filter_input(INPUT_POST, 'observaciones_encabezado', FILTER_SANITIZE_STRING));
    
    if (!$id_sede_nueva || !$id_area_nueva || empty($detalles) || empty($recibe_nueva)) {
        $mensaje_modal = "<p class='error-message'>❌ La Sede, el Área Destino y el campo 'Recibe' son obligatorios. Además, debes agregar al menos un artículo a la salida.</p>"; 
        $modo_nuevo = true; 
        $recibe_nueva = $_POST['recibe_nombre'] ?? ''; 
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
            $pdo->beginTransaction();
            $sql_insert_salida = "
                INSERT INTO tbl_salidas 
                (id_sede, id_area, id_usuario, id_almarticulo, cantidad, recibe, observaciones) 
                VALUES (?, ?, ?, ?, ?, ?, ?)"; 
            
            $stmt_insert_salida = $pdo->prepare($sql_insert_salida);
            $total_articulos_insertados = 0;
            $first_inserted_id = 0;

            foreach ($detalles as $detalle) {
                $id_articulo = filter_var($detalle['id_almarticulo'], FILTER_VALIDATE_INT);
                $cantidad = filter_var($detalle['cantidad'], FILTER_VALIDATE_FLOAT);
                
                if ($id_articulo > 0 && $cantidad > 0) {
                    
                    if ($stmt_insert_salida->execute([
                        $id_sede_nueva, $id_area_nueva, $id_usuario_logueado, $id_articulo, $cantidad, $recibe_nueva, $observaciones_encabezado 
                    ])) {
                        $total_articulos_insertados++;
                        if ($total_articulos_insertados === 1) {
                            $first_inserted_id = $pdo->lastInsertId();
                        }

                        // Lógica de Actualización de Stock (RESTA)
                        $sql_update_stock = "
                            UPDATE tbl_stock 
                            SET stock = stock - :cantidad 
                            WHERE id_sede = :id_sede AND id_almarticulo = :id_almarticulo";
                            
                        $stmt_update_stock = $pdo->prepare($sql_update_stock);
                        $stmt_update_stock->execute([':cantidad' => $cantidad, ':id_sede' => $id_sede_nueva, ':id_almarticulo' => $id_articulo]);

                        // UPSERT: Insertar con stock negativo si no existía la combinación Sede/Artículo
                        if ($stmt_update_stock->rowCount() === 0) {
                            $cantidad_negativa = $cantidad * -1;
                            $sql_insert_stock = "INSERT INTO tbl_stock (id_sede, id_almarticulo, stock) VALUES (:id_sede, :id_almarticulo, :cantidad_negativa)"; 
                            $stmt_insert_stock = $pdo->prepare($sql_insert_stock);
                            $stmt_insert_stock->execute([':id_sede' => $id_sede_nueva, ':id_almarticulo' => $id_articulo, ':cantidad_negativa' => $cantidad_negativa]);
                        }
                    }
                } else {
                    $pdo->rollBack();
                    $mensaje_modal = "<p class='error-message'>❌ Error de validación: La cantidad o el artículo de un detalle no es válido.</p>";
                    $modo_nuevo = true;
                    $detalles_persistencia = $detalles;
                    $observaciones_encabezado = $_POST['observaciones_encabezado'] ?? ''; 
                    break;
                }
            }
            
            if ($total_articulos_insertados > 0 && $modo_nuevo === false) {
                $pdo->commit();
                header("Location: {$pagina_actual}?status=created&first_id=" . $first_inserted_id . "&qty=" . $total_articulos_insertados);
                exit();
            } elseif ($modo_nuevo === false) {
                $pdo->rollBack();
                $mensaje_modal = "<p class='error-message'>❌ Error: Ningún artículo en la lista de detalles pudo ser validado y registrado como salida.</p>"; 
                $modo_nuevo = true;
            }
            
        } catch (\PDOException $e) {
            $pdo->rollBack();
            $mensaje_modal = "<p class='error-message'>❌ Error de base de datos al registrar: " . $e->getMessage() . "</p>";
            $modo_nuevo = true;
        }
    }
}

// --- 2.3 Procesamiento de "Actualizar Salida" (UPDATE) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_editar']) && $_POST['accion_editar'] == 'actualizar_salida') {
    
    $id_salida = filter_input(INPUT_POST, 'id_salida', FILTER_VALIDATE_INT);
    $id_sede = filter_input(INPUT_POST, 'id_sede', FILTER_VALIDATE_INT);
    $id_area = filter_input(INPUT_POST, 'id_area', FILTER_VALIDATE_INT);
    $recibe = trim(filter_input(INPUT_POST, 'recibe_nombre', FILTER_SANITIZE_STRING)); 
    $observaciones = trim(filter_input(INPUT_POST, 'observaciones_encabezado', FILTER_SANITIZE_STRING));
    $detalle_cuerpo = $_POST['detalle'][0] ?? []; 
    $id_articulo = filter_var($detalle_cuerpo['id_almarticulo'], FILTER_VALIDATE_INT);
    $nueva_cantidad = filter_var($detalle_cuerpo['cantidad'], FILTER_VALIDATE_FLOAT);

    // Persistencia en caso de error
    $edit_id_salida = $id_salida;
    $id_sede_nueva = $id_sede;
    $id_area_nueva = $id_area;
    $recibe_nueva = $recibe;
    $observaciones_encabezado = $observaciones;
    $detalles_persistencia[] = ['id_almarticulo' => $id_articulo, 'cantidad' => $nueva_cantidad];
    $modo_editar = true;

    if (!$id_salida || !$id_sede || !$id_area || !$id_articulo || $nueva_cantidad <= 0 || empty($recibe)) {
        $mensaje_modal = "<p class='error-message'>❌ Error de validación: Todos los campos marcados con * y la cantidad deben ser válidos y mayores a cero.</p>";
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Obtener datos de la fila ANTES de actualizar
            $sql_old = "SELECT id_sede, id_almarticulo, cantidad FROM tbl_salidas WHERE id_salida = :id";
            $stmt_old = $pdo->prepare($sql_old);
            $stmt_old->bindParam(':id', $id_salida, PDO::PARAM_INT);
            $stmt_old->execute();
            $old_data = $stmt_old->fetch(PDO::FETCH_ASSOC);

            if (!$old_data) {
                $pdo->rollBack();
                $mensaje_modal = "<p class='error-message'>❌ Error: Registro original no encontrado.</p>";
            } else {
                $old_cantidad = (float)$old_data['cantidad'];
                $old_id_articulo = (int)$old_data['id_almarticulo'];
                $old_id_sede = (int)$old_data['id_sede'];
                
                // 2. Actualizar la fila en tbl_salidas
                $sql_update_salida = "
                    UPDATE tbl_salidas 
                    SET id_sede = ?, id_area = ?, id_almarticulo = ?, cantidad = ?, recibe = ?, observaciones = ? 
                    WHERE id_salida = ?";
                
                $stmt_update_salida = $pdo->prepare($sql_update_salida);
                $stmt_update_salida->execute([$id_sede, $id_area, $id_articulo, $nueva_cantidad, $recibe, $observaciones, $id_salida]);

                // 3. Ajustar Stock
                
                $cambio_articulo = $old_id_articulo !== $id_articulo;
                $cambio_sede = $old_id_sede !== $id_sede;
                // Positivo: Salida se redujo (Stock debe Aumentar); Negativo: Salida aumentó (Stock debe Reducir)
                $ajuste_cantidad = $old_cantidad - $nueva_cantidad; 

                if ($cambio_articulo || $cambio_sede) {
                    // Deshacer stock del artículo original en la sede original (Devolver stock)
                    $sql_undo_old = "UPDATE tbl_stock SET stock = stock + :cantidad_old WHERE id_sede = :id_sede_old AND id_almarticulo = :id_articulo_old";
                    $stmt_undo_old = $pdo->prepare($sql_undo_old);
                    $stmt_undo_old->execute([':cantidad_old' => $old_cantidad, ':id_sede_old' => $old_id_sede, ':id_articulo_old' => $old_id_articulo]);
                    
                    // Aplicar el stock del nuevo artículo en la sede nueva (Restar stock, como una nueva salida)
                    $sql_new_stock = "UPDATE tbl_stock SET stock = stock - :cantidad_new WHERE id_sede = :id_sede_new AND id_almarticulo = :id_articulo_new";
                    $stmt_new_stock = $pdo->prepare($sql_new_stock);
                    $stmt_new_stock->execute([':cantidad_new' => $nueva_cantidad, ':id_sede_new' => $id_sede, ':id_articulo_new' => $id_articulo]);

                    // Manejo de UPSERT para el nuevo stock si no existía
                    if ($stmt_new_stock->rowCount() === 0) {
                        $sql_insert_new_stock = "INSERT INTO tbl_stock (id_sede, id_almarticulo, stock) VALUES (:id_sede, :id_almarticulo, :cantidad_negativa)"; 
                        $stmt_insert_new_stock = $pdo->prepare($sql_insert_new_stock);
                        $stmt_insert_new_stock->execute([':id_sede' => $id_sede, ':id_almarticulo' => $id_articulo, ':cantidad_negativa' => $nueva_cantidad * -1]);
                    }
                } else {
                    // Mismo artículo, misma sede: solo ajustamos la diferencia
                    $sql_adjust = "UPDATE tbl_stock SET stock = stock + :ajuste_stock WHERE id_sede = :id_sede AND id_almarticulo = :id_almarticulo";
                    $stmt_adjust = $pdo->prepare($sql_adjust);
                    $stmt_adjust->execute([':ajuste_stock' => $ajuste_cantidad, ':id_sede' => $id_sede, ':id_almarticulo' => $id_articulo]);
                }
                
                $pdo->commit();
                header("Location: {$pagina_actual}?status=updated&id=" . $id_salida);
                exit();
            }
            
        } catch (\PDOException $e) {
            $pdo->rollBack();
            $mensaje_modal = "<p class='error-message'>❌ Error de base de datos al actualizar: " . $e->getMessage() . "</p>";
        }
    }
}

// --- 2.4 LÓGICA PARA CARGAR DATOS EN EDICIÓN (GET) ---
if (isset($_GET['accion']) && $_GET['accion'] == 'editar' && isset($_GET['id'])) {
    $id_salida_editar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $modo_nuevo = false; 

    if ($id_salida_editar) {
        try {
            $sql_edit = "
                SELECT e.* FROM tbl_salidas e
                WHERE e.id_salida = :id_salida";
            
            $stmt_edit = $pdo->prepare($sql_edit);
            $stmt_edit->bindParam(':id_salida', $id_salida_editar, PDO::PARAM_INT);
            $stmt_edit->execute();
            $edit_salida_data = $stmt_edit->fetch(PDO::FETCH_ASSOC);

            if ($edit_salida_data) {
                $modo_editar = true;
                $edit_id_salida = $id_salida_editar;
                
                // Rellenar variables para el modal de edición
                $id_sede_nueva = $edit_salida_data['id_sede'];
                $id_area_nueva = $edit_salida_data['id_area'];
                $recibe_nueva = $edit_salida_data['recibe'];
                $observaciones_encabezado = $edit_salida_data['observaciones'];
                
                // Un solo detalle para la edición
                $detalles_persistencia[] = [
                    'id_almarticulo' => $edit_salida_data['id_almarticulo'],
                    'cantidad' => $edit_salida_data['cantidad'],
                ];
            } else {
                $mensaje = "<p class='error-message'>❌ Error: La salida a editar no fue encontrada.</p>";
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos al cargar la salida: " . $e->getMessage() . "</p>";
        }
    }
}

// --- 2.5 LÓGICA PARA NUEVO REGISTRO (GET) ---
if (isset($_GET['accion']) && $_GET['accion'] == 'nuevo') {
    $modo_nuevo = true;
    if (empty($detalles_persistencia)) {
        $detalles_persistencia[] = ['id_almarticulo' => '', 'cantidad' => ''];
    }
}


// --- 2.6 Mostrar Mensajes de Éxito/Fallo por Redirección ---
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'created' && isset($_GET['first_id']) && isset($_GET['qty'])) {
        $first_id = htmlspecialchars(urldecode($_GET['first_id']));
        $qty = htmlspecialchars(urldecode($_GET['qty']));
        $mensaje = "<p class='exito-message'>✅ Salida registrada con éxito. Se egresaron **{$qty} artículos**. La primera línea de registro (ID) es: **{$first_id}**.</p>"; 
    } elseif ($_GET['status'] == 'updated' && isset($_GET['id'])) {
        $id = htmlspecialchars(urldecode($_GET['id']));
        $mensaje = "<p class='exito-message'>✅ Salida con ID **{$id}** actualizada con éxito.</p>";
    }
}


// --- 2.7 Consulta Principal (READ) - Historial de Salidas ---
try {
    $sql = "
        SELECT 
            e.id_salida,
            a.nombre AS articulo,
            s.nombre_comercial AS sede,
            ar.area AS area, 
            e.cantidad,
            e.fecha_creacion,
            e.observaciones
        FROM 
            tbl_salidas e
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
    $salidas = $stmt->fetchAll(PDO::FETCH_ASSOC); 
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar el historial de salidas. " . $e->getMessage() . "</p>"; 
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Registro de Salidas de Almacén - Grupo Corpi de México</title>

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
        .btn-crear { display: inline-block; background-color: #e74c3c; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; border: none; cursor: pointer; } 
        .btn-crear:hover { background-color: #c0392b; }

        /* Estilos de tabla */
        .data-table { width: 100%; border-collapse: collapse; margin-top: 15px; font-size: 0.9em; min-width: 900px; }
        .data-table thead tr { background-color: #34495e; color: white; text-align: left; font-weight: bold; border-bottom: 2px solid #2c3e50; }
        .data-table th { padding: 12px 15px; }
        .data-table td { padding: 10px 15px; border-bottom: 1px solid #dddddd; vertical-align: middle; }
        .data-table tbody tr:nth-of-type(even) { background-color: #f7f7f7; }
        .data-table tbody tr:hover { background-color: #ecf0f1; cursor: default; }

        .data-table td:nth-child(3) { text-align: right; font-weight: bold; color: #e74c3c; }
        .data-table td:last-child { text-align: center; }

        .btn-edit { color: #3498db; text-decoration: none; font-size: 1.1em; transition: color 0.2s; }
        .btn-edit:hover { color: #2980b9; }

        /* Estilos Modal */
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0, 0, 0, 0.7); z-index: 1050; display: flex; justify-content: center; align-items: center; }
        .modal-content { background-color: white; padding: 30px; border-radius: 8px; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3); max-width: 650px; width: 90%; position: relative; text-align: left; max-height: 90vh; overflow-y: auto; }
        .form-modal label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-modal select, .form-modal input[type="number"], .form-modal input[type="text"], .form-modal textarea { width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; font-size: 1em; }
        .btn-guardar-modal { background-color: #e74c3c; color: white; } 
        .btn-guardar-modal:hover { background-color: #c0392b; }
        .detalle-section { border: 1px solid #ddd; padding: 15px; margin-top: 20px; border-radius: 4px; }
        .detalle-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .detalle-table th, .detalle-table td { padding: 8px; text-align: left; vertical-align: top; }
        .detalle-table th { background-color: #f2f2f2; }
        .detalle-table .input-cantidad { width: 80px; }
        .btn-remove { background-color: #e74c3c; color: white; border: none; padding: 5px 10px; border-radius: 3px; cursor: pointer; font-weight: bold; }
        .btn-add-detalle { background-color: #3498db; color: white; border: none; padding: 8px 15px; border-radius: 4px; cursor: pointer; font-weight: bold; margin-top: 10px; }
        .modal-buttons { display: flex; justify-content: space-between; gap: 10px; margin-top: 20px; }
        .btn-guardar-modal, .btn-cancelar-modal { flex-grow: 1; padding: 10px 15px; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; font-size: 1em; text-align: center; display: block; }
        .btn-cancelar-modal { background-color: #95a5a6; color: white; text-decoration: none; line-height: normal; }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }
    </style>
    <script>
        function openNewModal() {
            window.location.href = '<?php echo $pagina_actual; ?>?accion=nuevo';
        }
        function closeModals() {
            // Función única para cerrar cualquier modal y limpiar la URL
            const url = new URL(window.location.href);
            url.searchParams.delete('accion');
            url.searchParams.delete('status');
            url.searchParams.delete('id');
            url.searchParams.delete('first_id');
            url.searchParams.delete('qty');
            window.history.pushState({}, '', url.toString());
            document.getElementById('modal-form').style.display = 'none';
        }
        
        let detalleCounter = 0;
        
        document.addEventListener('DOMContentLoaded', () => {
            detalleCounter = document.querySelectorAll('.detalle-row').length;
            
            // Mostrar modal si está en modo nuevo o editar
            <?php if ($modo_nuevo || $modo_editar): ?>
                document.getElementById('modal-form').style.display = 'flex';
            <?php endif; ?>
            
            // Configurar botón de agregar detalle solo para modo nuevo
            const btnAdd = document.getElementById('btn-add-detalle');
            if (btnAdd) {
                btnAdd.addEventListener('click', addDetalleRow);
            }

            // Adjuntar listeners de remover a filas existentes 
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
            <h4>Registro de Salidas de Almacén</h4> </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-truck-loading"></i> Historial de Salidas</h1> <button type="button" class="btn-crear" onclick="openNewModal()">
            <i class="fas fa-minus-circle"></i> Registrar Nueva Salida </button>
        
        <?php if (count($salidas) > 0): ?>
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
                        <th>Editar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($salidas as $salida): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($salida['id_salida']); ?></td>
                            <td><?php echo date('Y/m/d', strtotime($salida['fecha_creacion'])); ?></td>
                            <td style="text-align: right; font-weight: bold;"><?php echo number_format($salida['cantidad'], 2); ?></td>
                            <td><?php echo htmlspecialchars($salida['articulo']); ?></td>
                            <td><?php echo htmlspecialchars($salida['sede']); ?></td>
                            <td><?php echo htmlspecialchars($salida['area']); ?></td>
                            <td><?php echo htmlspecialchars($salida['observaciones'] ?: '-'); ?></td>
                            <td style="text-align: center;">
                                <a href="?accion=editar&id=<?php echo htmlspecialchars($salida['id_salida']); ?>" class="btn-edit" title="Editar Salida">
                                    ✏️
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay salidas registradas. ¡Registra la primera!</p>
        <?php endif; ?>

    </div>
    
    <div class="modal-overlay" id="modal-form" style="display: none;">
        <div class="modal-content">
            <h2>
                <i class="fas <?php echo $modo_editar ? 'fa-square-pen' : 'fa-minus-circle'; ?>"></i> 
                <?php echo $modo_editar ? 'Editar Salida (ID: ' . htmlspecialchars($edit_id_salida) . ')' : 'Registrar Nueva Salida'; ?>
            </h2> 
            <?php echo $mensaje_modal; ?>
            
            <form method="POST" class="form-modal" action="<?php echo $pagina_actual; ?>">
                
                <?php if ($modo_nuevo): ?>
                    <input type="hidden" name="accion_nuevo" value="crear_salida_multiple">
                <?php elseif ($modo_editar): ?>
                    <input type="hidden" name="accion_editar" value="actualizar_salida">
                    <input type="hidden" name="id_salida" value="<?php echo htmlspecialchars($edit_id_salida); ?>">
                <?php endif; ?>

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
                
                <label for="recibe_nombre">Nombre de quien Recibe <span style="color: #e74c3c;">*</span>:</label>
                <input type="text" id="recibe_nombre" name="recibe_nombre" maxlength="150" required 
                        value="<?php echo htmlspecialchars($recibe_nueva); ?>"
                        placeholder="Ej: Juan Pérez"> 
                        
                <div class="detalle-section">
                    <h3><i class="fas fa-list"></i> Artículos a Egresar</h3> 
                    <?php if ($modo_editar): ?>
                        <p style="color: #e74c3c; font-weight: bold; margin-bottom: 10px;">
                            Solo se permite editar la cantidad y el artículo para esta línea de registro.
                        </p>
                    <?php endif; ?>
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
                                        <?php if ($modo_nuevo): ?>
                                            <button type="button" class="btn-remove">X</button>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php 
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
                <textarea id="observaciones_encabezado" name="observaciones_encabezado" rows="3" placeholder="Observaciones que aplican a esta salida."><?php echo htmlspecialchars($observaciones_encabezado); ?></textarea>
                
                <div class="modal-buttons">
                    <button type="submit" class="btn-guardar-modal">
                        <i class="fas fa-save"></i> <?php echo $modo_nuevo ? 'Guardar Salida Múltiple' : 'Guardar Cambios'; ?>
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