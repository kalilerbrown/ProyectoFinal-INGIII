<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Setting
{
    private const SENSITIVE_KEYS = [
        'mail_password',
        'mail_username',
    ];

    private const ALLOWED_SAVE_KEYS = [
        'company_name', 'company_ruc', 'company_phone', 'company_email', 'company_address',
        'company_tipo_ruc', 'company_dv', 'company_branch_code', 'company_billing_point',
        'company_provincia', 'company_distrito', 'company_corregimiento',
        'company_cert_path', 'company_cert_pass',
        'invoice_prefix', 'invoice_sequence', 'invoice_terms', 'show_tax_breakdown',
        'default_tax', 'tax_name', 'tax_included',
        'mail_smtp', 'mail_host', 'mail_port', 'mail_username', 'mail_password',
        'mail_from_email', 'mail_from_name',
        'currency', 'date_format', 'invoice_message',
    ];

    public function all(): array
    {
        $stmt = Database::getInstance()->pdo()->query('SELECT setting_key, setting_value FROM configuracion ORDER BY setting_key');
        $rows = $stmt->fetchAll();
        $settings = [];

        foreach ($rows as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        return $settings;
    }

    public function allPublic(): array
    {
        $settings = $this->all();
        foreach (self::SENSITIVE_KEYS as $key) {
            if (isset($settings[$key])) {
                $settings[$key] = str_repeat('*', 8);
            }
        }
        return $settings;
    }

    public function save(array $payload): array
    {
        $pdo = Database::getInstance()->pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO configuracion (setting_key, setting_value)
             VALUES (:setting_key, :setting_value)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );

        foreach ($payload as $key => $value) {
            if (!in_array($key, self::ALLOWED_SAVE_KEYS, true)) {
                continue;
            }
            $stmt->execute([
                'setting_key' => $key,
                'setting_value' => is_scalar($value) ? (string) $value : json_encode($value),
            ]);
        }

        return $this->all();
    }
}
