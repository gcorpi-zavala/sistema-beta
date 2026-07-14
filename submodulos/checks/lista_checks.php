<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID DEFINITIVO: 42
$id_submodulo_actual = 42;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen_logo = "../../images/{$nombre_archivo}";
$ruta_checador = "check.php";
$ruta_directorio_checks = "../../image_reloj_checador/";
$chequeos = [];
$mensaje = "";

// --- LÓGICA DE FILTROS ---
// Obtener la fecha actual como valores por defecto
$current_year = date('Y');
$current_month = date('m');
$current_day = date('d');

// Capturar filtros del GET o usar valores actuales
$selected_year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT) ?: $current_year;
$selected_month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT) ?: $current_month;
$selected_day = filter_input(INPUT_GET, 'day', FILTER_VALIDATE_INT) ?: $current_day;

// 1. Crear la fecha de filtro completa (YYYY-MM-DD)
// Se asegura de que el mes y día tengan dos dígitos para la consulta
$fecha_filtro = "{$selected_year}-" . str_pad($selected_month, 2, '0', STR_PAD_LEFT) . "-" . str_pad($selected_day, 2, '0', STR_PAD_LEFT);

// 2. Crear las opciones de tiempo para los dropdowns
$years = range($current_year, $current_year - 5); // 5 años atrás
$months = [
    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
    7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
];
$days = range(1, 31);

// ----------------------------------------------------
// LÓGICA DE LECTURA (READ) y CONSULTA PRINCIPAL
// ----------------------------------------------------

