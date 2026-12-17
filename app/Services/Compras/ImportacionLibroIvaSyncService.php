<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Models\Compras\Importacion;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sincroniza datos de la carpeta hacia libro_iva_importacion_bien (cbte 066).
 */
class ImportacionLibroIvaSyncService
{
    /**
     * @param  array{
     *   fecha?: string,
     *   fecha_oficializacion?: string,
     *   despacho?: string,
     *   importe?: float,
     *   importe_total?: float,
     *   neto_gravado?: float,
     *   iva?: float,
     *   impuesto_liquidado?: float,
     *   alicuota_lid?: string,
     *   codigo_moneda?: string,
     *   tipo_cambio?: float,
     *   codigo_operacion?: string,
     *   observacion?: string,
     *   cuit_despachante?: string,
     *   razon_social?: string
     * }  $datos
     */
    public function sincronizarBien(Importacion $importacion, array $datos): bool
    {
        if (! Schema::hasTable('libro_iva_importacion_bien')) {
            return false;
        }

        $despacho = LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion(
            (string) ($datos['despacho']
                ?? $importacion->lotes()->value('numerodespacho')
                ?? $importacion->codigo
                ?? '')
        );
        if ($despacho === '') {
            return false;
        }

        $fecha = (string) ($datos['fecha_oficializacion'] ?? $datos['fecha'] ?? '');
        if ($fecha === '') {
            $fecha = optional($importacion->fecha_nacionalizacion)->format('Y-m-d')
                ?? optional($importacion->fecha_apertura)->format('Y-m-d')
                ?? '';
        }
        if ($fecha === '') {
            return false;
        }

        $importeTotal = (float) ($datos['importe_total'] ?? $datos['importe'] ?? 0);
        $impuesto = (float) ($datos['impuesto_liquidado'] ?? $datos['iva'] ?? 0);
        $tasa = 21.0;
        $alicuotaLid = LibroIvaDigitalMapeosSupport::codigoAlicuotaLid($tasa);
        if (! empty($datos['alicuota_lid'])) {
            $alicuotaLid = str_pad(preg_replace('/\D+/', '', (string) $datos['alicuota_lid']) ?: '5', 4, '0', STR_PAD_LEFT);
        }
        $neto = array_key_exists('neto_gravado', $datos)
            ? (float) $datos['neto_gravado']
            : ($impuesto > 0.0001 ? round($impuesto / ($tasa / 100), 2) : 0.0);

        $payload = [
            'updated_at' => now(),
        ];

        $map = [
            'empresa_id' => $importacion->empresa_id,
            'fecha_oficializacion' => $fecha,
            'despacho' => $despacho,
            'importe_total' => $importeTotal,
            'neto_gravado' => $neto,
            'alicuota_lid' => $alicuotaLid,
            'impuesto_liquidado' => $impuesto,
            'codigo_operacion' => (string) ($datos['codigo_operacion'] ?? ' '),
            'codigo_moneda' => LibroIvaDigitalMapeosSupport::codigoMonedaAfip(
                (string) ($datos['codigo_moneda'] ?? 'PES')
            ),
            'tipo_cambio' => (float) ($datos['tipo_cambio'] ?? 1),
            'observacion' => $datos['observacion'] ?? null,
            'importacion_id' => $importacion->id,
        ];

        foreach ($map as $columna => $valor) {
            if (Schema::hasColumn('libro_iva_importacion_bien', $columna)) {
                $payload[$columna] = $valor;
            }
        }

        // Columnas legacy opcionales (si existen en algún entorno).
        foreach ([
            'fecha' => $fecha,
            'importe' => $importeTotal,
            'iva' => $impuesto,
            'cuit_despachante' => $datos['cuit_despachante'] ?? null,
            'razon_social' => $datos['razon_social'] ?? null,
        ] as $columna => $valor) {
            if ($valor === null || ! Schema::hasColumn('libro_iva_importacion_bien', $columna)) {
                continue;
            }
            $payload[$columna] = $valor;
        }

        $existeId = null;
        if (Schema::hasColumn('libro_iva_importacion_bien', 'importacion_id')) {
            $existeId = DB::table('libro_iva_importacion_bien')
                ->where('importacion_id', $importacion->id)
                ->value('id');
        }
        if ($existeId === null) {
            $existeId = DB::table('libro_iva_importacion_bien')
                ->where('despacho', $despacho)
                ->when(
                    Schema::hasColumn('libro_iva_importacion_bien', 'empresa_id'),
                    fn ($q) => $q->where('empresa_id', $importacion->empresa_id)
                )
                ->value('id');
        }

        if ($existeId) {
            DB::table('libro_iva_importacion_bien')->where('id', $existeId)->update($payload);
        } else {
            $payload['created_at'] = now();
            DB::table('libro_iva_importacion_bien')->insert($payload);
        }

        return true;
    }
}
