<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use App\Models\Compras\Comprobante_Proveedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resuelve el número de despacho (16) para cbte AFIP 066.
 */
final class LibroIvaDigitalDespachoImportacionSupport
{
    public static function desdeComprobanteProveedor(Comprobante_Proveedor $cp): string
    {
        $desdeLote = self::desdeImportacionGasto((int) $cp->id);
        if ($desdeLote !== '') {
            return $desdeLote;
        }

        return LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion(
            (string) ($cp->leyenda ?? ''),
        );
    }

    public static function desdeAnitaNroInterno(int $nroInterno): string
    {
        if ($nroInterno <= 0 || ! Schema::hasTable('comprobante_proveedor')) {
            return '';
        }

        $cp = Comprobante_Proveedor::query()
            ->where('anita_nro_interno', $nroInterno)
            ->first(['id', 'leyenda']);
        if ($cp === null) {
            return '';
        }

        return self::desdeComprobanteProveedor($cp);
    }

    public static function desdeLeyenda(?string $leyenda): string
    {
        return LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion($leyenda);
    }

    private static function desdeImportacionGasto(int $comprobanteProveedorId): string
    {
        if ($comprobanteProveedorId <= 0
            || ! Schema::hasTable('importacion_gasto')
            || ! Schema::hasTable('importacion_lote')
            || ! Schema::hasTable('lote')) {
            return '';
        }

        $despacho = DB::table('importacion_gasto as ig')
            ->join('importacion_lote as il', 'il.importacion_id', '=', 'ig.importacion_id')
            ->join('lote as l', 'l.id', '=', 'il.lote_id')
            ->where('ig.comprobante_proveedor_id', $comprobanteProveedorId)
            ->whereNotNull('l.numerodespacho')
            ->where('l.numerodespacho', '!=', '')
            ->orderBy('l.id')
            ->value('l.numerodespacho');

        return LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion(
            $despacho !== null ? (string) $despacho : '',
        );
    }
}
