-- Fruit Sense local · base de datos MySQL (XAMPP)
-- En phpMyAdmin: pestaña "Importar" → elegir este archivo → Continuar.

CREATE DATABASE IF NOT EXISTS fruitsense CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fruitsense;

-- Un registro por medidor (ESP32)
CREATE TABLE IF NOT EXISTS dispositivos (
  id               VARCHAR(40) PRIMARY KEY,
  nombre           VARCHAR(80) NOT NULL,
  ultima_conexion  DATETIME NULL,
  ultimo_uptime    BIGINT NULL,          -- ms desde que prendió (para detectar reinicios)
  arranque         INT NOT NULL DEFAULT 1, -- sube cada vez que el ESP32 se reinicia
  -- Referencia del entorno (cámara vacía con el LED blanco)
  base_ratio       DOUBLE NULL,
  base_c           DOUBLE NULL,
  base_n           INT NOT NULL DEFAULT 0,
  base_restantes   INT NOT NULL DEFAULT 3  -- lecturas que faltan para terminar la calibración de entorno
) ENGINE=InnoDB;

-- Cada envío del ESP32 tal cual llega
CREATE TABLE IF NOT EXISTS lecturas (
  id              BIGINT AUTO_INCREMENT PRIMARY KEY,
  dispositivo     VARCHAR(40) NOT NULL,
  recibido_en     DATETIME NOT NULL,
  uptime_ms       BIGINT NULL,
  arranque        INT NOT NULL,
  origen          ENUM('continuo','boton') NOT NULL,
  ratio           DOUBLE NULL,            -- R/G promedio de los sensores válidos
  hue             DOUBLE NULL,            -- tono (grados) del color promedio
  c_prom          DOUBLE NULL,            -- luz total promedio
  sensores_ok     TINYINT NOT NULL DEFAULT 0,
  etapa_firmware  VARCHAR(20) NULL,       -- lo que dijo el ESP32
  tipo            ENUM('entorno','vacio','jitomate') NOT NULL,
  lado_id         BIGINT NULL,
  crudo           TEXT NOT NULL,          -- JSON original (para revisar después)
  INDEX (dispositivo, arranque, uptime_ms),
  INDEX (lado_id),
  INDEX (recibido_en)
) ENGINE=InnoDB;

-- Un renglón por cada LADO medido de un jitomate (se miden 3 lados por jitomate)
CREATE TABLE IF NOT EXISTS lados (
  id           BIGINT AUTO_INCREMENT PRIMARY KEY,
  jitomate_id  BIGINT NULL,
  dispositivo  VARCHAR(40) NOT NULL,
  arranque     INT NOT NULL,
  origen       ENUM('continuo','boton') NOT NULL,
  up_inicio    BIGINT NULL,
  up_fin       BIGINT NULL,
  medido_en    DATETIME NOT NULL,
  n_lecturas   INT NOT NULL DEFAULT 0,
  n_usadas     INT NOT NULL DEFAULT 0,
  ratio        DOUBLE NULL,
  hue          DOUBLE NULL,
  c_prom       DOUBLE NULL,
  etapa        VARCHAR(20) NULL,
  valido       TINYINT NOT NULL DEFAULT 0,  -- 0 = muy pocas lecturas (no cuenta)
  INDEX (dispositivo, arranque, up_inicio),
  INDEX (jitomate_id),
  INDEX (medido_en)
) ENGINE=InnoDB;

-- Un renglón por jitomate: junta sus lados (lo que se muestra en la web y la app)
CREATE TABLE IF NOT EXISTS jitomates (
  id           BIGINT AUTO_INCREMENT PRIMARY KEY,
  dispositivo  VARCHAR(40) NOT NULL,
  origen       ENUM('continuo','boton') NOT NULL,
  medido_en    DATETIME NOT NULL,           -- hora del primer lado
  ultimo_lado  DATETIME NOT NULL,           -- hora del último lado (para saber si sigue abierto)
  arranque     INT NOT NULL,
  up_ultimo    BIGINT NULL,                 -- uptime del último lado (modo continuo)
  n_lados      INT NOT NULL DEFAULT 0,
  abierto      TINYINT NOT NULL DEFAULT 1,  -- 1 = todavía se le pueden sumar lados
  ratio        DOUBLE NULL,
  hue          DOUBLE NULL,                 -- tono promedio de los lados
  etapa        VARCHAR(20) NULL,            -- etapa del jitomate completo
  etapa_min    VARCHAR(20) NULL,            -- lado menos maduro
  etapa_max    VARCHAR(20) NULL,            -- lado más maduro
  desigual     TINYINT NOT NULL DEFAULT 0,  -- 1 = los lados difieren 2 etapas o más
  INDEX (dispositivo, abierto),
  INDEX (medido_en)
) ENGINE=InnoDB;

-- Ajustes que se cambian desde la página (sin reprogramar el ESP32)
CREATE TABLE IF NOT EXISTS ajustes (
  clave  VARCHAR(40) PRIMARY KEY,
  valor  VARCHAR(40) NOT NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO ajustes (clave, valor) VALUES
  ('umbral_cambio',    '0.15'),  -- 15 %: cuánto debe cambiar la lectura vs. el entorno para contar como jitomate
  ('intervalo_ms',     '5000'),  -- cada cuánto envía el ESP32 en modo continuo
  ('min_lecturas',     '2'),     -- lecturas mínimas para aceptar un jitomate (modo continuo)
  ('lecturas_entorno', '3'),     -- lecturas para la calibración de entorno al prender
  ('lados_por_jitomate', '3'),   -- lados que se miden a cada jitomate (girándolo)
  ('max_entre_lados_s', '60'),   -- si pasa más tiempo entre un lado y otro, empieza otro jitomate
  ('hue_verde',        '70'),
  ('hue_rompiente',    '50'),
  ('hue_cambiante',    '35'),
  ('hue_rosado',       '20'),
  ('hue_rojo_claro',   '10');
