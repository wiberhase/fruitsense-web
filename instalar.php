<?php
// Crea la base de datos "fruitsense" con instalar.sql (en lugar de importarlo en phpMyAdmin).
// Abrir una vez: http://localhost/fruitsense/instalar.php  (o :8080 si Apache usa ese puerto)
// Solo funciona desde la misma PC. Se puede abrir varias veces: no borra datos.
require_once __DIR__ . '/config.php';
header('Content-Type: text/plain; charset=utf-8');

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
  http_response_code(403);
  exit("Abre esta página desde la misma PC donde está XAMPP (localhost).\n");
}

mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli(DB_HOST, DB_USER, DB_PASS);
if ($db->connect_errno) {
  exit("No se pudo conectar a MySQL: " . $db->connect_error . "\n¿Está MySQL encendido en el XAMPP Control Panel?\n");
}
$db->set_charset('utf8mb4');

$sql = file_get_contents(__DIR__ . '/instalar.sql');
if (!$db->multi_query($sql)) exit("Error: " . $db->error . "\n");
do {
  if ($r = $db->store_result()) $r->free();
  if ($db->errno) exit("Error: " . $db->error . "\n");
} while ($db->more_results() && $db->next_result());
if ($db->errno) exit("Error: " . $db->error . "\n");

$t = $db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '" . DB_NAME . "'")->fetch_row()[0];
echo "Listo: base de datos '" . DB_NAME . "' con $t tablas.\nYa puedes abrir la página: ./\n";
