<?php
    // conexion_seguridad.php (En la carpeta /modulos/)

    // 1. Verificar si el Módulo Padre estableció su ID antes de incluir este script
    if (!isset($id_modulo_actual) || !is_numeric($id_modulo_actual) || $id_modulo_actual <= 0) {
        // Esto previene la ejecución si el archivo que lo llama no pasó su ID
        header("Location: ../menu.php");
        exit();
    }

    // 2. INICIAR SESIÓN y LOGIN CHECK
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        header("Location: ../index.php"); 
        exit();
    }
    
    // 3. INCLUIR CONEXIÓN
    require_once '../conexion.php'; 

    $id_usuario_logueado = $_SESSION['id_usuario'] ?? 0;
    $tiene_permiso = 0;
    
    // 4. LÓGICA DE PERMISO (Directa al ID de Módulo que fue pasado)
    $id_modulo_a_verificar = $id_modulo_actual; // Usamos la variable que vino de egresos.php
    
    try {
        // C. Verificar el permiso en tbl_usuario_permisos usando el ID_MODULO
        $sql_permiso = "
            SELECT COUNT(*) FROM tbl_usuario_permisos 
            WHERE id_usuario = :id_usuario 
            AND id_modulo = :id_modulo_a_verificar
        ";
        $stmt_permiso = $pdo->prepare($sql_permiso);
        $stmt_permiso->execute([
            ':id_usuario' => $id_usuario_logueado,
            ':id_modulo_a_verificar' => $id_modulo_a_verificar
        ]);
        $tiene_permiso = $stmt_permiso->fetchColumn();

        // 5. REDIRECCIÓN SILENCIOSA
        if ($tiene_permiso == 0 || $id_usuario_logueado == 0 || $id_modulo_a_verificar == 0) {
            header("Location: ../menu.php"); 
            exit();
        }
        
    } catch (\PDOException $e) {
        // Error de BD = Acceso denegado (silenciosamente)
        header("Location: ../menu.php"); 
        exit();
    }
?>