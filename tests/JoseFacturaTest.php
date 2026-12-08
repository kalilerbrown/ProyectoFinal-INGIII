<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use PHPUnit\Framework\Attributes\Group;

/**
 * CU-03 Generacion de facturas electronicas
 * Responsable: Jose Cruz
 * Escenarios FE-37 a FE-48 (numeracion, correo, permisos y seguridad)
 */
final class JoseFacturaTest extends ApiTestCase
{
    private const FACTURADOR_EMAIL = 'facturacion@facturapro.test';
    private const FACTURADOR_PASSWORD = 'password';

    /** Payload valido base (misma idea que el de Kaliler). */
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

    /**
     * Cliente HTTP APARTE (su propio CookieJar) para pruebas de sesion y permisos.
     * Nunca usar self::login() con otro usuario: cambiaria la sesion compartida
     * de todas las pruebas siguientes y self::$csrf quedaria desfasado.
     */
    private function nuevoCliente(): Client
    {
        return new Client([
            'base_uri' => self::BASE_URL,
            'cookies' => new CookieJar(),
            'http_errors' => false,
            'timeout' => 60,
        ]);
    }

    /** Peticion con un cliente aparte. Devuelve [codigoHttp, cuerpoJson]. */
    private function enviar(Client $client, string $method, string $route, array $options = []): array
    {
        $response = $client->request($method, '', ['query' => ['route' => $route]] + $options);
        $data = json_decode($response->getBody()->getContents(), true);

        return [$response->getStatusCode(), is_array($data) ? $data : []];
    }

    /** Correlativo de un numero FE-AAAA-NNNNN (los ultimos 5 digitos). */
    private function correlativo(string $numero): int
    {
        return (int) substr($numero, -5);
    }

    /** FE-37: Factura valida recibe numero con formato FE-AAAA-NNNNN del año actual - Particion valida */
    public function test_fe37_numero_con_formato_y_anio_actual(): void
    {
        [$status, $body] = self::postInvoice($this->payload());

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertMatchesRegularExpression('/^FE-\d{4}-\d{5}$/', $body['data']['invoice_number']);
        $this->assertStringStartsWith('FE-' . date('Y') . '-', $body['data']['invoice_number']);
    }

    /** FE-38: Dos facturas seguidas tienen correlativos consecutivos - Particion valida */
    public function test_fe38_correlativo_consecutivo(): void
    {
        [$status1, $body1] = self::postInvoice($this->payload());
        [$status2, $body2] = self::postInvoice($this->payload());

        $this->assertSame(201, $status1, json_encode($body1, JSON_UNESCAPED_UNICODE));
        $this->assertSame(201, $status2, json_encode($body2, JSON_UNESCAPED_UNICODE));
        $this->assertSame(
            $this->correlativo($body1['data']['invoice_number']) + 1,
            $this->correlativo($body2['data']['invoice_number'])
        );
    }

    /** FE-39: El numero anunciado por /invoices/next-number es el que se asigna - Particion valida */
    public function test_fe39_numero_anunciado_igual_al_asignado(): void
    {
        [$statusNext, $next] = self::request('GET', '/invoices/next-number');
        [$status, $body] = self::postInvoice($this->payload());

        $this->assertSame(200, $statusNext, json_encode($next, JSON_UNESCAPED_UNICODE));
        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame($next['data'], $body['data']['invoice_number']);
    }

    /** FE-40: Factura valida sin SMTP configurado se guarda e informa que no se envio el correo - Particion valida */
    public function test_fe40_correo_no_enviado_sin_smtp(): void
    {
        [$status, $body] = self::postInvoice($this->payload());

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertFalse($body['email_sent']);
        $this->assertStringContainsString('No se pudo enviar el correo', $body['message']);
    }

    /** FE-41: Factura valida devuelve CUFE, XML y QR generados - Particion valida */
    public function test_fe41_devuelve_cufe_xml_y_qr(): void
    {
        [$status, $body] = self::postInvoice($this->payload());

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty($body['cufe']);
        $this->assertNotEmpty($body['xml_path']);
        $this->assertNotEmpty($body['qr_path']);
    }

