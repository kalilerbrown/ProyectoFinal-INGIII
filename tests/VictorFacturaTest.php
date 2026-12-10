<?php

declare(strict_types=1);

/**
 * CU-03 | Responsable: Victor Garcia | FE-13 a FE-24: items, cantidades y stock
 *
 * Caja negra: solo se envian peticiones HTTP y se revisa la respuesta y el stock que devuelve la API.
 * Cada prueba crea sus propios productos, asi que no dependen del orden ni de datos previos.
 * Usa la sesion compartida de ApiTestCase (no hace login propio).
 */
final class VictorFacturaTest extends ApiTestCase
{
    private static ?int $clienteId = null;
    /** @var int[] */
    private static array $productosCreados = [];

    public static function tearDownAfterClass(): void
    {
        // Limpieza opcional: borra los productos de prueba que no quedaron ligados a facturas.
        foreach (self::$productosCreados as $id) {
            self::request('DELETE', '/products', [
                'headers' => [self::CSRF_HEADER => self::$csrf],
                'query' => ['id' => $id],
            ]);
        }
        self::$productosCreados = [];

        parent::tearDownAfterClass();
    }

    /** FE-13: un ítem con stock suficiente (partición válida). */
    public function test_fe13_factura_con_un_item_y_stock_suficiente(): void
    {
        $p = $this->crearProducto(10);

        $res = $this->crearFactura([$this->item($p, 2)]);

        $this->assertSame(201, $res['status']);
        $this->assertTrue($res['json']['ok']);
        $items = $res['json']['data']['items'];
        $this->assertCount(1, $items);
        $this->assertSame(2, (int) $items[0]['quantity']);
        $this->assertSame(8, $this->stockDe((int) $p['id']), 'El stock debe bajar de 10 a 8.');

        $consulta = $this->llamar('GET', '/invoice', ['id' => $res['json']['data']['id']]);
        $this->assertSame(200, $consulta['status']);
        $this->assertCount(1, $consulta['json']['data']['items']);
    }

    /** FE-14: tres ítems distintos en la misma factura (combinación). */
    public function test_fe14_factura_con_tres_items_distintos(): void
    {
        $a = $this->crearProducto(10);
        $b = $this->crearProducto(20);
        $c = $this->crearProducto(30);

        $res = $this->crearFactura([$this->item($a, 1), $this->item($b, 2), $this->item($c, 3)]);

        $this->assertSame(201, $res['status']);
        $this->assertCount(3, $res['json']['data']['items']);
        $this->assertSame(9, $this->stockDe((int) $a['id']));
        $this->assertSame(18, $this->stockDe((int) $b['id']));
        $this->assertSame(27, $this->stockDe((int) $c['id']));
        // 1x50 + 2x50 + 3x50 = 300.00; ITBMS 7% = 21.00; total = 321.00
        $this->assertEqualsWithDelta(300.00, (float) $res['json']['data']['subtotal'], 0.001);
        $this->assertEqualsWithDelta(21.00, (float) $res['json']['data']['tax'], 0.001);
        $this->assertEqualsWithDelta(321.00, (float) $res['json']['data']['total'], 0.001);
    }

    /** FE-15: cantidad igual al stock (límite superior válido). El stock queda en 0. */
    public function test_fe15_cantidad_igual_al_stock_disponible(): void
    {
        $p = $this->crearProducto(5);

        $res = $this->crearFactura([$this->item($p, 5)]);

        $this->assertSame(201, $res['status']);
        $this->assertSame(0, $this->stockDe((int) $p['id']));
    }

