<?php
// ============================================================================
// Control de sesiones, roles (Médico / Recepcionista) y seguridad CSRF/XSS
// Ruta: C:\xampp\htdocs\expediente\config\auth.php
// ============================================================================

require_once __DIR__ . '/db.php';

// Configuración segura de la cookie de sesión antes de iniciarla
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,          // La sesión expira al cerrar el navegador
        'path'     => '/expediente',
        'httponly' => true,       // Impide que JavaScript lea la cookie de sesión
        'samesite' => 'Lax',      // Protección adicional contra envío entre sitios
    ]);
    session_start();
}

// Genera o devuelve el token CSRF de la sesión actual
function generar_csrf(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Devuelve un campo <input hidden> listo para insertar dentro de cualquier <form>
function campo_csrf(): string {
    $token = generar_csrf();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

// Valida que el token enviado por POST coincida con el de la sesión
function verificar_csrf(): void {
    $token_enviado = $_POST['csrf_token'] ?? '';
    $token_sesion  = $_SESSION['csrf_token'] ?? '';

    if (empty($token_enviado) || empty($token_sesion) || !hash_equals($token_sesion, $token_enviado)) {
        http_response_code(403);
        die('Error de seguridad: Token CSRF inválido o expirado. Recarga la página e inténtalo de nuevo.');
    }
}

// Verifica si hay un usuario autenticado; si no, redirige al login
function requerir_login(): void {
    if (empty($_SESSION['usuario_id'])) {
        header('Location: /expediente/index.php');
        exit;
    }
}

// Verifica que el usuario tenga uno de los roles permitidos (ej. ['medico'])
function requerir_rol(array $roles_permitidos): void {
    requerir_login();
    $rol_actual = $_SESSION['usuario_rol'] ?? '';
    if (!in_array($rol_actual, $roles_permitidos, true)) {
        http_response_code(403);
        die('Acceso denegado: Tu rol (' . htmlspecialchars($rol_actual) . ') no tiene permiso para esta sección.');
    }
}

// Atajo para saber en las vistas si el usuario conectado es médico
function es_medico(): bool {
    return ($_SESSION['usuario_rol'] ?? '') === 'medico';
}

// Escapa texto antes de imprimirlo en HTML para evitar ataques XSS
function esc(?string $texto): string {
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}