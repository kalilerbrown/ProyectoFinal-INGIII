<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Decorators\InvoicePayloadDecorator;
use App\Models\Invoice;
use App\Models\Client;
use App\Models\Setting;
use App\Services\MailService;
use App\Services\InvoicePdfService;
use App\Services\InvoiceMailBuilder;
use App\Services\InvoiceXmlService;
use App\Services\CufeService;
use App\Services\XmlSignerService;
use App\Services\QrCodeService;
use App\Strategies\PanamaItbmsStrategy;
use DomainException;

final class InvoiceController
{
    private Invoice $model;
    private Client $clientModel;
    private InvoicePayloadDecorator $decorator;
    private CufeService $cufeService;

    public function __construct()
    {
        $this->model = new Invoice(new PanamaItbmsStrategy());
        $this->clientModel = new Client();
        $this->decorator = new InvoicePayloadDecorator();
        $this->cufeService = new CufeService();
    }

    public function index(): void
    {
        Response::json(['ok' => true, 'data' => array_map(
            fn (array $invoice) => $this->decorator->decorate($invoice),
            $this->model->list()
        )]);
    }

    public function show(): void
    {
        $id = (int) Request::query('id', 0);

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de factura invalido.'], 422);
            return;
        }

        $invoice = $this->model->find($id);

        if (!$invoice) {
            Response::json(['ok' => false, 'message' => 'Factura no encontrada.'], 404);
            return;
        }

