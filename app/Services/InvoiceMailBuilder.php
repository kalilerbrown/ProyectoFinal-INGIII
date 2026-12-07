<?php

namespace App\Services;

final class InvoiceMailBuilder
{
    public function build(array $invoice, array $client, array $settings): string
    {
        $companyName = htmlspecialchars($settings['company_name'] ?? 'FacturaPro');
        $companyRuc = htmlspecialchars($settings['company_ruc'] ?? 'R.U.C. 8-888-888 DV 12');
        $invoiceNumber = htmlspecialchars($invoice['invoice_number'] ?? 'N/A');
        $issueDate = htmlspecialchars($invoice['issue_date'] ?? date('Y-m-d'));
        $subtotal = number_format((float) ($invoice['subtotal'] ?? 0), 2);
        $descuento = number_format((float) ($invoice['descuento'] ?? 0), 2);
        $tax = number_format((float) ($invoice['tax'] ?? 0), 2);
        $total = number_format((float) ($invoice['total'] ?? 0), 2);
        $clientName = htmlspecialchars($client['name'] ?? '');

        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin:0;padding:0;background-color:#f8f9fb;font-family:'Inter',Arial,sans-serif;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f8f9fb;padding:32px 16px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" style="background-color:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.08);">

                    <!-- Header -->
                    <tr>
                        <td style="background-color:#00236f;padding:24px 32px;">
                            <table width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td>
                                        <span style="color:#ffffff;font-size:24px;font-weight:800;">{$companyName}</span><br>
                                        <span style="color:rgba(255,255,255,0.7);font-size:12px;">Sistema de Facturación Electrónica</span>
                                    </td>
                                    <td style="text-align:right;">
                                        <span style="color:#ffffff;font-size:20px;font-weight:700;">FACTURA</span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:32px;">
                            <p style="color:#444651;font-size:14px;margin:0 0 24px;">Estimado(a) <strong>{$clientName}</strong>,</p>
                            <p style="color:#444651;font-size:14px;margin:0 0 24px;">
                                Se ha generado exitosamente una nueva factura electrónica. A continuación encontrará los detalles:
                            </p>

                            <!-- Invoice Details -->
                            <table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f3f4f6;border-radius:8px;margin-bottom:24px;">
                                <tr>
                                    <td style="padding:20px;">
                                        <table width="100%" cellpadding="0" cellspacing="0">
                                            <tr>
                                                <td style="padding:4px 0;">
                                                    <span style="color:#6b7280;font-size:13px;">Número de Factura:</span>
                                                </td>
                                                <td style="padding:4px 0;text-align:right;">
                                                    <strong style="color:#191c1e;font-size:13px;">{$invoiceNumber}</strong>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding:4px 0;">
                                                    <span style="color:#6b7280;font-size:13px;">Fecha de Emisión:</span>
                                                </td>
                                                <td style="padding:4px 0;text-align:right;">
                                                    <strong style="color:#191c1e;font-size:13px;">{$issueDate}</strong>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding:4px 0;">
                                                    <span style="color:#6b7280;font-size:13px;">Empresa:</span>
                                                </td>
                                                <td style="padding:4px 0;text-align:right;">
                                                    <strong style="color:#191c1e;font-size:13px;">{$companyName}</strong>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding:4px 0;">
                                                    <span style="color:#6b7280;font-size:13px;">RUC:</span>
                                                </td>
                                                <td style="padding:4px 0;text-align:right;">
                                                    <strong style="color:#191c1e;font-size:13px;">{$companyRuc}</strong>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding:8px 0 4px;border-top:1px solid #d1d5db;">
                                                    <span style="color:#6b7280;font-size:13px;">Subtotal:</span>
                                                </td>
                                                <td style="padding:8px 0 4px;border-top:1px solid #d1d5db;text-align:right;">
                                                    <span style="color:#191c1e;font-size:13px;">\${$subtotal}</span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding:4px 0;">
                                                    <span style="color:#6b7280;font-size:13px;">Descuento:</span>
                                                </td>
                                                <td style="padding:4px 0;text-align:right;">
                                                    <span style="color:#191c1e;font-size:13px;">\${$descuento}</span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding:4px 0;">
                                                    <span style="color:#6b7280;font-size:13px;">ITBMS (7%):</span>
                                                </td>
                                                <td style="padding:4px 0;text-align:right;">
                                                    <span style="color:#191c1e;font-size:13px;">\${$tax}</span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding:12px 0 4px;border-top:2px solid #00236f;">
                                                    <span style="color:#00236f;font-size:16px;font-weight:700;">TOTAL A PAGAR:</span>
                                                </td>
                                                <td style="padding:12px 0 4px;border-top:2px solid #00236f;text-align:right;">
                                                    <strong style="color:#00236f;font-size:20px;">\${$total}</strong>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <p style="color:#444651;font-size:14px;margin:0 0 24px;">
                                El documento PDF de la factura se encuentra adjunto a este correo para su descarga y archivos.
                            </p>

                            <p style="color:#444651;font-size:14px;margin:0;">
                                Si tiene alguna consulta, no dude en contactarnos.
                            </p>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#f3f4f6;padding:20px 32px;text-align:center;">
                            <p style="color:#6b7280;font-size:12px;margin:0 0 4px;">
                                {$companyName} - Sistema de Facturación Electrónica
                            </p>
                            <p style="color:#6b7280;font-size:11px;margin:0;">
                                Este correo fue generado automáticamente. Por favor no responda directamente a este mensaje.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }
}
