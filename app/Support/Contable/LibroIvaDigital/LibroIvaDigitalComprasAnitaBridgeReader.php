<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use App\ApiAnita;
use App\Support\Compras\Retencion\AnitaRetencionEsquemaSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use Illuminate\Support\Facades\Log;

/**
 * Lectura Anita compra + concmov del período (sistema compras).
 * Una pasada de cabeceras y otra de conceptos (IN de todos los internos).
 * Equivalente a p-rg3685.c procesa_compra() por com_fecha_iva.
 */
final class LibroIvaDigitalComprasAnitaBridgeReader
{
    private const DIAS_POR_LOTE = 10;

    private const CHUNK_CONCMOV_RESPALDO = 500;

    /** Timeout corto del intento de mes completo; si Anita no responde, se parte en lotes. */
    private const TIMEOUT_MES_COMPLETO = 45;

    /** @var array<string, list<array{compra: array<string, mixed>, conceptos: list<array{concepto: int, importe: float}>}>> */
    private static array $cachePeriodo = [];

    /**
     * @return list<array{
     *     compra: array<string, mixed>,
     *     conceptos: list<array{concepto: int, importe: float}>
     * }>
     */
    public function listarPeriodo(int $empresaId, string $desdeYmd, string $hastaYmd): array
    {
        $cacheKey = $empresaId.'|'.$desdeYmd.'|'.$hastaYmd;
        if (isset(self::$cachePeriodo[$cacheKey])) {
            return self::$cachePeriodo[$cacheKey];
        }

        $empresaAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);
        if ($empresaAnita <= 0) {
            return self::$cachePeriodo[$cacheKey] = [];
        }

        $desde = (int) str_replace('-', '', $desdeYmd);
        $hasta = (int) str_replace('-', '', $hastaYmd);
        if ($desde <= 0 || $hasta <= 0 || $hasta < $desde) {
            return self::$cachePeriodo[$cacheKey] = [];
        }

        $unida = $this->listarCompraYConcmov($empresaAnita, $desde, $hasta);
        if ($unida !== null) {
            return self::$cachePeriodo[$cacheKey] = $unida;
        }

        $filasCompra = $this->listarCompraPeriodo($empresaAnita, $desde, $hasta);
        if ($filasCompra === []) {
            return self::$cachePeriodo[$cacheKey] = [];
        }

        $compras = [];
        $nrosInternos = [];
        foreach ($filasCompra as $fila) {
            $nroInterno = (int) ($fila['com_nro_interno'] ?? 0);
            if ($nroInterno > 0) {
                $nrosInternos[$nroInterno] = true;
            }
            $compras[] = $fila;
        }

        $conceptosPorInterno = $this->listarConcmovPorInternos(array_keys($nrosInternos));

        $resultado = [];
        foreach ($compras as $compra) {
            $nroInterno = (int) ($compra['com_nro_interno'] ?? 0);
            $resultado[] = [
                'compra' => $compra,
                'conceptos' => $conceptosPorInterno[$nroInterno] ?? [],
            ];
        }

