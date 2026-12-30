<?php

namespace App\Support\Contable\LibroIvaDigital;

/**
 * Rango desde/hasta del registro de ventas (RG 4597).
 * Facturas B a consumidor final anónimo, mismo día, punto de venta y tipo,
 * salen en un renglón: número de comprobante y número hasta.
 */
final class LibroIvaDigitalVentasAgrupacionSupport
{
    /**
     * @param  list<array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}>  $registros
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    public static function consolidarGrupoFacturaB(array $registros): array
    {
        if ($registros === []) {
            throw new \InvalidArgumentException('Grupo Factura B vacío.');
        }

        if (count($registros) === 1) {
            return self::aplicarCompradorVentaGlobalDiaria($registros[0]);
        }

        usort($registros, static fn (array $a, array $b): int => ((int) ($a['cabecera']['numero_comprobante'] ?? 0))
            <=> ((int) ($b['cabecera']['numero_comprobante'] ?? 0)));

        $base = $registros[0]['cabecera'];
        $numeroDesde = (int) ($base['numero_comprobante'] ?? 0);
        $numeroHasta = $numeroDesde;

        $cabecera = $base;
        $cabecera['importe_total'] = 0.0;
        $cabecera['no_integra_neto'] = 0.0;
        $cabecera['operaciones_exentas'] = 0.0;
        $cabecera['percepciones_nacionales'] = 0.0;
        $cabecera['percepciones_iibb'] = 0.0;
        $cabecera['impuestos_internos'] = 0.0;

        /** @var array<string, array{neto: float, iva: float, alicuota_iva: string}> $alicuotasPorCodigo */
        $alicuotasPorCodigo = [];
        /** Detalle por factura para IVA Simple: una B consolidada puede mezclar actividades (p. ej. gastronomía y estacionamiento). */
        $partesIvaSimple = [];

        foreach ($registros as $registro) {
            $c = $registro['cabecera'];
            $partesIvaSimple[] = [
                'iva_simple' => is_array($registro['iva_simple'] ?? null) ? $registro['iva_simple'] : [],
                'cabecera' => [
                    'tipo_comprobante' => (string) ($c['tipo_comprobante'] ?? ''),
                    'operaciones_exentas' => (float) ($c['operaciones_exentas'] ?? 0),
                    'no_integra_neto' => (float) ($c['no_integra_neto'] ?? 0),
                ],
                'alicuotas' => array_values(array_filter(
                    $registro['alicuotas'] ?? [],
                    static fn (array $a): bool => (string) ($a['alicuota_iva'] ?? '') !== '',
                )),
            ];
            $numero = (int) ($c['numero_comprobante'] ?? 0);
            $numeroDesde = min($numeroDesde, $numero);
            $numeroHasta = max($numeroHasta, $numero);

            $cabecera['importe_total'] += (float) ($c['importe_total'] ?? 0);
            $cabecera['no_integra_neto'] += (float) ($c['no_integra_neto'] ?? 0);
            $cabecera['operaciones_exentas'] += (float) ($c['operaciones_exentas'] ?? 0);
            $cabecera['percepciones_nacionales'] += (float) ($c['percepciones_nacionales'] ?? 0);
            $cabecera['percepciones_iibb'] += (float) ($c['percepciones_iibb'] ?? 0);
            $cabecera['impuestos_internos'] += (float) ($c['impuestos_internos'] ?? 0);

            foreach ($registro['alicuotas'] as $alicuota) {
                $codigo = (string) ($alicuota['alicuota_iva'] ?? '');
                if ($codigo === '') {
                    continue;
                }
                if (! isset($alicuotasPorCodigo[$codigo])) {
                    $alicuotasPorCodigo[$codigo] = [
                        'neto' => 0.0,
                        'iva' => 0.0,
                        'alicuota_iva' => $codigo,
                    ];
                }
                $alicuotasPorCodigo[$codigo]['neto'] += (float) ($alicuota['neto_gravado'] ?? 0);
                $alicuotasPorCodigo[$codigo]['iva'] += (float) ($alicuota['impuesto_liquidado'] ?? 0);
            }
        }

        $cabecera['numero_comprobante'] = $numeroDesde;
        $cabecera['numero_hasta'] = $numeroHasta;
        $cabecera['codigo_documento'] = '99';
        $cabecera['numero_identificacion'] = '0';
        $cabecera['nombre_comprador'] = '-VENTA GLOBAL DIARIA-';

        foreach (['importe_total', 'no_integra_neto', 'operaciones_exentas', 'percepciones_nacionales', 'percepciones_iibb', 'impuestos_internos'] as $campo) {
            $cabecera[$campo] = round((float) ($cabecera[$campo] ?? 0), 2);
        }

