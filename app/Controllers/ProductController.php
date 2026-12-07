<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Models\Product;
use PDOException;

final class ProductController
{
    public function index(): void
    {
        Response::json(['ok' => true, 'data' => (new Product())->all(Request::query('q'))]);
    }

    public function store(): void
    {
        $payload = Request::json();
        $error = $this->validate($payload);

        if ($error) {
            Response::json(['ok' => false, 'message' => $error], 422);
            return;
        }

        try {
            Response::json([
                'ok' => true,
                'message' => 'Producto creado correctamente.',
                'data' => (new Product())->create($payload),
            ], 201);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                Response::json(['ok' => false, 'message' => 'Ya existe un producto con ese codigo.'], 409);
                return;
            }
            error_log("Error creando producto: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error al crear el producto.'], 500);
        }
    }

    public function update(): void
    {
        $id = (int) Request::query('id', 0);
        $payload = Request::json();

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de producto invalido.'], 422);
            return;
        }

        $error = $this->validate($payload);
        if ($error) {
            Response::json(['ok' => false, 'message' => $error], 422);
            return;
        }

        $product = (new Product())->update($id, $payload);
        if (!$product) {
            Response::json(['ok' => false, 'message' => 'Producto no encontrado.'], 404);
            return;
        }

        Response::json(['ok' => true, 'message' => 'Producto actualizado correctamente.', 'data' => $product]);
    }

    public function destroy(): void
    {
        $id = (int) Request::query('id', 0);

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de producto invalido.'], 422);
            return;
        }

        try {
            $deleted = (new Product())->delete($id);
        } catch (PDOException $e) {
            error_log("Error eliminando producto {$id}: " . $e->getMessage());
            Response::json([
                'ok' => false,
                'message' => 'No se puede eliminar el producto porque esta asociado a facturas.',
            ], 409);
            return;
        }

        if (!$deleted) {
            Response::json(['ok' => false, 'message' => 'Producto no encontrado.'], 404);
            return;
        }

        Response::json(['ok' => true, 'message' => 'Producto eliminado correctamente.']);
    }

    private function validate(array $payload): ?string
    {
        $code = trim((string) ($payload['code'] ?? ''));
        $name = trim((string) ($payload['name'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));
        $price = $payload['price'] ?? null;
        $stock = $payload['stock'] ?? null;

        $v = Validator::make();

        if ($v->required($code, 'Codigo')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($code, 50, 'Codigo')->fails()) {
            return $v->firstError();
        }

        if ($v->required($name, 'Nombre')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($name, 200, 'Nombre')->fails()) {
            return $v->firstError();
        }

        if ($v->required($description, 'Descripcion')->fails()) {
            return $v->firstError();
        }
        if ($v->maxLength($description, 500, 'Descripcion')->fails()) {
            return $v->firstError();
        }

        if ($v->numeric($price, 'Precio')->fails()) {
            return $v->firstError();
        }
        if ($v->min($price, 0, 'Precio')->fails()) {
            return $v->firstError();
        }

        if ($v->numeric($stock, 'Stock')->fails()) {
            return $v->firstError();
        }
        if ($v->min($stock, 0, 'Stock')->fails()) {
            return $v->firstError();
        }

        return null;
    }
}
