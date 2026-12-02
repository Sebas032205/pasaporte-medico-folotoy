<?php
// ============================================================================
// API JSON de Sincronización Bidireccional y Revocación con FoloToy
// Ruta: C:\xampp\htdocs\expediente\api\sincronizar.php
// ============================================================================

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../config/db.php';

// Función auxiliar para responder en formato JSON y terminar la ejecución
function responder_json(int $codigo_http, array $datos): void {
    http_response_code($codigo_http);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Solo aceptar peticiones POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_json(405, [
        'status' => 'ERR',
        'msg'    => 'Metodo no permitido. Usa POST con cuerpo JSON.'
    ]);
}

// Leer el cuerpo JSON enviado por el FoloToy
$cuerpo_raw = file_get_contents('php://input');
$payload    = json_decode($cuerpo_raw, true);

if (!is_array($payload)) {
    responder_json(400, [
        'status' => 'ERR',
        'msg'    => 'El cuerpo de la peticion no es un JSON valido.'
    ]);
}

// 1. Extraer y validar el token del dispositivo (por cabecera Bearer o dentro del JSON)
$api_token = '';
$cabecera_auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

if (stripos($cabecera_auth, 'Bearer ') === 0) {
    $api_token = trim(substr($cabecera_auth, 7));
} elseif (!empty($payload['api_token'])) {
    $api_token = trim((string) $payload['api_token']);
}

if ($api_token === '') {
    responder_json(401, [
        'status' => 'ERR',
        'msg'    => 'Falta el token de autenticacion del dispositivo.'
    ]);
}

// Buscar dispositivo en MySQL
$stmt_dev = $pdo->prepare(
    'SELECT id, device_uid, nombre_alias, activo
     FROM dispositivos
     WHERE api_token = :token
     LIMIT 1'
);
$stmt_dev->execute([':token' => $api_token]);
$dispositivo = $stmt_dev->fetch();

if (!$dispositivo) {
    responder_json(401, [
        'status' => 'ERR',
        'msg'    => 'Token de dispositivo invalido.'
    ]);
}

// Si el administrador marcó el equipo como inactivo, ordenar borrado remoto
if ((int) $dispositivo['activo'] !== 1) {
    responder_json(200, [
        'status' => 'REVOKED',
        'msg'    => 'Equipo desactivado por seguridad. Ficha borrada del dispositivo.'
    ]);
}

// Validar que el dev_uid del ESP32 coincida con el device_uid registrado en la BD
$dev_uid    = trim((string) ($payload['dev_uid'] ?? ''));
$db_dev_uid = trim((string) ($dispositivo['device_uid'] ?? ''));

if ($dev_uid !== '' && $db_dev_uid !== '' && strcasecmp($dev_uid, $db_dev_uid) !== 0) {
    responder_json(200, [
        'status' => 'REVOKED',
        'msg'    => 'El identificador del dispositivo no coincide. Datos borrados por seguridad.'
    ]);
}

// 2. Identificar al paciente mediante el UID único de NFC guardado en el FoloToy
$nfc_uid = strtoupper(trim((string) ($payload['nfc_uid'] ?? $payload['nfc_id'] ?? '')));

if ($nfc_uid === '') {
    responder_json(400, [
        'status' => 'ERR',
        'msg'    => 'Falta el identificador nfc_uid del paciente.'
    ]);
}

$stmt_pac = $pdo->prepare('SELECT * FROM pacientes WHERE nfc_uid = :nfc LIMIT 1');
$stmt_pac->execute([':nfc' => $nfc_uid]);
$paciente = $stmt_pac->fetch();

// Si el UID del FoloToy ya fue reemplazado por otro en el perfil del paciente, ordenar borrado remoto
if (!$paciente) {
    responder_json(200, [
        'status' => 'REVOKED',
        'msg'    => 'El UID NFC (' . $nfc_uid . ') ya no esta asociado a ningun perfil. Datos borrados por seguridad.'
    ]);
}

$paciente_id  = (int) $paciente['id'];
$insertadas   = 0;
$duplicadas   = 0;

