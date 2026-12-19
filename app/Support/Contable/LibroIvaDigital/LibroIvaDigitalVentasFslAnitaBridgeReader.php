<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use App\ApiAnita;
use App\Support\Compras\Retencion\AnitaRetencionEsquemaSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use App\Support\Ventas\MaquinaFslTipoSupport;
use Illuminate\Support\Facades\Log;

/**
 * Lectura Anita venta tipo FSL del período (máquinas aún viven en Informix).
 * Fecha: ven_fecha o ven_fecha_vto según opción de jornada (paridad p-rg3685 / gastro cache).
 */
final class LibroIvaDigitalVentasFslAnitaBridgeReader
{
    private const DIAS_POR_LOTE = 10;

    /** Timeout corto del intento de mes completo; si Anita no responde, se parte en lotes. */
    private const TIMEOUT_MES_COMPLETO = 45;

    /** @var array<string, list<array<string, mixed>>> */
    private static array $cachePeriodo = [];

    /**
     * @return list<array<string, mixed>>
     */
    public function listarPeriodo(
        int $empresaId,
        string $desdeYmd,
        string $hastaYmd,
        bool $porFechaJornada = false,
    ): array {
        $cacheKey = $empresaId.'|'.$desdeYmd.'|'.$hastaYmd.'|'.($porFechaJornada ? '1' : '0');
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

        $filas = $this->listarVentaRango($empresaAnita, $desde, $hasta, $porFechaJornada, self::TIMEOUT_MES_COMPLETO);
        if ($filas !== null) {
            return self::$cachePeriodo[$cacheKey] = $filas;
        }

        $acumulado = [];
        foreach (LibroIvaDigitalAnitaPeriodoSupport::partirRangoYmd($desde, $hasta, self::DIAS_POR_LOTE) as [$loteDesde, $loteHasta]) {
            $lote = $this->listarVentaRango($empresaAnita, $loteDesde, $loteHasta, $porFechaJornada, 90);
            if ($lote === null) {
                continue;
            }
            foreach ($lote as $fila) {
                $acumulado[] = $fila;
            }
        }

        return self::$cachePeriodo[$cacheKey] = $acumulado;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function listarVentaRango(
        int $empresaAnita,
        int $desde,
        int $hasta,
        bool $porFechaJornada,
        ?int $curlTimeout = null,
    ): ?array {
        $campoFecha = $porFechaJornada ? 'ven_fecha_vto' : 'ven_fecha';
        // Descripción / textos al final: evita corrimiento por | en el bridge.
        // Ferli: venta no tiene ven_empresa (AnitaRetencionEsquemaSupport).
        $filtraEmpresa = AnitaRetencionEsquemaSupport::ventaTieneColumnaEmpresa();
        $camposLista = [
            'ven_tipo',
            'ven_letra',
            'ven_sucursal',
            'ven_nro',
            'ven_fecha',
            'ven_fecha_vto',
            'ven_monto',
            'ven_gravado',
            'ven_exento',
            'ven_impuesto1',
            'ven_cliente',
            'ven_nombre_cliente',
        ];
        if ($filtraEmpresa) {
            array_unshift($camposLista, 'ven_empresa');
        }
        $campos = implode(',', $camposLista);

        $tipo = MaquinaFslTipoSupport::ABREVIATURA;
        $where = ' WHERE ven_tipo = \''.$tipo.'\''
            .' AND '.$campoFecha.' >= '.$desde
            .' AND '.$campoFecha.' <= '.$hasta;
        if ($filtraEmpresa) {
            $where .= ' AND ven_empresa = '.$empresaAnita;
        }

        $payload = [
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => 'venta',
            'campos' => $campos,
            'whereArmado' => $where,
            'orderBy' => $campoFecha.', ven_sucursal, ven_nro',
        ];
        if ($curlTimeout !== null) {
            $payload['curl_timeout'] = $curlTimeout;
        }

        $t0 = microtime(true);
        try {
            $parsed = ApiAnita::parsearRespuestaLista((new ApiAnita())->apiCall($payload));
        } catch (\Throwable $e) {
            Log::warning('libro_iva_digital.fsl_anita_bridge', [
                'empresa_anita' => $empresaAnita,
                'desde' => $desde,
                'hasta' => $hasta,
                'error' => $e->getMessage(),
                'ms' => round((microtime(true) - $t0) * 1000, 1),
            ]);

            return null;
        }

        if ($parsed['error_lectura'] !== null) {
            Log::warning('libro_iva_digital.fsl_anita_bridge', [
                'empresa_anita' => $empresaAnita,
                'desde' => $desde,
                'hasta' => $hasta,
                'error' => $parsed['error_lectura'],
                'ms' => round((microtime(true) - $t0) * 1000, 1),
            ]);

            return null;
        }

        $resultado = [];
        foreach ($parsed['filas'] as $fila) {
            $resultado[] = (array) $fila;
        }

        Log::info('libro_iva_digital.fsl_anita_bridge', [
            'empresa_anita' => $empresaAnita,
            'desde' => $desde,
            'hasta' => $hasta,
            'filas' => count($resultado),
            'ms' => round((microtime(true) - $t0) * 1000, 1),
        ]);

        return $resultado;
    }
}
