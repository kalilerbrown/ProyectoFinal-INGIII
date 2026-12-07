<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Product
{
    public function all(?string $search = null): array
    {
        $pdo = Database::getInstance()->pdo();

        if ($search) {
            $stmt = $pdo->prepare(
                'SELECT id, codigo AS code, nombre AS name, descripcion AS description, precio AS price, stock, active, created_at
                 FROM productos WHERE codigo LIKE :search OR nombre LIKE :search ORDER BY nombre LIMIT 20'
            );
            $stmt->execute(['search' => '%' . $search . '%']);
            return $stmt->fetchAll();
        }

        $stmt = $pdo->query(
            'SELECT id, codigo AS code, nombre AS name, descripcion AS description, precio AS price, stock, active, created_at
             FROM productos ORDER BY nombre'
        );
        return $stmt->fetchAll();
    }

    public function create(array $payload): array
    {
        $pdo = Database::getInstance()->pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO productos (codigo, nombre, descripcion, precio, stock, active)
             VALUES (:code, :name, :description, :price, :stock, :active)'
        );
        $stmt->execute([
            'code' => strtoupper(trim((string) $payload['code'])),
            'name' => trim((string) $payload['name']),
            'description' => trim((string) $payload['description']),
            'price' => round((float) $payload['price'], 2),
            'stock' => max(0, (int) ($payload['stock'] ?? 0)),
            'active' => !empty($payload['active']) ? 1 : 0,
        ]);

        $id = (int) $pdo->lastInsertId();
        $find = $pdo->prepare(
            'SELECT id, codigo AS code, nombre AS name, descripcion AS description, precio AS price, stock, active, created_at FROM productos WHERE id = :id'
        );
        $find->execute(['id' => $id]);
        return $find->fetch();
    }

    public function update(int $id, array $payload): ?array
    {
        $pdo = Database::getInstance()->pdo();
        $stmt = $pdo->prepare(
            'UPDATE productos
             SET codigo = :code, nombre = :name, descripcion = :description, precio = :price, stock = :stock, active = :active
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'code' => strtoupper(trim((string) $payload['code'])),
            'name' => trim((string) $payload['name']),
            'description' => trim((string) $payload['description']),
            'price' => round((float) $payload['price'], 2),
            'stock' => max(0, (int) ($payload['stock'] ?? 0)),
            'active' => !empty($payload['active']) ? 1 : 0,
        ]);

        $find = $pdo->prepare(
            'SELECT id, codigo AS code, nombre AS name, descripcion AS description, precio AS price, stock, active, created_at FROM productos WHERE id = :id'
        );
        $find->execute(['id' => $id]);
        $product = $find->fetch();

        return $product ?: null;
    }

    public function delete(int $id): bool
    {
        $stmt = Database::getInstance()->pdo()->prepare('DELETE FROM productos WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }
}
