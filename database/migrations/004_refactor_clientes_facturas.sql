-- Migracion: Refactor de clientes y facturacion
-- Fecha: 2026-07-02
-- Cambios:
--   1. Clientes: eliminar provincia, distrito, corregimiento
--   2. Facturas: eliminar ambiente, i_nat_op; agregar metodo_pago, descuento_global, descuento
--   3. Factura_items: agregar descuento_pct

-- Clientes: eliminar columnas
ALTER TABLE clientes
    DROP COLUMN IF EXISTS provincia,
    DROP COLUMN IF EXISTS distrito,
    DROP COLUMN IF EXISTS corregimiento;

-- Facturas: eliminar ambiente y i_nat_op
ALTER TABLE facturas
    DROP COLUMN IF EXISTS ambiente,
    DROP COLUMN IF EXISTS i_nat_op;

-- Facturas: agregar nuevos campos
ALTER TABLE facturas
    ADD COLUMN metodo_pago ENUM('efectivo','cheque','transferencia','tarjeta') NOT NULL DEFAULT 'efectivo' AFTER condicion_pago,
    ADD COLUMN descuento_global DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER moneda,
    ADD COLUMN descuento DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER subtotal;

-- Factura_items: agregar descuento_pct
ALTER TABLE factura_items
    ADD COLUMN descuento_pct DECIMAL(5,2) NOT NULL DEFAULT 0 AFTER precio_unitario;
