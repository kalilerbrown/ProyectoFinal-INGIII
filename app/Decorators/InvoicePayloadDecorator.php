<?php

namespace App\Decorators;

final class InvoicePayloadDecorator
{
    public function decorate(array $invoice): array
    {
        $invoice['status_label'] = match ($invoice['status'] ?? 'borrador') {
            'emitido' => 'Emitida',
            'cancelado' => 'Anulada',
            default => 'Borrador',
        };
        $invoice['document_type'] = 'Factura Electrónica';
        $invoice['currency'] = 'USD';
        $invoice['formatted_total'] = '$' . number_format((float) ($invoice['total'] ?? 0), 2);

        return $invoice;
    }
}
