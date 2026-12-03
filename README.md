# FruitSense · Web (PWA + API)

Medidor de maduración de jitomate. Un **ESP32 con sensor de color** mide el tono del jitomate y envía las lecturas a esta **API en PHP con MySQL**. La **aplicación web instalable (PWA)** muestra las mediciones, guarda el historial, permite calibrar el sensor y clasifica cada jitomate por etapa de maduración según su tono.

> La app Android que usa esta misma interfaz está en [fruitsense-app](https://github.com/wiberhase/fruitsense-app).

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
