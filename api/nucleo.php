<?php
// Lógica compartida: conexión, respuesta JSON, cálculo de color y agrupado de jitomates.
require_once __DIR__ . '/../config.php';

const ETAPAS = ['Verde', 'Rompiente', 'Cambiante', 'Rosado', 'Rojo claro', 'Rojo'];

// ---------- Utilidades HTTP ----------

function cabeceras_cors(): void {
  // La app Android carga la interfaz desde el teléfono y llama a esta API por IP
  header('Access-Control-Allow-Origin: *');
  header('Access-Control-Allow-Headers: Content-Type, x-device-key, x-pin');
  header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
}

function responder(int $codigo, array $datos): void {
  http_response_code($codigo);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($datos, JSON_UNESCAPED_UNICODE);
  exit;
}

function bd(): PDO {
  static $pdo = null;
  if ($pdo) return $pdo;
  try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    // MySQL usa la misma hora que PHP (config.php), así "hoy" coincide en la página y en la BD
    $pdo->exec("SET time_zone = '" . date('P') . "'");
  } catch (PDOException $e) {
    responder(500, ['error' => 'No hay conexión con MySQL. ¿Está encendido en XAMPP y se importó instalar.sql?']);
  }
  return $pdo;
}

function ajustes(): array {
  static $a = null;
  if ($a === null) {
    $a = [];
    foreach (bd()->query('SELECT clave, valor FROM ajustes') as $f) $a[$f['clave']] = (float) $f['valor'];
  }
  return $a;
}

function leer_json(): array {
  $datos = json_decode(file_get_contents('php://input'), true);
  if (!is_array($datos)) responder(400, ['error' => 'JSON inválido']);
  return $datos;
}

// ---------- Color ----------

function hue(float $r, float $g, float $b): ?float {
  $mx = max($r, $g, $b);
  $mn = min($r, $g, $b);
  $d = $mx - $mn;
  if ($mx <= 0 || $d <= 0.0001 * $mx) return null;  // negro o gris
  if ($mx == $r) $h = 60 * fmod(($g - $b) / $d, 6);
  elseif ($mx == $g) $h = 60 * (($b - $r) / $d + 2);
  else $h = 60 * (($r - $g) / $d + 4);
  return $h < 0 ? $h + 360 : $h;
}

// Mismos rangos que el firmware que funcionó (con el arreglo de rojos > 300°)
function etapa_por_hue(?float $h): ?string {
  if ($h === null) return null;
  $a = ajustes();
  if ($h > 300) return 'Rojo';
  if ($h > 150) return null;
  if ($h >= $a['hue_verde']) return 'Verde';
  if ($h >= $a['hue_rompiente']) return 'Rompiente';
  if ($h >= $a['hue_cambiante']) return 'Cambiante';
  if ($h >= $a['hue_rosado']) return 'Rosado';
  if ($h >= $a['hue_rojo_claro']) return 'Rojo claro';
  return 'Rojo';
}

// Promedio de los sensores válidos: [ratio R/G, hue, c, cuántos válidos]
function resumir_sensores(array $sensores): array {
  $sr = $sg = $sb = $sc = $sratio = 0;
  $n = 0;
  foreach ($sensores as $s) {
    if (isset($s['ok']) && !$s['ok']) continue;
    if (isset($s['valido']) && !$s['valido']) continue;
    $r = (float) ($s['r'] ?? 0); $g = (float) ($s['g'] ?? 0);
    $b = (float) ($s['b'] ?? 0); $c = (float) ($s['c'] ?? 0);
    if ($g <= 0 || $c <= 0) continue;  // sin luz o sensor sin responder: no cuenta (evita los ceros)
    $sr += $r; $sg += $g; $sb += $b; $sc += $c; $sratio += $r / $g;
    $n++;
  }
  if ($n === 0) return [null, null, null, 0];
  return [$sratio / $n, hue($sr / $n, $sg / $n, $sb / $n), $sc / $n, $n];
}

