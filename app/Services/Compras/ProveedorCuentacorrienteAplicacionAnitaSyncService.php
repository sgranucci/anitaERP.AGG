<?php

namespace App\Services\Compras;

use App\ApiAnita;
use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Proveedor_Cuentacorriente;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Models\Contable\Asiento;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Support\Compras\AnitaImport\ComprobanteProveedorAnitaImportClaveSupport;
use App\Support\Compras\AnitaImport\ProveedorCuentacorrienteAnitaImportFormatoSupport;
use App\Support\Compras\ComprobanteProveedorAnitaSyncEstado;
use App\Support\Compras\PagoproveedorDevolucionRetencionSupport;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\AplicacionCuentacorrienteAnitaLadoSupport;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\AplmovpAnitaMapper;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\PromovPagadoAnitaMapper;
use App\Support\Compras\AnitaSync\AplicacionCuentacorriente\PromovPagoAnitaMapper;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Espejo ERP → Anita de una aplicación de CC: aplmovp + promov.prov_t_pagado.
 *
 * @phpstan-import-type Lado from AplicacionCuentacorrienteAnitaLadoSupport
 */
class ProveedorCuentacorrienteAplicacionAnitaSyncService
{
    private const RELACIONES_CC = [
        'proveedores',
        'empresas',
        'comprobante_proveedores.tipotransaccion_compras',
        'comprobante_proveedor_cuotas',
        'pagoproveedores.monedas',
        'monedas',
        'comprobante_proveedores.monedas',
    ];

    public function syncPorIdsAplicacion(array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return;
        }

        $aplicaciones = Proveedor_Cuentacorriente_Aplicacion::query()
            ->whereIn('id', $ids)
            ->where('total', '<', 0)
            ->get();

