-- Migracion: Agregar campos para cumplimiento F-Tecnica v1.00
-- Fecha: 2026-06-24

-- Nuevos campos en clientes
ALTER TABLE clientes
    ADD COLUMN dv VARCHAR(4) NULL AFTER ruc,
    ADD COLUMN tipo_receptor ENUM('01','02','03','04') NOT NULL DEFAULT '01' AFTER dv,
    ADD COLUMN provincia VARCHAR(10) NULL DEFAULT '1' AFTER direccion,
    ADD COLUMN distrito VARCHAR(10) NULL DEFAULT '1' AFTER provincia,
    ADD COLUMN corregimiento VARCHAR(10) NULL DEFAULT '1' AFTER distrito;

-- Nuevos campos en facturas
ALTER TABLE facturas
    ADD COLUMN tipo_documento VARCHAR(2) NOT NULL DEFAULT '01' AFTER issue_date,
    ADD COLUMN tipo_emision VARCHAR(2) NOT NULL DEFAULT '01' AFTER tipo_documento,
    ADD COLUMN ambiente VARCHAR(1) NOT NULL DEFAULT '1' AFTER tipo_emision,
    ADD COLUMN billing_point VARCHAR(3) NOT NULL DEFAULT '001' AFTER ambiente,
    ADD COLUMN branch_code VARCHAR(4) NOT NULL DEFAULT '001' AFTER billing_point,
    ADD COLUMN security_code VARCHAR(9) NULL AFTER branch_code;

-- Nuevas configuraciones
INSERT IGNORE INTO configuracion (setting_key, setting_value) VALUES
('company_tipo_ruc', '2'),
('company_dv', '12'),
('company_branch_code', '0001'),
('company_billing_point', '001'),
('company_provincia', '1'),
('company_distrito', '1'),
('company_corregimiento', '1'),
('company_cert_path', ''),
('company_cert_pass', '');
