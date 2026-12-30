<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Models\Stock\Depmae;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Schema;

/**
 * Ferli: depósitos no vendibles (ej. Pares en donación) quedan fuera del saldo de picking/venta.
 */
final class DepmaeDisponibleVentaSupport
{
    private static ?bool $columnaDisponible = null;

    /** @var list<int>|null */
    private static ?array $idsNoVendibles = null;

    /** @var array<int, bool> */
    private static array $esVendible = [];

    public static function columnaDisponible(): bool
    {
        if (self::$columnaDisponible === null) {
            self::$columnaDisponible = EntornoEmpresaSupport::esFerli()
                && Schema::hasTable('depmae')
                && Schema::hasColumn('depmae', 'disponible_venta');
        }

        return self::$columnaDisponible;
    }

    /**
     * @return list<int>
     */
    public static function idsNoVendibles(): array
    {
        if (! self::columnaDisponible()) {
            return [];
        }
        if (self::$idsNoVendibles === null) {
            self::$idsNoVendibles = Depmae::query()
                ->where('disponible_venta', false)
                ->orderBy('id')
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->values()
                ->all();
        }

        return self::$idsNoVendibles;
    }

    public static function esVendible(int $depositoId): bool
    {
        if ($depositoId <= 0 || ! self::columnaDisponible()) {
            return true;
        }
        if (! array_key_exists($depositoId, self::$esVendible)) {
            $valor = Depmae::query()->whereKey($depositoId)->value('disponible_venta');
            self::$esVendible[$depositoId] = $valor === null ? true : (bool) $valor;
        }

        return self::$esVendible[$depositoId];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Stock\Depmae>|\Illuminate\Database\Query\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Stock\Depmae>|\Illuminate\Database\Query\Builder
     */
    public static function aplicarSoloVendibles($query)
    {
        if (! self::columnaDisponible()) {
            return $query;
        }

        return $query->where(function ($q) {
            $q->where('disponible_venta', true)->orWhereNull('disponible_venta');
        });
    }
}
