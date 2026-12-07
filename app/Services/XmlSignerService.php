<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMNode;
use OpenSSLAsymmetricKey;

/**
 * Firma digital XML conforme a F-Tecnica v1.00 §3.6.
 *
 * Estándar: XML Digital Signature (Enveloped)
 * Certificado: X.509 v3 con RUC
 * Algoritmo: RSA SHA-256
 * Transformaciones: Enveloped + Exc-C14N
 */
final class XmlSignerService
{
    private const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';
    private const NS_C14N = 'http://www.w3.org/2001/10/xml-exc-c14n#';
    private const NS_SIG_METHOD = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    private const NS_DIGEST = 'http://www.w3.org/2001/04/xmlenc#sha256';
    private const NS_ENV_SIGNATURE = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';

    /**
     * Firma un documento XML usando un certificado digital PKCS#12.
     *
     * @param string $xmlPath Ruta al archivo XML a firmar
     * @param string $certPath Ruta al certificado .pfx/.p12
     * @param string $certPass Contraseña del certificado
     * @return string Ruta del archivo XML firmado
     */
    public function firmar(string $xmlPath, string $certPath, string $certPass): string
    {
        if (!file_exists($certPath)) {
            throw new \RuntimeException("Certificado no encontrado: {$certPath}");
        }

        $certContent = file_get_contents($certPath);
        if ($certContent === false) {
            throw new \RuntimeException("No se pudo leer el certificado: {$certPath}");
        }

        $certInfo = [];
        $success = openssl_pkcs12_read($certContent, $certInfo, $certPass);
        if (!$success || empty($certInfo['cert']) || empty($certInfo['pkey'])) {
            throw new \RuntimeException('Error leyendo certificado PKCS#12. Verifique la contraseña.');
        }

        $certPem = $certInfo['cert'];
        $keyPem = $certInfo['pkey'];

        $certData = openssl_x509_parse($certPem);
        if (!$certData) {
            throw new \RuntimeException('No se pudo parsear el certificado X.509.');
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = false;

        if (!$dom->load($xmlPath)) {
            throw new \RuntimeException('No se pudo cargar el XML para firmar.');
        }

        $root = $dom->documentElement;
        $idAttr = $root->getAttribute('Id') ?: $root->getAttribute('id');
        if ($idAttr === '') {
            $idAttr = 'FE-' . bin2hex(random_bytes(8));
            $root->setAttribute('Id', $idAttr);
        }

        $canonicalXml = $this->canonizar($dom);
        $digestValue = $this->calcularDigest($canonicalXml);

        $signatureXml = $this->buildSignatureXml($idAttr, $digestValue);
        $sigTemp = new DOMDocument('1.0', 'UTF-8');
        $sigTemp->loadXML($signatureXml);
        $importedSig = $dom->importNode($sigTemp->documentElement, true);
        $root->appendChild($importedSig);

        $sigInfoNode = $this->findNode($dom, 'SignedInfo');
        if (!$sigInfoNode) {
            throw new \RuntimeException('No se encontro nodo SignedInfo.');
        }
        $canonicalSigInfo = $this->canonizarNodo($dom, $sigInfoNode);

        $signatureValue = $this->firmarDatos($canonicalSigInfo, $keyPem);
        $sigValueNode = $this->findNode($dom, 'SignatureValue');
        if ($sigValueNode) {
            $sigValueNode->nodeValue = $signatureValue;
        }

        $certBase64 = $this->extraerBase64Cert($certPem);
        $x509CertNode = $this->findNode($dom, 'X509Certificate');
        if ($x509CertNode) {
            $x509CertNode->nodeValue = $certBase64;
        }

        $signedPath = str_replace('.xml', '_firmado.xml', $xmlPath);
        $dom->save($signedPath);

        return $signedPath;
    }

    /**
     * Canonización exclusive C14N de un documento XML.
     */
    private function canonizar(DOMDocument $dom): string
    {
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('ds', self::NS_DS);

        $root = $dom->documentElement;
        $childNodes = [];

        for ($i = 0; $i < $root->childNodes->length; $i++) {
            $child = $root->childNodes->item($i);
            if ($child->nodeName === 'Signature' || $child->localName === 'Signature') {
                continue;
            }
            $childNodes[] = $this->canonizarNodo($dom, $child);
        }

        return implode('', $childNodes);
    }

    /**
     * Canoniza un nodo individual (simplificado).
     */
    private function canonizarNodo(DOMDocument $dom, DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return htmlspecialchars($node->nodeValue, ENT_XML1, 'UTF-8');
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $output = '<' . $node->localName;

        $attrs = [];
        for ($i = 0; $i < $node->attributes->length; $i++) {
            $attr = $node->attributes->item($i);
            if ($attr->nodeName === 'xmlns' || str_starts_with($attr->nodeName, 'xmlns:')) {
                continue;
            }
            $attrs[] = $attr;
        }
        usort($attrs, fn($a, $b) => strcmp($a->nodeName, $b->nodeName));

        foreach ($attrs as $attr) {
            $output .= ' ' . $attr->nodeName . '="' . htmlspecialchars($attr->nodeValue, ENT_XML1, 'UTF-8') . '"';
        }

        $output .= '>';

        for ($i = 0; $i < $node->childNodes->length; $i++) {
            $output .= $this->canonizarNodo($dom, $node->childNodes->item($i));
        }

        $output .= '</' . $node->localName . '>';

        return $output;
    }

    /**
     * Calcula el DigestValue (SHA-256 + Base64).
     */
    private function calcularDigest(string $data): string
    {
        return base64_encode(hash('sha256', $data, true));
    }

    /**
     * Firma datos con la clave privada (RSA SHA-256).
     */
    private function firmarDatos(string $data, string $privateKeyPem): string
    {
        $signature = '';
        $success = openssl_sign($data, $signature, $privateKeyPem, OPENSSL_ALGO_SHA256);
        if (!$success) {
            throw new \RuntimeException('Error al firmar con OpenSSL: ' . openssl_error_string());
        }
        return base64_encode($signature);
    }

    /**
     * Extrae el certificado en Base64 (sin headers PEM).
     */
    private function extraerBase64Cert(string $certPem): string
    {
        $lines = explode("\n", $certPem);
        $base64 = '';
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '-----')) {
                continue;
            }
            $base64 .= trim($line);
        }
        return $base64;
    }

    /**
     * Construye la estructura XML de la firma.
     */
    private function buildSignatureXml(string $referenceId, string $digestValue): string
    {
        return <<<XML
<Signature xmlns="http://www.w3.org/2000/09/xmldsig#">
    <SignedInfo>
        <CanonicalizationMethod Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>
        <SignatureMethod Algorithm="http://www.w3.org/2001/04/xmldsig-more#rsa-sha256"/>
        <Reference URI="#{$referenceId}">
            <Transforms>
                <Transform Algorithm="http://www.w3.org/2000/09/xmldsig#enveloped-signature"/>
                <Transform Algorithm="http://www.w3.org/2001/10/xml-exc-c14n#"/>
            </Transforms>
            <DigestMethod Algorithm="http://www.w3.org/2001/04/xmlenc#sha256"/>
            <DigestValue>{$digestValue}</DigestValue>
        </Reference>
    </SignedInfo>
    <SignatureValue></SignatureValue>
    <KeyInfo>
        <X509Data>
            <X509Certificate></X509Certificate>
        </X509Data>
    </KeyInfo>
</Signature>
XML;
    }

    /**
     * Busca un nodo por nombre local en todo el documento.
     */
    private function findNode(DOMDocument $dom, string $localName): ?DOMNode
    {
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query("//*[local-name()='{$localName}']");
        return $nodes->length > 0 ? $nodes->item(0) : null;
    }
}
