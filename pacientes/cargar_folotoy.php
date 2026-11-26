<?php
// ============================================================================
// Carga de Ficha Médica y Foto Miniatura al FoloToy AI Passport por USB
// Ruta: C:\xampp\htdocs\expediente\pacientes\cargar_folotoy.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_login();

// Obtener lista de todos los pacientes para el selector
$stmt_all = $pdo->query('SELECT id, nfc_uid, nombre, tipo_sangre FROM pacientes ORDER BY nombre ASC');
$lista_pacientes = $stmt_all->fetchAll();

// Obtener dispositivos FoloToy activos para asignar su token de sincronización
$stmt_dev = $pdo->query('SELECT id, device_uid, nombre_alias, api_token FROM dispositivos WHERE activo = 1 ORDER BY id ASC');
$dispositivos = $stmt_dev->fetchAll();

$id_seleccionado = (int) ($_GET['id'] ?? 0);
if ($id_seleccionado <= 0 && count($lista_pacientes) > 0) {
    $id_seleccionado = (int) $lista_pacientes[0]['id'];
}

$paciente_actual = null;
if ($id_seleccionado > 0) {
    $stmt_p = $pdo->prepare('SELECT * FROM pacientes WHERE id = :id LIMIT 1');
    $stmt_p->execute([':id' => $id_seleccionado]);
    $paciente_actual = $stmt_p->fetch() ?: null;
}

// URL base del servidor para que el FoloToy sepa dónde sincronizar al conectarse a Wi-Fi
$ip_servidor = $_SERVER['HTTP_HOST'] ?? 'localhost';
$url_api_defecto = 'http://' . $ip_servidor . '/expediente/api/sincronizar.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Programar FoloToy (USB) - Expediente Médico NFC</title>
    <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
