<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Models\Setting;

final class SettingController
{
    public function index(): void
    {
        Response::json(['ok' => true, 'data' => (new Setting())->allPublic()]);
    }

    private const MASKED_VALUE = '********';

    private const SENSITIVE_KEYS = [
        'mail_password',
        'mail_username',
    ];

    public function store(): void
    {
        $payload = Request::json();

        if (empty($payload)) {
            Response::json(['ok' => false, 'message' => 'No se enviaron datos para guardar.'], 422);
            return;
        }

        $filtered = array_filter($payload, fn($key) => in_array($key, [
            'company_name', 'company_ruc', 'company_phone', 'company_email', 'company_address',
            'company_tipo_ruc', 'company_dv', 'company_branch_code', 'company_billing_point',
            'company_provincia', 'company_distrito', 'company_corregimiento',
            'company_cert_path', 'company_cert_pass',
            'invoice_prefix', 'invoice_sequence', 'invoice_terms', 'show_tax_breakdown',
            'default_tax', 'tax_name', 'tax_included',
            'mail_smtp', 'mail_host', 'mail_port', 'mail_username', 'mail_password',
            'mail_from_email', 'mail_from_name',
            'currency', 'date_format', 'invoice_message',
        ], true), ARRAY_FILTER_USE_KEY);

        foreach (self::SENSITIVE_KEYS as $key) {
            if (isset($filtered[$key]) && $filtered[$key] === self::MASKED_VALUE) {
                unset($filtered[$key]);
            }
        }

        Response::json([
            'ok' => true,
            'message' => 'Configuracion guardada correctamente.',
            'data' => (new Setting())->save($filtered),
        ]);
    }
}
