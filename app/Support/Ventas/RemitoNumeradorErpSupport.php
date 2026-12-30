<?php

namespace App\Support\Ventas;

use App\Models\Configuracion\Empresa;
use App\Models\Ventas\Puntoventa;
use App\Support\Configuracion\SistemaNumeradorSupport;
use Illuminate\Support\Facades\DB;

/**
 * Numerador de remitos propio del ERP (sistema_numerador 'ventas.remito.{tipo}.{letra}.{sucursal}').
 * Con la fila activa y numera_en_erp no se reserva en compemis/numerador de Anita.
 * Solo vale si nadie emite remitos de esa sucursal desde Anita: la serie es una sola.
 *
 * La serie es por sucursal, no por empresa (en Anita también era una sola clave de
 * compemis): la fila vive en la empresa ancla y el piso mira todos los PV con ese código.
 */
final class RemitoNumeradorErpSupport
{
    public const CODIGO_PREFIX = 'ventas.remito.';

    public static function codigo(string $tipo, string $letra, string $sucursal): string
    {
        return self::CODIGO_PREFIX
            .strtoupper(trim($tipo)).'.'
            .strtoupper(trim($letra)).'.'
            .self::sucursalNormalizada($sucursal);
    }

    /**
     * Próximo número del ERP, o null si la sucursal sigue numerando en Anita.
     */
    public static function reservarSiHabilitado(string $tipo, string $letra, string $sucursal): ?int
    {
        $suc = self::sucursalNormalizada($sucursal);
        if ($suc === '') {
            return null;
        }

        $codigo = self::codigo($tipo, $letra, $suc);
        $empresaId = self::empresaAnclaId();
        if (! SistemaNumeradorSupport::numeraEnErp($codigo, $empresaId)) {
            return null;
        }

        $puntoventaIds = self::puntoventaIdsSucursal($suc);
        $tipoRemito = strtoupper(trim($tipo));
        $letraRemito = strtoupper(trim($letra));

        return SistemaNumeradorSupport::reservarAutonomoSiNumeraEnErp(
            $codigo,
            $empresaId,
            self::ultimoGrabado($puntoventaIds, $tipoRemito, $letraRemito),
            static fn (int $numero): bool => self::numeroOcupado($puntoventaIds, $tipoRemito, $letraRemito, $numero),
        );
    }

    public static function sucursalNormalizada(string $sucursal): string
    {
        $suc = trim($sucursal);
        if ($suc !== '' && ctype_digit($suc)) {
            $suc = ltrim($suc, '0');

            return $suc === '' ? '0' : $suc;
        }

        return $suc;
    }

    public static function empresaAnclaId(): int
    {
        return (int) (Empresa::query()->orderBy('id')->value('id') ?: 1);
    }

    /**
     * @return list<int>
     */
    private static function puntoventaIdsSucursal(string $sucursal): array
    {
        return Puntoventa::query()
            ->get(['id', 'codigo'])
            ->filter(fn (Puntoventa $pv): bool => self::sucursalNormalizada((string) $pv->codigo) === $sucursal)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $puntoventaIds
     */
    private static function ultimoGrabado(array $puntoventaIds, string $tipo, string $letra): int
    {
        if ($puntoventaIds === []) {
            return 0;
        }

        return max(
            (int) DB::table('remito')
                ->whereIn('puntoventa_id', $puntoventaIds)
                ->where('tipocomprobante', $tipo)
                ->where('letra', $letra)
                ->max('numero'),
            (int) DB::table('venta')
                ->whereIn('puntoventaremito_id', $puntoventaIds)
                ->max('numeroremito'),
        );
    }

    /**
     * @param  list<int>  $puntoventaIds
     */
    private static function numeroOcupado(array $puntoventaIds, string $tipo, string $letra, int $numero): bool
    {
        if ($puntoventaIds === []) {
            return false;
        }

        return DB::table('remito')
            ->whereIn('puntoventa_id', $puntoventaIds)
            ->where('tipocomprobante', $tipo)
            ->where('letra', $letra)
            ->where('numero', $numero)
            ->exists()
            || DB::table('venta')
                ->whereIn('puntoventaremito_id', $puntoventaIds)
                ->where('numeroremito', $numero)
                ->exists();
    }
}
