<?php

declare(strict_types=1);

namespace App\Services;

final class InvoicePdfService
{
    private const PAGE_W = 595;
    private const PAGE_H = 842;
    private const MARGIN_L = 28;
    private const MARGIN_R = 28;
    private const CONTENT_W = 539;
    private const PAGE_MARGIN_BOTTOM = 60;

    private const C_PRIMARY = '0.000 0.137 0.435';
    private const C_TEXT = '0.098 0.110 0.118';
    private const C_MUTED = '0.267 0.275 0.318';
    private const C_SUBTLE = '0.420 0.447 0.502';
    private const C_LINE = '0.773 0.773 0.827';
    private const C_SURFACE = '0.953 0.957 0.965';
    private const C_WHITE = '1 1 1';

    private int $pageCount = 1;
    private string $pageStreams = '';
    private array $pageOffsets = [];

    public function generate(array $invoice, array $client, array $settings): string
    {
        $companyName = $settings['company_name'] ?? 'FacturaPro';
        $companyRuc = $settings['company_ruc'] ?? 'R.U.C. 8-888-888 DV 12';
        $companyAddress = $settings['company_address'] ?? 'Panama, Republica de Panama';
        $companyPhone = $settings['company_phone'] ?? '';
        $invoicePrefix = $settings['invoice_prefix'] ?? 'FE';
        $invoiceNumber = $invoice['invoice_number'] ?? 'N/A';
        $issueDate = $invoice['issue_date'] ?? date('Y-m-d');
        $subtotal = number_format((float) ($invoice['subtotal'] ?? 0), 2, '.', '');
        $descuento = number_format((float) ($invoice['descuento'] ?? 0), 2, '.', '');
        $tax = number_format((float) ($invoice['tax'] ?? 0), 2, '.', '');
        $total = number_format((float) ($invoice['total'] ?? 0), 2, '.', '');
        $clientName = $client['name'] ?? $client['nombre'] ?? 'N/A';
        $clientRuc = $client['ruc'] ?? 'N/A';
        $clientEmail = $client['email'] ?? 'N/A';
        $clientPhone = $client['phone'] ?? $client['telefono'] ?? 'N/A';
        $clientAddress = $client['address'] ?? $client['direccion'] ?? 'N/A';
        $notes = $invoice['notes'] ?? $invoice['nota'] ?? '';
        $items = $invoice['items'] ?? [];
        $cufe = $invoice['cufe'] ?? '';
        $status = $invoice['status'] ?? 'emitido';

        $stream = $this->buildStream(
            $companyName, $companyRuc, $companyAddress, $companyPhone,
            $invoicePrefix, $invoiceNumber, $issueDate, $subtotal, $descuento, $tax, $total,
            $clientName, $clientRuc, $clientEmail, $clientPhone, $clientAddress,
            $notes, $items, $cufe, $status
        );

        return $this->buildPdf($stream, $invoiceNumber);
    }