try {
    // Aplicar el filtro de fecha
    $sql_filtro = "WHERE t1.fecha = :fecha_filtro";

    // Consulta PRINCIPAL CORREGIDA: Concatenación de nombre, apellido_p y apellido_m
    $sql = "
        SELECT 
            t1.fecha,
            t1.hora_entrada,
            t1.hora_salida,
            t1.ruta_imagen_entrada,
            t1.ruta_imagen_salida,
            -- CONCATENACIÓN DE NOMBRE COMPLETO CON ESPACIOS
            CONCAT(t2.nombre, ' ', t2.apellido_p, ' ', t2.apellido_m) AS nombre_usuario
        FROM 
            tbl_checks t1
        JOIN 
            tbl_usuarios t2 ON t1.id_usuario = t2.id_usuario
        {$sql_filtro}
        ORDER BY 
            t1.hora_entrada DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':fecha_filtro', $fecha_filtro);
    $stmt->execute();
    $chequeos = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (\PDOException $e) {
    // Si el error sigue siendo 'Column not found', el mensaje será más específico
    $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . ". Confirma que en **tbl_usuarios** las columnas se llamen exactamente **nombre, apellido_p y apellido_m**.</p>";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Historial de Checks - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos Base */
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
        .data-table th, .data-table td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; vertical-align: middle; }
        .data-table th { background-color: #34495e; color: white; font-weight: bold; text-transform: uppercase; }
        .data-table tr:nth-child(even) { background-color: #f9f9f9; }
        .data-table tr:hover { background-color: #f1f1f1; }
        
        /* ESTILOS DE ESTADO (COLORES) */
        .status-check { color: #2ecc71; font-weight: bold; } /* VERDE para Check In */
        .status-salida-rojo { color: #e74c3c; font-weight: bold; } /* ROJO para Check Out (Corregido) */
        .status-missing { color: #7f8c8d; font-weight: bold; } /* GRIS para N/A */

        /* Estilos del Botón Principal */
        .btn-principal { display: inline-block; background-color: #3498db; color: white; padding: 10px 15px; border-radius: 4px; text-decoration: none; font-weight: bold; margin-bottom: 20px; transition: background-color 0.2s; }
        .btn-principal:hover { background-color: #2980b9; }
        .btn-principal i { margin-right: 5px; }

        /* Estilos específicos de la tabla */
        .check-img { max-width: 80px; height: auto; border-radius: 4px; border: 1px solid #ccc; cursor: pointer; }
        .check-img:hover { opacity: 0.8; }
        .data-table td:nth-child(4), .data-table td:nth-child(6) { text-align: center; width: 120px; } /* Ajuste de ancho para las imágenes */
        
        /* Estilos para el contenedor de filtros */
        .filter-container {
            display: flex;
            gap: 15px;
            align-items: center;
            margin-bottom: 20px;
            padding: 10px 0;
            border-bottom: 1px solid #ddd;
        }
        .filter-container label { font-weight: bold; color: #34495e; }
        .filter-container select { padding: 8px; border-radius: 4px; border: 1px solid #ccc; }
        .filter-container button {
            background-color: #b8860b;
            color: white;
            padding: 8px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
        }
        .filter-container button:hover { background-color: #a3750a; }

        @media (max-width: 768px) {
            .filter-container {
                flex-wrap: wrap;
                justify-content: center;
            }
            .filter-container button { margin-top: 10px; }
            .data-table td:nth-child(4), .data-table td:nth-child(6) { width: 60px; }
            .check-img { max-width: 50px; }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/checks.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen_logo)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen_logo; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Historial de Checks</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        <h1 style="text-align: center; color: #34495e;"><i class="fa-solid fa-calendar-check"></i> Registros de Asistencia</h1>

        <a href="<?php echo htmlspecialchars($ruta_checador); ?>" class="btn-principal">
            <i class="fas fa-clock"></i> Ir a Checador
        </a>
        
        <form method="GET" class="filter-container">
            <label for="day">Filtrar por Fecha:</label>
            <select name="day" id="day">
                <?php foreach ($days as $day): ?>
                    <option value="<?php echo $day; ?>" <?php echo ($day == $selected_day) ? 'selected' : ''; ?>>
                        <?php echo str_pad($day, 2, '0', STR_PAD_LEFT); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="month" id="month">
                <?php foreach ($months as $num => $name): ?>
                    <option value="<?php echo $num; ?>" <?php echo ($num == $selected_month) ? 'selected' : ''; ?>>
                        <?php echo $name; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="year" id="year">
                <?php foreach ($years as $year): ?>
                    <option value="<?php echo $year; ?>" <?php echo ($year == $selected_year) ? 'selected' : ''; ?>>
                        <?php echo $year; ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <button type="submit"><i class="fas fa-search"></i> Buscar</button>
        </form>

        <?php if (count($chequeos) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 10%;">Fecha</th>
                        <th>Usuario (Nombre Completo)</th>
                        <th style="width: 10%;">Check In</th>
                        <th style="width: 15%;">Imagen Check In</th>
                        <th style="width: 10%;">Check Out</th>
                        <th style="width: 15%;">Imagen Check Out</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($chequeos as $check): ?>
                        <tr>
                            <td><?php echo date("d/m/Y", strtotime(htmlspecialchars($check['fecha']))); ?></td>
                            <td><?php echo htmlspecialchars($check['nombre_usuario'] ?? 'N/A'); ?></td>

                            <td style="text-align: center;">
                                <?php if ($check['hora_entrada']): ?>
                                    <span class="status-check"><?php echo htmlspecialchars($check['hora_entrada']); ?></span>
                                <?php else: ?>
                                    <span class="status-missing">N/A</span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align: center;">
                                <?php if ($check['ruta_imagen_entrada']): 
                                    $ruta_img_in = htmlspecialchars($ruta_directorio_checks . $check['ruta_imagen_entrada']);
                                ?>
                                    <img src="<?php echo $ruta_img_in; ?>" alt="Entrada" class="check-img" onclick="window.open('<?php echo $ruta_img_in; ?>', '_blank')">
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            
                            <td style="text-align: center;">
                                <?php if ($check['hora_salida']): ?>
                                    <span class="status-salida-rojo"><?php echo htmlspecialchars($check['hora_salida']); ?></span>
                                <?php else: ?>
                                    <span class="status-missing">N/A</span>
                                <?php endif; ?>
                            </td>
                            
                            <td style="text-align: center;">
                                <?php if ($check['ruta_imagen_salida']): 
                                    $ruta_img_out = htmlspecialchars($ruta_directorio_checks . $check['ruta_imagen_salida']);
                                ?>
                                    <img src="<?php echo $ruta_img_out; ?>" alt="Salida" class="check-img" onclick="window.open('<?php echo $ruta_img_out; ?>', '_blank')">
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p style="text-align: center; margin-top: 30px; color: #7f8c8d;">No hay registros de chequeo para la fecha seleccionada (<?php echo date("d/m/Y", strtotime($fecha_filtro)); ?>).</p>
        <?php endif; ?>

    </div>
    
</body>
</html>