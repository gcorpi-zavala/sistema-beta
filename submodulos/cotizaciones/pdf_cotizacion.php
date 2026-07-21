<?php
// generar_pdf.php - CARGA DE DATOS EN EL FORMATO ORIGINAL DEL USUARIO

// =================================================================================
// 1. CONFIGURACIÓN INICIAL Y CONEXIÓN A LA BASE DE DATOS (PDO con Seguridad)
// =================================================================================
// ID del submódulo para PDF Cotizaciones (18)
$id_submodulo_actual = 18; 

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =================================================================================
$ruta_nueva_cotizacion = "nueva_cotizacion.php"; 
$mensaje = ""; 

$conn_error = false; 

$id_cotizacion = 0;
$cotizacion_db = null;
$detalles_db = [];

// Inicialización de variables para sede y logo
$sede_nombre_corto = 'S'; // Inicializar el nombre corto de la sede (por defecto 'S')
$id_sede_cotizacion = 0; // ID de la sede de la cotización
// Ruta inicial del logo (se asume un logo genérico si falla la carga)
$ruta_logo = "../../images/logo.png"; // Ruta por defecto (ajusta el nombre si es necesario)

// --- VARIABLES DE SEDE DINÁMICAS ---
$nombre_comercial_sede = "Servicios de Telecomunicaciones Integrales y<br> Computacionales de México";
$rfc_emisor_sede = "GMT240530R54";
// -----------------------------------

// --- NUEVAS VARIABLES BANCARIAS ---
$id_banco_sede = 0; // Inicializar ID del banco
$numero_cuenta = ''; // Equivalente a $clabe_interbancaria
$nombre_razon_social = ''; // Equivalente a $nombre_beneficiario
$nombre_banco = ''; // Equivalente a $nombre_banco
// -----------------------------------

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: Obtención de ID
// ----------------------------------------------------
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id_cotizacion = intval($_GET['id']);
} else {
    // Si no hay ID, asignamos 0 y mostramos un mensaje de error dentro del contenedor.
    $id_cotizacion = 0;
    $mensaje = "<p class='error-message'>❌ Error: ID de cotización no proporcionado o inválido.</p>";
}

// =================================================================================
// 2. LÓGICA PARA CARGAR DATOS (Usando PDO)
// =================================================================================
$cotizacion_cargada = false;
$productos_cargados = [];
$solicitante_nombre = 'N/A'; // Inicializar el nombre del solicitante


