<?php

namespace App\Services\Contable\LibroIvaDigital;

use App\Models\Compras\Concepto_Ivacompra;
use App\Support\Contable\AsientoOrigenProcesoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalBorradorAlertasSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalComprasConceptoClasificacionSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaMovimientosAnuladosSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaPeriodoPresentadoSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaValidacionGrabacionSupport as V;
use App\Support\Contable\MontoEsArSupport;
use App\Support\Database\SqlDialectSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Libro IVA Digital al grabar:
 * - etapa 3: no deja tocar comprobantes ni asientos de IVA de un período presentado en ARCA (bloqueos);
 * - etapa 2: validaciones V01-V09/V11/V12/V14 (items). Si bloquean o se muestran como aviso lo decide
 *   separar() según libro_iva_config.parametros.validaciones_al_grabar ('no', 'aviso' o 'error').
 */
class LibroIvaValidacionGrabacionService
{
    // ---------------------------------------------------------------- comprobante de proveedor

    public function comprobanteProveedor(array $in, int $id = 0): array
    {
        $existente = $id > 0 ? DB::table('comprobante_proveedor')->where('id', $id)->first() : null;
        $empresaId = (int) ($existente->empresa_id ?? ($in['empresa_id'] ?? null));
        $fechaIva = ($in['fechaiva'] ?? null) ?: ($in['fechacomprobante'] ?? null);
        $lineas = $this->lineasDesdeArrays((array) ($in['concepto_ivacompra_ids'] ?? []), (array) ($in['montos'] ?? []));
        $total = (isset($in['total']) && $in['total'] !== '') ? MontoEsArSupport::parse(($in['total'] ?? null)) : null;
        $total = $this->totalEfectivo($total, $lineas);
        $proveedorId = (int) ($in['proveedor_id'] ?? null);

        $bloqueos = [];
        $bloqueo = $this->bloqueoComprobante($empresaId, $existente, $proveedorId, $fechaIva, $total, $lineas, 'Este comprobante');
        if ($bloqueo !== null) {
            $bloqueos[] = $bloqueo;
        }

        $items = [];
        $config = $this->config($empresaId);
        if ($this->modo($config) !== 'no') {
            $proveedor = $proveedorId > 0 ? DB::table('proveedor')->where('id', $proveedorId)->first(['nombre', 'nroinscripcion']) : null;
            $items = $this->validarComprobante($config, $empresaId, $id, [
                'proveedor' => (string) ($proveedor->nombre ?? ''),
                'cuit' => (string) (($proveedor->nroinscripcion ?? '') ?: ($in['proveedor_documento_eventual'] ?? '')),
                'letra' => (string) ($in['letra'] ?? null),
                'leyenda' => array_key_exists('leyenda', $in) ? (string) $in['leyenda'] : (string) ($existente->leyenda ?? ''),
                'sucursal' => ($in['sucursal'] ?? null),
                'numero' => ($in['numerocomprobante'] ?? null),
                'fechacomprobante' => (string) ($in['fechacomprobante'] ?? null),
                'fechaiva' => (string) $fechaIva,
                'total' => $total ?? 0.0,
            ], $lineas);
        }

        return ['bloqueos' => $bloqueos, 'items' => $items, 'config' => $config];
    }

    public function comprobanteProveedorEliminar(int $id): array
    {
        $existente = DB::table('comprobante_proveedor')->where('id', $id)->first(['empresa_id', 'fechaiva']);
        if ($existente === null) {
            return ['bloqueos' => [], 'items' => []];
        }
        $periodo = LibroIvaPeriodoPresentadoSupport::presentado((int) $existente->empresa_id, $existente->fechaiva);

        return ['bloqueos' => $periodo ? [LibroIvaPeriodoPresentadoSupport::mensaje($periodo, 'Este comprobante')] : [], 'items' => []];
    }

    // ---------------------------------------------------------------- tesorería (ingresos / egresos)

