<?php
// ================= Fruit Sense local · configuración =================
// Cambia estos valores si tu XAMPP usa otros.

const DB_HOST = '127.0.0.1';
const DB_NAME = 'fruitsense';
const DB_USER = 'root';
const DB_PASS = '';          // XAMPP trae root sin contraseña

// Claves de los medidores (cabecera x-device-key que manda el ESP32).
// clave => [id del dispositivo, nombre que se ve en la página]
const CLAVES_DISPOSITIVOS = [
  'CLAVE_DEL_DISPOSITIVO' => ['medidor-boton', 'Medidor (botón MEDIR)'],
];

// El firmware "medidor_maduracion.ino" NO manda clave: se identifica con
// el campo "dispositivo" del JSON. true = se acepta sin clave (red local).
const ACEPTAR_SIN_CLAVE = true;

// PIN para guardar ajustes y recalibrar desde la página o la app.
const PIN_AJUSTES = '1234';

date_default_timezone_set('America/Mexico_City');
