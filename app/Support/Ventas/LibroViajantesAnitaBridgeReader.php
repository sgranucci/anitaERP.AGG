<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\ApiAnita;
use App\Support\Compras\AnitaImport\PagoproveedorAnitaImportEmpresaSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportClaveSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportFormatoSupport;
use Illuminate\Support\Facades\Log;

/**
 * Lectura Anita de venta + auxpag para el libro de viajantes (l-viajante.c).
 * COA nunca se listan.
 */
final class LibroViajantesAnitaBridgeReader
{
    // El Bierzo: CUIT = ven_cuit_cli (no ven_cuit_cliente del .def histórico).
    // Nombre y dirección al final: el bridge parte por | sin respetar escape.
    private const VENTA_CAMPOS = 'ven_cliente,ven_tipo,ven_letra,ven_sucursal,ven_nro,ven_fecha,ven_monto,'
        .'ven_gravado,ven_gravado_ot,ven_exento,ven_logistica,ven_cod_mon,ven_cotizacion,'
        .'ven_vendedor,ven_terminal,ven_empresa,ven_cuit_cli,ven_nombre_cliente,ven_direccion_cli';

    /**
     * Campos auxpag reales El Bierzo (CobranzaAnitaCheBanEsquemaSupport).
     * axp_tipo_ap = medio o comprobante aplicado; no existe axp_tipo_apli / axp_sucursal_comp.
     */
    private const AUXPAG_CAMPOS = 'axp_pro,axp_fecha,axp_rec,axp_tipo,axp_nro,axp_tipo_ap,'
        .'axp_monto_ap,axp_cod_mon_co,axp_letra_comp,axp_sucursal,axp_vendedor,'
        .'axp_letra_cob,axp_sucursal_cob';

    private const CLIMAE_CAMPOS = 'clim_cliente,clim_cuit,clim_nombre';

    // stkv_nro_orden: l-viajante recorre mkstkmov3 y el último precio vale para el renglón bonificado.
    private const STKMOV_CAMPOS = 'stkv_tipo,stkv_letra,stkv_sucursal,stkv_nro,stkv_nro_orden,stkv_articulo,'
        .'stkv_cantidad,stkv_precio,stkv_cod_impuesto,stkv_descuento,stkv_dto_gral';

    public function __construct(
        private readonly ApiAnita $api = new ApiAnita,
    ) {}

    /**
     * @param  list<string>  $errores
     * @return list<array<string, mixed>>
     */
    public function listarVentas(
        int $empresaId,
        string $fechaDesdeYmd,
        string $fechaHastaYmd,
        array &$errores = [],
    ): array {
        $desde = ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($fechaDesdeYmd);
        $hasta = ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($fechaHastaYmd);
        if ($desde <= 0 || $hasta <= 0) {
            return [];
        }

        $empresaAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);
        $where = ' WHERE ven_fecha BETWEEN '.$desde.' AND '.$hasta
            .' AND '.$this->whereEmpresaCampo('ven_empresa', $empresaAnita);

        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        $filas = $this->listar(
            (string) ($perfil['sistema'] ?? 'ventas'),
            'venta',
            self::VENTA_CAMPOS,
            $where,
            'ven_vendedor, ven_fecha, ven_tipo, ven_sucursal, ven_nro',
            $errores,
            'libro-viajante-venta',
        );