    private function buildPdf(string $stream, string $invoiceNumber): string
    {
        $objs = [];
        $objs[1] = "1 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";
        $objs[2] = "2 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream\nendobj\n";
        $objs[3] = "3 0 obj\n<< /Type /Page /Parent 4 0 R /MediaBox [0 0 " . self::PAGE_W . " " . self::PAGE_H . "]\n/Contents 2 0 R /Resources << /Font << /F1 1 0 R >> >> >>\nendobj\n";
        $objs[4] = "4 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $objs[5] = "5 0 obj\n<< /Type /Catalog /Pages 4 0 R >>\nendobj\n";

        $body = "%PDF-1.4\n";
        $offsets = [];
        for ($i = 1; $i <= 5; $i++) {
            $offsets[$i] = strlen($body);
            $body .= $objs[$i];
        }

        $xrefPos = strlen($body);
        $xref = "xref\n0 6\n";
        $xref .= "0000000000 65535 f \n";
        for ($i = 1; $i <= 5; $i++) {
            $xref .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf = $body . $xref;
        $pdf .= "trailer\n<< /Size 6 /Root 5 0 R >>\n";
        $pdf .= "startxref\n{$xrefPos}\n";
        $pdf .= "%%EOF\n";

        $dir = dirname(__DIR__, 2) . '/storage/invoices';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $filename = 'factura_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $invoiceNumber) . '_' . time() . '.pdf';
        $path = $dir . '/' . $filename;
        file_put_contents($path, $pdf);

        return $path;
    }

    private function buildStream(
        string $companyName, string $companyRuc, string $companyAddress, string $companyPhone,
        string $invoicePrefix, string $invoiceNumber, string $issueDate,
        string $subtotal, string $descuento, string $tax, string $total,
        string $clientName, string $clientRuc, string $clientEmail, string $clientPhone, string $clientAddress,
        string $notes, array $items, string $cufe = '', string $status = 'emitido'
    ): string {
        $s = "q\n";
        $ml = self::MARGIN_L;
        $mr = self::PAGE_W - self::MARGIN_R;
        $cw = self::CONTENT_W;
        $midX = ($ml + $mr) / 2;

        // ═══════════════════════════════════════════════════════════════
        // 1. HEADER — padding 24px top/bottom, 28px left/right, border 3px
        // ═══════════════════════════════════════════════════════════════
        $hdrTop = self::PAGE_H;
        $hdrPad = 24;
        $hdrContentTop = $hdrTop - $hdrPad;

        // Logo (56x56, rounded feel via blue square)
        $logoX = $ml;
        $logoY = $hdrContentTop - 56;
        $logoS = 56;
        $s .= self::C_PRIMARY . " rg\n";
        $s .= "{$logoX} {$logoY} {$logoS} {$logoS} re f\n";
        $s .= $this->tm(20, $logoX + 16, $logoY + 18, $this->sanitize($invoicePrefix), self::C_WHITE);

        // Company text (left of badge)
        $coX = $ml + $logoS + 14;
        $s .= $this->tm(14, $coX, $hdrContentTop - 2, $companyName, self::C_PRIMARY);
        $s .= $this->tm(9, $coX, $hdrContentTop - 16, $companyRuc, self::C_SUBTLE);
        $s .= $this->tm(9, $coX, $hdrContentTop - 28, $companyAddress, self::C_SUBTLE);
        if (!empty($companyPhone)) {
            $s .= $this->tm(9, $coX, $hdrContentTop - 40, $companyPhone, self::C_SUBTLE);
        }

        // Badge "FACTURA ELECTRONICA" (top-right)
        $badgeW = 140;
        $badgeH = 20;
        $badgeX = $mr - $badgeW;
        $badgeY = $hdrContentTop - $badgeH;
        $s .= self::C_PRIMARY . " rg\n";
        $s .= "{$badgeX} {$badgeY} {$badgeW} {$badgeH} re f\n";
        $s .= $this->tm(10, $badgeX + 12, $badgeY + 5, 'FACTURA ELECTRONICA', self::C_WHITE);

        // Info grid (right side, below badge)
        $infoX = $mr - 130;
        $infoY = $badgeY - 12;
        $s .= $this->tm(8, $infoX, $infoY, 'No. Factura', self::C_SUBTLE);
        $s .= $this->tm(8, $infoX + 60, $infoY, $invoiceNumber, self::C_TEXT);
        $s .= $this->tm(8, $infoX, $infoY - 13, 'Fecha Emision', self::C_SUBTLE);
        $s .= $this->tm(8, $infoX + 60, $infoY - 13, $issueDate, self::C_TEXT);
        $s .= $this->tm(8, $infoX, $infoY - 26, 'Condicion', self::C_SUBTLE);
        $s .= $this->tm(8, $infoX + 60, $infoY - 26, 'Contado', self::C_TEXT);
        $statusLabels = ['emitido' => 'Emitida', 'borrador' => 'Borrador', 'cancelado' => 'Cancelada', 'pagado' => 'Pagada'];
        $statusLabel = $statusLabels[$status] ?? $status;
        $s .= $this->tm(8, $infoX, $infoY - 39, 'Estado', self::C_SUBTLE);
        $s .= $this->tm(8, $infoX + 60, $infoY - 39, $this->sanitize($statusLabel), self::C_TEXT);

        // Blue bottom border (3px)
        $hdrBot = $hdrTop - $hdrPad - 56 - $hdrPad;
        $s .= self::C_PRIMARY . " rg\n";
        $s .= "0 {$hdrBot} " . self::PAGE_W . " 3 re f\n";

        // ═══════════════════════════════════════════════════════════════
        // 2. CLIENT + CONTACT SECTION — padding 16px, bg surface
        // ═══════════════════════════════════════════════════════════════
        $secPad = 16;
        $secTop = $hdrBot;
        $secContentH = 52;
        $secBot = $secTop - $secPad - $secContentH - $secPad;
        $secH = $secTop - $secBot;

        // Background
        $s .= self::C_SURFACE . " rg\n";
        $s .= "{$ml} {$secBot} {$cw} {$secH} re f\n";

        // Center divider
        $s .= self::C_LINE . " RG\n";
        $s .= "0.5 w\n";
        $s .= "{$midX} {$secBot} m {$midX} {$secTop} l S\n";

        // Left: Client info
        $lx = $ml + 14;
        $ly = $secTop - $secPad;
        $s .= $this->tm(8, $lx, $ly, 'Datos del Cliente', self::C_PRIMARY);
        $s .= $this->tm(9, $lx, $ly - 14, 'Nombre', self::C_SUBTLE);
        $s .= $this->tm(9, $lx + 52, $ly - 14, $this->sanitize($clientName), self::C_TEXT);
        $s .= $this->tm(9, $lx, $ly - 27, 'RUC', self::C_SUBTLE);
        $s .= $this->tm(9, $lx + 52, $ly - 27, $this->sanitize($clientRuc), self::C_TEXT);
        $s .= $this->tm(9, $lx, $ly - 40, 'Direccion', self::C_SUBTLE);
        $s .= $this->tm(9, $lx + 52, $ly - 40, $this->sanitize($clientAddress), self::C_TEXT);

        // Right: Contact info
        $rx = $midX + 14;
        $s .= $this->tm(8, $rx, $ly, 'Contacto', self::C_PRIMARY);
        $s .= $this->tm(9, $rx, $ly - 14, 'Telefono', self::C_SUBTLE);
        $s .= $this->tm(9, $rx + 52, $ly - 14, $this->sanitize($clientPhone), self::C_TEXT);
        $s .= $this->tm(9, $rx, $ly - 27, 'Correo', self::C_SUBTLE);
        $s .= $this->tm(9, $rx + 52, $ly - 27, $this->sanitize($clientEmail), self::C_TEXT);

        // ═══════════════════════════════════════════════════════════════
        // 3. TABLE
        // ═══════════════════════════════════════════════════════════════
        $tblTop = $secBot;
        $hdrH = 20;
        $tblHdrBot = $tblTop - $hdrH;

        // Table header (blue bg)
        $s .= self::C_PRIMARY . " rg\n";
        $s .= "{$ml} {$tblHdrBot} {$cw} {$hdrH} re f\n";

        // Column positions
        $cNo = $ml + 8;
        $cCode = $ml + 30;
        $cDesc = $ml + 85;
        $cQty = $ml + 300;
        $cPrice = $ml + 350;
        $cDto = $ml + 420;
        $cItbms = $ml + 460;
        $cSub = $mr - 6;

        $s .= $this->tm(8, $cNo, $tblHdrBot + 6, '#', self::C_WHITE);
        $s .= $this->tm(8, $cCode, $tblHdrBot + 6, 'Codigo', self::C_WHITE);
        $s .= $this->tm(8, $cDesc, $tblHdrBot + 6, 'Descripcion', self::C_WHITE);
        $s .= $this->tm(8, $cQty, $tblHdrBot + 6, 'Cant.', self::C_WHITE, 'right');
        $s .= $this->tm(8, $cPrice, $tblHdrBot + 6, 'P. Unitario', self::C_WHITE, 'right');
        $s .= $this->tm(8, $cDto, $tblHdrBot + 6, 'Dto. %', self::C_WHITE, 'right');
        $s .= $this->tm(8, $cItbms, $tblHdrBot + 6, 'ITBMS', self::C_WHITE, 'right');
        $s .= $this->tm(8, $cSub, $tblHdrBot + 6, 'Subtotal', self::C_WHITE, 'right');

        // Table data rows
        $rowY = $tblHdrBot;
        $rowH = 20;
        $alt = false;
        $rowNum = 1;
        foreach ($items as $item) {
            if ($rowY - $rowH < self::PAGE_MARGIN_BOTTOM) {
                $s .= "Q\n";
                $this->pageStreams .= $s;
                $this->pageCount++;
                $s = "q\n";
                $rowY = self::PAGE_H - 40;
                $alt = false;
            }

            $rowY -= $rowH;
            if ($alt) {
                $s .= self::C_SURFACE . " rg\n";
                $s .= "{$ml} {$rowY} {$cw} {$rowH} re f\n";
            }
            $alt = !$alt;

            $code = $this->sanitize($item['code'] ?? '');
            $name = $this->sanitize($item['name'] ?? $item['description'] ?? '');
            $qty = (string) ($item['quantity'] ?? 0);
            $price = '$' . number_format((float) ($item['unit_price'] ?? 0), 2, '.', '');
            $descuentoPct = (float) ($item['descuento_pct'] ?? 0);
            $lineSubtotal = (float) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0);
            $descuentoMonto = round($lineSubtotal * ($descuentoPct / 100), 2);
            $netoItem = round($lineSubtotal - $descuentoMonto, 2);
            $itbmsRate = 7;
            $itbmsValor = round($netoItem * ($itbmsRate / 100), 2);
            $ltotal = '$' . number_format((float) ($item['line_total'] ?? $netoItem), 2, '.', '');
            $dtoStr = $descuentoPct > 0 ? number_format($descuentoPct, 0) . '%' : '-';
            $itbmsStr = '$' . number_format($itbmsValor, 2, '.', '');

            $s .= $this->tm(8, $cNo, $rowY + 6, (string) $rowNum, self::C_TEXT);
            $s .= $this->tm(8, $cCode, $rowY + 6, $code, self::C_TEXT);
            $s .= $this->tm(8, $cDesc, $rowY + 6, $name, self::C_TEXT);
            $s .= $this->tm(8, $cQty + 20, $rowY + 6, $qty, self::C_TEXT, 'right');
            $s .= $this->tm(8, $cPrice + 30, $rowY + 6, $price, self::C_TEXT, 'right');
            $s .= $this->tm(8, $cDto + 10, $rowY + 6, $dtoStr, self::C_TEXT, 'right');
            $s .= $this->tm(8, $cItbms + 10, $rowY + 6, $itbmsStr, self::C_TEXT, 'right');
            $s .= $this->tm(8, $cSub, $rowY + 6, $ltotal, self::C_TEXT, 'right');

            $rowNum++;
        }

        if (empty($items)) {
            $rowY -= $rowH;
            $s .= $this->tm(8, $ml + 200, $rowY + 6, 'Sin productos', self::C_SUBTLE);
        }

        // Bottom border
        $tblBot = $rowY;
        $s .= self::C_LINE . " RG\n";
        $s .= "0.5 w\n";
        $s .= "{$ml} {$tblBot} m {$mr} {$tblBot} l S\n";

        // ═══════════════════════════════════════════════════════════════
        // 4. NOTES + TOTALS — padding 16px, split grid
        // ═══════════════════════════════════════════════════════════════
        $botTop = $tblBot;
        $botPad = 16;
        $botContentH = 56;
        $botBot = $botTop - $botPad - $botContentH - $botPad;
        $botH = $botTop - $botBot;

        // Left bg
        $s .= self::C_SURFACE . " rg\n";
        $s .= "{$ml} {$botBot} " . ($cw / 2) . " {$botH} re f\n";

        // Right bg
        $s .= "{$midX} {$botBot} " . ($cw / 2) . " {$botH} re f\n";

        // Vertical divider
        $s .= self::C_LINE . " RG\n";
        $s .= "0.5 w\n";
        $s .= "{$midX} {$botBot} m {$midX} {$botTop} l S\n";

        // Left: Notes
        $nx = $ml + 14;
        $ny = $botTop - $botPad;
        $s .= $this->tm(8, $nx, $ny, 'Notas / Observaciones', self::C_PRIMARY);
        if (!empty($notes)) {
            $sanitizedNotes = $this->sanitize($notes);
            $s .= $this->tm(9, $nx, $ny - 14, mb_substr($sanitizedNotes, 0, 80), self::C_SUBTLE);
            if (mb_strlen($sanitizedNotes) > 80) {
                $s .= $this->tm(9, $nx, $ny - 26, mb_substr($sanitizedNotes, 80, 80), self::C_SUBTLE);
            }
            if (mb_strlen($sanitizedNotes) > 160) {
                $s .= $this->tm(9, $nx, $ny - 38, mb_substr($sanitizedNotes, 160, 80), self::C_SUBTLE);
            }
        } else {
            $s .= $this->tm(9, $nx, $ny - 14, 'Sin notas.', self::C_SUBTLE);
        }

        // Right: Totals
        $totX = $midX + 14;
        $totRX = $mr - 10;
        $ty = $botTop - $botPad;

        $s .= $this->tm(9, $totX, $ty, 'Subtotal', self::C_SUBTLE);
        $s .= $this->tm(9, $totRX, $ty, '$' . $subtotal, self::C_TEXT, 'right');
        $ty -= 14;

        $s .= $this->tm(9, $totX, $ty, 'Descuento', self::C_SUBTLE);
        $s .= $this->tm(9, $totRX, $ty, '$' . $descuento, self::C_TEXT, 'right');
        $ty -= 14;

        $s .= $this->tm(9, $totX, $ty, 'ITBMS (7%)', self::C_SUBTLE);
        $s .= $this->tm(9, $totRX, $ty, '$' . $tax, self::C_TEXT, 'right');
        $ty -= 6;

        // Blue line
        $s .= self::C_PRIMARY . " rg\n";
        $s .= "{$totX} {$ty} " . ($totRX - $totX) . " 2 re f\n";
        $ty -= 12;

        // Total (blue, bold)
        $s .= $this->tm(12, $totX, $ty, 'TOTAL', self::C_PRIMARY);
        $s .= $this->tm(12, $totRX, $ty, '$' . $total, self::C_PRIMARY, 'right');

        // ═══════════════════════════════════════════════════════════════
        // 5. CUFE SECTION — border-top, padding 12/28/16, flex layout
        // ═══════════════════════════════════════════════════════════════
        $cufeTop = $botBot;

        // Border-top (1px line)
        $s .= self::C_LINE . " RG\n";
        $s .= "0.5 w\n";
        $s .= "{$ml} {$cufeTop} m {$mr} {$cufeTop} l S\n";

        if (empty($cufe)) {
            $cufeService = new \App\Services\CufeService();
            $cufe = $cufeService->generar(
                [
                    'invoice_number' => $invoiceNumber,
                    'issue_date' => $issueDate,
                    'tipo_documento' => $invoice['tipo_documento'] ?? '01',
                    'tipo_emision' => $invoice['tipo_emision'] ?? '01',
                    'branch_code' => $invoice['branch_code'] ?? '0001',
                    'billing_point' => $invoice['billing_point'] ?? '001',
                ],
                ['company_ruc' => $companyRuc]
            );
        }

        // QR Code on the right side (top-aligned with section)
        $qrSize = 100;
        $qrPadTop = 12;
        $qrX = $mr - $qrSize;
        $qrY = $cufeTop - $qrPadTop - $qrSize;

        $qrService = new \App\Services\QrCodeService();
        $qrData = "{$companyRuc}|{$invoiceNumber}|{$issueDate}|{$total}";
        $qrMatrix = $qrService->getMatrix($qrData);
        $s .= $this->drawQrCode($qrMatrix, $qrX, $qrY, $qrSize);

        // CUFE info on the left side
        $cufeInfoW = $qrX - $ml - 10;
        $cx = $ml + 4;
        $cy = $cufeTop - 14;

        $s .= $this->tm(8, $cx, $cy, 'CUFE (Codigo Unico de Validacion Electronica)', self::C_SUBTLE);

        $hashY = $cy - 22;
        $s .= self::C_SURFACE . " rg\n";
        $s .= "{$cx} {$hashY} {$cufeInfoW} 16 re f\n";
        $s .= $this->tm(7, $cx + 6, $hashY + 4, $cufe, self::C_TEXT);

        $dateY = $hashY - 16;
        $s .= $this->tm(7, $cx, $dateY, 'Fecha de generacion: ' . $issueDate . ' T' . date('H:i:s'), self::C_SUBTLE);

        // ═══════════════════════════════════════════════════════════════
        // 6. FOOTER BAR — border-top, padding 12, surface bg, centered
        // ═══════════════════════════════════════════════════════════════
        $cufeBot = min($qrY, $dateY) - 16;
        $ftrTop = $cufeBot;
        $ftrPad = 12;
        $ftrContentH = 24;
        $ftrBot = $ftrTop - $ftrPad - $ftrContentH - $ftrPad;
        $ftrH = $ftrTop - $ftrBot;

        // Border-top
        $s .= self::C_LINE . " RG\n";
        $s .= "0.5 w\n";
        $s .= "0 {$ftrTop} m " . self::PAGE_W . " {$ftrTop} l S\n";

        // Background
        $s .= self::C_SURFACE . " rg\n";
        $s .= "0 {$ftrBot} " . self::PAGE_W . " {$ftrH} re f\n";

        // Text centered
        $s .= $this->tm(8, $ml, $ftrBot + $ftrPad + 12, $companyName . ' - Sistema de Facturacion Electronica', self::C_SUBTLE);
        $s .= $this->tm(7, $ml, $ftrBot + $ftrPad, 'Documento generado automaticamente por el sistema. Este documento no requiere firma.', self::C_SUBTLE);

        $s .= "Q\n";
        return $s;
    }

