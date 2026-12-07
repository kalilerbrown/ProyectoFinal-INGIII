-- Migracion: Agregar campos de operacion y condicion de pago
-- Fecha: 2026-06-29

-- Nuevos campos en facturas
ALTER TABLE facturas
    ADD COLUMN i_nat_op VARCHAR(2) NOT NULL DEFAULT '01' AFTER nota,
    ADD COLUMN i_tipo_op VARCHAR(2) NOT NULL DEFAULT '01' AFTER i_nat_op,
    ADD COLUMN condicion_pago VARCHAR(2) NOT NULL DEFAULT '01' AFTER i_tipo_op,
    ADD COLUMN moneda VARCHAR(3) NOT NULL DEFAULT 'PAB' AFTER condicion_pago;
