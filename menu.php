<?php
    // Iniciar la sesión
    session_start(); 

    // ----------------------------------------------------
    // VERIFICACIÓN DE SEGURIDAD (Obliga al login)
    // ----------------------------------------------------
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        // Redirige al login si la sesión no está activa
        header("Location: ../../index.php"); // Manteniendo tu ruta original
        exit();
    }
    
    // Incluir el archivo de conexión
    // >>>>>>> RUTA CORREGIDA A TU VALOR ORIGINAL <<<<<<<
    require_once 'conexion.php'; 

    // ** NOMBRE REAL Y ID DEL USUARIO LOGUEADO **
    $nombre_usuario = $_SESSION['nombre']; 
    // OBTENER ID DEL USUARIO PARA EL FILTRADO
    $id_usuario_logueado = $_SESSION['id_usuario'] ?? 0; 

    // Variables de Módulos
    $modulos = [];
    $mensaje_error = "";
    
    // --- CONFIGURACIÓN DE TU IMAGEN ---
    $nombre_archivo = "logo.jpg"; 
    $ruta_imagen = "images/{$nombre_archivo}";

    // ----------------------------------------------------
    // LÓGICA DE CARGA: FILTRAR MÓDULOS POR PERMISOS DEL USUARIO
    // ----------------------------------------------------
    
    if ($id_usuario_logueado > 0) {
        // CONSULTA SQL CON JOIN para mostrar solo módulos con permisos asignados
        $sql = "
            SELECT DISTINCT
                m.modulo, 
                m.ruta, 
                m.icono_fa
            FROM 
                tbl_modulos m
            JOIN 
                tbl_usuario_permisos tup ON m.id_modulo = tup.id_modulo
            WHERE 
                m.activo = 1 
                AND tup.id_usuario = :id_usuario
            ORDER BY 
                m.modulo ASC
        ";
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->bindParam(':id_usuario', $id_usuario_logueado, PDO::PARAM_INT);
            $stmt->execute();
            $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            $modulos = []; 
            $mensaje_error = "Error de base de datos al cargar módulos: " . $e->getMessage();
        }
    } else {
         $mensaje_error = "Error de sesión: No se pudo obtener la ID del usuario logueado.";
    }


?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Inicio - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos CSS Base */
        body {
            font-family: Arial, sans-serif;
            /* Padding ajustado para el encabezado fijo */
            padding: 70px 20px 30px 20px; 
            margin: 0;
            background-color: #f8f8f8;
            text-align: center; 
        }

        /* ------------------------------------- */
        /* ESTILOS DEL ENCABEZADO (Fijo y Centrado) */
        /* ------------------------------------- */
        .page-header {
            /* Propiedades para hacerlo FIJO */
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 1000; 
            
            /* Estilos de diseño */
            background-color: #046240; 
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            padding: 15px 0; 
        }

        /* Contenedor para centrar el contenido de la barra fija */
        .header-content-wrapper {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1200px; 
            margin: 0 auto; 
            padding: 0 20px; 
        }

        /* Contenedor del Saludo (Queda a la izquierda) */
        .welcome-text {
            color: #2c3e50;
            font-weight: 600;
            font-size: 1em;
            flex-shrink: 0; 
        }

        /* Contenedor del Botón (Queda a la derecha) */
        .logout-link {
            text-decoration: none;
            color: #e74c3c; 
            font-weight: bold;
            padding: 5px 10px;
            border: 1px solid #e74c3c;
            border-radius: 4px;
            transition: background-color 0.2s, color 0.2s;
            flex-shrink: 0; 
        }

        .logout-link:hover {
            background-color: #e74c3c;
            color: white;
        }
        
        /* ------------------------------------- */
        /* LOGO SEPARADOR (Centrado)             */
        /* ------------------------------------- */
        .logo-module-separator {
            padding: 20px 0 20px; 
            text-align: center; 
        }

        .logo-module-separator img {
            max-width: 180px; 
            height: auto;
            margin: 0 auto;
        }
        .logo-module-separator h4 {
            color: #34495e;
            margin-top: 10px;
        }

        /* ------------------------------------- */
        /* ESTILOS DE MÓDULOS                    */
        /* ------------------------------------- */
        .modulos-grid {
            grid-template-columns: repeat(3, 1fr); 
            display: grid;
            gap: 20px; 
            max-width: 1000px; 
            margin: 0 auto;
            margin-top: 0; 
        }
        
        .modulo-card {
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s;
            padding: 20px;
            text-decoration: none;
            color: #2c3e50;
            display: flex; 
            align-items: center; 
            text-align: left;
            border-left: 5px solid #046240; 
            height: auto; 
        }
        .modulo-card i { font-size: 2.5em; color: #046240; margin-right: 15px; flex-shrink: 0; }
        .modulo-info { flex-grow: 1; text-align: left; }
        .modulo-info h2 { font-size: 1.2em; margin: 0; }
        .modulo-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
        }
        
        /* Responsive */
        @media (max-width: 900px) {
            .modulos-grid { 
                grid-template-columns: repeat(2, 1fr); 
                max-width: 600px; 
            }
        }
        
        @media (max-width: 600px) {
            body { padding: 60px 10px 20px 10px; } 
            .modulos-grid {
                grid-template-columns: 1fr; 
                gap: 15px;
            }
            .logo-module-separator img { max-width: 120px; }
            .header-content-wrapper {
                 padding: 0 10px; 
            }
            .welcome-text { font-size: 0.9em; }
        }
        
        .error-message { color: red; font-weight: bold; text-align: center; margin-top: 20px; }
        .system-message { color: white; background-color: #e74c3c; padding: 10px; border-radius: 4px; font-weight: bold; text-align: center; margin: 20px auto; max-width: 900px; }

    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <span class="welcome-text">Hola, <?php echo htmlspecialchars($nombre_usuario); ?></span>

            <a href="logout.php" class="logout-link">
                <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
            </a>
        </div>
    </div>
    
    <?php if (file_exists($ruta_imagen)): ?>
        <div class="logo-module-separator">
            <img src='<?php echo $ruta_imagen; ?>' alt='Logo de Grupo Corpi de México'>
            <h4>Menu Principal</h4>
        </div>
    <?php endif; ?>

    <?php if ($mensaje_error): ?>
         <p class='system-message'>❌ Error del Sistema: <?php echo htmlspecialchars($mensaje_error); ?></p>
    <?php endif; ?>

    <?php if (count($modulos) > 0): ?>
        <div class="modulos-grid">
            <?php foreach ($modulos as $modulo): ?>
                <a href="<?php echo htmlspecialchars($modulo['ruta']); ?>" class="modulo-card">
                    <i class="fas <?php echo htmlspecialchars($modulo['icono_fa'] ?? 'fa-th-large'); ?>"></i> 
                    
                    <div class="modulo-info">
                        <h2><?php echo htmlspecialchars($modulo['modulo']); ?></h2>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="margin-top: 40px; color: #7f8c8d; font-weight: bold;">
            <?php if (!$mensaje_error): ?>
                ⚠️ No tienes módulos asignados. Contacta a un administrador.
            <?php else: ?>
                Intenta de nuevo o revisa la configuración.
            <?php endif; ?>
        </p>
    <?php endif; ?>

</body>
</html>