    /** FE-16: cantidad = stock + 1 (sobre el límite superior). Se rechaza y el stock no cambia. */
    public function test_fe16_cantidad_mayor_al_stock_en_uno(): void
    {
        $p = $this->crearProducto(5);

        $res = $this->crearFactura([$this->item($p, 6)]);

        $this->assertSame(422, $res['status']);
        $this->assertFalse($res['json']['ok']);
        $this->assertStringContainsString('Stock insuficiente', $res['json']['message']);
        $this->assertStringContainsString('Disponible: 5', $res['json']['message']);
        $this->assertStringContainsString('solicitado: 6', $res['json']['message']);
        $this->assertSame(5, $this->stockDe((int) $p['id']));
    }

    /** FE-17: cantidad = stock - 1 (bajo el límite superior). El stock queda en 1. */
    public function test_fe17_cantidad_menor_al_stock_en_uno(): void
    {
        $p = $this->crearProducto(5);

        $res = $this->crearFactura([$this->item($p, 4)]);

        $this->assertSame(201, $res['status']);
        $this->assertSame(1, $this->stockDe((int) $p['id']));
    }

    /** FE-18: cantidad mínima válida (1). */
    public function test_fe18_cantidad_minima_de_uno(): void
    {
        $p = $this->crearProducto(10);

        $res = $this->crearFactura([$this->item($p, 1)]);

        $this->assertSame(201, $res['status']);
        $this->assertSame(1, (int) $res['json']['data']['items'][0]['quantity']);
        $this->assertSame(9, $this->stockDe((int) $p['id']));
    }

    /** FE-19: cantidad 0 (bajo el límite inferior). */
    public function test_fe19_cantidad_cero_es_rechazada(): void
    {
        $p = $this->crearProducto(10);

        $res = $this->crearFactura([$this->item($p, 0)]);

        $this->assertSame(422, $res['status']);
        $this->assertFalse($res['json']['ok']);
        $this->assertStringContainsString('cantidad invalida', $res['json']['message']);
        $this->assertSame(10, $this->stockDe((int) $p['id']));
    }

    /** FE-20: cantidad negativa (-1). */
    public function test_fe20_cantidad_negativa_es_rechazada(): void
    {
        $p = $this->crearProducto(10);

        $res = $this->crearFactura([$this->item($p, -1)]);

        $this->assertSame(422, $res['status']);
        $this->assertFalse($res['json']['ok']);
        $this->assertStringContainsString('cantidad invalida', $res['json']['message']);
        $this->assertSame(10, $this->stockDe((int) $p['id']));
    }

    /**
     * FE-21: un ítem válido junto a un producto sin stock.
     * Se rechaza toda la factura y NO se descuenta el stock del ítem válido (transacción).
     */
    public function test_fe21_producto_sin_stock_no_descuenta_los_demas(): void
    {
        $conStock = $this->crearProducto(10);
        $sinStock = $this->crearProducto(0);

        $res = $this->crearFactura([$this->item($conStock, 2), $this->item($sinStock, 1)]);

        $this->assertSame(422, $res['status']);
        $this->assertFalse($res['json']['ok']);
        $this->assertStringContainsString('no tiene stock disponible', $res['json']['message']);
        $this->assertSame(10, $this->stockDe((int) $conStock['id']), 'El stock del ítem válido no debe cambiar.');
        $this->assertSame(0, $this->stockDe((int) $sinStock['id']));
    }

    /** FE-22: producto que no existe en el catálogo. */
    public function test_fe22_producto_inexistente(): void
    {
        $res = $this->crearFactura([$this->item(99999999, 1)]);

        $this->assertSame(422, $res['status']);
        $this->assertFalse($res['json']['ok']);
        $this->assertStringContainsString('ya no existe', $res['json']['message']);
    }

    /** FE-23: factura sin ítems. */
    public function test_fe23_factura_sin_items(): void
    {
        $res = $this->crearFactura([]);

        $this->assertSame(422, $res['status']);
        $this->assertFalse($res['json']['ok']);
        $this->assertStringContainsString('al menos un producto', $res['json']['message']);
    }