        foreach ($aplicaciones as $apl) {
            $this->syncAplicar($apl);
        }
    }

    public function syncPorPagoproveedor(int $pagoproveedorId): void
    {
        if ($pagoproveedorId <= 0) {
            return;
        }

        $pago = Pagoproveedor::query()->find($pagoproveedorId);
        if ($pago !== null && PagoproveedorDevolucionRetencionSupport::esDevolucion($pago)) {
            return;
        }

        // Si la OP cambió de proveedor (o de OPP/OPA), la cabecera vieja no comparte
        // la clave del proveedor actual y el alta nueva la dejaría duplicada.
        if ($pago !== null) {
            $this->limpiarCabecerasAnitaAjenas($pago);
        }

        $aplicaciones = Proveedor_Cuentacorriente_Aplicacion::query()
            ->where('pagoproveedor_id', $pagoproveedorId)
            ->where('total', '<', 0)
            ->orderBy('id')
            ->get();

        // Cada aplicación es independiente: si una FAC no tiene promov, no debe
        // impedir la cabecera promov de la OP (ni el resto de aplicaciones).
        $errores = [];
        foreach ($aplicaciones as $apl) {
            try {
                $this->syncAplicar($apl);
            } catch (Throwable $e) {
                $errores[] = $e->getMessage();
                Log::warning('anita_bridge.fallo', [
                    'contexto' => 'aplmovp sync OP '.$pagoproveedorId.' apl '.$apl->id,
                    'mensaje' => $e->getMessage(),
                ]);
            }
        }

        $this->sincronizarPromovCabeceraPago($pagoproveedorId);

        if ($errores !== []) {
            throw new RuntimeException(implode('; ', $errores));
        }
    }

    /**
     * Anulación física: deshace aplmovp / t_pagado de facturas y borra la cabecera
     * promov de la OP (y AOP del mismo nro si hubiera). Debe llamarse antes de
     * borrar las aplicaciones ERP.
     */
    public function revertirYEliminarPagoAnita(Pagoproveedor $pago): void
    {
        $pagoId = (int) $pago->id;
        if ($pagoId <= 0) {
            return;
        }

        $aplicaciones = Proveedor_Cuentacorriente_Aplicacion::query()
            ->where('pagoproveedor_id', $pagoId)
            ->where('total', '<', 0)
            ->orderBy('id')
            ->get();

        foreach ($aplicaciones as $apl) {
            try {
                $this->revertir($this->snapshotDesdeAplicacion($apl));
            } catch (\Throwable $e) {
                Log::warning('anita_bridge.fallo', [
                    'contexto' => 'aplmovp revertir anulación física OP '.$pagoId.' apl '.$apl->id,
                    'mensaje' => $e->getMessage(),
                ]);
                throw new RuntimeException(
                    'No se pudo revertir en Anita la aplicación CC #'.$apl->id.' de la OP: '.$e->getMessage(),
                    0,
                    $e
                );
            }
        }

        $this->eliminarPromovCabeceraPorPago($pago);
    }

    /**
     * Saca de Anita la cabecera promov (y sus aplmovp) que quedó con otro proveedor
     * o con el tipo anterior de esta misma OP. No toca la OPP/OPA hermana que
     * comparte número (OPA de sobrante).
     */
    private function limpiarCabecerasAnitaAjenas(Pagoproveedor $pago): void
    {
        $pago->loadMissing(['proveedores', 'empresas']);

        $proveedor = ComprobanteProveedorAnitaImportClaveSupport::proveedorCodigoAnita(
            (string) ($pago->proveedores?->codigo ?? '')
        );
        $nro = (int) ($pago->numerotransaccion ?? 0);
        $tipo = ComprobanteProveedorAnitaImportClaveSupport::tipo(
            (string) ($pago->tipocomprobante ?: 'OPP')
        );
        if ($proveedor === '' || $nro <= 0 || ! $this->esTipoPagoAnita($tipo)) {
            return;
        }

        $empresa = SicoreEmpresaAnitaSupport::codigoEmpresaAnita((int) $pago->empresa_id);
        if ($empresa <= 0) {
            $empresa = (int) ($pago->empresas?->codigo ?? $pago->empresa_id ?? 0);
        }
        $sucursal = (int) ($pago->sucursal ?? 1);
        $letra = (string) ($pago->letra ?? ' ');
        if ($letra === '') {
            $letra = ' ';
        }

        $perfil = ProveedorCuentacorrienteAnitaImportFormatoSupport::perfil();
        $empresaFiltro = ! empty($perfil['tiene_empresa']) && $empresa > 0 ? $empresa : null;

        // Si otra OP viva tiene el mismo tipo y número, no se toca: la OPA de
        // sobrante reusa el número de la OPP y las secuencias OPP/OPA son distintas.
        if (! $this->existeOtraOpMismoNumero($pago, $tipo)) {
            $this->limpiarPromovAjenoAlProveedor($proveedor, $tipo, $letra, $sucursal, $nro, $empresa, $empresaFiltro);
        }

        $tipoAnterior = match ($tipo) {
            'OPA' => 'OPP',
            'OPP' => 'OPA',
            default => null,
        };
        if ($tipoAnterior !== null && ! $this->existeOtraOpMismoNumero($pago, $tipoAnterior)) {
            $this->limpiarPromovAjenoAlProveedor('', $tipoAnterior, $letra, $sucursal, $nro, $empresa, $empresaFiltro);
        }
    }

    /**
     * @param  string  $proveedorActual  vacío = borrar todas las cabeceras de ese tipo/número
     */
    private function limpiarPromovAjenoAlProveedor(
        string $proveedorActual,
        string $tipo,
        string $letra,
        int $sucursal,
        int $nro,
        int $empresa,
        ?int $empresaFiltro,
    ): void {
        $sistema = (string) config('comprobante_proveedor.anita_sistema_compras', 'compras');
        $parsed = ApiAnita::parsearRespuestaLista((new ApiAnita)->apiCall([
            'acc' => 'list',
            'sistema' => $sistema,
            'tabla' => 'promov',
            'campos' => 'prov_proveedor,prov_tipo,prov_letra,prov_sucursal,prov_nro,prov_nro_cuota,prov_nro_interno',
            'whereArmado' => PromovPagadoAnitaMapper::whereCabecerasComprobante($tipo, $sucursal, $nro, $empresaFiltro),
        ]));
        if ($parsed['error_lectura'] !== null) {
            throw new RuntimeException(
                'No se pudo leer promov Anita de '.$tipo.' '.$nro.' antes de limpiar la cabecera anterior: '
                .$parsed['error_lectura']
            );
        }

        $creditoActual = AplicacionCuentacorrienteAnitaLadoSupport::armar(
            $proveedorActual !== '' ? $proveedorActual : '000000',
            $tipo,
            $letra,
            $sucursal,
            $nro,
            0,
            0,
            $empresa,
        );

        foreach ($parsed['filas'] as $fila) {
            $a = (array) $fila;
            $proveedorFila = ComprobanteProveedorAnitaImportClaveSupport::proveedorCodigoAnita(
                (string) ($a['prov_proveedor'] ?? '')
            );
            if ($proveedorFila === '') {
                continue;
            }
            if ($proveedorActual !== '' && $proveedorFila === $proveedorActual) {
                continue;
            }

            $creditoViejo = AplicacionCuentacorrienteAnitaLadoSupport::armar(
                $proveedorFila,
                $tipo,
                (string) ($a['prov_letra'] ?? $letra),
                (int) ($a['prov_sucursal'] ?? $sucursal),
                $nro,
                (int) ($a['prov_nro_interno'] ?? 0),
                (int) ($a['prov_nro_cuota'] ?? 0),
                $empresa,
            );
            $this->revertirAplmovpDeCreditoAjeno($creditoViejo);
            $this->borrarPromovCuota($creditoViejo);
        }

        // Aplicaciones del número con otro proveedor, aunque la cabecera promov ya no esté.
        if ($proveedorActual !== '') {
            $this->revertirAplmovpDeCreditoAjeno($creditoActual, true);
        }
    }

    /**
     * @param  Lado  $credito
     */
    private function revertirAplmovpDeCreditoAjeno(array $credito, bool $soloOtrosProveedores = false): void
    {
        $where = $soloOtrosProveedores
            ? AplmovpAnitaMapper::whereCreditoDeOtroProveedor($credito)
            : AplmovpAnitaMapper::whereDocumento($credito);

        $parsed = ApiAnita::parsearRespuestaLista((new ApiAnita)->apiCall([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'campos' => 'aplvp_proveedor,aplvp_tipo,aplvp_letra,aplvp_sucursal,aplvp_nro,aplvp_nro_cuota,'
                .'aplvp_fecha,aplvp_monto,aplvp_tipo_cob,aplvp_letra_cob,aplvp_sucursal_cob,aplvp_nro_cob,aplvp_nro_interno',
            'whereArmado' => $where,
        ]));
        if ($parsed['error_lectura'] !== null) {
            throw new RuntimeException(
                'No se pudo leer aplmovp Anita de '.$credito['etiqueta'].' al limpiar el proveedor anterior: '
                .$parsed['error_lectura']
            );
        }

        $deudas = [];
        foreach ($parsed['filas'] as $fila) {
            $a = (array) $fila;
            $deuda = AplicacionCuentacorrienteAnitaLadoSupport::armar(
                (string) ($a['aplvp_proveedor'] ?? ''),
                (string) ($a['aplvp_tipo'] ?? ''),
                (string) ($a['aplvp_letra'] ?? ' '),
                (int) ($a['aplvp_sucursal'] ?? 0),
                (int) ($a['aplvp_nro'] ?? 0),
                (int) ($a['aplvp_nro_interno'] ?? 0),
                (int) ($a['aplvp_nro_cuota'] ?? 0),
                (int) ($credito['empresa'] ?? 0),
            );
            $creditoFila = AplicacionCuentacorrienteAnitaLadoSupport::armar(
                (string) ($a['aplvp_proveedor'] ?? $credito['proveedor']),
                (string) ($a['aplvp_tipo_cob'] ?? $credito['tipo']),
                (string) ($a['aplvp_letra_cob'] ?? $credito['letra']),
                (int) ($a['aplvp_sucursal_cob'] ?? $credito['sucursal']),
                (int) ($a['aplvp_nro_cob'] ?? $credito['numero']),
                0,
                0,
                (int) ($credito['empresa'] ?? 0),
            );
            $fecha = trim((string) ($a['aplvp_fecha'] ?? ''));
            $monto = (float) ($a['aplvp_monto'] ?? 0);
            $this->borrarAplmovp($deuda, $creditoFila, $fecha, $monto);

            $claveDeuda = $deuda['proveedor'].'|'.$deuda['tipo'].'|'.$deuda['sucursal'].'|'.$deuda['numero'].'|'.$deuda['nro_cuota'];
            if ($deuda['tipo'] !== $creditoFila['tipo'] || $deuda['numero'] !== $creditoFila['numero']) {
                $deudas[$claveDeuda] = $deuda;
            }
        }

        foreach ($deudas as $deuda) {
            $this->actualizarTPagadoDesdeAnita($deuda);
        }
    }

    /**
     * @param  Lado  $lado
     */
    private function borrarPromovCuota(array $lado): void
    {
        try {
            (new ApiAnita)->apiCallEscritura([
                'acc' => 'delete',
                'tabla' => 'promov',
                'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
                'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
            ], 'promov delete cabecera anterior '.$lado['etiqueta'].' prov '.$lado['proveedor']);
        } catch (RuntimeException $e) {
            Log::warning('anita_bridge.fallo', [
                'contexto' => 'promov delete cabecera anterior '.$lado['etiqueta'],
                'mensaje' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Recalcula prov_t_pagado de una factura cuyo aplmovp se borró al cambiar el proveedor de la OP.
     *
     * @param  Lado  $lado
     */
    private function actualizarTPagadoDesdeAnita(array $lado): void
    {
        if ($this->omitirActualizarTPagadoPromov((string) ($lado['tipo'] ?? ''))) {
            return;
        }

        $filasApl = $this->listarAplmovpDocumento($lado, true);
        if ($filasApl === null) {
            return;
        }
        $filasApl = AplicacionCuentacorrienteAnitaLadoSupport::filasParaTPagado(
            $filasApl,
            (string) ($lado['tipo'] ?? '')
        );
        $tPagado = AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeFilasAplmovp($filasApl);
        $fechaYmd = AplicacionCuentacorrienteAnitaLadoSupport::fechaPagoYmdDesdeFilasAplmovp($filasApl);
        $ref = null;
        if ($tPagado < 0.0001) {
            $fechaYmd = '0';
        }

        $parsed = $this->listarPromovCuota($lado);
        if ($parsed['error_lectura'] !== null || $parsed['filas'] === []) {
            Log::warning('anita_bridge.fallo', [
                'contexto' => 'promov t_pagado tras cambio de proveedor '.$lado['etiqueta'],
                'mensaje' => $parsed['error_lectura'] ?? 'promov ausente',
            ]);

            return;
        }

        (new ApiAnita)->apiCallEscritura([
            'acc' => 'update',
            'tabla' => 'promov',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'valores' => PromovPagadoAnitaMapper::valoresUpdate($tPagado, $fechaYmd, $ref),
            'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
        ], 'promov t_pagado tras cambio de proveedor '.$lado['etiqueta']);
    }

    private function existeOtraOpMismoNumero(Pagoproveedor $pago, string $tipo): bool
    {
        return Pagoproveedor::query()
            ->where('empresa_id', (int) $pago->empresa_id)
            ->where('sucursal', (int) ($pago->sucursal ?? 1))
            ->where('numerotransaccion', (string) $pago->numerotransaccion)
            ->where('tipocomprobante', $tipo)
            ->whereKeyNot((int) $pago->id)
            ->exists();
    }

    /**
     * Borra promov de la OP y de un eventual AOP con el mismo número.
     * La OPA de sobrante comparte número con la OPP: al borrarla sola, $incluirAop = false
     * para no llevarse el AOP que revierte esa OPP.
     */
    public function eliminarPromovCabeceraPorPago(Pagoproveedor $pago, bool $incluirAop = true): void
    {
        $pago->loadMissing(['proveedores', 'empresas']);

        $proveedor = ComprobanteProveedorAnitaImportClaveSupport::proveedorCodigoAnita(
            (string) ($pago->proveedores?->codigo ?? '')
        );
        $nro = (int) ($pago->numerotransaccion ?? 0);
        if ($proveedor === '' || $nro <= 0) {
            return;
        }

        $tipoOrig = ComprobanteProveedorAnitaImportClaveSupport::tipo(
            (string) ($pago->tipocomprobante ?: 'OPP')
        );
        if ($tipoOrig === '') {
            $tipoOrig = 'OPP';
        }

        $empresa = SicoreEmpresaAnitaSupport::codigoEmpresaAnita((int) $pago->empresa_id);
        if ($empresa <= 0) {
            $empresa = (int) ($pago->empresas?->codigo ?? $pago->empresa_id ?? 0);
        }

        $letra = (string) ($pago->letra ?? 'A');
        if ($letra === '') {
            $letra = 'A';
        }

        $tipos = array_values(array_unique(array_filter([$tipoOrig, $incluirAop ? 'AOP' : null])));
        $api = new ApiAnita;
        $sistema = (string) config('comprobante_proveedor.anita_sistema_compras', 'compras');

        foreach ($tipos as $tipo) {
            $lado = AplicacionCuentacorrienteAnitaLadoSupport::armar(
                $proveedor,
                $tipo,
                $letra,
                (int) ($pago->sucursal ?? 1),
                $nro,
                0,
                0,
                $empresa,
            );

            try {
                $api->apiCallEscritura([
                    'acc' => 'delete',
                    'tabla' => 'promov',
                    'sistema' => $sistema,
                    'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
                ], 'promov delete OP '.$lado['etiqueta']);
            } catch (RuntimeException $e) {
                Log::warning('anita_bridge.fallo', [
                    'contexto' => 'promov delete OP '.$lado['etiqueta'],
                    'mensaje' => $e->getMessage(),
                ]);
                throw $e;
            }
        }
    }

    /**
     * Solo lectura: cuántas cabeceras promov tipo AOP hay en Anita con la clave de este AOP.
     * Se usa en la vista previa de "Deshacer AOP"; usa el mismo WHERE que el borrado.
     */
    public function contarPromovCabeceraAop(Pagoproveedor $aop): int
    {
        $aop->loadMissing(['proveedores', 'empresas']);

        $proveedor = ComprobanteProveedorAnitaImportClaveSupport::proveedorCodigoAnita(
            (string) ($aop->proveedores?->codigo ?? '')
        );
        $nro = (int) ($aop->numerotransaccion ?? 0);
        if ($proveedor === '' || $nro <= 0) {
            return 0;
        }

        $empresa = SicoreEmpresaAnitaSupport::codigoEmpresaAnita((int) $aop->empresa_id);
        if ($empresa <= 0) {
            $empresa = (int) ($aop->empresas?->codigo ?? $aop->empresa_id ?? 0);
        }

        $letra = (string) ($aop->letra ?? 'A');
        if ($letra === '') {
            $letra = 'A';
        }

        $lado = AplicacionCuentacorrienteAnitaLadoSupport::armar(
            $proveedor,
            'AOP',
            $letra,
            (int) ($aop->sucursal ?? 1),
            $nro,
            0,
            0,
            $empresa,
        );

        $raw = (new ApiAnita)->apiCallEscritura([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => 'promov',
            'campos' => 'prov_nro',
            'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
        ], 'promov conteo AOP '.$lado['etiqueta']);

        $error = ApiAnita::extraerMensajeError($raw);
        if ($error !== null) {
            throw new RuntimeException($error);
        }

        $filas = json_decode((string) $raw, true);

        return is_array($filas) ? count($filas) : 0;
    }

    public function syncAplicar(Proveedor_Cuentacorriente_Aplicacion $apl): void
    {
        $par = $this->resolverPar($apl);
        // l-deudapro junta aplmovp↔promov por aplvp_nro_interno. Hay que tenerlo
        // antes del insert: si se asigna al asegurar promov después, queda en 0.
        $par['deuda'] = $this->asegurarNroInternoEnLado($par['deuda_cc'], $par['deuda'], true);
        $par['credito'] = $this->asegurarNroInternoEnLado($par['credito_cc'], $par['credito'], false);
        $this->insertarAplmovpSiFalta($par['deuda'], $par['credito'], $par['fecha_ymd'], $par['monto']);
        $this->insertarAplicacionPropiaDelCredito($par['credito'], $par['fecha_ymd'], $par['monto']);
        $this->actualizarPromov($par['deuda_cc'], $par['deuda'], $par['credito'], true);
        $this->actualizarPromov($par['credito_cc'], $par['credito'], $par['deuda'], false);
    }

    /**
     * @param  array{
     *   deuda: Lado,
     *   credito: Lado,
     *   fecha_ymd: string,
     *   monto: float,
     *   deuda_cc_id: int,
     *   credito_cc_id: int
     * }  $snapshot
     */
    public function revertir(array $snapshot): void
    {
        $this->borrarAplmovp(
            $snapshot['deuda'],
            $snapshot['credito'],
            $snapshot['fecha_ymd'],
            (float) $snapshot['monto']
        );
        $this->borrarAplicacionPropiaDelCredito(
            $snapshot['credito'],
            $snapshot['fecha_ymd'],
            (float) $snapshot['monto']
        );

        $deudaCc = $this->cargarCc((int) $snapshot['deuda_cc_id']);
        $creditoCc = $this->cargarCc((int) $snapshot['credito_cc_id']);
        if ($deudaCc) {
            $this->actualizarPromov($deudaCc, $snapshot['deuda'], $this->ultimaRef($deudaCc), true);
        }
        if ($creditoCc) {
            $this->actualizarPromov($creditoCc, $snapshot['credito'], $this->ultimaRef($creditoCc), false);
        }
    }

    /**
     * @return array{
     *   deuda: Lado,
     *   credito: Lado,
     *   fecha_ymd: string,
     *   monto: float,
     *   deuda_cc_id: int,
     *   credito_cc_id: int
     * }
     */
    public function snapshotDesdeAplicacion(Proveedor_Cuentacorriente_Aplicacion $apl): array
    {
        $par = $this->resolverPar($apl);

        return [
            'deuda' => $par['deuda'],
            'credito' => $par['credito'],
            'fecha_ymd' => $par['fecha_ymd'],
            'monto' => $par['monto'],
            'deuda_cc_id' => (int) $par['deuda_cc']->id,
            'credito_cc_id' => (int) $par['credito_cc']->id,
        ];
    }

    /**
     * @return array{deuda: Lado, credito: Lado, fecha_ymd: string, monto: float, deuda_cc: Proveedor_Cuentacorriente, credito_cc: Proveedor_Cuentacorriente}
     */
    private function resolverPar(Proveedor_Cuentacorriente_Aplicacion $apl): array
    {
        $propia = $this->cargarCc((int) $apl->proveedor_cuentacorriente_id);
        $otra = $this->cargarCc((int) ($apl->proveedor_cuentacorriente_aplicado_id ?? 0));
        if ($propia === null || $otra === null) {
            throw new RuntimeException('Aplicación #'.$apl->id.' sin movimientos de CC para sincronizar a Anita.');
        }

        $ladoPropio = AplicacionCuentacorrienteAnitaLadoSupport::desdeCc($propia);
        $ladoOtro = AplicacionCuentacorrienteAnitaLadoSupport::desdeCc($otra);
        if ($ladoPropio === null || $ladoOtro === null) {
            throw new RuntimeException(
                'No se pudo armar la clave Anita de '.$this->etiquetaCc($propia).' / '.$this->etiquetaCc($otra).'.'
            );
        }

        $pagoId = (int) ($apl->pagoproveedor_id ?? 0);
        if ($pagoId > 0) {
            // OP: el tipo Anita (FIS/CIS/OPP) manda, no el signo ERP de la aplicación.
            $propiaEsDoc = AplicacionCuentacorrienteAnitaLadoSupport::propiaEsDocumentoDelPago(
                $pagoId,
                (int) ($propia->pagoproveedor_id ?? 0),
                (int) ($otra->pagoproveedor_id ?? 0)
            );
            $deudaCc = $propiaEsDoc ? $propia : $otra;
            $creditoCc = $propiaEsDoc ? $otra : $propia;
            $deuda = $propiaEsDoc ? $ladoPropio : $ladoOtro;
            $credito = $propiaEsDoc ? $ladoOtro : $ladoPropio;
        } else {
            $esDeuda = (float) $apl->total < 0;
            $deudaCc = $esDeuda ? $propia : $otra;
            $creditoCc = $esDeuda ? $otra : $propia;
            $deuda = $esDeuda ? $ladoPropio : $ladoOtro;
            $credito = $esDeuda ? $ladoOtro : $ladoPropio;
        }

        $fecha = $apl->fecha?->format('Y-m-d') ?? '';
        $fechaYmd = (string) ComprobanteProveedorAnitaImportClaveSupport::fechaAnitaDesdeIso($fecha);
        if ($fechaYmd === '0' || $fechaYmd === '') {
            throw new RuntimeException('Aplicación #'.$apl->id.' sin fecha para aplmovp.');
        }

        return [
            'deuda' => $deuda,
            'credito' => $credito,
            'fecha_ymd' => $fechaYmd,
            'monto' => round(abs((float) $apl->total), 4),
            'deuda_cc' => $deudaCc,
            'credito_cc' => $creditoCc,
        ];
    }

    /**
     * @param  Lado  $deuda
     * @param  Lado  $credito
     */
    private function insertarAplmovpSiFalta(array $deuda, array $credito, string $fechaYmd, float $monto): void
    {
        $api = new ApiAnita;
        $tabla = (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp');
        $sistema = (string) config('comprobante_proveedor.anita_sistema_compras', 'compras');
        $etiqueta = $deuda['etiqueta'].' ← '.$credito['etiqueta'];

        if ($this->existeAplmovp($deuda, $credito, $fechaYmd, $monto)) {
            $api->apiCallEscritura([
                'acc' => 'update',
                'tabla' => $tabla,
                'sistema' => $sistema,
                'valores' => AplmovpAnitaMapper::valoresUpdate($deuda, $credito),
                'whereArmado' => AplmovpAnitaMapper::whereFila($deuda, $credito, $fechaYmd, $monto),
            ], 'aplmovp update aplicación CC '.$etiqueta);

            return;
        }

        $api->apiCallEscritura([
            'acc' => 'insert',
            'tabla' => $tabla,
            'sistema' => $sistema,
            'campos' => AplmovpAnitaMapper::camposInsert(),
            'valores' => AplmovpAnitaMapper::valoresInsert($deuda, $credito, $fechaYmd, $monto),
        ], 'aplmovp insert aplicación CC '.$etiqueta);
    }

    /**
     * @param  Lado  $deuda
     * @param  Lado  $credito
     */
    private function existeAplmovp(array $deuda, array $credito, string $fechaYmd, float $monto): bool
    {
        $api = new ApiAnita;
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'campos' => 'aplvp_monto',
            'whereArmado' => AplmovpAnitaMapper::wherePar($deuda, $credito, $fechaYmd),
        ]));
        if ($parsed['error_lectura'] !== null) {
            throw new RuntimeException('Anita aplmovp: '.$parsed['error_lectura']);
        }
        foreach ($parsed['filas'] as $fila) {
            $a = (array) $fila;
            if (abs((float) ($a['aplvp_monto'] ?? 0) - $monto) < 0.01) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Lado  $deuda
     * @param  Lado  $credito
     */
    private function borrarAplmovp(array $deuda, array $credito, string $fechaYmd, float $monto): void
    {
        if (! $this->existeAplmovp($deuda, $credito, $fechaYmd, $monto)) {
            return;
        }

        $api = new ApiAnita;
        $api->apiCallEscritura([
            'acc' => 'delete',
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'whereArmado' => AplmovpAnitaMapper::whereFila($deuda, $credito, $fechaYmd, $monto),
        ], 'aplmovp delete aplicación CC '.$deuda['etiqueta'].' ← '.$credito['etiqueta']);
    }

    /**
     * @param  Lado  $lado
     * @param  Lado|null  $ref
     */
    private function actualizarPromov(
        Proveedor_Cuentacorriente $cc,
        array $lado,
        ?array $ref,
        bool $obligatorio,
    ): void {
        // OPP/AOP cabecera: Anita deja t_pagado=0. OPA (anticipo) sí se actualiza al aplicar.
        if ($this->omitirActualizarTPagadoPromov((string) ($lado['tipo'] ?? ''))) {
            return;
        }

        // Verdad Anita: t_pagado = suma neta aplmovp del comprobante (no la suma de apps ERP).
        $filasApl = $this->listarAplmovpDocumento($lado, $obligatorio);
        if ($filasApl === null) {
            return;
        }
        $filasApl = AplicacionCuentacorrienteAnitaLadoSupport::filasParaTPagado(
            $filasApl,
            (string) ($lado['tipo'] ?? '')
        );
        $tPagado = AplicacionCuentacorrienteAnitaLadoSupport::tPagadoDesdeFilasAplmovp($filasApl);
        $fechaYmd = AplicacionCuentacorrienteAnitaLadoSupport::fechaPagoYmdDesdeFilasAplmovp($filasApl);
        if ($tPagado < 0.0001) {
            $ref = null;
            $fechaYmd = '0';
        }

        $api = new ApiAnita;
        $parsed = $this->listarPromovCuota($lado);
        if ($parsed['error_lectura'] !== null) {
            $error = 'Anita promov '.$lado['etiqueta'].': '.$parsed['error_lectura'];
            if ($obligatorio) {
                throw new RuntimeException($error);
            }
            Log::warning('anita_bridge.fallo', ['contexto' => 'promov list '.$lado['etiqueta'], 'mensaje' => $error]);

            return;
        }
        if ($parsed['filas'] === []) {
            // FAC/NC pagada sin promov: sincronizar el comprobante ERP → Anita y reintentar.
            if ($obligatorio && $this->asegurarPromovDesdeComprobanteErp($cc, $lado)) {
                $parsed = $this->listarPromovCuota($lado);
            }
        }
        if ($parsed['error_lectura'] !== null) {
            $error = 'Anita promov '.$lado['etiqueta'].': '.$parsed['error_lectura'];
            if ($obligatorio) {
                throw new RuntimeException($error);
            }
            Log::warning('anita_bridge.fallo', ['contexto' => 'promov list '.$lado['etiqueta'], 'mensaje' => $error]);

            return;
        }
        if ($parsed['filas'] === []) {
            $error = 'No está en promov Anita: '.$lado['etiqueta'];
            if ($obligatorio) {
                throw new RuntimeException($error);
            }
            Log::warning('anita_bridge.fallo', ['contexto' => 'promov ausente '.$lado['etiqueta'], 'mensaje' => $error]);

            return;
        }

        try {
            $api->apiCallEscritura([
                'acc' => 'update',
                'tabla' => 'promov',
                'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
                'valores' => PromovPagadoAnitaMapper::valoresUpdate($tPagado, $fechaYmd, $ref),
                'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
            ], 'promov t_pagado '.$lado['etiqueta']);
        } catch (RuntimeException $e) {
            if ($obligatorio) {
                throw new RuntimeException(
                    'No se actualizó promov de '.$lado['etiqueta'].': '.$e->getMessage()
                );
            }
            Log::warning('anita_bridge.fallo', [
                'contexto' => 'promov t_pagado opcional '.$lado['etiqueta'],
                'mensaje' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  Lado  $lado
     * @return list<array<string, mixed>>|null  null si falló la lectura y no es obligatorio
     */
    private function listarAplmovpDocumento(array $lado, bool $obligatorio): ?array
    {
        $api = new ApiAnita;
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'campos' => 'aplvp_monto, aplvp_fecha, aplvp_tipo, aplvp_tipo_cob',
            'whereArmado' => AplmovpAnitaMapper::whereDocumento($lado),
        ]));
        if ($parsed['error_lectura'] !== null) {
            $error = 'Anita aplmovp '.$lado['etiqueta'].': '.$parsed['error_lectura'];
            if ($obligatorio) {
                throw new RuntimeException($error);
            }
            Log::warning('anita_bridge.fallo', ['contexto' => 'aplmovp list '.$lado['etiqueta'], 'mensaje' => $error]);

            return null;
        }

        $filas = [];
        foreach ($parsed['filas'] as $fila) {
            $filas[] = (array) $fila;
        }

        return $filas;
    }

    /**
     * Nota de crédito: aplmovp de la nota contra sí misma (ref ANC).
     * OPA: el ERP no genera APA. Alcanza aplmovp factura←OPA + prov_t_pagado
     * del anticipo (filasParaTPagado usa las del crédito). Crear APA en promov
     * infla la ficha Anita (Haber) y descuadra ficha vs deuda.
     *
     * @param  Lado  $credito
     */
    private function insertarAplicacionPropiaDelCredito(array $credito, string $fechaYmd, float $monto): void
    {
        $tipo = strtoupper(substr(trim((string) ($credito['tipo'] ?? '')), 0, 3));
        if (str_starts_with($tipo, 'CN')) {
            $this->insertarAplicacionNotaCredito($credito, $fechaYmd, $monto);
        }
    }

    /**
     * @param  Lado  $credito
     */
    private function borrarAplicacionPropiaDelCredito(array $credito, string $fechaYmd, float $monto): void
    {
        $tipo = strtoupper(substr(trim((string) ($credito['tipo'] ?? '')), 0, 3));
        if ($tipo === 'OPA') {
            // Sync viejo podía haber dejado APA; al revertir se limpia si existe.
            $this->borrarAplicacionOpa($credito, $fechaYmd, $monto);

            return;
        }
        if (str_starts_with($tipo, 'CN')) {
            $this->borrarAplmovpPropia($credito, 'ANC', $fechaYmd, $monto);
        }
    }

    /**
     * @param  Lado  $nota
     */
    private function insertarAplicacionNotaCredito(array $nota, string $fechaYmd, float $monto): void
    {
        if ($this->existeAplmovpPropia($nota, 'ANC', $fechaYmd, $monto)) {
            return;
        }

        $this->insertarAplmovpPropia(
            $nota,
            'ANC',
            (int) $nota['sucursal'],
            (int) $nota['numero'],
            $fechaYmd,
            $monto
        );
    }

    /**
     * @param  Lado  $credito
     */
    private function insertarAplmovpPropia(
        array $credito,
        string $refTipo,
        int $refSucursal,
        int $refNro,
        string $fechaYmd,
        float $monto,
    ): void {
        $api = new ApiAnita;
        $api->apiCallEscritura([
            'acc' => 'insert',
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'campos' => AplmovpAnitaMapper::camposInsert(),
            'valores' => AplmovpAnitaMapper::valoresInsertPropia(
                $credito,
                $refTipo,
                $refSucursal,
                $refNro,
                $fechaYmd,
                $monto
            ),
        ], 'aplmovp aplicación propia '.$credito['etiqueta'].' '.$refTipo.' '.$refNro);
    }

    /**
     * @param  Lado  $credito
     */
    private function existeAplmovpPropia(array $credito, string $refTipo, string $fechaYmd, float $monto): bool
    {
        $api = new ApiAnita;
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'campos' => 'aplvp_monto',
            'whereArmado' => AplmovpAnitaMapper::wherePropia($credito, $refTipo, $fechaYmd, $monto),
        ]));
        if ($parsed['error_lectura'] !== null) {
            throw new RuntimeException('Anita aplmovp propia: '.$parsed['error_lectura']);
        }

        return $parsed['filas'] !== [];
    }

    /**
     * @param  Lado  $opa
     */
    private function borrarAplicacionOpa(array $opa, string $fechaYmd, float $monto): void
    {
        $api = new ApiAnita;
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'campos' => 'aplvp_ref_nro',
            'whereArmado' => AplmovpAnitaMapper::wherePropia($opa, 'APA', $fechaYmd, $monto),
        ]));
        if ($parsed['error_lectura'] !== null) {
            throw new RuntimeException('Anita aplmovp OPA: '.$parsed['error_lectura']);
        }
        $nroApa = 0;
        foreach ($parsed['filas'] as $fila) {
            $nroApa = (int) ((array) $fila)['aplvp_ref_nro'];
        }
        $this->borrarAplmovpPropia($opa, 'APA', $fechaYmd, $monto);
        if ($nroApa <= 0) {
            return;
        }
        $e = static fn (string $v, int $max = 0) => AplicacionCuentacorrienteAnitaLadoSupport::esc($v, $max);
        $api->apiCallEscritura([
            'acc' => 'delete',
            'tabla' => 'promov',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'whereArmado' => " WHERE prov_proveedor = '".$e($opa['proveedor'], 6)."'"
                ." AND prov_tipo = 'APA' AND prov_nro = '".$nroApa."'"
                ." AND prov_ref_tipo = '".$e($opa['tipo'], 3)."'"
                ." AND prov_ref_nro = '".(int) $opa['numero']."' ",
        ], 'promov delete APA '.$nroApa);
    }

    /**
     * @param  Lado  $credito
     */
    private function borrarAplmovpPropia(array $credito, string $refTipo, string $fechaYmd, float $monto): void
    {
        if (! $this->existeAplmovpPropia($credito, $refTipo, $fechaYmd, $monto)) {
            return;
        }
        $api = new ApiAnita;
        $api->apiCallEscritura([
            'acc' => 'delete',
            'tabla' => (string) config('comprobante_proveedor.anita_tabla_aplmovp', 'aplmovp'),
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'whereArmado' => AplmovpAnitaMapper::wherePropia($credito, $refTipo, $fechaYmd, $monto),
        ], 'aplmovp delete aplicación propia '.$credito['etiqueta']);
    }

    /**
     * Completa lado.nro_interno (aplvp_nro_interno / aplvp_ref_interno) desde el
     * comprobante ERP, sincronizando compra/promov si todavía no tiene interno.
     *
     * @param  Lado  $lado
     * @return Lado
     */
    private function asegurarNroInternoEnLado(
        Proveedor_Cuentacorriente $cc,
        array $lado,
        bool $obligatorio,
    ): array {
        if ((int) ($lado['nro_interno'] ?? 0) > 0) {
            return $lado;
        }
        if ((int) ($cc->comprobante_proveedor_id ?? 0) <= 0) {
            // OPP/OPA/CMP: Anita nativo deja aplvp_ref_interno en 0.
            return $lado;
        }

        $cc->loadMissing(['comprobante_proveedores']);
        $comprobante = $cc->comprobante_proveedores;
        $interno = (int) ($comprobante?->anita_nro_interno ?? 0);

        // Preferir el interno ya existente en promov (Anita nativo / sync previo)
        // antes de syncCreate, que asignaría otro y duplicaría compra.
        if ($interno <= 0) {
            $interno = $this->leerNroInternoDesdePromov($lado);
        }

        if ($interno <= 0) {
            $this->asegurarPromovDesdeComprobanteErp($cc, $lado);
            $comprobante = $comprobante !== null
                ? $comprobante->fresh()
                : Comprobante_Proveedor::query()->find((int) $cc->comprobante_proveedor_id);
            $interno = (int) ($comprobante?->anita_nro_interno ?? 0);
            if ($interno <= 0) {
                $interno = $this->leerNroInternoDesdePromov($lado);
            }
        }

        if ($interno > 0) {
            $lado['nro_interno'] = $interno;

            return $lado;
        }

        if ($obligatorio) {
            throw new RuntimeException(
                'Sin nro interno Anita para '.$lado['etiqueta'].'; no se puede grabar aplmovp.'
            );
        }

        return $lado;
    }

    /**
     * @param  Lado  $lado
     */
    private function leerNroInternoDesdePromov(array $lado): int
    {
        $ladoSinInterno = $lado;
        $ladoSinInterno['nro_interno'] = 0;
        $parsed = $this->listarPromovCuota($ladoSinInterno);
        if ($parsed['error_lectura'] !== null || $parsed['filas'] === []) {
            return 0;
        }

        $max = 0;
        foreach ($parsed['filas'] as $fila) {
            $n = (int) (((array) $fila)['prov_nro_interno'] ?? 0);
            if ($n > $max) {
                $max = $n;
            }
        }

        return $max;
    }

    /**
     * @param  Lado  $lado
     * @return array{filas: list<object>, error_lectura: ?string}
     */
    private function listarPromovCuota(array $lado): array
    {
        return ApiAnita::parsearRespuestaLista((new ApiAnita)->apiCall([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => 'promov',
            'campos' => 'prov_t_pagado, prov_nro_cuota, prov_nro_interno',
            'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
        ]));
    }

    /**
     * Si la CC apunta a una factura ERP que aún no está en promov Anita (PENDIENTE
     * o SYNC_OK desfasado), la sincroniza y deja la cuota lista para t_pagado.
     *
     * En Crown el contabilizar deja PENDIENTE (compra/ctamov van al barrido). Si el pago
     * adelanta syncCreate/Update, hay que completar ctamov acá: syncCreate marca SYNC_OK
     * sin ctamov y el barrido ya no la toma; dejarla PENDIENTE tampoco sirve porque el
     * barrido reescribe promov y borra el t_pagado que este flujo acaba de preparar.
     *
     * @param  Lado  $lado
     */
    private function asegurarPromovDesdeComprobanteErp(Proveedor_Cuentacorriente $cc, array $lado): bool
    {
        $cc->loadMissing([
            'comprobante_proveedores.comprobante_proveedor_cuotas',
            'comprobante_proveedores.tipotransaccion_compras',
            'comprobante_proveedores.proveedores',
            'comprobante_proveedores.empresas',
        ]);
        $comprobante = $cc->comprobante_proveedores;
        if (! $comprobante instanceof Comprobante_Proveedor) {
            return false;
        }

        $estado = strtoupper(trim((string) ($comprobante->anita_sync_estado ?? '')));
        // Importado/omitido: no reenviar al bridge (puede duplicar compra Anita).
        if (in_array($estado, [
            ComprobanteProveedorAnitaSyncEstado::IMPORTADO,
            ComprobanteProveedorAnitaSyncEstado::OMITIDO,
        ], true)) {
            return false;
        }

        try {
            $sync = app(ComprobanteProveedorAnitaSyncService::class);
            if ((int) ($comprobante->anita_nro_interno ?? 0) <= 0) {
                $sync->syncCreate($comprobante->fresh());
            } else {
                $sync->syncUpdate($comprobante->fresh());
            }

            $ctamovEscrito = false;
            if ($this->debeCompletarCtamovTrasAsegurarPromov($estado)) {
                $this->completarCtamovTrasAsegurarPromov($comprobante->fresh());
                $ctamovEscrito = true;
            }

            Log::info('anita_bridge.promov_asegurado_desde_erp', [
                'etiqueta' => $lado['etiqueta'] ?? '',
                'comprobante_proveedor_id' => (int) $comprobante->id,
                'anita_sync_estado_previo' => $estado,
                'ctamov_completado' => $ctamovEscrito,
            ]);

            return true;
        } catch (Throwable $e) {
            Log::warning('anita_bridge.fallo', [
                'contexto' => 'asegurar promov FAC '.$lado['etiqueta'].' desde ERP #'.$comprobante->id,
                'mensaje' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function debeCompletarCtamovTrasAsegurarPromov(string $estadoPrevio): bool
    {
        return in_array($estadoPrevio, [
            ComprobanteProveedorAnitaSyncEstado::PENDIENTE,
            ComprobanteProveedorAnitaSyncEstado::ERROR,
            '',
        ], true);
    }

    /**
     * Completa ctamov Anita del asiento ERP tras asegurar compra/promov.
     * No usa el barrido: syncUpdate del barrido regeneraría promov y perdería t_pagado.
     */
    private function completarCtamovTrasAsegurarPromov(Comprobante_Proveedor $comprobante): void
    {
        $asientoId = (int) ($comprobante->asiento_id ?? 0);
        if ($asientoId <= 0) {
            $comprobante->forceFill([
                'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::PENDIENTE,
                'anita_sync_error' => 'Promov asegurado desde pago sin asiento ERP para ctamov.',
                'anita_sync_at' => now(),
            ])->save();

            throw new RuntimeException(
                'Comprobante #'.$comprobante->id.' sin asiento ERP: no se puede completar ctamov Anita.'
            );
        }

        $asiento = Asiento::query()->with('asiento_movimientos')->find($asientoId);
        if ($asiento === null) {
            $comprobante->forceFill([
                'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::ERROR,
                'anita_sync_error' => 'Asiento ERP #'.$asientoId.' inexistente al completar ctamov.',
                'anita_sync_at' => now(),
            ])->save();

            throw new RuntimeException(
                'Comprobante #'.$comprobante->id.': asiento ERP #'.$asientoId.' no encontrado.'
            );
        }

        try {
            $payload = app(AsientoRepositoryInterface::class)->armarPayloadAnitaDesdeModelo($asiento);
            app(ComprobanteProveedorAsientoService::class)->sincronizarCtamovAnita($comprobante, $payload);
            $comprobante->forceFill([
                'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::SYNC_OK,
                'anita_sync_error' => null,
                'anita_sync_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            $comprobante->forceFill([
                'anita_sync_estado' => ComprobanteProveedorAnitaSyncEstado::ERROR,
                'anita_sync_error' => mb_substr($e->getMessage(), 0, 2000),
                'anita_sync_at' => now(),
            ])->save();

            throw $e;
        }
    }

    /**
     * Cabeceras OPP/AOP/etc. no llevan t_pagado. OPA (anticipo) sí refleja lo aplicado.
     */
    private function omitirActualizarTPagadoPromov(string $tipo): bool
    {
        return in_array(
            strtoupper(substr(trim($tipo), 0, 3)),
            ['OPP', 'AOP', 'OPV', 'APA', 'REC', 'CHP', 'ANT'],
            true
        );
    }

    private function esTipoPagoAnita(string $tipo): bool
    {
        return in_array(strtoupper(substr(trim($tipo), 0, 3)), ['OPP', 'OPA', 'OPV', 'AOP'], true);
    }

    /**
     * Un solo promov de la OP (tipo OPP/OPA). Monto, moneda y cotización salen de la
     * cabecera del pago (no de la primera CC, que puede ser la factura en dólares).
     * t_pagado queda en 0. No pisar con cada factura aplicada.
     */
    private function sincronizarPromovCabeceraPago(int $pagoproveedorId): void
    {
        $ccPago = Proveedor_Cuentacorriente::query()
            ->with(self::RELACIONES_CC)
            ->where('pagoproveedor_id', $pagoproveedorId)
            ->orderBy('id')
            ->first();
        if ($ccPago === null) {
            return;
        }

        $lado = AplicacionCuentacorrienteAnitaLadoSupport::desdeCc($ccPago);
        if ($lado === null || ! $this->esTipoPagoAnita((string) $lado['tipo'])) {
            return;
        }

        // Cabecera OPP/OPA: manda el monto del pago (puede ser 0 en compensación
        // solo con aplicación de anticipos). No sustituir por el total de una línea CC.
        $pagoCab = $ccPago->pagoproveedores;
        if ($pagoCab !== null) {
            $monto = abs((float) ($pagoCab->monto ?? 0));
            $lado = AplicacionCuentacorrienteAnitaLadoSupport::alinearMonedaDesdePago($lado, $pagoCab);
        } else {
            $monto = abs((float) $ccPago->total);
        }

        $api = new ApiAnita;
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'tabla' => 'promov',
            'campos' => 'prov_monto, prov_t_pagado',
            'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
        ]));
        if ($parsed['error_lectura'] !== null) {
            if (ApiAnita::esErrorCsvUnloadFaltante($parsed['error_lectura'])) {
                $this->insertarPromovPago($ccPago, $lado, $monto);

                return;
            }
            try {
                Log::warning('anita_bridge.fallo', [
                    'contexto' => 'promov list OP '.$lado['etiqueta'],
                    'mensaje' => $parsed['error_lectura'],
                ]);
            } catch (\Throwable $e) {
                // Log de archivo no escribible no debe impedir el espejo a Anita.
            }

            return;
        }

        if ($parsed['filas'] === []) {
            $cuotaCabecera = (int) ($lado['nro_cuota'] ?? 0);
            $lado['nro_cuota'] = $cuotaCabecera === 0 ? 1 : 0;
            $parsedOtraCuota = ApiAnita::parsearRespuestaLista($api->apiCall([
                'acc' => 'list',
                'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
                'tabla' => 'promov',
                'campos' => 'prov_monto, prov_t_pagado',
                'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
            ]));
            $encontroOtraCuota = $parsedOtraCuota['error_lectura'] === null
                && $parsedOtraCuota['filas'] !== [];
            if (! $encontroOtraCuota) {
                $lado['nro_cuota'] = $cuotaCabecera;
                $this->insertarPromovPago($ccPago, $lado, $monto);

                return;
            }
        }

        try {
            $api->apiCallEscritura([
                'acc' => 'update',
                'tabla' => 'promov',
                'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
                'valores' => PromovPagoAnitaMapper::valoresUpdateCabecera(
                    $monto,
                    (string) $lado['cod_mon'],
                    (float) $lado['cotizacion'],
                ),
                'whereArmado' => PromovPagadoAnitaMapper::whereCuota($lado),
            ], 'promov cabecera OP '.$lado['etiqueta']);
        } catch (RuntimeException $e) {
            Log::warning('anita_bridge.fallo', [
                'contexto' => 'promov cabecera OP '.$lado['etiqueta'],
                'mensaje' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  Lado  $lado
     */
    private function insertarPromovPago(Proveedor_Cuentacorriente $cc, array $lado, float $monto): void
    {
        $fechaYmd = (string) ComprobanteProveedorAnitaImportClaveSupport::fechaAnitaDesdeIso(
            $cc->fecha?->format('Y-m-d') ?? ''
        );
        if ($fechaYmd === '' || $fechaYmd === '0') {
            $fechaYmd = date('Ymd');
        }

        (new ApiAnita)->apiCallEscritura([
            'acc' => 'insert',
            'tabla' => 'promov',
            'sistema' => (string) config('comprobante_proveedor.anita_sistema_compras', 'compras'),
            'campos' => PromovPagoAnitaMapper::camposInsert(),
            'valores' => PromovPagoAnitaMapper::valoresInsert($lado, $monto, $fechaYmd),
        ], 'promov insert OP '.$lado['etiqueta']);
    }

    /**
     * @return Lado|null
     */
    private function ultimaRef(Proveedor_Cuentacorriente $cc): ?array
    {
        $cc->loadMissing(self::RELACIONES_CC);
        $apl = Proveedor_Cuentacorriente_Aplicacion::query()
            ->where('proveedor_cuentacorriente_id', $cc->id)
            ->whereNotNull('proveedor_cuentacorriente_aplicado_id')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->first();
        if ($apl === null) {
            return null;
        }
        $otro = $this->cargarCc((int) $apl->proveedor_cuentacorriente_aplicado_id);
        if ($otro === null) {
            return null;
        }

        return AplicacionCuentacorrienteAnitaLadoSupport::desdeCc($otro);
    }

    private function cargarCc(int $id): ?Proveedor_Cuentacorriente
    {
        if ($id <= 0) {
            return null;
        }

        return Proveedor_Cuentacorriente::query()->with(self::RELACIONES_CC)->find($id);
    }

    private function etiquetaCc(Proveedor_Cuentacorriente $cc): string
    {
        $lado = AplicacionCuentacorrienteAnitaLadoSupport::desdeCc($cc);

        return $lado['etiqueta'] ?? ('CC#'.$cc->id);
    }
}