    /** FE-42: Crear factura sin sesion iniciada - Particion invalida */
    public function test_fe42_sin_sesion(): void
    {
        [$status, $body] = $this->enviar($this->nuevoCliente(), 'POST', '/invoices', ['json' => $this->payload()]);

        $this->assertSame(401, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Sesion no valida. Inicie sesion.', $body['message']);
    }

    /** FE-43: Crear factura sin la cabecera X-CSRF-Token - Particion invalida */
    public function test_fe43_sin_token_csrf(): void
    {
        [$status, $body] = self::request('POST', '/invoices', ['json' => $this->payload()]);

        $this->assertSame(403, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Token CSRF invalido.', $body['message']);
    }

    /** FE-44: Token CSRF real con el ultimo caracter cambiado - Valor limite */
    public function test_fe44_token_csrf_alterado(): void
    {
        $ultimo = substr(self::$csrf, -1) === '0' ? '1' : '0';
        $alterado = substr(self::$csrf, 0, -1) . $ultimo;

        [$status, $body] = self::request('POST', '/invoices', [
            'headers' => [self::CSRF_HEADER => $alterado],
            'json' => $this->payload(),
        ]);

        $this->assertSame(403, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Token CSRF invalido.', $body['message']);
    }

    /** FE-45: Observaciones con HTML y SQL se guardan como texto literal - Particion invalida */
    public function test_fe45_observaciones_con_html_y_sql(): void
    {
        $texto = "<script>alert(1)</script> ' OR '1'='1";

        [$status, $body] = self::postInvoice($this->payload(['observaciones' => $texto]));

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame($texto, $body['data']['notes']);
    }

    /** FE-46: Usuario con rol facturador puede crear facturas - Tabla de decision (rol) */
    public function test_fe46_facturador_crea_factura(): void
    {
        $client = $this->nuevoCliente();
        [$loginStatus, $login] = $this->enviar($client, 'POST', '/auth/login', [
            'form_params' => ['email' => self::FACTURADOR_EMAIL, 'password' => self::FACTURADOR_PASSWORD],
        ]);
        $this->assertSame(200, $loginStatus, json_encode($login, JSON_UNESCAPED_UNICODE));

        [$status, $body] = $this->enviar($client, 'POST', '/invoices', [
            'headers' => [self::CSRF_HEADER => $login['csrf_token']],
            'json' => $this->payload([
                'client_id' => 2,
                'items' => [['product_id' => 3, 'quantity' => 1, 'unit_price' => 350.00]],
            ]),
        ]);

        $this->assertSame(201, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
    }

    /** FE-47: Token de una sesion ya cerrada no permite crear facturas - Tabla de decision (sesion) */
    public function test_fe47_sesion_cerrada(): void
    {
        $client = $this->nuevoCliente();
        [$loginStatus, $login] = $this->enviar($client, 'POST', '/auth/login', [
            'form_params' => ['email' => self::FACTURADOR_EMAIL, 'password' => self::FACTURADOR_PASSWORD],
        ]);
        $this->assertSame(200, $loginStatus, json_encode($login, JSON_UNESCAPED_UNICODE));

        $this->enviar($client, 'POST', '/auth/logout');

        [$status, $body] = $this->enviar($client, 'POST', '/invoices', [
            'headers' => [self::CSRF_HEADER => $login['csrf_token']],
            'json' => $this->payload(),
        ]);

        $this->assertSame(401, $status, json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->assertSame('Sesion no valida. Inicie sesion.', $body['message']);
    }

    /**
     * FE-48: Factura con fecha del año anterior y luego una normal reciben numeros distintos - Valor limite (frontera de año)
     *
     * DESTRUCTIVA. Hoy falla por el defecto B-06: el numero se calcula como
     * COUNT(facturas del año actual) + 1, pero la factura fechada 2025-12-31 no
     * entra en ese conteo, asi que la siguiente factura recibe el mismo numero
     * (422 "Ya existe una factura con ese numero."). Mientras B-06 no este
     * corregido, la BD queda sin poder facturar: toda factura nueva choca con
     * ese numero. Por eso se excluye con --exclude-group destructiva y se corre
     * sola, con database/schema.sql recien reimportado antes y despues.
     */
    #[Group('destructiva')]
    public function test_fe48_frontera_de_anio(): void
    {
        [$status1, $body1] = self::postInvoice($this->payload(['issue_date' => '2025-12-31']));
        [$status2, $body2] = self::postInvoice($this->payload());

        $this->assertSame(201, $status1, json_encode($body1, JSON_UNESCAPED_UNICODE));
        $this->assertSame(201, $status2, json_encode($body2, JSON_UNESCAPED_UNICODE));
        $this->assertNotSame($body1['data']['invoice_number'], $body2['data']['invoice_number']);
    }
}
