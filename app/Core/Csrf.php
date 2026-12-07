<?php

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function field(): string
    {
        $token = self::token();
        return '<input type="hidden" name="_csrf_token" value="' . htmlspecialchars($token) . '">';
    }

    public static function validate(?string $token = null): bool
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = self::token();
        }

        if (empty($token)) {
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $token);
    }

    public static function metaTag(): string
    {
        return '<meta name="csrf-token" content="' . htmlspecialchars(self::token()) . '">';
    }
}
