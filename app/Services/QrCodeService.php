<?php

declare(strict_types=1);

namespace App\Services;

final class QrCodeService
{
    private const ALIGNMENT_PATTERNS = [
        1 => [],
        2 => [6, 18],
        3 => [6, 22],
        4 => [6, 26],
        5 => [6, 30],
        6 => [6, 34],
        7 => [6, 22, 38],
        8 => [6, 24, 42],
        9 => [6, 26, 46],
        10 => [6, 28, 50],
        11 => [6, 30, 54],
        12 => [6, 32, 58],
        13 => [6, 34, 62],
        14 => [6, 26, 46, 66],
        15 => [6, 26, 48, 70],
        16 => [6, 26, 50, 74],
        17 => [6, 30, 54, 78],
        18 => [6, 30, 56, 82],
        19 => [6, 30, 58, 86],
        20 => [6, 34, 62, 90],
    ];

    private const FORMAT_INFO = [
        0x5412, 0x5125, 0x5E7C, 0x5B4B, 0x45F9, 0x40CE, 0x4F97, 0x4AA0,
        0x77C4, 0x72F3, 0x7DAA, 0x789D, 0x662F, 0x6318, 0x6C41, 0x6976,
        0x1689, 0x13BE, 0x1CE7, 0x19D0, 0x0762, 0x0255, 0x0D0C, 0x083B,
        0x355F, 0x3068, 0x3F31, 0x3A06, 0x24B4, 0x2183, 0x2EDA, 0x2BED,
    ];

    private const EC_CODEWORDS = [
        1 => [7, 10, 13, 17],
        2 => [10, 16, 22, 28],
        3 => [15, 26, 36, 44],
        4 => [20, 36, 52, 64],
        5 => [26, 48, 72, 88],
        6 => [34, 64, 96, 112],
        7 => [42, 88, 112, 128],
        8 => [48, 110, 144, 168],
        9 => [60, 130, 172, 216],
        10 => [72, 156, 200, 240],
    ];

    private array $modules = [];
    private array $isFunction = [];
    private int $version;
    private int $size;

    public function getMatrix(string $data): array
    {
        $this->version = $this->getVersion(strlen($data));
        $this->size = $this->version * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->isFunction = array_fill(0, $this->size, array_fill(0, $this->size, false));

        $this->placeFunctionPatterns();
        $dataBits = $this->encodeData($data);
        $this->placeDataModules($dataBits);
        $this->applyBestMask();

        return ['modules' => $this->modules, 'size' => $this->size];
    }

