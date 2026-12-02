<?php
// ============================================================================
// Edición de paciente respetando permisos (Recepcionista vs Médico)
// Ruta: C:\xampp\htdocs\expediente\pacientes\editar.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_login();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: /expediente/pacientes/index.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM pacientes WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$paciente = $stmt->fetch();

if (!$paciente) {
    die('Paciente no encontrado.');
}

$errores = [];
$puede_editar_clinico = es_medico();

function actualizar_foto_paciente(array $archivo, ?string $foto_anterior, array &$errores): ?string {
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return $foto_anterior; // Conservar la foto actual
    }

    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        $errores[] = 'Error al subir la nueva fotografía.';
        return $foto_anterior;
    }

    if ($archivo['size'] > 2 * 1024 * 1024) {
        $errores[] = 'La fotografía no debe superar los 2 MB.';
        return $foto_anterior;
    }

    $info_imagen = @getimagesize($archivo['tmp_name']);
    if ($info_imagen === false) {
        $errores[] = 'El archivo seleccionado no es una imagen válida.';
        return $foto_anterior;
    }

    $mime_permitidos = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $mime_real = $info_imagen['mime'] ?? '';
    if (!isset($mime_permitidos[$mime_real])) {
        $errores[] = 'Formato no permitido. Usa JPG, PNG o WEBP.';
        return $foto_anterior;
    }

    $nombre_nuevo = bin2hex(random_bytes(16)) . '.' . $mime_permitidos[$mime_real];
    $destino      = __DIR__ . '/../uploads/fotos/' . $nombre_nuevo;

    if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
        $errores[] = 'No se pudo guardar la nueva fotografía.';
        return $foto_anterior;
    }

    // Borrar fotografía anterior del disco si existía
    if (!empty($foto_anterior)) {
        $ruta_vieja = __DIR__ . '/../uploads/fotos/' . basename($foto_anterior);
        if (is_file($ruta_vieja)) {
            unlink($ruta_vieja);
        }
    }

    return $nombre_nuevo;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    $nfc_uid             = strtoupper(trim($_POST['nfc_uid'] ?? ''));
    $nombre              = trim($_POST['nombre'] ?? '');
    $edad                = (int) ($_POST['edad'] ?? -1);
    $sexo                = $_POST['sexo'] ?? '';
    $contacto_nombre     = trim($_POST['contacto_nombre'] ?? '');
    $contacto_parentesco = trim($_POST['contacto_parentesco'] ?? '');
    $contacto_telefono   = trim($_POST['contacto_telefono'] ?? '');
    $seguro_notas        = trim($_POST['seguro_notas'] ?? '');

    if ($nfc_uid === '') {
        $errores[] = 'El ID único de NFC es obligatorio.';
    }
    if ($nombre === '') {
        $errores[] = 'El nombre completo del paciente es obligatorio.';
    }
    if ($edad < 0 || $edad > 120) {
        $errores[] = 'Ingresa una edad válida entre 0 y 120 años.';
    }
    if (!in_array($sexo, ['M', 'F', 'Otro'], true)) {
        $errores[] = 'Selecciona un sexo válido.';
    }
    if ($contacto_nombre === '' || $contacto_parentesco === '' || $contacto_telefono === '') {
        $errores[] = 'Todos los datos del contacto de emergencia son obligatorios.';
    }

    // Verificar que el UID NFC no esté repetido en OTRO paciente
    if ($nfc_uid !== '') {
        $stmt_check = $pdo->prepare('SELECT id FROM pacientes WHERE nfc_uid = :nfc AND id <> :id LIMIT 1');
        $stmt_check->execute([':nfc' => $nfc_uid, ':id' => $id]);
        if ($stmt_check->fetch()) {
            $errores[] = 'Ese ID de NFC ya pertenece a otro paciente.';
        }
    }

    // Solo el médico puede modificar los campos clínicos críticos y confidenciales
    if ($puede_editar_clinico) {
        $tipo_sangre       = $_POST['tipo_sangre'] ?? '';
        $alergias          = trim($_POST['alergias'] ?? '');
        $enfermedades      = trim($_POST['enfermedades'] ?? '');
        $datos_sensibles   = trim($_POST['datos_sensibles'] ?? '');
        $medicacion_actual = trim($_POST['medicacion_actual'] ?? '');

        $sangres_validas = ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'];
        if (!in_array($tipo_sangre, $sangres_validas, true)) {
            $errores[] = 'Selecciona un tipo de sangre válido.';
        }
    } else {
        // Si es recepcionista, conservar intactos los valores de la base de datos
        $tipo_sangre       = $paciente['tipo_sangre'];
        $alergias          = $paciente['alergias'];
        $enfermedades      = $paciente['enfermedades'];
        $datos_sensibles   = $paciente['datos_sensibles'] ?? null;
        $medicacion_actual = $paciente['medicacion_actual'];
    }

    $foto_ruta = $paciente['foto_ruta'];
    if (empty($errores) && isset($_FILES['foto'])) {
        $foto_ruta = actualizar_foto_paciente($_FILES['foto'], $paciente['foto_ruta'], $errores);
    }

    if (empty($errores)) {
        $sql = 'UPDATE pacientes SET
                    nfc_uid = :nfc_uid,
                    nombre = :nombre,
                    foto_ruta = :foto_ruta,
                    edad = :edad,
                    sexo = :sexo,
                    tipo_sangre = :tipo_sangre,
                    alergias = :alergias,
                    enfermedades = :enfermedades,
                    datos_sensibles = :datos_sensibles,
                    medicacion_actual = :medicacion_actual,
                    contacto_nombre = :contacto_nombre,
                    contacto_parentesco = :contacto_parentesco,
                    contacto_telefono = :contacto_telefono,
                    seguro_notas = :seguro_notas
                WHERE id = :id';

        $stmt_up = $pdo->prepare($sql);
        $stmt_up->execute([
            ':nfc_uid'             => $nfc_uid,
            ':nombre'              => $nombre,
            ':foto_ruta'           => $foto_ruta,
            ':edad'                => $edad,
            ':sexo'                => $sexo,
            ':tipo_sangre'         => $tipo_sangre,
            ':alergias'            => ($alergias !== null && $alergias !== '') ? $alergias : null,
            ':enfermedades'        => ($enfermedades !== null && $enfermedades !== '') ? $enfermedades : null,
            ':datos_sensibles'     => ($datos_sensibles !== null && $datos_sensibles !== '') ? $datos_sensibles : null,
            ':medicacion_actual'   => ($medicacion_actual !== null && $medicacion_actual !== '') ? $medicacion_actual : null,
            ':contacto_nombre'     => $contacto_nombre,
            ':contacto_parentesco' => $contacto_parentesco,
            ':contacto_telefono'   => $contacto_telefono,
            ':seguro_notas'        => $seguro_notas !== '' ? $seguro_notas : null,
            ':id'                  => $id,
        ]);

        header('Location: /expediente/pacientes/ver.php?id=' . $id . '&ok=editado');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Paciente - Medical Passport</title>
    <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
</head>
<body>
    <nav class="navbar">
        <a href="/expediente/dashboard.php" class="navbar-marca">+ Medical Passport</a>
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
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="margin: 0;">Editar Ficha: <?= esc($paciente['nombre']) ?></h2>
                <a href="/expediente/pacientes/ver.php?id=<?= (int) $paciente['id'] ?>" class="btn btn-secundario">← Volver al Expediente</a>
            </div>

            <?php if (!$puede_editar_clinico): ?>
                <div class="alerta alerta-advertencia">
                    <strong>Permisos de Recepcionista:</strong> Puedes modificar datos personales, fotografía, contacto e ID NFC. Los datos clínicos críticos (tipo de sangre, alergias, enfermedades y medicación) están bloqueados en modo solo lectura.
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

            <form method="POST" action="/expediente/pacientes/editar.php?id=<?= (int) $paciente['id'] ?>" enctype="multipart/form-data">
                <?= campo_csrf() ?>

                <h3>1. Identificación y Etiqueta NFC</h3>
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="nfc_uid">ID Único de NFC *</label>
                        <input type="text" id="nfc_uid" name="nfc_uid" class="form-control"
                               value="<?= esc($_POST['nfc_uid'] ?? $paciente['nfc_uid']) ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="nombre">Nombre Completo *</label>
                        <input type="text" id="nombre" name="nombre" class="form-control"
                               value="<?= esc($_POST['nombre'] ?? $paciente['nombre']) ?>" required>
                    </div>
                </div>

                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="edad">Edad (años) *</label>
                        <input type="number" id="edad" name="edad" min="0" max="120" class="form-control"
                               value="<?= esc((string) ($_POST['edad'] ?? $paciente['edad'])) ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="sexo">Sexo *</label>
                        <?php $sel_sexo = $_POST['sexo'] ?? $paciente['sexo']; ?>
                        <select id="sexo" name="sexo" class="form-control" required>
                            <option value="M" <?= $sel_sexo === 'M' ? 'selected' : '' ?>>Masculino (M)</option>
                            <option value="F" <?= $sel_sexo === 'F' ? 'selected' : '' ?>>Femenino (F)</option>
                            <option value="Otro" <?= $sel_sexo === 'Otro' ? 'selected' : '' ?>>Otro</option>
                        </select>
                    </div>
                    <div class="form-grupo">
                        <label for="tipo_sangre">Tipo de Sangre <?= $puede_editar_clinico ? '*' : '(Solo Médico)' ?></label>
                        <?php $sel_sangre = $_POST['tipo_sangre'] ?? $paciente['tipo_sangre']; ?>
                        <select id="tipo_sangre" name="tipo_sangre" class="form-control" <?= $puede_editar_clinico ? 'required' : 'disabled' ?>>
                            <?php foreach (['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'] as $ts): ?>
                                <option value="<?= $ts ?>" <?= $sel_sangre === $ts ? 'selected' : '' ?>><?= $ts ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-grupo">
                        <label for="foto">Cambiar Fotografía (opcional, máx. 2 MB)</label>
                        <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp" class="form-control">
                    </div>
                </div>

                <h3 style="margin-top: 20px;">2. Ficha Médica de Emergencia <?= $puede_editar_clinico ? '' : '(Solo Lectura)' ?></h3>
                <div class="form-grupo">
                    <label for="alergias">Alergias Críticas</label>
                    <textarea id="alergias" name="alergias" rows="2" class="form-control" <?= $puede_editar_clinico ? '' : 'disabled' ?>><?= esc($_POST['alergias'] ?? $paciente['alergias']) ?></textarea>
                </div>

                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="enfermedades">Enfermedades Crónicas / Condiciones</label>
                        <textarea id="enfermedades" name="enfermedades" rows="2" class="form-control" <?= $puede_editar_clinico ? '' : 'disabled' ?>><?= esc($_POST['enfermedades'] ?? $paciente['enfermedades']) ?></textarea>
                    </div>
                    <div class="form-grupo">
                        <label for="medicacion_actual">Medicación Actual</label>
                        <textarea id="medicacion_actual" name="medicacion_actual" rows="2" class="form-control" <?= $puede_editar_clinico ? '' : 'disabled' ?>><?= esc($_POST['medicacion_actual'] ?? $paciente['medicacion_actual']) ?></textarea>
                    </div>
                </div>

                <!-- CAMPO CONFIDENCIAL: SOLO RENDERIZADO Y EDITABLE PARA MÉDICOS -->
                <?php if ($puede_editar_clinico): ?>
                    <div class="form-grupo" style="background: #f5f3ff; border: 1px solid #ddd6fe; border-left: 4px solid #6d28d9; border-radius: 8px; padding: 12px 16px; margin-top: 12px;">
                        <label for="datos_sensibles" style="color: #4c1d95; font-weight: 700; display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <span>Información Clínica Confidencial (ETS / Antecedentes Reservados)</span>
                            <span class="badge badge-medico" style="font-size: 0.75rem;">Solo Médico</span>
                        </label>
                        <textarea id="datos_sensibles" name="datos_sensibles" rows="2" class="form-control"
                                  placeholder="Ej. VIH+, VPH en seguimiento, sífilis tratada, antecedentes reservados..."><?= esc($_POST['datos_sensibles'] ?? ($paciente['datos_sensibles'] ?? '')) ?></textarea>
                    </div>
                <?php endif; ?>

                <h3 style="margin-top: 20px;">3. Contacto de Emergencia y Seguro</h3>
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="contacto_nombre">Nombre del Contacto *</label>
                        <input type="text" id="contacto_nombre" name="contacto_nombre" class="form-control"
                               value="<?= esc($_POST['contacto_nombre'] ?? $paciente['contacto_nombre']) ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="contacto_parentesco">Parentesco *</label>
                        <input type="text" id="contacto_parentesco" name="contacto_parentesco" class="form-control"
                               value="<?= esc($_POST['contacto_parentesco'] ?? $paciente['contacto_parentesco']) ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="contacto_telefono">Teléfono de Emergencia *</label>
                        <input type="tel" id="contacto_telefono" name="contacto_telefono" class="form-control"
                               value="<?= esc($_POST['contacto_telefono'] ?? $paciente['contacto_telefono']) ?>" required>
                    </div>
                </div>

                <div class="form-grupo">
                    <label for="seguro_notas">Póliza de Seguro / Notas</label>
                    <textarea id="seguro_notas" name="seguro_notas" rows="2" class="form-control"><?= esc($_POST['seguro_notas'] ?? $paciente['seguro_notas']) ?></textarea>
                </div>

                <div style="margin-top: 20px; display: flex; gap: 12px;">
                    <button type="submit" class="btn btn-primario">Guardar Cambios</button>
                    <a href="/expediente/pacientes/ver.php?id=<?= (int) $paciente['id'] ?>" class="btn btn-secundario">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>