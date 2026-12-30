<?php

declare(strict_types=1);

namespace App\Support\Ventas\FacturacionLocal;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Búsqueda numérica del listado Facturas Local.
 *
 * Resolver los ids primero evita el OR con LIKE '%n%' y los EXISTS correlacionados
 * sobre todo `venta` (incidente 17/12/2026: ~63 s y ~275 millones de filas por consulta).
 */
final class FacturacionLocalFacturasBusquedaSupport
{
    /**
     * Con menos dígitos el número se busca exacto: «8» como parte del código o del CAE
     * traía ~27.000 ventas y escondía el comprobante buscado (28/12/2026).
     */
    private const DIGITOS_MINIMOS_PARCIAL = 4;

    /**
     * Separa lo tipeado en «N° factura»: 37848, 21-37848, B-21-37848 o FAC B-00021-00037848.
     *
     * @return array{letra: ?string, puntoventa: ?int, numero: int}|null
     */
    public static function partesComprobante(string $texto): ?array
    {
        $texto = strtoupper(trim($texto));
        if (! preg_match('/^(?:(?:[A-Z]{2,4}\s+)?(?:([A-Z])[\s-]*)?(\d{1,5})\s*-\s*)?(\d{1,10})$/', $texto, $m)) {
            return null;
        }

        $numero = (int) $m[3];
        if ($numero <= 0) {
            return null;
        }

        return [
            'letra' => $m[1] !== '' ? $m[1] : null,
            'puntoventa' => $m[2] !== '' ? (int) $m[2] : null,
            'numero' => $numero,
        ];
    }

    /**
     * Número exacto de comprobante. Un texto que no es un número no trae nada.
     *
     * @param  Builder<\App\Models\Ventas\Venta>  $query
     */
    public static function aplicarSoloNumero(Builder $query, string $texto): void
    {
        $partes = self::partesComprobante($texto);
        if ($partes === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('venta.numerocomprobante', $partes['numero']);

        if ($partes['puntoventa'] !== null) {
            $puntoventa = str_pad((string) $partes['puntoventa'], 5, '0', STR_PAD_LEFT);
            $query->where('venta.codigo', 'like', '%'.($partes['letra'] ?? '').'-'.$puntoventa.'-%');
        }
    }

    /**
     * @return list<int>
     */
    public static function idsVentaPorNumero(int $id, string $busqueda, string $numeroComprobantePadded): array
    {
        if ($id <= 0 || $busqueda === '') {
            return [];
        }

        $ids = [];
        $buscaParcial = strlen(ltrim($busqueda, '0')) >= self::DIGITOS_MINIMOS_PARCIAL;

        $ventaIds = DB::table('venta')
            ->where(function ($q) use ($id, $busqueda, $numeroComprobantePadded, $buscaParcial) {
                $q->where('id', $id)
                    ->orWhere('numerocomprobante', $id)
                    ->orWhere('codigo', 'like', '%-'.$numeroComprobantePadded);
                if ($buscaParcial) {
                    $q->orWhere('codigo', 'like', '%'.$busqueda.'%')
                        ->orWhere('cae', 'like', '%'.$busqueda.'%');
                }
            })
            ->pluck('id');
        foreach ($ventaIds as $ventaId) {
            $ids[(int) $ventaId] = true;
        }

        $cobranzaVentaId = DB::table('cobranza')->where('id', $id)->value('venta_id');
        if ((int) $cobranzaVentaId > 0) {
            $ids[(int) $cobranzaVentaId] = true;
        }

        $cajaVentaIds = DB::table('caja_movimiento')
            ->where('cobranza_id', $id)
            ->whereNotNull('venta_id')
            ->pluck('venta_id');
        foreach ($cajaVentaIds as $ventaId) {
            if ((int) $ventaId > 0) {
                $ids[(int) $ventaId] = true;
            }
        }

        return array_map('intval', array_keys($ids));
    }
}
