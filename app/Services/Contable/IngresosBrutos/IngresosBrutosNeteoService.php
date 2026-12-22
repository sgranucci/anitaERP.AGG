<?php

declare(strict_types=1);

namespace App\Services\Contable\IngresosBrutos;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Compras\Pagoproveedor;
use App\Models\Compras\Pagoproveedor_Retencion;
use App\Models\Compras\Proveedor;
use App\Models\Contable\Asiento;
use App\Models\Contable\Asiento_Movimiento;
use App\Models\Contable\IibbNeteoDevolucion;
use App\Models\Contable\IibbSolicitudpagoConfig;
use App\Models\Contable\Iibb_Presentacion_Config;
use App\Models\Solicitudpago\Solicitudpago;
use App\Repositories\Contable\IibbSolicitudpagoConfigRepositoryInterface;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoArbaSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosNeteoCalculoSupport as Calc;
use App\Support\Contable\IngresosBrutos\IngresosBrutosPagoAnteriorSupport as PagoAnt;
use App\Support\Contable\Sicore\SicoreMayorComparableSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Detección e identificación de devoluciones de retenciones IIBB a netear.
 *
 * Fuente: movimientos al Debe de las cuentas configuradas (214010-014) en la quincena.
 * Las anulaciones de OP de la misma quincena ya vienen neteadas en el listado de
 * retenciones (retibrmov), así que no se consideran.
 *
 * El pago de la DJ de la quincena anterior se identifica por el vínculo a la SP
 * (proveedor/concepto de la config ARBA), no por el detalle ni porque el emisor sea banco.
 */
final class IngresosBrutosNeteoService
{
    public function __construct(
        private readonly IibbSolicitudpagoConfigRepositoryInterface $configArba,
    ) {
    }

