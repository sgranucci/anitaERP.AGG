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
}
