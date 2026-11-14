<?php
// Lo que consultan la página y la app: equipos, última lectura, jitomates y resumen.
// GET ?dispositivo=ID (opcional) &limite=50 &desde=AAAA-MM-DD (opcional)
require_once __DIR__ . '/nucleo.php';
cabeceras_cors();

$pdo = bd();
$disp = $_GET['dispositivo'] ?? '';
$limite = max(1, min(500, (int) ($_GET['limite'] ?? 50)));
$desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : null;

$equipos = $pdo->query('SELECT id, nombre, ultima_conexion, base_restantes, base_n,
                        TIMESTAMPDIFF(SECOND, ultima_conexion, NOW()) AS hace_seg FROM dispositivos ORDER BY nombre')->fetchAll();
foreach ($equipos as &$e) {
  $e['en_linea'] = $e['hace_seg'] !== null && (int) $e['hace_seg'] <= 30;
  $e['calibrando'] = (int) $e['base_restantes'] > 0;
  unset($e['base_restantes'], $e['base_n']);
}
unset($e);

$aj = ajustes();
$porJitomate = (int) $aj['lados_por_jitomate'];
$filtro = 'WHERE 1';
$params = [];
if ($disp !== '') { $filtro .= ' AND j.dispositivo = ?'; $params[] = $disp; }
if ($desde) { $filtro .= ' AND j.medido_en >= ?'; $params[] = $desde; }

// "En curso" = abierto, le faltan lados y el último lado fue hace poco
$enCurso = 'j.abierto = 1 AND j.n_lados < ' . $porJitomate . ' AND TIMESTAMPDIFF(SECOND, j.ultimo_lado, NOW()) <= ' . (int) $aj['max_entre_lados_s'];
$st = $pdo->prepare("SELECT j.id, j.dispositivo, j.origen, j.medido_en, j.n_lados, ROUND(j.ratio, 3) ratio, ROUND(j.hue, 1) hue,
                     j.etapa, j.etapa_min, j.etapa_max, j.desigual, ($enCurso) AS en_curso
                     FROM jitomates j $filtro ORDER BY j.medido_en DESC, j.id DESC LIMIT $limite");
$st->execute($params);
$jitomates = $st->fetchAll();

// Lados de cada jitomate
if ($jitomates) {
  $ids = implode(',', array_map('intval', array_column($jitomates, 'id')));
  $lados = [];
  foreach ($pdo->query("SELECT jitomate_id, medido_en, n_lecturas, ROUND(ratio, 3) ratio, ROUND(hue, 1) hue, etapa
                        FROM lados WHERE valido = 1 AND jitomate_id IN ($ids) ORDER BY up_inicio, id") as $l) {
    $lados[$l['jitomate_id']][] = $l;
  }
  foreach ($jitomates as &$j) {
    $j['lados'] = $lados[$j['id']] ?? [];
    $j['en_curso'] = (bool) $j['en_curso'];
    $j['desigual'] = (bool) $j['desigual'];
  }
  unset($j);
}

// El resumen cuenta solo jitomates terminados (no el que se está midiendo)
$st = $pdo->prepare("SELECT j.etapa, COUNT(*) n FROM jitomates j $filtro AND NOT ($enCurso) GROUP BY j.etapa");
$st->execute($params);
$resumen = array_fill_keys(ETAPAS, 0);
foreach ($st->fetchAll() as $f) if (isset($resumen[$f['etapa']])) $resumen[$f['etapa']] = (int) $f['n'];

$ultima = null;
$q = 'SELECT l.dispositivo, l.recibido_en, l.tipo, l.origen, d.etapa, ROUND(l.ratio, 3) ratio, ROUND(l.hue, 1) hue, ROUND(l.c_prom) c_prom, l.sensores_ok
      FROM lecturas l LEFT JOIN lados d ON d.id = l.lado_id' . ($disp !== '' ? ' WHERE l.dispositivo = ?' : '') . ' ORDER BY l.id DESC LIMIT 1';
$st = $pdo->prepare($q);
$st->execute($disp !== '' ? [$disp] : []);
$ultima = $st->fetch() ?: null;

responder(200, [
  'hora_servidor' => date('Y-m-d H:i:s'),
  'equipos' => $equipos,
  'ultima_lectura' => $ultima,
  'resumen' => $resumen,
  'jitomates' => $jitomates,
  'lados_por_jitomate' => $porJitomate,
]);
