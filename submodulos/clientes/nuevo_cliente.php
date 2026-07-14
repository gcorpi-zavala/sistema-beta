<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ID para el submódulo de Clientes (Asumo 2 como temporal)
$id_submodulo_actual = 13;

// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_lista_clientes = "lista_clientes.php";
// La ruta es relativa a submodulos/, por lo tanto '../ruta_constancias/'
$ruta_guardado_constancias = '../ruta_constancias/';
$mensaje = "";

// Definición de RFCs Genéricos
$RFC_GENERICO_NACIONAL = 'XAXX010101000';
$RFC_GENERICO_EXTRANJERO = 'XEXX010101000';

// 2. INICIALIZACIÓN DE VARIABLES para repoblar el formulario en caso de error
$tipo = '';
$rfc = '';
$regimen_fiscal = '';
$nombres = '';
$apellido_p = '';
$apellido_m = '';
$razon_social = '';
$nombre_comercial = '';
$correo_principal = '';
$correo_electronico = '';
$pais = 'México'; // Valor por defecto
$estado = '';
$ciudad = '';
$localidad = '';
$colonia = '';
$cp = '';
$calle = '';
$no_ext = '';
$no_int = '';
$activo = 1; // Por defecto activo

// Nuevos campos de Teléfono
$telefono_principal = '';
$telefono_adicional = '';

// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CREAR NUEVO CLIENTE (INSERT)
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 3. Recolección y saneamiento de datos (y repoblación de variables)
    $tipo = trim(filter_input(INPUT_POST, 'tipo', FILTER_SANITIZE_STRING));
    $rfc = trim(filter_input(INPUT_POST, 'rfc', FILTER_SANITIZE_STRING));
    $regimen_fiscal = trim(filter_input(INPUT_POST, 'regimen_fiscal', FILTER_SANITIZE_STRING));
    $correo_principal = trim(filter_input(INPUT_POST, 'correo_principal', FILTER_SANITIZE_EMAIL));
    $correo_electronico = trim(filter_input(INPUT_POST, 'correo_electronico', FILTER_SANITIZE_EMAIL));

    $pais = trim(filter_input(INPUT_POST, 'pais', FILTER_SANITIZE_STRING));
    $estado = trim(filter_input(INPUT_POST, 'estado', FILTER_SANITIZE_STRING));
    $ciudad = trim(filter_input(INPUT_POST, 'ciudad', FILTER_SANITIZE_STRING));
    $localidad = trim(filter_input(INPUT_POST, 'localidad', FILTER_SANITIZE_STRING));
    $colonia = trim(filter_input(INPUT_POST, 'colonia', FILTER_SANITIZE_STRING));
    $cp = trim(filter_input(INPUT_POST, 'cp', FILTER_SANITIZE_STRING));
    $calle = trim(filter_input(INPUT_POST, 'calle', FILTER_SANITIZE_STRING));
    $no_ext = trim(filter_input(INPUT_POST, 'no_ext', FILTER_SANITIZE_STRING));
    $no_int = trim(filter_input(INPUT_POST, 'no_int', FILTER_SANITIZE_STRING));
    $activo = isset($_POST['activo']) ? 1 : 0;

    // Recolección y saneamiento de los nuevos campos de Teléfono
    $telefono_principal = trim(filter_input(INPUT_POST, 'telefono_principal', FILTER_SANITIZE_STRING));
    $telefono_adicional = trim(filter_input(INPUT_POST, 'telefono_adicional', FILTER_SANITIZE_STRING));

    $errores = [];

    // 4. Validación de campos obligatorios básicos
    if (empty($tipo)) $errores[] = "Debe especificar el Tipo de Persona (Física o Moral).";
    if (empty($rfc)) $errores[] = "El RFC es obligatorio.";
    if (empty($correo_principal)) $errores[] = "El Correo Principal es obligatorio.";
    if (empty($pais)) $errores[] = "El País es obligatorio.";

    // 5. Validación de campos condicionales (Física vs. Moral)
    if ($tipo === 'Fisica') {
        $nombres = trim(filter_input(INPUT_POST, 'nombres', FILTER_SANITIZE_STRING));
        $apellido_p = trim(filter_input(INPUT_POST, 'apellido_p', FILTER_SANITIZE_STRING));
        $apellido_m = trim(filter_input(INPUT_POST, 'apellido_m', FILTER_SANITIZE_STRING));

        if (empty($nombres) || empty($apellido_p)) {
            $errores[] = "Para Persona Física, Nombres y Apellido Paterno son obligatorios.";
        }
        $razon_social = $nombre_comercial = NULL;
    } elseif ($tipo === 'Moral') {
        $razon_social = trim(filter_input(INPUT_POST, 'razon_social', FILTER_SANITIZE_STRING));
        $nombre_comercial = trim(filter_input(INPUT_POST, 'nombre_comercial', FILTER_SANITIZE_STRING));

        if (empty($razon_social)) {
            $errores[] = "Para Persona Moral, la Razón Social es obligatoria.";
        }
        $nombres = $apellido_p = $apellido_m = NULL;
    } else {
        $nombres = $apellido_p = $apellido_m = $razon_social = $nombre_comercial = NULL;
    }


    // 6. Manejo de la Constancia de Situación Fiscal (Archivo)
    $constancia_cargada = 'no';
    $constancia_ruta = NULL;

    if (isset($_FILES['constancia']) && $_FILES['constancia']['error'] === UPLOAD_ERR_OK) {
        $archivo = $_FILES['constancia'];
        $extension = pathinfo($archivo['name'], PATHINFO_EXTENSION);
        $nombre_archivo_unico = uniqid($rfc . '_') . '.' . $extension;
        $ruta_destino_completa = $ruta_guardado_constancias . $nombre_archivo_unico;

        // Crea la carpeta si no existe
        if (!is_dir($ruta_guardado_constancias)) {
            // 0777 da permisos máximos, el parámetro 'true' permite la creación recursiva
            if (!mkdir($ruta_guardado_constancias, 0777, true)) {
                $errores[] = "Error al crear la carpeta de constancias. Verifique permisos.";
            }
        }

        if (empty($errores) && move_uploaded_file($archivo['tmp_name'], $ruta_destino_completa)) {
            $constancia_cargada = 'si';
            // Guardamos la ruta relativa para la base de datos
            $constancia_ruta = $ruta_destino_completa;
        } else if (empty($errores)) {
            $errores[] = "Error al mover el archivo de constancia. Verifique permisos.";
        }
    }

    // 7. Si no hay errores de validación, proceder con la verificación de RFC e inserción
    if (empty($errores)) {
        try {
            $proceder_insercion = true;

            // 7a. Verificar si el RFC ya existe (Unicidad)
            // MODIFICACIÓN CLAVE: Solo checar unicidad si NO es un RFC genérico (Nacional o Extranjero)
            if ($rfc !== $RFC_GENERICO_NACIONAL && $rfc !== $RFC_GENERICO_EXTRANJERO) {
                $check_sql = "SELECT COUNT(*) FROM tbl_clientes WHERE rfc = ?";
                $check_stmt = $pdo->prepare($check_sql);
                $check_stmt->execute([$rfc]);

                if ($check_stmt->fetchColumn() > 0) {
                    $mensaje = "<p class='error-message'>❌ Error: El RFC **{$rfc}** ya existe en el sistema.</p>";
                    // Si falla por RFC duplicado, borra el archivo subido si existe
                    if ($constancia_ruta && file_exists($constancia_ruta)) {
                        unlink($constancia_ruta);
                    }
                    $proceder_insercion = false;
                }
            }

            // 7b. Sentencia INSERT (solo si el RFC no es duplicado o si es genérico)
            if ($proceder_insercion) {
                $sql_insert = "INSERT INTO tbl_clientes (
                    tipo, rfc, constancia_cargada, constancia_ruta, nombres, apellido_p, apellido_m,
                    razon_social, nombre_comercial, regimen_fiscal, pais, estado, ciudad, localidad,
                    colonia, cp, calle, no_ext, no_int, correo_principal, correo_electronico, activo,
                    telefono_principal, telefono_adicional, fecha_registro
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    ?, ?, NOW()
                )";

                $stmt_insert = $pdo->prepare($sql_insert);
                $parametros = [
                    $tipo, $rfc, $constancia_cargada, $constancia_ruta, $nombres, $apellido_p, $apellido_m,
                    $razon_social, $nombre_comercial, $regimen_fiscal, $pais, $estado, $ciudad, $localidad,
                    $colonia, $cp, $calle, $no_ext, $no_int, $correo_principal, $correo_electronico, $activo,
                    // Parámetros de los nuevos campos de Teléfono
                    $telefono_principal, $telefono_adicional
                ];

                if ($stmt_insert->execute($parametros)) {
                    // Éxito: Redirigir para limpiar el POST y mostrar el mensaje
                    header("Location: nuevo_cliente.php?status=success");
                    exit();
                } else {
                    $mensaje = "<p class='error-message'>❌ Error al crear el cliente. Inténtalo de nuevo.</p>";
                    // Si falla el INSERT, borra el archivo subido si existe
                    if ($constancia_ruta && file_exists($constancia_ruta)) {
                        unlink($constancia_ruta);
                    }
                }
            }
        } catch (\PDOException $e) {
            $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
            // Si falla la BDD, borra el archivo subido si existe
            if ($constancia_ruta && file_exists($constancia_ruta)) {
                unlink($constancia_ruta);
            }
        }
    } else {
        // Mostrar errores de validación de campos
        $mensaje = "<div class='error-message'><h4>Se encontraron los siguientes errores:</h4><ul>";
        foreach ($errores as $err) {
            $mensaje .= "<li>{$err}</li>";
        }
        $mensaje .= "</ul></div>";
    }
}