if ($id_cotizacion > 0 && !$conn_error) {
    try {
        // 2.1. Consulta de la cotización principal (tbl_cotizaciones)
        // Se asume que 'id_sede' es una columna en tbl_cotizaciones
        $sql_cotizacion = "SELECT * FROM tbl_cotizaciones WHERE id_cotizacion = ?";
        $stmt_cotizacion = $pdo->prepare($sql_cotizacion);
        $stmt_cotizacion->execute([$id_cotizacion]);
        $cotizacion_db = $stmt_cotizacion->fetch(PDO::FETCH_ASSOC);

        if ($cotizacion_db) {
            $cotizacion_cargada = true;
            $id_usuario_cotizacion = $cotizacion_db['id_usuario'];
            // OBTENER ID DE LA SEDE DIRECTAMENTE DE LA COTIZACIÓN
            $id_sede_cotizacion = isset($cotizacion_db['id_sede']) ? $cotizacion_db['id_sede'] : 0;
            
            // 2.2. OBTENER NOMBRE DEL SOLICITANTE/USUARIO (Aún se necesita el nombre)
            $sql_usuario = "SELECT nombre, apellido_p, apellido_m FROM tbl_usuarios WHERE id_usuario = ?";
            $stmt_usuario = $pdo->prepare($sql_usuario);
            $stmt_usuario->execute([$id_usuario_cotizacion]);
            $usuario_db = $stmt_usuario->fetch(PDO::FETCH_ASSOC);

            if ($usuario_db) {
                 $nombre_completo = $usuario_db['nombre'] . ' ' . $usuario_db['apellido_p'] . ' ' . $usuario_db['apellido_m'];
                 $solicitante_nombre = htmlspecialchars(trim($nombre_completo));
            } else {
                 $solicitante_nombre = 'Usuario ID: ' . $id_usuario_cotizacion;
            }

            // 2.3. OBTENER NOMBRE CORTO DE LA SEDE, ID DEL BANCO Y RUTA DEL LOGO
            if ($id_sede_cotizacion > 0) {
                // Se consulta tbl_sedes usando el ID de la sede de la cotización, incluyendo nombre_comercial y rfc
                $sql_sede = "SELECT nombre_corto, id_banco, nombre_comercial, rfc FROM tbl_sedes WHERE id_sede = ?";
                $stmt_sede = $pdo->prepare($sql_sede);
                $stmt_sede->execute([$id_sede_cotizacion]); 
                $sede_db = $stmt_sede->fetch(PDO::FETCH_ASSOC);

                if ($sede_db) {
                    if (!empty($sede_db['nombre_corto'])) {
                         $sede_nombre_corto = strtoupper($sede_db['nombre_corto']);
                    }
                    // ASIGNACIÓN DE NOMBRE COMERCIAL Y RFC DE LA SEDE
                    if (!empty($sede_db['nombre_comercial'])) {
                        $nombre_comercial_sede = $sede_db['nombre_comercial'];
                    }
                    if (!empty($sede_db['rfc'])) {
                        $rfc_emisor_sede = $sede_db['rfc'];
                    }
                    // OBTENER EL ID DEL BANCO
                    $id_banco_sede = isset($sede_db['id_banco']) ? $sede_db['id_banco'] : 0;
                }
                
                // --- NUEVO: Construcción de la ruta de la imagen dinámica ---
                // f + [id_sede] + .png
                $nombre_archivo_logo = "f" . $id_sede_cotizacion . ".png";
                // Path from submodulos/cotizaciones/pdf_cotizacion.php to /images/
                $ruta_logo = "../../images/" . $nombre_archivo_logo;
                // --------------------------------------------------
            }

            // 2.4. Consulta de los detalles de la cotización (tbl_dcotizaciones)
            $sql_detalles = "SELECT * FROM tbl_dcotizaciones WHERE id_cotizacion = ?";
            $stmt_detalles = $pdo->prepare($sql_detalles);
            $stmt_detalles->execute([$id_cotizacion]);
            
            $productos_cargados = $stmt_detalles->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $mensaje = "<p class='error-message'>❌ Error: Cotización N°{$id_cotizacion} no encontrada.</p>";
        }
    } catch (\PDOException $e) {
        $cotizacion_cargada = false;
        $mensaje = "<p class='error-message'>❌ Error de base de datos: No se pudo cargar la cotización. Detalle: " . $e->getMessage() . "</p>";
    }
}

// =================================================================================
// 3. MAPEO DE DATOS A LAS VARIABLES DEL FORMATO
// =================================================================================
$monto_anticipo_db = 0.00; // Variable para el anticipo

// --- INICIO DE NUEVA LÓGICA BANCARIA (CARGA DINÁMICA) ---
// Variables de relleno en caso de que falle la carga del banco
$numero_cuenta = 'N/A'; // CLABE/Número de cuenta
$nombre_razon_social = 'N/A'; // Nombre del Beneficiario/Razón Social
$nombre_banco = 'N/A'; // Nombre del Banco

if ($id_banco_sede > 0 && $cotizacion_cargada) {
    try {
        // Consulta tbl_bancos usando el id_banco obtenido de tbl_sedes
        $sql_banco = "SELECT numero_cuenta, nombre_razon_social, nombre_banco FROM tbl_bancos WHERE id_banco = ?";
        $stmt_banco = $pdo->prepare($sql_banco);
        $stmt_banco->execute([$id_banco_sede]);
        $banco_db = $stmt_banco->fetch(PDO::FETCH_ASSOC);

        if ($banco_db) {
            // Asignación de las variables bancarias
            $numero_cuenta = htmlspecialchars($banco_db['numero_cuenta']);
            $nombre_razon_social = htmlspecialchars($banco_db['nombre_razon_social']);
            $nombre_banco = htmlspecialchars($banco_db['nombre_banco']);
        } else {
            // Si el id_banco existe pero no hay registro, se puede dejar un mensaje de error interno
            $mensaje .= "<p class='error-message'>⚠️ Advertencia: Cuenta bancaria (ID: {$id_banco_sede}) no encontrada.</p>";
        }
    } catch (\PDOException $e) {
         $mensaje .= "<p class='error-message'>❌ Error de DB al cargar la cuenta bancaria. Detalle: " . $e->getMessage() . "</p>";
    }
}
// --- FIN DE NUEVA LÓGICA BANCARIA (CARGA DINÁMICA) ---


