<?php
    // Ubicación esperada: /public_html/beta/submodulos/conexion_seguridad.php

    // 1. Iniciar la Sesión
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // 2. Variables de Conexión (Ruta Corregida a DOS NIVELES ARRIBA)
    require_once '../../conexion.php'; 

    // 3. Obtener el ID de Sub-Módulo (Debe ser definido por el archivo que lo incluye)
    if (!isset($id_submodulo_actual) || !is_numeric($id_submodulo_actual)) {
        header('Location: ../../error_acceso.php?err=submodule_id_missing');
        exit();
    }

    // --- 4. VERIFICACIÓN DE SESIÓN CORREGIDA ---
    if (!isset($_SESSION['user_id']) && !isset($_SESSION['id_usuario'])) {
        // Redirigir a index.php (login) si NINGUNA de las variables de sesión existe
        header('Location: ../../index.php'); 
        exit();
    }

    // Variables de sesión - Asignamos el ID logueado usando la que exista
    $id_usuario_logueado = $_SESSION['user_id'] ?? $_SESSION['id_usuario']; // Usa user_id si existe, sino usa id_usuario
    $nombre_usuario_actual = $_SESSION['nombre'] ?? null; 

    // 5. Verificación de Permiso Específico del Sub-Módulo
    $sql_permiso = "
        SELECT 1 
        FROM tbl_usuario_permisos 
        WHERE id_usuario = :id_usuario 
          AND id_submodulo = :id_submodulo_actual
        LIMIT 1
    ";

    try {
        $stmt_permiso = $pdo->prepare($sql_permiso);
        $stmt_permiso->bindParam(':id_usuario', $id_usuario_logueado, PDO::PARAM_INT);
        $stmt_permiso->bindParam(':id_submodulo_actual', $id_submodulo_actual, PDO::PARAM_INT);
        $stmt_permiso->execute();
        
        if ($stmt_permiso->rowCount() === 0) {
            // No se encontró el permiso. Redirigir al error de acceso.
            header('Location: ../../error_acceso.php?err=permission_denied&sub=' . $id_submodulo_actual);
            exit();
        }
        
    } catch (\PDOException $e) {
        // Error de BD
        header('Location: ../../error_acceso.php?err=db_error');
        exit();
    }
    
    // Si llega aquí, el usuario está logueado, tiene conexión $pdo y tiene permiso.
?>