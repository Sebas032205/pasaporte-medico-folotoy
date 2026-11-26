<?php
// ============================================================================
// Pantalla de Inicio de Sesión (Login)
// Ruta: C:\xampp\htdocs\expediente\index.php
// ============================================================================

require_once __DIR__ . '/config/auth.php';

// Si el usuario ya inició sesión, enviarlo directo al panel principal
if (!empty($_SESSION['usuario_id'])) {
    header('Location: /expediente/dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    $usuario_input = trim($_POST['usuario'] ?? '');
    $password_input = $_POST['password'] ?? '';

    if ($usuario_input === '' || $password_input === '') {
        $error = 'Por favor ingresa tu usuario y contraseña.';
    } else {
        // Consulta preparada para buscar al usuario sin riesgo de inyección SQL
        $stmt = $pdo->prepare('SELECT id, nombre, usuario, password_hash, rol FROM usuarios WHERE usuario = :usuario LIMIT 1');
        $stmt->execute([':usuario' => $usuario_input]);
        $user = $stmt->fetch();

        if ($user && password_verify($password_input, $user['password_hash'])) {
            // Regenerar el ID de sesión para evitar ataques de fijación de sesión
            session_regenerate_id(true);

            $_SESSION['usuario_id']     = $user['id'];
            $_SESSION['usuario_nombre'] = $user['nombre'];
            $_SESSION['usuario_rol']    = $user['rol'];

            header('Location: /expediente/dashboard.php');
            exit;
        } else {
            $error = 'Usuario o contraseña incorrectos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - Expediente Médico NFC</title>
    <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
</head>
<body>
    <div class="login-contenedor">
        <div class="card card-emergencia">
            <h2 style="margin-bottom: 4px;">Expediente Médico NFC</h2>
            <p style="color: var(--color-texto-suave); margin-top: 0; font-size: 0.9rem;">
                Sistema de Emergencia - FoloToy AI Passport
            </p>

            <?php if ($error !== ''): ?>
                <div class="alerta alerta-error"><?= esc($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="/expediente/index.php" autocomplete="off">
                <?= campo_csrf() ?>

                <div class="form-grupo">
                    <label for="usuario">Usuario</label>
                    <input type="text" id="usuario" name="usuario" class="form-control"
                           value="<?= esc($_POST['usuario'] ?? '') ?>" required autofocus>
                </div>

                <div class="form-grupo">
                    <label for="password">Contraseña</label>
                    <input type="password" id="password" name="password" class="form-control" required>
                </div>

                <button type="submit" class="btn btn-primario" style="width: 100%; margin-top: 8px;">
                    Entrar al Sistema
                </button>
            </form>

            <div style="margin-top: 18px; padding-top: 12px; border-top: 1px solid var(--color-borde); font-size: 0.82rem; color: var(--color-texto-suave);">
                <strong>Usuarios de demostración:</strong><br>
                Médico: <code>medico1</code> | Recepción: <code>recepcion1</code><br>
                Contraseña para ambos: <code>password</code>
            </div>
        </div>
    </div>
</body>
</html>