function mediana(array $v): ?float {
  $v = array_values(array_filter($v, fn($x) => $x !== null));
  if (!$v) return null;
  sort($v);
  $m = intdiv(count($v), 2);
  return count($v) % 2 ? (float) $v[$m] : ($v[$m - 1] + $v[$m]) / 2;
}

// ---------- Dispositivos ----------

function dispositivo(string $id, string $nombre, bool $continuo = true): array {
  $st = bd()->prepare('SELECT * FROM dispositivos WHERE id = ?');
  $st->execute([$id]);
  $d = $st->fetch();
  if ($d) return $d;
  bd()->prepare('INSERT INTO dispositivos (id, nombre, base_restantes) VALUES (?, ?, ?)')
      ->execute([$id, $nombre, $continuo ? (int) ajustes()['lecturas_entorno'] : 0]);  // el de botón no calibra entorno
  return dispositivo($id, $nombre, $continuo);
}

// ---------- Recalcular un lado a partir de sus lecturas ----------

function recalcular_lado(int $jid): void {
  $q = bd()->prepare('SELECT jitomate_id FROM lados WHERE id = ?');
  $q->execute([$jid]);
  $fruto = $q->fetchColumn();
  $st = bd()->prepare('SELECT ratio, hue, c_prom, uptime_ms, recibido_en, etapa_firmware FROM lecturas
                       WHERE lado_id = ? ORDER BY uptime_ms, id');
  $st->execute([$jid]);
  $ls = $st->fetchAll();
  $n = count($ls);
  if ($n === 0) {
    bd()->prepare('DELETE FROM lados WHERE id = ?')->execute([$jid]);
    if ($fruto) recalcular_jitomate((int) $fruto);
    return;
  }

  // Se descartan la primera y la última (cuando se está poniendo o quitando el jitomate)
  $usadas = $ls;
  if ($n >= 3) array_shift($usadas);
  if ($n >= 4) array_pop($usadas);

  $ratio = mediana(array_column($usadas, 'ratio'));
  $h = mediana(array_column($usadas, 'hue'));
  $c = mediana(array_column($usadas, 'c_prom'));
  $etapa = etapa_por_hue($h);
  $valido = ($n >= (int) ajustes()['min_lecturas'] && $etapa !== null) ? 1 : 0;

  bd()->prepare('UPDATE lados SET up_inicio = ?, up_fin = ?, medido_en = ?, n_lecturas = ?, n_usadas = ?,
                 ratio = ?, hue = ?, c_prom = ?, etapa = ?, valido = ? WHERE id = ?')
      ->execute([$ls[0]['uptime_ms'], $ls[$n - 1]['uptime_ms'], $ls[0]['recibido_en'], $n, count($usadas),
                 $ratio, $h, $c, $etapa, $valido, $jid]);
  asignar_lado($jid);
}

// ---------- Modo continuo: entorno → vacío / jitomate → agrupar ----------
// Devuelve lo que se hizo con la lectura (para responder al ESP32)

function procesar_continuo(array $disp, array $datos, string $crudo): array {
  $a = ajustes();
  $pdo = bd();
  $uptime = isset($datos['uptime_ms']) ? (int) $datos['uptime_ms'] : null;
  [$ratio, $h, $c, $ok] = resumir_sensores($datos['sensores'] ?? []);
  if ($ok === 0) return ['tipo' => 'descartada', 'motivo' => 'ningún sensor con luz'];

  $pdo->beginTransaction();
  // Se bloquea el renglón del dispositivo para que dos lecturas seguidas no se pisen
  $st = $pdo->prepare('SELECT * FROM dispositivos WHERE id = ? FOR UPDATE');
  $st->execute([$disp['id']]);
  $disp = $st->fetch();

  // ¿Se reinició el ESP32? (el uptime vuelve a empezar desde cero)
  if ($uptime !== null && $disp['ultimo_uptime'] !== null && $uptime < (int) $disp['ultimo_uptime']
      && $uptime < 3 * $a['intervalo_ms'] + 5000) {
    $disp['arranque']++;
    $disp['base_ratio'] = $disp['base_c'] = null;
    $disp['base_n'] = 0;
    $disp['base_restantes'] = (int) $a['lecturas_entorno'];
    $disp['ultimo_uptime'] = null;
  }
  $ultimo = max((int) $disp['ultimo_uptime'], (int) $uptime);

  // 1) Calibración de entorno: las primeras lecturas al prender (cámara vacía)
  if ($disp['base_restantes'] > 0) {
    $n = $disp['base_n'];
    $disp['base_ratio'] = ($disp['base_ratio'] * $n + $ratio) / ($n + 1);
    $disp['base_c'] = ($disp['base_c'] * $n + $c) / ($n + 1);
    $disp['base_n'] = $n + 1;
    $disp['base_restantes']--;
    $tipo = 'entorno';
  } else {
    // 2) ¿Cambió lo suficiente respecto al entorno? → hay jitomate
    $cambioRatio = $disp['base_ratio'] ? abs($ratio - $disp['base_ratio']) / $disp['base_ratio'] : 0;
    $cambioC = $disp['base_c'] ? abs($c - $disp['base_c']) / $disp['base_c'] : 0;
    $tipo = max($cambioRatio, $cambioC) > $a['umbral_cambio'] ? 'jitomate' : 'vacio';
    // El entorno se ajusta poco a poco con las lecturas vacías (cambios de luz del cuarto)
    if ($tipo === 'vacio') {
      $disp['base_ratio'] = 0.9 * $disp['base_ratio'] + 0.1 * $ratio;
      $disp['base_c'] = 0.9 * $disp['base_c'] + 0.1 * $c;
    }
  }

  $pdo->prepare('UPDATE dispositivos SET ultima_conexion = NOW(), ultimo_uptime = ?, arranque = ?, base_ratio = ?,
                 base_c = ?, base_n = ?, base_restantes = ? WHERE id = ?')
      ->execute([$ultimo, $disp['arranque'], $disp['base_ratio'], $disp['base_c'], $disp['base_n'],
                 $disp['base_restantes'], $disp['id']]);

  $pdo->prepare('INSERT INTO lecturas (dispositivo, recibido_en, uptime_ms, arranque, origen, ratio, hue, c_prom,
                 sensores_ok, etapa_firmware, tipo, crudo) VALUES (?, NOW(), ?, ?, "continuo", ?, ?, ?, ?, ?, ?, ?)')
      ->execute([$disp['id'], $uptime, $disp['arranque'], $ratio, $h, $c, $ok, $datos['estado'] ?? null, $tipo, $crudo]);
  $lid = (int) $pdo->lastInsertId();

  $jid = null;
  if ($tipo === 'jitomate') {
    // 3) Agrupar: lecturas de jitomate seguidas (sin un envío vacío entre ellas) son el mismo jitomate.
    //    Se usa el uptime y no la hora de llegada: así las lecturas que llegan tarde desde la cola
    //    sin internet se acomodan en su lugar.
    $hueco = 1.6 * $a['intervalo_ms'];
    $st = $pdo->prepare('SELECT id FROM lados WHERE dispositivo = ? AND arranque = ? AND origen = "continuo"
                         AND up_inicio - ? <= ? AND up_fin + ? >= ? ORDER BY up_inicio');
    $st->execute([$disp['id'], $disp['arranque'], $hueco, $uptime, $hueco, $uptime]);
    $cercanos = array_column($st->fetchAll(), 'id');

    // Si entre la lectura y el jitomate hubo una lectura vacía, no son el mismo
    $cercanos = array_values(array_filter($cercanos, function ($id) use ($pdo, $disp, $uptime) {
      $q = $pdo->prepare('SELECT MIN(uptime_ms) i, MAX(uptime_ms) f FROM lecturas WHERE lado_id = ?');
      $q->execute([$id]);
      $r = $q->fetch();
      $desde = min($r['i'], $uptime);
      $hasta = max($r['f'], $uptime);
      $v = $pdo->prepare('SELECT COUNT(*) FROM lecturas WHERE dispositivo = ? AND arranque = ? AND tipo = "vacio"
                          AND uptime_ms > ? AND uptime_ms < ?');
      $v->execute([$disp['id'], $disp['arranque'], $desde, $hasta]);
      return (int) $v->fetchColumn() === 0;
    }));

    if (!$cercanos) {
      $pdo->prepare('INSERT INTO lados (dispositivo, arranque, origen, up_inicio, up_fin, medido_en)
                     VALUES (?, ?, "continuo", ?, ?, NOW())')
          ->execute([$disp['id'], $disp['arranque'], $uptime, $uptime]);
      $jid = (int) $pdo->lastInsertId();
    } else {
      $jid = (int) array_shift($cercanos);
      // La lectura unió dos grupos (llegó tarde, del hueco entre ellos): se fusionan
      foreach ($cercanos as $otro) {
        $pdo->prepare('UPDATE lecturas SET lado_id = ? WHERE lado_id = ?')->execute([$jid, $otro]);
        recalcular_lado((int) $otro);  // se quedó sin lecturas: se borra y se avisa a su jitomate
      }
    }
    $pdo->prepare('UPDATE lecturas SET lado_id = ? WHERE id = ?')->execute([$jid, $lid]);
    recalcular_lado($jid);
  } elseif ($tipo === 'vacio') {
    // Una lectura vacía que llega tarde puede partir un jitomate que se había juntado de más
    partir_si_hace_falta($disp['id'], (int) $disp['arranque'], (int) $uptime);
  }
  $pdo->commit();

  return ['tipo' => $tipo, 'lado_id' => $jid] + ($jid ? progreso_lado($jid) : []);
}

function partir_si_hace_falta(string $dispId, int $arranque, int $uptime): void {
  $pdo = bd();
  $st = $pdo->prepare('SELECT id FROM lados WHERE dispositivo = ? AND arranque = ? AND origen = "continuo"
                       AND up_inicio < ? AND up_fin > ?');
  $st->execute([$dispId, $arranque, $uptime, $uptime]);
  foreach (array_column($st->fetchAll(), 'id') as $jid) {
    $pdo->prepare('INSERT INTO lados (dispositivo, arranque, origen, medido_en) VALUES (?, ?, "continuo", NOW())')
        ->execute([$dispId, $arranque]);
    $nuevo = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE lecturas SET lado_id = ? WHERE lado_id = ? AND uptime_ms > ?')
        ->execute([$nuevo, $jid, $uptime]);
    recalcular_lado((int) $jid);
    recalcular_lado($nuevo);
  }
}

// ---------- Modo botón: cada envío es un lado del jitomate ----------

function procesar_boton(array $disp, array $datos, string $crudo): array {
  $pdo = bd();
  [$ratio, $h, $c, $ok] = resumir_sensores($datos['sensores'] ?? []);
  if ($ok === 0 && isset($datos['color_r'], $datos['color_g'], $datos['color_b'])) {
    // Por si el ESP32 solo mandó el promedio
    [$ratio, $h, $c, $ok] = resumir_sensores([['r' => $datos['color_r'], 'g' => $datos['color_g'],
                                               'b' => $datos['color_b'], 'c' => $datos['color_c'] ?? 1]]);
  }
  if ($ok === 0) return ['tipo' => 'descartada', 'motivo' => 'ningún sensor con luz'];

  // Si el ESP32 ya calculó la etapa (con su calibración) se respeta; si no, la calcula el servidor
  $etapaFw = $datos['etapa_maduracion'] ?? null;
  $etapa = in_array($etapaFw, ETAPAS, true) ? $etapaFw : etapa_por_hue($h);
  if (isset($datos['hue']) && is_numeric($datos['hue']) && $datos['hue'] >= 0) $h = (float) $datos['hue'];

  $pdo->beginTransaction();
  $pdo->prepare('UPDATE dispositivos SET ultima_conexion = NOW() WHERE id = ?')->execute([$disp['id']]);
  $pdo->prepare('INSERT INTO lados (dispositivo, arranque, origen, medido_en, n_lecturas, n_usadas, ratio, hue,
                 c_prom, etapa, valido) VALUES (?, ?, "boton", NOW(), 1, 1, ?, ?, ?, ?, ?)')
      ->execute([$disp['id'], $disp['arranque'], $ratio, $h, $c, $etapa, $etapa ? 1 : 0]);
  $jid = (int) $pdo->lastInsertId();
  $pdo->prepare('INSERT INTO lecturas (dispositivo, recibido_en, arranque, origen, ratio, hue, c_prom, sensores_ok,
                 etapa_firmware, tipo, lado_id, crudo) VALUES (?, NOW(), ?, "boton", ?, ?, ?, ?, ?, "jitomate", ?, ?)')
      ->execute([$disp['id'], $disp['arranque'], $ratio, $h, $c, $ok, $etapaFw, $jid, $crudo]);
  asignar_lado($jid);
  $pdo->commit();
  return ['tipo' => 'jitomate', 'lado_id' => $jid, 'etapa' => $etapa] + progreso_lado($jid);
}

// ---------- Jitomates: juntar sus lados (se miden 3 lados girándolo) ----------

// Pone un lado válido en el jitomate que se está midiendo, o empieza uno nuevo.
function asignar_lado(int $lid): void {
  $pdo = bd();
  $a = ajustes();
  $q = $pdo->prepare('SELECT * FROM lados WHERE id = ?');
  $q->execute([$lid]);
  $lado = $q->fetch();
  if (!$lado) return;

  if ($lado['jitomate_id']) {
    if (!$lado['valido']) {  // dejó de ser válido: sale de su jitomate
      $pdo->prepare('UPDATE lados SET jitomate_id = NULL WHERE id = ?')->execute([$lid]);
    }
    recalcular_jitomate((int) $lado['jitomate_id']);
    return;
  }
  if (!$lado['valido']) return;

  // Jitomate abierto del mismo medidor al que todavía le faltan lados
  $q = $pdo->prepare('SELECT *, TIMESTAMPDIFF(SECOND, ultimo_lado, NOW()) AS hace FROM jitomates
                      WHERE dispositivo = ? AND origen = ? AND abierto = 1 ORDER BY id DESC LIMIT 1');
  $q->execute([$lado['dispositivo'], $lado['origen']]);
  $j = $q->fetch();
  if ($j) {
    if ($lado['origen'] === 'continuo') {
      // Con el tiempo del ESP32 (sirve aunque las lecturas lleguen tarde desde la cola)
      $cerca = (int) $j['arranque'] === (int) $lado['arranque'] && $j['up_ultimo'] !== null
               && abs($lado['up_inicio'] - $j['up_ultimo']) <= $a['max_entre_lados_s'] * 1000;
    } else {
      $cerca = (int) $j['hace'] <= $a['max_entre_lados_s'];
    }
    if (!$cerca) {
      $pdo->prepare('UPDATE jitomates SET abierto = 0 WHERE id = ?')->execute([$j['id']]);
      $j = null;
    }
  }
  if (!$j) {
    $pdo->prepare('INSERT INTO jitomates (dispositivo, origen, medido_en, ultimo_lado, arranque) VALUES (?, ?, ?, NOW(), ?)')
        ->execute([$lado['dispositivo'], $lado['origen'], $lado['medido_en'], $lado['arranque']]);
    $j = ['id' => (int) $pdo->lastInsertId()];
  }
  $pdo->prepare('UPDATE lados SET jitomate_id = ? WHERE id = ?')->execute([$j['id'], $lid]);
  recalcular_jitomate((int) $j['id']);
}

// Promedio de tonos "en círculo": 350° y 10° dan 0° (rojo), no 180°
function hue_promedio(array $hs): ?float {
  $x = $y = 0;
  $n = 0;
  foreach ($hs as $h) {
    if ($h === null) continue;
    $x += cos(deg2rad($h)); $y += sin(deg2rad($h)); $n++;
  }
  if ($n === 0) return null;
  $h = rad2deg(atan2($y / $n, $x / $n));
  return $h < 0 ? $h + 360 : $h;
}

// El jitomate completo: tono promedio de sus lados (como cuando se mira todo el jitomate),
// más el lado menos y más maduro, y aviso si la maduración es desigual.
function recalcular_jitomate(int $jid): void {
  $pdo = bd();
  $q = $pdo->prepare('SELECT * FROM lados WHERE jitomate_id = ? AND valido = 1 ORDER BY up_inicio, id');
  $q->execute([$jid]);
  $lados = $q->fetchAll();
  if (!$lados) { $pdo->prepare('DELETE FROM jitomates WHERE id = ?')->execute([$jid]); return; }

  $h = hue_promedio(array_map(fn($l) => $l['hue'] === null ? null : (float) $l['hue'], $lados));
  $ratio = array_sum(array_column($lados, 'ratio')) / count($lados);
  $idx = array_map(fn($l) => array_search($l['etapa'], ETAPAS, true), $lados);
  $idx = array_values(array_filter($idx, fn($i) => $i !== false));
  $min = $idx ? min($idx) : null;
  $max = $idx ? max($idx) : null;
  $n = count($lados);
  $completo = $n >= (int) ajustes()['lados_por_jitomate'];

  $pdo->prepare('UPDATE jitomates SET medido_en = ?, ultimo_lado = GREATEST(ultimo_lado, NOW()), up_ultimo = ?, n_lados = ?,
                 abierto = IF(?, 0, abierto), ratio = ?, hue = ?, etapa = ?, etapa_min = ?, etapa_max = ?, desigual = ?
                 WHERE id = ?')
      ->execute([min(array_column($lados, 'medido_en')), max(array_column($lados, 'up_fin')), $n, $completo ? 1 : 0,
                 $ratio, $h, etapa_por_hue($h), $min === null ? null : ETAPAS[$min], $max === null ? null : ETAPAS[$max],
                 ($min !== null && $max - $min >= 2) ? 1 : 0, $jid]);
}

// Para responder al ESP32 / mostrar en pantalla: "lado 2 de 3"
function progreso_lado(int $lid): array {
  $q = bd()->prepare('SELECT j.id, j.n_lados, j.etapa FROM lados l JOIN jitomates j ON j.id = l.jitomate_id WHERE l.id = ?');
  $q->execute([$lid]);
  $j = $q->fetch();
  if (!$j) return [];
  return ['jitomate_id' => (int) $j['id'], 'lado' => (int) $j['n_lados'],
          'lados_por_jitomate' => (int) ajustes()['lados_por_jitomate'], 'etapa_jitomate' => $j['etapa']];
}

// ---------- Identificar al medidor ----------

function identificar(array $datos, string $idPorDefecto, bool $continuo): array {
  $clave = $_SERVER['HTTP_X_DEVICE_KEY'] ?? '';
  if ($clave !== '') {
    if (!isset(CLAVES_DISPOSITIVOS[$clave])) responder(401, ['error' => 'Clave de dispositivo incorrecta']);
    [$id, $nombre] = CLAVES_DISPOSITIVOS[$clave];
    return dispositivo($id, $nombre, $continuo);
  }
  if (!ACEPTAR_SIN_CLAVE) responder(401, ['error' => 'Falta la cabecera x-device-key']);
  $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($datos['dispositivo'] ?? $idPorDefecto)) ?: $idPorDefecto;
  return dispositivo($id, $id, $continuo);
}

function exigir_pin(): void {
  $pin = $_SERVER['HTTP_X_PIN'] ?? '';
  if (!hash_equals(PIN_AJUSTES, $pin)) responder(403, ['error' => 'PIN incorrecto']);
}
