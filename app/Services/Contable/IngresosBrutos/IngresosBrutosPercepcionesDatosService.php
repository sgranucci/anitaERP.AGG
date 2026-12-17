<?php

declare(strict_types=1);

namespace App\Services\Contable\IngresosBrutos;

use App\ApiAnita;
use App\Models\Contable\Iibb_Presentacion_Config;
use App\Models\Configuracion\Provincia;
use App\Models\Ventas\Puntoventa;
use App\Models\Ventas\Venta;
use App\Support\Compras\Retencion\AnitaRetencionEsquemaSupport;
use App\Support\Configuracion\EmpresaJurisdiccionIibbSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFuenteDatosSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoAgipSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoArbaSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosProvinciaAnitaSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use App\Support\Contable\Sicore\SicoreErpComplementoSupport;
use App\Support\Contable\Sicore\SicoreVentaImpuestoSupport;
use App\Support\Ventas\ClienteAnitaZonamultSupport;
use Illuminate\Support\Facades\Log;

/**
 * Percepciones IIBB. La presentación AGIP/ARBA lista lo grabado en Anita (venibr);
 * el ERP (venta_impuesto) completa lo que Anita no tiene.
 *
 * Lectura Anita en 2 pasos (venta → venibr por PK): el join
 * venta+climae+venibr timeout en Informix.
 * veni_provincia = zonamult (CABA=1), no jurisdicción AFIP 901.
 */
final class IngresosBrutosPercepcionesDatosService
{
    private const VENIBR_LOTE = 25;

