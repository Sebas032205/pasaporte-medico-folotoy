<?php
// ============================================================================
// Módulo de Ingreso a Consulta Médica y Toma de Signos Vitales
// Ruta: C:\xampp\htdocs\expediente\consultas\crear.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_rol(['medico']);

// Obtener lista de pacientes para permitir ingreso directo desde el menú o dashboard
$stmt_lista = $pdo->query('SELECT id, nfc_uid, nombre, tipo_sangre FROM pacientes ORDER BY nombre ASC');
$lista_pacientes = $stmt_lista->fetchAll();

$paciente_id = (int) ($_GET['paciente_id'] ?? $_POST['paciente_id'] ?? 0);
$paciente = null;

if ($paciente_id > 0) {
    $stmt_pac = $pdo->prepare('SELECT * FROM pacientes WHERE id = :id LIMIT 1');
    $stmt_pac->execute([':id' => $paciente_id]);
    $paciente = $stmt_pac->fetch() ?: null;
}

$errores = [];
$fecha_defecto = date('Y-m-d\TH:i');

// Función auxiliar para validar campos numéricos enteros opcionales
function validar_entero_opcional(string $valor, int $min, int $max, string $etiqueta, array &$errores): ?int {
    $limpio = trim($valor);
    if ($limpio === '') {
        return null;
    }
    if (!ctype_digit($limpio)) {
        $errores[] = "El campo {$etiqueta} debe ser un número entero válido.";
        return null;
    }
    $num = (int) $limpio;
    if ($num < $min || $num > $max) {
        $errores[] = "El valor de {$etiqueta} debe estar entre {$min} y {$max}.";
        return null;
    }
    return $num;
}

