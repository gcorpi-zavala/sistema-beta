<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ID para el submódulo de Clientes (Se mantiene el 2)
$id_submodulo_actual = 14;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_nuevo_cliente = "nuevo_cliente.php"; // Archivo de creación
$ruta_listado_modulos = "../../modulos/clientes.php"; // Ruta de regreso
$clientes = [];
$mensaje = "";
$modo_edicion = false;

// Estructura del cliente a editar (INCLUYE TODOS LOS CAMPOS DE tbl_cliente)
$cliente_a_editar = [
    'id_cliente' => '',
    'tipo' => '',
    'rfc' => '',
    'nombres' => '',
    'apellido_p' => '',
    'apellido_m' => '',
    'razon_social' => '',
    'nombre_comercial' => '',
    'regimen_fiscal' => '',
    'pais' => '',
    'estado' => '',
    'ciudad' => '',
    'localidad' => '',
    'colonia' => '',
    'cp' => '',
    'calle' => '',
    'no_ext' => '',
    'no_int' => '',
    'correo_principal' => '',
    'telefono_principal' => '', // <<-- AGREGADO
    'telefono_adicional' => '', // <<-- AGREGADO
    'activo' => 0
];

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: EDITAR (UPDATE - Guardar Cambios)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion_edicion']) && $_POST['accion_edicion'] == 'guardar_edicion') {

    // 1. Recolección y saneamiento de datos (INCLUYENDO TODOS LOS CAMPOS NUEVOS)
    $id_cliente = filter_input(INPUT_POST, 'id_cliente', FILTER_VALIDATE_INT);
    $tipo = trim(filter_input(INPUT_POST, 'tipo_edit', FILTER_SANITIZE_STRING));
    $rfc = trim(filter_input(INPUT_POST, 'rfc_edit', FILTER_SANITIZE_STRING));
    $correo_principal = trim(filter_input(INPUT_POST, 'correo_principal_edit', FILTER_SANITIZE_EMAIL));
    $activo = isset($_POST['activo_edit']) ? 1 : 0;
    
    // CAMPOS DE TELÉFONO AGREGADOS
    $telefono_principal = trim(filter_input(INPUT_POST, 'telefono_principal_edit', FILTER_SANITIZE_STRING));
    $telefono_adicional = trim(filter_input(INPUT_POST, 'telefono_adicional_edit', FILTER_SANITIZE_STRING));

    // Nuevos campos (existentes)
    $nombre_comercial = trim(filter_input(INPUT_POST, 'nombre_comercial_edit', FILTER_SANITIZE_STRING));
    $regimen_fiscal = trim(filter_input(INPUT_POST, 'regimen_fiscal_edit', FILTER_SANITIZE_STRING));
    $pais = trim(filter_input(INPUT_POST, 'pais_edit', FILTER_SANITIZE_STRING));
    $estado = trim(filter_input(INPUT_POST, 'estado_edit', FILTER_SANITIZE_STRING));
    $ciudad = trim(filter_input(INPUT_POST, 'ciudad_edit', FILTER_SANITIZE_STRING));
    $localidad = trim(filter_input(INPUT_POST, 'localidad_edit', FILTER_SANITIZE_STRING));
    $colonia = trim(filter_input(INPUT_POST, 'colonia_edit', FILTER_SANITIZE_STRING));
    $cp = trim(filter_input(INPUT_POST, 'cp_edit', FILTER_SANITIZE_STRING));
    $calle = trim(filter_input(INPUT_POST, 'calle_edit', FILTER_SANITIZE_STRING));
    $no_ext = trim(filter_input(INPUT_POST, 'no_ext_edit', FILTER_SANITIZE_STRING));
    $no_int = trim(filter_input(INPUT_POST, 'no_int_edit', FILTER_SANITIZE_STRING));


    $nombres = $apellido_p = $apellido_m = $razon_social = NULL;

    // 2. Manejo de campos condicionales
    if ($tipo === 'Fisica') {
        $nombres = trim(filter_input(INPUT_POST, 'nombres_edit', FILTER_SANITIZE_STRING));
        $apellido_p = trim(filter_input(INPUT_POST, 'apellido_p_edit', FILTER_SANITIZE_STRING));
        $apellido_m = trim(filter_input(INPUT_POST, 'apellido_m_edit', FILTER_SANITIZE_STRING));
    } elseif ($tipo === 'Moral') {
        $razon_social = trim(filter_input(INPUT_POST, 'razon_social_edit', FILTER_SANITIZE_STRING));
    }

    // 3. Validación básica
    if ($id_cliente && !empty($rfc) && !empty($correo_principal)) {
        try {

            // =========================================================================
            // 4. LÓGICA DE VERIFICACIÓN DE RFC DUPLICADO (MODIFICADA)
            // Permite 'XAXX010101000' y 'XEXX010101000' ser duplicados.
            // =========================================================================
            $es_rfc_generico = ($rfc === 'XAXX010101000' || $rfc === 'XEXX010101000');
            $rfc_esta_duplicado = false;

            if (!$es_rfc_generico) {
                // Solo si NO es un RFC genérico, se verifica la duplicidad
                $check_sql = "SELECT COUNT(*) FROM tbl_clientes WHERE rfc = ? AND id_cliente != ?";
                $check_stmt = $pdo->prepare($check_sql);
                $check_stmt->execute([$rfc, $id_cliente]);

                if ($check_stmt->fetchColumn() > 0) {
                    $rfc_esta_duplicado = true;
                }
            }

            if ($rfc_esta_duplicado) {
                $mensaje = "<p class='error-message'>❌ Error: El RFC **{$rfc}** ya está asignado a otro cliente.</p>";
            } else {
                // 5. Procede el UPDATE (Se ejecuta si ES genérico O si NO está duplicado)
                $sql_update = "
                    UPDATE tbl_clientes SET
                        tipo = ?, rfc = ?, nombres = ?, apellido_p = ?, apellido_m = ?,
                        razon_social = ?, correo_principal = ?, activo = ?,
                        nombre_comercial = ?, regimen_fiscal = ?, pais = ?, estado = ?,
                        ciudad = ?, localidad = ?, colonia = ?, cp = ?, calle = ?,
                        no_ext = ?, no_int = ?,
                        telefono_principal = ?, telefono_adicional = ?
                    WHERE id_cliente = ?"; // <<-- CAMPOS AGREGADOS AQUI
                $stmt_update = $pdo->prepare($sql_update);

                $parametros = [
                    $tipo, $rfc, $nombres, $apellido_p, $apellido_m,
                    $razon_social, $correo_principal, $activo,
                    // Parámetros de campos nuevos (fiscales/comerciales/dirección):
                    $nombre_comercial, $regimen_fiscal, $pais, $estado,
                    $ciudad, $localidad, $colonia, $cp, $calle,
                    $no_ext, $no_int,
                    // Parámetros de teléfono:
                    $telefono_principal, $telefono_adicional, // <<-- PARÁMETROS AGREGADOS
                    $id_cliente // ID al final
                ];

                if ($stmt_update->execute($parametros)) {
                    header("Location: lista_clientes.php?status=updated&nombre=" . urlencode($rfc));
                    exit();
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al actualizar el cliente.</p>";
                }
            }
            // =========================================================================

        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
        }
    } else {
        $mensaje = "<p class='error-message'>❌ ID, RFC o Correo Principal inválido/faltante para edición.</p>";
    }
}


// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CARGAR DATOS PARA EDICIÓN
// ----------------------------------------------------
if (isset($_GET['accion']) && $_GET['accion'] == 'editar' && isset($_GET['id'])) {
    $id_a_editar = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

    if ($id_a_editar) {
        try {
            // SELECT completo (AQUÍ SE AGREGAN TODOS LOS CAMPOS NUEVOS)
            $sql_select = "
                SELECT
                    id_cliente, tipo, rfc, nombres, apellido_p, apellido_m,
                    razon_social, correo_principal, activo,
                    nombre_comercial, regimen_fiscal, pais, estado,
                    ciudad, localidad, colonia, cp, calle, no_ext, no_int,
                    telefono_principal, telefono_adicional  -- <<-- AGREGADO AQUI
                FROM tbl_clientes
                WHERE id_cliente = :id";
            $stmt_select = $pdo->prepare($sql_select);
            $stmt_select->bindParam(':id', $id_a_editar, PDO::PARAM_INT);
            $stmt_select->execute();

            if ($stmt_select->rowCount() == 1) {
                $cliente_a_editar = $stmt_select->fetch(PDO::FETCH_ASSOC);
                $modo_edicion = true;
            } else {
                $mensaje = "<p class='error-message'>❌ Cliente no encontrado.</p>";
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error al cargar datos para edición: " . $e->getMessage() . "</p>";
        }
    }
}


// ----------------------------------------------------
// LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
// ----------------------------------------------------
if (isset($_GET['status'])) {
    if ($_GET['status'] == 'updated' && isset($_GET['nombre'])) {
           $rfc_actualizado = htmlspecialchars(urldecode($_GET['nombre']));
           $mensaje = "<p class='exito-message'>✅ Cliente con RFC '{$rfc_actualizado}' actualizado correctamente.</p>";
    }
}

try {
    // Consulta PRINCIPAL
    $sql = "
        SELECT
            id_cliente,
            tipo,
            rfc,
            nombres,
            apellido_p,
            apellido_m,
            razon_social,
            correo_principal,
            activo
        FROM
            tbl_clientes
        ORDER BY
            tipo, razon_social ASC, apellido_p ASC
    ";
    $stmt = $pdo->query($sql);
    $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    if (empty($mensaje)) {
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la lista de clientes. " . $e->getMessage() . "</p>";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Listado de Clientes - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* Estilos Base de la Plantilla */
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

        /* Estilos de Tabla y Botones */
        .table-wrapper { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); text-align: left; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9em; }
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        /* CAMBIO APLICADO AQUÍ: #046240 fue reemplazado por #34495e */
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        .action-link { text-decoration: none; font-size: 1.2em; display: block; text-align: center; }
        .action-edit { color: #034C32; }
        .btn-crear { display: inline-block; background-color: #2ecc71; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; }
        .btn-crear:hover { background-color: #27ae60; }
        .btn-crear i { margin-right: 5px; }
        .status-icon { font-size: 1.5em; text-align: center; display: block; }
        .status-active { color: #2ecc71; }
        .status-inactive { color: #e74c3c; }

        /* Estilos Responsive */
        @media (max-width: 600px) {
            .table-wrapper { padding: 10px; }
            .data-table th, .data-table td { padding: 8px; font-size: 0.8em; }
            /* Ocultar columnas menos importantes en móvil */
            .data-table th:nth-child(1), .data-table td:nth-child(1) { display: none; } /* Ocultar ID */
            .data-table th:nth-child(4), .data-table td:nth-child(4) { width: 100px; max-width: 100px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } /* Limitar correo */
        }

        /* Estilos del Modal */
        .modal-overlay {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background-color: rgba(0, 0, 0, 0.7); z-index: 1050;
            display: flex; justify-content: center; align-items: center;
        }

        .modal-content {
            background-color: white; padding: 30px; border-radius: 8px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3); max-width: 800px; /* Ancho aumentado para más campos */
            width: 90%; position: relative; text-align: left; max-height: 90vh; overflow-y: auto;
        }

        .modal-content h2 {
            color: #34495e; margin-top: 0; border-bottom: 2px solid #ecf0f1;
            padding-bottom: 10px;
        }
        .modal-content h3 {
            color: #046240; margin-top: 25px; border-bottom: 1px solid #ecf0f1;
            padding-bottom: 5px; font-size: 1.2em;
        }

        .form-edit label { display: block; margin: 15px 0 5px; font-weight: bold; color: #34495e; }
        .form-edit input[type="text"], .form-edit input[type="email"], .form-edit select {
            width: 100%; padding: 12px; margin-bottom: 15px; border: 1px solid #ccc;
            border-radius: 4px; box-sizing: border-box; font-size: 1em;
        }

        .form-edit .checkbox-group {
            display: flex; align-items: center; margin-bottom: 25px;
        }
        .form-edit .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }

        .modal-buttons {
            display: flex; justify-content: space-between; gap: 10px; margin-top: 20px;
        }

        .btn-guardar-modal, .btn-cancelar-modal {
            flex-grow: 1; padding: 10px 15px; border: none; border-radius: 4px;
            cursor: pointer; font-weight: bold; transition: background-color 0.2s;
            font-size: 1em; text-align: center; display: block;
        }

        .btn-guardar-modal { background-color: #046240; color: white; }
        .btn-guardar-modal:hover { background-color: #034C32; }

        .btn-cancelar-modal { background-color: #95a5a6; color: white; text-decoration: none; line-height: normal; }
        .btn-cancelar-modal:hover { background-color: #7f8c8d; }

        /* Layout del modal para 2 columnas */
        .form-row-modal { display: flex; gap: 20px; }
        .form-row-modal > div { flex: 1; }

    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="<?php echo htmlspecialchars($ruta_listado_modulos); ?>" class="welcome-text">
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
            <h4>Listado de Clientes</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fas fa-users"></i> Clientes Registrados</h1>

        <a href="<?php echo htmlspecialchars($ruta_nuevo_cliente); ?>" class="btn-crear">
            <i class="fas fa-plus"></i> Nuevo Cliente
        </a>

        <?php if (count($clientes) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tipo</th>
                        <th>RFC</th>
                        <th>Nombre / Razón Social</th>
                        <th>Correo Principal</th>
                        <th style="text-align: center;">Estado</th>
                        <th style="text-align: center;">Editar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clientes as $cliente):
                        // Lógica para mostrar Nombre o Razón Social
                        if ($cliente['tipo'] === 'Fisica') {
                            $nombre_display = trim(htmlspecialchars($cliente['nombres'] . ' ' . $cliente['apellido_p'] . ' ' . $cliente['apellido_m']));
                        } else {
                            $nombre_display = htmlspecialchars($cliente['razon_social']);
                        }
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cliente['id_cliente']); ?></td>
                            <td><?php echo htmlspecialchars($cliente['tipo']); ?></td>
                            <td><?php echo htmlspecialchars($cliente['rfc']); ?></td>
                            <td><?php echo $nombre_display ?: 'N/A'; ?></td>
                            <td><?php echo htmlspecialchars($cliente['correo_principal']); ?></td>

                            <td style="text-align: center;">
                                <?php if ($cliente['activo'] == 1): ?>
                                    <span class="status-icon status-active" title="Activo"><i class="fas fa-check-circle"></i></span>
                                <?php else: ?>
                                    <span class="status-icon status-inactive" title="Inactivo"><i class="fas fa-times-circle"></i></span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align: center;">
                                <a href="lista_clientes.php?accion=editar&id=<?php echo htmlspecialchars($cliente['id_cliente']); ?>" class="action-link action-edit" title="Editar Cliente">
                                    <i class="fas fa-edit"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay clientes registrados. ¡Crea uno nuevo para empezar!</p>
        <?php endif; ?>

    </div>

    <?php if ($modo_edicion): ?>
        <div class="modal-overlay">
            <div class="modal-content">
                <h2><i class="fas fa-edit"></i> Editar Cliente: ID <?php echo htmlspecialchars($cliente_a_editar['id_cliente']); ?></h2>

                <form method="POST" class="form-edit" action="lista_clientes.php">
                    <input type="hidden" name="accion_edicion" value="guardar_edicion">
                    <input type="hidden" name="id_cliente" value="<?php echo htmlspecialchars($cliente_a_editar['id_cliente']); ?>">

                    <h3>Datos Generales y Contacto</h3>
                    <div class="form-row-modal">
                        <div>
                            <label for="tipo_edit">Tipo de Persona:</label>
                            <select id="tipo_edit" name="tipo_edit" required>
                                <option value="Fisica" <?php echo ($cliente_a_editar['tipo'] === 'Fisica') ? 'selected' : ''; ?>>Física</option>
                                <option value="Moral" <?php echo ($cliente_a_editar['tipo'] === 'Moral') ? 'selected' : ''; ?>>Moral</option>
                            </select>
                        </div>
                        <div>
                            <label for="rfc_edit">RFC:</label>
                            <input type="text" id="rfc_edit" name="rfc_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['rfc']); ?>" required maxlength="13" autofocus>

                            <div style="display: flex; gap: 15px; margin-top: -10px; margin-bottom: 15px;">
                                <div style="display: flex; align-items: center;">
                                    <input type="checkbox" id="rfc_nacional_gen_edit" name="rfc_gen_nacional"
                                        data-rfc="XAXX010101000"
                                        <?php echo ($cliente_a_editar['rfc'] === 'XAXX010101000') ? 'checked' : ''; ?>>
                                    <label for="rfc_nacional_gen_edit" style="margin: 0 0 0 5px; font-weight: normal; color: #555; font-size: 0.9em;">Nacional (XAXX)</label>
                                </div>

                                <div style="display: flex; align-items: center;">
                                    <input type="checkbox" id="rfc_extranjero_gen_edit" name="rfc_gen_extranjero"
                                        data-rfc="XEXX010101000"
                                        <?php echo ($cliente_a_editar['rfc'] === 'XEXX010101000') ? 'checked' : ''; ?>>
                                    <label for="rfc_extranjero_gen_edit" style="margin: 0 0 0 5px; font-weight: normal; color: #555; font-size: 0.9em;">Extranjero (XEXX)</label>
                                </div>
                            </div>
                            </div>
                    </div>

                    <label for="correo_principal_edit">Correo Principal:</label>
                    <input type="email" id="correo_principal_edit" name="correo_principal_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['correo_principal']); ?>" required>

                    <div class="form-row-modal">
                        <div>
                            <label for="telefono_principal_edit">Teléfono Principal:</label>
                            <input type="text" id="telefono_principal_edit" name="telefono_principal_edit"
                                                 value="<?php echo htmlspecialchars($cliente_a_editar['telefono_principal']); ?>" maxlength="20">
                        </div>
                        <div>
                            <label for="telefono_adicional_edit">Teléfono Adicional:</label>
                            <input type="text" id="telefono_adicional_edit" name="telefono_adicional_edit"
                                                 value="<?php echo htmlspecialchars($cliente_a_editar['telefono_adicional']); ?>" maxlength="20">
                        </div>
                    </div>
                    <div id="campos-fisica" style="<?php echo ($cliente_a_editar['tipo'] === 'Moral') ? 'display: none;' : ''; ?>">
                        <h3>Datos de Persona Física</h3>
                        <div class="form-row-modal">
                            <div>
                                <label for="nombres_edit">Nombres:</label>
                                <input type="text" id="nombres_edit" name="nombres_edit"
                                               value="<?php echo htmlspecialchars($cliente_a_editar['nombres']); ?>">
                            </div>
                            <div>
                                <label for="apellido_p_edit">Apellido Paterno:</label>
                                <input type="text" id="apellido_p_edit" name="apellido_p_edit"
                                               value="<?php echo htmlspecialchars($cliente_a_editar['apellido_p']); ?>">
                            </div>
                        </div>
                        <label for="apellido_m_edit">Apellido Materno:</label>
                        <input type="text" id="apellido_m_edit" name="apellido_m_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['apellido_m']); ?>">
                    </div>

                    <div id="campos-moral" style="<?php echo ($cliente_a_editar['tipo'] === 'Fisica' || empty($cliente_a_editar['tipo'])) ? 'display: none;' : ''; ?>">
                        <h3>Datos de Persona Moral</h3>
                        <label for="razon_social_edit">Razón Social:</label>
                        <input type="text" id="razon_social_edit" name="razon_social_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['razon_social']); ?>">
                    </div>

                    <h3>Datos Fiscales y Comerciales</h3>
                    <div class="form-row-modal">
                        <div>
                            <label for="regimen_fiscal_edit">Régimen Fiscal:</label>
                            <select id="regimen_fiscal_edit" name="regimen_fiscal_edit">
                                <option value="" <?php echo ($cliente_a_editar['regimen_fiscal'] === '') ? 'selected' : ''; ?>>-- Seleccione Régimen --</option>
                                <option value="601" <?php echo ($cliente_a_editar['regimen_fiscal'] === '601') ? 'selected' : ''; ?>>601 - REGIMEN GENERAL DE LEY PERSONAS MORALES</option>
                                <option value="602" <?php echo ($cliente_a_editar['regimen_fiscal'] === '602') ? 'selected' : ''; ?>>602 - RÉGIMEN SIMPLIFICADO DE LEY PERSONAS MORALES</option>
                                <option value="603" <?php echo ($cliente_a_editar['regimen_fiscal'] === '603') ? 'selected' : ''; ?>>603 - PERSONAS MORALES CON FINES NO LUCRATIVOS</option>
                                <option value="604" <?php echo ($cliente_a_editar['regimen_fiscal'] === '604') ? 'selected' : ''; ?>>604 - RÉGIMEN DE PEQUEÑOS CONTRIBUYENTES</option>
                                <option value="605" <?php echo ($cliente_a_editar['regimen_fiscal'] === '605') ? 'selected' : ''; ?>>605 - RÉGIMEN DE SUELDOS Y SALARIOS E INGRESOS ASIMILADOS A SALARIOS</option>
                                <option value="606" <?php echo ($cliente_a_editar['regimen_fiscal'] === '606') ? 'selected' : ''; ?>>606 - RÉGIMEN DE ARRENDAMIENTO</option>
                                <option value="607" <?php echo ($cliente_a_editar['regimen_fiscal'] === '607') ? 'selected' : ''; ?>>607 - RÉGIMEN DE ENAJENACIÓN O ADQUISICIÓN DE BIENES</option>
                                <option value="608" <?php echo ($cliente_a_editar['regimen_fiscal'] === '608') ? 'selected' : ''; ?>>608 - RÉGIMEN DE LOS DEMÁS INGRESOS</option>
                                <option value="609" <?php echo ($cliente_a_editar['regimen_fiscal'] === '609') ? 'selected' : ''; ?>>609 - RÉGIMEN DE CONSOLIDACIÓN</option>
                                <option value="610" <?php echo ($cliente_a_editar['regimen_fiscal'] === '610') ? 'selected' : ''; ?>>610 - RÉGIMEN RESIDENTES EN EL EXTRANJERO SIN ESTABLECIMIENTO PERMANENTE EN MÉXICO</option>
                                <option value="611" <?php echo ($cliente_a_editar['regimen_fiscal'] === '611') ? 'selected' : ''; ?>>611 - RÉGIMEN DE INGRESOS POR DIVIDENDOS (SOCIOS Y ACCIONISTAS)</option>
                                <option value="612" <?php echo ($cliente_a_editar['regimen_fiscal'] === '612') ? 'selected' : ''; ?>>612 - RÉGIMEN DE LAS PERSONAS FÍSICAS CON ACTIVIDADES EMPRESARIALES Y PROFESIONALES</option>
                                <option value="613" <?php echo ($cliente_a_editar['regimen_fiscal'] === '613') ? 'selected' : ''; ?>>613 - RÉGIMEN INTERMEDIO DE LAS PERSONAS FÍSICAS CON ACTIVIDADES EMPRESARIALES</option>
                                <option value="614" <?php echo ($cliente_a_editar['regimen_fiscal'] === '614') ? 'selected' : ''; ?>>614 - RÉGIMEN DE LOS INGRESOS POR INTERESES</option>
                                <option value="615" <?php echo ($cliente_a_editar['regimen_fiscal'] === '615') ? 'selected' : ''; ?>>615 - RÉGIMEN DE LOS INGRESOS POR OBTENCIÓN DE PREMIOS</option>
                                <option value="616" <?php echo ($cliente_a_editar['regimen_fiscal'] === '616') ? 'selected' : ''; ?>>616 - SIN OBLIGACIONES FISCALES</option>
                                <option value="617" <?php echo ($cliente_a_editar['regimen_fiscal'] === '617') ? 'selected' : ''; ?>>617 - PEMEX</option>
                                <option value="618" <?php echo ($cliente_a_editar['regimen_fiscal'] === '618') ? 'selected' : ''; ?>>618 - RÉGIMEN SIMPLIFICADO DE LEY PERSONAS FÍSICAS</option>
                                <option value="619" <?php echo ($cliente_a_editar['regimen_fiscal'] === '619') ? 'selected' : ''; ?>>619 - INGRESOS POR LA OBTENCIÓN DE PRÉSTAMOS</option>
                                <option value="620" <?php echo ($cliente_a_editar['regimen_fiscal'] === '620') ? 'selected' : ''; ?>>620 - SOCIEDADES COOPERATIVAS DE PRODUCCIÓN QUE OPTAN POR DIFERIR SUS INGRESOS.</option>
                                <option value="621" <?php echo ($cliente_a_editar['regimen_fiscal'] === '621') ? 'selected' : ''; ?>>621 - RÉGIMEN DE INCORPORACIÓN FISCAL</option>
                                <option value="622" <?php echo ($cliente_a_editar['regimen_fiscal'] === '622') ? 'selected' : ''; ?>>622 - RÉGIMEN DE ACTIVIDADES AGRÍCOLAS, GANADERAS, SILVÍCOLAS Y PESQUERAS PM</option>
                                <option value="623" <?php echo ($cliente_a_editar['regimen_fiscal'] === '623') ? 'selected' : ''; ?>>623 - RÉGIMEN DE OPCIONAL PARA GRUPOS DE SOCIEDADES</option>
                                <option value="624" <?php echo ($cliente_a_editar['regimen_fiscal'] === '624') ? 'selected' : ''; ?>>624 - RÉGIMEN DE LOS COORDINADOS</option>
                                <option value="625" <?php echo ($cliente_a_editar['regimen_fiscal'] === '625') ? 'selected' : ''; ?>>625 - RÉGIMEN DE LAS ACTIVIDADES EMPRESARIALES CON INGRESOS A TRAVÉS DE PLATAFORMAS TECNOLÓGICAS.</option>
                                <option value="626" <?php echo ($cliente_a_editar['regimen_fiscal'] === '626') ? 'selected' : ''; ?>>626 - RÉGIMEN SIMPLIFICADO DE CONFIANZA</option>
                            </select>
                        </div>
                        <div>
                            <label for="nombre_comercial_edit">Nombre Comercial:</label>
                            <input type="text" id="nombre_comercial_edit" name="nombre_comercial_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['nombre_comercial']); ?>">
                        </div>
                    </div>

                    <h3>Dirección Fiscal</h3>
                    <div class="form-row-modal">
                        <div>
                            <label for="pais_edit">País:</label>
                            <input type="text" id="pais_edit" name="pais_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['pais']); ?>">
                        </div>
                        <div>
                            <label for="estado_edit">Estado:</label>
                            <input type="text" id="estado_edit" name="estado_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['estado']); ?>">
                        </div>
                    </div>

                    <div class="form-row-modal">
                        <div>
                            <label for="ciudad_edit">Ciudad:</label>
                            <input type="text" id="ciudad_edit" name="ciudad_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['ciudad']); ?>">
                        </div>
                        <div>
                            <label for="localidad_edit">Localidad:</label>
                            <input type="text" id="localidad_edit" name="localidad_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['localidad']); ?>">
                        </div>
                    </div>

                    <div class="form-row-modal">
                        <div>
                            <label for="colonia_edit">Colonia:</label>
                            <input type="text" id="colonia_edit" name="colonia_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['colonia']); ?>">
                        </div>
                        <div>
                            <label for="cp_edit">C.P.:</label>
                            <input type="text" id="cp_edit" name="cp_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['cp']); ?>" maxlength="10">
                        </div>
                    </div>

                    <label for="calle_edit">Calle:</label>
                    <input type="text" id="calle_edit" name="calle_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['calle']); ?>">

                    <div class="form-row-modal">
                        <div>
                            <label for="no_ext_edit">No. Exterior:</label>
                            <input type="text" id="no_ext_edit" name="no_ext_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['no_ext']); ?>" maxlength="20">
                        </div>
                        <div>
                            <label for="no_int_edit">No. Interior:</label>
                            <input type="text" id="no_int_edit" name="no_int_edit"
                                             value="<?php echo htmlspecialchars($cliente_a_editar['no_int']); ?>" maxlength="20">
                        </div>
                    </div>

                    <div class="checkbox-group">
                        <input type="checkbox" id="activo_edit" name="activo_edit" value="1"
                                             <?php echo ($cliente_a_editar['activo'] == 1) ? 'checked' : ''; ?>>
                        <label for="activo_edit">Activo (Visible en el sistema)</label>
                    </div>

                    <div class="modal-buttons">
                        <button type="submit" class="btn-guardar-modal">
                            <i class="fas fa-save"></i> Guardar Cambios
                        </button>

                        <a href="lista_clientes.php" class="btn-cancelar-modal">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const tipoSelect = document.getElementById('tipo_edit');
            const camposFisica = document.getElementById('campos-fisica');
            const nombresInput = document.getElementById('nombres_edit');
            const apellidoPInput = document.getElementById('apellido_p_edit');
            const camposMoral = document.getElementById('campos-moral');
            const razonSocialInput = document.getElementById('razon_social_edit');

            if (!tipoSelect) return; // Salir si no estamos en modo edición (el modal no existe)

            function toggleModalFields() {
                const tipo = tipoSelect.value;

                // Limpiar atributos required para reasignarlos
                nombresInput.removeAttribute('required');
                apellidoPInput.removeAttribute('required');
                razonSocialInput.removeAttribute('required');

                if (tipo === 'Fisica') {
                    camposFisica.style.display = 'block';
                    camposMoral.style.display = 'none';
                } else if (tipo === 'Moral') {
                    camposFisica.style.display = 'none';
                    camposMoral.style.display = 'block';
                }
            }

            // =======================================================
            // AÑADIDO: LÓGICA DE CHECKS RFC GENÉRICO PARA EDICIÓN
            // =======================================================
            const rfcInput = document.getElementById('rfc_edit');
            const rfcNacionalGenCheck = document.getElementById('rfc_nacional_gen_edit');
            const rfcExtranjeroGenCheck = document.getElementById('rfc_extranjero_gen_edit');

            if (rfcInput && rfcNacionalGenCheck && rfcExtranjeroGenCheck) {

                function handleGenericRfcCheck(checkbox, otherCheckbox, rfcValue) {
                    if (checkbox.checked) {
                        // Rellenar el input
                        rfcInput.value = rfcValue;
                        // Desmarcar el otro check
                        otherCheckbox.checked = false;
                    } else {
                        // Si desmarcan, y el RFC es el mismo, lo borramos para forzar a poner uno real
                        if (rfcInput.value === rfcValue) {
                            rfcInput.value = '';
                        }
                    }
                }

                // Listener para RFC Nacional (XAXX)
                rfcNacionalGenCheck.addEventListener('change', function() {
                    const rfcValue = this.dataset.rfc; // 'XAXX010101000'
                    handleGenericRfcCheck(this, rfcExtranjeroGenCheck, rfcValue);
                });

                // Listener para RFC Extranjero (XEXX)
                rfcExtranjeroGenCheck.addEventListener('change', function() {
                    const rfcValue = this.dataset.rfc; // 'XEXX010101000'
                    handleGenericRfcCheck(this, rfcNacionalGenCheck, rfcValue);
                });

                // Monitorear el input para desmarcar los checks si el usuario escribe un RFC diferente
                rfcInput.addEventListener('input', function() {
                    const rfcValue = this.value.toUpperCase();
                    // Desmarca Nacional si no coincide
                    if (rfcValue !== rfcNacionalGenCheck.dataset.rfc) {
                        rfcNacionalGenCheck.checked = false;
                    }
                    // Desmarca Extranjero si no coincide
                    if (rfcValue !== rfcExtranjeroGenCheck.dataset.rfc) {
                        rfcExtranjeroGenCheck.checked = false;
                    }
                });
            }
            // =======================================================

            // Inicializar y manejar cambios
            toggleModalFields();
            tipoSelect.addEventListener('change', toggleModalFields);
        });
    </script>
</body>
</html>