<?php
// ============================================================================
// Cierre seguro de sesión
// Ruta: C:\xampp\htdocs\expediente\logout.php
// ============================================================================

require_once __DIR__ . '/config/auth.php';

// Vaciar variables de sesión
$_SESSION = [];

// Eliminar la cookie de sesión en el navegador
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destruir la sesión en el servidor
session_destroy();

header('Location: /expediente/index.php');
exit;