if ($cotizacion_cargada) {
    // Datos de la Cabecera
    // Formato: [nombre_corto_sede] + "-" + [numero de conteo (ID) SIN CEROS]
    $cotizacion_n = $sede_nombre_corto . '-' . $cotizacion_db['conteo']; 
    $fecha_display = date('Y-m-d', strtotime($cotizacion_db['fecha']));

    // Datos del Cliente
    $empresa = htmlspecialchars($cotizacion_db['dc_empresa']);
    $rfc = htmlspecialchars($cotizacion_db['dc_rfc']);
    $direccion = htmlspecialchars($cotizacion_db['dc_direccion']);
    $telefono = htmlspecialchars($cotizacion_db['dc_telefono']);
    $solicitante = $solicitante_nombre;

    // Cálculos y Totales
    $sub_total_db = $cotizacion_db['subtotal'];
    $descuento_porcentaje = $cotizacion_db['pordescuento'];
    
    $subtotal_con_descuento = $sub_total_db * (1 - ($descuento_porcentaje / 100));
    $monto_descuento = $sub_total_db - $subtotal_con_descuento;

    $iva_aplica = $cotizacion_db['iva_aplica'];
    $iva_porcentaje = $iva_aplica ? 16 : 0;
    $monto_iva = $iva_aplica ? ($subtotal_con_descuento * 0.16) : 0; 
    $total_cotizacion = $cotizacion_db['total']; 

    // Anticipo
    $monto_anticipo_db = isset($cotizacion_db['anticipo']) ? (float)$cotizacion_db['anticipo'] : 0.00;

    // Detalle de Productos
    $productos = [];
    foreach ($productos_cargados as $detalle) {
        $productos[] = [
            'Descripcion' => strtoupper(htmlspecialchars($detalle['producto'])), 
            'Unidades' => $detalle['unidad'],
            'PrecioUnitario' => '$' . number_format($detalle['pu'], 2, '.', ','),
            'PrecioTotal' => '$' . number_format($detalle['precio_total'], 2, '.', ','), 
        ];
    }
} else {
    // Variables de relleno si falla la carga (para evitar errores en el HTML)
    $cotizacion_n = 'S-0'; // Formato de relleno corregido
    $fecha_display = date("Y-m-d");
    $empresa = '--- NO DISPONIBLE ---';
    $rfc = 'XXX000000XXX';
    $direccion = 'N/A';
    $telefono = 'N/A';
    $solicitante = $solicitante_nombre; 
    $sub_total_db = 0.00;
    $monto_descuento = 0.00;
    $descuento_porcentaje = 0;
    $iva_porcentaje = 0;
    $monto_iva = 0.00;
    $total_cotizacion = 0.00;
    $monto_anticipo_db = 0.00;
    $productos = [];
}

