<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;

/**
 * Genera el XML de Factura Electronica conforme al
 * Schema XML 23: FE_v1.00.xsd de la F-Tecnica v1.00.
 *
 * Namespace: http://dgi-fep.mef.gob.pa
 * Codificacion: UTF-8
 */
final class InvoiceXmlService
{
    private const NS_FE = 'http://dgi-fep.mef.gob.pa';

    public function __construct(
        private readonly CufeService $cufeService = new CufeService(),
    ) {}

    public function generate(array $invoice, array $client, array $settings): string
    {
        $doc = $this->buildDom($invoice, $client, $settings);

        $dir = dirname(__DIR__, 2) . '/storage/xml';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $invoiceNumber = $invoice['invoice_number'] ?? 'N/A';
        $filename = 'factura_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $invoiceNumber) . '_' . time() . '.xml';
        $path = $dir . '/' . $filename;
        $doc->save($path);

        return $path;
    }

    public function generateString(array $invoice, array $client, array $settings): string
    {
        $doc = $this->buildDom($invoice, $client, $settings);
        return $doc->saveXML() ?: '';
    }

    private function buildDom(array $invoice, array $client, array $settings): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = false;

        $root = $doc->createElement('FE');
        $root->setAttribute('xmlns', self::NS_FE);
        $doc->appendChild($root);

        $this->addIdentificacion($doc, $root, $invoice, $settings);
        $this->addDatosGenerales($doc, $root, $invoice);
        $this->addEmisor($doc, $root, $settings);
        $this->addReceptor($doc, $root, $client);
        $this->addDetalles($doc, $root, $invoice);
        $this->addTotales($doc, $root, $invoice);
        $this->addFirma($doc, $root, $invoice);
        $this->addNoFirm($doc, $root, $invoice, $settings);