        $out = [];
        foreach ($filas as $fila) {
            $tipo = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['ven_tipo'] ?? ''));
            if ($tipo === '' || $tipo === 'PRE' || LibroViajantesListadoFiltros::esTipoExcluidoSiempre($tipo)) {
                continue;
            }
            $direccion = strtoupper(trim((string) ($fila['ven_direccion_cli'] ?? '')));
            if (str_starts_with($direccion, 'ANULADA') || str_starts_with($direccion, 'MOVIMIENTO ANULADO')) {
                continue;
            }
            $out[] = $fila;
        }

        return $out;
    }

    /**
     * Líneas auxpag de cobro (CO* excepto COA) con aplicación a comprobante de venta.
     *
     * @param  list<string>  $errores
     * @return list<array<string, mixed>>
     */
    public function listarAplicacionesCobranza(
        int $empresaId,
        string $fechaDesdeYmd,
        string $fechaHastaYmd,
        array &$errores = [],
    ): array {
        $desde = ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($fechaDesdeYmd);
        $hasta = ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($fechaHastaYmd);
        if ($desde <= 0 || $hasta <= 0) {
            return [];
        }

        $empresaAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);
        $campos = self::AUXPAG_CAMPOS;
        $where = ' WHERE axp_fecha BETWEEN '.$desde.' AND '.$hasta;
        if (PagoproveedorAnitaImportEmpresaSupport::auxpagTieneEmpresa()) {
            $where .= ' AND '.$this->whereEmpresaCampo('axp_empresa', $empresaAnita);
            $campos .= ',axp_empresa';
        }

        $filas = $this->listar(
            'che_ban',
            'auxpag',
            $campos,
            $where,
            'axp_vendedor, axp_fecha, axp_rec',
            $errores,
            'libro-viajante-auxpag',
        );

        $out = [];
        foreach ($filas as $fila) {
            $tipo = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['axp_tipo'] ?? ''));
            if (! LibroViajantesListadoFiltros::esTipoCobranzaAdmitido($tipo)) {
                continue;
            }

            $tipoApli = ClienteCuentacorrienteAnitaImportClaveSupport::tipo(
                (string) ($fila['axp_tipo_ap'] ?? ''),
            );
            // Medios (ATE/CHT/…) no son aplicación a factura: l-viajante hace lee(venta) y sale.
            if ($tipoApli === '' || in_array($tipoApli, ['ATE', 'CHT', 'CTC', 'MUL', 'BFR', 'BFA', 'BNA', 'BPR', 'DOT', 'EFE'], true)) {
                // COC apunta a FAC por letra/sucursal/rec del propio cobro.
                if ($tipo !== 'COC') {
                    continue;
                }
            }

            $out[] = $fila;
        }

        return $out;
    }

    /**
     * @param  list<array{tipo:string,letra:string,sucursal:int,nro:int}>  $claves
     * @param  list<string>  $errores
     * @return array<string, array<string, mixed>> claveDocumento => fila venta
     */
    public function indexarVentasPorClave(array $claves, array &$errores = []): array
    {
        if ($claves === []) {
            return [];
        }

        $porTipo = [];
        foreach ($claves as $c) {
            $tipo = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($c['tipo'] ?? ''));
            $nro = (int) ($c['nro'] ?? 0);
            if ($tipo === '' || $nro <= 0) {
                continue;
            }
            $porTipo[$tipo][$nro] = true;
        }

        $index = [];
        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        $sistema = (string) ($perfil['sistema'] ?? 'ventas');

        foreach ($porTipo as $tipo => $nrosSet) {
            $nros = array_keys($nrosSet);
            foreach (array_chunk($nros, 80) as $chunk) {
                $where = " WHERE ven_tipo = '".$tipo."' AND ven_nro IN (".implode(',', array_map('intval', $chunk)).')';
                $filas = $this->listar(
                    $sistema,
                    'venta',
                    self::VENTA_CAMPOS,
                    $where,
                    'ven_tipo, ven_nro',
                    $errores,
                    'libro-viajante-venta-lookup',
                );
                foreach ($filas as $fila) {
                    $t = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['ven_tipo'] ?? ''));
                    $letra = ClienteCuentacorrienteAnitaImportClaveSupport::letra((string) ($fila['ven_letra'] ?? ''));
                    $suc = (int) ($fila['ven_sucursal'] ?? 0);
                    $nro = (int) ($fila['ven_nro'] ?? 0);
                    $clave = ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento($t, $letra, $suc, $nro);
                    $index[$clave] = $fila;
                }
            }
        }

        return $index;
    }

    /**
     * @param  list<string>  $codigosCliente  padded 6
     * @param  list<string>  $errores
     * @return array<string, array<string, mixed>> clim_cliente => fila
     */
    public function indexarClimae(array $codigosCliente, array &$errores = []): array
    {
        $codigosCliente = array_values(array_unique(array_filter(array_map(
            static fn ($c) => ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita((string) $c),
            $codigosCliente,
        ))));
        if ($codigosCliente === []) {
            return [];
        }

        $index = [];
        foreach (array_chunk($codigosCliente, 40) as $chunk) {
            $in = implode(',', array_map(fn ($c) => "'".$this->esc($c)."'", $chunk));
            $filas = $this->listar(
                'ventas',
                'climae',
                self::CLIMAE_CAMPOS,
                ' WHERE clim_cliente IN ('.$in.')',
                'clim_cliente',
                $errores,
                'libro-viajante-climae',
            );
            foreach ($filas as $fila) {
                $cod = ClienteCuentacorrienteAnitaImportClaveSupport::clienteCodigoAnita(
                    (string) ($fila['clim_cliente'] ?? ''),
                );
                if ($cod !== '') {
                    $index[$cod] = $fila;
                }
            }
        }

        return $index;
    }

    /**
     * Líneas stkmov de los comprobantes (NCB/NDB de bonificación en liquidación).
     *
     * @param  list<array{tipo:string,letra:string,sucursal:int,nro:int}>  $claves
     * @param  list<string>  $errores
     * @return array<string, list<array<string, mixed>>> claveDocumento => líneas
     */
    public function indexarStkmovPorClave(array $claves, array &$errores = []): array
    {
        if ($claves === []) {
            return [];
        }

        $porTipo = [];
        foreach ($claves as $c) {
            $tipo = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($c['tipo'] ?? ''));
            $nro = (int) ($c['nro'] ?? 0);
            if ($tipo === '' || $nro <= 0) {
                continue;
            }
            $porTipo[$tipo][$nro] = true;
        }

        $index = [];
        foreach ($porTipo as $tipo => $nrosSet) {
            $nros = array_keys($nrosSet);
            foreach (array_chunk($nros, 80) as $chunk) {
                $where = " WHERE stkv_tipo = '".$this->esc($tipo)."' AND stkv_nro IN ("
                    .implode(',', array_map('intval', $chunk)).')';
                $filas = $this->listar(
                    'ventas',
                    'stkmov',
                    self::STKMOV_CAMPOS,
                    $where,
                    'stkv_tipo, stkv_nro, stkv_nro_orden',
                    $errores,
                    'libro-viajante-stkmov',
                );
                foreach ($filas as $fila) {
                    $t = ClienteCuentacorrienteAnitaImportClaveSupport::tipo((string) ($fila['stkv_tipo'] ?? ''));
                    $letra = ClienteCuentacorrienteAnitaImportClaveSupport::letra((string) ($fila['stkv_letra'] ?? ''));
                    $suc = (int) ($fila['stkv_sucursal'] ?? 0);
                    $nro = (int) ($fila['stkv_nro'] ?? 0);
                    $clave = ClienteCuentacorrienteAnitaImportClaveSupport::claveDocumento($t, $letra, $suc, $nro);
                    $index[$clave][] = $fila;
                }
            }
        }

        foreach ($index as $clave => $lineas) {
            $ordenados = [];
            foreach ($lineas as $i => $linea) {
                $ordenados[] = ['i' => $i, 'linea' => $linea];
            }
            usort($ordenados, static function (array $a, array $b): int {
                $cmp = ((int) ($a['linea']['stkv_nro_orden'] ?? 0)) <=> ((int) ($b['linea']['stkv_nro_orden'] ?? 0));
                if ($cmp !== 0) {
                    return $cmp;
                }

                return $a['i'] <=> $b['i'];
            });
            $index[$clave] = array_map(static fn (array $x) => $x['linea'], $ordenados);
        }

        return $index;
    }

    private function esc(string $valor): string
    {
        return str_replace("'", "''", $valor);
    }

    private function whereEmpresaCampo(string $campo, int $empresaAnita): string
    {
        $ids = [0];
        if ($empresaAnita > 0) {
            $ids[] = $empresaAnita;
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));

        return $campo.' IN ('.implode(',', $ids).')';
    }

    /**
     * @param  list<string>  $errores
     * @return list<array<string, mixed>>
     */
    private function listar(
        string $sistema,
        string $tabla,
        string $campos,
        string $whereArmado,
        string $orderBy,
        array &$errores,
        string $contexto,
    ): array {
        try {
            $raw = $this->api->apiCall([
                'acc' => 'list',
                'sistema' => $sistema,
                'tabla' => $tabla,
                'campos' => $campos,
                'whereArmado' => $whereArmado,
                'orderBy' => $orderBy,
            ]);
        } catch (\Throwable $e) {
            $errores[] = "Anita {$contexto}: ".$e->getMessage();
            Log::warning('LibroViajantesAnitaBridgeReader', [
                'contexto' => $contexto,
                'error' => $e->getMessage(),
            ]);

            return [];
        }

        $msg = ApiAnita::extraerMensajeError(is_string($raw) ? $raw : null);
        if ($msg !== null) {
            $errores[] = "Anita {$contexto}: {$msg}";

            return [];
        }

        $filas = ApiAnita::decodificarListaFilas(is_string($raw) ? $raw : '');
        $out = [];
        foreach ($filas as $fila) {
            if (is_array($fila)) {
                $out[] = $fila;
            } elseif (is_object($fila)) {
                $out[] = (array) $fila;
            }
        }

        return $out;
    }
}
