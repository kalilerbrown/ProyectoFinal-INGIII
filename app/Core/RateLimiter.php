<?php

declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    private static string $dir = __DIR__ . '/../../storage/rate_limit';

    public static function check(string $key, int $maxAttempts, int $windowSeconds): bool
    {
        self::ensureDir();

        $file = self::$dir . '/' . md5($key) . '.json';
        $now = time();

        $data = ['attempts' => [], 'blocked_until' => 0];

        if (file_exists($file)) {
            $raw = file_get_contents($file);
            $data = json_decode($raw, true) ?: $data;
        }

        if (($data['blocked_until'] ?? 0) > $now) {
            return false;
        }

        $data['attempts'] = array_filter($data['attempts'] ?? [], fn ($t) => $t > $now - $windowSeconds);
        $data['attempts'][] = $now;

        if (count($data['attempts']) > $maxAttempts) {
            $data['blocked_until'] = $now + $windowSeconds;
            self::atomicWrite($file, $data);
            return false;
        }

        self::atomicWrite($file, $data);
        return true;
    }

    public static function remaining(string $key, int $maxAttempts, int $windowSeconds): int
    {
        $file = self::$dir . '/' . md5($key) . '.json';
        $now = time();

        $data = ['attempts' => [], 'blocked_until' => 0];

        if (file_exists($file)) {
            $raw = file_get_contents($file);
            $data = json_decode($raw, true) ?: $data;
        }

        if (($data['blocked_until'] ?? 0) > $now) {
            return 0;
        }

        $recentAttempts = array_filter($data['attempts'] ?? [], fn ($t) => $t > $now - $windowSeconds);
        $used = count($recentAttempts);

        return max(0, $maxAttempts - $used);
    }

    private static function atomicWrite(string $file, array $data): void
    {
        $fp = fopen($file, 'c');
        if ($fp === false) {
            return;
        }

        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        fwrite($fp, json_encode($data));
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    private static function ensureDir(): void
    {
        if (!is_dir(self::$dir)) {
            mkdir(self::$dir, 0700, true);
        }
    }
}
