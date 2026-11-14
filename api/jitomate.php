<?php
// POST {"dispositivo": "medidor01"}: da por terminado el jitomate que se está midiendo
// (por ejemplo si solo se midieron 2 lados). El siguiente lado empieza un jitomate nuevo.
require_once __DIR__ . '/nucleo.php';
cabeceras_cors();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') responder(405, ['error' => 'Usa POST']);
$datos = leer_json();
$st = bd()->prepare('UPDATE jitomates SET abierto = 0 WHERE abierto = 1' . (isset($datos['dispositivo']) ? ' AND dispositivo = ?' : ''));
$st->execute(isset($datos['dispositivo']) ? [(string) $datos['dispositivo']] : []);
responder(200, ['ok' => true, 'cerrados' => $st->rowCount()]);
