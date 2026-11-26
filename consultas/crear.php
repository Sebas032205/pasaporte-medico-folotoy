<?php
// ============================================================================
// Registro de nueva consulta médica (solo rol Médico, permite varias al día)
// Ruta: C:\xampp\htdocs\expediente\consultas\crear.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_rol(['medico']);

$paciente_id = (int) ($_GET['paciente_id'] ?? $_POST['paciente_id'] ?? 0);
if ($paciente_id <= 0) {
    header('Location: /expediente/pacientes/index.php');
    exit;
}

// Verificar que el paciente exista
$stmt_pac = $pdo->prepare('SELECT id, nombre, nfc_uid, tipo_sangre, alergias FROM pacientes WHERE id = :id LIMIT 1');
$stmt_pac->execute([':id' => $paciente_id]);
$paciente = $stmt_pac->fetch();

if (!$paciente) {
    die('Paciente no encontrado.');
}

$errores = [];

// Fecha y hora actual por defecto para el campo datetime-local
$fecha_defecto = date('Y-m-d\TH:i');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    $fecha_input       = trim($_POST['fecha_consulta'] ?? '');
    $motivo            = trim($_POST['motivo'] ?? '');
    $diagnostico       = trim($_POST['diagnostico'] ?? '');
    $tratamiento_notas = trim($_POST['tratamiento_notas'] ?? '');

    if ($fecha_input === '') {
        $errores[] = 'La fecha y hora de la consulta son obligatorias.';
    }
    if ($motivo === '') {
        $errores[] = 'El motivo de la consulta es obligatorio.';
    }
    if ($diagnostico === '') {
        $errores[] = 'El diagnóstico médico es obligatorio.';
    }

    // Convertir formato HTML "YYYY-MM-DDTHH:MM" a formato MySQL "YYYY-MM-DD HH:MM:SS"
    $fecha_mysql = null;
    if ($fecha_input !== '') {
        $dt = DateTime::createFromFormat('Y-m-d\TH:i', $fecha_input);
        if ($dt === false) {
            $errores[] = 'El formato de fecha y hora no es válido.';
        } else {
            $fecha_mysql = $dt->format('Y-m-d H:i:s');
        }
    }

    if (empty($errores)) {
        // Cada consulta se inserta como un registro independiente (nunca se fusionan)
        $sql = 'INSERT INTO consultas (
                    paciente_id, medico_id, folio_sync, origen,
                    fecha_consulta, motivo, diagnostico, tratamiento_notas
                ) VALUES (
                    :paciente_id, :medico_id, NULL, :origen,
                    :fecha_consulta, :motivo, :diagnostico, :tratamiento_notas
                )';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':paciente_id'       => $paciente_id,
            ':medico_id'         => (int) $_SESSION['usuario_id'],
            ':origen'            => 'web',
            ':fecha_consulta'    => $fecha_mysql,
            ':motivo'            => $motivo,
            ':diagnostico'       => $diagnostico,
            ':tratamiento_notas' => $tratamiento_notas !== '' ? $tratamiento_notas : null,
        ]);

        header('Location: /expediente/pacientes/ver.php?id=' . $paciente_id . '&ok=consulta_creada');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Consulta - <?= esc($paciente['nombre']) ?></title>
    <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
</head>
<body>
    <nav class="navbar">
        <a href="/expediente/dashboard.php" class="navbar-marca">+ Expediente Médico NFC</a>
        <div class="navbar-menu">
            <a href="/expediente/dashboard.php">Inicio</a>
            <a href="/expediente/pacientes/index.php">Pacientes</a>
            <a href="/expediente/pacientes/cargar_folotoy.php?id=<?= $paciente_id ?>">Cargar FoloToy (USB)</a>
            <div class="usuario-info">
                <span><?= esc($_SESSION['usuario_nombre']) ?></span>
                <span class="badge badge-medico"><?= esc($_SESSION['usuario_rol']) ?></span>
                <a href="/expediente/logout.php" style="color: #fca5a5;">Salir</a>
            </div>
        </div>
    </nav>

    <div class="contenedor">
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
                <div>
                    <h2 style="margin-bottom: 4px;">Registrar Consulta Médica</h2>
                    <p style="margin: 0; color: var(--color-texto-suave);">
                        Paciente: <strong><?= esc($paciente['nombre']) ?></strong>
                        (Sangre: <strong style="color: var(--color-peligro);"><?= esc($paciente['tipo_sangre']) ?></strong>)
                    </p>
                </div>
                <a href="/expediente/pacientes/ver.php?id=<?= $paciente_id ?>" class="btn btn-secundario">← Volver al Expediente</a>
            </div>

            <?php if (!empty($paciente['alergias'])): ?>
                <div class="alerta alerta-advertencia">
                    <strong>Recordatorio de Alergias:</strong> <?= esc($paciente['alergias']) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($errores)): ?>
                <div class="alerta alerta-error">
                    <ul style="margin: 0 0 0 18px;">
                        <?php foreach ($errores as $err): ?>
                            <li><?= esc($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="/expediente/consultas/crear.php">
                <?= campo_csrf() ?>
                <input type="hidden" name="paciente_id" value="<?= $paciente_id ?>">

                <div class="form-grupo" style="max-width: 280px;">
                    <label for="fecha_consulta">Fecha y Hora de la Consulta *</label>
                    <input type="datetime-local" id="fecha_consulta" name="fecha_consulta" class="form-control"
                           value="<?= esc($_POST['fecha_consulta'] ?? $fecha_defecto) ?>" required>
                </div>

                <div class="form-grupo">
                    <label for="motivo">Motivo de la Consulta / Síntomas *</label>
                    <textarea id="motivo" name="motivo" rows="3" class="form-control"
                              placeholder="Describe los síntomas o el motivo por el cual acude el paciente..." required><?= esc($_POST['motivo'] ?? '') ?></textarea>
                </div>

                <div class="form-grupo">
                    <label for="diagnostico">Diagnóstico Médico *</label>
                    <textarea id="diagnostico" name="diagnostico" rows="3" class="form-control"
                              placeholder="Diagnóstico clínico..." required><?= esc($_POST['diagnostico'] ?? '') ?></textarea>
                </div>

                <div class="form-grupo">
                    <label for="tratamiento_notas">Tratamiento Recetado e Indicaciones</label>
                    <textarea id="tratamiento_notas" name="tratamiento_notas" rows="4" class="form-control"
                              placeholder="Medicamentos, dosis, duración del tratamiento y recomendaciones..."><?= esc($_POST['tratamiento_notas'] ?? '') ?></textarea>
                </div>

                <div style="margin-top: 20px; display: flex; gap: 12px;">
                    <button type="submit" class="btn btn-primario">Guardar Consulta</button>
                    <a href="/expediente/pacientes/ver.php?id=<?= $paciente_id ?>" class="btn btn-secundario">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>