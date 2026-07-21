<?php
    // Incluir el archivo de conexión. Asume que está en el mismo nivel que la carpeta 'modulos'.
    // Si este archivo (index.php) está en la raíz, solo sería 'conexion.php'. 
    // Si estás siguiendo la estructura de archivos que usamos antes:
    // Raíz/
    // ├── conexion.php 
    // └── modulos/
    //     └── usuarios/
    //         └── lista_usuarios.php
    // Si index.php está en la raíz:
    require_once 'conexion.php'; 

    // Iniciar la sesión
    session_start();

    // --- CONFIGURACIÓN DE RUTAS Y DATOS ---
    $nombre_archivo = "logo.jpg"; 
    $ruta_imagen = "images/{$nombre_archivo}"; // Asume que la carpeta 'images' está en la raíz.
    $ruta_destino_exito = "menu.php"; // Página a la que se redirige al iniciar sesión
    
    // Variables de estado y datos
    $mensaje = "";
    $usuario_ingresado = ''; 

    // ----------------------------------------------------
    // LÓGICA DE PROCESAMIENTO: AUTENTICACIÓN
    // ----------------------------------------------------
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        
        // 1. Recoger y Sanitizar Datos
        $usuario_ingresado = trim(filter_input(INPUT_POST, 'usuario', FILTER_SANITIZE_STRING));
        $contrasena_plana = filter_input(INPUT_POST, 'contrasena', FILTER_DEFAULT);

        // 2. Validación Básica
        if (empty($usuario_ingresado) || empty($contrasena_plana)) {
            $mensaje = "<p class='error-message'>❌ Usuario y Contraseña son obligatorios.</p>";
        } else {
            try {
                // 3. Buscar el usuario en la base de datos
                $sql = "SELECT id_usuario, nombre, contrasena, activo FROM tbl_usuarios WHERE usuario = :usuario";
                $stmt = $pdo->prepare($sql);
                $stmt->bindParam(':usuario', $usuario_ingresado, PDO::PARAM_STR);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    // 4. Verificar la contraseña y el estado activo
                    if (password_verify($contrasena_plana, $user['contrasena'])) {
                        if ($user['activo'] == 1) {
                            // Autenticación exitosa y usuario activo: Iniciar sesión
                            $_SESSION['id_usuario'] = $user['id_usuario'];
                            $_SESSION['nombre'] = $user['nombre'];
                            $_SESSION['logged_in'] = true;
                            
                            // Redirigir al módulo principal
                            header("Location: {$ruta_destino_exito}");
                            exit();
                        } else {
                            $mensaje = "<p class='error-message'>🚫 Tu cuenta está inactiva. Contacta al administrador.</p>";
                        }
                    } else {
                        $mensaje = "<p class='error-message'>❌ Usuario o Contraseña incorrectos.</p>";
                    }
                } else {
                    // El usuario no existe
                    $mensaje = "<p class='error-message'>❌ Usuario o Contraseña incorrectos.</p>";
                }
            } catch (\PDOException $e) {
                // Error de base de datos
                $mensaje = "<p class='error-message'>⚠️ Error del sistema al intentar iniciar sesión. " . $e->getMessage() . "</p>";
            }
        }
    }
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Iniciar Sesión - Grupo Corpi de México</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" sizes="180x180" href="/images/iconoapp.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    
    <style>
        /* ------------------------------------------- */
        /* ESTILOS DE LOGIN (Diseño limpio y centrado) */
        /* ------------------------------------------- */
        body { 
            font-family: Arial, sans-serif; 
            margin: 0; 
            padding: 0; 
            background-color: #f8f8f8; /* Fondo claro */
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh; /* Centrado vertical */
            text-align: center;
        }

        .login-container { 
            max-width: 400px; 
            width: 90%;
            background: white; 
            padding: 40px 30px; 
            border-radius: 8px; 
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1); 
            text-align: left; 
        }

        .logo-module-separator { 
            text-align: center; 
            margin-bottom: 30px;
        }
        .logo-module-separator img { 
            max-width: 150px; 
            height: auto; 
            margin: 0 auto; 
            border-radius: 4px;
        }
        .logo-module-separator h1 { 
            color: #34495e; 
            margin-top: 15px;
            font-size: 1.5em;
        }

        /* Estilos de Mensajes */
        .error-message { 
            color: white; 
            background-color: #e74c3c; 
            padding: 10px; 
            border-radius: 4px; 
            font-weight: bold; 
            text-align: center; 
            margin-bottom: 20px;
        }
        
        /* Estilos del Formulario */
        label { 
            display: block; 
            margin: 15px 0 5px; 
            font-weight: bold; 
            color: #34495e; 
        }
        input[type="text"], 
        input[type="password"] { 
            width: 100%; 
            padding: 12px; 
            margin-bottom: 20px; 
            border: 1px solid #ccc; 
            border-radius: 4px; 
            box-sizing: border-box; 
            font-size: 1em; 
        }
        
        /* Estilo del botón de Iniciar Sesión */
        .btn-submit { 
            background-color: #046240; /* Color corporativo/dorado */
            color: white; 
            padding: 12px 20px; 
            border: none; 
            border-radius: 4px; 
            cursor: pointer; 
            font-weight: bold; 
            transition: background-color 0.2s; 
            width: 100%; 
            font-size: 1.1em; 
            margin-top: 10px;
        }
        .btn-submit:hover { 
            background-color: #034C32; 
        }

        /* Enlace de recuperación (opcional) */
        .forgot-password {
            display: block;
            text-align: center;
            margin-top: 15px;
            font-size: 0.9em;
            color: #046240;
            text-decoration: none;
        }
        .forgot-password:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>

    <div class="login-container">
        
        <?php
            // Verificación de la ruta del logo
            if (!file_exists($ruta_imagen)) {
                echo "<p class='error-message'>⚠️ Error: El archivo **{$nombre_archivo}** no se encontró en la carpeta **images/**. </p>";
            }
        ?>

        <?php if (file_exists($ruta_imagen)): ?>
            <div class="logo-module-separator">
                <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
                <h1>Acceso al Sistema</h1>
            </div>
        <?php endif; ?>

        <?php echo $mensaje; // Mostrar mensajes de error ?>

        <form method="POST" autocomplete="off">
            
            <label for="usuario">Usuario:</label>
            <input type="text" id="usuario" name="usuario" value="<?php echo htmlspecialchars($usuario_ingresado); ?>" required autofocus>
            
            <label for="contrasena">Contraseña:</label>
            <input type="password" id="contrasena" name="contrasena" required>
            
            <button type="submit" class="btn-submit">
                <i class="fas fa-sign-in-alt"></i> Iniciar Sesión
            </button>
            
            </form>
    </div>

</body>
</html>