<?php

declare(strict_types=1);

namespace App\Support\Ventas\FacturacionLocal;

use App\Models\Caja\Cuentacaja;
use App\Models\Caja\Usocuentacaja;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Uso de cuenta de caja «REX» (cobro remito externo: solo efectivo).
 */
final class FacturacionLocalRexUsoCuentacajaSupport
{
    public static function nombre(): string
    {
        return trim((string) config('facturacion_local.usocuentacaja_rex_nombre', 'REX')) ?: 'REX';
    }

    public static function resolverId(): ?int
    {
        $configured = config('facturacion_local.usocuentacaja_rex_id');
        if ($configured !== null && $configured !== '' && (int) $configured > 0) {
            return (int) $configured;
        }

        if (! Schema::hasTable('usocuentacaja')) {
            return null;
        }

        $id = Usocuentacaja::query()->where('nombre', self::nombre())->value('id');

        return $id ? (int) $id : null;
    }

    public static function asegurarId(): int
    {
        $id = self::resolverId();
        if ($id !== null && $id > 0) {
            return $id;
        }

        $uso = Usocuentacaja::query()->firstOrCreate(
            ['nombre' => self::nombre()],
            ['nombre' => self::nombre()]
        );

        return (int) $uso->id;
    }

    /**
     * Cuentas del uso REX (efectivo), opc. filtradas por empresa y/o IDs del local.
     *
     * @param  list<int>|null  $soloIds
     * @return Collection<int, Cuentacaja>
     */
    public static function cuentas(?int $empresaId = null, ?array $soloIds = null): Collection
    {
        $usoId = self::resolverId();
        if ($usoId === null || $usoId <= 0 || ! Schema::hasTable('cuentacaja')) {
            return collect();
        }

        $q = Cuentacaja::query()
            ->operativa()
            ->whereHas('usocuentacajas', static fn ($r) => $r->whereKey($usoId))
            ->orderBy('codigo');

        if ($empresaId !== null && $empresaId > 0) {
            $q->paraEmpresa($empresaId);
        }
        if ($soloIds !== null) {
            if ($soloIds === []) {
                return collect();
            }
            $q->whereIn('id', $soloIds);
        }

        return $q->get();
    }
}
