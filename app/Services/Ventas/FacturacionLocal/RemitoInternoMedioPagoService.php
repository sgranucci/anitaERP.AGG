<?php

declare(strict_types=1);

namespace App\Services\Ventas\FacturacionLocal;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Caja_Movimiento_Cuentacaja;
use App\Models\Caja\Cuentacaja;
use App\Models\Ventas\LocalVenta;
use App\Models\Ventas\RemitoInterno;
use App\Models\Ventas\RemitoInternoMedio;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalMedioPresentacionSupport;
use App\Support\Ventas\FacturacionLocal\FacturacionLocalRexUsoCuentacajaSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoEstadosSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoMedioPagoUiSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoNumeracionSupport;
use App\Support\Ventas\FacturacionLocal\RemitoInternoTiposSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cambio de medio de pago en REX confirmados (caja_movimiento + remito_interno_medio).
 * Sin venta, cobranza ni asiento contable.
 */
final class RemitoInternoMedioPagoService
{
    private const TOLERANCIA_MONTO = 0.009;

    /**
     * @return array{
     *   ok: bool,
     *   error?: string,
     *   remito_id?: int,
     *   remito_codigo?: string,
     *   remito_total?: float,
     *   empresa_id?: int,
     *   usocuentacaja_rex_id?: int|null,
     *   cobranzas?: list<array{cobranza_id:int,monto:float,lineas:list<array<string,mixed>>}>,
     *   cuentas_caja?: list<array<string,mixed>>
     * }
     */
    public function datosParaCambio(int $remitoId): array
    {
        $ctx = $this->resolverContexto($remitoId);
        if ($ctx === null) {
            return ['ok' => false, 'error' => 'El remito no es un REX confirmado con cobro en caja.'];
        }

        $bloqueo = $this->evaluarBloqueo($ctx['remito']);
        if ($bloqueo !== null) {
            return ['ok' => false, 'error' => $bloqueo];
        }

        $remito = $ctx['remito'];
        $local = $ctx['local'];
        $empresaId = (int) ($remito->empresa_id ?: ($local->empresa_id ?? 0));
        $lineas = $this->lineasCajaDelRemito($remito);
        if ($lineas->isEmpty()) {
            return ['ok' => false, 'error' => 'El REX no tiene líneas de cobro en caja editables.'];
        }

        $sucursal = RemitoInternoNumeracionSupport::sucursalDesdeLocal($local);
        $codigo = RemitoInternoNumeracionSupport::codigoComprobante(
            RemitoInternoTiposSupport::REX,
            $sucursal,
            (int) $remito->numero
        );

        return [
            'ok' => true,
            'remito_id' => (int) $remito->id,
            'venta_id' => (int) $remito->id,
            'venta_codigo' => $codigo,
            'venta_total' => round((float) $remito->total, 2),
            'remito_codigo' => $codigo,
            'remito_total' => round((float) $remito->total, 2),
            'empresa_id' => $empresaId,
            'usocuentacaja_local_id' => FacturacionLocalRexUsoCuentacajaSupport::resolverId(),
            'usocuentacaja_rex_id' => FacturacionLocalRexUsoCuentacajaSupport::resolverId(),
            'cobranzas' => [[
                'cobranza_id' => (int) $remito->caja_movimiento_id,
                'monto' => round((float) $remito->total, 2),
                'lineas' => $this->armarLineasPayload($lineas),
            ]],
            'cuentas_caja' => $this->listarCuentasRex($local, $empresaId),
        ];
    }

    /**
     * @return array{id:int,codigo:string,nombre:string,moneda_id:int,moneda_abreviatura:?string,error?:string}
     */
    public function cuentaPorCodigo(int $remitoId, string $codigo): array
    {
        $ctx = $this->resolverContexto($remitoId);
        if ($ctx === null) {
            return ['id' => 0, 'error' => 'El remito no es un REX confirmado con cobro en caja.'];
        }

        $local = $ctx['local'];
        $empresaId = (int) ($ctx['remito']->empresa_id ?: ($local->empresa_id ?? 0));
        $codigo = trim($codigo);
        if ($codigo === '') {
            return ['id' => 0, 'error' => 'Indique el código de cuenta de caja.'];
        }

        $permitidas = $this->idsCuentasPermitidas($local, $empresaId);
        if ($permitidas === []) {
            return ['id' => 0, 'error' => 'No hay cuentas de caja habilitadas para cobro REX en este local.'];
        }

        $variantes = array_values(array_unique(array_filter([
            $codigo,
            ltrim($codigo, '0') !== '' ? ltrim($codigo, '0') : null,
        ])));

        $query = Cuentacaja::query()
            ->operativa()
            ->whereIn('id', $permitidas)
            ->whereIn('codigo', $variantes)
            ->with('monedas:id,abreviatura,nombre');

        if ($empresaId > 0) {
            $query->paraEmpresa($empresaId);
        }

        $cuentas = $query->get(['id', 'nombre', 'codigo', 'moneda_id', 'empresa_id']);
        $cuenta = $cuentas->first(fn ($c) => (int) $c->empresa_id === $empresaId)
            ?? $cuentas->first();

        if ($cuenta === null) {
            return [
                'id' => 0,
                'error' => 'No existe cuenta de caja REX del local para ese código.',
            ];
        }

        return [
            'id' => (int) $cuenta->id,
            'codigo' => (string) $cuenta->codigo,
            'nombre' => (string) $cuenta->nombre,
            'moneda_id' => (int) ($cuenta->moneda_id ?? 0),
            'moneda_abreviatura' => $cuenta->monedas->abreviatura ?? null,
            ...$this->presentacionCuenta((string) $cuenta->nombre, (string) $cuenta->codigo),
        ];
    }