// 8. Manejo de estado de éxito después de la redirección
if (isset($_GET['status']) && $_GET['status'] == 'success') {
    $mensaje = "<p class='exito-message'>✅ Cliente registrado correctamente.</p>";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Registro de Nuevo Cliente - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />

    <style>
        /* (MANTENER ESTILOS CSS AQUÍ) */
        /* ========================================= */
        /* Estilos Base de la Plantilla */
        /* ========================================= */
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
        .error-message ul { text-align: left; margin: 10px 20px; }
        .error-message h4 { margin-top: 0; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }

        /* ========================================= */
        /* ESTILOS ESPECÍFICOS Y RESPONSIVE (MEJORADOS)*/
        /* ========================================= */
        .form-area-wrapper {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            text-align: left;
        }
        fieldset {
            border: 1px solid #ddd;
            padding: 20px;
            margin-bottom: 25px;
            border-radius: 6px;
            transition: border-color 0.3s;
        }
        fieldset:hover { border-color: #b8860b; }
        legend {
            font-size: 1.1em;
            font-weight: bold;
            color: #34495e;
            padding: 0 10px;
            margin-left: -10px;
        }

        /* Flexbox para filas de formulario, adaptable */
        .form-row {
            display: flex;
            gap: 20px;
            margin-bottom: 10px;
        }
        .form-group {
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .form-area label {
            display: block;
            margin: 5px 0;
            font-weight: bold;
            color: #555;
            font-size: 0.95em;
        }
        .form-area input, .form-area select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
            font-size: 1em;
            transition: border-color 0.3s;
        }
        .form-area input:focus, .form-area select:focus {
            border-color: #b8860b;
            outline: none;
            box-shadow: 0 0 5px rgba(184, 134, 11, 0.5);
        }

        /* AJUSTE CLAVE: Alineación del checkbox 'Cliente Activo' */
        .checkbox-group {
            display: flex;
            align-items: center;
            margin-top: 20px;
        }
        .checkbox-group input[type="checkbox"] {
            width: auto;
            height: 18px;
            width: 18px;
            margin: 0;
            flex-shrink: 0; /* Evita que el checkbox se estire */
        }
        .checkbox-group label {
            margin: 0 0 0 10px;
            font-weight: normal;
            color: #34495e;
            font-size: 1em;
        }

        /* NUEVO GRUPO PARA LOS DOS CHECKBOXES */
        .rfc-checks-group {
            display: flex;
            gap: 10px; /* Espacio entre los dos checkboxes */
            margin-top: 5px;
        }
        .rfc-checks-group .checkbox-group {
            margin-top: 0;
            font-size: 0.9em;
        }

        .btn-submit {
            background-color: #b8860b;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: background-color 0.2s;
            width: 100%;
            max-width: 300px;
            margin: 25px auto 0;
            font-size: 1.1em;
            display: block;
        }
        .btn-submit:hover { background-color: #a3750a; }

        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #3498db; text-decoration: none; font-weight: bold; }

        /* Media Query para Responsividad */
        @media (max-width: 768px) {
            .form-row {
                flex-direction: column;
                gap: 0;
            }
            .form-group {
                margin-bottom: 15px;
            }
            .form-area-wrapper {
                padding: 15px;
            }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">

            <a href="../../modulos/clientes.php" class="welcome-text">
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
            <h4>Registro de Nuevo Cliente</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        <form method="POST" class="form-area" enctype="multipart/form-data" action="nuevo_cliente.php" autocomplete="off">

            <fieldset>
                <legend>Datos Fiscales Básicos</legend>
                <div class="form-row">
                    <div class="form-group">
                        <label for="tipo">Tipo de Persona <span style="color:red;">*</span></label>
                        <select id="tipo" name="tipo" required>
                            <option value="" <?php echo (empty($tipo)) ? 'selected' : ''; ?>>-- Seleccione --</option>
                            <option value="Fisica" <?php echo ($tipo === 'Fisica') ? 'selected' : ''; ?>>Física</option>
                            <option value="Moral" <?php echo ($tipo === 'Moral') ? 'selected' : ''; ?>>Moral</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="rfc">RFC <span style="color:red;">*</span></label>
                        <input type="text" id="rfc" name="rfc" value="<?php echo htmlspecialchars($rfc); ?>" required maxlength="13">
                        <div class="rfc-checks-group">
                            <div class="checkbox-group">
                                <input type="checkbox" id="rfc_generico_nacional_check">
                                <label for="rfc_generico_nacional_check" style="margin: 0 0 0 5px; font-weight: normal; font-size: 0.9em; color: #777;">
                                    Nacional (XAXX)
                                </label>
                            </div>
                            <div class="checkbox-group">
                                <input type="checkbox" id="rfc_generico_extranjero_check">
                                <label for="rfc_generico_extranjero_check" style="margin: 0 0 0 5px; font-weight: normal; font-size: 0.9em; color: #777;">
                                    Extranjero (XEXX)
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="regimen_fiscal">Régimen Fiscal</label>
                        <select id="regimen_fiscal" name="regimen_fiscal">
                            <option value="" <?php echo ($regimen_fiscal === '') ? 'selected' : ''; ?>>-- Seleccione Régimen --</option>
                            <option value="601" <?php echo ($regimen_fiscal === '601') ? 'selected' : ''; ?>>601 - REGIMEN GENERAL DE LEY PERSONAS MORALES</option>
                            <option value="602" <?php echo ($regimen_fiscal === '602') ? 'selected' : ''; ?>>602 - RÉGIMEN SIMPLIFICADO DE LEY PERSONAS MORALES</option>
                            <option value="603" <?php echo ($regimen_fiscal === '603') ? 'selected' : ''; ?>>603 - PERSONAS MORALES CON FINES NO LUCRATIVOS</option>
                            <option value="604" <?php echo ($regimen_fiscal === '604') ? 'selected' : ''; ?>>604 - RÉGIMEN DE PEQUEÑOS CONTRIBUYENTES</option>
                            <option value="605" <?php echo ($regimen_fiscal === '605') ? 'selected' : ''; ?>>605 - RÉGIMEN DE SUELDOS Y SALARIOS E INGRESOS ASIMILADOS A SALARIOS</option>
                            <option value="606" <?php echo ($regimen_fiscal === '606') ? 'selected' : ''; ?>>606 - RÉGIMEN DE ARRENDAMIENTO</option>
                            <option value="607" <?php echo ($regimen_fiscal === '607') ? 'selected' : ''; ?>>607 - RÉGIMEN DE ENAJENACIÓN O ADQUISICIÓN DE BIENES</option>
                            <option value="608" <?php echo ($regimen_fiscal === '608') ? 'selected' : ''; ?>>608 - RÉGIMEN DE LOS DEMÁS INGRESOS</option>
                            <option value="609" <?php echo ($regimen_fiscal === '609') ? 'selected' : ''; ?>>609 - RÉGIMEN DE CONSOLIDACIÓN</option>
                            <option value="610" <?php echo ($regimen_fiscal === '610') ? 'selected' : ''; ?>>610 - RÉGIMEN RESIDENTES EN EL EXTRANJERO SIN ESTABLECIMIENTO PERMANENTE EN MÉXICO</option>
                            <option value="611" <?php echo ($regimen_fiscal === '611') ? 'selected' : ''; ?>>611 - RÉGIMEN DE INGRESOS POR DIVIDENDOS (SOCIOS Y ACCIONISTAS)</option>
                            <option value="612" <?php echo ($regimen_fiscal === '612') ? 'selected' : ''; ?>>612 - RÉGIMEN DE LAS PERSONAS FÍSICAS CON ACTIVIDADES EMPRESARIALES Y PROFESIONALES</option>
                            <option value="613" <?php echo ($regimen_fiscal === '613') ? 'selected' : ''; ?>>613 - RÉGIMEN INTERMEDIO DE LAS PERSONAS FÍSICAS CON ACTIVIDADES EMPRESARIALES</option>
                            <option value="614" <?php echo ($regimen_fiscal === '614') ? 'selected' : ''; ?>>614 - RÉGIMEN DE LOS INGRESOS POR INTERESES</option>
                            <option value="615" <?php echo ($regimen_fiscal === '615') ? 'selected' : ''; ?>>615 - RÉGIMEN DE LOS INGRESOS POR OBTENCIÓN DE PREMIOS</option>
                            <option value="616" <?php echo ($regimen_fiscal === '616') ? 'selected' : ''; ?>>616 - SIN OBLIGACIONES FISCALES</option>
                            <option value="617" <?php echo ($regimen_fiscal === '617') ? 'selected' : ''; ?>>617 - PEMEX</option>
                            <option value="618" <?php echo ($regimen_fiscal === '618') ? 'selected' : ''; ?>>618 - RÉGIMEN SIMPLIFICADO DE LEY PERSONAS FÍSICAS</option>
                            <option value="619" <?php echo ($regimen_fiscal === '619') ? 'selected' : ''; ?>>619 - INGRESOS POR LA OBTENCIÓN DE PRÉSTAMOS</option>
                            <option value="620" <?php echo ($regimen_fiscal === '620') ? 'selected' : ''; ?>>620 - SOCIEDADES COOPERATIVAS DE PRODUCCIÓN QUE OPTAN POR DIFERIR SUS INGRESOS.</option>
                            <option value="621" <?php echo ($regimen_fiscal === '621') ? 'selected' : ''; ?>>621 - RÉGIMEN DE INCORPORACIÓN FISCAL</option>
                            <option value="622" <?php echo ($regimen_fiscal === '622') ? 'selected' : ''; ?>>622 - RÉGIMEN DE ACTIVIDADES AGRÍCOLAS, GANADERAS, SILVÍCOLAS Y PESQUERAS PM</option>
                            <option value="623" <?php echo ($regimen_fiscal === '623') ? 'selected' : ''; ?>>623 - RÉGIMEN DE OPCIONAL PARA GRUPOS DE SOCIEDADES</option>
                            <option value="624" <?php echo ($regimen_fiscal === '624') ? 'selected' : ''; ?>>624 - RÉGIMEN DE LOS COORDINADOS</option>
                            <option value="625" <?php echo ($regimen_fiscal === '625') ? 'selected' : ''; ?>>625 - RÉGIMEN DE LAS ACTIVIDADES EMPRESARIALES CON INGRESOS A TRAVÉS DE PLATAFORMAS TECNOLÓGICAS.</option>
                            <option value="626" <?php echo ($regimen_fiscal === '626') ? 'selected' : ''; ?>>626 - RÉGIMEN SIMPLIFICADO DE CONFIANZA</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1.5;">
                        <label for="constancia">Constancia Situación Fiscal (PDF/Archivo)</label>
                        <input type="file" id="constancia" name="constancia" accept=".pdf, .jpg, .png">
                    </div>
                </div>
            </fieldset>

            <fieldset id="fieldset-nombres" style="<?php echo ($tipo === 'Moral') ? 'display: none;' : ''; ?>">
                <legend>Nombres (Persona Física)</legend>
                <div class="form-row">
                    <div class="form-group">
                        <label for="nombres">Nombres <span style="color:red;">*</span></label>
                        <input type="text" id="nombres" name="nombres" value="<?php echo htmlspecialchars($nombres); ?>">
                    </div>
                    <div class="form-group">
                        <label for="apellido_p">Apellido Paterno <span style="color:red;">*</span></label>
                        <input type="text" id="apellido_p" name="apellido_p" value="<?php echo htmlspecialchars($apellido_p); ?>">
                    </div>
                    <div class="form-group">
                        <label for="apellido_m">Apellido Materno</label>
                        <input type="text" id="apellido_m" name="apellido_m" value="<?php echo htmlspecialchars($apellido_m); ?>">
                    </div>
                </div>
            </fieldset>

            <fieldset id="fieldset-social" style="<?php echo ($tipo === 'Fisica' || empty($tipo)) ? 'display: none;' : ''; ?>">
                <legend>Razón Social (Persona Moral)</legend>
                <div class="form-row">
                    <div class="form-group">
                        <label for="razon_social">Razón Social <span style="color:red;">*</span></label>
                        <input type="text" id="razon_social" name="razon_social" value="<?php echo htmlspecialchars($razon_social); ?>">
                    </div>
                    <div class="form-group">
                        <label for="nombre_comercial">Nombre Comercial</label>
                        <input type="text" id="nombre_comercial" name="nombre_comercial" value="<?php echo htmlspecialchars($nombre_comercial); ?>">
                    </div>
                </div>
            </fieldset>

            <fieldset>
                <legend>Datos de Dirección y Contacto</legend>

                <div class="form-row">
                    <div class="form-group">
                        <label for="pais">País <span style="color:red;">*</span></label>
                        <input type="text" id="pais" name="pais" value="<?php echo htmlspecialchars($pais); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="estado">Estado</label>
                        <input type="text" id="estado" name="estado" value="<?php echo htmlspecialchars($estado); ?>">
                    </div>
                    <div class="form-group">
                        <label for="ciudad">Ciudad</label>
                        <input type="text" id="ciudad" name="ciudad" value="<?php echo htmlspecialchars($ciudad); ?>">
                    </div>
                    <div class="form-group">
                        <label for="localidad">Localidad</label>
                        <input type="text" id="localidad" name="localidad" value="<?php echo htmlspecialchars($localidad); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="colonia">Colonia</label>
                        <input type="text" id="colonia" name="colonia" value="<?php echo htmlspecialchars($colonia); ?>">
                    </div>
                    <div class="form-group">
                        <label for="cp">C.P.</label>
                        <input type="text" id="cp" name="cp" value="<?php echo htmlspecialchars($cp); ?>" maxlength="10">
                    </div>
                    <div class="form-group" style="flex: 2;">
                        <label for="calle">Calle</label>
                        <input type="text" id="calle" name="calle" value="<?php echo htmlspecialchars($calle); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="no_ext">No. Exterior</label>
                        <input type="text" id="no_ext" name="no_ext" value="<?php echo htmlspecialchars($no_ext); ?>">
                    </div>
                    <div class="form-group">
                        <label for="no_int">No. Interior</label>
                        <input type="text" id="no_int" name="no_int" value="<?php echo htmlspecialchars($no_int); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="correo_principal">Correo Principal <span style="color:red;">*</span></label>
                        <input type="email" id="correo_principal" name="correo_principal" value="<?php echo htmlspecialchars($correo_principal); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="correo_electronico">Correo Adicional</label>
                        <input type="email" id="correo_electronico" name="correo_electronico" value="<?php echo htmlspecialchars($correo_electronico); ?>">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="telefono_principal">Teléfono Principal</label>
                        <input type="text" id="telefono_principal" name="telefono_principal" value="<?php echo htmlspecialchars($telefono_principal); ?>" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label for="telefono_adicional">Teléfono Adicional</label>
                        <input type="text" id="telefono_adicional" name="telefono_adicional" value="<?php echo htmlspecialchars($telefono_adicional); ?>" maxlength="20">
                    </div>
                </div>

                <div class="checkbox-group">
                    <input type="checkbox" id="activo" name="activo" value="1" <?php echo ($activo == 1) ? 'checked' : ''; ?>>
                    <label for="activo">Cliente Activo (Visible en el sistema)</label>
                </div>
            </fieldset>


            <button type="submit" class="btn-submit">
                <i class="fas fa-save"></i> Guardar Cliente
            </button>
        </form>

        <a href="<?php echo htmlspecialchars($ruta_lista_clientes); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Clientes
        </a>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const tipoSelect = document.getElementById('tipo');
            const fieldsetFisica = document.getElementById('fieldset-nombres');
            const fieldsetMoral = document.getElementById('fieldset-social');
            const rfcInput = document.getElementById('rfc');
            const rfcNacionalCheck = document.getElementById('rfc_generico_nacional_check');
            const rfcExtranjeroCheck = document.getElementById('rfc_generico_extranjero_check');

            const RFC_NACIONAL = 'XAXX010101000';
            const RFC_EXTRANJERO = 'XEXX010101000';

            // Función para alternar visibilidad y requerimientos (sin cambios)
            function toggleFields() {
                const tipo = tipoSelect.value;

                document.getElementById('nombres').removeAttribute('required');
                document.getElementById('apellido_p').removeAttribute('required');
                document.getElementById('razon_social').removeAttribute('required');

                if (tipo === 'Fisica') {
                    fieldsetFisica.style.display = 'block';
                    fieldsetMoral.style.display = 'none';
                    document.getElementById('nombres').setAttribute('required', 'required');
                    document.getElementById('apellido_p').setAttribute('required', 'required');
                } else if (tipo === 'Moral') {
                    fieldsetFisica.style.display = 'none';
                    fieldsetMoral.style.display = 'block';
                    document.getElementById('razon_social').setAttribute('required', 'required');
                } else {
                    fieldsetFisica.style.display = 'none';
                    fieldsetMoral.style.display = 'none';
                }
            }

            // Función para manejar los checkboxes de RFC
            function handleRfcCheck(checkedId, uncheckedId, rfcValue) {
                const checkedBox = document.getElementById(checkedId);
                const uncheckedBox = document.getElementById(uncheckedId);

                checkedBox.addEventListener('change', function() {
                    if (this.checked) {
                        // Si se selecciona uno, autocompleta, desactiva el otro y el input
                        rfcInput.value = rfcValue;
                        rfcInput.readOnly = true;
                        uncheckedBox.checked = false; // Desmarcar el otro
                        uncheckedBox.disabled = true; // Deshabilitar el otro
                        // Si se marca nacional, autocompleta el país a "México" (si no está lleno)
                        if(checkedId === 'rfc_generico_nacional_check' && document.getElementById('pais').value.trim() === '') {
                            document.getElementById('pais').value = 'México';
                        }
                    } else {
                        // Si se desmarca, limpia y habilita ambos
                        rfcInput.value = '';
                        rfcInput.readOnly = false;
                        uncheckedBox.disabled = false;
                        rfcInput.focus();
                    }
                });
            }

            // Aplicar la lógica a ambos checkboxes
            handleRfcCheck('rfc_generico_nacional_check', 'rfc_generico_extranjero_check', RFC_NACIONAL);
            handleRfcCheck('rfc_generico_extranjero_check', 'rfc_generico_nacional_check', RFC_EXTRANJERO);


            // Inicializar al cargar y manejar cambios
            toggleFields();
            tipoSelect.addEventListener('change', toggleFields);
        });
    </script>
</body>
</html>