    public function generateSvg(string $data, int $moduleSize = 8, string $foreground = '#000000', string $background = '#FFFFFF'): string
    {
        $this->version = $this->getVersion(strlen($data));
        $this->size = $this->version * 4 + 17;
        $this->modules = array_fill(0, $this->size, array_fill(0, $this->size, false));
        $this->isFunction = array_fill(0, $this->size, array_fill(0, $this->size, false));

        $this->placeFunctionPatterns();
        $dataBits = $this->encodeData($data);
        $this->placeDataModules($dataBits);
        $this->applyBestMask();

        $svgSize = $this->size * $moduleSize + 4;
        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $svg .= '<svg xmlns="http://www.w3.org/2000/svg" width="' . $svgSize . '" height="' . $svgSize . '" viewBox="0 0 ' . $svgSize . ' ' . $svgSize . '">' . "\n";
        $svg .= '  <rect width="' . $svgSize . '" height="' . $svgSize . '" fill="' . $background . '"/>' . "\n";

        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->modules[$y][$x]) {
                    $svg .= '  <rect x="' . ($x * $moduleSize + 2) . '" y="' . ($y * $moduleSize + 2) . '" width="' . $moduleSize . '" height="' . $moduleSize . '" fill="' . $foreground . '"/>' . "\n";
                }
            }
        }

        $svg .= '</svg>';
        return $svg;
    }

    public function generateToFile(string $data, string $path, int $moduleSize = 8): string
    {
        $svg = $this->generateSvg($data, $moduleSize);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($path, $svg);
        return $path;
    }

    /**
     * Genera QR para una factura.
     * Datos: RUC|NumeroFactura|FechaEmision|Total|CUFE
     * Conforme a §9.4 de la F-Tecnica.
     */
    public function generateForInvoice(array $invoice, array $settings, string $cufe = ''): string
    {
        $qrData = $this->buildQrString($invoice, $settings, $cufe);

        $invoiceNumber = $invoice['invoice_number'] ?? '';

        $dir = dirname(__DIR__, 2) . '/storage/qr';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = 'qr_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $invoiceNumber) . '_' . time() . '.svg';
        $path = $dir . '/' . $filename;

        return $this->generateToFile($qrData, $path);
    }

    /**
     * Construye el string del QR para la factura (§9.4).
     * Formato: RUC|NumeroFactura|FechaEmision|Total|CUFE
     */
    public function buildQrString(array $invoice, array $settings, string $cufe = ''): string
    {
        $companyRuc = $settings['company_ruc'] ?? '';
        $invoiceNumber = $invoice['invoice_number'] ?? '';
        $issueDate = $invoice['issue_date'] ?? date('Y-m-d');
        $total = number_format((float) ($invoice['total'] ?? 0), 2, '.', '');

        return "{$companyRuc}|{$invoiceNumber}|{$issueDate}|{$total}|{$cufe}";
    }

    private function getVersion(int $dataLength): int
    {
        for ($v = 1; $v <= 20; $v++) {
            $capacity = $this->getCapacity($v);
            if ($dataLength <= $capacity) {
                return $v;
            }
        }
        return 20;
    }

    private function getCapacity(int $version): int
    {
        $totalBits = (4 * $version + 17) * (4 * $version + 17);
        $funcBits = 31 + (int) ($version >= 2 ? 36 : 0);
        $funcBits += ($version - 1) * 8;
        $dataBits = $totalBits - $funcBits;
        return (int) ($dataBits * 0.7 / 8);
    }

    private function placeFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            for ($j = 0; $j < $this->size; $j++) {
                $this->isFunction[$i][$j] = false;
            }
        }

        $finderPattern = [
            [1,1,1,1,1,1,1],
            [1,0,0,0,0,0,1],
            [1,0,1,1,1,0,1],
            [1,0,1,1,1,0,1],
            [1,0,1,1,1,0,1],
            [1,0,0,0,0,0,1],
            [1,1,1,1,1,1,1],
        ];

        $this->placeFinderPatternAt(0, 0, $finderPattern);
        $this->placeFinderPatternAt($this->size - 7, 0, $finderPattern);
        $this->placeFinderPatternAt(0, $this->size - 7, $finderPattern);

        $this->placeAlignmentPattern();

        for ($i = 8; $i < $this->size - 8; $i++) {
            $this->modules[6][$i] = ($i % 2) === 0;
            $this->isFunction[6][$i] = true;
            $this->modules[$i][6] = ($i % 2) === 0;
            $this->isFunction[$i][6] = true;
        }

        for ($y = 0; $y < 7; $y++) {
            for ($x = 0; $x < 7; $x++) {
                $this->setFunctionModule($y, $x, (bool) $finderPattern[$y][$x]);
                $this->setFunctionModule($y, $this->size - 1 - $x, (bool) $finderPattern[$y][$x]);
                $this->setFunctionModule($this->size - 1 - $y, $x, (bool) $finderPattern[$y][$x]);
            }
        }

        for ($y = 0; $y < 8; $y++) {
            $this->setFunctionModule($y, 7, false);
            $this->setFunctionModule($this->size - 1 - $y, 7, false);
            $this->setFunctionModule(7, $y, false);
            $this->setFunctionModule(7, $this->size - 1 - $y, false);
        }

        $this->setFunctionModule(8, 8, true);
        $this->setFunctionModule(0, 8, true);
        $this->setFunctionModule($this->size - 1, 8, true);
        $this->setFunctionModule(8, 0, true);
        $this->setFunctionModule(8, $this->size - 1, true);
        $this->setFunctionModule($this->size - 8, 8, true);
        $this->setFunctionModule($this->size - 7, 8, true);
        $this->setFunctionModule(8, $this->size - 8, true);
        $this->setFunctionModule(8, $this->size - 7, true);
    }

    private function placeFinderPatternAt(int $row, int $col, array $pattern): void
    {
        for ($y = 0; $y < 7; $y++) {
            for ($x = 0; $x < 7; $x++) {
                $set = (bool) $pattern[$y][$x];
                $this->setFunctionModule($row + $y, $col + $x, $set);
            }
        }
        for ($y = -1; $y <= 7; $y++) {
            $this->setFunctionModule($row + $y, $col - 1, false);
            $this->setFunctionModule($row + $y, $col + 7, false);
        }
        for ($x = -1; $x <= 7; $x++) {
            $this->setFunctionModule($row - 1, $col + $x, false);
            $this->setFunctionModule($row + 7, $col + $x, false);
        }
    }

    private function placeAlignmentPattern(): void
    {
        if (!isset(self::ALIGNMENT_PATTERNS[$this->version]) || empty(self::ALIGNMENT_PATTERNS[$this->version])) {
            return;
        }
        $positions = self::ALIGNMENT_PATTERNS[$this->version];
        foreach ($positions as $i) {
            if ($i >= $this->size) {
                continue;
            }
            foreach ($positions as $j) {
                if ($j >= $this->size) {
                    continue;
                }
                if ($this->isFunction[$i][$j]) {
                    continue;
                }
                for ($y = -2; $y <= 2; $y++) {
                    for ($x = -2; $x <= 2; $x++) {
                        $set = max(abs($y), abs($x)) !== 1;
                        $this->setFunctionModule($i + $y, $j + $x, $set);
                    }
                }
            }
        }
    }

    private function setFunctionModule(int $row, int $col, bool $value): void
    {
        if ($row >= 0 && $row < $this->size && $col >= 0 && $col < $this->size) {
            $this->modules[$row][$col] = $value;
            $this->isFunction[$row][$col] = true;
        }
    }

    private function encodeData(string $data): array
    {
        $bytes = array_values(unpack('C*', $data));
        $dataBits = [];
        foreach ($bytes as $byte) {
            for ($i = 7; $i >= 0; $i--) {
                $dataBits[] = ($byte >> $i) & 1;
            }
        }

        $totalModules = $this->size * $this->size;
        $funcCount = 0;
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    $funcCount++;
                }
            }
        }
        $maxBits = $totalModules - $funcCount;

        $ecLevel = 1;
        $ecPerBlock = self::EC_CODEWORDS[$this->version][$ecLevel] ?? 7;

        $totalCodewords = (int) ceil($maxBits / 8);
        $dataCodewords = max(1, $totalCodewords - $ecPerBlock);

        $modeIndicator = [0, 1, 0, 0];
        $charCountBits = $this->version <= 9 ? 8 : 16;
        $charCount = [];
        $len = count($bytes);
        for ($i = $charCountBits - 1; $i >= 0; $i--) {
            $charCount[] = ($len >> $i) & 1;
        }

        $result = array_merge($modeIndicator, $charCount, $dataBits);

        $terminatorLength = min(4, $maxBits - count($result));
        for ($i = 0; $i < $terminatorLength; $i++) {
            $result[] = 0;
        }

        while (count($result) % 8 !== 0) {
            $result[] = 0;
        }

        $padBytes = [0xEC, 0x11];
        $padIndex = 0;
        while (count($result) < $maxBits) {
            $padByte = $padBytes[$padIndex % 2];
            for ($i = 7; $i >= 0; $i--) {
                $result[] = ($padByte >> $i) & 1;
            }
            $padIndex++;
        }

        $dataBytes = [];
        for ($i = 0; $i < count($result) && $i < $maxBits; $i += 8) {
            $byte = 0;
            for ($j = 0; $j < 8 && ($i + $j) < count($result); $j++) {
                $byte = ($byte << 1) | $result[$i + $j];
            }
            $dataBytes[] = $byte;
        }

        $ecBytes = $this->reedSolomonEncode($dataBytes, $ecPerBlock);
        $allBytes = array_merge($dataBytes, $ecBytes);

        $allBits = [];
        foreach ($allBytes as $byte) {
            for ($i = 7; $i >= 0; $i--) {
                $allBits[] = ($byte >> $i) & 1;
            }
        }

        while (count($allBits) < $maxBits) {
            $allBits[] = 0;
        }

        return array_slice($allBits, 0, $maxBits);
    }

    private function reedSolomonEncode(array $data, int $ecCount): array
    {
        $gen = $this->reedSolomonGenerator($ecCount);
        $result = array_fill(0, $ecCount, 0);

        foreach ($data as $byte) {
            $factor = ($byte + $result[0]) % 255;
            array_shift($result);
            $result[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $ecCount; $i++) {
                    $result[$i] ^= self::gfMultiply($gen[$i + 1], $factor);
                }
            }
        }

        return $result;
    }

    private function reedSolomonGenerator(int $degree): array
    {
        $coefficients = array_fill(0, $degree + 1, 0);
        $coefficients[0] = 1;

        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = $degree; $j >= 1; $j--) {
                $coefficients[$j] = $coefficients[$j] ^ self::gfMultiply($coefficients[$j - 1], $root);
            }
            $root = self::gfMultiply($root, 2);
        }

        return $coefficients;
    }

    private static function gfMultiply(int $a, int $b): int
    {
        $result = 0;
        for ($i = 0; $i < 8; $i++) {
            if ($b & 1) {
                $result ^= $a;
            }
            $hi = $a & 0x80;
            $a = ($a << 1) & 0xFF;
            if ($hi) {
                $a ^= 0x11D;
            }
            $b >>= 1;
        }
        return $result & 0xFF;
    }

    private function placeDataModules(array $bits): void
    {
        $bitIndex = 0;
        $right = $this->size - 1;

        while ($right >= 0) {
            if ($right === 6) {
                $right--;
            }

            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;

                    if ($x >= 0 && $x < $this->size && !$this->isFunction[$y][$x]) {
                        if ($bitIndex < count($bits)) {
                            $this->modules[$y][$x] = (bool) $bits[$bitIndex];
                            $bitIndex++;
                        }
                    }
                }
            }
            $right -= 2;
        }
    }

    private function applyBestMask(): void
    {
        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;

        for ($mask = 0; $mask < 8; $mask++) {
            $masked = $this->applyMask($mask);
            $this->writeFormatBits($masked, $mask);
            $penalty = $this->calculatePenalty($masked);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
            }
        }

        $this->modules = $this->applyMask($bestMask);
        $this->writeFormatBits($this->modules, $bestMask);
    }

    private function applyMask(int $mask): array
    {
        $result = $this->modules;
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }

                $invert = false;
                switch ($mask) {
                    case 0:
                        $invert = ($x + $y) % 2 === 0;
                        break;
                    case 1:
                        $invert = $y % 2 === 0;
                        break;
                    case 2:
                        $invert = $x % 3 === 0;
                        break;
                    case 3:
                        $invert = ($x + $y) % 3 === 0;
                        break;
                    case 4:
                        $invert = (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0;
                        break;
                    case 5:
                        $invert = ($x * $y) % 2 + ($x * $y) % 3 === 0;
                        break;
                    case 6:
                        $invert = (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0;
                        break;
                    case 7:
                        $invert = (($x + $y) % 2 + ($x * $y) % 3) % 2 === 0;
                        break;
                }

                if ($invert) {
                    $result[$y][$x] = !$result[$y][$x];
                }
            }
        }
        return $result;
    }

    private function writeFormatBits(array &$modules, int $mask): void
    {
        $data = $mask;
        $bits = [];
        for ($i = 14; $i >= 0; $i--) {
            $bits[] = ($data >> $i) & 1;
        }

        $remainder = $data;
        for ($i = 0; $i < 15; $i++) {
            $remainder = ($remainder << 1) ^ (($remainder >> 14) * 0x537);
        }
        $formatBits = (($data << 10) | ($remainder & 0x3FF)) ^ 0x5412;

        for ($i = 0; $i < 6; $i++) {
            $modules[8][$i] = (bool) (($formatBits >> (14 - $i)) & 1);
        }
        $modules[8][7] = (bool) (($formatBits >> 8) & 1);
        $modules[8][8] = (bool) (($formatBits >> 7) & 1);
        $modules[7][8] = (bool) (($formatBits >> 6) & 1);

        for ($i = 0; $i < 6; $i++) {
            $modules[5 - $i][8] = (bool) (($formatBits >> (5 - $i)) & 1);
        }

        for ($i = 0; $i < 8; $i++) {
            $modules[$this->size - 1 - $i][8] = (bool) (($formatBits >> $i) & 1);
        }

        for ($i = 0; $i < 7; $i++) {
            $modules[8][$this->size - 7 + $i] = (bool) (($formatBits >> (14 - $i)) & 1);
        }
    }

    private function calculatePenalty(array $modules): int
    {
        $penalty = 0;

        for ($y = 0; $y < $this->size; $y++) {
            $count = 1;
            for ($x = 1; $x < $this->size; $x++) {
                if ($modules[$y][$x] === $modules[$y][$x - 1]) {
                    $count++;
                    if ($count === 5) {
                        $penalty += 3;
                    } elseif ($count > 5) {
                        $penalty += 1;
                    }
                } else {
                    $count = 1;
                }
            }
        }

        for ($x = 0; $x < $this->size; $x++) {
            $count = 1;
            for ($y = 1; $y < $this->size; $y++) {
                if ($modules[$y][$x] === $modules[$y - 1][$x]) {
                    $count++;
                    if ($count === 5) {
                        $penalty += 3;
                    } elseif ($count > 5) {
                        $penalty += 1;
                    }
                } else {
                    $count = 1;
                }
            }
        }

        for ($y = 0; $y < $this->size - 1; $y++) {
            for ($x = 0; $x < $this->size - 1; $x++) {
                $c = $modules[$y][$x];
                if ($c === $modules[$y][$x + 1] && $c === $modules[$y + 1][$x] && $c === $modules[$y + 1][$x + 1]) {
                    $penalty += 3;
                }
            }
        }

        return $penalty;
    }
}