    /**
     * @param  list<array{caja_movimiento_cuentacaja_id:int,cuentacaja_id:int,monto?:mixed}>  $cambios
     * @return array{ok:bool,error?:string,mensaje?:string}
     */
    public function aplicarCambio(int $remitoId, array $cambios): array
    {
        if ($cambios === []) {
            return ['ok' => false, 'error' => 'Debe indicar al menos un medio de pago.'];
        }

        $ctx = $this->resolverContexto($remitoId);
        if ($ctx === null) {
            return ['ok' => false, 'error' => 'El remito no es un REX confirmado con cobro en caja.'];
        }

        $bloqueo = $this->evaluarBloqueo($ctx['remito']);
        if ($bloqueo !== null) {
            return ['ok' => false, 'error' => $bloqueo];
        }

        $remito = $ctx['remito'];
        $local = $ctx['local'];
        $totalOriginal = round((float) $remito->total, 2);
        $empresaId = (int) ($remito->empresa_id ?: ($local->empresa_id ?? 0));
        $lineasPermitidas = $this->lineasCajaDelRemito($remito);
        if ($lineasPermitidas->isEmpty()) {
            return ['ok' => false, 'error' => 'No hay líneas de cobro editables para este REX.'];
        }

        $cuentaIdsOk = $this->idsCuentasPermitidas($local, $empresaId);
        $porId = $lineasPermitidas->keyBy('id');

        try {
            DB::transaction(function () use (
                $cambios,
                $porId,
                $empresaId,
                $cuentaIdsOk,
                $remito,
                $totalOriginal,
            ) {
                $medios = RemitoInternoMedio::query()
                    ->where('remito_interno_id', $remito->id)
                    ->orderBy('orden')
                    ->orderBy('id')
                    ->get();
                $mediosYaActualizados = [];

                foreach ($cambios as $cambio) {
                    $lineaId = (int) ($cambio['caja_movimiento_cuentacaja_id'] ?? 0);
                    $nuevaCuentaId = (int) ($cambio['cuentacaja_id'] ?? 0);

                    if ($lineaId <= 0 || $nuevaCuentaId <= 0) {
                        throw new \InvalidArgumentException('Datos de medio de pago incompletos.');
                    }

                    /** @var Caja_Movimiento_Cuentacaja|null $linea */
                    $linea = $porId->get($lineaId);
                    if ($linea === null) {
                        throw new \InvalidArgumentException('La línea de cobro no pertenece a este REX.');
                    }

                    $montoEnviado = $cambio['monto'] ?? null;
                    if ($montoEnviado !== null && abs((float) $montoEnviado - (float) $linea->monto) > self::TOLERANCIA_MONTO) {
                        throw new \InvalidArgumentException('No se puede modificar el monto del cobro del REX.');
                    }

                    if ((int) $linea->cuentacaja_id === $nuevaCuentaId) {
                        continue;
                    }

                    if ($cuentaIdsOk !== [] && ! in_array($nuevaCuentaId, $cuentaIdsOk, true)) {
                        throw new \InvalidArgumentException('La cuenta de caja no está habilitada para cobro REX en este local.');
                    }

                    if (! Cuentacaja::existeParaEmpresa($nuevaCuentaId, $empresaId)) {
                        throw new \InvalidArgumentException('La cuenta de caja seleccionada no es válida para la empresa.');
                    }

                    $nuevaCuenta = Cuentacaja::query()->find($nuevaCuentaId);
                    if ($nuevaCuenta === null) {
                        throw new \InvalidArgumentException('Cuenta de caja inexistente.');
                    }
                    if (! $nuevaCuenta->esOperativa()) {
                        throw new \InvalidArgumentException(Cuentacaja::MENSAJE_NO_OPERATIVA);
                    }

                    if ((int) $nuevaCuenta->moneda_id > 0 && (int) $nuevaCuenta->moneda_id !== (int) $linea->moneda_id) {
                        throw new \InvalidArgumentException('El medio de pago debe mantener la misma moneda.');
                    }

                    $cuentaAnteriorId = (int) $linea->cuentacaja_id;
                    $montoLinea = round((float) $linea->monto, 2);

                    $linea->cuentacaja_id = $nuevaCuentaId;
                    $linea->save();

                    $medioId = $this->actualizarMedioCorrespondiente(
                        $medios,
                        $cuentaAnteriorId,
                        $montoLinea,
                        $nuevaCuentaId,
                        (int) ($nuevaCuenta->moneda_id ?: $linea->moneda_id),
                        $mediosYaActualizados,
                    );
                    if ($medioId > 0) {
                        $mediosYaActualizados[$medioId] = true;
                    }
                }

                $remito->refresh();
                if (abs(round((float) $remito->total, 2) - $totalOriginal) > self::TOLERANCIA_MONTO) {
                    throw new \InvalidArgumentException('El total del REX no puede modificarse.');
                }
            });
        } catch (\InvalidArgumentException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        } catch (\Throwable $e) {
            report($e);

            return ['ok' => false, 'error' => 'No se pudo actualizar el medio de pago del REX.'];
        }

        return ['ok' => true, 'mensaje' => 'Medio de pago del REX actualizado correctamente.'];
    }

