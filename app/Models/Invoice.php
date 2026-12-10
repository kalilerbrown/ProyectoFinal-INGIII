<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\TaxStrategy;
use App\Core\Database;
use DomainException;
use PDO;
use Throwable;

final class Invoice
{
    public function __construct(private TaxStrategy $taxStrategy)
    {
    }

    public function list(): array
    {
        $stmt = Database::getInstance()->pdo()->query(
            'SELECT f.id, f.clientes_id AS client_id, f.numero_Fact AS invoice_number,
                    f.issue_date, f.nota AS notes, f.subtotal, f.descuento, f.itbms AS tax,
                    f.total, f.status, f.created_at,
                    f.cufe, f.xml_path, f.qr_path,
                    f.tipo_emision, f.billing_point, f.branch_code,
                    f.metodo_pago, f.descuento_global,
                    c.nombre AS client_name
             FROM facturas f
             INNER JOIN clientes c ON c.id = f.clientes_id
             ORDER BY f.created_at DESC'
        );

        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $pdo = Database::getInstance()->pdo();
        $stmt = $pdo->prepare(
            'SELECT f.id, f.clientes_id AS client_id, f.numero_Fact AS invoice_number,
                    f.issue_date, f.nota AS notes, f.subtotal, f.descuento, f.itbms AS tax,
                    f.total, f.status, f.created_at,
                    f.cufe, f.xml_path, f.qr_path,
                    f.tipo_emision, f.billing_point, f.branch_code, f.security_code,
                    f.metodo_pago, f.descuento_global,
                    c.nombre AS client_name, c.ruc, c.email, c.telefono AS phone, c.direccion AS address
             FROM facturas f
             INNER JOIN clientes c ON c.id = f.clientes_id
             WHERE f.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $invoice = $stmt->fetch();

        if (!$invoice) {
            return null;
        }

        $items = $pdo->prepare(
            'SELECT fi.id, fi.factura_id AS invoice_id, fi.producto_id AS product_id,
                    fi.cantidad AS quantity, fi.precio_unitario AS unit_price,
                    fi.descuento_pct, fi.line_total,
                    p.codigo AS code, p.nombre AS name, p.descripcion AS description
             FROM factura_items fi
             INNER JOIN productos p ON p.id = fi.producto_id
             WHERE fi.factura_id = :id'
        );
        $items->execute(['id' => $id]);
        $invoice['items'] = $items->fetchAll();

        return $invoice;
    }

    public function create(array $payload): array
    {
        $pdo = Database::getInstance()->pdo();
        $items = $payload['items'] ?? [];
        $descuentoGlobal = (float) ($payload['descuento_global'] ?? 0);
        $subtotalBruto = $this->subtotal($items);
        $descuentoItems = $this->descuentoItems($items);
        $subtotal = round($subtotalBruto - $descuentoItems, 2);
        $descuentoGlobalMonto = round($subtotal * ($descuentoGlobal / 100), 2);
        $subtotalNeto = round($subtotal - $descuentoGlobalMonto, 2);
        $tax = $this->taxStrategy->calculate($subtotalNeto);
        $total = round($subtotalNeto + $tax, 2);
        $descuentoTotal = round($descuentoItems + $descuentoGlobalMonto, 2);

        $pdo->beginTransaction();

        try {
            $this->assertAndDiscountStock($pdo, $items);

            $number = $this->nextNumber($pdo);
            $stmt = $pdo->prepare(
                'INSERT INTO facturas (clientes_id, numero_Fact, issue_date, nota, i_tipo_op, condicion_pago, metodo_pago, moneda, descuento_global, subtotal, descuento, itbms, total, status)
                 VALUES (:client_id, :invoice_number, :issue_date, :notes, :i_tipo_op, :condicion_pago, :metodo_pago, :moneda, :descuento_global, :subtotal, :descuento, :tax, :total, :status)'
            );
            $stmt->execute([
                'client_id' => (int) $payload['client_id'],
                'invoice_number' => $number,
                'issue_date' => $payload['issue_date'] ?? date('Y-m-d'),
                'notes' => trim((string) ($payload['observaciones'] ?? $payload['notes'] ?? '')),
                'i_tipo_op' => $payload['i_tipo_op'] ?? '01',
                'condicion_pago' => $payload['condicion_pago'] ?? '01',
                'metodo_pago' => $payload['metodo_pago'] ?? 'efectivo',
                'moneda' => $payload['moneda'] ?? 'PAB',
                'descuento_global' => $descuentoGlobal,
                'subtotal' => $subtotal,
                'descuento' => $descuentoTotal,
                'tax' => $tax,
                'total' => $total,
                'status' => $payload['status'] ?? 'borrador',
            ]);

            $invoiceId = (int) $pdo->lastInsertId();
            $itemStmt = $pdo->prepare(
                'INSERT INTO factura_items (factura_id, producto_id, cantidad, precio_unitario, descuento_pct, line_total)
                 VALUES (:invoice_id, :product_id, :quantity, :unit_price, :descuento_pct, :line_total)'
            );

            foreach ($items as $item) {
                $quantity = max(1, (int) $item['quantity']);
                $price = round((float) $item['unit_price'], 2);
                $descuentoPct = (float) ($item['descuento_pct'] ?? 0);
                $lineSubtotal = round($quantity * $price, 2);
                $lineDescuento = round($lineSubtotal * ($descuentoPct / 100), 2);
                $lineTotal = round($lineSubtotal - $lineDescuento, 2);

                $itemStmt->execute([
                    'invoice_id' => $invoiceId,
                    'product_id' => (int) $item['product_id'],
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'descuento_pct' => $descuentoPct,
                    'line_total' => $lineTotal,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }

        return $this->find($invoiceId);
    }

    private function assertAndDiscountStock(PDO $pdo, array $items): void
    {
        $required = [];
        foreach ($items as $item) {
            $productId = (int) $item['product_id'];
            $required[$productId] = ($required[$productId] ?? 0) + max(1, (int) $item['quantity']);
        }

        $stockStmt = $pdo->prepare('SELECT id, nombre AS name, stock FROM productos WHERE id = :id FOR UPDATE');
        $updateStmt = $pdo->prepare('UPDATE productos SET stock = stock - :quantity WHERE id = :id');

        foreach ($required as $productId => $quantity) {
            $stockStmt->execute(['id' => $productId]);
            $product = $stockStmt->fetch();

            if (!$product) {
                throw new DomainException('Uno de los productos seleccionados ya no existe.');
            }

            if ((int) $product['stock'] <= 0) {
                throw new DomainException("El producto {$product['name']} no tiene stock disponible.");
            }

            if ((int) $product['stock'] < $quantity) {
                throw new DomainException(
                    "Stock insuficiente para {$product['name']}. Disponible: {$product['stock']}, solicitado: {$quantity}."
                );
            }

            $updateStmt->execute([
                'id' => $productId,
                'quantity' => $quantity,
            ]);
        }
    }

    private function subtotal(array $items): float
    {
        $subtotal = 0;
        foreach ($items as $item) {
            $subtotal += max(1, (int) $item['quantity']) * (float) $item['unit_price'];
        }

        return round($subtotal, 2);
    }

    private function descuentoItems(array $items): float
    {
        $descuento = 0;
        foreach ($items as $item) {
            $lineSubtotal = max(1, (int) $item['quantity']) * (float) $item['unit_price'];
            $descuentoPct = (float) ($item['descuento_pct'] ?? 0);
            $descuento += round($lineSubtotal * ($descuentoPct / 100), 2);
        }

        return round($descuento, 2);
    }

    private function nextNumber(PDO $pdo): string
    {
        $year = date('Y');

        $prefixStmt = $pdo->query("SELECT setting_value FROM configuracion WHERE setting_key = 'invoice_prefix'");
        $prefix = $prefixStmt->fetchColumn() ?: 'FE';

        $base = sprintf('%s-%s-', $prefix, $year);
        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(CAST(SUBSTRING(numero_Fact, :pos) AS UNSIGNED)), 0) + 1
             FROM facturas WHERE numero_Fact LIKE :pattern'
        );
        $stmt->bindValue(':pos', strlen($base) + 1, PDO::PARAM_INT);
        $stmt->bindValue(':pattern', $base . '%');
        $stmt->execute();
        $next = (int) $stmt->fetchColumn();

        return sprintf('%s%05d', $base, $next);
    }
}