// Formato final de totales
$sub_total_formato = '$' . number_format($sub_total_db, 2);
$monto_descuento_formato = '$' . number_format($monto_descuento, 2);
$monto_iva_formato = '$' . number_format($monto_iva, 2);
$total_cotizacion_formato = '$' . number_format($total_cotizacion, 2);
$monto_anticipo_formato = '$' . number_format($monto_anticipo_db, 2);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Cotización: <?php echo htmlspecialchars($cotizacion_n); ?> - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* ESTILOS CSS REUTILIZADOS (DEL LISTADO) */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        
        /* ESTILO RESTAURADO PARA EL BOTÓN "REGRESAR" */
        .welcome-text { 
            text-decoration: none; 
            color: #046240; 
            font-weight: bold; 
            padding: 5px 10px; 
            border: 1px solid transparent; 
            border-radius: 4px; 
            transition: color 0.2s, background-color 0.2s; 
            flex-shrink: 0; 
            font-size: 1em; 
        }
        .welcome-text i { margin-right: 5px; }
        .welcome-text:hover { color: #034C32; background-color: #ecf0f1; }
        
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logout-link:hover { background-color: #e74c3c; color: white; }
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 1200px; }
        
        /* CONTENEDOR PRINCIPAL DEL FORMATO */
        .table-wrapper { 
            max-width: 1200px; 
            margin: 0 auto; 
            background: white; 
            padding: 20px; 
            border-radius: 8px; 
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); 
            text-align: left; 
        }
        
        /* REGLAS PARA MEJORAR VISUALIZACIÓN EN MÓVIL (Scroll Horizontal) */
        .cotizacion-container {
            width: 800px; 
        }

        @media (max-width: 800px) {
            .table-wrapper {
                overflow-x: auto; 
                padding: 10px;
            }
            .cotizacion-container {
                width: 800px; 
            }
        }

        /* REGLAS DE IMPRESIÓN: Ocultar todo excepto el formato */
        @media print {
            
            /* Ocultar todos los elementos directamente bajo el body que NO son .table-wrapper */
            body > *:not(.table-wrapper) {
                display: none !important;
            }

            /* Configurar el cuerpo para la impresión */
            body {
                background: none !important;
                margin: 0;
                padding: 0;
                text-align: left; 
            }

            /* Limpiar el contenedor principal del formato */
            .table-wrapper {
                box-shadow: none !important;
                padding: 0 !important;
                margin: 0 !important;
                max-width: none !important;
                width: 100% !important;
                overflow-x: hidden !important; 
            }
            
            /* Asegurar que el formato interno se ajuste a la página de impresión */
            .cotizacion-container {
                max-width: none !important;
                width: 100% !important;
                border: 1px solid #000; 
            }

            /* Ocultar elementos marcados como no-print (botones) */
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/cotizaciones.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php echo $mensaje; ?>

    <div class="table-wrapper">
        
        <div class="cotizacion-container" style="margin: 0 auto; border: 1px solid #000; border-collapse: collapse;">
    
            <table style="width: 100%; border-collapse: collapse;">
                <tr><td colspan="10" style="border:none; height: 10px;"></td></tr>

                <tr>
                                        <?php
                    // ... (Todo tu código anterior de carga de datos se mantiene igual)
                    
                    // --- Lógica para el Cache Busting del Logo ---
                    $v_logo = time(); // Genera un número único basado en segundos
                    ?>
                    
                    <td colspan="3" rowspan="4" width="30%" style=" 
                        border: 1px solid #000; 
                        padding: 5px; 
                        border-top: none; 
                        border-left: none; 
                        text-align: center; 
                        vertical-align: middle;
                        height: 80px;">
                        <?php 
                        // Verificamos si la ruta existe para depuración rápida (opcional)
                        $ruta_final = htmlspecialchars($ruta_logo) . "?v=" . $v_logo;
                        ?>
                        <img src="<?php echo htmlspecialchars($ruta_logo); ?>?v=<?php echo $v_logo; ?>" 
                             alt="Logo" 
                             style="max-width: 180px; max-height: 100px;"> 
                    </td>
                    <td colspan="7" width="70%" style=" 
                        border: 1px solid #000; 
                        padding: 4px; 
                        border-top: none; 
                        border-right: none; 
                        text-align: center; 
                        vertical-align: top; 
                        font-size: 12px;">
                        <h2 style="margin: 2px 0; font-size: 14px; color: #000000;" align="center"><?php echo $nombre_comercial_sede; ?></h2>
                        <h4 style="margin: 0; font-size: 12px; color: #000000;" align="center">RFC: <?php echo htmlspecialchars($rfc_emisor_sede); ?></h4>
                    </td>
                </tr>
                <tr>
                    <td colspan="7" style="
                        border: 1px solid #000; 
                        padding: 4px; 
                        border-right: none; 
                        text-align: center; 
                        vertical-align: top; 
                        font-size: 12px;">
                        <h3 style="padding: 5px; margin: 0; font-size: 13px; background-color: #34495e; color: #FFFFFF;" align="center">FORMATO DE COTIZACIÓN</h3>
                    </td>
                </tr>
                <tr><td colspan="7" style="border:none; height: 5px;"></td></tr>
                <tr><td colspan="7" style="border:none; height: 5px;"></td></tr>

                <tr>
                    <td colspan="2" width="15%" style="border: 1px solid #000; padding: 2px; color: #000000; font-size: 11px;">Fecha:</td>
                    <td colspan="3" width="35%" style="border: 1px solid #000; padding: 2px; font-weight: bold; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($fecha_display); ?></td>
                    <td colspan="3" width="15%" style="border: 1px solid #000; padding: 2px; color: #000000; font-size: 11px; font-weight: bold;">Cotización N°:</td>
                    <td colspan="2" width="35%" style="border: 1px solid #000; padding: 2px; font-weight: bold; color: #E74C3C; font-size: 11px;"><?php echo htmlspecialchars($cotizacion_n); ?></td>
                </tr>
                <tr><td colspan="10" style="border:none; height: 5px;"></td></tr>

                <tr><td colspan="10" style="
                    border: 1px solid #000; 
                    padding: 3px 4px; 
                    background-color: #34495e; 
                    font-weight: bold; 
                    text-align: center;
                    color: #FFFFFF; font-size: 12px;">Datos del cliente</td></tr>
                <tr><td colspan="10" style="border:none; height: 5px;"></td></tr>

                <tr>
                    <td colspan="2" width="15%" style="
                        border: 1px solid #000; 
                        padding: 2px 5px; 
                        background-color: #bdc3c7; 
                        font-weight: bold;
                        color: #000000; font-size: 11px;">Empresa/Cliente:</td>
                    <td colspan="4" width="35%" style="border: 1px solid #000; padding: 4px; height: 15px; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($empresa); ?></td>
                    <td colspan="2" width="15%" style="
                        border: 1px solid #000; 
                        padding: 2px 5px; 
                        background-color: #bdc3c7; 
                        font-weight: bold;
                        color: #000000; font-size: 11px;">RFC:</td>
                    <td colspan="2" width="35%" style="border: 1px solid #000; padding: 4px; height: 15px; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($rfc); ?></td>
                </tr>
                <tr>
                    <td colspan="2" width="15%" style="
                        border: 1px solid #000; 
                        padding: 2px 5px; 
                        background-color: #bdc3c7; 
                        font-weight: bold;
                        color: #000000; font-size: 11px;">Dirección:</td>
                    <td colspan="8" width="85%" style="border: 1px solid #000; padding: 4px; height: 15px; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($direccion); ?></td>
                </tr>
                <tr>
                    <td colspan="2" width="15%" style="
                        border: 1px solid #000; 
                        padding: 2px 5px; 
                        background-color: #bdc3c7; 
                        font-weight: bold;
                        color: #000000; font-size: 11px;">Teléfono:</td>
                    <td colspan="3" width="35%" style="border: 1px solid #000; padding: 4px; height: 15px; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($telefono); ?></td>
                    <td colspan="3" width="15%" style="
                        border: 1px solid #000; 
                        padding: 2px 5px; 
                        background-color: #bdc3c7; 
                        font-weight: bold;
                        color: #000000; font-size: 11px;">Solicitante:</td>
                    <td colspan="2" width="35%" style="border: 1px solid #000; padding: 4px; height: 15px; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($solicitante); ?></td>
                </tr>
                <tr><td colspan="10" style="border:none; height: 5px;"></td></tr>
                
                <tr><td colspan="10" style="
                    border: 1px solid #000; 
                    padding: 3px 4px; 
                    background-color: #34495e; 
                    font-weight: bold; 
                    text-align: center;
                    color: #FFFFFF; font-size: 12px;">Detalles de la Cotización</td></tr>

                <tr>
                    <th colspan="2" width="10%" style="
                        border: 1px solid #000; 
                        padding: 4px; 
                        background-color: #bdc3c7; 
                        text-align: center; 
                        font-size: 11px;
                        color: #000000;">Unidades</th>
                    <th colspan="4" width="50%" style="
                        border: 1px solid #000; 
                        padding: 4px; 
                        background-color: #bdc3c7; 
                        text-align: center; 
                        font-size: 11px;
                        color: #000000;">Descripción del producto/servicio</th>
                    <th colspan="2" width="20%" style="
                        border: 1px solid #000; 
                        padding: 4px; 
                        background-color: #bdc3c7; 
                        text-align: right; 
                        font-size: 11px;
                        color: #000000;">Precio Unitario</th>
                    <th colspan="2" width="20%" style="
                        border: 1px solid #000; 
                        padding: 4px; 
                        background-color: #bdc3c7; 
                        text-align: right; 
                        font-size: 11px;
                        color: #000000;">Precio Total</th>
                </tr>

                <?php 
                // Llenar la tabla con los productos cargados
                foreach ($productos as $producto): 
                ?>
                <tr>
                    <td colspan="2" width="10%" style="border: 1px solid #000; padding: 4px; height: 20px; text-align: center; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($producto['Unidades']); ?></td>
                    <td colspan="4" width="50%" style="border: 1px solid #000; padding: 4px; height: 20px; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($producto['Descripcion']); ?></td>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; height: 20px; text-align: right; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($producto['PrecioUnitario']); ?></td>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; height: 20px; text-align: right; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($producto['PrecioTotal']); ?></td>
                </tr>
                <?php endforeach; ?>
                
                <tr>
                    <td colspan="6" rowspan="4" width="60%" style="
                        border: 1px solid #000; 
                        padding: 8px; 
                        border-right: 1px solid #000; 
                        border-bottom: 1px solid #000; 
                        font-size: 9px; 
                        vertical-align: top;
                        color: #000000;"> <p style="font-weight: bold; margin-bottom: 5px; margin-top: 0;">Información adicional</p>
                        <ol style="margin: 0; padding-left: 15px;">
                            <li>Esta cotización es válida por <strong>15</strong> días.</li>
                            <li>Nuestra forma de pago es a través de la CLABE Interbancaria: <strong><?php echo htmlspecialchars($numero_cuenta); ?></strong> a nombre de: <strong><?php echo htmlspecialchars($nombre_razon_social); ?></strong>. Banco: <strong><?php echo htmlspecialchars($nombre_banco); ?></strong>.</li>
                            <li>Favor de enviar su comprobante de pago al correo <strong>pagos.clientes@grupocorpimx.com</strong></li>
                            <li>En caso de requerir factura sería Total Cotización + I.V.A.</li>
                            <li>Se pedirá un anticipo de: <strong><?php echo htmlspecialchars($monto_anticipo_formato); ?></strong></li>
                        </ol>
                    </td>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; font-weight: bold; background-color: #e0e0e0; color: #000000; font-size: 11px;">Sub-Total</td>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; text-align: right; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($sub_total_formato); ?></td>
                </tr>
                <tr>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; font-weight: bold; background-color: #e0e0e0; color: #000000; font-size: 11px;">Descuento (<?php echo htmlspecialchars($descuento_porcentaje); ?>%)</td>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; text-align: right; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($monto_descuento_formato); ?></td>
                </tr>
                <tr>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; font-weight: bold; background-color: #e0e0e0; color: #000000; font-size: 11px;">IVA (<?php echo htmlspecialchars($iva_porcentaje); ?>%)</td>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; text-align: right; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($monto_iva_formato); ?></td>
                </tr>
                <tr>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; font-weight: bold; 
                        background-color: #34495e; color: #FFFFFF; font-size: 11px;">Total Cotización</td>
                    <td colspan="2" width="20%" style="border: 1px solid #000; padding: 4px; text-align: right; font-weight: bold; background-color: #FFFFFF; color: #000000; font-size: 11px;"><?php echo htmlspecialchars($total_cotizacion_formato); ?></td>
                </tr>
                <tr><td colspan="10" style="border:none; height: 10px;"></td></tr>
            </table>
        </div>
        <div class="no-print" style="max-width: 800px; width: 100%; margin: 20px auto 0 auto; text-align: right;">
            
            <a href="lista_cotizaciones.php" style="
                padding: 10px 20px;
                background-color: #ffffff; 
                color: #046240;
                border: 1px solid #046240;
                border-radius: 5px;
                cursor: pointer;
                font-size: 14px;
                font-weight: bold;
                text-decoration: none;
                display: inline-block;
                margin-right: 10px;">
                Volver a la Lista
            </a>
            
            <button id="btnExportar" onclick="imprimirCotizacion()" style="
                padding: 10px 20px;
                background-color: #BE5014;
                color: #FFFFFF;
                border: none;
                border-radius: 5px;
                cursor: pointer;
                font-size: 14px;
                font-weight: bold;">
                Imprimir/Exportar 🖨️
            </button>
        </div>

    </div>
    
    <script>
        function imprimirCotizacion() {
            window.print();
        }
    </script>
    
</body>
</html>