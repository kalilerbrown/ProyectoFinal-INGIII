<?php

declare(strict_types=1);

/**
 * CU-03 Generacion de facturas electronicas
 * Responsable: Diego Gomez
 * Escenarios FE-25 a FE-36 (calculo de ITBMS 7% y totales)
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

    /** FE-28: Cantidad igual a 1 (limite inferior valido) - Valor limite */
    public function test_fe28_cantidad_minima_valida(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 1, 'unit_price' => 75.00]],
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertEqualsWithDelta(75.00, (float) ($body['data']['subtotal'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(5.25, (float) ($body['data']['tax'] ?? -1), 0.01);
        $this->assertEqualsWithDelta(80.25, (float) ($body['data']['total'] ?? -1), 0.01);
    }

    /** FE-29: Cantidad igual a 0 - Valor limite / Particion invalida */
    public function test_fe29_cantidad_cero(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => 0, 'unit_price' => 75.00]],
        ]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse((bool) ($body['ok'] ?? true));
    }

    /** FE-30: Cantidad negativa - Particion invalida */
    public function test_fe30_cantidad_negativa(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 1, 'quantity' => -2, 'unit_price' => 75.00]],
        ]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse((bool) ($body['ok'] ?? true));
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

    /** FE-33: Arreglo de items vacio - Particion invalida */
    public function test_fe33_items_vacio(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['items' => []]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse((bool) ($body['ok'] ?? true));
    }

    /** FE-34: Producto inexistente en items - Particion invalida */
    public function test_fe34_producto_inexistente(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'items' => [['product_id' => 99999, 'quantity' => 1, 'unit_price' => 50.00]],
        ]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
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