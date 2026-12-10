SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS proyecto_ing2
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE proyecto_ing2;

DROP TABLE IF EXISTS factura_items;
DROP TABLE IF EXISTS facturas;
DROP TABLE IF EXISTS configuracion;
DROP TABLE IF EXISTS productos;
DROP TABLE IF EXISTS clientes;
DROP TABLE IF EXISTS usuarios;

CREATE TABLE usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'facturador') NOT NULL DEFAULT 'facturador',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_usuarios_email (email)
);

CREATE TABLE configuracion (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE clientes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(160) NOT NULL,
    ruc VARCHAR(60) NOT NULL,
    dv VARCHAR(4) NULL,
    tipo_receptor ENUM('01','02','03','04') NOT NULL DEFAULT '01',
    email VARCHAR(160) NOT NULL,
    telefono VARCHAR(40) NOT NULL,
    direccion VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_clientes_email (email),
    INDEX idx_clientes_ruc (ruc)
);

CREATE TABLE productos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE,
    nombre VARCHAR(160) NOT NULL,
    descripcion VARCHAR(255) NOT NULL,
    precio DECIMAL(10,2) NOT NULL,
    stock INT UNSIGNED NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_productos_codigo (codigo),
    INDEX idx_productos_nombre (nombre)
);

CREATE TABLE facturas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    clientes_id INT UNSIGNED NOT NULL,
    numero_Fact VARCHAR(40) NOT NULL UNIQUE,
    issue_date DATE NOT NULL,
    tipo_documento VARCHAR(2) NOT NULL DEFAULT '01',
    tipo_emision VARCHAR(2) NOT NULL DEFAULT '01',
    billing_point VARCHAR(3) NOT NULL DEFAULT '001',
    branch_code VARCHAR(4) NOT NULL DEFAULT '001',
    security_code VARCHAR(9) NULL,
    nota TEXT NULL,
    i_tipo_op VARCHAR(2) NOT NULL DEFAULT '01',
    condicion_pago VARCHAR(2) NOT NULL DEFAULT '01',
    metodo_pago ENUM('efectivo','cheque','transferencia','tarjeta') NOT NULL DEFAULT 'efectivo',
    moneda VARCHAR(3) NOT NULL DEFAULT 'PAB',
    descuento_global DECIMAL(5,2) NOT NULL DEFAULT 0,
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
    descuento DECIMAL(10,2) NOT NULL DEFAULT 0,
    itbms DECIMAL(10,2) NOT NULL DEFAULT 0,
    total DECIMAL(10,2) NOT NULL DEFAULT 0,
    status ENUM('borrador', 'emitido', 'cancelado') NOT NULL DEFAULT 'borrador',
    cufe VARCHAR(64) NULL,
    xml_path VARCHAR(255) NULL,
    qr_path VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_facturas_clientes
        FOREIGN KEY (clientes_id) REFERENCES clientes(id)
        ON UPDATE CASCADE,
    INDEX idx_facturas_status (status),
    INDEX idx_facturas_issue_date (issue_date),
    INDEX idx_facturas_clientes_id (clientes_id)
);

CREATE TABLE factura_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    factura_id INT UNSIGNED NOT NULL,
    producto_id INT UNSIGNED NOT NULL,
    cantidad INT UNSIGNED NOT NULL DEFAULT 1,
    precio_unitario DECIMAL(10,2) NOT NULL,
    descuento_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
    line_total DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_factura_items_facturas
        FOREIGN KEY (factura_id) REFERENCES facturas(id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_factura_items_productos
        FOREIGN KEY (producto_id) REFERENCES productos(id)
        ON UPDATE CASCADE,
    INDEX idx_factura_items_factura_id (factura_id),
    INDEX idx_factura_items_producto_id (producto_id)
);

INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES
('Abimael Delgado', 'admin@facturapro.test', '$2y$10$H.rFS76ik.WQAwMOz96/lupLXe10lj3/WtWU.2I1BrkLA5E6OrtrS', 'admin'),
('María Gómez', 'facturacion@facturapro.test', '$2y$10$H.rFS76ik.WQAwMOz96/lupLXe10lj3/WtWU.2I1BrkLA5E6OrtrS', 'facturador');

INSERT INTO clientes (nombre, ruc, email, telefono, direccion) VALUES
('Tech Solutions Corp S.A.', 'R.U.C. 8-765-4321 DV 99', 'contabilidad@techsolutions.test', '+507 6000-1100', 'Costa del Este, Ciudad de Panamá'),
('Grupo Comercial Istmo', 'R.U.C. 1556762-1-543210 DV 21', 'compras@istmo.test', '+507 6000-2200', 'Vía España, Ciudad de Panamá'),
('Servicios Médicos Pacific', 'R.U.C. 3-111-222 DV 45', 'admin@pacific.test', '+507 6000-3300', 'San Francisco, Ciudad de Panamá');

INSERT INTO productos (codigo, nombre, descripcion, precio, stock) VALUES
('SRV-001', 'Consultoría IT Avanzada', 'Horas de servicio técnico y arquitectura', 75.00, 120),
('LIC-992', 'Licencia Software Empresarial', 'Suscripción Anual', 1200.00, 18),
('SUP-120', 'Soporte Remoto Mensual', 'Bolsa de soporte y mantenimiento preventivo', 350.00, 42),
('IMP-040', 'Implementación de Sistema', 'Configuración, capacitación y puesta en marcha', 950.00, 9);

INSERT INTO facturas (
    clientes_id,
    numero_Fact,
    issue_date,
    nota,
    subtotal,
    itbms,
    total,
    status
) VALUES (
    1,
    'FE-2026-00001',
    CURDATE(),
    'Pago a 30 días, incluye soporte básico.',
    2100.00,
    147.00,
    2247.00,
    'emitido'
);

INSERT INTO factura_items (
    factura_id,
    producto_id,
    cantidad,
    precio_unitario,
    line_total
) VALUES
(1, 1, 12, 75.00, 900.00),
(1, 2, 1, 1200.00, 1200.00);

INSERT INTO configuracion (setting_key, setting_value) VALUES
('company_name', 'FacturaPro'),
('company_ruc', 'R.U.C. 8-888-888 DV 12'),
('company_tipo_ruc', '2'),
('company_dv', '12'),
('company_branch_code', '0001'),
('company_billing_point', '001'),
('company_provincia', '1'),
('company_distrito', '1'),
('company_corregimiento', '1'),
('company_cert_path', ''),
('company_cert_pass', ''),
('invoice_prefix', 'FE'),
('default_tax', '7'),
('invoice_terms', 'Las facturas vencidas luego de 30 dias incurriran en un recargo del 2% mensual. Gracias por su preferencia.'),
('show_tax_breakdown', '1');
