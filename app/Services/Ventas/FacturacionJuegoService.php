<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Models\Caja\Flash\FlashCrown;
use App\Models\Caja\TesoreriaCrownCasinoOnline;
use App\Models\Contable\Asiento;
use App\Models\Contable\Asiento_Movimiento;
use App\Models\Contable\Tipoasiento;
use App\Models\Ventas\FacturacionJuegoSala;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Venta;
use App\Services\Caja\Flash\FlashCrownResultadoAnitaImportService;
use App\Support\Caja\Flash\FlashCrownCalculoSupport;
use App\Support\Caja\Flash\FlashCrownFuenteErpSupport;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\AsientoRepositoryInterface;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Ventas\FacturacionJuegoAsientoSupport;
use App\Support\Ventas\FacturacionJuegoConfigSupport;
use App\Support\Ventas\FacturacionJuegoTipoSupport;
use App\Support\Ventas\FacturacionJuegoTotalesSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/**
 * Generación de comprobantes de resultado de juego (paridad p-resultado.c).
 *
 * Rubros de sala (mesa/slot/ruleta): una factura por sala/día.
 * Rubros online (Del Río / Betsur / Apuestas): una factura por día y rubro,
 * con el win de ese día en casino online (no la columna del flash).
 */
class FacturacionJuegoService
{
    /** @var array<string, array<string, mixed>> */
    private array $winOnlineCache = [];

