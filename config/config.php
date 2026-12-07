<?php

declare(strict_types=1);

/**
 * Application Configuration
 *
 * Reads from environment variables when available, falls back to defaults.
 * Copy .env.example to .env and configure your values.
 */

return [
    'app_name' => getenv('APP_NAME') ?: 'Proyecto ING2',
    'base_url' => getenv('APP_URL') ?: '/Proyecto-ING2/public',
    'app_env' => getenv('APP_ENV') ?: 'development',
    'database' => [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'name' => getenv('DB_NAME') ?: 'proyecto_ing2',
        'user' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASSWORD') ?: '',
        'charset' => getenv('DB_CHARSET') ?: 'utf8mb4',
    ],
    'mail' => [
        'smtp' => filter_var(getenv('MAIL_SMTP') ?: 'false', FILTER_VALIDATE_BOOLEAN),
        'host' => getenv('MAIL_HOST') ?: 'smtp.gmail.com',
        'port' => (int) (getenv('MAIL_PORT') ?: '587'),
        'username' => getenv('MAIL_USERNAME') ?: '',
        'password' => getenv('MAIL_PASSWORD') ?: '',
        'from_email' => getenv('MAIL_FROM_EMAIL') ?: '',
        'from_name' => getenv('MAIL_FROM_NAME') ?: 'FacturaPro',
    ],
];