    private function drawQrCode(array $qrMatrix, float $x, float $y, float $size): string
    {
        $modules = $qrMatrix['modules'];
        $gridSize = $qrMatrix['size'];
        $moduleSize = $size / $gridSize;
        $s = '';

        // White background
        $s .= "1 1 1 rg\n";
        $s .= "{$x} {$y} {$size} {$size} re f\n";

        // Black modules
        $s .= "0 0 0 rg\n";
        for ($row = 0; $row < $gridSize; $row++) {
            for ($col = 0; $col < $gridSize; $col++) {
                if ($modules[$row][$col]) {
                    $mx = $x + $col * $moduleSize;
                    $my = $y + ($gridSize - 1 - $row) * $moduleSize;
                    $s .= sprintf("%.2f %.2f %.2f %.2f re f\n", $mx, $my, $moduleSize + 0.2, $moduleSize + 0.2);
                }
            }
        }

        return $s;
    }

    private function tm(int $size, float $x, float $y, string $text, string $color, string $align = 'left'): string
    {
        $t = $this->esc($text);
        if ($align === 'right') {
            $estWidth = $size * 0.52 * mb_strlen($text);
            $x -= min($estWidth, self::CONTENT_W);
            if ($x < self::MARGIN_L) {
                $x = self::MARGIN_L;
            }
        }
        return "BT\n{$color} rg\n/F1 {$size} Tf\n1 0 0 1 {$x} {$y} Tm\n({$t}) Tj\nET\n";
    }

    private function esc(string $t): string
    {
        $t = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $t);
        $t = mb_convert_encoding($t, 'Windows-1252', 'UTF-8');
        return preg_replace('/[^\x20-\x7E\x80-\xFF]/', '', $t) ?? $t;
    }

    private function sanitize(string $text): string
    {
        $text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
        return preg_replace('/[^\x20-\x7E\x80-\xFF]/', '', $text) ?? $text;
    }
}