    public function __construct(
        private readonly CierreSalaExentaEmisionService $exentaEmisionService,
        private readonly AsientoRepositoryInterface $asientoRepository,
        private readonly Asiento_MovimientoRepositoryInterface $asientoMovimientoRepository,
        private readonly FlashCrownResultadoAnitaImportService $anitaImport,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function preview(string $fechaDesde, string $fechaHasta, ?int $salaId = null): array
    {
        $this->assertEntornoCrown();

        $flashes = $this->flashesEnRango($fechaDesde, $fechaHasta, $salaId);
        $filas = [];

        foreach ($flashes as $flash) {
            $cfg = FacturacionJuegoConfigSupport::salaPorSalaId((int) $flash->sala_id);
            foreach (FacturacionJuegoTipoSupport::rubrosSala() as $rubro) {
                $item = $this->armarItemPreview($flash, $rubro, $cfg);
                if ($item !== null) {
                    $filas[] = $item;
                }
            }
        }

        $flashesGlobal = $this->flashesGlobales($fechaDesde, $fechaHasta, $flashes, $salaId);
        $mesesAnita = array_flip($this->mesesConFacturaMensualAnita($fechaDesde, $fechaHasta));
        foreach ($this->cargasOnlineEnRango($fechaDesde, $fechaHasta) as $carga) {
            $fecha = $carga->fecha->toDateString();
            if (isset($mesesAnita[substr($fecha, 0, 7)])) {
                continue;
            }
            $delDia = $flashesGlobal->filter(
                fn (FlashCrown $flash) => Carbon::parse((string) $flash->fecha)->toDateString() === $fecha
            )->values();
            $flashRep = $delDia->first();
            $empresaId = $flashRep !== null
                ? (int) $flashRep->empresa_id
                : (int) $carga->empresa_id;
            foreach (FacturacionJuegoTipoSupport::rubrosOnline() as $rubro) {
                if ($this->onlineYaCubierto($delDia, $fecha, $rubro)) {
                    continue;
                }
                $resultado = $this->winOnlineDelDia($fecha, $rubro);
                if (FacturacionJuegoTotalesSupport::esCero($resultado)) {
                    continue;
                }
                $cfg = FacturacionJuegoConfigSupport::salaParaRubroOnline($rubro);
                $abrev = FacturacionJuegoTipoSupport::abreviaturaParaResultado($rubro, $resultado);
                $faltantes = $cfg
                    ? FacturacionJuegoConfigSupport::faltantesSala($cfg, $rubro)
                    : ['Sin configuración de sala'];
                $filas[] = [
                    'flash_id' => (int) ($flashRep->id ?? 0),
                    'fecha' => $fecha,
                    'sala_id' => 0,
                    'sala_codigo' => 'GLOBAL',
                    'sala_nombre' => 'Online (todas las salas)',
                    'empresa_id' => $empresaId,
                    'rubro' => $rubro,
                    'rubro_label' => FacturacionJuegoTipoSupport::nombreCliente($rubro),
                    'resultado' => $resultado,
                    'monto' => abs($resultado),
                    'tipo' => $abrev,
                    'letra' => FacturacionJuegoTipoSupport::letra(),
                    'sucursal_anita' => FacturacionJuegoTipoSupport::sucursalAnitaParaRubro(
                        $rubro,
                        (int) ($cfg->sucursal_anita ?? 0),
                    ),
                    'faltantes' => $faltantes,
                    'listo' => $faltantes === [],
                    'global_online' => true,
                ];
            }
        }

        usort($filas, static function (array $a, array $b): int {
            return [$a['fecha'], $a['sala_codigo'], $a['rubro']]
                <=> [$b['fecha'], $b['sala_codigo'], $b['rubro']];
        });

        return $filas;
    }

    /**
     * @return array{generados: list<array<string, mixed>>, omitidos: list<array<string, mixed>>, errores: list<string>}
     */
    public function ejecutar(string $fechaDesde, string $fechaHasta, ?int $salaId = null): array
    {
        $this->assertEntornoCrown();

        $generados = [];
        $omitidos = [];
        $errores = [];

        $flashes = $this->flashesEnRango($fechaDesde, $fechaHasta, $salaId);
        $mesesAnita = array_flip($this->mesesConFacturaMensualAnita($fechaDesde, $fechaHasta));
        $mesYaAvisado = [];

        // 1) Online global: una factura por día y rubro, importe del casino online de ese día.
        foreach ($this->cargasOnlineEnRango($fechaDesde, $fechaHasta) as $carga) {
            $fecha = $carga->fecha->toDateString();
            $ym = substr($fecha, 0, 7);
            if (isset($mesesAnita[$ym])) {
                if (! isset($mesYaAvisado[$ym])) {
                    $mesYaAvisado[$ym] = true;
                    $omitidos[] = [
                        'omitido' => true,
                        'fecha' => $fecha,
                        'rubro' => 'online',
                        'motivo' => 'Mes '.$ym.' ya tiene la FOL mensual importada de Anita',
                    ];
                }
                continue;
            }
            try {
                $resultadoDia = DB::transaction(function () use ($fecha, $carga) {
                    $delDia = FlashCrown::query()
                        ->with(['sala:id,codigo,nombre'])
                        ->whereDate('fecha', $fecha)
                        ->lockForUpdate()
                        ->orderBy('sala_id')
                        ->get();

                    $out = ['generados' => [], 'omitidos' => []];
                    $rep = $delDia->first();
                    if ($rep === null) {
                        $rep = new FlashCrown();
                        $rep->empresa_id = (int) $carga->empresa_id;
                        $rep->fecha = $fecha;
                    }

                    foreach (FacturacionJuegoTipoSupport::rubrosOnline() as $rubro) {
                        $item = $this->emitirOnlineGlobalSiCorresponde($delDia, $rep, $rubro);
                        if ($item === null) {
                            continue;
                        }
                        if (! empty($item['omitido'])) {
                            $out['omitidos'][] = $item;
                        } else {
                            $out['generados'][] = $item;
                        }
                    }

                    return $out;
                });
                $generados = array_merge($generados, $resultadoDia['generados']);
                $omitidos = array_merge($omitidos, $resultadoDia['omitidos']);
            } catch (\Throwable $e) {
                $errores[] = 'Online '.$fecha.': '.$e->getMessage();
            }
        }

        // 2) Rubros de sala: por flash.
        foreach ($flashes as $flash) {
            try {
                $resultadoDia = DB::transaction(function () use ($flash) {
                    /** @var FlashCrown $bloqueado */
                    $bloqueado = FlashCrown::query()->whereKey($flash->id)->lockForUpdate()->firstOrFail();
                    $bloqueado->loadMissing(['sala:id,codigo,nombre']);
                    $cfg = FacturacionJuegoConfigSupport::salaPorSalaId((int) $bloqueado->sala_id);
                    if ($cfg === null || ! $cfg->activo) {
                        throw new InvalidArgumentException(
                            'Sala #'.$bloqueado->sala_id.' sin configuración activa de facturación juego.',
                        );
                    }

                    $out = ['generados' => [], 'omitidos' => []];
                    foreach (FacturacionJuegoTipoSupport::rubrosSala() as $rubro) {
                        $item = $this->emitirRubroSiCorresponde($bloqueado, $cfg, $rubro);
                        if ($item === null) {
                            continue;
                        }
                        if (! empty($item['omitido'])) {
                            $out['omitidos'][] = $item;
                        } else {
                            $out['generados'][] = $item;
                        }
                    }

                    return $out;
                });
                $generados = array_merge($generados, $resultadoDia['generados']);
                $omitidos = array_merge($omitidos, $resultadoDia['omitidos']);
            } catch (\Throwable $e) {
                $errores[] = 'Flash #'.$flash->id.' '
                    .Carbon::parse((string) $flash->fecha)->format('d/m/Y')
                    .' sala '.$flash->sala_id.': '.$e->getMessage();
            }
        }

        return compact('generados', 'omitidos', 'errores');
    }

    /**
     * @return Collection<int, FlashCrown>
     */
    private function flashesEnRango(string $fechaDesde, string $fechaHasta, ?int $salaId): Collection
    {
        $q = FlashCrown::query()
            ->with(['sala:id,codigo,nombre', 'empresa:id,nombre'])
            ->whereDate('fecha', '>=', $fechaDesde)
            ->whereDate('fecha', '<=', $fechaHasta)
            ->orderBy('fecha')
            ->orderBy('sala_id');

        if ($salaId !== null && $salaId > 0) {
            $q->where('sala_id', $salaId);
        }

        return $q->get();
    }

    /**
     * Meses del rango que ya tienen la FOL/COL mensual importada de Anita.
     * Esos días no se vuelven a proponer: la factura vieja junta el mes entero.
     *
     * @return list<string> Y-m
     */
    public function mesesConFacturaMensualAnita(string $fechaDesde, string $fechaHasta): array
    {
        $ids = Tipotransaccion::query()
            ->whereIn('abreviatura', ['FOL', 'COL'])
            ->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }

        $desdeMes = Carbon::parse($fechaDesde)->startOfMonth()->toDateString();
        $hastaMes = Carbon::parse($fechaHasta)->endOfMonth()->toDateString();
        $fechas = Venta::query()
            ->whereIn('tipotransaccion_id', $ids)
            ->where('leyenda', 'like', 'Importado Anita%')
            ->whereBetween('fecha', [$desdeMes, $hastaMes])
            ->pluck('fecha');

        $meses = [];
        foreach ($fechas as $fecha) {
            $meses[Carbon::parse((string) $fecha)->format('Y-m')] = true;
        }
        $out = array_keys($meses);
        sort($out);

        return $out;
    }