    /**
     * @return array{remito:RemitoInterno,local:LocalVenta}|null
     */
    private function resolverContexto(int $remitoId): ?array
    {
        $remito = RemitoInterno::query()
            ->with([
                'localVenta.cuentacajas.monedas',
                'movimientoStock',
                'cajaMovimiento',
                'medios',
            ])
            ->find($remitoId);

        if ($remito === null || ! $remito->localVenta) {
            return null;
        }

        if (RemitoInternoTiposSupport::normalizar((string) $remito->tipo) !== RemitoInternoTiposSupport::REX) {
            return null;
        }

        if ($remito->estado !== RemitoInternoEstadosSupport::CONFIRMADO) {
            return null;
        }

        if ((int) ($remito->caja_movimiento_id ?: 0) <= 0) {
            return null;
        }

        return [
            'remito' => $remito,
            'local' => $remito->localVenta,
        ];
    }

    private function evaluarBloqueo(RemitoInterno $remito): ?string
    {
        $evaluacion = RemitoInternoMedioPagoUiSupport::evaluarTurnoRemito($remito);

        return $evaluacion['permite'] ? null : ($evaluacion['motivo'] ?? 'No se puede modificar el medio de pago.');
    }

    /**
     * @return Collection<int, Caja_Movimiento_Cuentacaja>
     */
    private function lineasCajaDelRemito(RemitoInterno $remito): Collection
    {
        $movId = (int) ($remito->caja_movimiento_id ?: 0);
        if ($movId <= 0) {
            return collect();
        }

        $existe = Caja_Movimiento::query()->whereKey($movId)->exists();
        if (! $existe) {
            return collect();
        }

        return Caja_Movimiento_Cuentacaja::query()
            ->where('caja_movimiento_id', $movId)
            ->with(['cuentacajas.monedas', 'monedas'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, Caja_Movimiento_Cuentacaja>  $lineas
     * @return list<array<string, mixed>>
     */
    private function armarLineasPayload(Collection $lineas): array
    {
        $out = [];
        foreach ($lineas as $cc) {
            $nombre = (string) ($cc->cuentacajas->nombre ?? '');
            $codigo = (string) ($cc->cuentacajas->codigo ?? '');
            $out[] = array_merge([
                'id' => (int) $cc->id,
                'cuentacaja_id' => (int) $cc->cuentacaja_id,
                'codigo' => $codigo,
                'nombre' => $nombre,
                'monto' => round((float) $cc->monto, 2),
                'moneda_id' => (int) ($cc->moneda_id ?? 0),
                'moneda' => (string) ($cc->monedas->abreviatura ?? ''),
            ], $this->presentacionCuenta($nombre, $codigo));
        }

        return $out;
    }

    /**
     * @return list<int>
     */
    private function idsCuentasPermitidas(LocalVenta $local, int $empresaId): array
    {
        return collect($this->listarCuentasRex($local, $empresaId))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Misma lógica de medios rápidos del POS REX.
     *
     * @return list<array<string, mixed>>
     */
    private function listarCuentasRex(LocalVenta $local, int $empresaId): array
    {
        $local->loadMissing(['cuentacajas.monedas']);
        $idsLocal = $local->cuentacajas->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $cuentasRexUso = FacturacionLocalRexUsoCuentacajaSupport::cuentas(
            $empresaId > 0 ? $empresaId : null,
            $idsLocal !== [] ? $idsLocal : null
        );
        if ($cuentasRexUso->isEmpty()) {
            $efectivoId = (int) ($local->cuentacaja_efectivo_id ?? 0);
            if ($efectivoId > 0) {
                $cuentasRexUso = FacturacionLocalRexUsoCuentacajaSupport::cuentas(
                    $empresaId > 0 ? $empresaId : null,
                    null
                )->filter(static fn ($c) => (int) $c->id === $efectivoId)->values();
            }
        }

        $porId = [];
        foreach ($local->cuentacajas->concat($cuentasRexUso) as $c) {
            if (! $c instanceof Cuentacaja || ! $c->esOperativa()) {
                continue;
            }
            if ($empresaId > 0 && ! $c->perteneceAEmpresa($empresaId)) {
                continue;
            }
            $presentacion = FacturacionLocalMedioPresentacionSupport::presentacion(
                (string) $c->nombre,
                (string) $c->codigo,
                (bool) ($c->es_tarjeta ?? false)
            );
            if (! FacturacionLocalRexUsoCuentacajaSupport::esTemaPosPermitido((string) ($presentacion['tema'] ?? ''))) {
                continue;
            }
            $icono = $presentacion['icono'];
            if ($icono === 'fl-icon-mercadopago') {
                $icono = 'gastro-icon-mercadopago';
            }
            $porId[(int) $c->id] = [
                'id' => (int) $c->id,
                'codigo' => (string) $c->codigo,
                'nombre' => (string) $c->nombre,
                'moneda_id' => (int) ($c->moneda_id ?? 0),
                'moneda_abreviatura' => $c->monedas->abreviatura ?? null,
                'icono' => $icono,
                'icono_color' => $presentacion['icono_color'],
                'etiqueta_boton' => $presentacion['etiqueta'],
            ];
        }

        $list = array_values($porId);
        usort($list, static fn (array $a, array $b): int => strcmp((string) $a['codigo'], (string) $b['codigo']));

        return $list;
    }

    /**
     * @param  Collection<int, RemitoInternoMedio>  $medios
     * @param  array<int, bool>  $mediosYaActualizados
     * @return int remito_interno_medio.id actualizado (0 si no hubo match)
     */
    private function actualizarMedioCorrespondiente(
        Collection $medios,
        int $cuentaAnteriorId,
        float $montoLinea,
        int $nuevaCuentaId,
        int $nuevaMonedaId,
        array $mediosYaActualizados = [],
    ): int {
        $candidato = null;
        foreach ($medios as $medio) {
            $medioId = (int) $medio->id;
            if (isset($mediosYaActualizados[$medioId])) {
                continue;
            }
            if ((int) $medio->cuentacaja_id !== $cuentaAnteriorId) {
                continue;
            }
            if (abs(round((float) $medio->monto, 2) - $montoLinea) > self::TOLERANCIA_MONTO) {
                continue;
            }
            $candidato = $medio;
            break;
        }

        if ($candidato === null) {
            // Fallback: misma cuenta aunque el monto no cierre al centavo (cotización).
            foreach ($medios as $medio) {
                $medioId = (int) $medio->id;
                if (isset($mediosYaActualizados[$medioId])) {
                    continue;
                }
                if ((int) $medio->cuentacaja_id === $cuentaAnteriorId) {
                    $candidato = $medio;
                    break;
                }
            }
        }

        if ($candidato === null) {
            return 0;
        }

        $candidato->cuentacaja_id = $nuevaCuentaId;
        if ($nuevaMonedaId > 0) {
            $candidato->moneda_id = $nuevaMonedaId;
        }
        $candidato->save();

        return (int) $candidato->id;
    }

    /**
     * @return array{icono: string, icono_color: string, etiqueta_boton: string}
     */
    private function presentacionCuenta(string $nombre, string $codigo): array
    {
        $presentacion = FacturacionLocalMedioPresentacionSupport::presentacion($nombre, $codigo);
        $icono = $presentacion['icono'];
        if ($icono === 'fl-icon-mercadopago') {
            $icono = 'gastro-icon-mercadopago';
        }

        return [
            'icono' => $icono,
            'icono_color' => $presentacion['icono_color'],
            'etiqueta_boton' => $presentacion['etiqueta'],
        ];
    }
}
