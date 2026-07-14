<?php
// =======================================================
// 1. INTEGRACIÓN DE SEGURIDAD
// ⚠️ ID TEMPORAL: Usamos 27 (ID del sub-módulo "Nuevo Banco"). Ajusta esto según tu sistema.
$id_submodulo_actual = 27;
 
// Incluir la seguridad: Inicia sesión, verifica permisos, y define $pdo y $id_usuario_logueado.
require_once '../conexion_seguridad.php';
// =======================================================

// Nota: El script conexion_seguridad.php ya incluye la conexión $pdo.
 
$nombre_archivo = "logo.jpg";
$ruta_imagen = "../../images/{$nombre_archivo}";
$ruta_lista_bancos = "lista_bancos.php"; // Redirección al listado
$mensaje = "";
 
// Inicialización de variables para mantener los datos en el formulario en caso de error
$nombre_banco = '';
$numero_cuenta = '';
$nombre_razon_social = '';
$activo = 1; // Valor predeterminado: ACTIVO (1)
 
// ----------------------------------------------------
// LÓGICA DE PROCESAMIENTO: CREAR NUEVO BANCO
// ----------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nombre_banco'])) {
    
    // 1. Sanitizar y obtener datos del POST
    $nombre_banco_post = trim(filter_input(INPUT_POST, 'nombre_banco', FILTER_SANITIZE_STRING));
    $numero_cuenta_post = trim(filter_input(INPUT_POST, 'numero_cuenta', FILTER_SANITIZE_STRING));
    $nombre_razon_social_post = trim(filter_input(INPUT_POST, 'nombre_razon_social', FILTER_SANITIZE_STRING));
    $activo_post = isset($_POST['activo']) ? 1 : 0; // Capturar el estado de la casilla

    // Mantener valores para el formulario en caso de error
    $nombre_banco = $nombre_banco_post;
    $numero_cuenta = $numero_cuenta_post;
    $nombre_razon_social = $nombre_razon_social_post;
    $activo = $activo_post; // Mantener el estado de la casilla

    // 2. Validación mínima de campos obligatorios
    if (empty($nombre_banco_post) || empty($numero_cuenta_post) || empty($nombre_razon_social_post)) {
        $mensaje = "<p class='error-message'>❌ Los campos **Nombre del Banco**, **Número de Cuenta** y **Nombre/Razón Social** son obligatorios.</p>";
    } else {
        try {
            // 3. INSERTAR nuevo banco
            // Campos: nombre_banco, numero_cuenta, nombre_razon_social, activo
            $sql_insert = "
                INSERT INTO tbl_bancos (nombre_banco, numero_cuenta, nombre_razon_social, activo) 
                VALUES (?, ?, ?, ?)
            ";
            $stmt_insert = $pdo->prepare($sql_insert);
            
            $params = [
                $nombre_banco_post,
                $numero_cuenta_post,
                $nombre_razon_social_post,
                $activo_post
            ];

            if ($stmt_insert->execute($params)) {
                $mensaje = "<p class='exito-message'>✅ Banco **{$nombre_banco_post}** creado con éxito.</p>";
                // Limpiar campos y restablecer el estado 'Activo' por defecto al éxito
                $nombre_banco = $numero_cuenta = $nombre_razon_social = '';
                $activo = 1; 
            } else {
                $mensaje = "<p class='error-message'>❌ Error al crear el banco. Inténtalo de nuevo.</p>";
            }
            
        } catch (\PDOException $e) {
            // Captura de errores de BD
            $mensaje = "<p class='error-message'>❌ Error de base de datos: " . $e->getMessage() . "</p>";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Crear Nuevo Banco - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos de Tu Plantilla Original (NO MODIFICADOS) */
        body { font-family: Arial, sans-serif; padding: 70px 20px 30px 20px; margin: 0; background-color: #f8f8f8; text-align: center; }
        .page-header { position: fixed; top: 0; left: 0; width: 100%; z-index: 1000; background-color: #ffffff; box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); padding: 15px 0; }
        .header-content-wrapper { display: flex; justify-content: space-between; align-items: center; max-width: 1200px; margin: 0 auto; padding: 0 20px; }
        
        /* Botón de Regreso (Izquierda) */
        .welcome-text { text-decoration: none; color: #3498db; font-weight: bold; padding: 5px 10px; border: 1px solid transparent; border-radius: 4px; transition: color 0.2s, background-color 0.2s; flex-shrink: 0; font-size: 1em; }
        .welcome-text i { margin-right: 5px; }
        .welcome-text:hover { color: #2980b9; background-color: #ecf0f1; }

        /* Botón de Cerrar Sesión (Derecha) */
        .logout-link { text-decoration: none; color: #e74c3c; font-weight: bold; padding: 5px 10px; border: 1px solid #e74c3c; border-radius: 4px; transition: background-color 0.2s, color 0.2s; flex-shrink: 0; }
        .logout-link:hover { background-color: #e74c3c; color: white; }
        
        /* LOGO SEPARADOR */
        .logo-module-separator { padding: 20px 0 20px; text-align: center; }
        .logo-module-separator img { max-width: 180px; height: auto; margin: 0 auto; }
        .logo-module-separator h4 { color: #34495e; margin-top: 10px; }

        /* Estilos de Mensajes */
        .error-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 90%; }
        .exito-message { color: white; background-color: #2ecc71; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 90%; }


        /* Estilos Específicos del Formulario */
        .form-area-wrapper { 
            max-width: 600px; /* Ancho ajustado para menos campos */
            margin: 0 auto; 
            background: white; 
            padding: 30px; 
            border-radius: 8px; 
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1); 
            text-align: left; 
        }
        .form-area {
            display: grid;
            grid-template-columns: 1fr; /* Una sola columna ya que son pocos campos */
            gap: 20px;
        }
        .form-area label { display: block; margin: 0 0 5px; font-weight: bold; color: #34495e; }
        .form-area input[type="text"], 
        .form-area input[type="email"] { 
            width: 100%; 
            padding: 12px; 
            border: 1px solid #ccc; 
            border-radius: 4px; 
            box-sizing: border-box; 
            font-size: 1em; 
        }

        /* Estilo para campos que ocupan la fila completa (se mantiene para consistencia) */
        .full-width {
            grid-column: 1 / -1; 
        }

        .form-area .checkbox-group { display: flex; align-items: center; margin-bottom: 5px; }
        .form-area .checkbox-group label { margin: 0 0 0 10px; font-weight: normal; }
        
        /* ✨ ESTILO DEL BOTÓN DE GUARDAR ✨ */
        .btn-submit { 
            background-color: #b8860b; /* Mostaza Oscuro Profundo */
            color: white; 
            padding: 12px 20px; 
            border: none; 
            border-radius: 4px; 
            cursor: pointer; 
            font-weight: bold; 
            transition: background-color 0.2s; 
            width: 100%; 
            font-size: 1.1em; 
        }
        .btn-submit:hover { 
            background-color: #a3750a; /* Tono más oscuro al pasar el ratón */
        }

        .btn-lista { display: block; text-align: center; margin-top: 20px; color: #3498db; text-decoration: none; font-weight: bold; }
        .btn-lista i { margin-right: 5px; }

        /* Para que el wrapper no estorbe con el padding general del body en móviles */
        @media (max-width: 650px) {
            .form-area {
                grid-template-columns: 1fr; /* Una columna en móvil */
            }
            .form-area-wrapper {
                padding: 15px;
            }
            .full-width {
                grid-column: auto;
            }
        }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="../../modulos/bancos.php" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Regresar
            </a>

            <a href="../../logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php
        // Verificación de la ruta del logo
        if (!file_exists($ruta_imagen)) {
            echo "<p class='error-message'>⚠️ Error: El archivo **{$nombre_archivo}** no se encontró en la carpeta **images/**. </p>";
        }
    ?>

    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Crear Nuevo Banco</h4>
        </div>
    <?php endif; ?>

    <?php echo $mensaje; // Mostrar mensajes de éxito o error ?>

    <div class="form-area-wrapper">
        <form method="POST" class="form-area">
            
            <div class="form-group full-width">
                <label for="nombre_banco">Nombre del Banco:</label>
                <input type="text" id="nombre_banco" name="nombre_banco" value="<?php echo htmlspecialchars($nombre_banco); ?>" required autofocus>
            </div>
            
            <div class="form-group full-width">
                <label for="numero_cuenta">Número de Cuenta/CLABE:</label>
                <input type="text" id="numero_cuenta" name="numero_cuenta" value="<?php echo htmlspecialchars($numero_cuenta); ?>" required>
            </div>
            
            <div class="form-group full-width">
                <label for="nombre_razon_social">Nombre o Razón Social (Titular de la cuenta):</label>
                <input type="text" id="nombre_razon_social" name="nombre_razon_social" value="<?php echo htmlspecialchars($nombre_razon_social); ?>" required>
            </div>
            
            <div class="form-group full-width checkbox-group">
                <input type="checkbox" id="activo" name="activo" value="1" 
                        <?php echo ($activo == 1) ? 'checked' : ''; ?>>
                <label for="activo">Banco Activo (Habilitado para uso)</label>
            </div>
            
            <div class="form-group full-width">
                <button type="submit" class="btn-submit">
                    <i class="fa-solid fa-building-columns"></i> Guardar Banco
                </button>
            </div>
        </form>
        
        <a href="<?php echo htmlspecialchars($ruta_lista_bancos); ?>" class="btn-lista">
            <i class="fas fa-list"></i> Ir a Listado de Bancos
        </a>
    </div>

</body>
</html>