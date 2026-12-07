<?php

declare(strict_types=1);

/**
 * CU-03 Generacion de facturas electronicas
 * Responsable: Kaliler Brown
 * Escenarios FE-01 a FE-12 (cliente y datos de cabecera de la factura)
 */
final class KalilerFacturaTest extends ApiTestCase
{
    /** Payload valido base; permite cambiar o quitar campos por escenario. */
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

    /** FE-01: Crear factura valida (flujo principal) - Particion valida */
    public function test_fe01_crear_factura_valida(): void
    {
        [$status, $body] = self::postInvoice($this->payload());

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertTrue($body['ok']);
        $this->assertNotEmpty($body['data']);
        $this->assertNotEmpty($body['cufe']);
    }

    /** FE-02: client_id ausente - Particion invalida */
    public function test_fe02_client_id_ausente(): void
    {
        [$status, $body] = self::postInvoice($this->payload([], ['client_id']));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($body['ok']);
        $this->assertSame('Seleccione un cliente valido.', $body['message']);
    }

    /** FE-03: client_id = 0 - Valor limite */
    public function test_fe03_client_id_cero(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['client_id' => 0]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Seleccione un cliente valido.', $body['message']);
    }

    /** FE-04: client_id = -1 - Valor limite */
    public function test_fe04_client_id_negativo(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['client_id' => -1]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Seleccione un cliente valido.', $body['message']);
    }

    /** FE-05: client_id inexistente - Particion invalida */
    public function test_fe05_client_id_inexistente(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['client_id' => 99999]));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($body['ok']);
        $this->assertStringContainsString('cliente seleccionado no es valido', $body['message']);
    }

    /** FE-06: issue_date valida (YYYY-MM-DD) - Particion valida */
    public function test_fe06_fecha_valida(): void
    {
        $hoy = date('Y-m-d');
        [$status, $body] = self::postInvoice($this->payload(['issue_date' => $hoy]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertTrue($body['ok']);
        if (isset($body['data']['issue_date'])) {
            $this->assertSame($hoy, $body['data']['issue_date']);
        }
    }

    /** FE-07: issue_date con formato invalido (DD/MM/YYYY) - Particion invalida */
    public function test_fe07_fecha_formato_invalido(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['issue_date' => '06/12/2026']));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Formato de fecha invalido (use YYYY-MM-DD).', $body['message']);
    }

    /** FE-08: issue_date inexistente (mes 13) - Valor limite */
    public function test_fe08_fecha_inexistente(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['issue_date' => '2026-13-45']));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($body['ok']);
        $this->assertNotEmpty($body['message']);
    }

    /** FE-09: status invalido - Particion invalida */
    public function test_fe09_status_invalido(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['status' => 'pagado']));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($body['ok']);
    }

    /** FE-10: tipo_emision invalido (validos 01 a 04) - Valor limite */
    public function test_fe10_tipo_emision_invalido(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['tipo_emision' => '05']));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Tipo de emision invalido. Use 01, 02, 03 o 04.', $body['message']);
    }

    /** FE-11: condicion_pago invalida (validas 01 y 02) - Valor limite */
    public function test_fe11_condicion_pago_invalida(): void
    {
        [$status, $body] = self::postInvoice($this->payload(['condicion_pago' => '03']));

        $this->assertSame(422, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Condicion de pago invalida. Use 01 (Contado) o 02 (Credito).', $body['message']);
    }

    /** FE-12: Combinacion valida: credito + tarjeta + emision 02 - Combinacion */
    public function test_fe12_combinacion_valida(): void
    {
        [$status, $body] = self::postInvoice($this->payload([
            'condicion_pago' => '02',
            'metodo_pago' => 'tarjeta',
            'tipo_emision' => '02',
        ]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertTrue($body['ok']);
    }
}