        return self::$cachePeriodo[$cacheKey] = $resultado;
    }

    /**
     * Cabecera y conceptos en una sola lectura (compra OUTER concmov).
     *
     * @return list<array{compra: array<string, mixed>, conceptos: list<array{concepto: int, importe: float}>}>|null
     */
    private function listarCompraYConcmov(int $empresaAnita, int $desde, int $hasta): ?array
    {
        $filtraEmpresa = AnitaRetencionEsquemaSupport::compraTieneColumnaEmpresa();
        $incluyeEsFce = AnitaRetencionEsquemaSupport::compraTieneColumnaEsFce();
        $camposLista = [
            'compra.com_proveedor AS com_proveedor',
            'compra.com_tipo AS com_tipo',
            'compra.com_letra AS com_letra',
            'compra.com_sucursal AS com_sucursal',
            'compra.com_nro AS com_nro',
            'compra.com_fecha AS com_fecha',
            'compra.com_fecha_iva AS com_fecha_iva',
            'compra.com_monto AS com_monto',
            'compra.com_cod_mon AS com_cod_mon',
            'compra.com_cotizacion AS com_cotizacion',
            'compra.com_nro_interno AS com_nro_interno',
            'compra.com_cuit_prov AS com_cuit_prov',
        ];
        if ($incluyeEsFce) {
            $camposLista[] = 'compra.com_es_fce AS com_es_fce';
        }
        $camposLista[] = 'concmov.concv_concepto AS concv_concepto';
        $camposLista[] = 'concmov.concv_importe AS concv_importe';
        if ($filtraEmpresa) {
            $camposLista[] = 'compra.com_empresa AS com_empresa';
        }
        $camposLista[] = 'compra.com_nombre_prov AS com_nombre_prov';
        $campos = implode(', ', $camposLista);
        $where = ' WHERE compra.com_nro_interno = concmov.concv_nro_interno'
            .' AND compra.com_fecha_iva >= '.$desde
            .' AND compra.com_fecha_iva <= '.$hasta;
        if ($filtraEmpresa) {
            $where .= ' AND compra.com_empresa = '.$empresaAnita;
        }

        $filas = $this->listar(
            'compra, OUTER concmov',
            $campos,
            $where,
            'compra.com_fecha_iva, compra.com_sucursal, compra.com_nro, concmov.concv_concepto',
            'compras_anita_bridge_compra_concmov',
            [
                'empresa_anita' => $empresaAnita,
                'desde' => $desde,
                'hasta' => $hasta,
            ],
            self::TIMEOUT_MES_COMPLETO,
        );
        if ($filas === null) {
            return null;
        }

        $porInterno = [];
        $orden = [];
        foreach ($filas as $fila) {
            $nroInterno = (int) ($fila['com_nro_interno'] ?? 0);
            if ($nroInterno <= 0) {
                continue;
            }
            if (! isset($porInterno[$nroInterno])) {
                $orden[] = $nroInterno;
                $porInterno[$nroInterno] = [
                    'compra' => $fila,
                    'conceptos' => [],
                ];
            }
            $concepto = (int) ($fila['concv_concepto'] ?? 0);
            $importe = (float) ($fila['concv_importe'] ?? 0);
            if ($concepto <= 0 || abs($importe) < 0.0001) {
                continue;
            }
            $porInterno[$nroInterno]['conceptos'][] = [
                'concepto' => $concepto,
                'importe' => $importe,
            ];
        }

        $resultado = [];
        foreach ($orden as $nroInterno) {
            $resultado[] = $porInterno[$nroInterno];
        }

        return $resultado;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listarCompraPeriodo(int $empresaAnita, int $desde, int $hasta): array
    {
        $filas = $this->listarCompraRango($empresaAnita, $desde, $hasta, self::TIMEOUT_MES_COMPLETO);
        if ($filas !== null) {
            return $filas;
        }

        $acumulado = [];
        foreach (LibroIvaDigitalAnitaPeriodoSupport::partirRangoYmd($desde, $hasta, self::DIAS_POR_LOTE) as [$loteDesde, $loteHasta]) {
            $lote = $this->listarCompraRango($empresaAnita, $loteDesde, $loteHasta, 90);
            if ($lote === null) {
                continue;
            }
            foreach ($lote as $fila) {
                $acumulado[] = $fila;
            }
        }

        return $acumulado;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function listarCompraRango(int $empresaAnita, int $desde, int $hasta, ?int $curlTimeout = null): ?array
    {
        // Descripción / textos al final: evita corrimiento por | en el bridge.
        $filtraEmpresa = AnitaRetencionEsquemaSupport::compraTieneColumnaEmpresa();
        $incluyeEsFce = AnitaRetencionEsquemaSupport::compraTieneColumnaEsFce();
        $camposLista = [
            'com_proveedor',
            'com_tipo',
            'com_letra',
            'com_sucursal',
            'com_nro',
            'com_fecha',
            'com_fecha_iva',
            'com_monto',
            'com_cod_mon',
            'com_cotizacion',
            'com_nro_interno',
            'com_cuit_prov',
        ];
        if ($incluyeEsFce) {
            $camposLista[] = 'com_es_fce';
        }
        if ($filtraEmpresa) {
            $camposLista[] = 'com_empresa';
        }
        $camposLista[] = 'com_nombre_prov';
        $campos = implode(', ', $camposLista);

        $where = ' WHERE com_fecha_iva >= '.$desde
            .' AND com_fecha_iva <= '.$hasta;
        if ($filtraEmpresa) {
            $where .= ' AND com_empresa = '.$empresaAnita;
        }

        return $this->listar(
            'compra',
            $campos,
            $where,
            'com_fecha_iva, com_sucursal, com_nro',
            'compras_anita_bridge_compra',
            [
                'empresa_anita' => $empresaAnita,
                'desde' => $desde,
                'hasta' => $hasta,
            ],
            $curlTimeout,
        );
    }

    /**
     * @param  list<int>  $nrosInternos
     * @return array<int, list<array{concepto: int, importe: float}>>
     */
    private function listarConcmovPorInternos(array $nrosInternos): array
    {
        $nros = array_values(array_unique(array_filter(
            array_map('intval', $nrosInternos),
            static fn (int $n) => $n > 0,
        )));
        if ($nros === []) {
            return [];
        }

        $permitidos = array_fill_keys($nros, true);
        if (count($nros) <= self::CHUNK_CONCMOV_RESPALDO) {
            $unaPasada = $this->listarConcmovIn($nros, $permitidos);
            if ($unaPasada !== null) {
                return $unaPasada;
            }
        }

        $porInterno = [];
        foreach (array_chunk($nros, self::CHUNK_CONCMOV_RESPALDO) as $lote) {
            $loteFilas = $this->listarConcmovIn($lote, $permitidos);
            if ($loteFilas === null) {
                continue;
            }
            foreach ($loteFilas as $nro => $conceptos) {
                foreach ($conceptos as $concepto) {
                    $porInterno[$nro][] = $concepto;
                }
            }
        }

        return $porInterno;
    }

    /**
     * @param  list<int>  $nros
     * @param  array<int, true>  $permitidos
     * @return array<int, list<array{concepto: int, importe: float}>>|null
     */
    private function listarConcmovIn(array $nros, array $permitidos): ?array
    {
        $filas = $this->listar(
            'concmov',
            'concv_nro_interno, concv_concepto, concv_importe',
            ' WHERE concv_nro_interno IN ('.implode(',', $nros).')',
            'concv_nro_interno, concv_concepto',
            'compras_anita_bridge_concmov',
            ['lote' => count($nros)],
            90,
        );
        if ($filas === null) {
            return null;
        }

        return $this->agruparConcmov($filas, $permitidos);
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @param  array<int, true>  $permitidos
     * @return array<int, list<array{concepto: int, importe: float}>>
     */
    private function agruparConcmov(array $filas, array $permitidos): array
    {
        $porInterno = [];
        foreach ($filas as $fila) {
            $nro = (int) ($fila['concv_nro_interno'] ?? 0);
            $importe = (float) ($fila['concv_importe'] ?? 0);
            $concepto = (int) ($fila['concv_concepto'] ?? 0);
            if ($nro <= 0 || ! isset($permitidos[$nro]) || $concepto <= 0 || abs($importe) < 0.0001) {
                continue;
            }
            $porInterno[$nro][] = [
                'concepto' => $concepto,
                'importe' => $importe,
            ];
        }

        return $porInterno;
    }

    /**
     * @param  array<string, mixed>  $contexto
     * @return list<array<string, mixed>>|null
     */
    private function listar(
        string $tabla,
        string $campos,
        string $where,
        string $orderBy,
        string $logKey,
        array $contexto = [],
        ?int $curlTimeout = null,
    ): ?array {
        $payload = [
            'acc' => 'list',
            'sistema' => 'compras',
            'tabla' => $tabla,
            'campos' => $campos,
            'whereArmado' => $where,
            'orderBy' => $orderBy,
        ];
        if ($curlTimeout !== null) {
            $payload['curl_timeout'] = $curlTimeout;
        }

        $t0 = microtime(true);
        try {
            $parsed = ApiAnita::parsearRespuestaLista((new ApiAnita())->apiCall($payload));
        } catch (\Throwable $e) {
            Log::warning('libro_iva_digital.'.$logKey, $contexto + [
                'error' => $e->getMessage(),
                'ms' => round((microtime(true) - $t0) * 1000, 1),
            ]);

            return null;
        }

        if ($parsed['error_lectura'] !== null) {
            Log::warning('libro_iva_digital.'.$logKey, $contexto + [
                'error' => $parsed['error_lectura'],
                'ms' => round((microtime(true) - $t0) * 1000, 1),
            ]);

            return null;
        }

        $out = [];
        foreach ($parsed['filas'] as $fila) {
            $out[] = (array) $fila;
        }

        Log::info('libro_iva_digital.'.$logKey, $contexto + [
            'filas' => count($out),
            'ms' => round((microtime(true) - $t0) * 1000, 1),
        ]);

        return $out;
    }
}