    public function ingresoEgreso(array $in, int $id = 0): array
    {
        $movimientoId = $id;
        $empresaId = (int) ($in['empresa_id'] ?? null);
        $comprobantes = json_decode((string) ($in['comprobantes_ivacompra_json'] ?? '[]'), true);
        $comprobantes = is_array($comprobantes) ? array_values(array_filter($comprobantes, 'is_array')) : [];

        $bloqueos = [];
        $idsEnviados = [];
        foreach ($comprobantes as $cp) {
            $cpId = (int) ($cp['id'] ?? 0);
            $existente = $cpId > 0 ? DB::table('comprobante_proveedor')->where('id', $cpId)->first() : null;
            if ($existente) {
                $idsEnviados[] = $cpId;
            }
            $lineasBloqueo = $this->lineasDesdeConceptos((array) ($cp['conceptos'] ?? []));
            $bloqueo = $this->bloqueoComprobante(
                $empresaId,
                $existente,
                (int) ($cp['proveedor_id'] ?? 0),
                $cp['fechaiva'] ?? ($cp['fechacomprobante'] ?? null),
                $this->totalEfectivo(
                    isset($cp['total']) && $cp['total'] !== '' ? MontoEsArSupport::parse($cp['total']) : null,
                    $lineasBloqueo
                ),
                $lineasBloqueo,
                'El comprobante '.$this->referencia($cp['sucursal'] ?? null, $cp['numerocomprobante'] ?? null),
            );
            if ($bloqueo !== null) {
                $bloqueos[] = $bloqueo;
            }
        }
        if ($movimientoId > 0) {
            $quitados = DB::table('comprobante_proveedor')
                ->where('caja_movimiento_id', $movimientoId)
                ->when($idsEnviados !== [], fn ($q) => $q->whereNotIn('id', $idsEnviados))
                ->get(['id', 'empresa_id', 'fechaiva', 'sucursal', 'numerocomprobante']);
            foreach ($quitados as $q) {
                $periodo = LibroIvaPeriodoPresentadoSupport::presentado((int) $q->empresa_id, $q->fechaiva);
                if ($periodo) {
                    $bloqueos[] = LibroIvaPeriodoPresentadoSupport::mensaje($periodo, 'El comprobante '.$this->referencia($q->sucursal, $q->numerocomprobante).' que se quita del movimiento');
                }
            }
        }

        $config = $this->config($empresaId);
        $items = [];
        if ($this->modo($config) !== 'no') {
            $tasasConIva = [];
            foreach ($comprobantes as $cp) {
                $proveedor = (int) ($cp['proveedor_id'] ?? 0) > 0
                    ? DB::table('proveedor')->where('id', (int) $cp['proveedor_id'])->first(['nombre', 'nroinscripcion'])
                    : null;
                $lineas = $this->lineasDesdeConceptos((array) ($cp['conceptos'] ?? []));
                $totalCp = isset($cp['total']) && $cp['total'] !== '' ? MontoEsArSupport::parse($cp['total']) : null;
                $items = array_merge($items, $this->validarComprobante($config, $empresaId, (int) ($cp['id'] ?? 0), [
                    'proveedor' => (string) ($proveedor->nombre ?? ($cp['proveedor_nombre_eventual'] ?? '')),
                    'cuit' => (string) (($proveedor->nroinscripcion ?? '') ?: ($cp['proveedor_documento_eventual'] ?? '')),
                    'letra' => (string) ($cp['letra'] ?? ''),
                    'leyenda' => (string) ($cp['leyenda'] ?? (DB::table('comprobante_proveedor')->where('id', (int) ($cp['id'] ?? 0))->value('leyenda') ?? '')),
                    'sucursal' => $cp['sucursal'] ?? null,
                    'numero' => $cp['numerocomprobante'] ?? null,
                    'fechacomprobante' => (string) ($cp['fechacomprobante'] ?? ''),
                    'fechaiva' => (string) ($cp['fechaiva'] ?? ($cp['fechacomprobante'] ?? '')),
                    'total' => $this->totalEfectivo($totalCp, $lineas) ?? 0.0,
                ], $lineas));
                $tasasConIva = array_merge($tasasConIva, $this->tasasConIva($lineas));
            }

            $cuentaIds = array_map('intval', array_filter((array) ($in['cuentacontable_ids'] ?? [])));
            $codigos = $this->codigosCuentas($cuentaIds);
            $referencia = $this->referenciaMovimiento($movimientoId);
            $items = array_merge($items, V::v06(array_values($codigos), $this->cuentasIva($config), count($comprobantes), $referencia));

            $conceptoGastoId = (int) ($in['conceptogasto_id'] ?? null);
            $reglas = $this->reglasGasto($empresaId, $conceptoGastoId, array_values($codigos));
            $importe = V::importeGastoV09(
                $this->lineasAsientoV09($in, $movimientoId),
                $this->codigosReglasGasto($empresaId),
                $conceptoGastoId,
                $this->conceptoLlevaIva($empresaId, $conceptoGastoId),
            );
            $items = array_merge($items, V::v09($reglas, $importe, $this->tope($config, 'v09_minimo', 0), array_values(array_unique($tasasConIva)), $referencia));

            if ($tasasConIva === [] && $conceptoGastoId > 0) {
                $items = array_merge($items, $this->v11($empresaId, $movimientoId, $conceptoGastoId, (array) ($in['cuentacaja_ids'] ?? []), (string) ($in['fecha'] ?? null)));
            }
        }

        return ['bloqueos' => $bloqueos, 'items' => $items, 'config' => $config];
    }

    // ---------------------------------------------------------------- asientos manuales

    public function asiento(array $in, int $id = 0): array
    {
        $existente = $id > 0 ? DB::table('asiento')->where('id', $id)->first() : null;
        $empresaId = (int) ($existente->empresa_id ?? ($in['empresa_id'] ?? null));
        $config = $this->config($empresaId);
        $cuentasIva = $this->cuentasIva($config);

        $cuentaIds = array_values((array) ($in['cuentacontable_ids'] ?? []));
        $codigosPorId = $this->codigosCuentas(array_map('intval', array_filter($cuentaIds)));
        $debes = array_values((array) ($in['debes'] ?? []));
        $haberes = array_values((array) ($in['haberes'] ?? []));
        $lineasIva = [];
        $codigosAsiento = [];
        foreach ($cuentaIds as $i => $cuentaId) {
            $codigo = $codigosPorId[(int) $cuentaId] ?? '';
            if ($codigo === '') {
                continue;
            }
            $codigosAsiento[] = $codigo;
            if (in_array($codigo, $cuentasIva, true)) {
                $lineasIva[] = $codigo.':'.number_format(MontoEsArSupport::parse($debes[$i] ?? 0) - MontoEsArSupport::parse($haberes[$i] ?? 0), 2, '.', '');
            }
        }

        sort($lineasIva);
        $bloqueos = [];
        $fechaNueva = ($in['fecha'] ?? null);
        $lineasIvaExistente = $existente ? $this->lineasIvaAsiento((int) $existente->id, $cuentasIva) : [];
        $periodo = LibroIvaPeriodoPresentadoSupport::presentado($empresaId, $fechaNueva)
            ?? ($existente ? LibroIvaPeriodoPresentadoSupport::presentado($empresaId, $existente->fecha) : null);
        if ($periodo && ($lineasIva !== [] || $lineasIvaExistente !== [])) {
            $mismoMes = $existente && $this->mes($existente->fecha) === $this->mes($fechaNueva);
            if (! $existente || ! $mismoMes || $lineasIva !== $lineasIvaExistente) {
                $bloqueos[] = LibroIvaPeriodoPresentadoSupport::mensaje($periodo, 'Este asiento mueve cuentas de IVA y');
            }
        }

        $items = [];
        $revision = ! empty($in['_revision']);
        if ($revision) {
            $bloqueos = [];
        }
        $manual = ! $existente
            || (! AsientoOrigenProcesoSupport::tieneOrigenProceso($existente) && ($revision || $lineasIva !== $lineasIvaExistente));
        if ($manual && $this->modo($config) !== 'no') {
            $leyendas = array_merge([(string) ($in['observacion'] ?? null)], array_map('strval', (array) ($in['observaciones'] ?? [])));
            $referencia = $existente ? 'asiento '.$existente->numeroasiento : 'asiento nuevo';
            $items = V::v08($codigosAsiento, $cuentasIva, filter_var($in['es_liquidacion_iva'] ?? false, FILTER_VALIDATE_BOOLEAN), $leyendas, $referencia);

            $vinculado = $existente && DB::table('libro_iva_vinculo')->where('asiento_id', $existente->id)->exists();
            if ($items === [] && ! $vinculado && array_intersect($codigosAsiento, $cuentasIva) === []) {
                $importe = 0.0;
                $montosGasto = [];
                foreach ($cuentaIds as $i => $cuentaId) {
                    if (in_array($codigosPorId[(int) $cuentaId] ?? '', $this->codigosReglasGasto($empresaId), true)) {
                        $monto = abs(MontoEsArSupport::parse($debes[$i] ?? 0) - MontoEsArSupport::parse($haberes[$i] ?? 0));
                        $importe += $monto;
                        $montosGasto[] = $monto;
                    }
                }
                $reglas = $this->reglasGasto($empresaId, 0, $codigosAsiento);
                $items = V::v09($reglas, $importe, $this->tope($config, 'v09_minimo', 0), [], $referencia);
                if ($items !== []) {
                    $candidatos = $this->candidatosV10($empresaId, (string) $fechaNueva, $montosGasto, (string) ($in['observacion'] ?? ''));
                    if ($candidatos !== []) {
                        $items = [V::item(LibroIvaDigitalBorradorAlertasSupport::ALERTA, 'V10', $referencia,
                            'El gasto está en este asiento y el IVA en '.implode(' / ', array_column($candidatos, 'texto')).'. '
                            .'Vinculalos para validarlos juntos.') + ['asiento_id' => (int) ($existente->id ?? 0), 'candidatos' => $candidatos]];
                    }
                }
            }
        }

        return ['bloqueos' => $bloqueos, 'items' => $items, 'config' => $config];
    }

