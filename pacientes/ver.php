<?php
// ============================================================================
// Expediente Médico Completo y Vista de Emergencia por NFC
// Ruta: C:\xampp\htdocs\expediente\pacientes\ver.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_login();

$id  = (int) ($_GET['id'] ?? 0);
$nfc = strtoupper(trim($_GET['nfc'] ?? ''));
$es_emergencia = ($_GET['emergencia'] ?? '') === '1';

if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM pacientes WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
} elseif ($nfc !== '') {
    $stmt = $pdo->prepare('SELECT * FROM pacientes WHERE nfc_uid = :nfc LIMIT 1');
    $stmt->execute([':nfc' => $nfc]);
} else {
    header('Location: /expediente/pacientes/index.php');
    exit;
}

$paciente = $stmt->fetch();

if (!$paciente) {
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <title>Paciente No Encontrado</title>
        <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
    </head>
    <body>
        <div class="contenedor">
            <div class="card card-emergencia">
                <h2 style="color: var(--color-peligro);">Etiqueta NFC no registrada</h2>
                <p>No existe ningún paciente asociado al identificador <code><?= esc($nfc !== '' ? $nfc : (string) $id) ?></code>.</p>
                <div style="display: flex; gap: 10px;">
                    <a href="/expediente/pacientes/crear.php" class="btn btn-exito">+ Registrar Paciente con este NFC</a>
                    <a href="/expediente/dashboard.php" class="btn btn-secundario">Volver al Panel</a>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

$paciente_id = (int) $paciente['id'];

// Cargar historial de consultas del paciente (más recientes primero)
$stmt_con = $pdo->prepare(
    'SELECT c.*, u.nombre AS medico_nombre
     FROM consultas c
     LEFT JOIN usuarios u ON c.medico_id = u.id
     WHERE c.paciente_id = :pid
     ORDER BY c.fecha_consulta DESC, c.id DESC'
);
$stmt_con->execute([':pid' => $paciente_id]);
$consultas = $stmt_con->fetchAll();

// Cargar estudios médicos vinculados al paciente
$stmt_est = $pdo->prepare(
    'SELECT * FROM estudios
     WHERE paciente_id = :pid
     ORDER BY subido_en DESC, id DESC'
);
$stmt_est->execute([':pid' => $paciente_id]);
$estudios = $stmt_est->fetchAll();

$ok = $_GET['ok'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Expediente: <?= esc($paciente['nombre']) ?></title>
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
                <span class="badge <?= es_medico() ? 'badge-medico' : 'badge-recepcionista' ?>">
                    <?= esc($_SESSION['usuario_rol']) ?>
                </span>
                <a href="/expediente/logout.php" style="color: #fca5a5;">Salir</a>
            </div>
        </div>
    </nav>

    <div class="contenedor">
        <?php if ($es_emergencia): ?>
            <div class="alerta alerta-error" style="border-width: 2px; font-size: 1.05rem;">
                <strong>ATENCIÓN DE EMERGENCIA (LECTURA NFC AUTOMÁTICA):</strong> Se ha cargado la ficha crítica del paciente detectado en el lector del consultorio.
            </div>
        <?php endif; ?>

        <?php if ($ok === 'creado'): ?>
            <div class="alerta alerta-exito">Paciente registrado correctamente. Ya puedes cargarlo a su dispositivo FoloToy por cable USB.</div>
        <?php elseif ($ok === 'editado'): ?>
            <div class="alerta alerta-exito">Ficha médica actualizada correctamente.</div>
        <?php elseif ($ok === 'consulta_creada'): ?>
            <div class="alerta alerta-exito">Nueva consulta médica agregada al historial.</div>
        <?php elseif ($ok === 'estudio_subido'): ?>
            <div class="alerta alerta-exito">Estudio clínico subido y vinculado al paciente.</div>
        <?php endif; ?>

        <!-- FICHA DE EMERGENCIA PRINCIPAL -->
        <div class="card card-emergencia">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
                <div style="display: flex; gap: 18px; align-items: center; flex-wrap: wrap;">
                    <?php if (!empty($paciente['foto_ruta'])): ?>
                        <img src="/expediente/uploads/fotos/<?= esc(basename($paciente['foto_ruta'])) ?>"
                             alt="Foto del paciente"
                             style="width: 96px; height: 96px; object-fit: cover; border-radius: 12px; border: 2px solid var(--color-peligro);">
                    <?php else: ?>
                        <div style="width: 96px; height: 96px; border-radius: 12px; background: #e2e8f0; display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 800; color: #475569;">
                            <?= esc(mb_strtoupper(mb_substr($paciente['nombre'], 0, 1))) ?>
                        </div>
                    <?php endif; ?>

                    <div>
                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            <h1 style="margin: 0; font-size: 1.6rem;"><?= esc($paciente['nombre']) ?></h1>
                            <span class="badge badge-sangre">Sangre: <?= esc($paciente['tipo_sangre']) ?></span>
                        </div>
                        <p style="margin: 6px 0; color: var(--color-texto-suave);">
                            <strong>Edad:</strong> <?= (int) $paciente['edad'] ?> años &nbsp;|&nbsp;
                            <strong>Sexo:</strong> <?= esc($paciente['sexo']) ?> &nbsp;|&nbsp;
                            <strong>ID NFC:</strong> <code><?= esc($paciente['nfc_uid']) ?></code>
                        </p>
                        <p style="margin: 0; font-size: 0.9rem;">
                            <strong>Contacto de Emergencia:</strong>
                            <?= esc($paciente['contacto_nombre']) ?> (<?= esc($paciente['contacto_parentesco']) ?>) —
                            <strong style="color: var(--color-primario-oscuro);"><?= esc($paciente['contacto_telefono']) ?></strong>
                        </p>
                    </div>
                </div>

                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <a href="/expediente/pacientes/cargar_folotoy.php?id=<?= $paciente_id ?>" class="btn btn-exito">
                        Programar FoloToy (USB)
                    </a>
                    <a href="/expediente/pacientes/editar.php?id=<?= $paciente_id ?>" class="btn btn-secundario">
                        Editar Ficha
                    </a>
                </div>
            </div>

            <!-- Bloques críticos de emergencia -->
            <div class="form-fila" style="margin-top: 20px;">
                <div class="alerta alerta-advertencia" style="margin-bottom: 0;">
                    <strong>! ALERGIAS CRÍTICAS:</strong><br>
                    <?= !empty($paciente['alergias']) ? nl2br(esc($paciente['alergias'])) : 'Ninguna alergia conocida.' ?>
                </div>
                <div style="background: #f8fafc; border: 1px solid var(--color-borde); border-radius: 8px; padding: 12px 16px;">
                    <strong>Enfermedades / Condiciones:</strong><br>
                    <?= !empty($paciente['enfermedades']) ? nl2br(esc($paciente['enfermedades'])) : 'Sin enfermedades crónicas registradas.' ?>
                </div>
                <div style="background: #f8fafc; border: 1px solid var(--color-borde); border-radius: 8px; padding: 12px 16px;">
                    <strong>Medicación Actual:</strong><br>
                    <?= !empty($paciente['medicacion_actual']) ? nl2br(esc($paciente['medicacion_actual'])) : 'Ninguna medicación activa.' ?>
                </div>
            </div>

            <?php if (!empty($paciente['seguro_notas'])): ?>
                <div style="margin-top: 12px; font-size: 0.9rem; color: var(--color-texto-suave);">
                    <strong>Seguro / Notas:</strong> <?= esc($paciente['seguro_notas']) ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- SECCIÓN HISTORIAL DE CONSULTAS -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                <h2 style="margin: 0;">Historial de Consultas (<?= count($consultas) ?>)</h2>
                <?php if (es_medico()): ?>
                    <a href="/expediente/consultas/crear.php?paciente_id=<?= $paciente_id ?>" class="btn btn-primario">
                        + Nueva Consulta Médica
                    </a>
                <?php endif; ?>
            </div>

            <?php if (count($consultas) === 0): ?>
                <p style="color: var(--color-texto-suave);">Este paciente aún no tiene consultas médicas registradas.</p>
            <?php else: ?>
                <div class="tabla-responsiva">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha y Hora</th>
                                <th>Motivo</th>
                                <th>Diagnóstico</th>
                                <th>Tratamiento / Notas</th>
                                <th>Médico / Origen</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($consultas as $c): ?>
                                <tr>
                                    <td style="white-space: nowrap;"><?= esc($c['fecha_consulta']) ?></td>
                                    <td><?= nl2br(esc($c['motivo'])) ?></td>
                                    <td><strong><?= nl2br(esc($c['diagnostico'])) ?></strong></td>
                                    <td><?= nl2br(esc($c['tratamiento_notas'] ?? '—')) ?></td>
                                    <td>
                                        <?= esc($c['medico_nombre'] ?? 'Sincronizado') ?><br>
                                        <span class="badge <?= $c['origen'] === 'web' ? 'badge-medico' : 'badge-recepcionista' ?>">
                                            <?= $c['origen'] === 'web' ? 'Web' : 'FoloToy Sync' ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- SECCIÓN ESTUDIOS CLÍNICOS -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                <h2 style="margin: 0;">Estudios Clínicos (<?= count($estudios) ?>)</h2>
                <a href="/expediente/estudios/subir.php?paciente_id=<?= $paciente_id ?>" class="btn btn-primario">
                    + Subir Estudio (PDF / Imagen)
                </a>
            </div>

            <?php if (count($estudios) === 0): ?>
                <p style="color: var(--color-texto-suave);">No hay archivos o estudios clínicos vinculados a este paciente.</p>
            <?php else: ?>
                <div class="tabla-responsiva">
                    <table>
                        <thead>
                            <tr>
                                <th>Título del Estudio</th>
                                <th>Tipo</th>
                                <th>Fecha de Subida</th>
                                <th>Archivo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($estudios as $e): ?>
                                <tr>
                                    <td><strong><?= esc($e['titulo']) ?></strong></td>
                                    <td><code><?= esc($e['tipo_mime']) ?></code></td>
                                    <td><?= esc($e['subido_en']) ?></td>
                                    <td>
                                        <a href="/expediente/estudios/ver_archivo.php?id=<?= (int) $e['id'] ?>" target="_blank" class="btn btn-secundario" style="padding: 5px 10px; font-size: 0.85rem;">
                                            Ver / Descargar
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>