    /**
     * @return list<array<string, mixed>>
     */
    public function generar(
        int $empresaId,
        string $fechaDesde,
        string $fechaHasta,
        Iibb_Presentacion_Config $config,
        Provincia $provincia,
        bool $incluirAnita = false,
    ): array {
        $erp = $this->desdeVentaImpuestoErp($empresaId, $fechaDesde, $fechaHasta, $config, $provincia);

        if (! $incluirAnita) {
            return $this->completarDesdeVentaErp($erp);
        }

        $tramoPreferido = IngresosBrutosFuenteDatosSupport::tramoAnita($fechaDesde, $fechaHasta);
        $anitaDesde = $fechaDesde;
        $anitaHasta = $fechaHasta;
        if ($tramoPreferido !== null) {
            [$anitaDesde, $anitaHasta] = $tramoPreferido;
        }

        $anita = [];
        if ($tramoPreferido !== null || $this->empresaPercibeEnProvincia($empresaId, $provincia)) {
            $anita = $this->desdeVenibrAnita(
                $empresaId,
                $anitaDesde,
                $anitaHasta,
                $config,
                $provincia,
                curlTimeout: 90,
            );
        }

        // Con tilde: Anita (bridge) manda; ERP completa lo que falta.
        if ($anita === []) {
            $filas = $erp;
        } elseif ($erp === []) {
            $filas = $anita;
        } else {
            $filas = array_merge(
                $anita,
                SicoreErpComplementoSupport::soloNuevos($erp, $anita),
            );
        }

        // Las percepciones de gastos bancarios (ICO/IDO) no van en esta liquidación:
        // no están en la cuenta de percepciones a terceros del agente.
        // IVA ventas muestra el CUIT de la factura. El archivo de AGIP tiene que
        // usar ese mismo, y la nota de crédito tiene que apuntar a la factura percibida.
        return $this->completarDesdeVentaErp($filas);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function desdeVenibrAnita(
        int $empresaId,
        string $fechaDesde,
        string $fechaHasta,
        Iibb_Presentacion_Config $config,
        Provincia $provincia,
        ?int $curlTimeout = null,
    ): array {
        // veni_provincia = zonamult (ibrxprov): CABA=1, no AFIP 901.
        // Se incluyen también códigos AFIP (>=900) por históricos mal grabados.
        $codigosProv = $this->codigosVenibrProvincia($provincia);
        if ($codigosProv === []) {
            return [];
        }

        $timeout = $curlTimeout !== null && $curlTimeout > 0 ? $curlTimeout : 60;
        // Cabeceras: Anita con ven_empresa correcta + claves ERP del período
        // (FAC con ven_empresa=0 en Anita, p.ej. 8053/8054, no se pierden).
        $ventasPorClave = $this->cabecerasParaVenibr(
            $empresaId,
            $fechaDesde,
            $fechaHasta,
            $timeout,
        );
        if ($ventasPorClave === []) {
            return [];
        }

        $ibrPorClave = $this->venibrPorClavesVenta(
            array_values($ventasPorClave),
            $codigosProv,
            $timeout,
        );
        if ($ibrPorClave === []) {
            return [];
        }

        $out = [];
        $vistos = [];
        foreach ($ibrPorClave as $clave => $ibr) {
            if (isset($vistos[$clave])) {
                continue;
            }
            $venta = $ventasPorClave[$clave] ?? null;
            if ($venta === null) {
                continue;
            }
            $vistos[$clave] = true;

            $importe = round((float) ($ibr['veni_importe'] ?? 0), 2);
            if (abs($importe) < 0.001) {
                continue;
            }

            $tipo = strtoupper(trim((string) ($venta['ven_tipo'] ?? '')));
            $signo = (str_starts_with($tipo, 'NC') || str_starts_with($tipo, 'C')) ? -1.0 : 1.0;
            $coef = $this->coeficienteMonedaAnita(
                $venta['ven_cod_mon'] ?? 1,
                $venta['ven_cotizacion'] ?? 1,
            );
            $base = round(((float) ($venta['ven_gravado'] ?? 0) + (float) ($venta['ven_gravado_ot'] ?? 0)) * $signo * $coef, 2);
            // p-ingbruto.c ARCIBA ventas: ingb_total_iva = ven_impuesto1.
            $iva = round((float) ($venta['ven_impuesto1'] ?? $venta['iva_erp'] ?? 0) * $signo * $coef, 2);
            $importe = round($importe * $signo * $coef, 2);
            $fechaIso = IngresosBrutosFormatoArbaSupport::fechaIsoDesdeAnita((int) ($venta['ven_fecha'] ?? 0));
            if ($fechaIso === '' || $fechaIso === '0000-00-00') {
                $fechaIso = substr((string) ($venta['fecha_erp'] ?? ''), 0, 10);
            }
            $tipoDoc = $this->tipoDocumentoArba($tipo);
            $letra = substr(trim((string) ($venta['ven_letra'] ?? ' ')).' ', 0, 1);

            $out[] = [
                'origen' => 'venibr',
                'iibb_config_id' => (int) $config->id,
                'tipo' => 'percepciones',
                'fecha_retencion' => $fechaIso,
                'fecha_comp' => $fechaIso,
                'nro_comp' => (int) ($venta['ven_nro'] ?? 0),
                'nro_cert' => 0,
                'sucursal' => (int) ($venta['ven_sucursal'] ?? 0),
                'letra' => $letra,
                'tipo_documento' => $tipoDoc,
                'base_calculo' => abs($base),
                'importe_iva' => abs($iva),
                'importe_comprobante' => abs($letra === 'B' ? $base : ($base + $iva)),
                'importe' => $importe,
                'alicuota' => round((float) ($ibr['veni_porcentaje'] ?? 0), 2),
                'nro_documento' => $this->cuitInformado(
                    (string) ($venta['ven_cuit_cli'] ?? ''),
                    (string) ($venta['nroinscripcion_erp'] ?? ''),
                ),
                'codigo_proveedor' => trim((string) ($venta['ven_cliente'] ?? '')),
                'razon_social' => $this->razonSocialInformada(
                    (string) ($venta['ven_nombre_cliente'] ?? ''),
                    (string) ($venta['nombre_erp'] ?? ''),
                ),
                // Misma regla en todos los entornos: clim_cond_iva → AGIP (fallback por letra si falta).
                'situacion_iva' => IngresosBrutosFormatoAgipSupport::situacionIvaDesdeCondAnita(
                    (string) ($venta['clim_cond_iva'] ?? $venta['cond_iva_anita'] ?? ''),
                ),
                'referencia' => sprintf(
                    'Perc.IIBB Anita %s %s %s-%08d',
                    $tipo,
                    (string) ($venta['ven_letra'] ?? ''),
                    str_pad((string) ((int) ($venta['ven_sucursal'] ?? 0)), 4, '0', STR_PAD_LEFT),
                    (int) ($venta['ven_nro'] ?? 0),
                ),
            ];
        }

        return $out;
    }

    /**
     * Cabeceras indexadas por tipo|letra|suc|nro.
     * Une Anita (ven_empresa = empresa) con las ventas ERP del período (cubre
     * ven_empresa=0 mal grabado sin mezclar Villafranca u otras).
     *
     * @return array<string, array<string, mixed>>
     */
    private function cabecerasParaVenibr(
        int $empresaId,
        string $fechaDesde,
        string $fechaHasta,
        int $curlTimeout,
    ): array {
        $porClave = [];

        foreach ($this->ventasAnitaPeriodo($empresaId, $fechaDesde, $fechaHasta, $curlTimeout) as $venta) {
            $clave = $this->claveComprobanteAnita(
                (string) ($venta['ven_tipo'] ?? ''),
                (string) ($venta['ven_letra'] ?? ''),
                (int) ($venta['ven_sucursal'] ?? 0),
                (int) ($venta['ven_nro'] ?? 0),
            );
            if ($clave !== '|||0') {
                $porClave[$clave] = $venta;
            }
        }

        foreach ($this->clavesVentaErpPeriodo($empresaId, $fechaDesde, $fechaHasta) as $clave => $erp) {
            if (isset($porClave[$clave])) {
                // Anita manda la cabecera; el ERP completa CUIT/nombre si vienen vacíos
                // (en Bierzo ven_cuit_cli / ven_nombre_cliente suelen estar en blanco).
                $porClave[$clave] = $this->fusionarCabeceraErp($porClave[$clave], $erp);
                continue;
            }
            $porClave[$clave] = [
                'ven_fecha' => (int) str_replace('-', '', substr((string) ($erp['fecha'] ?? ''), 0, 10)),
                'ven_tipo' => $erp['tipo'],
                'ven_letra' => $erp['letra'],
                'ven_sucursal' => $erp['sucursal'],
                'ven_nro' => $erp['nro'],
                'ven_cliente' => '',
                'ven_gravado' => $erp['total'],
                'ven_gravado_ot' => 0,
                'ven_cod_mon' => $erp['moneda_id'],
                'ven_cotizacion' => $erp['cotizacion'],
                'ven_cuit_cli' => $erp['nroinscripcion'],
                'ven_nombre_cliente' => $erp['nombre'],
                'fecha_erp' => $erp['fecha'],
                'nroinscripcion_erp' => $erp['nroinscripcion'],
                'nombre_erp' => $erp['nombre'],
            ];
        }

        // La mayoría de las FAC Anita no traen CUIT/nombre en venta: salen de climae.
        return $this->enriquecerCabecerasConClimae($porClave, $curlTimeout);
    }

    /**
     * @param  array<string, mixed>  $anita
     * @param  array{fecha: string, nombre: string, nroinscripcion: string, total: float, moneda_id: int, cotizacion: float}  $erp
     * @return array<string, mixed>
     */
    private function fusionarCabeceraErp(array $anita, array $erp): array
    {
        $anita['fecha_erp'] = $erp['fecha'];
        $anita['nroinscripcion_erp'] = $erp['nroinscripcion'];
        $anita['nombre_erp'] = $erp['nombre'];
        if (! $this->cuitUtil((string) ($anita['ven_cuit_cli'] ?? ''))) {
            $anita['ven_cuit_cli'] = $erp['nroinscripcion'];
        }
        if (trim((string) ($anita['ven_nombre_cliente'] ?? '')) === '') {
            $anita['ven_nombre_cliente'] = $erp['nombre'];
        }

        return $anita;
    }

    /**
     * Completa CUIT y razón social desde climae (clim_cuit / clim_nombre).
     *
     * @param  array<string, array<string, mixed>>  $porClave
     * @return array<string, array<string, mixed>>
     */
    private function enriquecerCabecerasConClimae(array $porClave, int $curlTimeout): array
    {
        $codigos = [];
        foreach ($porClave as $venta) {
            $codigo = trim((string) ($venta['ven_cliente'] ?? ''));
            if ($codigo === '') {
                continue;
            }
            $cuit = (string) ($venta['ven_cuit_cli'] ?? $venta['nroinscripcion_erp'] ?? '');
            $nombre = trim((string) ($venta['ven_nombre_cliente'] ?? $venta['nombre_erp'] ?? ''));
            $cond = trim((string) ($venta['clim_cond_iva'] ?? ''));
            if (! $this->cuitUtil($cuit) || $nombre === '' || $cond === '') {
                $codigos[$codigo] = $codigo;
            }
        }
        if ($codigos === []) {
            return $porClave;
        }

        $clientes = $this->climaePorCodigos(array_values($codigos), $curlTimeout);
        if ($clientes === []) {
            return $porClave;
        }

        foreach ($porClave as $clave => $venta) {
            $codigo = trim((string) ($venta['ven_cliente'] ?? ''));
            $cli = $clientes[$codigo] ?? null;
            if ($cli === null) {
                continue;
            }
            if (! $this->cuitUtil((string) ($venta['ven_cuit_cli'] ?? ''))) {
                $porClave[$clave]['ven_cuit_cli'] = (string) ($cli['clim_cuit'] ?? '');
            }
            if (! $this->cuitUtil((string) ($venta['nroinscripcion_erp'] ?? ''))) {
                $porClave[$clave]['nroinscripcion_erp'] = (string) ($cli['clim_cuit'] ?? '');
            }
            if (trim((string) ($venta['ven_nombre_cliente'] ?? '')) === '') {
                $porClave[$clave]['ven_nombre_cliente'] = trim((string) ($cli['clim_nombre'] ?? ''));
            }
            if (trim((string) ($venta['nombre_erp'] ?? '')) === '') {
                $porClave[$clave]['nombre_erp'] = trim((string) ($cli['clim_nombre'] ?? ''));
            }
            if (trim((string) ($venta['clim_cond_iva'] ?? '')) === '') {
                $porClave[$clave]['clim_cond_iva'] = trim((string) ($cli['clim_cond_iva'] ?? ''));
            }
        }

        return $porClave;
    }

    /**
     * @param  list<string>  $codigos
     * @return array<string, array{clim_cliente: string, clim_nombre: string, clim_cuit: string, clim_cond_iva: string}>
     */
    private function climaePorCodigos(array $codigos, int $curlTimeout): array
    {
        $index = [];
        $api = new ApiAnita();
        $timeout = max(20, $curlTimeout);

        foreach (array_chunk($codigos, 40) as $lote) {
            $in = [];
            foreach ($lote as $codigo) {
                $codigo = addslashes(trim($codigo));
                if ($codigo !== '') {
                    $in[] = "'".$codigo."'";
                }
            }
            if ($in === []) {
                continue;
            }
            try {
                $filas = ApiAnita::decodificarListaFilas($api->apiCall([
                    'acc' => 'list',
                    'sistema' => 'ventas',
                    'tabla' => 'climae',
                    'campos' => 'clim_cliente, clim_nombre, clim_cuit, clim_cond_iva',
                    'whereArmado' => ' WHERE clim_cliente IN ('.implode(',', $in).')',
                    'orderBy' => 'clim_cliente',
                    'curl_timeout' => $timeout,
                ]));
            } catch (\Throwable $e) {
                Log::warning('IIBB venibr: error leyendo climae Anita', [
                    'codigos' => count($lote),
                    'error' => $e->getMessage(),
                ]);

                continue;
            }
            foreach ($filas as $fila) {
                $fila = (array) $fila;
                $codigo = trim((string) ($fila['clim_cliente'] ?? ''));
                if ($codigo === '') {
                    continue;
                }
                $index[$codigo] = [
                    'clim_cliente' => $codigo,
                    'clim_nombre' => trim((string) ($fila['clim_nombre'] ?? '')),
                    'clim_cuit' => trim((string) ($fila['clim_cuit'] ?? '')),
                    'clim_cond_iva' => trim((string) ($fila['clim_cond_iva'] ?? '')),
                ];
            }
        }

        return $index;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function ventasAnitaPeriodo(
        int $empresaId,
        string $fechaDesde,
        string $fechaHasta,
        int $curlTimeout,
    ): array {
        $empresaAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);
        $desdeAnita = (int) str_replace('-', '', $fechaDesde);
        $hastaAnita = (int) str_replace('-', '', $fechaHasta);
        $filtraEmpresa = AnitaRetencionEsquemaSupport::ventaTieneColumnaEmpresa();

        $sucursales = $this->sucursalesEmpresaErp($empresaId);
        if ($sucursales === []) {
            return [];
        }

        $campos = [
            'ven_fecha', 'ven_tipo', 'ven_letra', 'ven_sucursal', 'ven_nro',
            'ven_cliente', 'ven_gravado', 'ven_gravado_ot', 'ven_impuesto1',
            'ven_cod_mon', 'ven_cotizacion',
            'ven_cuit_cli', 'ven_nombre_cliente',
        ];
        $where = ' WHERE ven_fecha >= '.$desdeAnita
            .' AND ven_fecha <= '.$hastaAnita
            .' AND ven_sucursal IN ('.implode(',', $sucursales).')';
        if ($filtraEmpresa) {
            $campos[] = 'ven_empresa';
            // ven_empresa=0: FAC Bierzo mal grabadas (8053/8054). Se acota por sucursal
            // del PV de la empresa ERP para no mezclar Villafranca.
            $where .= ' AND (ven_empresa = '.$empresaAnita.' OR ven_empresa = 0)';
        }

        try {
            $api = new ApiAnita();
            $filas = ApiAnita::decodificarListaFilas($api->apiCall([
                'acc' => 'list',
                'sistema' => 'ventas',
                'tabla' => 'venta',
                'campos' => implode(', ', $campos),
                'whereArmado' => $where,
                'orderBy' => 'ven_fecha, ven_sucursal, ven_nro',
                'curl_timeout' => $curlTimeout,
            ]));
        } catch (\Throwable $e) {
            Log::warning('IIBB venibr: error leyendo venta Anita', [
                'empresa_id' => $empresaId,
                'desde' => $fechaDesde,
                'hasta' => $fechaHasta,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        $out = [];
        foreach ($filas as $fila) {
            $out[] = (array) $fila;
        }

        return $out;
    }

    /**
     * Códigos de punto de venta de la empresa ERP (enteros, como ven_sucursal Anita).
     *
     * @return list<int>
     */
    private function sucursalesEmpresaErp(int $empresaId): array
    {
        if ($empresaId <= 0) {
            return [];
        }

        return Puntoventa::query()
            ->where('empresa_id', $empresaId)
            ->pluck('codigo')
            ->map(static function ($codigo): int {
                return (int) preg_replace('/\D/', '', (string) $codigo);
            })
            ->filter(static fn (int $n): bool => $n > 0)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @return array<string, array{tipo: string, letra: string, sucursal: int, nro: int, fecha: string, nombre: string, nroinscripcion: string, total: float, moneda_id: int, cotizacion: float}>
     */
    private function clavesVentaErpPeriodo(
        int $empresaId,
        string $fechaDesde,
        string $fechaHasta,
    ): array {
        $ventas = Venta::query()
            ->select([
                'venta.codigo',
                'venta.numerocomprobante',
                'venta.fecha',
                'venta.nombre',
                'venta.nroinscripcion',
                'venta.total',
                'venta.moneda_id',
                'venta.cotizacion',
                'puntoventa.codigo as pv_codigo',
            ])
            ->join('puntoventa', 'puntoventa.id', '=', 'venta.puntoventa_id')
            ->where('puntoventa.empresa_id', $empresaId)
            ->whereBetween('venta.fecha', [$fechaDesde, $fechaHasta])
            ->get();

        $out = [];
        foreach ($ventas as $venta) {
            $codigo = strtoupper(trim((string) ($venta->codigo ?? '')));
            $tipo = substr($codigo, 0, 3);
            $letra = LibroIvaDigitalMapeosSupport::letraDesdeCodigoVenta($codigo);
            $sucursal = (int) preg_replace('/\D/', '', (string) ($venta->pv_codigo ?? ''));
            $nro = (int) ($venta->numerocomprobante ?? 0);
            if ($tipo === '' || $nro <= 0) {
                continue;
            }
            $clave = $this->claveComprobanteAnita($tipo, $letra, $sucursal, $nro);
            $out[$clave] = [
                'tipo' => $tipo,
                'letra' => $letra,
                'sucursal' => $sucursal,
                'nro' => $nro,
                'fecha' => substr((string) $venta->fecha, 0, 10),
                'nombre' => (string) ($venta->nombre ?? ''),
                'nroinscripcion' => (string) ($venta->nroinscripcion ?? ''),
                'total' => (float) ($venta->total ?? 0),
                'moneda_id' => (int) ($venta->moneda_id ?? 1),
                'cotizacion' => (float) ($venta->cotizacion ?? 1),
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $ventas
     * @param  list<int>  $codigosProv
     * @return array<string, array<string, mixed>>
     */
    private function venibrPorClavesVenta(array $ventas, array $codigosProv, int $curlTimeout): array
    {
        $provIn = implode(',', array_map('intval', $codigosProv));
        $porClave = [];
        $api = new ApiAnita();

        foreach (array_chunk($ventas, self::VENIBR_LOTE) as $lote) {
            $parts = [];
            foreach ($lote as $venta) {
                $tipo = addslashes(trim((string) ($venta['ven_tipo'] ?? '')));
                $letra = addslashes(trim((string) ($venta['ven_letra'] ?? '')));
                $suc = (int) ($venta['ven_sucursal'] ?? 0);
                $nro = (int) ($venta['ven_nro'] ?? 0);
                if ($tipo === '' || $nro <= 0) {
                    continue;
                }
                $parts[] = "(veni_tipo='{$tipo}' AND veni_letra='{$letra}'"
                    ." AND veni_sucursal='{$suc}' AND veni_nro='{$nro}')";
            }
            if ($parts === []) {
                continue;
            }

            $where = ' WHERE veni_provincia IN ('.$provIn.')'
                .' AND veni_importe <> 0'
                .' AND ('.implode(' OR ', $parts).')';

            try {
                $filas = ApiAnita::decodificarListaFilas($api->apiCall([
                    'acc' => 'list',
                    'sistema' => 'ventas',
                    'tabla' => 'venibr',
                    'campos' => 'veni_tipo, veni_letra, veni_sucursal, veni_nro, veni_provincia, veni_porcentaje, veni_importe',
                    'whereArmado' => $where,
                    'orderBy' => 'veni_nro',
                    'curl_timeout' => $curlTimeout,
                ]));
            } catch (\Throwable $e) {
                Log::warning('IIBB venibr: error leyendo venibr por lote', [
                    'error' => $e->getMessage(),
                    'lote' => count($parts),
                ]);
                continue;
            }

            foreach ($filas as $fila) {
                $fila = (array) $fila;
                $clave = $this->claveComprobanteAnita(
                    (string) ($fila['veni_tipo'] ?? ''),
                    (string) ($fila['veni_letra'] ?? ''),
                    (int) ($fila['veni_sucursal'] ?? 0),
                    (int) ($fila['veni_nro'] ?? 0),
                );
                // Si hay más de una línea CABA en el mismo comprobante, sumar.
                if (isset($porClave[$clave])) {
                    $porClave[$clave]['veni_importe'] = (float) $porClave[$clave]['veni_importe']
                        + (float) ($fila['veni_importe'] ?? 0);
                    continue;
                }
                $porClave[$clave] = $fila;
            }
        }

        return $porClave;
    }

    private function claveComprobanteAnita(string $tipo, string $letra, int $sucursal, int $nro): string
    {
        return strtoupper(trim($tipo)).'|'
            .strtoupper(trim($letra)).'|'
            .$sucursal.'|'
            .$nro;
    }

    /**
     * Códigos a filtrar en venibr.veni_provincia.
     * Primero zonamult (como graba FacturacionService via codigoVenibrDesdeConcepto);
     * después el set histórico de IngresosBrutosProvinciaAnitaSupport (1/901, etc.).
     *
     * @return list<int>
     */
    private function codigosVenibrProvincia(Provincia $provincia): array
    {
        $codigos = [];
        $zona = ClienteAnitaZonamultSupport::codigoDesdeProvincia($provincia);
        if ($zona > 0) {
            $codigos[$zona] = $zona;
        }
        foreach (IngresosBrutosProvinciaAnitaSupport::codigosAnita($provincia) as $codigo) {
            $codigo = (int) $codigo;
            if ($codigo > 0) {
                $codigos[$codigo] = $codigo;
            }
        }

        return array_values($codigos);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function desdeVentaImpuestoErp(
        int $empresaId,
        string $fechaDesde,
        string $fechaHasta,
        Iibb_Presentacion_Config $config,
        Provincia $provincia,
    ): array {
        $nombreProv = trim((string) $provincia->nombre);
        $fragmentos = array_values(array_filter([
            $nombreProv,
            IngresosBrutosProvinciaAnitaSupport::esBuenosAires($provincia) ? 'Buenos Aires' : null,
            IngresosBrutosProvinciaAnitaSupport::esBuenosAires($provincia) ? 'BAI' : null,
            IngresosBrutosProvinciaAnitaSupport::esBuenosAires($provincia) ? 'ARBA' : null,
            IngresosBrutosProvinciaAnitaSupport::esCaba($provincia) ? 'CABA' : null,
            IngresosBrutosProvinciaAnitaSupport::esCaba($provincia) ? 'Capital Federal' : null,
            IngresosBrutosProvinciaAnitaSupport::esCaba($provincia) ? 'AGIP' : null,
            IngresosBrutosProvinciaAnitaSupport::esSalta($provincia) ? 'Salta' : null,
        ]));

        $ventas = Venta::query()
            ->select('venta.*')
            ->join('puntoventa', 'puntoventa.id', '=', 'venta.puntoventa_id')
            ->where('puntoventa.empresa_id', $empresaId)
            ->whereBetween('venta.fecha', [$fechaDesde, $fechaHasta])
            ->with(['venta_impuestos', 'clientes.condicionivas', 'tipotransacciones', 'puntoventas'])
            ->orderBy('venta.fecha')
            ->orderBy('venta.id')
            ->get();

        $out = [];
        foreach ($ventas as $venta) {
            $signo = SicoreVentaImpuestoSupport::signoVenta($venta);
            $coef = $this->coeficienteMonedaAnita($venta->moneda_id ?? 1, $venta->cotizacion ?? 1);
            foreach ($venta->venta_impuestos as $imp) {
                $concepto = trim((string) $imp->concepto);
                if (! $this->esPercepcionProvincia($concepto, $fragmentos)) {
                    continue;
                }
                // El fallback «IIBB» del matcher no alcanza para Salta: si no,
                // entrarían CABA y Buenos Aires. Hace falta la provincia del renglón
                // o la palabra Salta en el concepto.
                if (IngresosBrutosProvinciaAnitaSupport::esSalta($provincia)) {
                    $provImp = (int) ($imp->provincia_id ?? 0);
                    if ($provImp !== (int) $provincia->id && stripos($concepto, 'Salta') === false) {
                        continue;
                    }
                }
                $importe = round((float) $imp->importe * $signo * $coef, 2);
                if (abs($importe) < 0.001) {
                    continue;
                }
                $cliente = $venta->clientes;
                $tipoComp = (string) ($venta->tipotransacciones?->codigo ?? '01');
                $tipoDoc = match ($tipoComp) {
                    '02' => 'D',
                    '03' => 'C',
                    default => 'F',
                };
                $alicuota = 0.0;
                if (preg_match('/(\d+(?:[.,]\d+)?)\s*%/', $concepto, $m)) {
                    $alicuota = (float) str_replace(',', '.', $m[1]);
                }
                $letraReal = LibroIvaDigitalMapeosSupport::letraDesdeCodigoVenta((string) ($venta->codigo ?? ''));
                $letra = $letraReal !== '' ? $letraReal : 'A';
                $base = round(abs((float) ($venta->total ?? 0)) * $coef, 2);
                $iva = round(abs($this->ivaDesdeVentaImpuestos($venta)) * $coef, 2);
                $baseSujeto = round(abs((float) ($imp->baseimponible ?? 0)) * $signo * $coef, 2);

                $out[] = [
                    'origen' => 'venta_impuesto',
                    'iibb_config_id' => (int) $config->id,
                    'tipo' => 'percepciones',
                    'fecha_retencion' => (string) $venta->fecha,
                    'fecha_comp' => (string) $venta->fecha,
                    'nro_comp' => (int) ($venta->numerocomprobante ?? 0),
                    'nro_cert' => 0,
                    'sucursal' => (int) ($venta->puntoventas?->codigo ?? 0),
                    'letra' => $letra,
                    'tipo_documento' => $tipoDoc,
                    'base_calculo' => $base,
                    'base_sujeto' => $baseSujeto,
                    'importe_iva' => $iva,
                    'importe_comprobante' => $letra === 'B' ? $base : ($base + $iva),
                    'importe' => $importe,
                    'alicuota' => $alicuota,
                    'nro_documento' => $this->cuitInformado(
                        (string) ($cliente?->numerodocumento ?? ''),
                        (string) ($venta->nroinscripcion ?? ''),
                    ),
                    'codigo_proveedor' => (string) ($cliente?->codigo ?? ''),
                    'razon_social' => substr(trim((string) ($cliente?->nombre ?? $venta->nombre ?? '')), 0, 30),
                    'situacion_iva' => IngresosBrutosFormatoAgipSupport::situacionIvaDesdeCondicionErp(
                        $cliente?->condicionivas,
                    ),
                    'referencia' => sprintf('Perc.IIBB ERP %s', $concepto),
                    'venta_id' => (int) $venta->id,
                ];
            }
        }

        return $out;
    }

    private function empresaPercibeEnProvincia(int $empresaId, Provincia $provincia): bool
    {
        $jurisdiccion = (int) ($provincia->jurisdiccion ?? 0);
        if ($jurisdiccion <= 0) {
            return true;
        }

        return in_array(
            $jurisdiccion,
            EmpresaJurisdiccionIibbSupport::jurisdiccionesPercepcion($empresaId),
            true,
        );
    }

    /**
     * @param  list<string>  $fragmentos
     */
    private function esPercepcionProvincia(string $concepto, array $fragmentos): bool
    {
        if (stripos($concepto, 'Perc') === false && stripos($concepto, 'Percep') === false) {
            return false;
        }
        if (stripos($concepto, 'IVA') !== false) {
            return false;
        }
        foreach ($fragmentos as $frag) {
            if ($frag !== '' && stripos($concepto, $frag) !== false) {
                return true;
            }
        }

        return stripos($concepto, 'IIBB') !== false || stripos($concepto, 'Ing. Bruto') !== false;
    }

    /**
     * IVA del comprobante (no percepción IVA). Conceptos tipo "Iva 21%".
     */
    private function ivaDesdeVentaImpuestos(Venta $venta): float
    {
        $total = 0.0;
        foreach ($venta->venta_impuestos ?? [] as $imp) {
            $concepto = trim((string) ($imp->concepto ?? ''));
            if ($concepto === '' || ! $this->esConceptoIvaFactura($concepto)) {
                continue;
            }
            $total += (float) ($imp->importe ?? 0);
        }

        return $total;
    }

    private function esConceptoIvaFactura(string $concepto): bool
    {
        if (stripos($concepto, 'Perc') !== false || stripos($concepto, 'Percep') !== false) {
            return false;
        }
        // "Iva 21%", "Iva 21.000%", "IVA 10.5%" — no "Percepcion IVA".
        return (bool) preg_match('/\biva\b/i', $concepto);
    }

    /**
     * El maestro (climae) manda cuando tiene un CUIT real.
     * El cáscara RECEPTOR EVENTUAL guarda la palabra EVENTUAL: no es CUIT.
     * En ese caso manda el documento de la factura (ven_cuit_cli o nroinscripcion).
     */
    private function cuitInformado(string $maestro, string $comprobante): string
    {
        if ($this->cuitUtil($maestro)) {
            return IngresosBrutosFormatoArbaSupport::normalizarCuit($maestro);
        }
        if ($this->cuitUtil($comprobante)) {
            return IngresosBrutosFormatoArbaSupport::normalizarCuit($comprobante);
        }

        return IngresosBrutosFormatoArbaSupport::normalizarCuit($maestro);
    }

    private function cuitUtil(string $cuit): bool
    {
        $digits = preg_replace('/\D/', '', $cuit) ?? '';

        return strlen($digits) === 11 && $digits !== '00000000000';
    }

    /**
     * El CUIT que muestra IVA ventas está en la venta, no en el cliente cáscara.
     * La nota de crédito de AGIP tiene que citar la factura que percibió.
     *
     * @param  list<array<string, mixed>>  $registros
     * @return list<array<string, mixed>>
     */
    private function completarDesdeVentaErp(array $registros): array
    {
        if ($registros === []) {
            return $registros;
        }

        $nros = [];
        $fechas = [];
        foreach ($registros as $reg) {
            $nro = (int) ($reg['nro_comp'] ?? 0);
            if ($nro > 0) {
                $nros[$nro] = $nro;
            }
            $fecha = substr((string) ($reg['fecha_comp'] ?? ''), 0, 10);
            if ($fecha !== '') {
                $fechas[] = $fecha;
            }
        }
        if ($nros === [] || $fechas === []) {
            return $registros;
        }

        $ventas = Venta::query()
            ->select([
                'venta.id',
                'venta.nombre',
                'venta.total',
                'venta.nroinscripcion',
                'venta.numerocomprobante',
                'venta.fecha',
                'venta.codigo',
                'venta.puntoventa_id',
                'venta.venta_origen_id',
                'puntoventa.codigo as pv_codigo',
            ])
            ->join('puntoventa', 'puntoventa.id', '=', 'venta.puntoventa_id')
            ->whereBetween('venta.fecha', [min($fechas), max($fechas)])
            ->whereIn('venta.numerocomprobante', array_values($nros))
            ->get();

        $indice = [];
        foreach ($ventas as $venta) {
            $indice[$this->claveVenta($venta)] = $venta;
        }

        foreach ($registros as $i => $reg) {
            $clave = $this->claveRegistro($reg);
            $venta = $indice[$clave] ?? null;
            if (! $venta instanceof Venta) {
                continue;
            }

            $cuit = IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($venta->nroinscripcion ?? ''));
            if ($this->cuitUtil($cuit)) {
                $registros[$i]['nro_documento'] = $cuit;
            }
            $nombre = trim((string) ($venta->nombre ?? ''));
            if ($nombre !== '' && trim((string) ($registros[$i]['razon_social'] ?? '')) === '') {
                $registros[$i]['razon_social'] = substr($nombre, 0, 30);
            }

            if (! IngresosBrutosFormatoAgipSupport::esNotaCredito($reg)) {
                continue;
            }

            $origen = $this->facturaOrigen($venta);
            if ($origen === null) {
                continue;
            }

            $registros[$i]['origen_sucursal'] = (int) preg_replace('/\D/', '', (string) ($origen->pv_codigo ?? ''));
            $registros[$i]['origen_nro'] = (int) $origen->numerocomprobante;
            $registros[$i]['origen_fecha'] = substr((string) $origen->fecha, 0, 10);
        }

        return $registros;
    }

    private function claveVenta(Venta $venta): string
    {
        $sucursal = (int) preg_replace('/\D/', '', (string) ($venta->pv_codigo ?? ''));
        $letra = LibroIvaDigitalMapeosSupport::letraDesdeCodigoVenta((string) ($venta->codigo ?? ''));
        $tipo = $this->tipoDocumentoDesdeCodigoVenta((string) ($venta->codigo ?? ''));

        return $tipo.'|'.$letra.'|'.$sucursal.'|'.(int) $venta->numerocomprobante.'|'.substr((string) $venta->fecha, 0, 10);
    }

    /**
     * @param  array<string, mixed>  $reg
     */
    private function claveRegistro(array $reg): string
    {
        return strtoupper(substr((string) ($reg['tipo_documento'] ?? 'F'), 0, 1))
            .'|'.strtoupper(substr(trim((string) ($reg['letra'] ?? '')).' ', 0, 1))
            .'|'.(int) ($reg['sucursal'] ?? 0)
            .'|'.(int) ($reg['nro_comp'] ?? 0)
            .'|'.substr((string) ($reg['fecha_comp'] ?? ''), 0, 10);
    }

    /**
     * Primero el comprobante aplicado. Si la nota no lo tiene, la factura del
     * mismo punto de venta, letra e importe (la 155 de Blinken no quedó enlazada).
     */
    private function facturaOrigen(Venta $nc): ?Venta
    {
        $origenId = (int) ($nc->venta_origen_id ?? 0);
        if ($origenId > 0) {
            $origen = $this->ventaConPuntoVenta($origenId);
            if ($origen !== null) {
                return $origen;
            }
        }

        return $this->facturaOrigenPorImporte($nc);
    }

    private function ventaConPuntoVenta(int $ventaId): ?Venta
    {
        $venta = Venta::query()
            ->select([
                'venta.id',
                'venta.nombre',
                'venta.total',
                'venta.nroinscripcion',
                'venta.numerocomprobante',
                'venta.fecha',
                'venta.codigo',
                'venta.puntoventa_id',
                'puntoventa.codigo as pv_codigo',
            ])
            ->join('puntoventa', 'puntoventa.id', '=', 'venta.puntoventa_id')
            ->where('venta.id', $ventaId)
            ->first();

        return $venta instanceof Venta ? $venta : null;
    }

    private function facturaOrigenPorImporte(Venta $nc): ?Venta
    {
        $total = round(abs((float) $nc->total), 2);
        $fecha = substr((string) $nc->fecha, 0, 10);
        $puntoventaId = (int) ($nc->puntoventa_id ?? 0);
        if ($total < 0.01 || $fecha === '' || $puntoventaId <= 0) {
            return null;
        }

        $tsDesde = strtotime($fecha.' -120 days');
        $tsHasta = strtotime($fecha.' +60 days');
        if ($tsDesde === false || $tsHasta === false) {
            return null;
        }
        $desde = date('Y-m-d', $tsDesde);
        $hasta = date('Y-m-d', $tsHasta);
        $letraNc = LibroIvaDigitalMapeosSupport::letraDesdeCodigoVenta((string) ($nc->codigo ?? ''));
        $nombreNc = $this->nombreClave((string) ($nc->nombre ?? ''));

        $candidatos = Venta::query()
            ->select([
                'venta.id',
                'venta.nombre',
                'venta.total',
                'venta.nroinscripcion',
                'venta.numerocomprobante',
                'venta.fecha',
                'venta.codigo',
                'venta.puntoventa_id',
                'puntoventa.codigo as pv_codigo',
            ])
            ->join('puntoventa', 'puntoventa.id', '=', 'venta.puntoventa_id')
            ->where('venta.puntoventa_id', $puntoventaId)
            ->where('venta.id', '!=', (int) $nc->id)
            ->where('venta.total', '>', 0)
            ->whereBetween('venta.fecha', [$desde, $hasta])
            ->whereRaw('ABS(venta.total - ?) < 0.05', [$total])
            ->get();

        $mismaLetra = [];
        $mismoNombre = [];
        foreach ($candidatos as $candidato) {
            if (! $candidato instanceof Venta) {
                continue;
            }
            if ($this->tipoDocumentoDesdeCodigoVenta((string) $candidato->codigo) !== 'F') {
                continue;
            }
            if (LibroIvaDigitalMapeosSupport::letraDesdeCodigoVenta((string) $candidato->codigo) !== $letraNc) {
                continue;
            }
            $mismaLetra[] = $candidato;
            if ($nombreNc !== '' && $this->nombreClave((string) $candidato->nombre) === $nombreNc) {
                $mismoNombre[] = $candidato;
            }
        }

        $pool = $mismoNombre !== [] ? $mismoNombre : $mismaLetra;
        if ($pool === []) {
            return null;
        }
        if (count($pool) === 1) {
            return $pool[0];
        }

        usort($pool, function (Venta $a, Venta $b) use ($fecha): int {
            $da = abs((int) strtotime(substr((string) $a->fecha, 0, 10)) - (int) strtotime($fecha));
            $db = abs((int) strtotime(substr((string) $b->fecha, 0, 10)) - (int) strtotime($fecha));

            return $da <=> $db;
        });

        $fechaA = substr((string) $pool[0]->fecha, 0, 10);
        $fechaB = substr((string) $pool[1]->fecha, 0, 10);
        $distA = abs((int) strtotime($fechaA) - (int) strtotime($fecha));
        $distB = abs((int) strtotime($fechaB) - (int) strtotime($fecha));

        return $distA < $distB ? $pool[0] : null;
    }

    private function nombreClave(string $nombre): string
    {
        $nombre = strtoupper(trim($nombre));
        $nombre = preg_replace('/[^A-Z0-9 ]/', ' ', $nombre) ?? $nombre;
        $nombre = preg_replace('/\s+/', ' ', $nombre) ?? $nombre;

        return trim($nombre);
    }

    private function tipoDocumentoDesdeCodigoVenta(string $codigo): string
    {
        $codigo = strtoupper(trim($codigo));
        if (str_starts_with($codigo, 'NC')) {
            return 'C';
        }
        if (str_starts_with($codigo, 'ND')) {
            return 'D';
        }

        return 'F';
    }

    /**
     * Misma prioridad que el CUIT: ficha del cliente y, si no hay, el nombre de la factura.
     */
    private function razonSocialInformada(string $maestro, string $comprobante): string
    {
        $maestro = trim($maestro);
        $nombre = $maestro !== '' ? $maestro : trim($comprobante);

        return substr($nombre, 0, 30);
    }

    /**
     * Misma moneda que el peso: coeficiente 1. Moneda extranjera: la cotización del comprobante.
     */
    private function coeficienteMonedaAnita(mixed $codigoMoneda, mixed $cotizacion): float
    {
        $moneda = (int) $codigoMoneda;
        $cot = (float) $cotizacion;

        return calculaCoeficienteMoneda(1, $moneda > 0 ? $moneda : 1, $cot > 0 ? $cot : 1.0);
    }

    private function tipoDocumentoArba(string $tipoCompAnita): string
    {
        $t = strtoupper(trim($tipoCompAnita));
        if (str_starts_with($t, 'ND') || $t === '02') {
            return 'D';
        }
        if (str_starts_with($t, 'NC') || $t === '03') {
            return 'C';
        }

        return 'F';
    }
}
