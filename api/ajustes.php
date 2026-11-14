<?php
// GET: ajustes actuales · POST (con cabecera x-pin): guardar ajustes o recalibrar entorno
// POST {"ajustes": {"umbral_cambio": 0.15, ...}}  ·  POST {"recalibrar": "medidor01"}
require_once __DIR__ . '/nucleo.php';
cabeceras_cors();

$permitidos = ['umbral_cambio' => [0.01, 2], 'intervalo_ms' => [500, 600000], 'min_lecturas' => [1, 20],
               'lecturas_entorno' => [1, 20], 'lados_por_jitomate' => [1, 6], 'max_entre_lados_s' => [5, 3600], 'hue_verde' => [0, 150], 'hue_rompiente' => [0, 150],
               'hue_cambiante' => [0, 150], 'hue_rosado' => [0, 150], 'hue_rojo_claro' => [0, 150]];

if ($_SERVER['REQUEST_METHOD'] === 'GET') responder(200, ['ajustes' => ajustes()]);

exigir_pin();
$datos = leer_json();
$pdo = bd();

if (isset($datos['recalibrar'])) {
  // Las siguientes lecturas (con la cámara vacía) se toman como nuevo entorno
  $st = $pdo->prepare('UPDATE dispositivos SET base_ratio = NULL, base_c = NULL, base_n = 0, base_restantes = ? WHERE id = ?');
  $st->execute([(int) ajustes()['lecturas_entorno'], (string) $datos['recalibrar']]);
  responder(200, ['ok' => true, 'mensaje' => 'Deja la cámara vacía: las próximas lecturas serán el nuevo entorno.']);
}

$nuevos = $datos['ajustes'] ?? [];
foreach ($nuevos as $clave => $valor) {
  if (!isset($permitidos[$clave]) || !is_numeric($valor)) responder(400, ['error' => "Ajuste no válido: $clave"]);
  [$min, $max] = $permitidos[$clave];
  if ($valor < $min || $valor > $max) responder(400, ['error' => "$clave debe estar entre $min y $max"]);
}
// Los tonos deben bajar de verde a rojo claro (se revisa ANTES de guardar)
$h = array_map(fn($k) => (float) ($nuevos[$k] ?? ajustes()[$k]),
               ['hue_verde', 'hue_rompiente', 'hue_cambiante', 'hue_rosado', 'hue_rojo_claro']);
for ($i = 1; $i < count($h); $i++) {
  if ($h[$i] >= $h[$i - 1]) responder(400, ['error' => 'Los tonos deben ir de mayor (verde) a menor (rojo claro)']);
}
foreach ($nuevos as $clave => $valor) {
  $pdo->prepare('REPLACE INTO ajustes (clave, valor) VALUES (?, ?)')->execute([$clave, (string) $valor]);
}
responder(200, ['ok' => true]);
