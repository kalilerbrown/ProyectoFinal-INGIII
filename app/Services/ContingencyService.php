<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Servicio de Operacion en Contingencia (§2.6 F-Tecnica).
 *
 * Permite emitir facturas cuando hay problemas tecnicos
 * con la conexion al PAC. Las FE se almacenan firmadas
 * y se transmiten cuando se restaura la conexion.
 */
final class ContingencyService
{
    private const MAX_CONTINGENCY_HOURS = 72;

    /**
     * Verifica si el sistema esta en modo contingencia.
     */
    public function estaEnContingencia(): bool
    {
        $stateFile = $this->getStateFile();
        if (!file_exists($stateFile)) {
            return false;
        }

        $data = json_decode(file_get_contents($stateFile) ?: '{}', true);
        if (!is_array($data) || empty($data['activa'])) {
            return false;
        }

        $inicio = $data['inicio'] ?? '';
        if ($inicio === '') {
            return false;
        }

        $inicioTime = strtotime($inicio);
        if ($inicioTime === false) {
            return false;
        }

        $horasTranscurridas = (time() - $inicioTime) / 3600;
        if ($horasTranscurridas > self::MAX_CONTINGENCY_HOURS) {
            $this->desactivarContingencia('Tiempo excedido');
            return false;
        }

        return true;
    }

    /**
     * Activa el modo contingencia.
     */
    public function activar(string $motivo): void
    {
        $stateFile = $this->getStateFile();
        $data = [
            'activa' => true,
            'inicio' => date('Y-m-d\TH:i:s-05:00'),
            'motivo' => $motivo,
        ];
        file_put_contents($stateFile, json_encode($data, JSON_PRETTY_PRINT));
    }

    /**
     * Desactiva el modo contingencia.
     */
    public function desactivar(string $razon = ''): void
    {
        $stateFile = $this->getStateFile();
        if (file_exists($stateFile)) {
            unlink($stateFile);
        }
    }

    /**
     * Obtiene la informacion actual de contingencia.
     */
    public function getEstado(): ?array
    {
        $stateFile = $this->getStateFile();
        if (!file_exists($stateFile)) {
            return null;
        }

        $data = json_decode(file_get_contents($stateFile) ?: '{}', true);
        if (!is_array($data) || empty($data['activa'])) {
            return null;
        }

        $inicio = $data['inicio'] ?? '';
        $inicioTime = $inicio !== '' ? strtotime($inicio) : false;
        $horasTranscurridas = $inicioTime !== false ? round((time() - $inicioTime) / 3600, 1) : 0;

        return [
            'activa' => true,
            'inicio' => $inicio,
            'motivo' => $data['motivo'] ?? '',
            'horas_transcurridas' => $horasTranscurridas,
            'horas_restantes' => max(0, self::MAX_CONTINGENCY_HOURS - $horasTranscurridas),
        ];
    }

    /**
     * Obtiene las FE pendientes de transmision en contingencia.
     *
     * @return array<int, array{id: int, numero_fact: string, cufe: string|null, xml_path: string|null}>
     */
    public function getFacturasPendientes(\PDO $pdo): array
    {
        $stmt = $pdo->query(
            "SELECT id, numero_Fact, cufe, xml_path
             FROM facturas
             WHERE tipo_emision IN ('02', '04')
               AND status = 'emitido'
               AND cufe IS NOT NULL
             ORDER BY issue_date ASC"
        );
        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Marca una factura como transmitida.
     */
    public function marcarTransmitida(\PDO $pdo, int $facturaId): void
    {
        $stmt = $pdo->prepare(
            "UPDATE facturas SET tipo_emision = '01' WHERE id = :id AND tipo_emision IN ('02', '04')"
        );
        $stmt->execute(['id' => $facturaId]);
    }

    private function getStateFile(): string
    {
        return dirname(__DIR__, 2) . '/storage/contingency_state.json';
    }
}
