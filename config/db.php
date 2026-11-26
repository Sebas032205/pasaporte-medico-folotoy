<?php
// ============================================================================
// Conexión segura a MySQL mediante PDO (PHP Data Objects)
// Ruta: C:\xampp\htdocs\expediente\config\db.php
// ============================================================================

$db_host    = '127.0.0.1';
$db_nombre  = 'expediente_medico';
$db_usuario = 'root';
$db_pass    = ''; // En XAMPP por defecto la contraseña de root está vacía
$db_charset = 'utf8mb4';

$dsn = "mysql:host=$db_host;dbname=$db_nombre;charset=$db_charset";

$opciones_pdo = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Lanza excepciones si hay error SQL
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Devuelve filas como arreglos asociativos
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Usa consultas preparadas reales en MySQL
];

try {
    $pdo = new PDO($dsn, $db_usuario, $db_pass, $opciones_pdo);
} catch (PDOException $e) {
    // En producción no se muestra el detalle técnico; aquí ayuda a depurar en XAMPP
    die('Error de conexión a la base de datos: ' . htmlspecialchars($e->getMessage()));
}