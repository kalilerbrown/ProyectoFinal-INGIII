<?php

namespace App\Core;

final class Request
{
    public static function json(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public static function csrfToken(): ?string
    {
        $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!empty($header)) {
            return $header;
        }
        return $_POST['_csrf_token'] ?? null;
    }

    public static function validateCsrf(): bool
    {
        $token = self::csrfToken();
        return Csrf::validate($token);
    }
}
