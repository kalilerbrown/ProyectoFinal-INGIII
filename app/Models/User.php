<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class User
{
    public function all(): array
    {
        $stmt = Database::getInstance()->pdo()->query(
            'SELECT id, nombre AS name, email, rol AS role, created_at FROM usuarios ORDER BY created_at DESC'
        );
        return $stmt->fetchAll();
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = Database::getInstance()->pdo()->prepare(
            'SELECT id, nombre AS name, email, password_hash, rol AS role, created_at FROM usuarios WHERE email = :email LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function create(array $payload): array
    {
        $pdo = Database::getInstance()->pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (nombre, email, password_hash, rol)
             VALUES (:name, :email, :password_hash, :role)'
        );
        $stmt->execute([
            'name' => trim((string) $payload['name']),
            'email' => trim((string) $payload['email']),
            'password_hash' => password_hash((string) $payload['password'], PASSWORD_BCRYPT, ['cost' => 12]),
            'role' => $payload['role'] ?? 'facturador',
        ]);

        $id = (int) $pdo->lastInsertId();
        $find = $pdo->prepare('SELECT id, nombre AS name, email, rol AS role, created_at FROM usuarios WHERE id = :id');
        $find->execute(['id' => $id]);
        return $find->fetch();
    }

    public function update(int $id, array $payload): ?array
    {
        $pdo = Database::getInstance()->pdo();
        $fields = [
            'name' => trim((string) $payload['name']),
            'email' => trim((string) $payload['email']),
            'role' => $payload['role'] ?? 'facturador',
            'id' => $id,
        ];

        if (!empty($payload['password'])) {
            $stmt = $pdo->prepare(
                'UPDATE usuarios
                 SET nombre = :name, email = :email, rol = :role, password_hash = :password_hash
                 WHERE id = :id'
            );
            $fields['password_hash'] = password_hash((string) $payload['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE usuarios
                 SET nombre = :name, email = :email, rol = :role
                 WHERE id = :id'
            );
        }

        $stmt->execute($fields);

        $find = $pdo->prepare('SELECT id, nombre AS name, email, rol AS role, created_at FROM usuarios WHERE id = :id');
        $find->execute(['id' => $id]);
        $user = $find->fetch();

        return $user ?: null;
    }

    public function delete(int $id): bool
    {
        $stmt = Database::getInstance()->pdo()->prepare('DELETE FROM usuarios WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }
}