    public function asientoEliminar(int $id): array
    {
        $asiento = DB::table('asiento')->where('id', $id)->first(['id', 'empresa_id', 'fecha']);
        if ($asiento === null) {
            return ['bloqueos' => [], 'items' => []];
        }
        $periodo = LibroIvaPeriodoPresentadoSupport::presentado((int) $asiento->empresa_id, $asiento->fecha);
        if ($periodo === null) {
            return ['bloqueos' => [], 'items' => []];
        }
        $cuentasIva = $this->cuentasIva($this->config((int) $asiento->empresa_id));
        $toca = $this->lineasIvaAsiento((int) $asiento->id, $cuentasIva) !== [];

        return ['bloqueos' => $toca ? [LibroIvaPeriodoPresentadoSupport::mensaje($periodo, 'Este asiento mueve cuentas de IVA y')] : [], 'items' => []];
    }

    /**
     * Copia o reverso de un asiento: si mueve cuentas de IVA y no es de liquidación, el IVA tiene que
     * revertirse desde el comprobante (V15). Tampoco se copia hacia un período presentado.
     */
    public function asientoCopiar(array $in): array
    {
        $origen = DB::table('asiento')->where('id', (int) ($in['id'] ?? 0))->first();
        if ($origen === null) {
            return ['bloqueos' => [], 'items' => []];
        }
        $empresaId = (int) $origen->empresa_id;
        $config = $this->config($empresaId);
        $lineasIva = $this->lineasIvaAsiento((int) $origen->id, $this->cuentasIva($config));
        if ($lineasIva === []) {
            return ['bloqueos' => [], 'items' => [], 'config' => $config];
        }

        $bloqueos = [];
        $periodo = LibroIvaPeriodoPresentadoSupport::presentado($empresaId, ($in['fechacopia'] ?? null) ?: ($in['fecha'] ?? null));
        if ($periodo) {
            $bloqueos[] = LibroIvaPeriodoPresentadoSupport::mensaje($periodo, 'La copia mueve cuentas de IVA y');
        }

        $leyendas = array_merge([(string) $origen->observacion], DB::table('asiento_movimiento')->where('asiento_id', $origen->id)->pluck('observacion')->map(fn ($o) => (string) $o)->all());
        $items = [];
        if (! $origen->es_liquidacion_iva && ! \App\Support\Contable\LibroIvaDigital\LibroIvaLiquidacionSupport::algunaConLeyenda($leyendas)) {
            $items[] = V::item(LibroIvaDigitalBorradorAlertasSupport::ERROR, 'V15', 'asiento '.$origen->numeroasiento,
                'El asiento mueve cuentas de IVA ('.implode(', ', array_map(fn ($l) => V::codigoConGuion(strstr($l, ':', true)), $lineasIva)).'). '
                .'Copiarlo o revertirlo deja IVA sin comprobante: revertí desde el comprobante original (Reverso contable).');
        }

        return ['bloqueos' => $bloqueos, 'items' => $items, 'config' => $config];
    }

    // ---------------------------------------------------------------- revisión del período (bloque A)

    /**
     * Las validaciones de grabación sobre lo ya cargado en el período, para el bloque A del borrador.
     * Solo los códigos que el bloque A no saca del libro: V06, V07, V08, V09, V11, V12 y V15.
     *
     * @return list<array<string, mixed>>
     */
    /**
     * Igual que periodo(), pero reutiliza el resultado mientras no cambie nada que lo afecte.
     * La firma se arma con conteos y fechas de última modificación de las tablas que lee el período
     * (asientos, tesorería, comprobantes, configuración). Un cambio que no toque esas columnas
     * no se detecta: por eso la caché vence igual a las 6 horas.
     *
     * @return list<array<string, mixed>>
     */
    public function periodoCacheado(int $empresaId, string $desde, string $hasta): array
    {
        $clave = "libro_iva_digital:periodo:sinanulados:{$empresaId}:{$desde}:{$hasta}";
        $firma = $this->firmaPeriodo($empresaId, $desde, $hasta);
        $guardado = Cache::get($clave);
        if (is_array($guardado) && ($guardado['firma'] ?? null) === $firma && is_array($guardado['items'] ?? null)) {
            return $guardado['items'];
        }

        $items = $this->periodo($empresaId, $desde, $hasta);
        Cache::put($clave, ['firma' => $firma, 'items' => $items], now()->addHours(6));

        return $items;
    }

    private function firmaPeriodo(int $empresaId, string $desde, string $hasta): string
    {
        $consultas = [
            'asiento' => ['select count(*) c, max(updated_at) u, max(id) i from asiento where empresa_id = ? and fecha between ? and ?', [$empresaId, $desde, $hasta]],
            'asiento_movimiento' => ['select count(*) c, max(am.updated_at) u, sum(am.monto) s from asiento_movimiento am join asiento a on a.id = am.asiento_id where a.empresa_id = ? and a.fecha between ? and ?', [$empresaId, $desde, $hasta]],
            'comprobante_proveedor' => ['select count(*) c, max(updated_at) u, max(id) i from comprobante_proveedor where empresa_id = ?', [$empresaId]],
            'comprobante_proveedor_concepto' => ['select count(*) c, max(cpc.updated_at) u from comprobante_proveedor_concepto cpc join comprobante_proveedor cp on cp.id = cpc.comprobante_proveedor_id where cp.empresa_id = ?', [$empresaId]],
            'caja_movimiento' => ['select count(*) c, max(updated_at) u, max(id) i from caja_movimiento where empresa_id = ?', [$empresaId]],
            'caja_movimiento_cuentacaja' => ['select count(*) c, max(cc.updated_at) u from caja_movimiento_cuentacaja cc join caja_movimiento cm on cm.id = cc.caja_movimiento_id where cm.empresa_id = ?', [$empresaId]],
            'libro_iva_vinculo' => ['select count(*) c, max(updated_at) u from libro_iva_vinculo where empresa_id = ?', [$empresaId]],
            'libro_iva_config' => ['select count(*) c, max(updated_at) u from libro_iva_config where empresa_id = ?', [$empresaId]],
            'libro_iva_config_gasto' => ['select count(*) c, max(updated_at) u from libro_iva_config_gasto where empresa_id = ?', [$empresaId]],
            'cuentacontable' => ['select count(*) c, max(updated_at) u from cuentacontable', []],
            'concepto_ivacompra' => ['select count(*) c, max(updated_at) u from concepto_ivacompra', []],
            'conceptogasto' => ['select count(*) c, max(updated_at) u from conceptogasto', []],
            'impuesto' => ['select count(*) c, max(updated_at) u from impuesto', []],
        ];

        $firma = [];
        foreach ($consultas as $nombre => [$sql, $bindings]) {
            $firma[$nombre] = DB::selectOne($sql, $bindings);
        }

        return md5(json_encode($firma));
    }