        Response::json(['ok' => true, 'data' => $this->decorator->decorate($invoice)]);
    }

    public function nextNumber(): void
    {
        $pdo = \App\Core\Database::getInstance()->pdo();
        $year = date('Y');

        $prefixStmt = $pdo->query("SELECT setting_value FROM configuracion WHERE setting_key = 'invoice_prefix'");
        $prefix = $prefixStmt->fetchColumn() ?: 'FE';

        $base = sprintf('%s-%s-', $prefix, $year);
        $stmt = $pdo->prepare(
            'SELECT COALESCE(MAX(CAST(SUBSTRING(numero_Fact, :pos) AS UNSIGNED)), 0) + 1
             FROM facturas WHERE numero_Fact LIKE :pattern'
        );
        $stmt->bindValue(':pos', strlen($base) + 1, \PDO::PARAM_INT);
        $stmt->bindValue(':pattern', $base . '%');
        $stmt->execute();
        $next = (int) $stmt->fetchColumn();

        Response::json(['ok' => true, 'data' => sprintf('%s%05d', $base, $next)]);
    }

    public function store(): void
    {
        $payload = Request::json();
        $error = $this->validate($payload);

        if ($error) {
            Response::json(['ok' => false, 'message' => $error], 422);
            return;
        }

        try {
            $invoice = $this->model->create($payload);

            $settings = (new Setting())->all();
            $client = $this->clientModel->find((int) $invoice['client_id']);

            $cufeData = $this->buildCufeData($invoice, $settings);
            $cufe = $this->cufeService->generar($cufeData, $settings);

            $invoiceForXml = array_merge($invoice, [
                'cufe' => $cufe,
                'security_code' => $cufeData['security_code'],
                'tipo_documento' => $payload['tipo_documento'] ?? '01',
                'tipo_emision' => $payload['tipo_emision'] ?? '01',
                'billing_point' => $payload['billing_point'] ?? '001',
                'condicion_pago' => $payload['condicion_pago'] ?? '01',
                'metodo_pago' => $payload['metodo_pago'] ?? 'efectivo',
                'observaciones' => $payload['observaciones'] ?? '',
                'hora_emision' => date('H:i:s'),
            ]);

            $xmlService = new InvoiceXmlService($this->cufeService);
            $xmlPath = $xmlService->generate($invoiceForXml, $client, $settings);

            $this->firmarXmlSiEsPosible($xmlPath, $settings);

            $qrService = new QrCodeService();
            $qrPath = $qrService->generateForInvoice($invoice, $settings, $cufe);

            $this->saveCufeAndPaths((int) $invoice['id'], $cufe, $xmlPath, $qrPath);

            $invoice['cufe'] = $cufe;
            $invoice['xml_path'] = basename($xmlPath);
            $invoice['qr_path'] = basename($qrPath);

            $emailSent = $this->sendInvoiceEmail($invoice);

            Response::json([
                'ok' => true,
                'message' => $emailSent
                    ? 'Factura guardada y enviada por correo electronico al cliente.'
                    : 'Factura guardada. No se pudo enviar el correo. Verifique: 1) SMTP habilitado en Configuracion, 2) Credenciales correctas (App Password para Gmail), 3) Email del cliente valido.',
                'data' => $this->decorator->decorate($invoice),
                'email_sent' => $emailSent,
                'cufe' => $cufe,
                'xml_path' => basename($xmlPath),
                'qr_path' => basename($qrPath),
            ], 201);

        } catch (DomainException $exception) {
            Response::json(['ok' => false, 'message' => $exception->getMessage()], 422);
        } catch (\PDOException $e) {
            error_log("Error BD creando factura: " . $e->getMessage());
            $msg = 'Error al guardar la factura.';
            if (str_contains($e->getMessage(), 'foreign key')) {
                $msg = 'El cliente seleccionado no es valido. Verifique que exista en el sistema.';
            } elseif (str_contains($e->getMessage(), 'Duplicate entry')) {
                $msg = 'Ya existe una factura con ese numero.';
            }
            Response::json(['ok' => false, 'message' => $msg], 422);
        } catch (\Throwable $e) {
            error_log("Error creando factura: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error interno al crear la factura.'], 500);
        }
    }

    public function downloadXml(): void
    {
        $id = (int) Request::query('id', 0);

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de factura invalido.'], 422);
            return;
        }

        $invoice = $this->model->find($id);

        if (!$invoice) {
            Response::json(['ok' => false, 'message' => 'Factura no encontrada.'], 404);
            return;
        }

        try {
            $settings = (new Setting())->all();
            $client = $this->clientModel->find((int) $invoice['client_id']);

            $invoiceForXml = array_merge($invoice, [
                'tipo_documento' => $invoice['tipo_documento'] ?? '01',
                'tipo_emision' => $invoice['tipo_emision'] ?? '01',
                'billing_point' => $invoice['billing_point'] ?? '001',
                'condicion_pago' => $invoice['condicion_pago'] ?? '01',
                'metodo_pago' => $invoice['metodo_pago'] ?? 'efectivo',
                'observaciones' => $invoice['nota'] ?? '',
                'hora_emision' => date('H:i:s'),
            ]);

            $xmlService = new InvoiceXmlService($this->cufeService);
            $xmlContent = $xmlService->generateString($invoiceForXml, $client, $settings);

            $invoiceNumber = $invoice['invoice_number'] ?? 'factura';
            $filename = 'factura_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $invoiceNumber) . '.xml';

            Response::xml($xmlContent);
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            exit;
        } catch (\Throwable $e) {
            error_log("Error generando XML: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error al generar el XML.'], 500);
        }
    }

    public function downloadQr(): void
    {
        $id = (int) Request::query('id', 0);

        if ($id <= 0) {
            Response::json(['ok' => false, 'message' => 'ID de factura invalido.'], 422);
            return;
        }

        $invoice = $this->model->find($id);

        if (!$invoice) {
            Response::json(['ok' => false, 'message' => 'Factura no encontrada.'], 404);
            return;
        }

        try {
            $qrService = new QrCodeService();
            $cufe = $invoice['cufe'] ?? '';
            $svg = $qrService->generateSvg(
                $invoice['invoice_number'] . '|' . ($invoice['issue_date'] ?? '') . '|' . ($invoice['total'] ?? '0') . '|' . $cufe
            );

            header('Content-Type: image/svg+xml; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $svg;
            exit;
        } catch (\Throwable $e) {
            error_log("Error generando QR: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error al generar el codigo QR.'], 500);
        }
    }

    public function generateQrData(): void
    {
        $payload = Request::json();
        $data = trim((string) ($payload['data'] ?? ''));

        if ($data === '') {
            Response::json(['ok' => false, 'message' => 'Data requerida.'], 422);
            return;
        }

        try {
            $qrService = new QrCodeService();
            $svg = $qrService->generateSvg($data);

            header('Content-Type: image/svg+xml; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            echo $svg;
            exit;
        } catch (\Throwable $e) {
            error_log("Error generando QR: " . $e->getMessage());
            Response::json(['ok' => false, 'message' => 'Error al generar el codigo QR.'], 500);
        }
    }

    /**
     * Construye los datos necesarios para la generacion del CUFE.
     */
    private function buildCufeData(array $invoice, array $settings): array
    {
        $securityCode = $this->cufeService->generarSecuenciaSeguridad();

        return [
            'invoice_number' => $invoice['invoice_number'] ?? '',
            'issue_date' => $invoice['issue_date'] ?? date('Y-m-d'),
            'tipo_documento' => $invoice['tipo_documento'] ?? '01',
            'tipo_emision' => $invoice['tipo_emision'] ?? '01',
            'branch_code' => $settings['company_branch_code'] ?? '0001',
            'billing_point' => $invoice['billing_point'] ?? '001',
            'security_code' => $securityCode,
        ];
    }

    /**
     * Intenta firmar el XML si hay certificado disponible.
     */
    private function firmarXmlSiEsPosible(string $xmlPath, array $settings): void
    {
        $certPath = $settings['company_cert_path'] ?? '';
        $certPass = $settings['company_cert_pass'] ?? '';

        if ($certPath === '' || $certPass === '') {
            return;
        }

        try {
            $signer = new XmlSignerService();
            $signer->firmar($xmlPath, $certPath, $certPass);
        } catch (\Throwable $e) {
            error_log("Error firmando XML: " . $e->getMessage());
        }
    }

    private function sendInvoiceEmail(array $invoice): bool
    {
        try {
            $client = $this->clientModel->find((int) $invoice['client_id']);

            if (!$client || empty($client['email'])) {
                error_log("Correo no enviado: cliente sin email (ID: {$invoice['client_id']})");
                return false;
            }

            $settings = (new Setting())->all();

            $pdfService = new InvoicePdfService();
            $pdfPath = $pdfService->generate($invoice, $client, $settings);

            $invoiceForXml = array_merge($invoice, [
                'tipo_documento' => $invoice['tipo_documento'] ?? '01',
                'tipo_emision' => $invoice['tipo_emision'] ?? '01',
                'billing_point' => $invoice['billing_point'] ?? '001',
                'condicion_pago' => $invoice['condicion_pago'] ?? '01',
                'metodo_pago' => $invoice['metodo_pago'] ?? 'efectivo',
                'observaciones' => $invoice['nota'] ?? '',
                'hora_emision' => date('H:i:s'),
            ]);

            $xmlService = new InvoiceXmlService($this->cufeService);
            $xmlPath = $xmlService->generate($invoiceForXml, $client, $settings);

            $mailBuilder = new InvoiceMailBuilder();
            $htmlBody = $mailBuilder->build($invoice, $client, $settings);

            $mailService = new MailService();
            $sent = $mailService->sendInvoiceEmail($invoice, $client, $htmlBody, $pdfPath, $xmlPath);

            if (!$sent) {
                error_log("MailService retorno false para factura {$invoice['invoice_number']}");
            }

            return $sent;
        } catch (\Throwable $e) {
            error_log("Error enviando correo para factura {$invoice['invoice_number']}: " . $e->getMessage() . " en " . $e->getFile() . ":" . $e->getLine());
            return false;
        }
    }

    private function saveCufeAndPaths(int $invoiceId, string $cufe, string $xmlPath, string $qrPath): void
    {
        try {
            $pdo = \App\Core\Database::getInstance()->pdo();
            $stmt = $pdo->prepare(
                'UPDATE facturas SET cufe = :cufe, xml_path = :xml_path, qr_path = :qr_path WHERE id = :id'
            );
            $stmt->execute([
                'cufe' => $cufe,
                'xml_path' => basename($xmlPath),
                'qr_path' => basename($qrPath),
                'id' => $invoiceId,
            ]);
        } catch (\Throwable $e) {
            error_log("Error guardando CUFE/rutas para factura {$invoiceId}: " . $e->getMessage());
        }
    }

    private function validate(array $payload): ?string
    {
        $v = Validator::make();

        $clientId = (int) ($payload['client_id'] ?? 0);
        if ($clientId <= 0) {
            return 'Seleccione un cliente valido.';
        }

        if (!is_array($payload['items'] ?? null) || empty($payload['items'])) {
            return 'Agregue al menos un producto o servicio.';
        }

        foreach ($payload['items'] as $index => $item) {
            $itemNum = $index + 1;

            if (empty($item['product_id']) || (int) $item['product_id'] <= 0) {
                return "El item {$itemNum} no tiene un producto valido.";
            }
            if (empty($item['quantity']) || (int) $item['quantity'] <= 0) {
                return "El item {$itemNum} tiene una cantidad invalida.";
            }
            if (!isset($item['unit_price']) || (float) $item['unit_price'] < 0) {
                return "El item {$itemNum} tiene un precio invalido.";
            }
            $pct = $item['descuento_pct'] ?? null;
            if ($pct !== null && $pct !== '' && (!is_numeric($pct) || (float) $pct < 0 || (float) $pct > 100)) {
                return "El item {$itemNum} tiene un descuento invalido (debe estar entre 0 y 100).";
            }
        }

        $descuentoGlobal = $payload['descuento_global'] ?? null;
        if ($descuentoGlobal !== null && $descuentoGlobal !== '' && (!is_numeric($descuentoGlobal) || (float) $descuentoGlobal < 0 || (float) $descuentoGlobal > 100)) {
            return 'Descuento global invalido (debe estar entre 0 y 100).';
        }

        $status = $payload['status'] ?? 'borrador';
        if ($v->inArray($status, ['borrador', 'emitido', 'cancelado'], 'Estado')->fails()) {
            return $v->firstError();
        }

        $issueDate = $payload['issue_date'] ?? '';
        if ($issueDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $issueDate)) {
            return 'Formato de fecha invalido (use YYYY-MM-DD).';
        }

        if ($issueDate !== '') {
    [$y, $m, $d] = array_map('intval', explode('-', (string) $issueDate));
    if (!checkdate($m, $d, $y)) {
        return 'Fecha invalida.';
    }
}

        $tipoEmision = $payload['tipo_emision'] ?? '01';
        if (!in_array($tipoEmision, ['01', '02', '03', '04'], true)) {
            return 'Tipo de emision invalido. Use 01, 02, 03 o 04.';
        }

        $condicionPago = $payload['condicion_pago'] ?? '01';
        if (!in_array($condicionPago, ['01', '02'], true)) {
            return 'Condicion de pago invalida. Use 01 (Contado) o 02 (Credito).';
        }

        $metodoPago = $payload['metodo_pago'] ?? 'efectivo';
        if (!in_array($metodoPago, ['efectivo', 'cheque', 'transferencia', 'tarjeta'], true)) {
            return 'Metodo de pago invalido.';
        }

        return null;
    }
}
