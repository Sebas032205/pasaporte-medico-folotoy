<?php
// ============================================================================
// Panel Principal (Dashboard) y Estación de Lectura NFC del Consultorio
// Ruta: C:\xampp\htdocs\expediente\dashboard.php
// ============================================================================

require_once __DIR__ . '/config/auth.php';
requerir_login();

// Contadores rápidos para el panel
$total_pacientes = (int) $pdo->query('SELECT COUNT(*) FROM pacientes')->fetchColumn();
$total_consultas = (int) $pdo->query('SELECT COUNT(*) FROM consultas')->fetchColumn();
$total_estudios  = (int) $pdo->query('SELECT COUNT(*) FROM estudios')->fetchColumn();

$rol_usuario = $_SESSION['usuario_rol'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel Principal - Medical Passport</title>
    <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
</head>
<body>
    <nav class="navbar">
        <a href="/expediente/dashboard.php" class="navbar-marca">
            + Medical Passport
        </a>
        <div class="navbar-menu">
            <a href="/expediente/dashboard.php">Inicio</a>
            <a href="/expediente/pacientes/index.php">Pacientes</a>
            <a href="/expediente/pacientes/cargar_folotoy.php">Cargar FoloToy (USB)</a>
            <div class="usuario-info">
                <span><?= esc($_SESSION['usuario_nombre']) ?></span>
                <span class="badge <?= es_medico() ? 'badge-medico' : 'badge-recepcionista' ?>">
                    <?= esc($rol_usuario) ?>
                </span>
                <a href="/expediente/logout.php" style="color: #fca5a5;">Salir</a>
            </div>
        </div>
    </nav>

    <div class="contenedor">
        <!-- Tarjeta de Estación de Emergencia NFC (Web Serial API) -->
        <div class="card card-emergencia">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h2 style="margin-bottom: 4px; color: var(--color-peligro);">
                        Lector NFC de Emergencia (Consultorio)
                    </h2>
                    <p style="margin: 0; color: var(--color-texto-suave); font-size: 0.92rem;">
                        Conecta el segundo ESP32 + módulo PN532 por USB. Al acercar un FoloToy, se abrirá la ficha médica automáticamente.
                    </p>
                </div>
                <div>
                    <button type="button" id="btnConectarLector" class="btn btn-peligro">
                        Conectar Lector NFC (USB)
                    </button>
                </div>
            </div>
            <div id="estadoLector" class="alerta alerta-advertencia" style="margin-top: 14px; margin-bottom: 0;">
                Estado del lector: <strong>Desconectado</strong>. Haz clic en <em>Conectar Lector NFC (USB)</em> para iniciar la escucha.
            </div>
        </div>

        <!-- Estadísticas generales -->
        <div class="grid-stats">
            <div class="stat-box">
                <div class="stat-titulo">Pacientes Registrados</div>
                <div class="stat-numero"><?= $total_pacientes ?></div>
            </div>
            <div class="stat-box">
                <div class="stat-titulo">Consultas Totales</div>
                <div class="stat-numero"><?= $total_consultas ?></div>
            </div>
            <div class="stat-box">
                <div class="stat-titulo">Estudios Clínicos</div>
                <div class="stat-numero"><?= $total_estudios ?></div>
            </div>
        </div>

        <!-- Accesos rápidos según rol -->
        <div class="card">
            <h3>Accesos Rápidos</h3>
            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                <?php if (es_medico()): ?>
                    <a href="/expediente/consultas/crear.php" class="btn btn-primario">+ Ingresar Paciente a Consulta</a>
                <?php endif; ?>
                <a href="/expediente/pacientes/index.php" class="btn btn-secundario">Ver Lista de Pacientes</a>
                <a href="/expediente/pacientes/crear.php" class="btn btn-exito">+ Registrar Nuevo Paciente</a>
                <a href="/expediente/pacientes/cargar_folotoy.php" class="btn btn-secundario">Programar FoloToy por Cable</a>
            </div>
        </div>
    </div>

    <script src="/expediente/assets/js/nfc_monitor.js"></script>
</body>
</html>