    public function periodo(int $empresaId, string $desde, string $hasta): array
    {
        $config = $this->config($empresaId);
        if ($config === null) {
            return [];
        }
        $items = [];

        $cps = DB::table('comprobante_proveedor')
            ->where('empresa_id', $empresaId)
            ->whereBetween('fechaiva', [$desde, $hasta])
            ->whereNull('caja_movimiento_id')
            ->get();
        $lineas = $this->lineasGuardadas($cps->pluck('id')->all());
        foreach ($cps as $cp) {
            $l = $lineas[(int) $cp->id] ?? [];
            $items = array_merge($items, $this->comprobanteProveedor([
                'empresa_id' => $empresaId,
                'proveedor_id' => $cp->proveedor_id,
                'proveedor_documento_eventual' => $cp->proveedor_documento_eventual ?: $cp->identificacion_proveedor_cuit,
                'letra' => $cp->letra,
                'leyenda' => $cp->leyenda,
                'sucursal' => $cp->sucursal,
                'numerocomprobante' => $cp->numerocomprobante,
                'fechacomprobante' => substr((string) $cp->fechacomprobante, 0, 10),
                'fechaiva' => substr((string) $cp->fechaiva, 0, 10),
                'total' => (float) $cp->total,
                'concepto_ivacompra_ids' => array_column($l, 'concepto_id'),
                'montos' => array_column($l, 'monto'),
            ], (int) $cp->id)['items']);
        }

        $anulados = array_flip(LibroIvaMovimientosAnuladosSupport::idsDelPeriodo($empresaId, $desde, $hasta));
        $movimientos = DB::table('caja_movimiento')->where('empresa_id', $empresaId)->whereBetween('fecha', [$desde, $hasta])->get()
            ->reject(static fn (object $m): bool => isset($anulados[(int) $m->id]));
        $movIds = $movimientos->pluck('id')->all();
        $cpsMov = DB::table('comprobante_proveedor')->whereIn('caja_movimiento_id', $movIds ?: [0])->get()->groupBy('caja_movimiento_id');
        $lineasMov = $this->lineasGuardadas($cpsMov->flatten()->pluck('id')->all());
        $cuentasMov = DB::table('asiento as a')->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id')
            ->whereIn('a.caja_movimiento_id', $movIds ?: [0])->get(['a.caja_movimiento_id', 'am.cuentacontable_id', 'am.monto'])->groupBy('caja_movimiento_id');
        $cajasMov = DB::table('caja_movimiento_cuentacaja')->whereIn('caja_movimiento_id', $movIds ?: [0])
            ->get(['caja_movimiento_id', 'cuentacaja_id', 'monto'])->groupBy('caja_movimiento_id');
        foreach ($movimientos as $m) {
            $json = [];
            foreach ($cpsMov[$m->id] ?? [] as $cp) {
                $json[] = [
                    'id' => $cp->id,
                    'proveedor_id' => $cp->proveedor_id,
                    'proveedor_documento_eventual' => $cp->proveedor_documento_eventual ?: $cp->identificacion_proveedor_cuit,
                    'letra' => $cp->letra,
                    'leyenda' => $cp->leyenda,
                    'sucursal' => $cp->sucursal,
                    'numerocomprobante' => $cp->numerocomprobante,
                    'fechacomprobante' => substr((string) $cp->fechacomprobante, 0, 10),
                    'fechaiva' => substr((string) $cp->fechaiva, 0, 10),
                    'total' => (float) $cp->total,
                    'conceptos' => array_map(fn ($x) => ['concepto_ivacompra_id' => $x['concepto_id'], 'monto' => $x['monto']], $lineasMov[(int) $cp->id] ?? []),
                ];
            }
            $cajas = $cajasMov[$m->id] ?? collect();
            $lineasAsiento = $cuentasMov[$m->id] ?? collect();
            $items = array_merge($items, $this->ingresoEgreso([
                'empresa_id' => $empresaId,
                'fecha' => $m->fecha,
                'conceptogasto_id' => $m->conceptogasto_id,
                'comprobantes_ivacompra_json' => json_encode($json),
                'cuentacontable_ids' => $lineasAsiento->pluck('cuentacontable_id')->all(),
                'debeasientos' => $lineasAsiento->map(fn ($x) => (float) $x->monto > 0 ? (float) $x->monto : 0.0)->all(),
                'haberasientos' => $lineasAsiento->map(fn ($x) => (float) $x->monto < 0 ? -(float) $x->monto : 0.0)->all(),
                'cuentacaja_ids' => $cajas->pluck('cuentacaja_id')->all(),
                'montos' => $cajas->pluck('monto')->map(fn ($x) => (float) $x)->all(),
            ], (int) $m->id)['items']);
        }

        $tiposManual = (array) ($config->datos['tipos_asiento_manual'] ?? ['CONT']);
        $asientos = DB::table('asiento as a')->join('tipoasiento as t', 't.id', '=', 'a.tipoasiento_id')
            ->where('a.empresa_id', $empresaId)->whereBetween('a.fecha', [$desde, $hasta])
            ->whereIn('t.abreviatura', $tiposManual)
            ->select('a.*')->get()
            ->reject(fn ($a) => AsientoOrigenProcesoSupport::tieneOrigenProceso($a));
        $movAsientos = DB::table('asiento_movimiento')->whereIn('asiento_id', $asientos->pluck('id')->all() ?: [0])
            ->orderBy('id')->get(['asiento_id', 'cuentacontable_id', 'monto', 'observacion'])->groupBy('asiento_id');
        foreach ($asientos as $a) {
            $l = $movAsientos[$a->id] ?? collect();
            $items = array_merge($items, $this->asiento([
                '_revision' => true,
                'empresa_id' => $empresaId,
                'fecha' => $a->fecha,
                'observacion' => $a->observacion,
                'es_liquidacion_iva' => (bool) $a->es_liquidacion_iva,
                'cuentacontable_ids' => $l->pluck('cuentacontable_id')->all(),
                'observaciones' => $l->pluck('observacion')->map(fn ($o) => (string) $o)->all(),
                'debes' => $l->map(fn ($x) => $x->monto > 0 ? (float) $x->monto : 0.0)->all(),
                'haberes' => $l->map(fn ($x) => $x->monto < 0 ? -(float) $x->monto : 0.0)->all(),
            ], (int) $a->id)['items']);
        }

        $out = [];
        foreach ($items as $item) {
            if (! in_array($item['codigo'] ?? '', ['V06', 'V07', 'V08', 'V09', 'V10', 'V11', 'V12', 'V15'], true)) {
                continue;
            }
            $out[($item['codigo']).'|'.($item['referencia'] ?? '')] = $item + ['comprobante_id' => 0, 'proveedor' => '', 'importe' => null];
        }

        return array_values($out);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<array{concepto_id: int, monto: float}>>
     */
    private function lineasGuardadas(array $ids): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        foreach (array_chunk($ids, 1000) as $lote) {
            foreach (DB::table('comprobante_proveedor_concepto')->whereIn('comprobante_proveedor_id', $lote)->orderBy('orden')
                ->get(['comprobante_proveedor_id', 'concepto_ivacompra_id', 'monto']) as $l) {
                $out[(int) $l->comprobante_proveedor_id][] = ['concepto_id' => (int) $l->concepto_ivacompra_id, 'monto' => (float) $l->monto];
            }
        }

        return $out;
    }

