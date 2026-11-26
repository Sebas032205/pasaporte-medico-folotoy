<?php
// ============================================================================
// Entrega segura y vista previa en navegador de estudios (PDF / Imágenes)
// Ruta: C:\xampp\htdocs\expediente\estudios\ver_archivo.php
// ============================================================================

require_once __DIR__ . '/../config/auth.php';
requerir_login();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    die('Identificador de estudio no válido.');
}

$stmt = $pdo->prepare('SELECT titulo, archivo_ruta, tipo_mime, tamano_bytes FROM estudios WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$estudio = $stmt->fetch();

if (!$estudio) {
    http_response_code(404);
    die('El estudio solicitado no existe.');
}

// Usar basename() para garantizar que solo se lea dentro de uploads/estudios/
$nombre_archivo = basename($estudio['archivo_ruta']);
$ruta_fisica    = __DIR__ . '/../uploads/estudios/' . $nombre_archivo;

if (!is_file($ruta_fisica)) {
    http_response_code(404);
    die('El archivo físico no se encuentra en el servidor.');
}

// Limpiar caracteres especiales del título para usarlo como nombre de descarga
$nombre_descarga = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $estudio['titulo']);

// Encabezados HTTP para vista previa directa (inline) en Chrome/Edge
header('Content-Type: ' . $estudio['tipo_mime']);
header('Content-Length: ' . filesize($ruta_fisica));
header('Content-Disposition: inline; filename="' . $nombre_descarga . '"');
header('X-Content-Type-Options: nosniff');

readfile($ruta_fisica);
exit;