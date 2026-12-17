<?php

namespace App\Services\Contable\LibroIvaDigital;

use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalFormatoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LibroIvaDigitalImportacionesGenerador
{
    /**
     * Arma cabecera 066 + alícuota de bienes desde un registro de compra (flag despacho).
     *
     * @param  array{
     *     cabecera: array<string, mixed>,
     *     alicuotas?: list<array<string, mixed>>,
     *     iva_importacion?: float,
     *     tasa_iva_importacion?: float,
     *     iva_simple?: array<string, mixed>
     * }  $registro
     * @return array{
     *     compras_cbte: string,
     *     alicuota: string,
     *     registro: array<string, mixed>,
     *     despacho: string
     * }|null
     */
    public function registroDesdeCompra(array $registro, string $despacho, bool $prorrateoGlobal = false): ?array
    {
        $despacho = LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion($despacho);
        if ($despacho === '') {
            return null;
        }

        $cab = $registro['cabecera'] ?? [];
        $iva = (float) ($registro['iva_importacion'] ?? 0);
        if (abs($iva) < 0.0001) {
            foreach ($registro['alicuotas'] ?? [] as $fila) {
                $iva += (float) ($fila['impuesto_liquidado'] ?? $fila['iva'] ?? 0);
            }
        }
        $iva = round(abs($iva), 2);
        $tasa = (float) ($registro['tasa_iva_importacion'] ?? 21);
        if ($tasa <= 0) {
            $tasa = 21.0;
        }
        $neto = $iva > 0.0001 ? round($iva / ($tasa / 100), 2) : 0.0;
        $alicuotaLid = LibroIvaDigitalMapeosSupport::codigoAlicuotaLid($tasa);

        $cabecera066 = [
            'fecha' => (string) ($cab['fecha'] ?? ''),
            'tipo_comprobante' => LibroIvaDigitalMapeosSupport::TIPO_DESPACHO_IMPORTACION,
            'punto_venta' => 0,
            'numero_comprobante' => 0,
            'despacho_importacion' => $despacho,
            'codigo_documento' => '80',
            'numero_identificacion' => '0',
            'nombre_vendedor' => 'IMPORTACION',
            'importe_total' => (float) ($cab['importe_total'] ?? 0),
            'no_integra_neto' => (float) ($cab['no_integra_neto'] ?? 0),
            'operaciones_exentas' => (float) ($cab['operaciones_exentas'] ?? 0),
            'percepciones_iva' => (float) ($cab['percepciones_iva'] ?? 0),
            'percepciones_nacionales' => (float) ($cab['percepciones_nacionales'] ?? 0),
            'percepciones_iibb' => (float) ($cab['percepciones_iibb'] ?? 0),
            'percepciones_municipales' => (float) ($cab['percepciones_municipales'] ?? 0),
            'impuestos_internos' => (float) ($cab['impuestos_internos'] ?? 0),
            'codigo_moneda' => (string) ($cab['codigo_moneda'] ?? 'PES'),
            'tipo_cambio' => (float) ($cab['tipo_cambio'] ?? 1),
            'cantidad_alicuotas' => 1,
            'codigo_operacion' => $cab['codigo_operacion'] ?? ' ',
            'credito_fiscal_computable' => $prorrateoGlobal ? 0.0 : $iva,
            'otros_tributos' => 0,
            'cuit_emisor_corredor' => '0',
            'denominacion_emisor_corredor' => '',
            'iva_comision' => 0,
        ];

        $registroIva = [
            'cabecera' => [
                'tipo_comprobante' => LibroIvaDigitalMapeosSupport::TIPO_DESPACHO_IMPORTACION,
                'operaciones_exentas' => (float) $cabecera066['operaciones_exentas'],
                'no_integra_neto' => (float) $cabecera066['no_integra_neto'],
                'importe_total' => (float) $cabecera066['importe_total'],
                'credito_fiscal_computable' => (float) $cabecera066['credito_fiscal_computable'],
            ],
            'alicuotas' => [[
                'neto_gravado' => $neto,
                'impuesto_liquidado' => $iva,
                'alicuota_iva' => $alicuotaLid,
                'concepto_iva_simple' => 1,
            ]],
            'iva_simple' => $registro['iva_simple'] ?? ['restitucion' => false],
            'iva_importacion' => $iva,
            'tasa_iva_importacion' => $tasa,
            'despacho_importacion' => $despacho,
        ];

        return [
            'compras_cbte' => LibroIvaDigitalFormatoSupport::registroComprasCbte($cabecera066),
            'alicuota' => LibroIvaDigitalFormatoSupport::registroImportacionBienAlicuota([
                'despacho' => $despacho,
                'neto_gravado' => $neto,
                'alicuota_iva' => $alicuotaLid,
                'impuesto_liquidado' => $iva,
            ]),
            'registro' => $registroIva,
            'despacho' => $despacho,
        ];
    }

    /**
     * @param  array{prorrateo_cf_global?: bool}  $opciones
     * @return array{
     *     compras_cbte_importacion: list<string>,
     *     importacion_bienes_alicuotas: string,
     *     importacion_servicios: string,
     *     registros: list<array<string, mixed>>,
     *     resumen: array<string, int>
     * }
     */
    public function generar(int $empresaId, int $anio, int $mes, array $opciones = []): array
    {
        if (! Schema::hasTable('libro_iva_importacion_bien')) {
            return [
                'compras_cbte_importacion' => [],
                'importacion_bienes_alicuotas' => '',
                'importacion_servicios' => '',
                'registros' => [],
                'resumen' => ['bienes' => 0, 'servicios' => 0],
            ];
        }

        $desde = sprintf('%04d-%02d-01', $anio, $mes);
        $hasta = date('Y-m-t', strtotime($desde));
        $prorrateoGlobal = (bool) ($opciones['prorrateo_cf_global'] ?? false);

        $cabecerasImportacion = [];
        $lineasAlicuotas = [];
        $registros = [];

        $bienes = DB::table('libro_iva_importacion_bien')
            ->where('empresa_id', $empresaId)
            ->whereBetween('fecha_oficializacion', [$desde, $hasta])
            ->orderBy('fecha_oficializacion')
            ->orderBy('despacho')
            ->get();

        foreach ($bienes as $row) {
            $cabecerasImportacion[] = LibroIvaDigitalFormatoSupport::registroComprasCbte([
                'fecha' => date('Ymd', strtotime((string) $row->fecha_oficializacion)),
                'tipo_comprobante' => '066',
                'punto_venta' => 0,
                'numero_comprobante' => 0,
                'despacho_importacion' => $row->despacho,
                'codigo_documento' => '80',
                'numero_identificacion' => '0',
                'nombre_vendedor' => 'IMPORTACION',
                'importe_total' => (float) $row->importe_total,
                'no_integra_neto' => 0,
                'operaciones_exentas' => 0,
                'percepciones_iva' => 0,
                'percepciones_nacionales' => 0,
                'percepciones_iibb' => 0,
                'percepciones_municipales' => 0,
                'impuestos_internos' => 0,
                'codigo_moneda' => LibroIvaDigitalMapeosSupport::codigoMonedaAfip((string) $row->codigo_moneda),
                'tipo_cambio' => (float) ($row->tipo_cambio ?: 1),
                'cantidad_alicuotas' => 1,
                'codigo_operacion' => $row->codigo_operacion ?: ' ',
                'credito_fiscal_computable' => $prorrateoGlobal ? 0.0 : (float) $row->impuesto_liquidado,
                'otros_tributos' => 0,
                'cuit_emisor_corredor' => '0',
                'denominacion_emisor_corredor' => '',
                'iva_comision' => 0,
            ]);

            $lineasAlicuotas[] = LibroIvaDigitalFormatoSupport::registroImportacionBienAlicuota([
                'despacho' => $row->despacho,
                'neto_gravado' => (float) $row->neto_gravado,
                'alicuota_iva' => $row->alicuota_lid,
                'impuesto_liquidado' => (float) $row->impuesto_liquidado,
            ]);
            $registros[] = [
                'cabecera' => [
                    'tipo_comprobante' => '066',
                    'operaciones_exentas' => 0.0,
                    'no_integra_neto' => 0.0,
                    'importe_total' => (float) $row->importe_total,
                ],
                'alicuotas' => [[
                    'neto_gravado' => (float) $row->neto_gravado,
                    'impuesto_liquidado' => (float) $row->impuesto_liquidado,
                    'alicuota_iva' => (string) $row->alicuota_lid,
                    'concepto_iva_simple' => 1,
                ]],
                'iva_simple' => ['restitucion' => false],
            ];
        }

        $lineasServicios = [];
        if (Schema::hasTable('libro_iva_importacion_servicio')) {
            $servicios = DB::table('libro_iva_importacion_servicio')
                ->where('empresa_id', $empresaId)
                ->whereBetween('fecha_operacion', [$desde, $hasta])
                ->orderBy('fecha_operacion')
                ->get();

            foreach ($servicios as $row) {
                $lineasServicios[] = LibroIvaDigitalFormatoSupport::registroImportacionServicio([
                    'tipo_comprobante' => (int) $row->tipo_comprobante,
                    'descripcion' => (int) $row->tipo_comprobante === 3 ? ($row->descripcion ?? '') : '',
                    'identificacion_comprobante' => $row->identificacion_comprobante,
                    'fecha_operacion' => date('Ymd', strtotime((string) $row->fecha_operacion)),
                    'monto_moneda_original' => (float) $row->monto_moneda_original,
                    'codigo_moneda' => LibroIvaDigitalMapeosSupport::codigoMonedaAfip((string) $row->codigo_moneda),
                    'tipo_cambio' => (float) ($row->tipo_cambio ?: 1),
                    'cuit_prestador' => preg_replace('/\D+/', '', (string) $row->cuit_prestador),
                    'nif_prestador' => $row->nif_prestador ?? '',
                    'nombre_prestador' => $row->nombre_prestador,
                    'alicuota_iva' => $row->alicuota_lid,
                    'fecha_ingreso_impuesto' => date('Ymd', strtotime((string) $row->fecha_ingreso_impuesto)),
                    'monto_impuesto_ingresado' => (float) $row->monto_impuesto_ingresado,
                    'impuesto_computable' => (float) $row->impuesto_computable,
                    'identificacion_pago' => $row->identificacion_pago ?? '',
                    'cuit_entidad_pago' => preg_replace('/\D+/', '', (string) ($row->cuit_entidad_pago ?? '0')),
                ]);
                $cotizacion = (float) ($row->tipo_cambio ?: 1);
                $neto = round((float) $row->monto_moneda_original * $cotizacion, 2);
                $registros[] = [
                    'cabecera' => [
                        'tipo_comprobante' => str_pad((string) $row->tipo_comprobante, 3, '0', STR_PAD_LEFT),
                        'operaciones_exentas' => 0.0,
                        'no_integra_neto' => 0.0,
                        'importe_total' => $neto,
                    ],
                    'alicuotas' => [[
                        'neto_gravado' => $neto,
                        'impuesto_liquidado' => (float) $row->monto_impuesto_ingresado,
                        'alicuota_iva' => (string) $row->alicuota_lid,
                        'concepto_iva_simple' => 3,
                    ]],
                    'iva_simple' => ['restitucion' => false],
                ];
            }
        }

        return [
            'compras_cbte_importacion' => $cabecerasImportacion,
            'importacion_bienes_alicuotas' => implode("\r\n", $lineasAlicuotas),
            'importacion_servicios' => implode("\r\n", $lineasServicios),
            'registros' => $registros,
            'resumen' => [
                'bienes' => count($lineasAlicuotas),
                'servicios' => count($lineasServicios),
            ],
        ];
    }
}