    /**
     * V10: comprobantes de tesorería del mismo mes con IVA cuyo neto coincide con el gasto del asiento
     * (±$1) o cuyo movimiento tiene el mismo detalle que la observación del asiento.
     *
     * @param  list<float>  $montosGasto
     * @return list<array{id: int, texto: string}>
     */
    private function candidatosV10(int $empresaId, string $fecha, array $montosGasto, string $observacion): array
    {
        $ymd = $this->ymd($fecha);
        if ($ymd === '' || ($montosGasto === [] && trim($observacion) === '')) {
            return [];
        }
        $inicio = Carbon::parse($ymd)->startOfMonth();
        $observacion = mb_strtolower(trim($observacion));

        $filas = DB::table('comprobante_proveedor as cp')
            ->join('caja_movimiento as cm', 'cm.id', '=', 'cp.caja_movimiento_id')
            ->leftJoin('tipotransaccion_compra as t', 't.id', '=', 'cp.tipotransaccion_compra_id')
            ->where('cp.empresa_id', $empresaId)
            ->whereBetween('cp.fechaiva', [$inicio->toDateString(), $inicio->copy()->endOfMonth()->toDateString()])
            ->whereExists(fn ($q) => $q->from('comprobante_proveedor_concepto as cpc')
                ->join('concepto_ivacompra as ci', 'ci.id', '=', 'cpc.concepto_ivacompra_id')
                ->whereColumn('cpc.comprobante_proveedor_id', 'cp.id')->where('ci.tipoconcepto', 'I'))
            ->get(['cp.id', 't.abreviatura', 'cp.sucursal', 'cp.numerocomprobante', 'cm.detalle']);

        $out = [];
        foreach ($filas as $f) {
            $porDetalle = $observacion !== '' && mb_strtolower(trim((string) $f->detalle)) === $observacion;
            $porNeto = false;
            if (! $porDetalle && $montosGasto !== []) {
                $netos = DB::table('comprobante_proveedor_concepto as cpc')
                    ->join('concepto_ivacompra as ci', 'ci.id', '=', 'cpc.concepto_ivacompra_id')
                    ->where('cpc.comprobante_proveedor_id', $f->id)->where('ci.tipoconcepto', 'G')
                    ->pluck('cpc.monto')->map(fn ($m) => abs((float) $m))->all();
                foreach ($montosGasto as $m) {
                    foreach ($netos as $n) {
                        $porNeto = $porNeto || abs($m - $n) <= 1;
                    }
                }
            }
            if ($porDetalle || $porNeto) {
                $out[] = ['id' => (int) $f->id, 'texto' => trim(($f->abreviatura ?? '').' '.$this->referencia($f->sucursal, $f->numerocomprobante))];
            }
            if (count($out) >= 5) {
                break;
            }
        }

        return $out;
    }

    private function referenciaMovimiento(int $movimientoId): string
    {
        if ($movimientoId <= 0) {
            return 'movimiento de tesorería nuevo';
        }
        $m = DB::table('caja_movimiento as cm')
            ->leftJoin('tipotransaccion_caja as t', 't.id', '=', 'cm.tipotransaccion_caja_id')
            ->where('cm.id', $movimientoId)
            ->first(['t.abreviatura', 'cm.numerotransaccion']);

        return trim(($m->abreviatura ?? 'tesorería').' '.($m->numerotransaccion ?: $movimientoId));
    }

    // ---------------------------------------------------------------- comunes

    /**
     * @param  list<array{concepto_id: int, monto: float}>  $lineas
     */
    private function bloqueoComprobante(int $empresaId, ?object $existente, int $proveedorId, mixed $fechaIva, ?float $total, array $lineas, string $que): ?string
    {
        $periodo = LibroIvaPeriodoPresentadoSupport::presentado($empresaId, $fechaIva)
            ?? ($existente ? LibroIvaPeriodoPresentadoSupport::presentado($empresaId, $existente->fechaiva) : null);
        if ($periodo === null) {
            return null;
        }
        if ($existente === null) {
            return LibroIvaPeriodoPresentadoSupport::mensaje($periodo, $que);
        }

        $cambia = ($proveedorId > 0 && $proveedorId !== (int) $existente->proveedor_id)
            || $this->mes($fechaIva) !== $this->mes($existente->fechaiva)
            || ($total !== null && abs(abs($total) - abs((float) $existente->total)) > 0.01);
        if (! $cambia && $lineas !== []) {
            $guardadas = DB::table('comprobante_proveedor_concepto')
                ->where('comprobante_proveedor_id', $existente->id)
                ->get(['concepto_ivacompra_id', 'monto'])
                ->map(fn ($l) => ['concepto_id' => (int) $l->concepto_ivacompra_id, 'monto' => (float) $l->monto])
                ->all();
            $cambia = $this->firmaLineas($lineas) !== $this->firmaLineas($guardadas);
        }

        return $cambia ? LibroIvaPeriodoPresentadoSupport::mensaje($periodo, $que) : null;
    }

