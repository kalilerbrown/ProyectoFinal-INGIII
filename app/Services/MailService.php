<?php

namespace App\Services;

use App\Models\Setting;

final class MailService
{
    private string $host;
    private int $port;
    private string $username;
    private string $password;
    private string $fromEmail;
    private string $fromName;
    private bool $smtp;

    public function __construct()
    {
        $settings = (new Setting())->all();

        $config = require __DIR__ . '/../../config/config.php';
        $mailConfig = $config['mail'] ?? [];

        $this->host = $settings['mail_host'] ?? $mailConfig['host'] ?? 'smtp.gmail.com';
        $this->port = (int) ($settings['mail_port'] ?? $mailConfig['port'] ?? 587);
        $this->username = $settings['mail_username'] ?? $mailConfig['username'] ?? '';
        $this->password = $settings['mail_password'] ?? $mailConfig['password'] ?? '';
        $this->fromEmail = $settings['mail_from_email'] ?? $mailConfig['from_email'] ?? $this->username;
        $this->fromName = $settings['mail_from_name'] ?? $mailConfig['from_name'] ?? 'FacturaPro';
        $this->smtp = in_array($settings['mail_smtp'] ?? '0', ['1', 'on', 'true', true]) || ($mailConfig['smtp'] ?? false);
    }

    public function sendInvoiceEmail(array $invoice, array $client, string $htmlBody, ?string $pdfAttachment = null, ?string $xmlAttachment = null): bool
    {
        $toEmail = $client['email'] ?? '';

        if (empty($toEmail)) {
            error_log("MailService: email del cliente vacio");
            return false;
        }

        $subject = "Factura {$invoice['invoice_number']} - {$this->fromName}";

        error_log("MailService: smtp={$this->smtp}, username=" . ($this->username ?: '(vacio)') . ", from={$this->fromEmail}, to={$toEmail}");

        $attachments = [];
        if ($pdfAttachment && file_exists($pdfAttachment)) {
            $attachments[] = $pdfAttachment;
        }
        if ($xmlAttachment && file_exists($xmlAttachment)) {
            $attachments[] = $xmlAttachment;
        }

        if ($this->smtp) {
            if (empty($this->username) || empty($this->password)) {
                error_log("MailService: SMTP habilitado pero credenciales incompletas (username=" . ($this->username ?: 'vacio') . ", password=" . ($this->password ? '(configurado)' : 'vacio') . ")");
                return false;
            }
            error_log("MailService: enviando via SMTP a {$toEmail}");
            return $this->sendWithSmtp($toEmail, $subject, $htmlBody, $attachments);
        }

        error_log("MailService: SMTP deshabilitado, enviando via php mail() a {$toEmail}");
        error_log("MailService: ADVERTENCIA - php mail() puede no funcionar en XAMPP sin Mercury configurado. Habilit SMTP en Configuracion.");
        return $this->sendWithPhpMail($toEmail, $subject, $htmlBody, $attachments);
    }

    private function sendWithPhpMail(string $to, string $subject, string $htmlBody, array $attachments = []): bool
    {
        $boundary = md5(uniqid(time()));

        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "From: =?UTF-8?B?" . base64_encode($this->fromName) . "?= <{$this->fromEmail}>\r\n";
        $headers .= "Reply-To: {$this->fromEmail}\r\n";
        $headers .= "X-Mailer: FacturaPro/1.0\r\n";

        if (!empty($attachments)) {
            $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";

            $body = "--{$boundary}\r\n";
            $body .= "Content-Type: text/html; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
            $body .= $htmlBody . "\r\n\r\n";

            foreach ($attachments as $attachmentPath) {
                $filename = basename($attachmentPath);
                $content = chunk_split(base64_encode(file_get_contents($attachmentPath)));
                $mimeType = $this->getMimeType($attachmentPath);

                $body .= "--{$boundary}\r\n";
                $body .= "Content-Type: {$mimeType}; name=\"{$filename}\"\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n";
                $body .= "Content-Disposition: attachment; filename=\"{$filename}\"\r\n\r\n";
                $body .= $content . "\r\n";
            }
            $body .= "--{$boundary}--";
        } else {
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
            $body = $htmlBody;
        }

        $encodedSubject = "=?UTF-8?B?" . base64_encode($subject) . "?=";

        return @mail($to, $encodedSubject, $body, $headers);
    }

    private function sendWithSmtp(string $to, string $subject, string $htmlBody, array $attachments = []): bool
    {
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 5);

