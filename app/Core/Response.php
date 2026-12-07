<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    private static array $defaultHeaders = [
        'X-Content-Type-Options: nosniff',
        'X-Frame-Options: DENY',
        'X-XSS-Protection: 1; mode=block',
        'Referrer-Policy: strict-origin-when-cross-origin',
        'Cache-Control: no-store, no-cache, must-revalidate, max-age=0',
        'Pragma: no-cache',
        'Strict-Transport-Security: max-age=31536000; includeSubDomains',
        'Permissions-Policy: camera=(), microphone=(), geolocation=()',
    ];

    public static function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        foreach (self::$defaultHeaders as $header) {
            header($header);
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    public static function html(string $html, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');

        foreach (self::$defaultHeaders as $header) {
            header($header);
        }

        echo $html;
    }

    public static function xml(string $xmlContent, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/xml; charset=utf-8');

        foreach (self::$defaultHeaders as $header) {
            header($header);
        }

        echo $xmlContent;
    }

    public static function file(string $path, string $contentType, string $filename, int $status = 200): void
    {
        if (!file_exists($path)) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Archivo no encontrado.']);
            return;
        }

        http_response_code($status);
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($path));

        foreach (self::$defaultHeaders as $header) {
            header($header);
        }

        readfile($path);
        exit;
    }
}