    /**
     * @param  list<array{concepto_id: int, monto: float}>  $lineas
     * @return list<array<string, mixed>>
     */
    private function validarComprobante(?object $config, int $empresaId, int $comprobanteId, array $datos, array $lineas): array
    {
        $conceptos = $this->conceptos(array_column($lineas, 'concepto_id'));
        $registro = V::registro($lineas, $conceptos, [
            'punto_venta' => $datos['sucursal'],
            'numero_comprobante' => $datos['numero'],
            'proveedor' => $datos['proveedor'],
            'total' => (float) $datos['total'],
        ]);
        $referencia = $this->referencia($datos['sucursal'], $datos['numero']);
        $fechas = [0 => ['fechacomprobante' => $this->ymd($datos['fechacomprobante']), 'fechaiva' => $this->ymd($datos['fechaiva'])]];

        $items = array_filter(
            LibroIvaDigitalBorradorAlertasSupport::validarComprobantes([$registro], $fechas, $this->tope($config, 'v02', 1), $this->tope($config, 'v04', 50)),
            fn ($item) => ($item['codigo'] ?? '') !== 'V04'
        );
        $tipos = [];
        foreach ($lineas as $l) {
            if (abs($l['monto']) > 0.005 && isset($conceptos[$l['concepto_id']])) {
                $tipos[] = $conceptos[$l['concepto_id']]['tipo'];
            }
        }
        $origenId = V::origenReverso($datos['leyenda'] ?? null);
        $origenExiste = $origenId !== null && $origenId !== $comprobanteId
            && DB::table('comprobante_proveedor')->where('id', $origenId)->exists();
        $items = array_merge(
            V::v01($datos['cuit'], $datos['letra'], $referencia),
            V::v15($datos['letra'], $datos['numero'], $datos['leyenda'] ?? null, $tipos, $origenExiste, $referencia),
            array_values($items),
            V::v04($registro, $this->tope($config, 'v04', 50), $referencia),
            V::v07($registro, $referencia),
            $this->v12($empresaId, $comprobanteId, $datos),
        );
        foreach ($items as &$item) {
            $item['referencia'] = $referencia !== '' ? $referencia : ($comprobanteId > 0 ? 'comprobante '.$comprobanteId : 'comprobante nuevo');
            $item['comprobante_id'] = $comprobanteId;
            $item['proveedor'] = $datos['proveedor'];
            $item['importe'] = (float) $datos['total'];
        }
        unset($item);

        return $items;
    }

    /**
     * V12: mismo número e importe ya informado en otro período (cualquier proveedor).
     */
    private function v12(int $empresaId, int $comprobanteId, array $datos): array
    {
        $numero = (int) $datos['numero'];
        $total = abs((float) $datos['total']);
        $mes = $this->mes($datos['fechaiva']);
        if ($numero <= 0 || $total <= 0.005 || $mes === '') {
            return [];
        }
        $otros = DB::table('comprobante_proveedor as cp')
            ->leftJoin('proveedor as p', 'p.id', '=', 'cp.proveedor_id')
            ->where('cp.empresa_id', $empresaId)
            ->where('cp.numerocomprobante', $numero)
            ->where('cp.sucursal', (int) $datos['sucursal'])
            ->whereRaw('ABS(ABS(cp.total) - ?) <= 0.01', [$total])
            ->when($comprobanteId > 0, fn ($q) => $q->where('cp.id', '<>', $comprobanteId))
            ->whereRaw(SqlDialectSupport::periodoAnioMes('cp.fechaiva').' <> ?', [$mes])
            ->limit(3)
            ->get(['cp.fechaiva', 'p.nombre']);
        $items = [];
        foreach ($otros as $o) {
            $items[] = V::item(LibroIvaDigitalBorradorAlertasSupport::ALERTA, 'V12', '',
                'Mismo número e importe ya informado en '.Carbon::parse($o->fechaiva)->format('m/Y').' ('.trim((string) $o->nombre).').');
        }

        return $items;
    }

    /**
     * V11: mismo banco y concepto con IVA en los 3 meses anteriores y sin IVA ahora.
     */
    private function v11(int $empresaId, int $movimientoId, int $conceptoGastoId, array $cuentaCajaIds, string $fecha): array
    {
        $cuentaCajaIds = array_values(array_filter(array_map('intval', $cuentaCajaIds)));
        $ymd = $this->ymd($fecha);
        if ($cuentaCajaIds === [] || $ymd === '') {
            return [];
        }
        $inicioMes = Carbon::parse($ymd)->startOfMonth();
        $hay = DB::table('caja_movimiento as cm')
            ->join('caja_movimiento_cuentacaja as cmc', 'cmc.caja_movimiento_id', '=', 'cm.id')
            ->join('comprobante_proveedor as cp', 'cp.caja_movimiento_id', '=', 'cm.id')
            ->join('comprobante_proveedor_concepto as cpc', 'cpc.comprobante_proveedor_id', '=', 'cp.id')
            ->join('concepto_ivacompra as ci', 'ci.id', '=', 'cpc.concepto_ivacompra_id')
            ->where('cm.empresa_id', $empresaId)
            ->where('cm.conceptogasto_id', $conceptoGastoId)
            ->whereIn('cmc.cuentacaja_id', $cuentaCajaIds)
            ->where('ci.tipoconcepto', 'I')
            ->where('cm.fecha', '>=', $inicioMes->copy()->subMonths(3)->toDateString())
            ->where('cm.fecha', '<', $inicioMes->toDateString())
            ->when($movimientoId > 0, fn ($q) => $q->where('cm.id', '<>', $movimientoId))
            ->exists();

        return $hay ? [V::item(LibroIvaDigitalBorradorAlertasSupport::ALERTA, 'V11', $this->referenciaMovimiento($movimientoId),
            'Este banco y concepto tuvieron IVA en los meses anteriores y este movimiento no tiene IVA.')] : [];
    }

    /**
     * @return array{bloqueos: list<string>, avisos: list<string>}
     */
    public function separar(?object $config, array $bloqueos, array $items): array
    {
        $avisos = [];
        $modo = $this->modo($config);
        foreach ($items as $item) {
            $texto = V::texto($item);
            if ($modo === 'error' && ($item['tipo'] ?? '') === LibroIvaDigitalBorradorAlertasSupport::ERROR) {
                $bloqueos[] = $texto;
            } else {
                $avisos[] = 'Libro IVA Digital - '.$texto;
            }
        }

        return ['bloqueos' => array_values(array_unique($bloqueos)), 'avisos' => array_values(array_unique($avisos))];
    }

