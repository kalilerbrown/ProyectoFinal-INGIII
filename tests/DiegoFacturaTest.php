<?php

declare(strict_types=1);

/**
 * CU-03 Generacion de facturas electronicas
 * Responsable: Diego Gomez
 * Escenarios FE-25 a FE-36 (ITBMS 7%, descuentos y totales)
 */
final class DiegoFacturaTest extends ApiTestCase
{
    private function payload(array $override = [], array $remove = []): array
    {
        $payload = array_merge([
            'client_id' => 1,
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 75.00]],
        ], $override);

        foreach ($remove as $field) {
            unset($payload[$field]);
        }

        return $payload;
    }

    /** FE-25: Un item gravado calcula 7% de ITBMS y total exacto - Particion valida */
    public function test_fe25_itbms_un_item_gravado(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 100.00]],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertTrue((bool) ($body['ok'] ?? false));
        $this->assertEqualsWithDelta(100.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(7.00, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(107.00, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-26: Multiples items acumulan subtotal, ITBMS del 7% y total - Particion valida */
    public function test_fe26_multiples_items_totales(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [
                ['product_id' => 1, 'quantity' => 2, 'unit_price' => 50.00],
                ['product_id' => 2, 'quantity' => 1, 'unit_price' => 25.00],
            ],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(125.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(8.75, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(133.75, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-27: Redondeo de decimales en ITBMS (7%) - Valor limite */
    public function test_fe27_redondeo_decimales_itbms(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 10.05]],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(10.05, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(round(10.05 * 0.07, 2), (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(round(10.05 * 1.07, 2), (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-28: Descuento por item del 10% - Particion valida */
    public function test_fe28_descuento_por_item(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 100.00, 'descuento_pct' => 10]],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(90.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(10.00, (float) ($body['data']['descuento'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(6.30, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(96.30, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-29: Descuento global del 10% - Particion valida */
    public function test_fe29_descuento_global(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 100.00]],
            'descuento_global' => 10,
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(100.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(10.00, (float) ($body['data']['descuento'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(6.30, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(96.30, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-30: Descuento por item y global combinados - Combinacion */
    public function test_fe30_descuento_item_y_global_combinados(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 2, 'unit_price' => 50.00, 'descuento_pct' => 10]],
            'descuento_global' => 10,
        ]));

        // 2x50 = 100; -10% item = 90; -10% global = 81; ITBMS 7% = 5.67; total = 86.67; descuento = 10 + 9 = 19
        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(90.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(19.00, (float) ($body['data']['descuento'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(5.67, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(86.67, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-31: Precio unitario igual a 0 - Valor limite */
    public function test_fe31_precio_unitario_cero(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 0]],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(0.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(0.00, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(0.00, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-32: Precio unitario negativo - Particion invalida */
    public function test_fe32_precio_unitario_negativo(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => -10.00]],
        ]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse((bool) ($body['ok'] ?? true));
    }

    /** FE-33: Descuento del 100% (limite maximo valido) - Valor limite */
    public function test_fe33_descuento_cien_por_ciento(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 100.00, 'descuento_pct' => 100]],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(0.00, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(0.00, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-34: Descuento mayor al 100% debe rechazarse - Valor limite (max+) */
    public function test_fe34_descuento_mayor_a_cien_rechazado(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 100.00, 'descuento_pct' => 150]],
        ]));

        $this->assertSame(422, $status, 'Se acepto un descuento del 150%: ' . json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse((bool) ($body['ok'] ?? true));
    }

    /** FE-35: Combinacion de cliente valido + condicion de pago + varios items con ITBMS 7% - Combinacion */
    public function test_fe35_combinacion_pago_e_items_itbms(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'client_id' => 1,
            'condicion_pago' => '01',
            'metodo_pago' => 'efectivo',
            'items' => [
                ['product_id' => 1, 'quantity' => 1, 'unit_price' => 75.00],
                ['product_id' => 2, 'quantity' => 2, 'unit_price' => 25.00],
            ],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(125.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(8.75, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(133.75, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-36: Coherencia entre factura creada y consulta posterior (GET) - Tabla de decision */
    public function test_fe36_coherencia_totales_en_consulta(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 2, 'unit_price' => 100.00]],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $invoiceId = $body['data']['id'] ?? null;
        $this->assertNotNull($invoiceId, json_encode($body, JSON_UNESCAPED_UNICODE));

        [$getStatus, $getBody] = self::request('GET', '/invoices', ['query' => ['id' => $invoiceId]]);
        $this->assertSame(200, $getStatus, json_encode($getBody, JSON_UNESCAPED_UNICODE));

        $this->assertEqualsWithDelta(200.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(14.00, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(214.00, (float) ($body['data']['total'] ?? -1), 0.01);
    }
}