// Función auxiliar para validar campos decimales opcionales
function validar_decimal_opcional(string $valor, float $min, float $max, string $etiqueta, array &$errores): ?float {
    $limpio = str_replace(',', '.', trim($valor));
    if ($limpio === '') {
        return null;
    }
    if (!is_numeric($limpio)) {
        $errores[] = "El campo {$etiqueta} debe ser un número válido.";
        return null;
    }
    $num = (float) $limpio;
    if ($num < $min || $num > $max) {
        $errores[] = "El valor de {$etiqueta} debe estar entre {$min} y {$max}.";
        return null;
    }
    return round($num, 2);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificar_csrf();

    if (!$paciente) {
        $errores[] = 'Debes seleccionar un paciente válido para registrar la consulta.';
    }

    $fecha_input       = trim($_POST['fecha_consulta'] ?? '');
    $motivo            = trim($_POST['motivo'] ?? '');
    $diagnostico       = trim($_POST['diagnostico'] ?? '');
    $tratamiento_notas = trim($_POST['tratamiento_notas'] ?? '');

    // Validar signos vitales y somatometría
    $presion_sis = validar_entero_opcional($_POST['presion_sistolica'] ?? '', 40, 300, 'Presión Sistólica', $errores);
    $presion_dia = validar_entero_opcional($_POST['presion_diastolica'] ?? '', 20, 200, 'Presión Diastólica', $errores);
    $fc          = validar_entero_opcional($_POST['frecuencia_cardiaca'] ?? '', 20, 260, 'Frecuencia Cardíaca', $errores);
    $fr          = validar_entero_opcional($_POST['frecuencia_respiratoria'] ?? '', 5, 80, 'Frecuencia Respiratoria', $errores);
    $temp        = validar_decimal_opcional($_POST['temperatura'] ?? '', 30.0, 45.0, 'Temperatura', $errores);
    $spo2        = validar_entero_opcional($_POST['saturacion_oxigeno'] ?? '', 40, 100, 'Oxigenación (SpO2)', $errores);
    $glucosa     = validar_entero_opcional($_POST['glucosa_mg'] ?? '', 20, 900, 'Glucosa Capilar', $errores);
    $peso        = validar_decimal_opcional($_POST['peso_kg'] ?? '', 0.5, 450.0, 'Peso (kg)', $errores);
    $talla       = validar_decimal_opcional($_POST['talla_cm'] ?? '', 30.0, 250.0, 'Talla (cm)', $errores);

    if (($presion_sis !== null && $presion_dia === null) || ($presion_sis === null && $presion_dia !== null)) {
        $errores[] = 'Si registras presión arterial, captura tanto la sistólica como la diastólica.';
    }

    if ($fecha_input === '') {
        $errores[] = 'La fecha y hora de ingreso son obligatorias.';
    }
    if ($motivo === '') {
        $errores[] = 'El motivo de consulta o síntomas es obligatorio.';
    }
    if ($diagnostico === '') {
        $errores[] = 'El diagnóstico médico es obligatorio.';
    }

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
        $sql = 'INSERT INTO consultas (
                    paciente_id, medico_id, folio_sync, origen,
                    fecha_consulta, motivo, diagnostico, tratamiento_notas,
                    presion_sistolica, presion_diastolica, frecuencia_cardiaca,
                    frecuencia_respiratoria, temperatura, saturacion_oxigeno,
                    glucosa_mg, peso_kg, talla_cm
                ) VALUES (
                    :paciente_id, :medico_id, NULL, :origen,
                    :fecha_consulta, :motivo, :diagnostico, :tratamiento_notas,
                    :presion_sis, :presion_dia, :fc,
                    :fr, :temp, :spo2,
                    :glucosa, :peso, :talla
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
            ':presion_sis'       => $presion_sis,
            ':presion_dia'       => $presion_dia,
            ':fc'                => $fc,
            ':fr'                => $fr,
            ':temp'              => $temp,
            ':spo2'              => $spo2,
            ':glucosa'           => $glucosa,
            ':peso'              => $peso,
            ':talla'             => $talla,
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
    <title>Ingreso a Consulta y Signos Vitales - Expediente Médico NFC</title>
    <link rel="stylesheet" href="/expediente/assets/css/estilos.css">
    <style>
        .grid-vitales {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
            gap: 14px;
            margin-top: 10px;
        }
        .caja-vital {
            background: #f8fafc;
            border: 1px solid var(--color-borde);
            border-radius: 8px;
            padding: 12px;
        }
        .caja-vital label {
            display: block;
            font-size: 0.85rem;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
        }
        .vital-unidad {
            font-size: 0.78rem;
            color: var(--color-texto-suave);
            font-weight: 400;
        }
        .alerta-vital {
            margin-top: 6px;
            font-size: 0.78rem;
            font-weight: 700;
            min-height: 16px;
        }
        .vital-normal { color: #15803d; }
        .vital-precaucion { color: #b45309; }
        .vital-critico { color: #b91c1c; }
    </style>
</head>
<body>
    <nav class="navbar">
        <a href="/expediente/dashboard.php" class="navbar-marca">+ Expediente Médico NFC</a>
        <div class="navbar-menu">
            <a href="/expediente/dashboard.php">Inicio</a>
            <a href="/expediente/pacientes/index.php">Pacientes</a>
            <a href="/expediente/consultas/crear.php">Ingreso a Consulta</a>
            <a href="/expediente/pacientes/cargar_folotoy.php">Cargar FoloToy (USB)</a>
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
                    <h2 style="margin-bottom: 4px;">Ingreso a Consulta y Toma de Signos Vitales</h2>
                    <p style="margin: 0; color: var(--color-texto-suave);">
                        Registra la llegada del paciente, sus signos vitales y la valoración clínica.
                    </p>
                </div>
                <?php if ($paciente): ?>
                    <a href="/expediente/pacientes/ver.php?id=<?= (int) $paciente['id'] ?>" class="btn btn-secundario">← Ver Expediente</a>
                <?php else: ?>
                    <a href="/expediente/dashboard.php" class="btn btn-secundario">← Volver al Inicio</a>
                <?php endif; ?>
            </div>

            <!-- Selector de paciente que ingresa -->
            <div style="background: #f1f5f9; border: 1px solid var(--color-borde); border-radius: 8px; padding: 14px; margin-bottom: 18px;">
                <label for="selectorPaciente" style="display: block; font-weight: 700; margin-bottom: 6px;">
                    Paciente que ingresa al consultorio:
                </label>
                <select id="selectorPaciente" class="form-control"
                        onchange="if(this.value) window.location.href='/expediente/consultas/crear.php?paciente_id=' + this.value;">
                    <option value="">-- Selecciona un paciente de la lista --</option>
                    <?php foreach ($lista_pacientes as $item): ?>
                        <option value="<?= (int) $item['id'] ?>" <?= ((int) $item['id'] === $paciente_id) ? 'selected' : '' ?>>
                            <?= esc($item['nombre']) ?> — Sangre: <?= esc($item['tipo_sangre']) ?> (NFC: <?= esc($item['nfc_uid']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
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

            <?php if ($paciente): ?>
                <!-- Resumen de alertas críticas antes de valorar -->
                <div class="card card-emergencia" style="padding: 14px; margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div>
                            <strong style="font-size: 1.15rem;"><?= esc($paciente['nombre']) ?></strong>
                            <span class="badge badge-sangre" style="margin-left: 8px;">Sangre: <?= esc($paciente['tipo_sangre']) ?></span>
                            <span style="margin-left: 10px; color: var(--color-texto-suave); font-size: 0.9rem;">
                                <?= (int) $paciente['edad'] ?> años · Sexo: <?= esc($paciente['sexo']) ?>
                            </span>
                        </div>
                        <div style="font-size: 0.9rem;">
                            <strong>Alergias:</strong>
                            <span style="color: var(--color-peligro); font-weight: 700;">
                                <?= esc($paciente['alergias'] ?: 'Ninguna conocida') ?>
                            </span>
                        </div>
                    </div>
                    <?php if (!empty($paciente['enfermedades']) || !empty($paciente['medicacion_actual'])): ?>
                        <div style="margin-top: 8px; padding-top: 8px; border-top: 1px solid #e2e8f0; font-size: 0.88rem; color: #334155;">
                            <strong>Antecedentes:</strong> <?= esc($paciente['enfermedades'] ?: 'Sin crónicas') ?> &nbsp;|&nbsp;
                            <strong>Medicación actual:</strong> <?= esc($paciente['medicacion_actual'] ?: 'Ninguna') ?>
                        </div>
                    <?php endif; ?>
                </div>

                <form method="POST" action="/expediente/consultas/crear.php?paciente_id=<?= (int) $paciente['id'] ?>">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="paciente_id" value="<?= (int) $paciente['id'] ?>">

                    <div class="form-grupo" style="max-width: 280px;">
                        <label for="fecha_consulta">Fecha y Hora de Ingreso *</label>
                        <input type="datetime-local" id="fecha_consulta" name="fecha_consulta" class="form-control"
                               value="<?= esc($_POST['fecha_consulta'] ?? $fecha_defecto) ?>" required>
                    </div>

                    <!-- BLOQUE 1: SIGNOS VITALES Y SOMATOMETRÍA -->
                    <h3 style="margin-top: 18px; margin-bottom: 4px; color: var(--color-primario-oscuro);">
                        1. Signos Vitales y Somatometría
                    </h3>
                    <p style="margin-top: 0; font-size: 0.88rem; color: var(--color-texto-suave);">
                        Captura los valores medidos al ingreso. El sistema alertará automáticamente valores fuera de rango.
                    </p>

                    <div class="grid-vitales">
                        <!-- Presión Arterial -->
                        <div class="caja-vital">
                            <label>Presión Arterial <span class="vital-unidad">(mmHg)</span></label>
                            <div style="display: flex; gap: 6px; align-items: center;">
                                <input type="number" id="presion_sistolica" name="presion_sistolica"
                                       class="form-control" placeholder="Sist (120)" min="40" max="300"
                                       value="<?= esc($_POST['presion_sistolica'] ?? '') ?>">
                                <strong>/</strong>
                                <input type="number" id="presion_diastolica" name="presion_diastolica"
                                       class="form-control" placeholder="Diast (80)" min="20" max="200"
                                       value="<?= esc($_POST['presion_diastolica'] ?? '') ?>">
                            </div>
                            <div id="alertaPA" class="alerta-vital"></div>
                        </div>

                        <!-- Frecuencia Cardíaca -->
                        <div class="caja-vital">
                            <label for="frecuencia_cardiaca">Frec. Cardíaca <span class="vital-unidad">(lpm)</span></label>
                            <input type="number" id="frecuencia_cardiaca" name="frecuencia_cardiaca"
                                   class="form-control" placeholder="Ej. 75" min="20" max="260"
                                   value="<?= esc($_POST['frecuencia_cardiaca'] ?? '') ?>">
                            <div id="alertaFC" class="alerta-vital"></div>
                        </div>

                        <!-- Frecuencia Respiratoria -->
                        <div class="caja-vital">
                            <label for="frecuencia_respiratoria">Frec. Respiratoria <span class="vital-unidad">(rpm)</span></label>
                            <input type="number" id="frecuencia_respiratoria" name="frecuencia_respiratoria"
                                   class="form-control" placeholder="Ej. 16" min="5" max="80"
                                   value="<?= esc($_POST['frecuencia_respiratoria'] ?? '') ?>">
                            <div id="alertaFR" class="alerta-vital"></div>
                        </div>

                        <!-- Temperatura -->
                        <div class="caja-vital">
                            <label for="temperatura">Temperatura <span class="vital-unidad">(°C)</span></label>
                            <input type="number" step="0.1" id="temperatura" name="temperatura"
                                   class="form-control" placeholder="Ej. 36.6" min="30.0" max="45.0"
                                   value="<?= esc($_POST['temperatura'] ?? '') ?>">
                            <div id="alertaTemp" class="alerta-vital"></div>
                        </div>

                        <!-- Oxigenación SpO2 -->
                        <div class="caja-vital">
                            <label for="saturacion_oxigeno">Oxigenación <span class="vital-unidad">(% SpO₂)</span></label>
                            <input type="number" id="saturacion_oxigeno" name="saturacion_oxigeno"
                                   class="form-control" placeholder="Ej. 98" min="40" max="100"
                                   value="<?= esc($_POST['saturacion_oxigeno'] ?? '') ?>">
                            <div id="alertaSpo2" class="alerta-vital"></div>
                        </div>

                        <!-- Glucosa Capilar -->
                        <div class="caja-vital">
                            <label for="glucosa_mg">Glucosa Capilar <span class="vital-unidad">(mg/dL)</span></label>
                            <input type="number" id="glucosa_mg" name="glucosa_mg"
                                   class="form-control" placeholder="Opcional (Ej. 95)" min="20" max="900"
                                   value="<?= esc($_POST['glucosa_mg'] ?? '') ?>">
                            <div id="alertaGlucosa" class="alerta-vital"></div>
                        </div>

                        <!-- Peso -->
                        <div class="caja-vital">
                            <label for="peso_kg">Peso <span class="vital-unidad">(kg)</span></label>
                            <input type="number" step="0.1" id="peso_kg" name="peso_kg"
                                   class="form-control" placeholder="Ej. 70.5" min="0.5" max="450"
                                   value="<?= esc($_POST['peso_kg'] ?? '') ?>">
                            <div id="infoIMC" class="alerta-vital"></div>
                        </div>

                        <!-- Talla -->
                        <div class="caja-vital">
                            <label for="talla_cm">Talla / Estatura <span class="vital-unidad">(cm)</span></label>
                            <input type="number" step="0.5" id="talla_cm" name="talla_cm"
                                   class="form-control" placeholder="Ej. 172" min="30" max="250"
                                   value="<?= esc($_POST['talla_cm'] ?? '') ?>">
                            <div class="alerta-vital"></div>
                        </div>
                    </div>

                    <!-- BLOQUE 2: VALORACIÓN Y DIAGNÓSTICO MÉDICO -->
                    <h3 style="margin-top: 24px; margin-bottom: 10px; color: var(--color-primario-oscuro);">
                        2. Valoración Clínica y Diagnóstico
                    </h3>

                    <div class="form-grupo">
                        <label for="motivo">Motivo de la Consulta / Síntomas Actuales *</label>
                        <textarea id="motivo" name="motivo" rows="3" class="form-control"
                                  placeholder="Describe los síntomas con los que llega el paciente y hallazgos de exploración..." required><?= esc($_POST['motivo'] ?? '') ?></textarea>
                    </div>

                    <div class="form-grupo">
                        <label for="diagnostico">Diagnóstico Médico *</label>
                        <textarea id="diagnostico" name="diagnostico" rows="2" class="form-control"
                                  placeholder="Diagnóstico clínico..." required><?= esc($_POST['diagnostico'] ?? '') ?></textarea>
                    </div>

                    <div class="form-grupo">
                        <label for="tratamiento_notas">Tratamiento Recetado e Indicaciones</label>
                        <textarea id="tratamiento_notas" name="tratamiento_notas" rows="4" class="form-control"
                                  placeholder="Medicamentos, dosis, frecuencia, duración y medidas generales..."><?= esc($_POST['tratamiento_notas'] ?? '') ?></textarea>
                    </div>

                    <div style="margin-top: 20px; display: flex; gap: 12px; flex-wrap: wrap;">
                        <button type="submit" class="btn btn-exito">Finalizar Consulta y Guardar en Expediente</button>
                        <a href="/expediente/pacientes/ver.php?id=<?= (int) $paciente['id'] ?>" class="btn btn-secundario">Cancelar</a>
                    </div>
                </form>
            <?php else: ?>
                <div class="alerta alerta-advertencia">
                    Selecciona un paciente en la lista superior (o acércalo al lector NFC desde el inicio) para comenzar la toma de signos vitales.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
    // Evaluación clínica orientativa en tiempo real para signos vitales e IMC
    document.addEventListener('DOMContentLoaded', () => {
        const sisInput  = document.getElementById('presion_sistolica');
        const diaInput  = document.getElementById('presion_diastolica');
        const fcInput   = document.getElementById('frecuencia_cardiaca');
        const frInput   = document.getElementById('frecuencia_respiratoria');
        const tempInput = document.getElementById('temperatura');
        const spo2Input = document.getElementById('saturacion_oxigeno');
        const gluInput  = document.getElementById('glucosa_mg');
        const pesoInput = document.getElementById('peso_kg');
        const tallaInput= document.getElementById('talla_cm');

        if (!fcInput) return;

        function setMsg(id, texto, clase) {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = texto;
            el.className = 'alerta-vital ' + clase;
        }

        function evaluarPA() {
            const s = parseInt(sisInput.value, 10);
            const d = parseInt(diaInput.value, 10);
            if (!s || !d) return setMsg('alertaPA', '', '');
            if (s >= 140 || d >= 90) setMsg('alertaPA', 'Presión alta (Hipertensión)', 'vital-critico');
            else if (s < 90 || d < 60) setMsg('alertaPA', 'Presión baja (Hipotensión)', 'vital-critico');
            else if (s >= 130 || d >= 85) setMsg('alertaPA', 'Presión limítrofe', 'vital-precaucion');
            else setMsg('alertaPA', 'Rango normal', 'vital-normal');
        }

        function evaluarFC() {
            const v = parseInt(fcInput.value, 10);
            if (!v) return setMsg('alertaFC', '', '');
            if (v > 100) setMsg('alertaFC', 'Taquicardia (>100 lpm)', 'vital-critico');
            else if (v < 60) setMsg('alertaFC', 'Bradicardia (<60 lpm)', 'vital-precaucion');
            else setMsg('alertaFC', 'Normal (60-100 lpm)', 'vital-normal');
        }

        function evaluarFR() {
            const v = parseInt(frInput.value, 10);
            if (!v) return setMsg('alertaFR', '', '');
            if (v > 20) setMsg('alertaFR', 'Taquipnea (>20 rpm)', 'vital-critico');
            else if (v < 12) setMsg('alertaFR', 'Bradipnea (<12 rpm)', 'vital-critico');
            else setMsg('alertaFR', 'Normal (12-20 rpm)', 'vital-normal');
        }

        function evaluarTemp() {
            const v = parseFloat(tempInput.value);
            if (!v) return setMsg('alertaTemp', '', '');
            if (v >= 38.0) setMsg('alertaTemp', 'Fiebre (>=38.0 °C)', 'vital-critico');
            else if (v >= 37.5) setMsg('alertaTemp', 'Febrícula (37.5-37.9 °C)', 'vital-precaucion');
            else if (v < 35.5) setMsg('alertaTemp', 'Hipotermia (<35.5 °C)', 'vital-critico');
            else setMsg('alertaTemp', 'Normal (36.0-37.4 °C)', 'vital-normal');
        }

        function evaluarSpo2() {
            const v = parseInt(spo2Input.value, 10);
            if (!v) return setMsg('alertaSpo2', '', '');
            if (v < 90) setMsg('alertaSpo2', 'Hipoxemia severa (<90%)', 'vital-critico');
            else if (v <= 94) setMsg('alertaSpo2', 'Oxigenación baja (90-94%)', 'vital-precaucion');
            else setMsg('alertaSpo2', 'Normal (95-100%)', 'vital-normal');
        }

        function evaluarGlucosa() {
            const v = parseInt(gluInput.value, 10);
            if (!v) return setMsg('alertaGlucosa', '', '');
            if (v < 70) setMsg('alertaGlucosa', 'Hipoglucemia (<70)', 'vital-critico');
            else if (v >= 180) setMsg('alertaGlucosa', 'Hiperglucemia (>=180)', 'vital-critico');
            else if (v >= 126) setMsg('alertaGlucosa', 'Elevada (>=126)', 'vital-precaucion');
            else setMsg('alertaGlucosa', 'Rango aceptable', 'vital-normal');
        }

        function calcularIMC() {
            const kg = parseFloat(pesoInput.value);
            const cm = parseFloat(tallaInput.value);
            if (!kg || !cm || cm <= 0) return setMsg('infoIMC', '', '');
            const m = cm / 100;
            const imc = kg / (m * m);
            let cat = 'Normal';
            let cls = 'vital-normal';
            if (imc < 18.5) { cat = 'Bajo peso'; cls = 'vital-precaucion'; }
            else if (imc >= 30) { cat = 'Obesidad'; cls = 'vital-critico'; }
            else if (imc >= 25) { cat = 'Sobrepeso'; cls = 'vital-precaucion'; }
            setMsg('infoIMC', `IMC: ${imc.toFixed(1)} (${cat})`, cls);
        }

        [sisInput, diaInput].forEach(el => el.addEventListener('input', evaluarPA));
        fcInput.addEventListener('input', evaluarFC);
        frInput.addEventListener('input', evaluarFR);
        tempInput.addEventListener('input', evaluarTemp);
        spo2Input.addEventListener('input', evaluarSpo2);
        gluInput.addEventListener('input', evaluarGlucosa);
        [pesoInput, tallaInput].forEach(el => el.addEventListener('input', calcularIMC));

        // Evaluar valores precargados si hubo recarga tras validación
        evaluarPA(); evaluarFC(); evaluarFR(); evaluarTemp(); evaluarSpo2(); evaluarGlucosa(); calcularIMC();
    });
    </script>
</body>
</html>