        return $doc;
    }

    /**
     * Conjunto A: Campos de Identificacion de la FE (§6.3)
     */
    private function addIdentificacion(DOMDocument $doc, DOMElement $root, array $invoice, array $settings): void
    {
        $g = $doc->createElement('gID');
        $root->appendChild($g);

        $g->appendChild($doc->createElement('A01', 'FE'));
        $g->appendChild($doc->createElement('A02', '1.00'));

        $invoiceNumber = $invoice['invoice_number'] ?? '';
        $cufe = $invoice['cufe'] ?? $this->cufeService->generar($invoice, $settings);
        $g->appendChild($doc->createElement('A03', 'FE' . $cufe));
    }

    /**
     * Conjunto B: Datos Generales de la Transaccion (§6.4)
     */
    private function addDatosGenerales(DOMDocument $doc, DOMElement $root, array $invoice): void
    {
        $g = $doc->createElement('gDGen');
        $root->appendChild($g);

        $g->appendChild($doc->createElement('B03', $invoice['tipo_emision'] ?? '01'));

        $tipoEmis = $invoice['tipo_emision'] ?? '01';
        if (in_array($tipoEmis, ['02', '04'], true)) {
            $g->appendChild($doc->createElement('B04', $invoice['fecha_contingencia'] ?? date('Y-m-d\TH:i:s-05:00')));
            $g->appendChild($doc->createElement('B05', $invoice['motivo_contingencia'] ?? 'Operacion en contingencia'));
        }

        $g->appendChild($doc->createElement('B06', $invoice['tipo_documento'] ?? '01'));
        $g->appendChild($doc->createElement('B07', $this->extraerNumero($invoice['invoice_number'] ?? '')));
        $g->appendChild($doc->createElement('B08', $invoice['billing_point'] ?? '001'));
        $g->appendChild($doc->createElement('B09', $invoice['security_code'] ?? $this->cufeService->generarSecuenciaSeguridad()));

        $fechaRaw = $invoice['issue_date'] ?? date('Y-m-d');
        $hora = $invoice['hora_emision'] ?? date('H:i:s');
        $g->appendChild($doc->createElement('B10', $fechaRaw . 'T' . $hora . '-05:00'));

        if (!empty($invoice['fecha_salida'])) {
            $g->appendChild($doc->createElement('B11', $invoice['fecha_salida']));
        }

        $g->appendChild($doc->createElement('B13', $invoice['i_tipo_op'] ?? '01'));

        $g->appendChild($doc->createElement('B14', $invoice['condicion_pago'] ?? '01'));

        $metodoPagoMap = [
            'efectivo' => '01',
            'cheque' => '02',
            'transferencia' => '03',
            'tarjeta' => '04',
        ];
        $metodoPago = $metodoPagoMap[$invoice['metodo_pago'] ?? 'efectivo'] ?? '01';
        $g->appendChild($doc->createElement('B14a', $metodoPago));

        $g->appendChild($doc->createElement('B15', $invoice['moneda'] ?? 'PAB'));

        $g->appendChild($doc->createElement('B16', $invoice['tipo_operacion'] ?? '10'));

        if (!empty($invoice['observaciones'])) {
            $g->appendChild($doc->createElement('B17', htmlspecialchars($invoice['observaciones'], ENT_XML1, 'UTF-8')));
        }

        if (!empty($invoice['receptor_manifestado'])) {
            $g->appendChild($doc->createElement('B18', $invoice['receptor_manifestado']));
        }
    }

    /**
     * Emisor (§6.4.1)
     */
    private function addEmisor(DOMDocument $doc, DOMElement $root, array $settings): void
    {
        $g = $doc->createElement('gEmi');
        $root->appendChild($g);

        $g->appendChild($doc->createElement('B30', $settings['company_tipo_ruc'] ?? '2'));
        $g->appendChild($doc->createElement('B31', $settings['company_ruc'] ?? ''));
        $g->appendChild($doc->createElement('B32', $settings['company_dv'] ?? $this->cufeService->calcularDvRuc($settings['company_ruc'] ?? '')));
        $g->appendChild($doc->createElement('B33', $settings['company_branch_code'] ?? '0001'));
        $g->appendChild($doc->createElement('B34', htmlspecialchars($settings['company_name'] ?? '', ENT_XML1, 'UTF-8')));

        $g->appendChild($doc->createElement('B35', $settings['company_provincia'] ?? '1'));
        $g->appendChild($doc->createElement('B36', $settings['company_distrito'] ?? '1'));
        $g->appendChild($doc->createElement('B37', $settings['company_corregimiento'] ?? '1'));

        $g->appendChild($doc->createElement('B38', htmlspecialchars($settings['company_address'] ?? '', ENT_XML1, 'UTF-8')));
        $g->appendChild($doc->createElement('B39', $settings['company_phone'] ?? ''));
        $g->appendChild($doc->createElement('B39a', $settings['company_email'] ?? ''));
        $g->appendChild($doc->createElement('B40', $settings['company_billing_point'] ?? '001'));
    }

    /**
     * Receptor (§6.4.2)
     */
    private function addReceptor(DOMDocument $doc, DOMElement $root, array $client): void
    {
        $g = $doc->createElement('gRec');
        $root->appendChild($g);

        $tipoRec = $client['tipo_receptor'] ?? '01';
        $g->appendChild($doc->createElement('B50', $tipoRec));

        $g->appendChild($doc->createElement('B51', $client['ruc'] ?? ''));
        $g->appendChild($doc->createElement('B52', $client['dv'] ?? $this->cufeService->calcularDvRuc($client['ruc'] ?? '')));

        $nombre = $client['nombre'] ?? $client['name'] ?? '';
        $g->appendChild($doc->createElement('B53', htmlspecialchars($nombre, ENT_XML1, 'UTF-8')));

        $direccion = $client['direccion'] ?? $client['address'] ?? '';
        $g->appendChild($doc->createElement('B57', htmlspecialchars($direccion, ENT_XML1, 'UTF-8')));

        $g->appendChild($doc->createElement('B58', $client['telefono'] ?? $client['phone'] ?? ''));
        $g->appendChild($doc->createElement('B59', $client['email'] ?? ''));
    }

    /**
     * Detalles: Items de la Transaccion (§6.5)
     */
    private function addDetalles(DOMDocument $doc, DOMElement $root, array $invoice): void
    {
        $gDet = $doc->createElement('gDet');
        $root->appendChild($gDet);

        $items = $invoice['items'] ?? [];
        $sequence = 1;

        foreach ($items as $item) {
            $det = $doc->createElement('gDetItem');
            $gDet->appendChild($det);

            $det->appendChild($doc->createElement('C02', (string) $sequence));

            $desc = $item['name'] ?? $item['descripcion'] ?? $item['description'] ?? '';
            $det->appendChild($doc->createElement('C03', htmlspecialchars($desc, ENT_XML1, 'UTF-8')));

            $det->appendChild($doc->createElement('C04', $item['code'] ?? $item['codigo'] ?? ''));

            $det->appendChild($doc->createElement('C05', $item['unidad_medida'] ?? 'Unid'));

            $qty = (int) ($item['quantity'] ?? $item['cantidad'] ?? 0);
            $det->appendChild($doc->createElement('C06', (string) $qty));

            $unitPrice = (float) ($item['unit_price'] ?? $item['precio_unitario'] ?? 0);
            $det->appendChild($doc->createElement('C07', number_format($unitPrice, 2, '.', '')));

            $descuento = (float) ($item['descuento'] ?? 0);
            $subtotalItem = $qty * $unitPrice;
            $det->appendChild($doc->createElement('C08', number_format($subtotalItem, 2, '.', '')));

            $det->appendChild($doc->createElement('C09', number_format($descuento, 2, '.', '')));

            $netoItem = $subtotalItem - $descuento;
            $det->appendChild($doc->createElement('C10', number_format($netoItem, 2, '.', '')));

            $det->appendChild($doc->createElement('C11', $item['codigo_producto'] ?? $item['code'] ?? ''));

            $this->addImpuestosItem($doc, $det, $netoItem, $item);

            $sequence++;
        }
    }

    /**
     * Impuestos por item - ITBMS (§6.5.3)
     */
    private function addImpuestosItem(DOMDocument $doc, DOMElement $det, float $baseImponible, array $item): void
    {
        $gImp = $doc->createElement('gImpItem');
        $det->appendChild($gImp);

        $itbmsRate = (float) ($item['itbms_rate'] ?? 7);
        $itbmsBase = $baseImponible;
        $itbmsValor = round($itbmsBase * ($itbmsRate / 100), 2);

        $imp = $doc->createElement('gImpItemDet');
        $gImp->appendChild($imp);

        $imp->appendChild($doc->createElement('C401', '01'));
        $imp->appendChild($doc->createElement('C402', '01'));
        $imp->appendChild($doc->createElement('C403', number_format($itbmsRate, 2, '.', '')));
        $imp->appendChild($doc->createElement('C404', number_format($itbmsBase, 2, '.', '')));
        $imp->appendChild($doc->createElement('C405', number_format($itbmsValor, 2, '.', '')));
    }

    /**
     * Totales (§6.6)
     */
    private function addTotales(DOMDocument $doc, DOMElement $root, array $invoice): void
    {
        $gTot = $doc->createElement('gTot');
        $root->appendChild($gTot);

        $subtotal = (float) ($invoice['subtotal'] ?? 0);
        $tax = (float) ($invoice['tax'] ?? $invoice['itbms'] ?? 0);
        $total = (float) ($invoice['total'] ?? 0);
        $descuento = (float) ($invoice['descuento'] ?? 0);

        $items = $invoice['items'] ?? [];
        $itemCount = count($items);

        $gTot->appendChild($doc->createElement('D13', (string) $itemCount));
        $gTot->appendChild($doc->createElement('D14', number_format($subtotal, 2, '.', '')));
        $gTot->appendChild($doc->createElement('D102', number_format($subtotal, 2, '.', '')));
        $gTot->appendChild($doc->createElement('D103', number_format($descuento, 2, '.', '')));
        $gTot->appendChild($doc->createElement('D106', number_format($tax, 2, '.', '')));
        $gTot->appendChild($doc->createElement('D107', number_format($total, 2, '.', '')));

        $this->addImpuestosTotales($doc, $gTot, $subtotal, $tax);
    }

    /**
     * Impuestos Totales (§6.6.5)
     */
    private function addImpuestosTotales(DOMDocument $doc, DOMElement $gTot, float $base, float $valor): void
    {
        $gImpTot = $doc->createElement('gImpTot');
        $gTot->appendChild($gImpTot);

        $imp = $doc->createElement('gImpTotDet');
        $gImpTot->appendChild($imp);

        $imp->appendChild($doc->createElement('D301', '01'));
        $imp->appendChild($doc->createElement('D302', '01'));
        $imp->appendChild($doc->createElement('D303', '7.00'));
        $imp->appendChild($doc->createElement('D304', number_format($base, 2, '.', '')));
        $imp->appendChild($doc->createElement('D305', number_format($valor, 2, '.', '')));
    }

    /**
     * Grupo Firma: CUFE firmado digitalmente (§6.9)
     */
    private function addFirma(DOMDocument $doc, DOMElement $root, array $invoice): void
    {
        $gFirm = $doc->createElement('gFirm');
        $root->appendChild($gFirm);

        $gDGe = $doc->createElement('gDGe');
        $gFirm->appendChild($gDGe);

        $gDGeCUFE = $doc->createElement('gDGeCUFE');
        $gDGeCUFE->setAttribute('id', 'FF03');
        $gDGe->appendChild($gDGeCUFE);

        $cufe = $invoice['cufe'] ?? '';
        $gDGeCUFE->appendChild($doc->createElement('dId', $cufe));
    }

    /**
     * Grupo No Firmado: QR Code (§6.10)
     */
    private function addNoFirm(DOMDocument $doc, DOMElement $root, array $invoice, array $settings): void
    {
        $gNoFirm = $doc->createElement('gNoFirm');
        $gNoFirm->setAttribute('id', 'G10');
        $root->appendChild($gNoFirm);

        $qrService = new QrCodeService();
        $qrString = $qrService->buildQrString($invoice, $settings, $invoice['cufe'] ?? '');

        $gNoFirm->appendChild($doc->createElement('G101', $qrString));
    }

    /**
     * Extrae el numero secuencial del numero de factura.
     */
    private function extraerNumero(string $numeroFactura): string
    {
        $parts = explode('-', $numeroFactura);
        $last = end($parts);
        return is_numeric($last) ? str_pad($last, 10, '0', STR_PAD_LEFT) : '0000000001';
    }
}