try {
    $pdo->beginTransaction();

    // 3. Procesar consultas offline pendientes (si el dispositivo envía alguna)
    if (!empty($payload['consultas_pendientes']) && is_array($payload['consultas_pendientes'])) {
        $stmt_existe = $pdo->prepare('SELECT id FROM consultas WHERE folio_sync = :folio LIMIT 1');
        $stmt_insert = $pdo->prepare(
            'INSERT INTO consultas (
                paciente_id, medico_id, folio_sync, origen,
                fecha_consulta, motivo, diagnostico, tratamiento_notas
            ) VALUES (
                :paciente_id, NULL, :folio_sync, :origen,
                :fecha_consulta, :motivo, :diagnostico, :tratamiento_notas
            )'
        );

        foreach ($payload['consultas_pendientes'] as $item) {
            if (!is_array($item)) continue;

            $folio       = trim((string) ($item['folio_sync'] ?? ''));
            $motivo      = trim((string) ($item['motivo'] ?? ''));
            $diagnostico = trim((string) ($item['diagnostico'] ?? ''));
            $tratamiento = trim((string) ($item['tratamiento_notas'] ?? $item['tratamiento'] ?? ''));
            $fecha_raw   = trim((string) ($item['fecha_consulta'] ?? ''));

            if ($folio === '' || $motivo === '' || $diagnostico === '') {
                continue;
            }

            $stmt_existe->execute([':folio' => $folio]);
            if ($stmt_existe->fetch()) {
                $duplicadas++;
                continue;
            }

            $dt = DateTime::createFromFormat('Y-m-d H:i:s', $fecha_raw);
            $fecha_valida = ($dt !== false) ? $dt->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');

            $stmt_insert->execute([
                ':paciente_id'       => $paciente_id,
                ':folio_sync'        => $folio,
                ':origen'            => 'folotoy_offline',
                ':fecha_consulta'    => $fecha_valida,
                ':motivo'            => $motivo,
                ':diagnostico'       => $diagnostico,
                ':tratamiento_notas' => $tratamiento !== '' ? $tratamiento : null,
            ]);
            $insertadas++;
        }
    }

    // 4. Registrar la fecha y hora de esta sincronización en el dispositivo
    $stmt_upd_dev = $pdo->prepare('UPDATE dispositivos SET ultima_sincronizacion = NOW() WHERE id = :id');
    $stmt_upd_dev->execute([':id' => (int) $dispositivo['id']]);

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    responder_json(500, [
        'status' => 'ERR',
        'msg'    => 'Error interno al procesar la sincronizacion.'
    ]);
}

// 5. Obtener las últimas 5 consultas registradas en el sistema web para actualizar el FoloToy
$stmt_ultimas = $pdo->prepare(
    'SELECT id, fecha_consulta, motivo, diagnostico, tratamiento_notas
     FROM consultas
     WHERE paciente_id = :pid
     ORDER BY fecha_consulta DESC, id DESC
     LIMIT 5'
);
$stmt_ultimas->execute([':pid' => $paciente_id]);
$ultimas_raw = $stmt_ultimas->fetchAll();

$ultimas_consultas = [];
foreach ($ultimas_raw as $c) {
    $ultimas_consultas[] = [
        'id'          => (int) $c['id'],
        'fecha'       => $c['fecha_consulta'],
        'motivo'      => $c['motivo'],
        'diagnostico' => $c['diagnostico'],
        'tratamiento' => $c['tratamiento_notas'] ?? 'Sin indicaciones',
    ];
}

// 6. Devolver al FoloToy la ficha unificada actualizada y sus últimas consultas
responder_json(200, [
    'status'  => 'OK',
    'msg'     => 'Sincronizacion completada correctamente',
    'dev_uid' => $dispositivo['device_uid'],
    'nfc_uid' => $paciente['nfc_uid'],
    'resumen_envio' => [
        'insertadas'          => $insertadas,
        'omitidas_duplicadas' => $duplicadas,
    ],
    'paciente' => [
        'nfc_id'         => $paciente['nfc_uid'],
        'nombre'         => $paciente['nombre'],
        'edad'           => $paciente['edad'] . ' anos',
        'sexo'           => $paciente['sexo'],
        'sangre'         => $paciente['tipo_sangre'],
        'alergias'       => $paciente['alergias'] ?: 'Ninguna',
        'enferm'         => $paciente['enfermedades'] ?: 'Ninguna',
        'medic'          => $paciente['medicacion_actual'] ?: 'Ninguna',
        'c_nom'          => $paciente['contacto_nombre'] . ' (' . $paciente['contacto_parentesco'] . ')',
        'c_tel'          => $paciente['contacto_telefono'],
        'notas'          => $paciente['seguro_notas'] ?: '',
        'actualizado_en' => $paciente['actualizado_en'],
    ],
    'ultimas_consultas' => $ultimas_consultas,
]);