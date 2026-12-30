<?php

namespace App\Support\Contable\LibroIvaDigital;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * V09: "lleva IVA", alícuota esperada e importe mínimo de conceptos de gasto y cuentas de gasto
 * (tabla libro_iva_config_gasto). Los conceptos valen para todas las empresas (empresa_id 0);
 * las cuentas, para su empresa.
 */
final class LibroIvaConfigGastoSupport
{
    public const ALICUOTAS = ['21' => '21%', '10.5' => '10,5%', '27' => '27%', '5' => '5%', '2.5' => '2,5%'];

    /**
     * @return array{lleva_iva: bool, alicuota_esperada: ?string, importe_minimo: ?string}
     */
    public static function deConcepto(?int $conceptoGastoId): array
    {
        $fila = $conceptoGastoId
            ? DB::table('libro_iva_config_gasto')->where('conceptogasto_id', $conceptoGastoId)->whereNull('cuentacontable_codigo')
                ->where('activo', 1)->orderBy('empresa_id')->first()
            : null;

        return self::valores($fila);
    }

    /**
     * @return array{lleva_iva: bool, alicuota_esperada: ?string, importe_minimo: ?string}
     */
    public static function deCuenta(?int $empresaId, ?string $codigo): array
    {
        $codigo = LibroIvaValidacionGrabacionSupport::normalizarCodigo($codigo);
        $fila = $empresaId && $codigo !== ''
            ? DB::table('libro_iva_config_gasto')->where('empresa_id', $empresaId)->where('cuentacontable_codigo', $codigo)->where('activo', 1)->first()
            : null;

        return self::valores($fila);
    }

    public static function guardarConcepto(int $conceptoGastoId, Request $request): void
    {
        if ($conceptoGastoId <= 0 || ! $request->has('lid_lleva_iva')) {
            return;
        }
        DB::table('libro_iva_config_gasto')->where('conceptogasto_id', $conceptoGastoId)->whereNull('cuentacontable_codigo')->delete();
        if ($request->boolean('lid_lleva_iva')) {
            DB::table('libro_iva_config_gasto')->insert(self::fila($request) + [
                'empresa_id' => 0,
                'conceptogasto_id' => $conceptoGastoId,
                'cuentacontable_codigo' => null,
            ]);
        }
    }

    public static function guardarCuenta(int $empresaId, ?string $codigo, Request $request): void
    {
        $codigo = LibroIvaValidacionGrabacionSupport::normalizarCodigo($codigo);
        if ($empresaId <= 0 || $codigo === '' || ! $request->has('lid_lleva_iva')) {
            return;
        }
        DB::table('libro_iva_config_gasto')->where('empresa_id', $empresaId)->where('cuentacontable_codigo', $codigo)->delete();
        if ($request->boolean('lid_lleva_iva')) {
            DB::table('libro_iva_config_gasto')->insert(self::fila($request) + [
                'empresa_id' => $empresaId,
                'conceptogasto_id' => null,
                'cuentacontable_codigo' => $codigo,
            ]);
        }
    }

    private static function fila(Request $request): array
    {
        $alicuota = (string) $request->input('lid_alicuota_esperada', '');
        $minimo = trim((string) $request->input('lid_importe_minimo', ''));

        return [
            'lleva_iva' => true,
            'alicuota_esperada' => array_key_exists($alicuota, self::ALICUOTAS) ? (float) $alicuota : null,
            'importe_minimo' => $minimo !== '' ? max(0, \App\Support\Contable\MontoEsArSupport::parse($minimo)) : null,
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private static function valores(?object $fila): array
    {
        if ($fila === null || ! $fila->lleva_iva) {
            return ['lleva_iva' => false, 'alicuota_esperada' => null, 'importe_minimo' => null];
        }

        return [
            'lleva_iva' => true,
            'alicuota_esperada' => $fila->alicuota_esperada !== null ? rtrim(rtrim(number_format((float) $fila->alicuota_esperada, 2, '.', ''), '0'), '.') : null,
            'importe_minimo' => $fila->importe_minimo !== null ? number_format((float) $fila->importe_minimo, 2, '.', '') : null,
        ];
    }
}