    private function config(int $empresaId): ?object
    {
        if ($empresaId <= 0) {
            return null;
        }
        $config = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->where('activo', 1)->first(['parametros']);
        if ($config === null) {
            return null;
        }
        $config->datos = json_decode((string) $config->parametros, true) ?: [];

        return $config;
    }

    private function modo(?object $config): string
    {
        $modo = (string) ($config->datos['validaciones_al_grabar'] ?? 'no');

        return in_array($modo, ['aviso', 'error'], true) ? $modo : 'no';
    }

    private function tope(?object $config, string $clave, float $defecto): float
    {
        return (float) ($config->datos['topes'][$clave] ?? $defecto);
    }

    /**
     * @return list<string>
     */
    private function cuentasIva(?object $config): array
    {
        return array_values(array_map([V::class, 'normalizarCodigo'], (array) ($config->datos['cuentas_iva'] ?? [])));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function codigosCuentas(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('cuentacontable')->whereIn('id', array_unique($ids))
            ->pluck('codigo', 'id')
            ->map(fn ($c) => V::normalizarCodigo($c))
            ->all();
    }

    /**
     * @return list<string>
     */
    private function lineasIvaAsiento(int $asientoId, array $cuentasIva): array
    {
        if ($cuentasIva === []) {
            return [];
        }
        $lineas = DB::table('asiento_movimiento as am')
            ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
            ->where('am.asiento_id', $asientoId)
            ->get(['cc.codigo', 'am.monto'])
            ->map(fn ($l) => [V::normalizarCodigo($l->codigo), (float) $l->monto])
            ->filter(fn ($l) => in_array($l[0], $cuentasIva, true))
            ->map(fn ($l) => $l[0].':'.number_format($l[1], 2, '.', ''))
            ->values()
            ->all();
        sort($lineas);

        return $lineas;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{tipo: string, tasa: ?float}>
     */
    private function conceptos(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $out = [];
        $modelos = Concepto_Ivacompra::query()
            ->with(['impuestos', 'columna_ivacompras'])
            ->whereIn('id', $ids)
            ->get();
        foreach ($modelos as $c) {
            $clas = LibroIvaDigitalComprasConceptoClasificacionSupport::clasificar($c);
            $out[(int) $c->id] = [
                'tipo' => self::tipoDesdeDestino((string) ($clas['destino'] ?? ''), (string) $c->tipoconcepto),
                'tasa' => ((float) ($clas['tasa'] ?? 0)) > 0 ? (float) $clas['tasa'] : null,
            ];
        }

        return $out;
    }

    private static function tipoDesdeDestino(string $destino, string $tipoMaestro): string
    {
        return match ($destino) {
            'gravado' => 'G',
            'iva', 'iva_importacion' => 'I',
            'exento' => 'E',
            'no_integra' => 'N',
            'perc_iva' => 'P',
            'perc_iibb' => strtoupper(trim($tipoMaestro)) === 'S' ? 'S' : 'B',
            'perc_municipal' => 'M',
            'perc_nacional' => in_array(strtoupper(trim($tipoMaestro)), ['A', 'V'], true) ? strtoupper(trim($tipoMaestro)) : 'V',
            'imp_interno' => 'T',
            'otros' => 'S',
            default => strtoupper(trim($tipoMaestro)),
        };
    }

    /**
     * @param  list<array{concepto_id: int, monto: float}>  $lineas
     * @return list<float>
     */
    private function tasasConIva(array $lineas): array
    {
        $tasas = [];
        foreach ($this->conceptos(array_column($lineas, 'concepto_id')) as $id => $c) {
            if (strtoupper($c['tipo']) !== 'I' || $c['tasa'] === null) {
                continue;
            }
            foreach ($lineas as $l) {
                if ($l['concepto_id'] === $id && abs($l['monto']) > 0.005) {
                    $tasas[] = $c['tasa'];
                    break;
                }
            }
        }

        return $tasas;
    }

    /**
     * Reglas V09 (libro_iva_config_gasto) que aplican al concepto de gasto o a las cuentas.
     *
     * @param  list<string>  $codigos
     * @return list<array{nombre: string, alicuota_esperada: ?float, importe_minimo: ?float}>
     */
    private function reglasGasto(int $empresaId, int $conceptoGastoId, array $codigos): array
    {
        $reglas = DB::table('libro_iva_config_gasto as g')
            ->leftJoin('conceptogasto as cg', 'cg.id', '=', 'g.conceptogasto_id')
            ->whereIn('g.empresa_id', [$empresaId, 0])
            ->where('g.activo', 1)
            ->where('g.lleva_iva', 1)
            ->where(function ($q) use ($conceptoGastoId, $codigos) {
                $q->whereIn('g.cuentacontable_codigo', $codigos !== [] ? $codigos : ['-']);
                if ($conceptoGastoId > 0) {
                    $q->orWhere('g.conceptogasto_id', $conceptoGastoId);
                }
            })
            ->get(['g.cuentacontable_codigo', 'cg.nombre', 'g.alicuota_esperada', 'g.importe_minimo']);

        $out = [];
        foreach ($reglas as $r) {
            $nombre = $r->cuentacontable_codigo ? 'La cuenta '.V::codigoConGuion((string) $r->cuentacontable_codigo) : 'El concepto '.trim((string) $r->nombre);
            $out[$nombre] = [
                'nombre' => $nombre,
                'alicuota_esperada' => $r->alicuota_esperada !== null ? (float) $r->alicuota_esperada : null,
                'importe_minimo' => $r->importe_minimo !== null ? (float) $r->importe_minimo : null,
            ];
        }

        return array_slice(array_values($out), 0, 1);
    }

    /**
     * @return list<string>
     */
    private function codigosReglasGasto(int $empresaId): array
    {
        return DB::table('libro_iva_config_gasto')->where('empresa_id', $empresaId)->where('activo', 1)->where('lleva_iva', 1)
            ->whereNotNull('cuentacontable_codigo')->pluck('cuentacontable_codigo')->map(fn ($c) => (string) $c)->all();
    }

    private function conceptoLlevaIva(int $empresaId, int $conceptoGastoId): bool
    {
        if ($conceptoGastoId <= 0) {
            return false;
        }

        return DB::table('libro_iva_config_gasto')
            ->whereIn('empresa_id', [$empresaId, 0])
            ->where('conceptogasto_id', $conceptoGastoId)
            ->whereNull('cuentacontable_codigo')
            ->where('activo', 1)
            ->where('lleva_iva', 1)
            ->exists();
    }

    /**
     * Líneas del asiento de tesorería, con el código y el concepto de cada cuenta.
     * Si el alta no trae importes, y el movimiento ya existe, se leen del asiento grabado.
     *
     * @return list<array{codigo: string, conceptogasto_id: int, monto: float}>
     */
    private function lineasAsientoV09(array $in, int $movimientoId): array
    {
        $ids = array_values((array) ($in['cuentacontable_ids'] ?? []));
        $debes = array_values((array) ($in['debeasientos'] ?? $in['debes'] ?? []));
        $haberes = array_values((array) ($in['haberasientos'] ?? $in['haberes'] ?? []));

        if ($ids === [] && isset($in['datoscontables'])) {
            $json = is_array($in['datoscontables']) ? $in['datoscontables'] : json_decode((string) $in['datoscontables'], true);
            foreach (is_array($json) ? $json : [] as $fila) {
                if (! is_array($fila)) {
                    continue;
                }
                $ids[] = $fila['cuentacontable_ids'] ?? 0;
                $debes[] = $fila['debeasientos'] ?? 0;
                $haberes[] = $fila['haberasientos'] ?? 0;
            }
        }

        if ($ids !== [] && $this->hayImportesAsiento($debes, $haberes)) {
            return $this->armarLineasAsientoV09($ids, $debes, $haberes);
        }

        if ($movimientoId > 0) {
            $filas = DB::table('asiento as a')
                ->join('asiento_movimiento as am', 'am.asiento_id', '=', 'a.id')
                ->join('cuentacontable as cc', 'cc.id', '=', 'am.cuentacontable_id')
                ->where('a.caja_movimiento_id', $movimientoId)
                ->get(['cc.codigo', 'cc.conceptogasto_id', 'am.monto']);
            $lineas = [];
            foreach ($filas as $fila) {
                $lineas[] = [
                    'codigo' => V::normalizarCodigo((string) $fila->codigo),
                    'conceptogasto_id' => (int) ($fila->conceptogasto_id ?? 0),
                    'monto' => (float) $fila->monto,
                ];
            }

            return $lineas;
        }

        return $ids !== [] ? $this->armarLineasAsientoV09($ids, $debes, $haberes) : [];
    }

    /**
     * @param  list<mixed>  $debes
     * @param  list<mixed>  $haberes
     */
    private function hayImportesAsiento(array $debes, array $haberes): bool
    {
        foreach ([$debes, $haberes] as $importes) {
            foreach ($importes as $importe) {
                if (abs(MontoEsArSupport::parse($importe)) > 0.0001) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<mixed>  $ids
     * @param  list<mixed>  $debes
     * @param  list<mixed>  $haberes
     * @return list<array{codigo: string, conceptogasto_id: int, monto: float}>
     */
    private function armarLineasAsientoV09(array $ids, array $debes, array $haberes): array
    {
        $idsInt = array_values(array_filter(array_map('intval', $ids)));
        if ($idsInt === []) {
            return [];
        }
        $cuentas = DB::table('cuentacontable')->whereIn('id', array_unique($idsInt))
            ->get(['id', 'codigo', 'conceptogasto_id'])
            ->keyBy('id');

        $lineas = [];
        foreach ($ids as $i => $cuentaId) {
            $cuenta = $cuentas[(int) $cuentaId] ?? null;
            if ($cuenta === null) {
                continue;
            }
            $lineas[] = [
                'codigo' => V::normalizarCodigo((string) $cuenta->codigo),
                'conceptogasto_id' => (int) ($cuenta->conceptogasto_id ?? 0),
                'monto' => MontoEsArSupport::parse($debes[$i] ?? 0) - MontoEsArSupport::parse($haberes[$i] ?? 0),
            ];
        }

        return $lineas;
    }

    /**
     * El total de cabecera es readonly y a veces llega en 0 aunque los conceptos tengan importe
     * (tipo sin asiento, preview que no recalcula, reintento con old()). V04 tiene que usar la suma real.
     *
     * @param  list<array{concepto_id: int, monto: float}>  $lineas
     */
    private function totalEfectivo(?float $total, array $lineas): ?float
    {
        $suma = 0.0;
        foreach ($lineas as $linea) {
            $suma += (float) ($linea['monto'] ?? 0);
        }
        $suma = round($suma, 2);
        if (($total === null || abs($total) < 0.005) && abs($suma) >= 0.005) {
            return $suma;
        }

        return $total;
    }

    /**
     * @return list<array{concepto_id: int, monto: float}>
     */
    private function lineasDesdeArrays(array $ids, array $montos): array
    {
        $ids = array_values($ids);
        $montos = array_values($montos);
        $out = [];
        foreach ($ids as $i => $id) {
            if ((int) $id > 0) {
                $out[] = ['concepto_id' => (int) $id, 'monto' => MontoEsArSupport::parse($montos[$i] ?? 0)];
            }
        }

        return $out;
    }

    /**
     * @return list<array{concepto_id: int, monto: float}>
     */
    private function lineasDesdeConceptos(array $conceptos): array
    {
        $out = [];
        foreach ($conceptos as $c) {
            if (is_array($c) && (int) ($c['concepto_ivacompra_id'] ?? 0) > 0) {
                $out[] = ['concepto_id' => (int) $c['concepto_ivacompra_id'], 'monto' => MontoEsArSupport::parse($c['monto'] ?? 0)];
            }
        }

        return $out;
    }

    /**
     * @param  list<array{concepto_id: int, monto: float}>  $lineas
     * @return list<string>
     */
    private function firmaLineas(array $lineas): array
    {
        $firma = [];
        foreach ($lineas as $l) {
            if (abs($l['monto']) > 0.005) {
                $firma[] = $l['concepto_id'].':'.number_format(abs($l['monto']), 2, '.', '');
            }
        }
        sort($firma);

        return $firma;
    }

    private function referencia(mixed $sucursal, mixed $numero): string
    {
        if ((int) $numero <= 0) {
            return '';
        }

        return str_pad((string) (int) $sucursal, 4, '0', STR_PAD_LEFT).'-'.str_pad((string) (int) $numero, 8, '0', STR_PAD_LEFT);
    }

    private function ymd(mixed $fecha): string
    {
        $texto = trim((string) $fecha);
        if ($texto === '') {
            return '';
        }
        try {
            return (str_contains($texto, '/') ? Carbon::createFromFormat('d/m/Y', substr($texto, 0, 10)) : Carbon::parse($texto))->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }

    private function mes(mixed $fecha): string
    {
        $ymd = $this->ymd($fecha instanceof \DateTimeInterface ? $fecha->format('Y-m-d') : $fecha);

        return $ymd === '' ? '' : substr($ymd, 0, 7);
    }
}
