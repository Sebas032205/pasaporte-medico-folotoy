<?php
// ============================================================================
// Registro de nuevo paciente con validación de imagen y UID NFC único
// Ruta: C:\xampp\htdocs\expediente\pacientes\crear.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_login();

$errores = [];

// Función auxiliar para validar y guardar la fotografía de forma segura
function procesar_foto_paciente(array $archivo, array &$errores): ?string {
    if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null; // La foto es opcional
    }

    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        $errores[] = 'Error al subir la fotografía (código ' . $archivo['error'] . ').';
        return null;
    }

    // Límite máximo de 2 MB
    if ($archivo['size'] > 2 * 1024 * 1024) {
        $errores[] = 'La fotografía no debe superar los 2 MB.';
        return null;
    }

    // Verificar el tipo real de archivo en el servidor (no confiar en el nombre)
    $info_imagen = @getimagesize($archivo['tmp_name']);
    if ($info_imagen === false) {
        $errores[] = 'El archivo seleccionado no es una imagen válida.';
        return null;
    }

    $mime_permitidos = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $mime_real = $info_imagen['mime'] ?? '';
    if (!isset($mime_permitidos[$mime_real])) {
        $errores[] = 'Formato de foto no permitido. Usa JPG, PNG o WEBP.';
        return null;
    }

    // Generar un nombre aleatorio seguro para evitar sobrescrituras o ataques
    $nombre_nuevo = bin2hex(random_bytes(16)) . '.' . $mime_permitidos[$mime_real];
    $destino      = __DIR__ . '/../uploads/fotos/' . $nombre_nuevo;

    if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
        $errores[] = 'No se pudo guardar la fotografía en la carpeta uploads/fotos/.';
        return null;
    }

    return $nombre_nuevo;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    $nfc_uid             = strtoupper(trim($_POST['nfc_uid'] ?? ''));
    $nombre              = trim($_POST['nombre'] ?? '');
    $edad                = (int) ($_POST['edad'] ?? -1);
    $sexo                = $_POST['sexo'] ?? '';
    $tipo_sangre         = $_POST['tipo_sangre'] ?? '';
    $alergias            = trim($_POST['alergias'] ?? '');
    $enfermedades        = trim($_POST['enfermedades'] ?? '');
    $medicacion_actual   = trim($_POST['medicacion_actual'] ?? '');
    $contacto_nombre     = trim($_POST['contacto_nombre'] ?? '');
    $contacto_parentesco = trim($_POST['contacto_parentesco'] ?? '');
    $contacto_telefono   = trim($_POST['contacto_telefono'] ?? '');
    $seguro_notas        = trim($_POST['seguro_notas'] ?? '');

    // Capturar información confidencial únicamente si el usuario tiene rol de médico
    $datos_sensibles = null;
    if (es_medico()) {
        $raw_sensibles   = trim($_POST['datos_sensibles'] ?? '');
        $datos_sensibles = $raw_sensibles !== '' ? $raw_sensibles : null;
    }

    // Validaciones básicas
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
    $sangres_validas = ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'];
    if (!in_array($tipo_sangre, $sangres_validas, true)) {
        $errores[] = 'Selecciona un tipo de sangre válido.';
    }
    if ($contacto_nombre === '' || $contacto_parentesco === '' || $contacto_telefono === '') {
        $errores[] = 'Todos los datos del contacto de emergencia son obligatorios.';
    }

    // Verificar que el UID de NFC no pertenezca ya a otro paciente
    if ($nfc_uid !== '') {
        $stmt_check = $pdo->prepare('SELECT id FROM pacientes WHERE nfc_uid = :nfc LIMIT 1');
        $stmt_check->execute([':nfc' => $nfc_uid]);
        if ($stmt_check->fetch()) {
            $errores[] = 'Ese ID de NFC (' . $nfc_uid . ') ya está asignado a otro paciente.';
        }
    }

    $foto_ruta = null;
    if (empty($errores) && isset($_FILES['foto'])) {
        $foto_ruta = procesar_foto_paciente($_FILES['foto'], $errores);
    }

    if (empty($errores)) {
        $sql = 'INSERT INTO pacientes (
                    nfc_uid, nombre, foto_ruta, edad, sexo, tipo_sangre,
                    alergias, enfermedades, datos_sensibles, medicacion_actual,
                    contacto_nombre, contacto_parentesco, contacto_telefono, seguro_notas
                ) VALUES (
                    :nfc_uid, :nombre, :foto_ruta, :edad, :sexo, :tipo_sangre,
                    :alergias, :enfermedades, :datos_sensibles, :medicacion_actual,
                    :contacto_nombre, :contacto_parentesco, :contacto_telefono, :seguro_notas
                )';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':nfc_uid'             => $nfc_uid,
            ':nombre'              => $nombre,
            ':foto_ruta'           => $foto_ruta,
            ':edad'                => $edad,
            ':sexo'                => $sexo,
            ':tipo_sangre'         => $tipo_sangre,
            ':alergias'            => $alergias !== '' ? $alergias : null,
            ':enfermedades'        => $enfermedades !== '' ? $enfermedades : null,
            ':datos_sensibles'     => $datos_sensibles,
            ':medicacion_actual'   => $medicacion_actual !== '' ? $medicacion_actual : null,
            ':contacto_nombre'     => $contacto_nombre,
            ':contacto_parentesco' => $contacto_parentesco,
            ':contacto_telefono'   => $contacto_telefono,
            ':seguro_notas'        => $seguro_notas !== '' ? $seguro_notas : null,
        ]);

        $nuevo_id = (int) $pdo->lastInsertId();
        header('Location: /expediente/pacientes/ver.php?id=' . $nuevo_id . '&ok=creado');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar Paciente - Expediente Médico NFC</title>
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
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                <h2 style="margin: 0;">Registrar Nuevo Paciente</h2>
                <a href="/expediente/pacientes/index.php" class="btn btn-secundario">← Volver</a>
            </div>

            <?php if (!empty($errores)): ?>
                <div class="alerta alerta-error">
                    <strong>Revisa los siguientes puntos:</strong>
                    <ul style="margin: 6px 0 0 18px;">
                        <?php foreach ($errores as $err): ?>
                            <li><?= esc($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="/expediente/pacientes/crear.php" enctype="multipart/form-data">
                <?= campo_csrf() ?>

                <h3>1. Identificación y Etiqueta NFC</h3>
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="nfc_uid">ID Único de NFC (UID del FoloToy) *</label>
                        <input type="text" id="nfc_uid" name="nfc_uid" class="form-control"
                               placeholder="Ej. 04:A2:3B:1C o PAC-001"
                               value="<?= esc($_POST['nfc_uid'] ?? '') ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="nombre">Nombre Completo del Paciente *</label>
                        <input type="text" id="nombre" name="nombre" class="form-control"
                               value="<?= esc($_POST['nombre'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="edad">Edad (años) *</label>
                        <input type="number" id="edad" name="edad" min="0" max="120" class="form-control"
                               value="<?= esc($_POST['edad'] ?? '') ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="sexo">Sexo *</label>
                        <select id="sexo" name="sexo" class="form-control" required>
                            <option value="M" <?= ($_POST['sexo'] ?? '') === 'M' ? 'selected' : '' ?>>Masculino (M)</option>
                            <option value="F" <?= ($_POST['sexo'] ?? '') === 'F' ? 'selected' : '' ?>>Femenino (F)</option>
                            <option value="Otro" <?= ($_POST['sexo'] ?? '') === 'Otro' ? 'selected' : '' ?>>Otro</option>
                        </select>
                    </div>
                    <div class="form-grupo">
                        <label for="tipo_sangre">Tipo de Sangre *</label>
                        <select id="tipo_sangre" name="tipo_sangre" class="form-control" required>
                            <?php
                            $tipos = ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'];
                            $sel_sangre = $_POST['tipo_sangre'] ?? 'O+';
                            foreach ($tipos as $ts):
                            ?>
                                <option value="<?= $ts ?>" <?= $sel_sangre === $ts ? 'selected' : '' ?>><?= $ts ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-grupo">
                        <label for="foto">Fotografía (JPG/PNG/WEBP, máx. 2 MB)</label>
                        <input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp" class="form-control">
                    </div>
                </div>

                <h3 style="margin-top: 20px;">2. Ficha Médica de Emergencia</h3>
                <div class="form-grupo">
                    <label for="alergias">Alergias Críticas (medicamentos, alimentos, látex, etc.)</label>
                    <textarea id="alergias" name="alergias" rows="2" class="form-control"
                              placeholder="Ej. Alergia severa a Penicilina y AINEs"><?= esc($_POST['alergias'] ?? '') ?></textarea>
                </div>

                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="enfermedades">Enfermedades Crónicas / Condiciones</label>
                        <textarea id="enfermedades" name="enfermedades" rows="2" class="form-control"
                                  placeholder="Ej. Diabetes Tipo 2, Hipertensión, Asma"><?= esc($_POST['enfermedades'] ?? '') ?></textarea>
                    </div>
                    <div class="form-grupo">
                        <label for="medicacion_actual">Medicación Actual y Dosis</label>
                        <textarea id="medicacion_actual" name="medicacion_actual" rows="2" class="form-control"
                                  placeholder="Ej. Metformina 850mg cada 12h"><?= esc($_POST['medicacion_actual'] ?? '') ?></textarea>
                    </div>
                </div>

                <!-- CAMPO CONFIDENCIAL: SOLO RENDERIZADO Y PERMITIDO PARA MÉDICOS -->
                <?php if (es_medico()): ?>
                    <div class="form-grupo" style="background: #f5f3ff; border: 1px solid #ddd6fe; border-left: 4px solid #6d28d9; border-radius: 8px; padding: 12px 16px; margin-top: 12px;">
                        <label for="datos_sensibles" style="color: #4c1d95; font-weight: 700; display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                            <span>Información Clínica Confidencial (ETS / Antecedentes Reservados)</span>
                            <span class="badge badge-medico" style="font-size: 0.75rem;">Solo Médico</span>
                        </label>
                        <textarea id="datos_sensibles" name="datos_sensibles" rows="2" class="form-control"
                                  placeholder="Ej. VIH+, VPH en seguimiento, sífilis tratada, antecedentes reservados..."><?= esc($_POST['datos_sensibles'] ?? '') ?></textarea>
                    </div>
                <?php endif; ?>

                <h3 style="margin-top: 20px;">3. Contacto de Emergencia y Seguro</h3>
                <div class="form-fila">
                    <div class="form-grupo">
                        <label for="contacto_nombre">Nombre del Contacto *</label>
                        <input type="text" id="contacto_nombre" name="contacto_nombre" class="form-control"
                               value="<?= esc($_POST['contacto_nombre'] ?? '') ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="contacto_parentesco">Parentesco *</label>
                        <input type="text" id="contacto_parentesco" name="contacto_parentesco" class="form-control"
                               placeholder="Ej. Madre, Esposo, Hermana"
                               value="<?= esc($_POST['contacto_parentesco'] ?? '') ?>" required>
                    </div>
                    <div class="form-grupo">
                        <label for="contacto_telefono">Teléfono de Emergencia *</label>
                        <input type="tel" id="contacto_telefono" name="contacto_telefono" class="form-control"
                               value="<?= esc($_POST['contacto_telefono'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-grupo">
                    <label for="seguro_notas">Póliza de Seguro Médico / Notas Adicionales</label>
                    <textarea id="seguro_notas" name="seguro_notas" rows="2" class="form-control"
                              placeholder="Ej. IMSS / Seguro Privado #99412"><?= esc($_POST['seguro_notas'] ?? '') ?></textarea>
                </div>

                <div style="margin-top: 20px; display: flex; gap: 12px;">
                    <button type="submit" class="btn btn-exito">Guardar Paciente</button>
                    <a href="/expediente/pacientes/index.php" class="btn btn-secundario">Cancelar</a>
                </div>
            </form>
        </div>
    </div>
</body>
</html>