    /** FE-24: el mismo producto en dos líneas (3 + 3) supera el stock de 5 al sumarse. */
    public function test_fe24_mismo_producto_repetido_supera_el_stock(): void
    {
        $p = $this->crearProducto(5);

        $res = $this->crearFactura([$this->item($p, 3), $this->item($p, 3)]);

        $this->assertSame(422, $res['status']);
        $this->assertFalse($res['json']['ok']);
        $this->assertStringContainsString('Stock insuficiente', $res['json']['message']);
        $this->assertStringContainsString('solicitado: 6', $res['json']['message']);
        $this->assertSame(5, $this->stockDe((int) $p['id']));
    }

    /**
     * Peticion con la sesion compartida (cabecera CSRF incluida).
     * Devuelve ['status' => int, 'json' => array], el formato que usan las aserciones originales.
     */
    private function llamar(string $method, string $route, array $query = [], ?array $body = null): array
    {
        $options = ['headers' => [self::CSRF_HEADER => self::$csrf], 'query' => $query];
        if ($body !== null) {
            $options['json'] = $body;
        }

        [$status, $json] = self::request($method, $route, $options);

        return ['status' => $status, 'json' => $json];
    }

    /** Crea un producto de prueba por la API y devuelve sus datos (id, code, name, stock...). */
    private function crearProducto(int $stock, float $precio = 50.00, string $etiqueta = 'FE'): array
    {
        $codigo = strtoupper($etiqueta) . '-' . substr(uniqid('', true), -10) . random_int(10, 99);
        $res = $this->llamar('POST', '/products', [], [
            'code' => $codigo,
            'name' => 'Producto de prueba ' . $codigo,
            'description' => 'Creado por las pruebas automatizadas',
            'price' => $precio,
            'stock' => $stock,
        ]);
        $this->assertSame(201, $res['status'], 'No se pudo crear el producto de prueba: ' . json_encode($res['json']));

        $producto = $res['json']['data'];
        self::$productosCreados[] = (int) $producto['id'];

        return $producto;
    }

    /** Stock actual de un producto, leído desde GET /products. */
    private function stockDe(int $productoId): int
    {
        $res = $this->llamar('GET', '/products');
        foreach ($res['json']['data'] ?? [] as $producto) {
            if ((int) $producto['id'] === $productoId) {
                return (int) $producto['stock'];
            }
        }
        $this->fail("No se encontró el producto {$productoId} en GET /products.");
    }

    /** Cliente fijo de pruebas: se busca por correo y se crea la primera vez. */
    private function clienteId(): int
    {
        if (self::$clienteId !== null) {
            return self::$clienteId;
        }

        $correo = 'auto.pruebas@facturapro.test';
        $lista = $this->llamar('GET', '/clients');
        foreach ($lista['json']['data'] ?? [] as $cliente) {
            if ($cliente['email'] === $correo) {
                return self::$clienteId = (int) $cliente['id'];
            }
        }

        $res = $this->llamar('POST', '/clients', [], [
            'name' => 'Cliente de Pruebas Automatizadas',
            'ruc' => '8-999-9999',
            'dv' => '11',
            'tipo_receptor' => '01',
            'email' => $correo,
            'phone' => '+507 6000-0000',
            'address' => 'Ciudad de Panamá',
        ]);
        $this->assertSame(201, $res['status'], 'No se pudo crear el cliente de prueba.');

        return self::$clienteId = (int) $res['json']['data']['id'];
    }

    /** Arma una línea de factura para POST /invoices. */
    private function item(int|array $producto, int $cantidad, float $precio = 50.00): array
    {
        $id = is_array($producto) ? (int) $producto['id'] : $producto;

        return ['product_id' => $id, 'quantity' => $cantidad, 'unit_price' => $precio];
    }

    /** POST /invoices con el cliente de pruebas. */
    private function crearFactura(array $items): array
    {
        return $this->llamar('POST', '/invoices', [], [
            'client_id' => $this->clienteId(),
            'items' => $items,
        ]);
    }
}