        if (!$socket) {
            error_log("SMTP: Error de conexion a {$this->host}:{$this->port} - errno={$errno} errstr={$errstr}");
            return false;
        }

        stream_set_timeout($socket, 10);

        $this->smtpRead($socket);

        $this->smtpSend($socket, "EHLO localhost");
        $this->smtpReadAll($socket);

        $this->smtpSend($socket, "STARTTLS");
        $tlsResponse = $this->smtpRead($socket);

        if (strpos($tlsResponse, '220') !== 0 && strpos($tlsResponse, 'Ready') === false) {
            error_log("SMTP: STARTTLS no soportado");
        }

        $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);

        if (!$crypto) {
            $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_CLIENT);
        }

        if (!$crypto) {
            error_log("SMTP: No se pudo habilitar TLS");
            fclose($socket);
            return false;
        }

        $this->smtpSend($socket, "EHLO localhost");
        $this->smtpReadAll($socket);

        $this->smtpSend($socket, "AUTH LOGIN");
        $this->smtpRead($socket);

        $this->smtpSend($socket, base64_encode($this->username));
        $this->smtpRead($socket);

        $this->smtpSend($socket, base64_encode($this->password));
        $passResponse = $this->smtpRead($socket);

        if (strpos($passResponse, '235') !== 0) {
            error_log("SMTP: Autenticacion fallida. Respuesta: " . trim($passResponse));
            error_log("SMTP: Verifique que el usuario y contraseña sean correctos. Si usa Gmail, genere una 'Contraseña de Aplicacion' en https://myaccount.google.com/security");
            $this->smtpSend($socket, "QUIT");
            fclose($socket);
            return false;
        }

        error_log("SMTP: Autenticacion exitosa. Enviando a {$to}");

        $this->smtpSend($socket, "MAIL FROM:<{$this->fromEmail}>");
        $this->smtpRead($socket);

        $this->smtpSend($socket, "RCPT TO:<{$to}>");
        $this->smtpRead($socket);

        $this->smtpSend($socket, "DATA");
        $this->smtpRead($socket);

        $boundary = md5(uniqid(time()));
        $encodedSubject = "=?UTF-8?B?" . base64_encode($subject) . "?=";
        $encodedFrom = "=?UTF-8?B?" . base64_encode($this->fromName) . "?=";

        $headers = "From: {$encodedFrom} <{$this->fromEmail}>\r\n";
        $headers .= "To: <{$to}>\r\n";
        $headers .= "Subject: {$encodedSubject}\r\n";
        $headers .= "Date: " . date('r') . "\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "X-Mailer: FacturaPro/1.0\r\n";

        if (!empty($attachments)) {
            $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n\r\n";

            $message = "--{$boundary}\r\n";
            $message .= "Content-Type: text/html; charset=UTF-8\r\n";
            $message .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
            $message .= $htmlBody . "\r\n\r\n";

            foreach ($attachments as $attachmentPath) {
                $filename = basename($attachmentPath);
                $content = chunk_split(base64_encode(file_get_contents($attachmentPath)));
                $mimeType = $this->getMimeType($attachmentPath);

                $message .= "--{$boundary}\r\n";
                $message .= "Content-Type: {$mimeType}; name=\"{$filename}\"\r\n";
                $message .= "Content-Transfer-Encoding: base64\r\n";
                $message .= "Content-Disposition: attachment; filename=\"{$filename}\"\r\n\r\n";
                $message .= $content . "\r\n";
            }
            $message .= "--{$boundary}--\r\n";
        } else {
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
            $message = $htmlBody;
        }

        $fullMessage = $headers . $message . "\r\n.\r\n";
        fwrite($socket, $fullMessage);
        $this->smtpRead($socket);

        $this->smtpSend($socket, "QUIT");
        fclose($socket);

        return true;
    }

    private function getMimeType(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return match ($ext) {
            'pdf' => 'application/pdf',
            'xml' => 'application/xml',
            default => 'application/octet-stream',
        };
    }

    private function smtpSend($socket, string $data): void
    {
        fwrite($socket, $data . "\r\n");
    }

    private function smtpRead($socket): string
    {
        return @fgets($socket, 512) ?: '';
    }

    private function smtpReadAll($socket): string
    {
        $response = '';
        while (true) {
            $line = @fgets($socket, 512);
            if ($line === false) break;
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $response;
    }
}
