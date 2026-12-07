<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Genera el Codigo Unico de Factura Electronica (CUFE)
 * conforme a la F-Tecnica v1.00 §6.1.
 *
 * Estructura del CUFE (64 caracteres):
 *   TipoDoc(2) + TipoRuc(1) + RUC(20) + DV(3) + Sucursal(4) +
 *   FechaEmision(8) + NroDF(10) + PtoFac(3) + TipoEmis(2) +
 *   Ambiente(1) + Seguridad(9) + DV_CUFE(1)
 */
final class CufeService
{
    /**
     * Calcula el digito verificador de un RUC panameno (mod 11).
     */
    public function calcularDvRuc(string $ruc): string
    {
        $clean = preg_replace('/[^0-9]/', '', $ruc);
        if ($clean === '' || strlen($clean) < 2) {
            return '00';
        }

        $weights = [4, 3, 2, 7, 6, 5, 4, 3, 2];
        $sum = 0;
        $len = strlen($clean);

        for ($i = 0; $i < $len - 1 && $i < count($weights); $i++) {
            $sum += (int) $clean[$i] * $weights[$i];
        }

        $remainder = $sum % 11;
        $dv = $remainder === 0 ? 0 : 11 - $remainder;

        if ($dv === 10) {
            return '29';
        }

        return str_pad((string) $dv, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Convierte letras del RUC a digitos numericos para el CUFE.
     * A -> 65 -> 5, B -> 66 -> 6, ..., Z -> 90 -> 0
     */
    private function rucToNumeric(string $ruc): string
    {
        $result = '';
        for ($i = 0; $i < strlen($ruc); $i++) {
            $ch = $ruc[$i];
            if (ctype_alpha($ch)) {
                $ascii = ord(strtoupper($ch));
                $result .= (string) ($ascii % 10);
            } else {
                $result .= $ch;
            }
        }
        return $result;
    }

    /**
     * Genera el CUFE completo de 64 caracteres.
     *
     * @param array{invoice_number: string, issue_date: string, tipo_documento: string, tipo_emision: string, branch_code: string, billing_point: string, security_code?: string} $invoice
     * @param array{company_ruc: string, company_tipo_ruc?: string, company_dv?: string, company_branch_code?: string} $settings
     */
    public function generar(array $invoice, array $settings): string
    {
        $tipoDoc = $this->normalizarTipoDocumento($invoice['tipo_documento'] ?? '01');
        $tipoRuc = $settings['company_tipo_ruc'] ?? '2';
        $ruc = $settings['company_ruc'] ?? '';
        $dv = $settings['company_dv'] ?? $this->calcularDvRuc($ruc);
        $sucursal = $invoice['branch_code'] ?? $settings['company_branch_code'] ?? '0001';

        $fechaRaw = $invoice['issue_date'] ?? date('Y-m-d');
        $fecha = str_replace('-', '', $fechaRaw);

        $nroDf = $this->extraerNumeroSecuencial($invoice['invoice_number'] ?? '');
        $puntoFac = $invoice['billing_point'] ?? '001';
        $tipoEmis = $this->normalizarTipoEmision($invoice['tipo_emision'] ?? '01');
        $seguridad = $invoice['security_code'] ?? $this->generarSecuenciaSeguridad();

        $rucNum = $this->rucToNumeric($ruc);
        $rucPadded = str_pad($rucNum, 20, '0', STR_PAD_LEFT);

        $dvClean = ltrim(trim(str_replace('-', '', $dv)), '0');
        $dvFormatted = '-' . $dvClean;

        $sucursalPadded = str_pad($sucursal, 4, '0', STR_PAD_LEFT);
        $nroDfPadded = str_pad($nroDf, 10, '0', STR_PAD_LEFT);
        $puntoFacPadded = str_pad($puntoFac, 3, '0', STR_PAD_LEFT);
        $seguridadPadded = str_pad($seguridad, 9, '0', STR_PAD_LEFT);

        $cufeSinDv = $tipoDoc . $tipoRuc . $rucPadded . $dvFormatted . $sucursalPadded
            . $fecha . $nroDfPadded . $puntoFacPadded . $tipoEmis
            . $seguridadPadded;

        $dvCufe = $this->calcularModulo10($cufeSinDv);

        return $cufeSinDv . $dvCufe;
    }

    /**
     * Calcula el digito verificador usando Modulo 10 (Algoritmo Luhn).
     */
    public function calcularModulo10(string $numero): string
    {
        $digits = [];
        for ($i = 0; $i < strlen($numero); $i++) {
            $ch = $numero[$i];
            if (ctype_digit($ch)) {
                $digits[] = (int) $ch;
            } elseif (ctype_alpha($ch)) {
                $ascii = ord(strtoupper($ch));
                $digits[] = $ascii % 10;
            }
        }

        $sum = 0;
        $alternate = false;
        for ($i = count($digits) - 1; $i >= 0; $i--) {
            $d = $digits[$i];
            if ($alternate) {
                $d *= 2;
                if ($d > 9) {
                    $d = (int) ($d / 10) + ($d % 10);
                }
            }
            $sum += $d;
            $alternate = !$alternate;
        }

        $remainder = $sum % 10;
        $dv = $remainder === 0 ? 0 : 10 - $remainder;

        return (string) $dv;
    }

    /**
     * Extrae el numero secuencial de la factura del numero de factura.
     * Ejemplo: FE-2026-00001 -> 00001
     */
    private function extraerNumeroSecuencial(string $numeroFactura): string
    {
        $parts = explode('-', $numeroFactura);
        $last = end($parts);
        return is_numeric($last) ? $last : '1';
    }

    /**
     * Genera una secuencia de seguridad aleatoria de 9 digitos.
     */
    public function generarSecuenciaSeguridad(): string
    {
        return str_pad((string) random_int(1, 999999999), 9, '0', STR_PAD_LEFT);
    }

    /**
     * Normaliza el tipo de documento a 2 digitos.
     */
    private function normalizarTipoDocumento(string $tipo): string
    {
        $map = [
            '01' => '01', '02' => '02', '03' => '03', '04' => '04',
            '05' => '05', '06' => '06', '07' => '07', '08' => '08',
            '09' => '09', '10' => '10',
            'factura' => '01', 'nota_credito' => '04', 'nota_debito' => '05',
        ];
        return $map[strtolower($tipo)] ?? '01';
    }

    /**
     * Normaliza el tipo de emision a 2 digitos.
     */
    private function normalizarTipoEmision(string $tipo): string
    {
        $map = [
            '01' => '01', '02' => '02', '03' => '03', '04' => '04',
            'previa_normal' => '01', 'previa_contingencia' => '02',
            'posterior_normal' => '03', 'posterior_contingencia' => '04',
        ];
        return $map[strtolower($tipo)] ?? '01';
    }
}
