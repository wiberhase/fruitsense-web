<?php
// Recibe el firmware "medidor_maduracion.ino" (modo continuo, cada 5 s, sin botón).
// POST JSON: {dispositivo, uptime_ms, estado, ratio, sensores:[{id, ok, r, g, b, c}]}
require_once __DIR__ . '/nucleo.php';
cabeceras_cors();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['error' => 'Usa POST']);

$crudo = file_get_contents('php://input');
$datos = leer_json();
$continuo = isset($datos['uptime_ms']);
$disp = identificar($datos, 'medidor01', $continuo);

// Si el JSON trae la etapa del botón (firmware con MEDIR) se trata como medición por botón
$res = $continuo ? procesar_continuo($disp, $datos, $crudo) : procesar_boton($disp, $datos, $crudo);
responder(201, ['ok' => true] + $res);
