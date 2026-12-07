<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Client
{
    public function all(): array
    {
        $stmt = Database::getInstance()->pdo()->query(
            'SELECT id, nombre AS name, ruc, dv, tipo_receptor, email, telefono AS phone, direccion AS address,
                    created_at FROM clientes ORDER BY nombre'
        );
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = Database::getInstance()->pdo()->prepare(
            'SELECT id, nombre AS name, ruc, dv, tipo_receptor, email, telefono AS phone, direccion AS address,
                    created_at FROM clientes WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $client = $stmt->fetch();
        return $client ?: null;
    }

    public function create(array $payload): array
    {
        $pdo = Database::getInstance()->pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO clientes (nombre, ruc, dv, tipo_receptor, email, telefono, direccion)
             VALUES (:name, :ruc, :dv, :tipo_receptor, :email, :phone, :address)'
        );
        $stmt->execute([
            'name' => trim((string) $payload['name']),
            'ruc' => trim((string) $payload['ruc']),
            'dv' => trim((string) ($payload['dv'] ?? '')),
            'tipo_receptor' => $payload['tipo_receptor'] ?? '01',
            'email' => trim((string) $payload['email']),
            'phone' => trim((string) $payload['phone']),
            'address' => trim((string) $payload['address']),
        ]);

        $id = (int) $pdo->lastInsertId();
        $find = $pdo->prepare(
            'SELECT id, nombre AS name, ruc, dv, tipo_receptor, email, telefono AS phone, direccion AS address,
                    created_at FROM clientes WHERE id = :id'
        );
        $find->execute(['id' => $id]);
        return $find->fetch();
    }

    public function update(int $id, array $payload): ?array
    {
        $pdo = Database::getInstance()->pdo();
        $stmt = $pdo->prepare(
            'UPDATE clientes
             SET nombre = :name, ruc = :ruc, dv = :dv, tipo_receptor = :tipo_receptor,
                 email = :email, telefono = :phone, direccion = :address
             WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'name' => trim((string) $payload['name']),
            'ruc' => trim((string) $payload['ruc']),
            'dv' => trim((string) ($payload['dv'] ?? '')),
            'tipo_receptor' => $payload['tipo_receptor'] ?? '01',
            'email' => trim((string) $payload['email']),
            'phone' => trim((string) $payload['phone']),
            'address' => trim((string) $payload['address']),
        ]);

        $find = $pdo->prepare(
            'SELECT id, nombre AS name, ruc, dv, tipo_receptor, email, telefono AS phone, direccion AS address,
                    created_at FROM clientes WHERE id = :id'
        );
        $find->execute(['id' => $id]);
        $client = $find->fetch();

        return $client ?: null;
    }

    public function delete(int $id): bool
    {
        $stmt = Database::getInstance()->pdo()->prepare('DELETE FROM clientes WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }
}
