<?php

declare(strict_types=1);

namespace App\Services\Contable\CalendarioImpositivo;

use App\Models\Contable\Calendario_Impositivo_Config;
use Carbon\Carbon;

final class CalendarioImpositivoConfigService
{
    public function get(string $clave, ?string $default = null): ?string
    {
        $valor = Calendario_Impositivo_Config::query()->where('clave', $clave)->value('valor');

        return $valor !== null ? (string) $valor : $default;
    }

    public function set(string $clave, ?string $valor): void
    {
        Calendario_Impositivo_Config::query()->updateOrCreate(
            ['clave' => $clave],
            ['valor' => $valor],
        );
    }

    public function medirDesde(): ?Carbon
    {
        $v = $this->get('medir_desde');
        if (! $v) {
            return null;
        }

        try {
            return Carbon::parse($v)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function horasDia(): float
    {
        return (float) ($this->get('horas_dia', '8') ?: '8');
    }

    /** @return list<string> */
    public function alertasReferenteEmails(): array
    {
        $raw = (string) ($this->get('alertas_referente_emails', '') ?? '');
        $parts = preg_split('/[,;\s]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim(mb_strtolower($p));
            if ($p !== '' && filter_var($p, FILTER_VALIDATE_EMAIL)) {
                $out[] = $p;
            }
        }

        return array_values(array_unique($out));
    }

    public function presencialidadAplicaDesde(): string
    {
        return (string) ($this->get('presencialidad_aplica_desde', '2027-01') ?: '2027-01');
    }

    /**
     * @return array{
     *   base: array{desde: int, hasta: int},
     *   medio: array{desde: int, hasta: int},
     *   alto: array{desde: int, hasta: ?int}
     * }
     */
    public function presencialidadRangos(): array
    {
        return [
            'base' => $this->parseRango($this->get('presencialidad_rango_base', '0-1') ?: '0-1', 0, 1),
            'medio' => $this->parseRango($this->get('presencialidad_rango_medio', '2-3') ?: '2-3', 2, 3),
            'alto' => $this->parseRangoAlto($this->get('presencialidad_rango_alto', '4+') ?: '4+'),
        ];
    }

    /** @return array{desde: int, hasta: int} */
    private function parseRango(string $raw, int $defDesde, int $defHasta): array
    {
        if (preg_match('/^\s*(\d+)\s*-\s*(\d+)\s*$/', $raw, $m)) {
            return ['desde' => (int) $m[1], 'hasta' => (int) $m[2]];
        }

        return ['desde' => $defDesde, 'hasta' => $defHasta];
    }

    /** @return array{desde: int, hasta: ?int} */
    private function parseRangoAlto(string $raw): array
    {
        if (preg_match('/^\s*(\d+)\s*\+\s*$/', $raw, $m)) {
            return ['desde' => (int) $m[1], 'hasta' => null];
        }
        if (preg_match('/^\s*(\d+)\s*-\s*(\d+)\s*$/', $raw, $m)) {
            return ['desde' => (int) $m[1], 'hasta' => (int) $m[2]];
        }

        return ['desde' => 4, 'hasta' => null];
    }
}
