<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use PHPUnit\Framework\TestCase;

/**
 * Clase base de las pruebas de caja negra de FacturaPro.
 * Envia peticiones HTTP reales a la API (XAMPP) y no mira el codigo interno.
 *
 * Inicia sesion UNA sola vez por ejecucion de PHPUnit, porque el login tiene
 * rate limiting (5 intentos por correo cada 5 minutos).
 */
abstract class ApiTestCase extends TestCase
{
    protected const BASE_URL = 'http://localhost/Proyecto-ING2/public/api/index.php';
    protected const ADMIN_EMAIL = 'admin@facturapro.test';
    protected const ADMIN_PASSWORD = 'password';

    // Cabecera del token CSRF (confirmado en app/Core/Request.php: HTTP_X_CSRF_TOKEN).
    protected const CSRF_HEADER = 'X-CSRF-Token';

    protected static ?Client $http = null;
    protected static string $csrf = '';

    public static function setUpBeforeClass(): void
    {
        if (self::$http !== null) {
            return; // ya hay sesion iniciada en esta ejecucion
        }

        self::$http = new Client([
            'base_uri' => self::BASE_URL,
            'cookies' => new CookieJar(),
            'http_errors' => false,
            'timeout' => 60,
        ]);

        [$status, $body] = self::login(self::ADMIN_EMAIL, self::ADMIN_PASSWORD);

        if ($status !== 200 || empty($body['ok'])) {
            self::$http = null;
            throw new RuntimeException(
                "No se pudo iniciar sesion (HTTP $status). Si es 429, espere 5 minutos. "
                . 'Verifique que XAMPP (Apache y MySQL) este activo.'
            );
        }

        self::$csrf = (string) ($body['csrf_token'] ?? '');
    }

    /** POST /auth/login (el backend lee $_POST, por eso va como formulario). */
    protected static function login(string $email, string $password): array
    {
        $response = self::$http->post('', [
            'query' => ['route' => '/auth/login'],
            'form_params' => ['email' => $email, 'password' => $password],
        ]);

        return [$response->getStatusCode(), self::decode($response->getBody()->getContents())];
    }

    /** Peticion generica. Devuelve [codigoHttp, cuerpoJson]. */
    protected static function request(string $method, string $route, array $options = []): array
    {
        $options['query'] = array_merge(['route' => $route], $options['query'] ?? []);
        $response = self::$http->request($method, '', $options);

        return [$response->getStatusCode(), self::decode($response->getBody()->getContents())];
    }

    /** POST /invoices con JSON y token CSRF. */
    protected static function postInvoice(array $payload): array
    {
        return self::request('POST', '/invoices', [
            'headers' => [self::CSRF_HEADER => self::$csrf, 'Accept' => 'application/json'],
            'json' => $payload,
        ]);
    }

    private static function decode(string $raw): array
    {
        $data = json_decode($raw, true);

        return is_array($data) ? $data : ['_raw' => $raw];
    }
}