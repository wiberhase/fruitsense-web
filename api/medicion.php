<?php
// Recibe el firmware que funcionó (botón MEDIR, 3 sensores, cabecera x-device-key).
// POST JSON: {color_r, color_g, color_b, color_c, hue, etapa, etapa_maduracion, sensores:[{numero, r, g, b, c}]}
require_once __DIR__ . '/nucleo.php';
cabeceras_cors();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['error' => 'Usa POST']);

$crudo = file_get_contents('php://input');
$datos = leer_json();
$disp = identificar($datos, 'medidor-boton', false);
responder(201, ['ok' => true] + procesar_boton($disp, $datos, $crudo));
