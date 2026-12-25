<?php

namespace App\Support\Stock;

use App\Models\Stock\Depmae;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\Schema;

/**
 * Canal del depósito, el mismo corte Local / Fábrica de los artículos.
 * El stock por OT arma los grupos Locales y Fábrica con este dato.
 */
final class DepmaeCanalSupport
{
    public const LOCAL = 'LOCAL';

    public const FABRICA = 'FABRICA';

    private static ?bool $columnaDisponible = null;

    /** @var list<int>|null */
    private static ?array $idsLocales = null;

    /** @var array<int, bool> */
    private static array $esLocal = [];

    public static function columnaDisponible(): bool
    {
        if (self::$columnaDisponible === null) {
            self::$columnaDisponible = Schema::hasTable('depmae') && Schema::hasColumn('depmae', 'canal');
        }

        return self::$columnaDisponible;
    }

    /**
     * @return array<string, string>
     */
    public static function opciones(): array
    {
        return [
            self::LOCAL => 'Local',
            self::FABRICA => 'Fábrica',
        ];
    }

    public static function normalizar(?string $canal): string
    {
        $canal = strtoupper(trim((string) $canal));

        return array_key_exists($canal, self::opciones()) ? $canal : self::FABRICA;
    }

    public static function etiqueta(?string $canal): string
    {
        return self::opciones()[self::normalizar($canal)];
    }

    /**
     * @return list<int>
     */
    public static function idsLocales(): array
    {
        if (! self::columnaDisponible()) {
            return [];
        }
        if (self::$idsLocales === null) {
            self::$idsLocales = Depmae::query()
                ->where('canal', self::LOCAL)
                ->orderBy('id')
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->filter(static fn (int $id) => $id > 0)
                ->values()
                ->all();
        }

        return self::$idsLocales;
    }

    public static function esLocal(int $depositoId): bool
    {
        if ($depositoId <= 0 || ! self::columnaDisponible()) {
            return false;
        }
        if (! array_key_exists($depositoId, self::$esLocal)) {
            self::$esLocal[$depositoId] = Depmae::query()
                ->whereKey($depositoId)
                ->where('canal', self::LOCAL)
                ->exists();
        }

        return self::$esLocal[$depositoId];
    }

    /**
     * El depósito elegido en un local queda en canal Local.
     */
    public static function marcarComoLocal(int $depositoId): void
    {
        if (! EntornoEmpresaSupport::esFerli() || $depositoId <= 0 || ! self::columnaDisponible()) {
            return;
        }

        $deposito = Depmae::query()->find($depositoId);
        if ($deposito === null || (string) $deposito->canal === self::LOCAL) {
            return;
        }

        $deposito->canal = self::LOCAL;
        $deposito->save();
        self::$esLocal[$depositoId] = true;
        self::$idsLocales = null;
    }
}