        $alicuotas = [];
        foreach ($alicuotasPorCodigo as $row) {
            $alicuotas[] = [
                'tipo_comprobante' => $cabecera['tipo_comprobante'],
                'punto_venta' => $cabecera['punto_venta'],
                'numero_comprobante' => $numeroDesde,
                'neto_gravado' => round($row['neto'], 2),
                'alicuota_iva' => $row['alicuota_iva'],
                'impuesto_liquidado' => round($row['iva'], 2),
            ];
        }

        usort($alicuotas, static fn (array $a, array $b): int => strcmp(
            (string) ($a['alicuota_iva'] ?? ''),
            (string) ($b['alicuota_iva'] ?? ''),
        ));

        $consolidado = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro([
            'cabecera' => $cabecera,
            'alicuotas' => $alicuotas,
        ]);
        if (isset($registros[0]['iva_simple']) && is_array($registros[0]['iva_simple'])) {
            $consolidado['iva_simple'] = $registros[0]['iva_simple'];
        }
        $actividades = array_unique(array_map(
            static fn (array $parte): string => (string) ($parte['iva_simple']['actividad_codigo'] ?? ''),
            $partesIvaSimple,
        ));
        if (count($actividades) > 1) {
            $consolidado['partes_iva_simple'] = $partesIvaSimple;
        }

        return $consolidado;
    }

    /**
     * RG 4597: la nota de crédito se informa con importes positivos.
     * El tipo de comprobante es lo que la resta del débito fiscal.
     * Un importe negativo ARCA lo toma como crédito fiscal de compras.
     *
     * @param  array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas?: list<array<string, mixed>>}
     */
    public static function positivizarSiNotaCredito(array $registro): array
    {
        $tipo = (string) ($registro['cabecera']['tipo_comprobante'] ?? '');
        if (! LibroIvaDigitalMapeosSupport::esTipoNotaCredito($tipo)) {
            return $registro;
        }

        foreach ([
            'importe_total',
            'no_integra_neto',
            'percepcion_no_categorizados',
            'operaciones_exentas',
            'percepciones_nacionales',
            'percepciones_iibb',
            'percepciones_municipales',
            'impuestos_internos',
            'otros_tributos',
        ] as $campo) {
            if (! array_key_exists($campo, $registro['cabecera'])) {
                continue;
            }
            $registro['cabecera'][$campo] = abs(round((float) $registro['cabecera'][$campo], 2));
        }

        foreach ($registro['alicuotas'] ?? [] as $i => $alicuota) {
            if (array_key_exists('neto_gravado', $alicuota)) {
                $registro['alicuotas'][$i]['neto_gravado'] = abs(round((float) $alicuota['neto_gravado'], 2));
            }
            if (array_key_exists('impuesto_liquidado', $alicuota)) {
                $registro['alicuotas'][$i]['impuesto_liquidado'] = abs(round((float) $alicuota['impuesto_liquidado'], 2));
            }
        }

        return $registro;
    }

    /**
     * @param  array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}  $registro
     * @return array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}
     */
    private static function aplicarCompradorVentaGlobalDiaria(array $registro): array
    {
        $meta = $registro['iva_simple'] ?? null;
        $registro['cabecera']['codigo_documento'] = '99';
        $registro['cabecera']['numero_identificacion'] = '0';
        $registro['cabecera']['nombre_comprador'] = '-VENTA GLOBAL DIARIA-';

        $salida = LibroIvaDigitalVentasAlicuotaSupport::asegurarRegistro($registro);
        if (is_array($meta)) {
            $salida['iva_simple'] = $meta;
        }

        return $salida;
    }

    /**
     * @param  list<array{cabecera: array<string, mixed>, alicuotas: list<array<string, mixed>>}>  $registros
     */
    public static function compararRegistrosCabecera(array $a, array $b): int
    {
        $ca = $a['cabecera'];
        $cb = $b['cabecera'];

        foreach (['fecha', 'punto_venta', 'tipo_comprobante'] as $campo) {
            $va = (string) ($ca[$campo] ?? '');
            $vb = (string) ($cb[$campo] ?? '');
            if ($va !== $vb) {
                return strcmp($va, $vb);
            }
        }

        return ((int) ($ca['numero_comprobante'] ?? 0)) <=> ((int) ($cb['numero_comprobante'] ?? 0));
    }

    public static function claveGrupoFacturaB(array $cabecera): string
    {
        return implode('|', [
            (string) ($cabecera['fecha'] ?? ''),
            (string) ($cabecera['punto_venta'] ?? ''),
            (string) ($cabecera['tipo_comprobante'] ?? ''),
        ]);
    }
}
