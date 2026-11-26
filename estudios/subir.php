<?php
// ============================================================================
// Carga de estudios clínicos (PDF e imágenes) con validación MIME y tamaño
// Ruta: C:\xampp\htdocs\expediente\estudios\subir.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_login();

$paciente_id = (int) ($_GET['paciente_id'] ?? $_POST['paciente_id'] ?? 0);
if ($paciente_id <= 0) {
    header('Location: /expediente/pacientes/index.php');
    exit;
}

// Verificar que el paciente exista
$stmt_pac = $pdo->prepare('SELECT id, nombre FROM pacientes WHERE id = :id LIMIT 1');
$stmt_pac->execute([':id' => $paciente_id]);
$paciente = $stmt_pac->fetch();

if (!$paciente) {
    die('Paciente no encontrado.');
}

// Cargar consultas del paciente para permitir vincular el estudio (opcional)
$stmt_con = $pdo->prepare(
    'SELECT id, fecha_consulta, motivo
     FROM consultas
     WHERE paciente_id = :pid
     ORDER BY fecha_consulta DESC'
);
$stmt_con->execute([':pid' => $paciente_id]);
$consultas = $stmt_con->fetchAll();

$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    $titulo      = trim($_POST['titulo'] ?? '');
    $consulta_id = (int) ($_POST['consulta_id'] ?? 0);

    if ($titulo === '') {
        $errores[] = 'El título del estudio clínico es obligatorio.';
    }

    // Validar que si eligió una consulta, realmente pertenezca a este paciente
    $consulta_valida = null;
    if ($consulta_id > 0) {
        $stmt_chk = $pdo->prepare('SELECT id FROM consultas WHERE id = :cid AND paciente_id = :pid LIMIT 1');
        $stmt_chk->execute([':cid' => $consulta_id, ':pid' => $paciente_id]);
        if ($stmt_chk->fetch()) {
            $consulta_valida = $consulta_id;
        } else {
            $errores[] = 'La consulta seleccionada no corresponde a este paciente.';
        }
    }

    // Validar archivo subido
    $archivo = $_FILES['archivo'] ?? null;
    if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errores[] = 'Debes seleccionar un archivo PDF o imagen para subir.';
    } elseif ($archivo['error'] !== UPLOAD_ERR_OK) {
        $errores[] = 'Error al transferir el archivo (código ' . $archivo['error'] . ').';
    } else {
        // Tamaño máximo permitido: 5 MB
        $max_bytes = 5 * 1024 * 1024;
        if ($archivo['size'] <= 0 || $archivo['size'] > $max_bytes) {
            $errores[] = 'El archivo debe pesar más de 0 bytes y máximo 5 MB.';
        }

        // Inspeccionar el contenido real del archivo con Fileinfo (no confiar en la extensión)
        $finfo     = finfo_open(FILEINFO_MIME_TYPE);
        $mime_real = finfo_file($finfo, $archivo['tmp_name']);
        finfo_close($finfo);

        $tipos_permitidos = [
            'application/pdf' => 'pdf',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
        ];

        if (!isset($tipos_permitidos[$mime_real])) {
            $errores[] = 'Formato no válido (' . $mime_real . '). Solo se aceptan archivos PDF, JPG, PNG o WEBP.';
        }
    }

    if (empty($errores)) {
        $extension    = $tipos_permitidos[$mime_real];
        $nombre_disco = bin2hex(random_bytes(16)) . '.' . $extension;
        $ruta_destino = __DIR__ . '/../uploads/estudios/' . $nombre_disco;

        if (!move_uploaded_file($archivo['tmp_name'], $ruta_destino)) {
            $errores[] = 'No se pudo guardar el estudio en la carpeta uploads/estudios/.';
        } else {
            $sql = 'INSERT INTO estudios (
                        paciente_id, consulta_id, titulo, archivo_ruta, tipo_mime, tamano_bytes
                    ) VALUES (
                        :paciente_id, :consulta_id, :titulo, :archivo_ruta, :tipo_mime, :tamano_bytes
                    )';

            $stmt_ins = $pdo->prepare($sql);
            $stmt_ins->execute([
                ':paciente_id'  => $paciente_id,
                ':consulta_id'  => $consulta_valida,
                ':titulo'       => $titulo,
                ':archivo_ruta' => $nombre_disco,
                ':tipo_mime'    => $mime_real,
                ':tamano_bytes' => (int) $archivo['size'],
            ]);

            header('Location: /expediente/pacientes/ver.php?id=' . $paciente_id . '&ok=estudio_subido');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Subir Estudio - <?= esc($paciente['nombre']) ?></title>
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
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px;">
                <div>
                    <h2 style="margin-bottom: 4px;">Subir Estudio Clínico</h2>
                    <p style="margin: 0; color: var(--color-texto-suave);">
                        Paciente: <strong><?= esc($paciente['nombre']) ?></strong>
                    </p>
                </div>
                <a href="/expediente/pacientes/ver.php?id=<?= $paciente_id ?>" class="btn btn-secundario">← Volver al Expediente</a>
            </div>

            <?php if (!empty($errores)): ?>
                <div class="alerta alerta-error">
                    <ul style="margin: 0 0 0 18px;">
                        <?php foreach ($errores as $err): ?>
                            <li><?= esc($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="/expediente/estudios/subir.php" enctype="multipart/form-data">
                <?= campo_csrf() ?>
                <input type="hidden" name="paciente_id" value="<?= $paciente_id ?>">

                <div class="form-grupo">
                    <label for="titulo">Título o Descripción del Estudio *</label>
                    <input type="text" id="titulo" name="titulo" class="form-control"
                           placeholder="Ej. Biometría Hemática Completa, Radiografía de Tórax..."
                           value="<?= esc($_POST['titulo'] ?? '') ?>" required>
                </div>

                <div class="form-grupo">
                    <label for="consulta_id">Vincular a una Consulta Específica (Opcional)</label>
                    <select id="consulta_id" name="consulta_id" class="form-control">
                        <option value="0">-- Estudio general del paciente (sin vincular a consulta) --</option>
                        <?php foreach ($consultas as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"
                                <?= ((int) ($_POST['consulta_id'] ?? 0) === (int) $c['id']) ? 'selected' : '' ?>>
                                <?= esc($c['fecha_consulta']) ?> — <?= esc(mb_substr($c['motivo'], 0, 60)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-grupo">
                    <label for="archivo">Archivo del Estudio (PDF, JPG, PNG o WEBP - Máximo 5 MB) *</label>
                    <input type="file" id="archivo" name="archivo"
                           accept="application/pdf,image/jpeg,image/png,image/webp"
                           class="form-control" required>
                </div>

                <div style="margin-top: 20px; display: flex; gap: 12px;">
                    <button type="submit" class="btn btn-primario">Subir Archivo</button>
                    <a href="/expediente/pacientes/ver.php?id=<?= $paciente_id ?>" class="btn btn-secundario">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>