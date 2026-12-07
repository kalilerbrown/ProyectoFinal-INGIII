-- Migracion: Agregar columnas CUFE, xml_path y qr_path a facturas
-- Fecha: 2026-06-20

ALTER TABLE facturas
    ADD COLUMN cufe VARCHAR(64) NULL AFTER status,
    ADD COLUMN xml_path VARCHAR(255) NULL AFTER cufe,
    ADD COLUMN qr_path VARCHAR(255) NULL AFTER xml_path;