    /**
     * Débitos de pago de la quincena anterior (SP ARBA o sugeridos por importe del VEP).
     *
     * Comparación (± $1): VEP liquidación guardada → monto SP vinculada → VEP calculado.
     *
     * @return list<array<string, mixed>>
     */
    public function detectarPagosQuincenaAnterior(
        int $empresaId,
        Iibb_Presentacion_Config $config,
        string $desde,
        string $hasta,
        ?float $vepLiquidacionAnterior,
        ?float $vepCalculadoAnterior = null,
    ): array {
        $cfgArba = $this->configArba->vigentePorEmpresa($empresaId);
        $tol = IibbSolicitudpagoConfig::TOLERANCIA_VEP;

        $contexto = $this->cargarDebitosCuenta($empresaId, $config, $desde, $hasta);
        if ($contexto === null) {
            return [];
        }

        $out = [];
        $vistos = [];
        foreach ($contexto['movimientos'] as $mov) {
            $base = $this->baseDebito($mov, $contexto['cajas']);
            if ($base === null || isset($vistos[$base['asiento_movimiento_id']])) {
                continue;
            }

            $sp = $this->solicitudpagoDeAsiento($base['asiento'], $base['caja']);
            $esSpArba = $this->esSolicitudpagoArba($sp, $cfgArba);
            $montoSp = $esSpArba && $sp !== null ? round((float) $sp->monto, 2) : null;
            $ref = PagoAnt::referenciaMatch($vepLiquidacionAnterior, $montoSp, $vepCalculadoAnterior);
            $refImporte = $ref['importe'];
            $coincide = $refImporte !== null
                && PagoAnt::coincideConVep($base['importe'], $refImporte, $tol);

            if ($esSpArba && $coincide) {
                $vistos[$base['asiento_movimiento_id']] = true;
                $out[] = $this->filaPago($base, $sp, 'sp', 'confirmado', $refImporte, $ref['origen']);

                continue;
            }

            // SP ARBA que no matchea la referencia: no es devolución, pero no ajusta el residuo.
            if ($esSpArba) {
                $vistos[$base['asiento_movimiento_id']] = true;
                $out[] = $this->filaPago($base, $sp, 'sp', 'sin_vep', $refImporte, $ref['origen']);

                continue;
            }

            // Sin SP: mismo importe que la referencia → pago sugerido (pide confirmación).
            if ($coincide && ! $this->pareceDevolucionExplicita($base['detalle'])) {
                $vistos[$base['asiento_movimiento_id']] = true;
                $out[] = $this->filaPago($base, null, 'sugerido', 'confirmar', $refImporte, $ref['origen']);
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $registros  listado completo de retenciones (positivos y negativos)
     * @param  list<int>  $excluirMovIds  débitos ya clasificados como pago (SP o sugerido)
     * @return list<array<string, mixed>>
     */
    public function detectar(
        int $empresaId,
        Iibb_Presentacion_Config $config,
        string $desde,
        string $hasta,
        array $registros,
        array $excluirMovIds = [],
    ): array {
        $palabrasBanco = $config->palabrasBanco();
        $cfgArba = $this->configArba->vigentePorEmpresa($empresaId);
        $excluidos = array_fill_keys(array_map('intval', $excluirMovIds), true);

        $positivos = array_values(array_filter(
            $registros,
            static fn (array $r) => (float) ($r['importe'] ?? 0) >= -0.001,
        ));

        $contexto = $this->cargarDebitosCuenta($empresaId, $config, $desde, $hasta);
        if ($contexto === null) {
            return [];
        }

        $out = [];
        $vistos = [];
        foreach ($contexto['movimientos'] as $mov) {
            $base = $this->baseDebito($mov, $contexto['cajas']);
            if ($base === null || isset($vistos[$base['asiento_movimiento_id']])) {
                continue;
            }
            if (isset($excluidos[$base['asiento_movimiento_id']])) {
                continue;
            }

            $txt = Calc::analizarDetalle($base['detalle']);

            // Pago DJ: vínculo a SP ARBA, o detalle típico de solicitud de retenciones.
            // No se usa «emisor banco»: un caso (Contractia) tenía banco y era devolución.
            if ($this->esPagoLiquidacionQuincena($base['detalle'], $base['asiento'], $base['caja'], $cfgArba)) {
                continue;
            }
            if (! $this->esDevolucion($base['detalle'], $txt)) {
                continue;
            }

            if ($txt['anula_op'] > 0 && $this->anulacionYaCompensada($empresaId, $txt['anula_op'], $desde, $hasta, $registros)) {
                continue;
            }

            $vistos[$base['asiento_movimiento_id']] = true;

            $ident = $this->identificarProveedor($empresaId, $base['caja'], $txt, $palabrasBanco);
            $prov = $ident['proveedor'];
            $via = $ident['via'];

            $certRef = $txt['cert'] > 0 ? $txt['cert'] : null;
            if ($certRef === null && $txt['op'] > 0) {
                $certRef = $this->certificadoDeOp($empresaId, $txt['op']);
            }

            // Un solo certificado de la quincena con el mismo importe: se propone y el usuario confirma.
            if ($certRef === null) {
                $sug = $this->certificadoSugerido($base['importe'], $positivos);
                if ($sug !== null) {
                    if ($prov === null) {
                        $prov = $this->proveedorPorCuit($sug['nro_documento']);
                    }
                    $certRef = $sug['nro_cert'];
                    $via = 'cert';
                }
            }

            $out[] = [
                'asiento_movimiento_id' => $base['asiento_movimiento_id'],
                'asiento_id' => $base['asiento_id'],
                'asiento_numero' => $base['asiento_numero'],
                'fecha' => $base['fecha'],
                'detalle' => $base['detalle'],
                'importe' => $base['importe'],
                'proveedor' => $prov,
                'identificacion' => $via,
                'cert_ref' => $certRef,
            ];
        }

        return $out;
    }

    /**
     * Devoluciones persistidas de quincenas anteriores que aún tienen saldo sin neteo.
     *
     * Saldo = importe − Σ aplicaciones de cualquier quincena distinta de la actual
     * (las de la actual se recalculan al generar).
     *
     * @param  list<int>  $asientoMovIdsActuales
     * @return list<array<string, mixed>>
     */
    public function pendientesAnteriores(
        int $empresaId,
        int $configId,
        string $periodo,
        int $quincena,
        string $desde,
        array $asientoMovIdsActuales,
    ): array {
        $devs = IibbNeteoDevolucion::query()
            ->where('empresa_id', $empresaId)
            ->where('iibb_presentacion_config_id', $configId)
            ->where('fecha', '<', $desde)
            ->with(['proveedor:id,codigo,nombre,nroinscripcion', 'aplicaciones'])
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $out = [];
        foreach ($devs as $dev) {
            if (in_array((int) $dev->asiento_movimiento_id, $asientoMovIdsActuales, true)) {
                continue;
            }

            $aplicado = 0.0;
            foreach ($dev->aplicaciones as $ap) {
                if ((string) $ap->periodo === $periodo && (int) $ap->quincena === $quincena) {
                    continue;
                }
                $aplicado += (float) $ap->importe_aplicado;
            }

            $saldo = round((float) $dev->importe - $aplicado, 2);
            if ($saldo < 0.01) {
                continue;
            }

            $prov = $dev->proveedor;
            $out[] = [
                'id' => 'db'.$dev->id,
                'db_id' => (int) $dev->id,
                'asiento_movimiento_id' => (int) $dev->asiento_movimiento_id,
                'asiento_numero' => (int) ($dev->asiento_numero ?? 0),
                'fecha' => (string) $dev->fecha,
                'detalle' => (string) ($dev->detalle ?? ''),
                'importe' => $saldo,
                'proveedor_id' => $prov !== null ? (int) $prov->id : null,
                'proveedor' => $prov !== null ? Calc::digitos((string) $prov->nroinscripcion) : '',
                'proveedor_label' => $prov !== null ? trim($prov->codigo.' '.$prov->nombre) : '',
                'cert_ref' => (int) ($dev->cert_referencia ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Una anulación de OP ya está compensada en el listado cuando:
     *  - hay un reverso negativo del mismo OP (Anita ya lo descontó), o
     *  - el certificado ya no está en el listado y la OP original es de esta quincena
     *    (ya quedó fuera del TXT; el mayor de la quincena netea OPP + AOP).
     *
     * Si el certificado sigue positivo en el listado, la anulación hay que netearla.
     * Si la OP original es de una quincena anterior, no está compensada: queda
     * pendiente de neteo. La fecha no se toma del AOP: comparte el número y se
     * fecha en la quincena de la reversión (OPP 125982 / AOP 15-12-2026).
     *
     * @param  list<array<string, mixed>>  $registros
     */
    private function anulacionYaCompensada(int $empresaId, int $opNro, string $desde, string $hasta, array $registros): bool
    {
        $negativo = false;
        $positivo = false;
        foreach ($registros as $r) {
            if ((int) ($r['nro_comp'] ?? 0) !== $opNro) {
                continue;
            }
            if ((float) ($r['importe'] ?? 0) < -0.001) {
                $negativo = true;
            } else {
                $positivo = true;
            }
        }

        if ($negativo) {
            return true;
        }
        if ($positivo) {
            return false;
        }

        $pago = $this->pagoOriginalPorNumero($empresaId, $opNro);
        $fecha = $pago?->fecha;
        if ($fecha === null) {
            return false;
        }

        $f = Carbon::parse($fecha)->format('Y-m-d');

        return $f >= $desde && $f <= $hasta;
    }

    /**
     * OP original (OPP/OPA), no el AOP compensatorio que reusa el mismo número.
     */
    private function pagoOriginalPorNumero(int $empresaId, int $opNro): ?Pagoproveedor
    {
        return Pagoproveedor::query()
            ->where('empresa_id', $empresaId)
            ->where('numerotransaccion', $opNro)
            ->where(function ($q) {
                $q->whereNull('tipocomprobante')
                    ->orWhere('tipocomprobante', '!=', 'AOP');
            })
            ->whereNull('pagoproveedor_origen_id')
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array{movimientos: Collection<int, Asiento_Movimiento>, cajas: Collection<int, Caja_Movimiento>}|null
     */
    private function cargarDebitosCuenta(
        int $empresaId,
        Iibb_Presentacion_Config $config,
        string $desde,
        string $hasta,
    ): ?array {
        $cuentaIds = $config->cuentas
            ->where('empresa_id', $empresaId)
            ->pluck('cuentacontable_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        if ($cuentaIds === []) {
            return null;
        }

        $movimientos = Asiento_Movimiento::query()
            ->whereIn('cuentacontable_id', $cuentaIds)
            ->where('monto', '>', 0)
            ->whereHas('asientos', function ($q) use ($empresaId, $desde, $hasta) {
                $q->where('empresa_id', $empresaId)
                    ->whereBetween('fecha', [$desde, $hasta]);
            })
            ->with(['asientos.solicitudpagos'])
            ->orderBy('id')
            ->get();

        if ($movimientos->isEmpty()) {
            return null;
        }

        $cajaIds = $movimientos
            ->map(static fn (Asiento_Movimiento $m) => (int) ($m->asientos?->caja_movimiento_id ?? 0))
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        $cajas = $cajaIds === []
            ? collect()
            : Caja_Movimiento::query()
                ->whereIn('id', $cajaIds)
                ->with(['proveedores', 'solicitudpagos'])
                ->get()
                ->keyBy('id');

        return ['movimientos' => $movimientos, 'cajas' => $cajas];
    }

    /**
     * @param  Collection<int, Caja_Movimiento>  $cajas
     * @return array{
     *     asiento_movimiento_id: int,
     *     asiento_id: int,
     *     asiento_numero: int,
     *     fecha: string,
     *     detalle: string,
     *     importe: float,
     *     asiento: Asiento,
     *     caja: ?Caja_Movimiento
     * }|null
     */
    private function baseDebito(Asiento_Movimiento $mov, Collection $cajas): ?array
    {
        $asiento = $mov->asientos;
        if (! $asiento instanceof Asiento) {
            return null;
        }

        // Mismo criterio que el listado: sin tipo Anita se trata como OPP.
        $tipoAnita = strtoupper(trim((string) ($asiento->anita_tipo ?? ''))) ?: 'OPP';
        if (! SicoreMayorComparableSupport::esTipoDevolucionRetencion($tipoAnita)) {
            return null;
        }

        $importe = round(abs((float) $mov->monto), 2);
        if ($importe < 0.001) {
            return null;
        }

        $fecha = $asiento->fecha
            ? (is_string($asiento->fecha) ? substr($asiento->fecha, 0, 10) : $asiento->fecha->format('Y-m-d'))
            : '';
        if ($fecha === '') {
            return null;
        }

        $detalle = trim((string) ($mov->observacion ?? $asiento->observacion ?? ''));
        $caja = $cajas->get((int) ($asiento->caja_movimiento_id ?? 0));
        if ($caja instanceof Caja_Movimiento && trim((string) $caja->detalle) !== '') {
            $detalle = trim((string) $caja->detalle);
        }

        return [
            'asiento_movimiento_id' => (int) $mov->id,
            'asiento_id' => (int) $asiento->id,
            'asiento_numero' => (int) ($asiento->numeroasiento ?? $asiento->anita_nro ?? 0),
            'fecha' => $fecha,
            'detalle' => $detalle,
            'importe' => $importe,
            'asiento' => $asiento,
            'caja' => $caja instanceof Caja_Movimiento ? $caja : null,
        ];
    }

    private function solicitudpagoDeAsiento(Asiento $asiento, ?Caja_Movimiento $caja): ?Solicitudpago
    {
        $sp = $asiento->solicitudpagos;
        if ($sp instanceof Solicitudpago) {
            return $sp;
        }

        $sp = $caja?->solicitudpagos;

        return $sp instanceof Solicitudpago ? $sp : null;
    }

    private function esSolicitudpagoArba(?Solicitudpago $sp, ?IibbSolicitudpagoConfig $cfgArba): bool
    {
        if ($sp === null || $cfgArba === null) {
            return false;
        }

        return (int) $sp->proveedor_id === (int) $cfgArba->proveedor_id
            && (int) $sp->concepto_solicitudpago_id === (int) $cfgArba->concepto_solicitudpago_id
            && (int) $cfgArba->proveedor_id > 0
            && (int) $cfgArba->concepto_solicitudpago_id > 0;
    }

    /**
     * @param  array{
     *     asiento_movimiento_id: int,
     *     asiento_id: int,
     *     asiento_numero: int,
     *     fecha: string,
     *     detalle: string,
     *     importe: float
     * }  $base
     * @return array<string, mixed>
     */
    private function filaPago(
        array $base,
        ?Solicitudpago $sp,
        string $via,
        string $estado,
        ?float $vepAnterior,
        ?string $matchOrigen = null,
    ): array {
        return [
            'asiento_movimiento_id' => $base['asiento_movimiento_id'],
            'asiento_id' => $base['asiento_id'],
            'asiento_numero' => $base['asiento_numero'],
            'fecha' => $base['fecha'],
            'detalle' => $base['detalle'],
            'importe' => $base['importe'],
            'via' => $via,
            'estado' => $estado,
            'solicitudpago_id' => $sp !== null ? (int) $sp->id : null,
            'solicitudpago_codigo' => $sp !== null ? (int) ($sp->codigo ?? 0) : null,
            'vep_anterior' => $vepAnterior,
            'match_origen' => $matchOrigen,
        ];
    }

    private function pareceDevolucionExplicita(string $detalle): bool
    {
        return preg_match('/devolu|reintegr|mal\s+ejecutad|anula/iu', $detalle) === 1;
    }

    /**
     * Pago de la DJ: vínculo a SP ARBA (proveedor/concepto) o detalle típico de la solicitud
     * («Retenciones ARBA 1Q 10.2026»). Una devolución explícita se conserva.
     * No se usa «banco + quincena»: eso confundió devoluciones con pago.
     */
    private function esPagoLiquidacionQuincena(
        string $detalle,
        Asiento $asiento,
        ?Caja_Movimiento $caja,
        ?IibbSolicitudpagoConfig $cfgArba,
    ): bool {
        if ($this->pareceDevolucionExplicita($detalle)) {
            return false;
        }

        if ($this->esSolicitudpagoArba($this->solicitudpagoDeAsiento($asiento, $caja), $cfgArba)) {
            return true;
        }

        $tieneQuincena = preg_match('/\b[12]\s*Q\b/iu', $detalle) === 1;
        $tieneRetencion = preg_match('/\bretenc/iu', $detalle) === 1;

        return $tieneQuincena && $tieneRetencion;
    }

    /**
     * Debe de devolución: el detalle lo dice, o es un Debe sin CUIT (el pago de la DJ ya se descartó).
     *
     * @param  array{devolucion: bool, anula_op: int, op: int, cert: int, codigo: string}  $txt
     */
    private function esDevolucion(string $detalle, array $txt): bool
    {
        if ($txt['devolucion'] || $txt['anula_op'] > 0) {
            return true;
        }
        if (preg_match('/devolu|anula|reintegr|mal\s+ejecutad/iu', $detalle) === 1) {
            return true;
        }

        return preg_match('/\d{2}-?\d{8}-?\d/', $detalle) !== 1;
    }

    /**
     * @return array{proveedor: ?Proveedor, via: ?string}
     */
    private function identificarProveedor(int $empresaId, ?Caja_Movimiento $caja, array $txt, array $palabrasBanco): array
    {
        $p = $caja?->proveedores;
        if ($p instanceof Proveedor && ! $this->esBanco($p, $palabrasBanco)) {
            return ['proveedor' => $p, 'via' => 'proveedor'];
        }

        if ($txt['codigo'] !== '') {
            $p = Proveedor::query()->where('codigo', $txt['codigo'])->first();
            if ($p instanceof Proveedor && ! $this->esBanco($p, $palabrasBanco)) {
                return ['proveedor' => $p, 'via' => 'codigo'];
            }
        }

        if ($txt['op'] > 0) {
            $pago = $this->pagoOriginalPorNumero($empresaId, $txt['op']);
            $pago?->loadMissing('proveedores');
            $p = $pago?->proveedores;
            if ($p instanceof Proveedor && ! $this->esBanco($p, $palabrasBanco)) {
                return ['proveedor' => $p, 'via' => 'op'];
            }
        }

        return ['proveedor' => null, 'via' => null];
    }

    /**
     * Palabra completa (sin distinguir mayúsculas) en el nombre del proveedor.
     * Sin palabras configuradas no se excluye ningún proveedor.
     *
     * @param  list<string>  $palabrasBanco
     */
    private function esBanco(Proveedor $p, array $palabrasBanco): bool
    {
        if ($palabrasBanco === []) {
            return false;
        }

        $alternativas = implode('|', array_map(static fn (string $w) => preg_quote($w, '/'), $palabrasBanco));

        return preg_match('/\b('.$alternativas.')\b/iu', (string) ($p->nombre ?? '')) === 1;
    }

    private function certificadoDeOp(int $empresaId, int $opNro): ?int
    {
        $nro = Pagoproveedor_Retencion::query()
            ->where('tiporetencion', Pagoproveedor_Retencion::TIPO_IIBB)
            ->whereHas('pagoproveedores', static function ($q) use ($empresaId, $opNro) {
                $q->where('empresa_id', $empresaId)
                    ->where('numerotransaccion', $opNro)
                    ->where(function ($tipo) {
                        $tipo->whereNull('tipocomprobante')
                            ->orWhere('tipocomprobante', '!=', 'AOP');
                    })
                    ->whereNull('pagoproveedor_origen_id');
            })
            ->value('nro_certificado');

        $n = (int) preg_replace('/\D+/', '', (string) $nro);

        return $n > 0 ? $n : null;
    }

    /**
     * Certificado del listado con importe exacto; solo si hay uno.
     *
     * @param  list<array<string, mixed>>  $positivos
     * @return array{nro_cert: int, nro_documento: string}|null
     */
    private function certificadoSugerido(float $importe, array $positivos): ?array
    {
        $coinciden = [];
        foreach ($positivos as $r) {
            if (abs((float) ($r['importe'] ?? 0) - $importe) < 0.005) {
                $coinciden[] = $r;
            }
        }
        if (count($coinciden) !== 1) {
            return null;
        }

        return [
            'nro_cert' => (int) $coinciden[0]['nro_cert'],
            'nro_documento' => (string) ($coinciden[0]['nro_documento'] ?? ''),
        ];
    }

    private function proveedorPorCuit(string $cuit): ?Proveedor
    {
        $d = Calc::digitos($cuit);
        if (strlen($d) !== 11) {
            return null;
        }

        return Proveedor::query()
            ->whereIn('nroinscripcion', [$d, IngresosBrutosFormatoArbaSupport::cuitConGuiones($d)])
            ->first();
    }
}
