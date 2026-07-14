<?php
    // 1. Iniciar la sesión
    // Esto es necesario para acceder a la sesión existente.
    session_start();

    // 2. Eliminar todas las variables de sesión
    // Esto borra $_SESSION['id_usuario'], $_SESSION['nombre'], $_SESSION['logged_in'], etc.
    $_SESSION = array();

    // 3. Destruir la sesión
    // Esto elimina el archivo de sesión del servidor.
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();

    // 4. Redirigir al usuario a la página de inicio de sesión (index.php)
    // El 'exit()' asegura que el script se detenga inmediatamente después de la redirección.
    header("Location: index.php");
    exit();
?>