    /**
     * @return Collection<int, TesoreriaCrownCasinoOnline>
     */
    private function cargasOnlineEnRango(string $fechaDesde, string $fechaHasta): Collection
    {
        return TesoreriaCrownCasinoOnline::query()
            ->whereBetween('fecha', [$fechaDesde, $fechaHasta])
            ->orderBy('fecha')
            ->get();
    }

    /**
     * Online es global: el filtro de sala no recorta los días.
     *
     * @param  Collection<int, FlashCrown>  $flashesFiltrados
     * @return Collection<int, FlashCrown>
     */
    private function flashesGlobales(
        string $fechaDesde,
        string $fechaHasta,
        Collection $flashesFiltrados,
        ?int $salaId,
    ): Collection {
        if ($salaId === null || $salaId <= 0) {
            return $flashesFiltrados;
        }

        return $this->flashesEnRango($fechaDesde, $fechaHasta, null);
    }

    private function winOnlineDelDia(string $fecha, string $rubro): float
    {
        if (! isset($this->winOnlineCache[$fecha])) {
            $this->winOnlineCache[$fecha] = FlashCrownCalculoSupport::valoresOnlineGlobal($fecha);
        }

        return FacturacionJuegoTotalesSupport::resultadoOnlineDesdeValores(
            $this->winOnlineCache[$fecha],
            $rubro,
        );
    }

