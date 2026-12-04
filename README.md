# <img src="docs/logo.webp" alt="" height="36"> FruitSense · Web (PWA + API)

![ESP32](https://img.shields.io/badge/ESP32-E7352C?style=flat&logo=espressif&logoColor=white) ![PHP](https://img.shields.io/badge/PHP-777BB4?style=flat&logo=php&logoColor=white) ![MySQL](https://img.shields.io/badge/MySQL-4479A1?style=flat&logo=mysql&logoColor=white) ![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=flat&logo=javascript&logoColor=black) ![PWA](https://img.shields.io/badge/PWA-5A0FC8?style=flat&logo=pwa&logoColor=white)


Medidor de maduración de jitomate. Un **ESP32 con sensor de color** mide el tono del jitomate y envía las lecturas a esta **API en PHP con MySQL**. La **aplicación web instalable (PWA)** muestra las mediciones, guarda el historial, permite calibrar el sensor y clasifica cada jitomate por etapa de maduración según su tono.

> La app Android que usa esta misma interfaz está en [fruitsense-app](https://github.com/wiberhase/fruitsense-app).

<p align="center">
  <img src="docs/fruitsense-prototipo.webp" alt="Prototipo de FruitSense: banda transportadora con jitomates, el sensor y el panel web en la laptop" width="600">
</p>
<p align="center"><sub>Prototipo funcionando: banda transportadora con el sensor y el panel web mostrando las mediciones en la laptop y en el celular.</sub></p>

## Arquitectura

```mermaid
flowchart LR
  S["ESP32 + sensor de color"] -->|"envía lecturas"| A["API en PHP"]
  A <--> D[("MySQL")]
  P["PWA web"] <-->|"consulta y calibra"| A
  M["App Android<br/>fruitsense-app"] <-->|"Wi-Fi local"| A
```

## Funciones

- **Ahora:** lectura actual del sensor.
- **Resumen:** estadísticas de las mediciones.
- **Jitomates medidos:** historial de cada jitomate y su etapa de maduración.
- **Medición:** registrar una nueva medición.
- **Ajustes:** calibración del sensor.

## Tecnologías

| Parte | Tecnología |
|---|---|
| Hardware | ESP32 + sensor de color |
| API | PHP (endpoints `lecturas`, `medicion`, `jitomate`, `ajustes`, `estado`) |
| Base de datos | MySQL |
| Interfaz | HTML, CSS, JavaScript, PWA (manifest + service worker) |

## Estructura

```
api/            Endpoints PHP de la API
index.html      Interfaz principal
app.js          Lógica de la interfaz
estilos.css     Estilos
manifest.json   Configuración de la PWA
sw.js           Service worker
instalar.php    Instalador de la base de datos
instalar.sql    Script SQL de las tablas
config.php      Configuración de conexión
```

## Cómo ejecutarlo

1. Copia el proyecto a un servidor con PHP y MySQL.
2. Configura la conexión a la base de datos en `config.php`.
3. Abre `instalar.php` en el navegador (o importa `instalar.sql`) para crear las tablas.
4. Configura el ESP32 para enviar sus lecturas a la API.
5. Abre `index.html` y, si quieres, instálala como app desde el navegador.

## Autor

**José Francisco Torres Blanquel** · Estudiante de Ingeniería en TI (UPVT) · [Portafolio](https://wiberhase.github.io) · [LinkedIn](https://www.linkedin.com/in/josefranciscotorresblanquel/)
