<?php

namespace App\Support\Compras;

use App\Models\Compras\Tipotransaccion_Compra;
use Illuminate\Support\Facades\DB;

/**
 * Numeración correlativa automática para comprobantes internos de proveedor (p. ej. NDA / NCA).
 */
final class TipotransaccionCompraNumeracionAutomaticaSupport
{
    public const SI = 'S';

    public const NO = 'N';

    public const LETRA_DEFAULT = 'X';

    public const SUCURSAL_DEFAULT = 0;

    public static function esAutomaticaDesdeTipo(?Tipotransaccion_Compra $tipo): bool
    {
        if ($tipo === null) {
            return false;
        }

        return (bool) ($tipo->numeracion_automatica ?? false);
    }

    public static function esAutomaticaDesdeTipoId(int $tipoId): bool
    {
        if ($tipoId <= 0) {
            return false;
        }

        return (bool) Tipotransaccion_Compra::query()
            ->whereKey($tipoId)
            ->value('numeracion_automatica');
    }

    /**
     * Mapa id → S|N para el formulario de comprobante de proveedor.
     *
     * @param  iterable<int, object{id?: mixed, numeracion_automatica?: mixed}>  $tipos
     * @return array<int, string>
     */
    public static function mapaDesdeColeccion(iterable $tipos): array
    {
        $out = [];
        foreach ($tipos as $tipo) {
            $id = (int) ($tipo->id ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[$id] = ! empty($tipo->numeracion_automatica) ? self::SI : self::NO;
        }

        return $out;
    }

    /**
     * Próximo número correlativo para (empresa, tipo, sucursal).
     * Incluye registros soft-deleted para evitar colisiones con índices únicos.
     */
    public static function siguienteNumero(
        int $empresaId,
        int $tipoId,
        int $sucursal = self::SUCURSAL_DEFAULT
    ): int {
        $max = DB::table('comprobante_proveedor')
            ->where('empresa_id', $empresaId)
            ->where('tipotransaccion_compra_id', $tipoId)
            ->where('sucursal', $sucursal)
            ->max('numerocomprobante');

        return ((int) $max) + 1;
    }
}