    /**
     * @param  Collection<int, FlashCrown>  $flashes
     */
    private function onlineYaCubierto(Collection $flashes, string $fecha, string $rubro): bool
    {
        if ($this->onlineYaProcesadoEnFecha($flashes, $fecha, $rubro)) {
            return true;
        }

        $nombre = FacturacionJuegoTipoSupport::nombreCliente($rubro);

        return Venta::query()
            ->whereDate('fecha', $fecha)
            ->where('nombre', $nombre)
            ->where('leyenda', 'like', '%(global)%')
            ->exists();
    }

    /**
     * @param  Collection<int, FlashCrown>  $flashes
     */
    private function onlineYaProcesadoEnFecha(Collection $flashes, string $fecha, string $rubro): bool
    {
        foreach ($flashes as $flash) {
            if (Carbon::parse((string) $flash->fecha)->toDateString() !== $fecha) {
                continue;
            }
            if (FacturacionJuegoTotalesSupport::procesado($flash, $rubro)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function armarItemPreview(FlashCrown $flash, string $rubro, ?FacturacionJuegoSala $cfg): ?array
    {
        if (FacturacionJuegoTotalesSupport::procesado($flash, $rubro)) {
            return null;
        }
        $resultado = FacturacionJuegoTotalesSupport::resultadoRubro($flash, $rubro);
        if (FacturacionJuegoTotalesSupport::esCero($resultado)) {
            return null;
        }

        $abrev = FacturacionJuegoTipoSupport::abreviaturaParaResultado($rubro, $resultado);
        $faltantes = $cfg ? FacturacionJuegoConfigSupport::faltantesSala($cfg, $rubro) : ['Sin configuración de sala'];

        return [
            'flash_id' => (int) $flash->id,
            'fecha' => Carbon::parse((string) $flash->fecha)->toDateString(),
            'sala_id' => (int) $flash->sala_id,
            'sala_codigo' => (string) ($flash->sala->codigo ?? ''),
            'sala_nombre' => (string) ($flash->sala->nombre ?? ''),
            'empresa_id' => (int) $flash->empresa_id,
            'rubro' => $rubro,
            'rubro_label' => FacturacionJuegoTipoSupport::nombreCliente($rubro),
            'resultado' => $resultado,
            'monto' => abs($resultado),
            'tipo' => $abrev,
            'letra' => FacturacionJuegoTipoSupport::letra(),
            'sucursal_anita' => FacturacionJuegoTipoSupport::sucursalAnitaParaRubro(
                $rubro,
                (int) ($cfg->sucursal_anita ?? 0),
            ),
            'faltantes' => $faltantes,
            'listo' => $faltantes === [],
        ];
    }

    /**
     * @param  Collection<int, FlashCrown>  $delDia
     * @return array<string, mixed>|null
     */
    /**
     * Plan de reversión de un rubro ya facturado (venta + asiento ERP + flags flash).
     *
     * @return array{
     *   flash_id: int,
     *   fecha: string,
     *   sala_id: int,
     *   sala_codigo: string,
     *   rubro: string,
     *   rubro_label: string,
     *   global_online: bool,
     *   venta_id: int,
     *   venta_codigo: string,
     *   venta_total: float,
     *   asiento_id: int,
     *   asiento_numero: string,
     *   flashes_a_liberar: list<int>,
     *   reimportar_anita: bool
     * }
     */
    public function planRevertir(int $flashId, string $rubro): array
    {
        $this->assertEntornoCrown();
        $rubro = trim($rubro);
        if (! in_array($rubro, FacturacionJuegoTipoSupport::rubros(), true)) {
            throw new InvalidArgumentException('Rubro inválido: '.$rubro);
        }

        $flash = FlashCrown::query()->with(['sala:id,codigo,nombre'])->find($flashId);
        if ($flash === null) {
            throw new InvalidArgumentException('Flash #'.$flashId.' inexistente.');
        }

        $campos = FacturacionJuegoTipoSupport::camposFlash($rubro);
        if (! FacturacionJuegoTotalesSupport::procesado($flash, $rubro)
            && (int) ($flash->{$campos['venta']} ?? 0) <= 0
            && (int) ($flash->{$campos['asiento']} ?? 0) <= 0
        ) {
            throw new InvalidArgumentException(
                FacturacionJuegoTipoSupport::nombreCliente($rubro).' no está facturado en ese flash.',
            );
        }

        $ventaId = (int) ($flash->{$campos['venta']} ?? 0);
        $asientoId = (int) ($flash->{$campos['asiento']} ?? 0);
        $fecha = Carbon::parse((string) $flash->fecha)->toDateString();
        $globalOnline = FacturacionJuegoTipoSupport::esOnline($rubro);

        $flashesLiberar = collect([$flash]);
        if ($globalOnline && $ventaId > 0) {
            $flashesLiberar = FlashCrown::query()
                ->whereDate('fecha', $fecha)
                ->where($campos['venta'], $ventaId)
                ->orderBy('id')
                ->get();
            if ($flashesLiberar->isEmpty()) {
                $flashesLiberar = collect([$flash]);
            }
        }

        $venta = $ventaId > 0 ? Venta::query()->with('tipotransacciones')->find($ventaId) : null;
        $asiento = $asientoId > 0 ? Asiento::query()->find($asientoId) : null;

        if ($venta !== null) {
            $abrev = strtoupper(trim((string) ($venta->tipotransacciones->abreviatura ?? '')));
            if (! in_array($abrev, FacturacionJuegoTipoSupport::abreviaturasComprobante(), true)) {
                throw new InvalidArgumentException(
                    'La venta #'.$ventaId.' ('.$abrev.') no es un comprobante de facturación juego.',
                );
            }
        }

        return [
            'flash_id' => (int) $flash->id,
            'fecha' => $fecha,
            'sala_id' => (int) $flash->sala_id,
            'sala_codigo' => (string) ($flash->sala->codigo ?? ''),
            'rubro' => $rubro,
            'rubro_label' => FacturacionJuegoTipoSupport::nombreCliente($rubro),
            'global_online' => $globalOnline,
            'venta_id' => $ventaId,
            'venta_codigo' => (string) ($venta->codigo ?? ''),
            'venta_total' => round((float) ($venta->total ?? 0), 2),
            'asiento_id' => $asientoId,
            'asiento_numero' => (string) ($asiento->numeroasiento ?? ''),
            'flashes_a_liberar' => $flashesLiberar->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'reimportar_anita' => ! $globalOnline && FlashCrownFuenteErpSupport::leeAnita($fecha),
        ];
    }

    /**
     * Revierte venta + asiento ERP del rubro y libera proc_* en el/los flash.
     * En rubros de sala, reimporta Anita resultado al flash liberado.
     *
     * @return array<string, mixed>
     */
    public function revertir(int $flashId, string $rubro, bool $reimportarAnita = true): array
    {
        $plan = $this->planRevertir($flashId, $rubro);

        $resultado = DB::transaction(function () use ($plan) {
            $campos = FacturacionJuegoTipoSupport::camposFlash($plan['rubro']);
            $flashes = FlashCrown::query()
                ->whereIn('id', $plan['flashes_a_liberar'])
                ->lockForUpdate()
                ->get();

            if ($flashes->isEmpty()) {
                throw new RuntimeException('No hay flashes para liberar.');
            }

            $asientoId = (int) $plan['asiento_id'];
            if ($asientoId > 0) {
                $this->borrarAsientoErpJuego($asientoId);
            }

            $ventaId = (int) $plan['venta_id'];
            if ($ventaId > 0) {
                $this->exentaEmisionService->anularSiExiste(
                    $ventaId,
                    function ($tipo) {
                        $abrev = strtoupper(trim((string) ($tipo->abreviatura ?? '')));

                        return in_array($abrev, FacturacionJuegoTipoSupport::abreviaturasComprobante(), true);
                    },
                    'facturación juego',
                );
            }

            foreach ($flashes as $flash) {
                $flash->forceFill([
                    $campos['proc'] => ' ',
                    $campos['venta'] => null,
                    $campos['asiento'] => null,
                ])->save();
            }

            return [
                'venta_borrada' => $ventaId,
                'asiento_borrado' => $asientoId,
                'flashes_liberados' => $flashes->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ];
        });

        $import = null;
        if ($reimportarAnita && $plan['reimportar_anita']
            && FlashCrownFuenteErpSupport::leeAnita((string) $plan['fecha'])) {
            $codigo = (string) $plan['sala_codigo'];
            if ($codigo !== '') {
                $planImport = $this->anitaImport->plan(
                    $plan['fecha'],
                    $plan['fecha'],
                    [$codigo],
                    incluirCip: $codigo === 'CIP',
                );
                $import = $this->anitaImport->aplicar($planImport);
            }
        }

        return array_merge($plan, $resultado, [
            'import_anita' => $import,
        ]);
    }

    private function borrarAsientoErpJuego(int $asientoId): void
    {
        $asiento = Asiento::query()->find($asientoId);
        if ($asiento === null) {
            return;
        }

        PeriodoContableCierreSupport::assertOperacionPermitida(
            (int) $asiento->empresa_id,
            Carbon::parse((string) $asiento->fecha)->toDateString(),
            PeriodoContableCierreSupport::ALCANCE_FACTURACION,
            (int) (Auth::id() ?? 0) ?: null,
            [
                'venta_id' => (int) ($asiento->venta_id ?? 0),
            ],
        );

        // Crown: estos asientos se grabaron con omitir_anita; solo se borra ERP.
        EloquentAuditDeleteSupport::each(
            Asiento_Movimiento::query()->where('asiento_id', $asientoId)
        );
        EloquentAuditDeleteSupport::each(
            Asiento::query()->whereKey($asientoId)
        );
    }

    private function emitirOnlineGlobalSiCorresponde(Collection $delDia, FlashCrown $rep, string $rubro): ?array
    {
        $fechaDia = Carbon::parse((string) $rep->fecha)->toDateString();
        if ($this->onlineYaCubierto($delDia, $fechaDia, $rubro)) {
            return null;
        }

        $resultado = $this->winOnlineDelDia($fechaDia, $rubro);
        if (FacturacionJuegoTotalesSupport::esCero($resultado)) {
            return [
                'omitido' => true,
                'flash_id' => (int) $rep->id,
                'rubro' => $rubro,
                'motivo' => 'Monto en cero',
                'global_online' => true,
            ];
        }

        $cfg = FacturacionJuegoConfigSupport::salaParaRubroOnline($rubro);
        if ($cfg === null || ! $cfg->activo) {
            throw new InvalidArgumentException(
                FacturacionJuegoTipoSupport::nombreCliente($rubro).': no hay sala activa con configuración.',
            );
        }
        $faltantes = FacturacionJuegoConfigSupport::faltantesSala($cfg, $rubro);
        if ($faltantes !== []) {
            throw new InvalidArgumentException(
                FacturacionJuegoTipoSupport::nombreCliente($rubro).': falta '.implode(', ', $faltantes),
            );
        }

        $abrev = FacturacionJuegoTipoSupport::abreviaturaParaResultado($rubro, $resultado);
        $tipo = FacturacionJuegoTipoSupport::tipo($abrev);
        $monto = abs($resultado);
        $nombreCliente = FacturacionJuegoTipoSupport::nombreCliente($rubro);
        $sucursalAnita = FacturacionJuegoTipoSupport::sucursalAnitaParaRubro(
            $rubro,
            (int) $cfg->sucursal_anita,
        );
        $leyenda = $nombreCliente.' '.$fechaDia.' — PV '.$sucursalAnita.' (global)';

        $venta = $this->exentaEmisionService->emitir(
            $tipo,
            FacturacionJuegoTipoSupport::letra(),
            $nombreCliente,
            (int) $rep->empresa_id,
            $fechaDia,
            $monto,
            $sucursalAnita,
            $leyenda,
        );

        $conceptoMayor = FacturacionJuegoTipoSupport::conceptoMayor(
            (string) $venta['codigo'],
            $nombreCliente,
        );
        $asientoId = $this->grabarAsiento(
            $rep,
            $cfg,
            $rubro,
            $tipo,
            $monto,
            $fechaDia,
            $conceptoMayor,
            (int) $venta['venta_id'],
        );

        foreach ($delDia as $flash) {
            if ((int) $flash->id <= 0) {
                continue;
            }
            $this->marcarProcesado($flash, $rubro, (int) $venta['venta_id'], $asientoId);
        }

        return [
            'omitido' => false,
            'flash_id' => (int) $rep->id,
            'fecha' => $fechaDia,
            'sala_id' => 0,
            'sala_codigo' => 'GLOBAL',
            'rubro' => $rubro,
            'tipo' => $abrev,
            'monto' => $monto,
            'venta_id' => (int) $venta['venta_id'],
            'codigo' => (string) $venta['codigo'],
            'asiento_id' => $asientoId,
            'global_online' => true,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function emitirRubroSiCorresponde(FlashCrown $flash, FacturacionJuegoSala $cfg, string $rubro): ?array
    {
        if (FacturacionJuegoTotalesSupport::procesado($flash, $rubro)) {
            return null;
        }

        $resultado = FacturacionJuegoTotalesSupport::resultadoRubro($flash, $rubro);
        if (FacturacionJuegoTotalesSupport::esCero($resultado)) {
            return [
                'omitido' => true,
                'flash_id' => (int) $flash->id,
                'rubro' => $rubro,
                'motivo' => 'Monto en cero',
            ];
        }

        $faltantes = FacturacionJuegoConfigSupport::faltantesSala($cfg, $rubro);
        if ($faltantes !== []) {
            throw new InvalidArgumentException(
                FacturacionJuegoTipoSupport::nombreCliente($rubro).': falta '.implode(', ', $faltantes),
            );
        }

        $abrev = FacturacionJuegoTipoSupport::abreviaturaParaResultado($rubro, $resultado);
        $tipo = FacturacionJuegoTipoSupport::tipo($abrev);
        $monto = abs($resultado);
        $fechaDia = Carbon::parse((string) $flash->fecha)->toDateString();
        $nombreCliente = FacturacionJuegoTipoSupport::nombreCliente($rubro);
        $sucursalAnita = FacturacionJuegoTipoSupport::sucursalAnitaParaRubro(
            $rubro,
            (int) $cfg->sucursal_anita,
        );
        $leyenda = $nombreCliente.' '.$fechaDia.' — sala '.(string) ($flash->sala->codigo ?? $flash->sala_id)
            .' PV '.$sucursalAnita;

        $venta = $this->exentaEmisionService->emitir(
            $tipo,
            FacturacionJuegoTipoSupport::letra(),
            $nombreCliente,
            (int) $flash->empresa_id,
            $fechaDia,
            $monto,
            $sucursalAnita,
            $leyenda,
        );

        $conceptoMayor = FacturacionJuegoTipoSupport::conceptoMayor(
            (string) $venta['codigo'],
            $nombreCliente,
        );
        $asientoId = $this->grabarAsiento(
            $flash,
            $cfg,
            $rubro,
            $tipo,
            $monto,
            $fechaDia,
            $conceptoMayor,
            (int) $venta['venta_id'],
        );

        $this->marcarProcesado($flash, $rubro, (int) $venta['venta_id'], $asientoId);

        return [
            'omitido' => false,
            'flash_id' => (int) $flash->id,
            'fecha' => $fechaDia,
            'sala_id' => (int) $flash->sala_id,
            'rubro' => $rubro,
            'tipo' => $abrev,
            'monto' => $monto,
            'venta_id' => (int) $venta['venta_id'],
            'codigo' => (string) $venta['codigo'],
            'asiento_id' => $asientoId,
        ];
    }

    private function grabarAsiento(
        FlashCrown $flash,
        FacturacionJuegoSala $cfg,
        string $rubro,
        $tipo,
        float $monto,
        string $fechaDia,
        string $conceptoMayor,
        int $ventaId,
    ): int {
        $armado = FacturacionJuegoAsientoSupport::armarLineas($cfg, $rubro, $tipo, $monto, $conceptoMayor);
        $tipoAsientoId = $this->resolverTipoAsientoId();
        $payload = FacturacionJuegoAsientoSupport::armarPayloadAsiento(
            $armado['lineas'],
            (int) $flash->empresa_id,
            $fechaDia,
            $conceptoMayor,
            $tipoAsientoId,
        );
        $payload['venta_id'] = $ventaId;

        if (EntornoEmpresaSupport::esCrown()) {
            $payload['omitir_anita'] = true;
        }

        $asiento = $this->asientoRepository->create($payload);
        if ($asiento === 'Error' || $asiento === null) {
            throw new RuntimeException('Error al grabar asiento de facturación juego.');
        }
        $this->asientoMovimientoRepository->create($payload, $asiento->id);

        return (int) $asiento->id;
    }

    private function marcarProcesado(FlashCrown $flash, string $rubro, int $ventaId, int $asientoId): void
    {
        $data = match ($rubro) {
            FacturacionJuegoTipoSupport::RUBRO_MESA => [
                'proc_mesa' => '*',
                'venta_mesa_id' => $ventaId,
                'asiento_mesa_id' => $asientoId,
            ],
            FacturacionJuegoTipoSupport::RUBRO_SLOT => [
                'proc_slot' => '*',
                'venta_slot_id' => $ventaId,
                'asiento_slot_id' => $asientoId,
            ],
            FacturacionJuegoTipoSupport::RUBRO_RULETA_EL => [
                'proc_ruleta_el' => '*',
                'venta_ruleta_el_id' => $ventaId,
                'asiento_ruleta_el_id' => $asientoId,
            ],
            FacturacionJuegoTipoSupport::RUBRO_DEL_RIO => [
                'proc_del_rio' => '*',
                'venta_del_rio_id' => $ventaId,
                'asiento_del_rio_id' => $asientoId,
            ],
            FacturacionJuegoTipoSupport::RUBRO_BETSUR => [
                'proc_betsur' => '*',
                'venta_betsur_id' => $ventaId,
                'asiento_betsur_id' => $asientoId,
            ],
            FacturacionJuegoTipoSupport::RUBRO_APUESTAS => [
                'proc_apuestas' => '*',
                'venta_apuestas_id' => $ventaId,
                'asiento_apuestas_id' => $asientoId,
            ],
            default => throw new InvalidArgumentException('Rubro inválido'),
        };

        $flash->forceFill($data)->save();
    }

    private function resolverTipoAsientoId(): int
    {
        $abrev = strtoupper(trim((string) FacturacionJuegoConfigSupport::parametro()->tipoasiento_abreviatura));
        if ($abrev === '') {
            $abrev = 'VTA';
        }
        $id = (int) (Tipoasiento::query()->where('abreviatura', $abrev)->value('id') ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('Falta tipo de asiento '.$abrev.' para facturación juego.');
        }

        return $id;
    }

    private function assertEntornoCrown(): void
    {
        if (! EntornoEmpresaSupport::esCrown()) {
            throw new RuntimeException('Facturación juego solo corre en entorno CROWN.');
        }
        if (! Schema::hasTable('flash_crown')) {
            throw new RuntimeException('Tabla flash_crown inexistente.');
        }
    }
}
