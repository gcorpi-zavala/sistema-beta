<?php
    // cotizaciones.php (Debe estar en la carpeta /modulos/)
    
    // 1. DEFINIR EL ID DEL MÓDULO PADRE
    $id_modulo_actual = 9; // ID de Cotizaciones
    
    // 2. INCLUIR SEGURIDAD. Esto verifica el permiso usando $id_modulo_actual, 
    // establece la conexión ($pdo), y obtiene el ID del usuario ($id_usuario_logueado).
    require_once 'conexion_seguridad.php'; 

    // Las variables $id_usuario_logueado y $pdo están disponibles aquí.

    // 3. CONSULTA: Traer sub-módulos permitidos (Uniendo tbl_submodulos con tbl_usuario_permisos)
    $sql = "
        SELECT DISTINCT
            ts.submodulo AS modulo, 
            ts.ruta, 
            ts.icono_fa
        FROM 
            tbl_submodulos ts
        JOIN 
            tbl_usuario_permisos tup ON ts.id_submodulo = tup.id_submodulo
        WHERE 
            ts.activo = 1          /* Ya existía: El submódulo está habilitado */
            AND ts.visible = 1     /* NUEVO: El submódulo está marcado como visible */
            AND ts.id_modulo = :id_modulo_actual
            AND tup.id_usuario = :id_usuario_logueado
        ORDER BY 
            ts.submodulo ASC
    ";
        
    try {
        /* ... el resto del código es igual ... */
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':id_modulo_actual', $id_modulo_actual, PDO::PARAM_INT);
        $stmt->bindParam(':id_usuario_logueado', $id_usuario_logueado, PDO::PARAM_INT); 
        $stmt->execute();
        $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC); 
    } catch (\PDOException $e) {
        $modulos = []; 
    }

    // 4. CONFIGURACIÓN DE RUTAS
    $nombre_archivo = "logo.jpg";
    $ruta_imagen = "../images/{$nombre_archivo}"; 
    $ruta_regreso = "../menu.php";
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" sizes="16x16" href="/images/logo16x16.png">
    <title>Gestión de Cotizaciones - Grupo Corpi de México</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" />
    
    <style>
        /* Estilos CSS Base */
        body {
            font-family: Arial, sans-serif;
            padding: 70px 20px 30px 20px; 
            margin: 0;
            background-color: #f8f8f8;
            text-align: center; 
        }

        /* ------------------------------------- */
        /* ESTILOS DEL ENCABEZADO (Fijo y Centrado) */
        /* ------------------------------------- */
        .page-header {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 1000; 
            background-color: #ffffff; 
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
        
        /* Botón de Regreso (Izquierda) */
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

        .logout-link:hover { background-color: #e74c3c; color: white; }
        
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
        }
        
        .error-message { color: red; font-weight: bold; text-align: center; margin-top: 20px; }
    </style>
</head>
<body>

    <div class="page-header">
        <div class="header-content-wrapper">
            
            <a href="<?php echo htmlspecialchars($ruta_regreso); ?>" class="welcome-text">
                <i class="fas fa-arrow-left"></i> Menú Principal
            </a>

            <a href="../logout.php" class="logout-link">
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
            <h4>Módulos de Cotizaciones</h4>
        </div>
    <?php endif; ?>

    <?php if (count($modulos) > 0): ?>
        <div class="modulos-grid">
            <?php foreach ($modulos as $submodulo): ?>
                <a href="<?php echo htmlspecialchars($submodulo['ruta']); ?>" class="modulo-card">
                    <i class="fas <?php echo htmlspecialchars($submodulo['icono_fa'] ?? 'fa-th-large'); ?>"></i> 
                    
                    <div class="modulo-info">
                        <h2><?php echo htmlspecialchars($submodulo['modulo']); ?></h2>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="margin-top: 40px;">No se encontraron sub-módulos activos para esta área. Verifique los permisos (`tbl_usuario_permisos`) y la tabla `tbl_submodulos` (ID de módulo <?php echo $id_modulo_actual; ?>).</p>
    <?php endif; ?>

</body>
</html>