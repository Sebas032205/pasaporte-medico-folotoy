-- ============================================================================
-- SISTEMA DE EXPEDIENTE MÉDICO DE EMERGENCIA (FOLOTOY AI PASSPORT)
-- Ruta: C:\xampp\htdocs\expediente\sql\base_datos.sql
-- ============================================================================

CREATE DATABASE IF NOT EXISTS expediente_medico
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE expediente_medico;

-- 1. Tabla de usuarios del sistema (Médico y Recepcionista)
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('medico', 'recepcionista') NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Tabla de dispositivos FoloToy autorizados para sincronizar por Wi-Fi
CREATE TABLE dispositivos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_uid VARCHAR(50) NOT NULL UNIQUE,
    nombre_alias VARCHAR(80) NOT NULL,
    api_token VARCHAR(64) NOT NULL UNIQUE,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    ultima_sincronizacion DATETIME NULL
) ENGINE=InnoDB;

-- 3. Tabla de pacientes y ficha médica de emergencia
CREATE TABLE pacientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nfc_uid VARCHAR(64) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    foto_ruta VARCHAR(255) NULL,
    edad TINYINT UNSIGNED NOT NULL,
    sexo ENUM('M', 'F', 'Otro') NOT NULL,
    tipo_sangre VARCHAR(5) NOT NULL,
    alergias TEXT NULL,
    enfermedades TEXT NULL,
    medicacion_actual TEXT NULL,
    contacto_nombre VARCHAR(100) NOT NULL,
    contacto_parentesco VARCHAR(50) NOT NULL,
    contacto_telefono VARCHAR(25) NOT NULL,
    seguro_notas TEXT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_paciente_nombre (nombre)
) ENGINE=InnoDB;

-- 4. Tabla de consultas e historial médico (permite varias el mismo día)
CREATE TABLE consultas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT NOT NULL,
    medico_id INT NULL,
    folio_sync VARCHAR(80) NULL UNIQUE,
    origen ENUM('web', 'folotoy_offline') NOT NULL DEFAULT 'web',
    fecha_consulta DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    motivo TEXT NOT NULL,
    diagnostico TEXT NOT NULL,
    tratamiento_notas TEXT NULL,
    INDEX idx_consulta_paciente_fecha (paciente_id, fecha_consulta),
    CONSTRAINT fk_consulta_paciente
        FOREIGN KEY (paciente_id) REFERENCES pacientes(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_consulta_medico
        FOREIGN KEY (medico_id) REFERENCES usuarios(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- 5. Tabla de estudios clínicos (archivos PDF e imágenes)
CREATE TABLE estudios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    paciente_id INT NOT NULL,
    consulta_id INT NULL,
    titulo VARCHAR(120) NOT NULL,
    archivo_ruta VARCHAR(255) NOT NULL,
    tipo_mime VARCHAR(50) NOT NULL,
    tamano_bytes INT UNSIGNED NOT NULL,
    subido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_estudio_paciente (paciente_id),
    CONSTRAINT fk_estudio_paciente
        FOREIGN KEY (paciente_id) REFERENCES pacientes(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_estudio_consulta
        FOREIGN KEY (consulta_id) REFERENCES consultas(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================================
-- DATOS INICIALES DE PRUEBA (Usuarios y 1 Dispositivo FoloToy)
-- La contraseña para ambos usuarios de prueba es: password
-- ============================================================================

INSERT INTO usuarios (nombre, usuario, password_hash, rol) VALUES
('Dr. Alejandro Vega', 'medico1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'medico'),
('Laura Sánchez', 'recepcion1', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'recepcionista');

INSERT INTO dispositivos (device_uid, nombre_alias, api_token, activo) VALUES
('FT-PASSPORT-01', 'FoloToy Demo Principal', 'tok_demo_9f8e7d6c5b4a3210fedcba9876543210', 1);



USE expediente_medico;

ALTER TABLE consultas
  ADD COLUMN presion_sistolica SMALLINT UNSIGNED NULL AFTER tratamiento_notas,
  ADD COLUMN presion_diastolica SMALLINT UNSIGNED NULL AFTER presion_sistolica,
  ADD COLUMN frecuencia_cardiaca SMALLINT UNSIGNED NULL AFTER presion_diastolica,
  ADD COLUMN frecuencia_respiratoria SMALLINT UNSIGNED NULL AFTER frecuencia_cardiaca,
  ADD COLUMN temperatura DECIMAL(4,1) NULL AFTER frecuencia_respiratoria,
  ADD COLUMN saturacion_oxigeno TINYINT UNSIGNED NULL AFTER temperatura,
  ADD COLUMN glucosa_mg SMALLINT UNSIGNED NULL AFTER saturacion_oxigeno,
  ADD COLUMN peso_kg DECIMAL(5,2) NULL AFTER glucosa_mg,
  ADD COLUMN talla_cm DECIMAL(5,1) NULL AFTER peso_kg;