</head>
<body>
    <nav class="navbar">
        <a href="/expediente/dashboard.php" class="navbar-marca">+ Expediente Médico NFC</a>
        <div class="navbar-menu">
            <a href="/expediente/dashboard.php">Inicio</a>
            <a href="/expediente/pacientes/index.php">Pacientes</a>
            <a href="/expediente/pacientes/cargar_folotoy.php">Cargar FoloToy (USB)</a>
            <div class="usuario-info">
                <span><?= esc($_SESSION['usuario_nombre']) ?></span>
                <span class="badge <?= es_medico() ? 'badge-medico' : 'badge-recepcionista' ?>">
                    <?= esc($_SESSION['usuario_rol']) ?>
                </span>
                <a href="/expediente/logout.php" style="color: #fca5a5;">Salir</a>
            </div>
        </div>
    </nav>

    <div class="contenedor">
        <div class="card">
            <h2 style="margin-bottom: 4px;">Cargar Ficha Médica al FoloToy por Cable USB</h2>
            <p style="margin-top: 0; color: var(--color-texto-suave);">
                Selecciona el paciente, conecta el FoloToy AI Passport por USB-C a esta computadora y transfiere sus datos y foto miniatura.
            </p>

            <?php if (count($lista_pacientes) === 0): ?>
                <div class="alerta alerta-advertencia">
                    Aún no hay pacientes registrados. <a href="/expediente/pacientes/crear.php">Registra un paciente primero</a>.
                </div>
            <?php else: ?>
                <!-- Selector de paciente -->
                <form method="GET" action="/expediente/pacientes/cargar_folotoy.php" style="display: flex; gap: 10px; align-items: flex-end; flex-wrap: wrap; margin-bottom: 20px;">
                    <div class="form-grupo" style="margin-bottom: 0; flex: 1; min-width: 260px;">
                        <label for="selectPaciente">1. Selecciona el Paciente a Cargar:</label>
                        <select id="selectPaciente" name="id" class="form-control" onchange="this.form.submit()">
                            <?php foreach ($lista_pacientes as $item): ?>
                                <option value="<?= (int) $item['id'] ?>" <?= ((int) $item['id'] === $id_seleccionado) ? 'selected' : '' ?>>
                                    <?= esc($item['nombre']) ?> — Sangre: <?= esc($item['tipo_sangre']) ?> (NFC: <?= esc($item['nfc_uid']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>

                <?php if ($paciente_actual): ?>
                    <!-- Resumen visual y vista previa de foto miniatura 64x64 -->
                    <div style="background: #f8fafc; border: 1px solid var(--color-borde); border-radius: 8px; padding: 16px; margin-bottom: 20px;">
                        <div style="display: flex; gap: 18px; align-items: center; flex-wrap: wrap;">
                            <div style="text-align: center;">
                                <canvas id="canvasMiniatura" width="64" height="64"
                                        style="width: 64px; height: 64px; border: 2px solid var(--color-primario); border-radius: 8px; background: #0f172a; display: block;">
                                </canvas>
                                <span style="font-size: 0.75rem; color: var(--color-texto-suave);">Miniatura LCD<br>(64×64 px)</span>
                            </div>

                            <div style="flex: 1; min-width: 220px;">
                                <h3 style="margin: 0 0 6px 0;">
                                    <?= esc($paciente_actual['nombre']) ?>
                                    <span class="badge badge-sangre"><?= esc($paciente_actual['tipo_sangre']) ?></span>
                                </h3>
                                <p style="margin: 2px 0; font-size: 0.9rem;">
                                    <strong>ID NFC:</strong> <code><?= esc($paciente_actual['nfc_uid']) ?></code> |
                                    <strong>Edad:</strong> <?= (int) $paciente_actual['edad'] ?> años |
                                    <strong>Sexo:</strong> <?= esc($paciente_actual['sexo']) ?>
                                </p>
                                <p style="margin: 2px 0; font-size: 0.9rem; color: var(--color-peligro);">
                                    <strong>Alergias:</strong> <?= esc($paciente_actual['alergias'] ?: 'Ninguna') ?>
                                </p>
                                <p style="margin: 2px 0; font-size: 0.9rem;">
                                    <strong>Contacto:</strong> <?= esc($paciente_actual['contacto_nombre']) ?> (<?= esc($paciente_actual['contacto_telefono']) ?>)
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Configuración de dispositivo para futura sincronización Wi-Fi -->
                    <div class="form-fila" style="margin-bottom: 18px;">
                        <div class="form-grupo" style="margin-bottom: 0;">
                            <label for="selectDispositivo">Dispositivo FoloToy (Token de Sincronización)</label>
                            <select id="selectDispositivo" class="form-control">
                                <?php foreach ($dispositivos as $dev): ?>
                                    <option value="<?= esc($dev['api_token']) ?>" data-uid="<?= esc($dev['device_uid']) ?>">
                                        <?= esc($dev['nombre_alias']) ?> (<?= esc($dev['device_uid']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-grupo" style="margin-bottom: 0;">
                            <label for="inputApiUrl">URL del Servidor para Sincronización Wi-Fi</label>
                            <input type="text" id="inputApiUrl" class="form-control" value="<?= esc($url_api_defecto) ?>">
                        </div>
                    </div>

                    <!-- Controles Web Serial -->
                    <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
                        <button type="button" id="btnConectarFolotoy" class="btn btn-primario">
                            1. Conectar FoloToy (USB)
                        </button>
                        <button type="button" id="btnEnviarDatos" class="btn btn-exito" disabled>
                            2. Enviar Ficha y Foto al FoloToy
                        </button>
                    </div>

                    <!-- Barra de progreso -->
                    <div style="background: #e2e8f0; border-radius: 999px; height: 14px; overflow: hidden; margin-bottom: 12px;">
                        <div id="barraProgreso" style="width: 0%; height: 100%; background: var(--color-exito); transition: width 0.2s;"></div>
                    </div>

                    <!-- Consola de estado -->
                    <pre id="consolaSerial" style="background: #0f172a; color: #38bdf8; padding: 14px; border-radius: 8px; font-size: 0.85rem; max-height: 220px; overflow-y: auto; margin: 0;">Esperando conexión USB con el FoloToy...</pre>

                    <?php
                    // Preparar objeto JSON seguro para JavaScript
                    $datos_js = [
                        'nfc_id'      => $paciente_actual['nfc_uid'],
                        'nombre'      => $paciente_actual['nombre'],
                        'edad'        => $paciente_actual['edad'] . ' anos',
                        'sexo'        => $paciente_actual['sexo'],
                        'sangre'      => $paciente_actual['tipo_sangre'],
                        'alergias'    => $paciente_actual['alergias'] ?: 'Ninguna',
                        'enferm'      => $paciente_actual['enfermedades'] ?: 'Ninguna',
                        'medic'       => $paciente_actual['medicacion_actual'] ?: 'Ninguna',
                        'c_nom'       => $paciente_actual['contacto_nombre'] . ' (' . $paciente_actual['contacto_parentesco'] . ')',
                        'c_tel'       => $paciente_actual['contacto_telefono'],
                        'notas'       => $paciente_actual['seguro_notas'] ?: '',
                        'foto_url'    => !empty($paciente_actual['foto_ruta'])
                                         ? '/expediente/uploads/fotos/' . basename($paciente_actual['foto_ruta'])
                                         : '',
                    ];
                    ?>
                    <script>
                        window.PACIENTE_FOLOTOY = <?= json_encode($datos_js, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
                    </script>
                    <script src="/expediente/assets/js/web_serial.js"></script>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>