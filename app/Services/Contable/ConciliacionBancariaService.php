<?php

namespace App\Services\Contable;

use App\Models\Caja\Cheque;
use App\Models\Caja\Cuentacaja;
use App\Models\Caja\InterbankingMovimiento;
use App\Support\Caja\InterbankingSaldoResolverSupport;
use App\Models\Contable\ConciliacionBancariaChequePendiente;
use App\Models\Contable\ConciliacionBancariaEjecucion;
use App\Models\Contable\ConciliacionBancariaEjecucionArchivo;
use App\Models\Contable\ConciliacionBancariaGrupo;
use App\Models\Contable\ConciliacionBancariaGrupoLinea;
use App\Models\Contable\ConciliacionBancariaMarca;
use App\Models\Contable\ConciliacionBancariaPar;
use Illuminate\Http\UploadedFile;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Services\Ai\AiPolicy;
use App\Services\Ai\Skills\AiSkillContext;
use App\Services\Ai\Skills\AiSkillRegistry;
use App\Services\Contable\Ai\SugerirParesConciliacionBancariaSkill;
use App\Support\Ai\AiAgenteEventoDispatcherSupport;
use App\Support\Ai\AiAgenteOperativoSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaAnomaliaSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaAnulacionVinculoSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaClearingDocumentoSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaCodificacionSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaCorridaLockSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMarcaSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaCruceChequesIbSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaExcelReferenciaSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaGastoDocumentoSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaHashSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaKpiSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMatcher;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMovimientoBancoSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaPendienteSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaPendientesCpromaeSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaPeriodoLockSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReclaSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaCanjeLegajoSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReferenciaSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReemplazoEcheqSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaReglasSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaResidualReglaSupport;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaResultadoCache;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaSinConciliarReporteSupport;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaRuntimeSupport;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaSupport;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ConciliacionBancariaService
{
    public function __construct(
        private readonly MayorPlanoCuentaReporteService $mayorPlanoService,
        private readonly AiSkillRegistry $skillRegistry,
        private readonly AiPolicy $aiPolicy,
    ) {
    }

    /**
        * @param  array{pendientes_excel?: string, persistir_pendientes?: bool, omitir_lock?: bool, fecha_hasta?: string}  $opciones
     * @return array<string, mixed>
     */
    public function ejecutar(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?int $usuarioId = null,
        bool $persistirPares = true,
        array $opciones = [],
    ): array {
        if ($opciones['omitir_corrida_lock'] ?? false) {
            return $this->ejecutarSinCorridaLock(
                $empresaId,
                $cuentacajaId,
                $mes,
                $anio,
                $usuarioId,
                $persistirPares,
                $opciones,
            );
        }

        return ConciliacionBancariaCorridaLockSupport::ejecutar(
            $empresaId,
            $cuentacajaId,
            $mes,
            $anio,
            fn () => $this->ejecutarSinCorridaLock(
                $empresaId,
                $cuentacajaId,
                $mes,
                $anio,
                $usuarioId,
                $persistirPares,
                $opciones,
            ),
        );
    }

    /**
     * @param  array{pendientes_excel?: string, persistir_pendientes?: bool, omitir_lock?: bool, omitir_corrida_lock?: bool, fecha_hasta?: string}  $opciones
     * @return array<string, mixed>
     */
    private function ejecutarSinCorridaLock(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?int $usuarioId = null,
        bool $persistirPares = true,
        array $opciones = [],
    ): array {
        MayorPlanoCuentaRuntimeSupport::elevarLimites();

        if (! ($opciones['omitir_lock'] ?? false)) {
            ConciliacionBancariaPeriodoLockSupport::assertEditable(
                $empresaId,
                $cuentacajaId,
                $mes,
                $anio,
                $usuarioId,
            );
        }

        $cuentacaja = Cuentacaja::query()
            ->with(['cuentacontables', 'empresas', 'bancos'])
            ->findOrFail($cuentacajaId);

        if (! $cuentacaja->perteneceAEmpresa($empresaId)) {
            throw new RuntimeException('La cuenta de caja no pertenece a la empresa indicada.');
        }

        $cuentaInterbanking = trim((string) ($cuentacaja->cuenta_interbanking ?? ''));
        if ($cuentaInterbanking === '') {
            throw new RuntimeException('La cuenta de caja no tiene configurada la cuenta Interbanking.');
        }

        $cuentaContable = $cuentacaja->cuentacontables;
        if (! $cuentaContable) {
            throw new RuntimeException('La cuenta de caja no tiene cuenta contable asociada.');
        }

        $codigoCuenta = MayorPlanoCuentaSupport::parsearCodigoCuenta((string) $cuentaContable->codigo);
        if ($codigoCuenta <= 0) {
            throw new RuntimeException('Código de cuenta contable inválido.');
        }

        $fechaDesde = Carbon::createFromDate($anio, $mes, 1)->startOfDay();
        $finMes = $fechaDesde->copy()->endOfMonth();
        $fechaHasta = $this->acotarFechaHasta($fechaDesde, $finMes, $opciones['fecha_hasta'] ?? null);
        $corteAntesDeFinDeMes = $fechaHasta->toDateString() < $finMes->toDateString();

        $filtrosMayor = [
            'empresa_ids' => [$empresaId],
            'moneda_id' => (int) ($cuentacaja->moneda_id ?? 1),
            'modo_periodo' => $corteAntesDeFinDeMes ? 'rango' : 'mes',
            'mes' => $mes,
            'anio' => $anio,
            'fecha_desde' => $corteAntesDeFinDeMes ? $fechaDesde->toDateString() : '',
            'fecha_hasta' => $corteAntesDeFinDeMes ? $fechaHasta->toDateString() : '',
            'solo_moneda_origen' => false,
            'incluye_subdiario' => true,
            'modo_inclusion_asientos' => 'sin_cierre_ni_inflacion',
            'cuenta_desde' => $codigoCuenta,
            'cuenta_hasta' => $codigoCuenta,
            'filtro_texto' => '',
        ];

        $resultadoMayor = $this->mayorPlanoService->generarDesdeFiltros($filtrosMayor);
        $filasMayor = $this->mayorPlanoService->aplanarFilas($resultadoMayor, [], false);
        $contablesPeriodo = $this->extraerMovimientosContables($filasMayor, $cuentacajaId);

        // Histórico: desde cobertura IB (o 18 meses) — desde 2000 provoca OOM y no hay extracto para matchear.
        // Se mantienen cheques previos a IB como pendientes de carátula (estilo Excel Contaduría).
        $fechaMinIb = $this->resolverFechaMinimaInterbanking($empresaId, $cuentaInterbanking);
        $diasCheque = ConciliacionBancariaReglasSupport::diasToleranciaFechaCheque();
        $lookbackMeses = ConciliacionBancariaReglasSupport::historicoLookbackMeses();
        $fechaDesdeHistorico = $fechaDesde->copy()->subMonths($lookbackMeses)->startOfDay();
        if ($fechaMinIb) {
            $desdeIb = $fechaMinIb->copy()->subDays($diasCheque)->startOfDay();
            if ($desdeIb->lt($fechaDesdeHistorico)) {
                $fechaDesdeHistorico = $desdeIb;
            }
        }
        @ini_set('memory_limit', (string) config('conciliacion_bancaria.memory_limit', '2048M'));

        $filtrosHistorico = $filtrosMayor;
        $filtrosHistorico['modo_periodo'] = 'rango';
        $filtrosHistorico['fecha_desde'] = $fechaDesdeHistorico->toDateString();
        $filtrosHistorico['fecha_hasta'] = $fechaHasta->copy()->subMonth()->endOfMonth()->format('Y-m-d');
        if ($filtrosHistorico['fecha_hasta'] < $filtrosHistorico['fecha_desde']) {
            $filtrosHistorico['fecha_hasta'] = $fechaDesde->copy()->subDay()->toDateString();
        }

        $contablesHistoricos = [];
        if ($filtrosHistorico['fecha_hasta'] >= $filtrosHistorico['fecha_desde']) {
            $resHist = $this->mayorPlanoService->generarDesdeFiltros($filtrosHistorico);
            $filasHist = $this->mayorPlanoService->aplanarFilas($resHist, [], false);
            $contablesHistoricos = $this->extraerMovimientosContables($filasHist, $cuentacajaId);
        }

        $movimientosBanco = $this->cargarMovimientosInterbanking(
            $empresaId,
            $cuentaInterbanking,
            $fechaDesde,
            $fechaHasta,
            $cuentacajaId,
        );

        $movimientosBancoHistoricos = $this->cargarMovimientosInterbanking(
            $empresaId,
            $cuentaInterbanking,
            $fechaDesdeHistorico,
            $fechaDesde->copy()->subDay(),
            $cuentacajaId,
        );

        $hashesPrevios = $this->hashesConciliadosCuenta($empresaId, $cuentacajaId);
        $hashContConc = $hashesPrevios['contables'];
        $hashBancoConc = $hashesPrevios['banco'];

        // Conteos previos al persistir esta corrida (evita doble conteo en total/KPI).
        $paresPreviosCount = ConciliacionBancariaPar::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->count();
        $paresPreviosMesCount = ConciliacionBancariaPar::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereMonth('fecha_contable', $mes)
            ->whereYear('fecha_contable', $anio)
            ->count();
        $gruposAutoMesPrevios = ConciliacionBancariaGrupo::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereMonth('conciliado_at', $mes)
            ->whereYear('conciliado_at', $anio)
            ->where('modo', 'like', 'auto%')
            ->count();
        $gruposManualMesPrevios = ConciliacionBancariaGrupo::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereMonth('conciliado_at', $mes)
            ->whereYear('conciliado_at', $anio)
            ->where(function ($q) {
                $q->where('modo', 'not like', 'auto%')->orWhereNull('modo');
            })
            ->count();

        $todosContables = array_merge($contablesHistoricos, $contablesPeriodo);
        $todosBanco = array_merge($movimientosBancoHistoricos, $movimientosBanco);

        $matchPeriodo = ConciliacionBancariaMatcher::emparejar(
            $contablesPeriodo,
            $movimientosBanco,
            $hashContConc,
            $hashBancoConc,
        );

        $matchHistorico = ConciliacionBancariaMatcher::emparejar(
            $contablesHistoricos,
            $movimientosBancoHistoricos,
            $hashContConc,
            $hashBancoConc,
        );

        $nuevosPares = array_merge($matchPeriodo['pares'], $matchHistorico['pares']);
        $nuevosGrupos = array_merge($matchPeriodo['grupos'] ?? [], $matchHistorico['grupos'] ?? []);

        if ($persistirPares && $nuevosPares !== []) {
            $this->persistirPares($empresaId, $cuentacajaId, $nuevosPares, $usuarioId);
            foreach ($nuevosPares as $par) {
                $hashContConc[(string) $par['contable']['hash']] = true;
                $hashBancoConc[(string) $par['banco']['hash']] = true;
            }
        }
        if ($persistirPares && $nuevosGrupos !== []) {
            $this->persistirGruposAuto($empresaId, $cuentacajaId, $nuevosGrupos, $usuarioId);
            foreach ($nuevosGrupos as $grupo) {
                foreach ($grupo['contables'] ?? [] as $c) {
                    $hashContConc[(string) ($c['hash'] ?? '')] = true;
                }
                foreach ($grupo['bancos'] ?? [] as $b) {
                    $hashBancoConc[(string) ($b['hash'] ?? '')] = true;
                }
            }
        }

        $pendientesContables = ConciliacionBancariaMatcher::emparejar(
            $todosContables,
            $todosBanco,
            $hashContConc,
            $hashBancoConc,
        )['contables_pendientes'];

        $pendientesBanco = ConciliacionBancariaMatcher::emparejar(
            $todosContables,
            $todosBanco,
            $hashContConc,
            $hashBancoConc,
        )['banco_pendientes'];

        $partPend = ConciliacionBancariaPendienteSupport::particionarContables(
            $pendientesContables,
            $fechaMinIb?->copy()->subDays($diasCheque),
        );
        $partBanco = ConciliacionBancariaPendienteSupport::particionarBanco($pendientesBanco);
        $filasAnulasCheque = ConciliacionBancariaPendienteSupport::filasAnulasParaPendientesCheques(
            $pendientesContables,
        );

        // Con Excel de Contaduría: esa solapa es el stock del mes cerrado.
        // Sin Excel: snapshot del mes anterior más los emitidos en el ERP desde ese cierre.
        $armPendientes = $this->armarPendientesCpromae(
            (string) $cuentacaja->codigo,
            $empresaId,
            $cuentacajaId,
            $fechaHasta,
            $pendientesContables,
            $opciones,
        );
        $armPendientes = $this->aplicarReclaCheques(
            $armPendientes,
            (int) $cuentaContable->id,
            $fechaHasta,
        );
        // Firmado carátula (cheques restan): -neto (stock − RECLA, o F.Dev del mes hasta mayo).
        // ANULA de cheque ya conciliado (solo ANULA pendiente del Ch:) suma el Debe al ajuste.
        $sumaAnulasCheque = ConciliacionBancariaPendienteSupport::sumaAnulasChequeParaCaratula(
            $pendientesContables,
        );
        $sumaPendContCaratula = round(
            -1 * (float) $armPendientes['suma_caratula'] + $sumaAnulasCheque,
            2,
        );
        $filasBancoCaratula = $partBanco['caratula'];
        $sumaPendBancoCaratula = $partBanco['suma_caratula'];
        if (array_key_exists('suma_banco_excel', $armPendientes)) {
            $sumaPendBancoCaratula = (float) $armPendientes['suma_banco_excel'];
            $filasBancoCaratula = $armPendientes['filas_banco_excel'] ?? [];
        }

        $saldoBanco = $this->resolverSaldoBanco($empresaId, $cuentaInterbanking, $fechaHasta);
        $saldoContable = $this->resolverSaldoContable($resultadoMayor, $codigoCuenta);

        $saldoBancoAjustado = round($saldoBanco + $sumaPendContCaratula - $sumaPendBancoCaratula, 2);
        $diferencia = round($saldoContable - $saldoBancoAjustado, 2);

        $codigosSaldoExcel = $this->resolverCodigosSaldoExcel(
            $empresaId,
            $cuentacajaId,
            $mes,
            $anio,
            $opciones,
        );

        $gastosResumen = ConciliacionBancariaCodificacionSupport::resumirGastosDiarios(
            $movimientosBanco,
            $codigosSaldoExcel,
        );

        $saldoInicialPeriodo = $this->resolverSaldoBanco(
            $empresaId,
            $cuentaInterbanking,
            $fechaDesde->copy()->subDay(),
        );
        $bancoProcesado = ConciliacionBancariaMovimientoBancoSupport::procesarListado(
            $movimientosBanco,
            $saldoInicialPeriodo,
            $codigosSaldoExcel,
        );

        $caratula = $this->armarCaratula(
            $cuentacaja,
            $cuentaContable,
            $fechaHasta,
            $saldoBanco,
            $sumaPendContCaratula,
            $sumaPendBancoCaratula,
            $saldoBancoAjustado,
            $saldoContable,
            $diferencia,
        );
        $caratula['cheques_modo'] = (string) ($armPendientes['fuente'] ?? 'cpromae');
        $caratula['cheques_pendientes_n'] = count($armPendientes['pendientes'] ?? []);
        $caratula['cheques_caratula_n'] = count($armPendientes['caratula'] ?? []);

        $resultado = [
            'empresa_id' => $empresaId,
            'cuentacaja' => $cuentacaja,
            'cuenta_contable' => $cuentaContable,
            'mes' => $mes,
            'anio' => $anio,
            'fecha_desde' => $fechaDesde->toDateString(),
            'fecha_hasta' => $fechaHasta->toDateString(),
            'mayor' => $filasMayor,
            'movimientos_banco' => $movimientosBanco,
            'movimientos_extracto' => $bancoProcesado['extracto'],
            'movimientos_saldo' => $bancoProcesado['saldo'],
            'saldo_inicial_periodo' => $bancoProcesado['saldo_inicial'],
            'saldo_final_periodo' => $bancoProcesado['saldo_final'],
            'pares_nuevos' => $nuevosPares,
            'pares_conciliados_total' => $paresPreviosCount + count($nuevosPares),
            'pendientes_contables' => $pendientesContables,
            'pendientes_contables_cheques' => $partPend['cheques'],
            'pendientes_contables_anulas' => $partPend['anulas'] ?? [],
            'pendientes_contables_otros' => $partPend['otros'],
            'pendientes_cheques_cpromae' => $armPendientes['pendientes'],
            'pendientes_cheques_anulas' => $filasAnulasCheque,
            'pendientes_cheques_caratula' => $armPendientes['caratula'],
            'pendientes_cheques_fuente' => $armPendientes['fuente'],
            'suma_pendientes_cheques' => $armPendientes['suma_pendientes'],
            'suma_pendientes_cheques_caratula' => $armPendientes['suma_caratula'],
            'pendientes_banco' => $pendientesBanco,
            'pendientes_banco_creditos' => $partBanco['creditos'],
            'pendientes_banco_debitos' => $partBanco['debitos'],
            'pendientes_banco_caratula' => $filasBancoCaratula,
            'saldo_banco' => $saldoBanco,
            'saldo_contable' => $saldoContable,
            'suma_pendientes_contables' => $sumaPendContCaratula,
            'suma_pendientes_contables_otros' => $partPend['suma_otros'],
            'suma_anulas_cheque_caratula' => $sumaAnulasCheque,
            'suma_pendientes_banco' => $sumaPendBancoCaratula,
            'suma_pendientes_banco_creditos' => $partBanco['suma_creditos'],
            'suma_pendientes_banco_debitos' => $partBanco['suma_debitos'],
            'saldo_banco_ajustado' => $saldoBancoAjustado,
            'diferencia' => $diferencia,
            'gastos_resumen' => $gastosResumen,
            'codigos_saldo_excel' => $codigosSaldoExcel,
            'documento_gastos' => ConciliacionBancariaGastoDocumentoSupport::armar(
                $movimientosBanco,
                $empresaId,
                $cuentacaja,
                $mes,
                $anio,
                $codigosSaldoExcel,
            ),
            'cruce_cheques_ib' => ConciliacionBancariaCruceChequesIbSupport::armar(
                $empresaId,
                $cuentacajaId,
                $movimientosBanco,
            ),
            'caratula' => $caratula,
            'residuales' => ConciliacionBancariaResidualReglaSupport::clasificarPendientes($pendientesBanco),
        ];

        // Las solapas muestran lo mismo que el módulo (cruces, grupos y marcas de conciliado).
        // Con Excel de Contaduría (flujo de comparación) se conserva el armado histórico.
        $alinearModulo = ($opciones['alinear_modulo'] ?? true)
            && trim((string) ($opciones['pendientes_excel'] ?? '')) === '';
        if ($alinearModulo) {
            $resultado = $this->alinearResultadoConModulo($resultado);
        }
        $pendientesContablesKpi = $resultado['pendientes_erp_modulo'] ?? $pendientesContables;
        $pendientesBancoKpi = $resultado['pendientes_banco'] ?? $pendientesBanco;
        $saldoContableEjec = (float) ($resultado['saldo_contable'] ?? $saldoContable);
        $diferenciaEjec = (float) ($resultado['diferencia'] ?? $diferencia);

        $kpi = ConciliacionBancariaKpiSupport::desdeCorrida(
            $nuevosPares,
            $pendientesContablesKpi,
            $pendientesBancoKpi,
            $paresPreviosMesCount,
            $gruposAutoMesPrevios,
            $gruposManualMesPrevios,
        );
        $kpi['agenda_interbanking_cerrada'] = ConciliacionBancariaPeriodoLockSupport::estaMesCerradoEnAgenda(
            $empresaId,
            $mes,
            $anio,
        );

        $ejecucion = ConciliacionBancariaEjecucion::query()->create([
            'empresa_id' => $empresaId,
            'cuentacaja_id' => $cuentacajaId,
            'mes' => $mes,
            'anio' => $anio,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            'saldo_banco' => $saldoBanco,
            'saldo_contable' => $saldoContableEjec,
            'diferencia' => $diferenciaEjec,
            'resumen_json' => [
                'pares_nuevos' => count($nuevosPares),
                'pendientes_contables' => count($pendientesContablesKpi),
                'pendientes_banco' => count($pendientesBancoKpi),
                'pendientes_cheques_cpromae' => count($resultado['pendientes_cheques_cpromae'] ?? $armPendientes['pendientes']),
                'pendientes_cheques_caratula' => count($resultado['pendientes_cheques_caratula'] ?? $armPendientes['caratula']),
                'pendientes_cheques_fuente' => $resultado['pendientes_cheques_fuente'] ?? $armPendientes['fuente'],
                'suma_cheques_caratula' => $armPendientes['suma_caratula'],
                'recla_cheques' => $armPendientes['recla_cheques'] ?? null,
                'altas_cheques_erp' => $armPendientes['altas_cheques_erp'] ?? 0,
                'codigos_saldo_excel' => $codigosSaldoExcel,
                'gastos_resumen' => $gastosResumen,
            ],
            'kpi_json' => $kpi,
            'usuario_id' => $usuarioId,
        ]);
        $resultado['ejecucion_id'] = $ejecucion->id;
        $resultado['kpi'] = $kpi;

        // Persistir cheques aunque no se graben pares (p. ej. export): si no, la
        // ejecución queda sin snapshot y envenena la próxima semilla de carátula.
        if ($opciones['persistir_pendientes'] ?? true) {
            $this->persistirPendientesCheques(
                (int) $ejecucion->id,
                $empresaId,
                $cuentacajaId,
                $armPendientes['pendientes'],
            );
        }

        $resultado = $this->enriquecerConGobernanzaIa($resultado, $empresaId, $cuentacajaId, $mes, $anio);
        ConciliacionBancariaResultadoCache::guardar($empresaId, $cuentacajaId, $mes, $anio, $resultado);

        return $resultado;
    }

    /**
     * Movimientos del mes para la pantalla partida. No graba pares ni una ejecución.
     *
     * @return array{contables: list<array<string, mixed>>, banco: list<array<string, mixed>>, pares: list<array<string, mixed>>, anteriores: list<array<string, mixed>>}
     */
    public function tableroManual(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        bool $incluirAnteriores = false,
        ?string $fechaDia = null,
    ): array {
        // "Incluir anteriores" trae pendientes de meses previos de ambos lados: ERP (mayor/cheques) y banco (extracto sin conciliar).
        $t = $this->tableroManualCrudo($empresaId, $cuentacajaId, $mes, $anio, $incluirAnteriores, $fechaDia, $incluirAnteriores);
        $t['contables'] = ConciliacionBancariaAnulacionVinculoSupport::enriquecerContables($t['contables']);

        $nrosCheque = [];
        foreach ($t['contables'] as $mov) {
            $n = ConciliacionBancariaReferenciaSupport::extraerChequeParaAnulacion($mov);
            if ($n !== null) {
                $nrosCheque[] = $n;
            }
        }
        $mapaVigente = ConciliacionBancariaReferenciaSupport::mapaChequeVigentePorCanje(
            $nrosCheque,
            $empresaId,
            $cuentacajaId,
        );

        $t['contables'] = $this->sumarOriginalesDeCanje(
            $t['contables'],
            $empresaId,
            $cuentacajaId,
            $mes,
            $anio,
        );
        $t['contables'] = array_map(
            fn (array $mov) => $this->filaTableroContable($mov, $mapaVigente),
            $t['contables'],
        );
        $t['banco'] = array_map(fn (array $mov) => $this->filaTableroBanco($mov), $t['banco']);
        $t['canje_alias'] = $mapaVigente;
        $hashesBanco = [];
        foreach ($t['hashes_banco'] ?? [] as $hashBanco) {
            $hashesBanco[(string) $hashBanco] = true;
        }
        $legajo = ConciliacionBancariaCanjeLegajoSupport::anotar(
            $t['contables'],
            $t['banco'],
            $mapaVigente,
            $hashesBanco,
        );
        $t['contables'] = $legajo['contables'];
        $t['banco'] = $legajo['banco'];

        return $t;
    }

    /**
     * Mismo tablero que la pantalla, con los movimientos del mayor y del banco tal como salen de la fuente.
     * Lo usan la pantalla (mapeada) y el reporte «sin conciliar», para que ambos muestren lo mismo.
     *
     * @return array<string, mixed>
     */
    private function tableroManualCrudo(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        bool $incluirAnteriores = false,
        ?string $fechaDia = null,
        bool $incluirBancoAnterior = false,
    ): array {
        MayorPlanoCuentaRuntimeSupport::elevarLimites();

        $cuentacaja = Cuentacaja::query()->with('cuentacontables')->findOrFail($cuentacajaId);
        if (! $cuentacaja->perteneceAEmpresa($empresaId)) {
            throw new RuntimeException('La cuenta de caja no pertenece a la empresa indicada.');
        }

        $cuentaInterbanking = trim((string) ($cuentacaja->cuenta_interbanking ?? ''));
        if ($cuentaInterbanking === '') {
            // Bancos sin Interbanking: extracto CSV/OFX/Excel usa cuenta sintética EXT-{codigo}.
            $cuentaInterbanking = self::cuentaExtractoExterno((string) ($cuentacaja->codigo ?? ''));
        }

        $cuentaContable = $cuentacaja->cuentacontables;
        if (! $cuentaContable) {
            throw new RuntimeException('La cuenta de caja no tiene cuenta contable asociada.');
        }

        $codigoCuenta = MayorPlanoCuentaSupport::parsearCodigoCuenta((string) $cuentaContable->codigo);
        if ($codigoCuenta <= 0) {
            throw new RuntimeException('Código de cuenta contable inválido.');
        }

        $fechaDesde = Carbon::createFromDate($anio, $mes, 1)->startOfDay();
        $fechaHasta = $fechaDesde->copy()->endOfMonth();

        $resultadoMayor = $this->mayorPlanoService->generarDesdeFiltros([
            'empresa_ids' => [$empresaId],
            'moneda_id' => (int) ($cuentacaja->moneda_id ?? 1),
            'modo_periodo' => 'mes',
            'mes' => $mes,
            'anio' => $anio,
            'fecha_desde' => '',
            'fecha_hasta' => '',
            'solo_moneda_origen' => false,
            'incluye_subdiario' => true,
            'modo_inclusion_asientos' => 'sin_cierre_ni_inflacion',
            'cuenta_desde' => $codigoCuenta,
            'cuenta_hasta' => $codigoCuenta,
            'filtro_texto' => '',
        ]);
        $contables = $this->extraerMovimientosContables(
            $this->mayorPlanoService->aplanarFilas($resultadoMayor, [], false),
            $cuentacajaId,
        );
        $banco = $this->cargarMovimientosInterbanking(
            $empresaId,
            $cuentaInterbanking,
            $fechaDesde,
            $fechaHasta,
            $cuentacajaId,
        );

        $fechaDiaNorm = null;
        if ($fechaDia !== null && trim($fechaDia) !== '') {
            try {
                $fechaDiaNorm = Carbon::parse($fechaDia)->toDateString();
            } catch (\Throwable) {
                $fechaDiaNorm = null;
            }
        }
        if ($fechaDiaNorm !== null
            && ($fechaDiaNorm < $fechaDesde->toDateString() || $fechaDiaNorm > $fechaHasta->toDateString())
        ) {
            $extra = $this->cargarMovimientosInterbanking(
                $empresaId,
                $cuentaInterbanking,
                Carbon::parse($fechaDiaNorm)->startOfDay(),
                Carbon::parse($fechaDiaNorm)->endOfDay(),
                $cuentacajaId,
            );
            $vistos = [];
            foreach ($banco as $mov) {
                $vistos[(string) ($mov['hash'] ?? '')] = true;
            }
            foreach ($extra as $mov) {
                $h = (string) ($mov['hash'] ?? '');
                if ($h === '' || isset($vistos[$h])) {
                    continue;
                }
                $mov['fecha_extra'] = true;
                $banco[] = $mov;
                $vistos[$h] = true;
            }
        }

        $pares = ConciliacionBancariaPar::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where(function ($q) use ($fechaDesde, $fechaHasta): void {
                $q->whereBetween('fecha_contable', [$fechaDesde->toDateString(), $fechaHasta->toDateString()])
                    ->orWhereBetween('fecha_banco', [$fechaDesde->toDateString(), $fechaHasta->toDateString()]);
            })
            ->orderByDesc('id')
            ->limit(3000)
            ->get();

        $grupos = ConciliacionBancariaGrupo::query()
            ->with('lineas')
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where(function ($q) use ($fechaDesde, $fechaHasta): void {
                $q->whereHas('lineas', function ($lq) use ($fechaDesde, $fechaHasta): void {
                    $lq->whereBetween('fecha', [$fechaDesde->toDateString(), $fechaHasta->toDateString()]);
                })->orWhereBetween('conciliado_at', [
                    $fechaDesde->copy()->startOfDay(),
                    $fechaHasta->copy()->endOfDay(),
                ]);
            })
            ->orderByDesc('id')
            ->limit(1000)
            ->get();

        $hashesGlobal = $this->hashesConciliadosCuenta($empresaId, $cuentacajaId);
        $hashesContablesMes = [];
        foreach ($contables as $mov) {
            $hashesContablesMes[(string) ($mov['hash'] ?? '')] = true;
        }

        $anteriores = [];
        $ventanaDesde = null;
        if ($incluirAnteriores) {
            $vistosAnt = [];
            $agregarAnterior = function (array $mov) use (&$anteriores, &$vistosAnt, $hashesContablesMes, $hashesGlobal): void {
                if (count($anteriores) >= 800) {
                    return;
                }
                $hash = (string) ($mov['hash'] ?? '');
                if ($hash === ''
                    || isset($vistosAnt[$hash])
                    || isset($hashesContablesMes[$hash])
                    || isset($hashesGlobal['contables'][$hash])
                ) {
                    return;
                }
                $mov['anterior'] = true;
                $anteriores[] = $mov;
                $vistosAnt[$hash] = true;
            };

            // Fuente de verdad: mayor de meses previos (el cache a veces omite cheques
            // ya “debitados” en ERP aunque todavía no haya par de conciliación).
            $fechaMinIb = $this->resolverFechaMinimaInterbanking($empresaId, $cuentaInterbanking);
            $diasCheque = ConciliacionBancariaReglasSupport::diasToleranciaFechaCheque();
            $lookbackMeses = ConciliacionBancariaReglasSupport::historicoLookbackMeses();
            $fechaDesdeHistorico = $fechaDesde->copy()->subMonths($lookbackMeses)->startOfDay();
            if ($fechaMinIb) {
                $desdeIb = $fechaMinIb->copy()->subDays($diasCheque)->startOfDay();
                if ($desdeIb->lt($fechaDesdeHistorico)) {
                    $fechaDesdeHistorico = $desdeIb;
                }
            }
            $ventanaDesde = $fechaDesdeHistorico->toDateString();
            $fechaHastaHistorico = $fechaDesde->copy()->subDay()->endOfDay();
            if ($fechaHastaHistorico->gte($fechaDesdeHistorico)) {
                $resHist = $this->mayorPlanoService->generarDesdeFiltros([
                    'empresa_ids' => [$empresaId],
                    'moneda_id' => (int) ($cuentacaja->moneda_id ?? 1),
                    'modo_periodo' => 'rango',
                    'mes' => $mes,
                    'anio' => $anio,
                    'fecha_desde' => $fechaDesdeHistorico->toDateString(),
                    'fecha_hasta' => $fechaHastaHistorico->toDateString(),
                    'solo_moneda_origen' => false,
                    'incluye_subdiario' => true,
                    'modo_inclusion_asientos' => 'sin_cierre_ni_inflacion',
                    'cuenta_desde' => $codigoCuenta,
                    'cuenta_hasta' => $codigoCuenta,
                    'filtro_texto' => '',
                ]);
                $hist = $this->extraerMovimientosContables(
                    $this->mayorPlanoService->aplanarFilas($resHist, [], false),
                    $cuentacajaId,
                );
                usort($hist, static function (array $a, array $b): int {
                    return strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? ''));
                });
                foreach ($hist as $mov) {
                    $agregarAnterior($mov);
                }
            }

            $cache = ConciliacionBancariaResultadoCache::leer($empresaId, $cuentacajaId, $mes, $anio, 7200);
            foreach (array_merge(
                $cache['pendientes_contables_cheques'] ?? [],
                $cache['pendientes_contables_otros'] ?? [],
            ) as $mov) {
                if (! is_array($mov)) {
                    continue;
                }
                $agregarAnterior($mov);
            }
        }

        if ($incluirBancoAnterior && $ventanaDesde !== null) {
            // Reportes: el extracto de meses anteriores que sigue sin conciliar también es pendiente del banco.
            $previos = $this->cargarMovimientosInterbanking(
                $empresaId,
                $cuentaInterbanking,
                Carbon::parse($ventanaDesde)->startOfDay(),
                $fechaDesde->copy()->subDay()->endOfDay(),
                $cuentacajaId,
            );
            $vistosBanco = [];
            foreach ($banco as $mov) {
                $vistosBanco[(string) ($mov['hash'] ?? '')] = true;
            }
            $agregados = 0;
            foreach (array_reverse($previos) as $mov) {
                $h = (string) ($mov['hash'] ?? '');
                if ($h === '' || isset($vistosBanco[$h]) || isset($hashesGlobal['banco'][$h])) {
                    continue;
                }
                if ($agregados++ >= 800) {
                    break;
                }
                $mov['anterior'] = true;
                $banco[] = $mov;
                $vistosBanco[$h] = true;
            }
        }

        $paresTablero = $pares->map(fn (ConciliacionBancariaPar $par) => $this->filaTableroPar($par))->all();
        foreach ($grupos as $grupo) {
            $paresTablero[] = $this->filaTableroGrupo($grupo);
        }
        // Movimientos con marca suelta de conciliado (sin cruce contra el otro lado): también figuran en la lista.
        // Las marcas que nacen de un cruce no se listan: el cruce ya figura arriba.
        if (ConciliacionBancariaMarcaSupport::existeTabla()) {
            ConciliacionBancariaMarca::query()
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->whereNull('par_id')
                ->whereNull('grupo_id')
                ->whereBetween('fecha_mov', [$fechaDesde->toDateString(), $fechaHasta->toDateString()])
                ->orderByDesc('id')
                ->limit(3000)
                ->get()
                ->each(function (ConciliacionBancariaMarca $m) use (&$paresTablero): void {
                    $paresTablero[] = $this->filaTableroMarca($m);
                });
        }

        usort($paresTablero, static function (array $a, array $b): int {
            return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
        });

        $contablesTablero = array_values(array_filter(
            array_merge($contables, $anteriores),
            static fn (array $mov): bool => ! ConciliacionBancariaSinConciliarReporteSupport::esMovimientoCierreRendicionMaquinas($mov),
        ));
        $contablesTablero = ConciliacionBancariaReemplazoEcheqSupport::enriquecer(
            $contablesTablero,
            $empresaId,
            $cuentacajaId,
        );

        return [
            'contables' => $contablesTablero,
            'banco' => $banco,
            'pares' => $paresTablero,
            'hashes_contables' => array_keys($hashesGlobal['contables']),
            'hashes_banco' => array_keys($hashesGlobal['banco']),
            'periodo_cierre' => $this->estadoCierrePeriodo($empresaId, $cuentacajaId, $mes, $anio),
            'ventana_hist_desde' => $ventanaDesde,
        ];
    }

    /**
     * @param  array<string, mixed>  $contable
     * @param  array<string, mixed>  $banco
     */
    public function conciliarManual(
        int $empresaId,
        int $cuentacajaId,
        array $contable,
        array $banco,
        ?int $usuarioId,
        bool $forzar = false,
    ): ConciliacionBancariaPar {
        $hashC = (string) ($contable['hash'] ?? '');
        $hashB = (string) ($banco['hash'] ?? '');
        if ($hashC === '' || $hashB === '') {
            throw new RuntimeException('Falta el identificador del movimiento contable o del banco.');
        }

        $impC = ConciliacionBancariaHashSupport::importeFirmadoContable($contable);
        $impB = ConciliacionBancariaHashSupport::importeFirmadoBanco($banco);
        $tolerancia = ConciliacionBancariaReglasSupport::toleranciaImporte();
        if (! $forzar && abs($impC - $impB) > $tolerancia) {
            throw new RuntimeException(
                'Los importes no coinciden ('.$impC.' y '.$impB.'). Confirmá el cruce si es intencional.'
            );
        }

        if (ConciliacionBancariaPar::query()->where('cuentacaja_id', $cuentacajaId)->where('hash_contable', $hashC)->exists()) {
            throw new RuntimeException('Ese movimiento contable ya está conciliado.');
        }
        if (ConciliacionBancariaPar::query()->where('cuentacaja_id', $cuentacajaId)->where('hash_banco', $hashB)->exists()) {
            throw new RuntimeException('Ese movimiento de Interbanking ya está conciliado.');
        }

        $contable['conciliacion_modo'] = 'manual';
        $fechaCont = self::fechaDesdeYmdOString($contable['fecha'] ?? $contable['fecha_fmt'] ?? null);
        $fechaBan = self::fechaDesdeYmdOString($banco['process_date'] ?? $banco['fecha'] ?? null);
        $this->assertEditableDesdeFechas($empresaId, $cuentacajaId, $fechaCont, $fechaBan, $usuarioId);

        try {
            $par = ConciliacionBancariaPar::query()->create([
                'empresa_id' => $empresaId,
                'cuentacaja_id' => $cuentacajaId,
                'hash_contable' => $hashC,
                'hash_banco' => $hashB,
                'contable_json' => $contable,
                'banco_json' => $banco,
                'fecha_contable' => $fechaCont,
                'fecha_banco' => $fechaBan,
                'importe' => $impC,
                'origen' => 'manual',
                'score' => null,
                'conciliado_por_usuario_id' => $usuarioId,
                'conciliado_at' => now(),
            ]);
            ConciliacionBancariaClearingDocumentoSupport::despuesDePar($contable, $banco, $par);

            return $par->fresh() ?? $par;
        } catch (QueryException $e) {
            throw new RuntimeException('No se pudo guardar el cruce. El movimiento puede haber quedado conciliado en otra solapa.', 0, $e);
        }
    }

    public function desconciliar(int $empresaId, int $cuentacajaId, int $parId): void
    {
        $par = ConciliacionBancariaPar::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereKey($parId)
            ->first();

        if ($par === null) {
            throw new RuntimeException('El cruce no existe o no pertenece a esta cuenta.');
        }

        $fecha = $par->fecha_contable?->format('Y-m-d') ?? $par->fecha_banco?->format('Y-m-d');
        if ($fecha !== null) {
            $c = Carbon::parse($fecha);
            ConciliacionBancariaPeriodoLockSupport::assertEditable(
                $empresaId,
                $cuentacajaId,
                (int) $c->month,
                (int) $c->year,
            );
        }

        ConciliacionBancariaClearingDocumentoSupport::alDesconciliarPar($par);
        $par->delete();
    }

    public function desconciliarGrupo(int $empresaId, int $cuentacajaId, int $grupoId): void
    {
        $grupo = ConciliacionBancariaGrupo::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereKey($grupoId)
            ->first();

        if ($grupo === null) {
            throw new RuntimeException('El grupo no existe o no pertenece a esta cuenta.');
        }

        EloquentAuditDeleteSupport::each(
            ConciliacionBancariaGrupoLinea::query()->where('grupo_id', $grupo->id)
        );
        $grupo->delete();
    }

    /**
     * Cruza entre sí líneas contables que se compensan sin banco:
     * - orden de pago con cheque y su "ANULA OPP"
     * - orden de pago sin Ch:/TRA (mismo #OP) y su "ANULA OPP"
     * - transferencia y su "ANULA TRA|EGR|ING" (con Trf)
     * - egreso/ingreso común (comisión, gasto) y su "ANULA EGR|ING"
     * - las dos patas de un canje de cheques ("Canje: ch. propio/terceros N° …")
     * No inventa movimiento de banco: exige misma referencia por par, compensación
     * reconocible y suma cero. Se pueden tildar varios pares a la vez (cada uno
     * con su propio cheque / TRA / OP / EGR); se validan por referencia y se guardan
     * en un solo grupo.
     *
     * @param  list<array<string, mixed>>  $contables
     */
    public function conciliarAnulacionOp(
        int $empresaId,
        int $cuentacajaId,
        array $contables,
        ?int $usuarioId,
    ): ConciliacionBancariaGrupo {
        $contables = array_values(array_filter($contables, 'is_array'));
        if ($contables === []) {
            throw new RuntimeException('Elegí la anulación (y, si sigue pendiente, su movimiento original).');
        }
        // Relee origen/revertido por caja_movimiento_id / asiento_id aunque el POST traiga poco.
        $contables = ConciliacionBancariaAnulacionVinculoSupport::enriquecerContables($contables);
        $contables = ConciliacionBancariaReemplazoEcheqSupport::enriquecer($contables, $empresaId, $cuentacajaId);

        $fechaRef = self::fechaDesdeYmdOString($contables[0]['fecha'] ?? $contables[0]['fecha_fmt'] ?? null);
        $this->assertEditableDesdeFechas($empresaId, $cuentacajaId, $fechaRef, null, $usuarioId);

        $hashes = $this->hashesConciliadosCuenta($empresaId, $cuentacajaId);
        $vistos = [];
        /** @var array<string, list<array{hash: string, mov: array<string, mixed>, importe: float, fecha: mixed}>> $porRef */
        $porRef = [];

        foreach ($contables as $mov) {
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash === '' || isset($vistos[$hash])) {
                continue;
            }
            if (isset($hashes['contables'][$hash])) {
                throw new RuntimeException('Hay un movimiento contable que ya está conciliado.');
            }
            // Vínculo caja/pago primero; si no hay, "Ch: N" / canje / TRA / OPP / EGR|ING por texto.
            $ref = ConciliacionBancariaAnulacionVinculoSupport::extraerReferenciaEstructural($mov);
            if ($ref === null) {
                $cheque = ConciliacionBancariaReferenciaSupport::extraerChequeParaAnulacion($mov);
                if ($cheque !== null) {
                    $ref = 'CH:'.ltrim($cheque, '0');
                } else {
                    $transferencia = ConciliacionBancariaReferenciaSupport::extraerReferenciaTransferencia($mov);
                    if ($transferencia !== null) {
                        $ref = 'TRA:'.$transferencia;
                    } else {
                        $ordenPago = ConciliacionBancariaReferenciaSupport::extraerReferenciaOrdenPago($mov);
                        if ($ordenPago !== null) {
                            $ref = 'OP:'.$ordenPago;
                        } else {
                            $egresoIngreso = ConciliacionBancariaReferenciaSupport::extraerReferenciaEgresoIngreso($mov);
                            if ($egresoIngreso === null) {
                                throw new RuntimeException('Todos los movimientos tienen que ser de un cheque (Ch: N / canje), de una transferencia (TRA), de una orden de pago (OPP) o de un egreso/ingreso (EGR/ING) con su anulación.');
                            }
                            $ref = 'IE:'.$egresoIngreso;
                        }
                    }
                }
            }
            $imp = ConciliacionBancariaHashSupport::importeFirmadoContable($mov);
            $vistos[$hash] = true;
            $porRef[$ref][] = [
                'hash' => $hash,
                'mov' => $mov,
                'importe' => $imp,
                'fecha' => self::fechaDesdeYmdOString($mov['fecha'] ?? $mov['fecha_fmt'] ?? null),
            ];
        }

        if ($porRef === []) {
            throw new RuntimeException('Faltan movimientos válidos para armar el cruce.');
        }

        $lineas = [];
        $tolerancia = ConciliacionBancariaReglasSupport::toleranciaImporte();
        foreach ($porRef as $referencia => $grupoRef) {
            $hayAnula = false;
            $hayCanje = false;
            $suma = 0.0;
            foreach ($grupoRef as $linea) {
                $mov = $linea['mov'];
                $hayCanje = $hayCanje || ConciliacionBancariaReferenciaSupport::esCanjeChequeContable($mov);
                $hayAnula = $hayAnula
                    || ConciliacionBancariaAnulacionVinculoSupport::esAnulacionEstructural($mov)
                    || ConciliacionBancariaPendienteSupport::esAnulaChequeContable($mov)
                    || ConciliacionBancariaReemplazoEcheqSupport::esPataAnulacion($mov)
                    || ConciliacionBancariaReferenciaSupport::extraerTransferenciaAnulada($mov) !== null
                    || ConciliacionBancariaReferenciaSupport::extraerOrdenPagoAnulada($mov) !== null
                    || ConciliacionBancariaReferenciaSupport::extraerEgresoIngresoAnulado($mov) !== null;
                $suma += $linea['importe'];
            }
            if (! $hayAnula && ! $hayCanje) {
                throw new RuntimeException('Falta el movimiento de anulación ("ANULA OPP", "ANULA TRA", "ANULA EGR" o "ANULA ING") o el canje que lo compensa.');
            }
            if (count($grupoRef) === 1) {
                if ($hayCanje && ! $hayAnula) {
                    throw new RuntimeException('El canje necesita las dos patas (debe y haber) que se compensan.');
                }
                // Anulación sola: vale cuando el original ya está conciliado en otro cruce.
                if (! $this->originalDeAnulacionConciliado($empresaId, $cuentacajaId, (string) $referencia)) {
                    $hint = $this->hintOriginalAnulacionPendiente((string) $referencia, $grupoRef[0]['mov'] ?? []);
                    throw new RuntimeException(
                        'El original vinculado de esa anulación todavía está pendiente: tildalo junto con la anulación'
                        .($hint !== '' ? ' ('.$hint.')' : '')
                        .'. No uses el comprobante rehecho aunque sume lo mismo.'
                    );
                }
            } else {
                $suma = round($suma, 2);
                if (abs($suma) > $tolerancia) {
                    throw new RuntimeException('La orden de pago y su anulación no se compensan (diferencia '.$suma.').');
                }
            }
            foreach ($grupoRef as $linea) {
                $lineas[] = $linea;
            }
        }

        try {
            return DB::transaction(function () use ($empresaId, $cuentacajaId, $lineas, $usuarioId) {
                $grupo = ConciliacionBancariaGrupo::query()->create([
                    'empresa_id' => $empresaId,
                    'cuentacaja_id' => $cuentacajaId,
                    'importe_contable' => 0,
                    'importe_banco' => 0,
                    'modo' => 'anulacion_op',
                    'conciliado_por_usuario_id' => $usuarioId,
                    'conciliado_at' => now(),
                ]);
                foreach ($lineas as $linea) {
                    ConciliacionBancariaGrupoLinea::query()->create([
                        'grupo_id' => $grupo->id,
                        'cuentacaja_id' => $cuentacajaId,
                        'lado' => ConciliacionBancariaGrupoLinea::LADO_CONTABLE,
                        'hash' => $linea['hash'],
                        'movimiento_json' => $linea['mov'],
                        'fecha' => $linea['fecha'],
                        'importe' => $linea['importe'],
                    ]);
                }

                return $grupo->load('lineas');
            });
        } catch (QueryException $e) {
            throw new RuntimeException('No se pudo guardar el cruce. Algún movimiento puede haber quedado conciliado en otra solapa.', 0, $e);
        }
    }

    /**
     * Texto de ayuda: asiento / detalle del original pendiente (vínculo CM:/PP:).
     *
     * @param  array<string, mixed>  $movAnula
     */
    private function hintOriginalAnulacionPendiente(string $referencia, array $movAnula): string
    {
        [$tipo, $idRaw] = array_pad(explode(':', $referencia, 2), 2, '');
        $id = (int) $idRaw;
        if ($id <= 0) {
            return '';
        }
        if ($tipo === 'CM') {
            $asiento = \App\Models\Contable\Asiento::query()
                ->where('caja_movimiento_id', $id)
                ->orderByDesc('id')
                ->first(['numeroasiento', 'observacion']);
            if ($asiento) {
                return 'asiento '.(int) $asiento->numeroasiento
                    .' «'.mb_substr(trim((string) $asiento->observacion), 0, 60).'»';
            }
        }
        if ($tipo === 'PP') {
            return 'pago origen id '.$id;
        }
        $nroAnula = trim((string) ($movAnula['nro_asiento_fmt'] ?? $movAnula['nro'] ?? ''));

        return $nroAnula !== '' ? 'ref '.$referencia.' (anulación '.$nroAnula.')' : 'ref '.$referencia;
    }

    /**
     * ¿El movimiento original de una anulación ya está en un cruce de esta cuenta?
     *
     * @param  string  $referencia  'CM:{caja_id}', 'PP:{pago_id}', 'CH:{nro}', 'TRA:{nro}', …
     */
    private function originalDeAnulacionConciliado(int $empresaId, int $cuentacajaId, string $referencia): bool
    {
        [$tipo, $nro] = array_pad(explode(':', $referencia, 2), 2, '');
        if ($tipo === 'CM' || $tipo === 'PP') {
            $id = (int) $nro;
            if ($id <= 0) {
                return false;
            }
            $campoRef = "JSON_UNQUOTE(JSON_EXTRACT(%s, '\$.ref_par_anulacion'))";
            $campoAnula = $tipo === 'CM'
                ? "JSON_EXTRACT(%s, '\$.es_anulacion_caja')"
                : "JSON_EXTRACT(%s, '\$.es_anulacion_pago')";
            $sqlRef = sprintf($campoRef, 'contable_json').' = ? AND COALESCE('.sprintf($campoAnula, 'contable_json').', false) = false';
            $enPar = ConciliacionBancariaPar::query()
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->whereRaw($sqlRef, [$referencia])
                ->exists();
            if ($enPar) {
                return true;
            }
            $sqlGrupo = sprintf($campoRef, 'movimiento_json').' = ? AND COALESCE('.sprintf($campoAnula, 'movimiento_json').', false) = false';

            return ConciliacionBancariaGrupoLinea::query()
                ->where('cuentacaja_id', $cuentacajaId)
                ->where('lado', ConciliacionBancariaGrupoLinea::LADO_CONTABLE)
                ->whereRaw($sqlGrupo, [$referencia])
                ->exists();
        }

        $nro = ltrim($nro, '0');
        if ($nro === '') {
            return false;
        }

        $condicion = function (string $col) use ($tipo, $nro): array {
            $desc = "JSON_UNQUOTE(JSON_EXTRACT({$col}, '\$.descripcion'))";
            $tipoComp = "UPPER(JSON_UNQUOTE(JSON_EXTRACT({$col}, '\$.tipo_comp')))";
            $nroComp = "TRIM(LEADING '0' FROM JSON_UNQUOTE(JSON_EXTRACT({$col}, '\$.nro')))";
            if ($tipo === 'TRA') {
                // TRA nativa, o EGR/ING con "Trf" (transferencia entre cuentas vista desde un lado).
                return [
                    "{$nroComp} = ?"
                    ." AND {$desc} NOT LIKE '%ANULA%'"
                    ." AND ("
                        ."{$tipoComp} = 'TRA'"
                        ." OR ({$tipoComp} IN ('EGR','ING') AND {$desc} REGEXP ?)"
                    .")",
                    [$nro, '(TRF|TRANSF|TRANSFERENCIA)'],
                ];
            }
            if ($tipo === 'OP') {
                // OPP/OPA original: "#126282" en la descripción, o nro (anita_nro), sin ANULA.
                return [
                    "{$tipoComp} IN ('OPP','OPA','OP')"
                    ." AND {$desc} NOT LIKE '%ANULA%'"
                    ." AND ("
                        ."{$desc} REGEXP ?"
                        ." OR {$nroComp} = ?"
                    .")",
                    ['#[[:space:]]*0*'.$nro.'([^0-9]|$)', $nro],
                ];
            }
            if ($tipo === 'IE') {
                // EGR/ING original (comisión, gasto, etc.): mismo nro, sin ANULA ni Trf.
                return [
                    "{$tipoComp} IN ('EGR','ING')"
                    ." AND {$desc} NOT LIKE '%ANULA%'"
                    ." AND {$desc} NOT REGEXP ?"
                    ." AND {$nroComp} = ?",
                    ['(TRF|TRANSF|TRANSFERENCIA)', $nro],
                ];
            }

            return [
                "{$desc} REGEXP ? AND {$desc} NOT LIKE '%ANULA%'",
                ['Ch:[[:space:]]*0*'.$nro.'([^0-9]|$)'],
            ];
        };

        [$sqlPar, $bindPar] = $condicion('contable_json');
        $enPar = ConciliacionBancariaPar::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereRaw($sqlPar, $bindPar)
            ->exists();
        if ($enPar) {
            return true;
        }

        [$sqlGrupo, $bindGrupo] = $condicion('movimiento_json');

        return ConciliacionBancariaGrupoLinea::query()
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('lado', ConciliacionBancariaGrupoLinea::LADO_CONTABLE)
            ->whereRaw($sqlGrupo, $bindGrupo)
            ->exists();
    }

    /**
     * Conciliación multi-match (1:N, N:1 o N:N) por suma de importes.
     *
     * @param  list<array<string, mixed>>  $contables
     * @param  list<array<string, mixed>>  $bancos
     */
    public function conciliarGrupoManual(
        int $empresaId,
        int $cuentacajaId,
        array $contables,
        array $bancos,
        ?int $usuarioId,
        bool $forzar = false,
        string $modo = 'manual_multi',
    ): ConciliacionBancariaGrupo {
        if ($contables === [] || $bancos === []) {
            throw new RuntimeException('Hace falta al menos un movimiento contable y uno de banco.');
        }

        $fechaRef = self::fechaDesdeYmdOString(
            $contables[0]['fecha'] ?? $contables[0]['fecha_fmt'] ?? $bancos[0]['process_date'] ?? $bancos[0]['fecha'] ?? null
        );
        $this->assertEditableDesdeFechas($empresaId, $cuentacajaId, $fechaRef, null, $usuarioId);

        $hashes = $this->hashesConciliadosCuenta($empresaId, $cuentacajaId);
        $lineasC = [];
        $lineasB = [];
        $sumaC = 0.0;
        $sumaB = 0.0;
        $vistosC = [];
        $vistosB = [];

        foreach ($contables as $mov) {
            if (! is_array($mov)) {
                continue;
            }
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash === '' || isset($vistosC[$hash])) {
                continue;
            }
            if (isset($hashes['contables'][$hash])) {
                throw new RuntimeException('Hay un movimiento contable que ya está conciliado.');
            }
            $imp = ConciliacionBancariaHashSupport::importeFirmadoContable($mov);
            $sumaC += $imp;
            $vistosC[$hash] = true;
            $lineasC[] = [
                'hash' => $hash,
                'mov' => $mov,
                'importe' => $imp,
                'fecha' => self::fechaDesdeYmdOString($mov['fecha'] ?? $mov['fecha_fmt'] ?? null),
            ];
        }

        foreach ($bancos as $mov) {
            if (! is_array($mov)) {
                continue;
            }
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash === '' || isset($vistosB[$hash])) {
                continue;
            }
            if (isset($hashes['banco'][$hash])) {
                throw new RuntimeException('Hay un movimiento de banco que ya está conciliado.');
            }
            $imp = ConciliacionBancariaHashSupport::importeFirmadoBanco($mov);
            $sumaB += $imp;
            $vistosB[$hash] = true;
            $lineasB[] = [
                'hash' => $hash,
                'mov' => $mov,
                'importe' => $imp,
                'fecha' => self::fechaDesdeYmdOString($mov['process_date'] ?? $mov['fecha'] ?? null),
            ];
        }

        if ($lineasC === [] || $lineasB === []) {
            throw new RuntimeException('Faltan movimientos válidos para armar el grupo.');
        }

        $sumaC = round($sumaC, 2);
        $sumaB = round($sumaB, 2);
        $tolerancia = ConciliacionBancariaReglasSupport::toleranciaImporte();
        if (! $forzar && abs($sumaC - $sumaB) > $tolerancia) {
            throw new RuntimeException(
                'Las sumas no coinciden (contable '.$sumaC.' vs banco '.$sumaB.'). Confirmá el cruce si es intencional.'
            );
        }

        // 1:1 sigue en la tabla histórica de pares (compatibilidad con corrida automática).
        if (count($lineasC) === 1 && count($lineasB) === 1) {
            $this->conciliarManual(
                $empresaId,
                $cuentacajaId,
                $lineasC[0]['mov'],
                $lineasB[0]['mov'],
                $usuarioId,
                $forzar,
            );

            return ConciliacionBancariaGrupo::query()->make([
                'empresa_id' => $empresaId,
                'cuentacaja_id' => $cuentacajaId,
                'importe_contable' => $sumaC,
                'importe_banco' => $sumaB,
                'modo' => 'manual',
            ]);
        }

        try {
            return DB::transaction(function () use ($empresaId, $cuentacajaId, $lineasC, $lineasB, $sumaC, $sumaB, $usuarioId, $modo) {
                $grupo = ConciliacionBancariaGrupo::query()->create([
                    'empresa_id' => $empresaId,
                    'cuentacaja_id' => $cuentacajaId,
                    'importe_contable' => $sumaC,
                    'importe_banco' => $sumaB,
                    'modo' => $modo !== '' ? $modo : 'manual_multi',
                    'conciliado_por_usuario_id' => $usuarioId,
                    'conciliado_at' => now(),
                ]);

                foreach ($lineasC as $linea) {
                    ConciliacionBancariaGrupoLinea::query()->create([
                        'grupo_id' => $grupo->id,
                        'cuentacaja_id' => $cuentacajaId,
                        'lado' => ConciliacionBancariaGrupoLinea::LADO_CONTABLE,
                        'hash' => $linea['hash'],
                        'movimiento_json' => $linea['mov'],
                        'fecha' => $linea['fecha'],
                        'importe' => $linea['importe'],
                    ]);
                }
                foreach ($lineasB as $linea) {
                    ConciliacionBancariaGrupoLinea::query()->create([
                        'grupo_id' => $grupo->id,
                        'cuentacaja_id' => $cuentacajaId,
                        'lado' => ConciliacionBancariaGrupoLinea::LADO_BANCO,
                        'hash' => $linea['hash'],
                        'movimiento_json' => $linea['mov'],
                        'fecha' => $linea['fecha'],
                        'importe' => $linea['importe'],
                    ]);
                }

                // Clear documento solo si hay 1:1 efectivo documento↔IB (UK en IB).
                if (count($lineasC) === 1 && count($lineasB) === 1) {
                    ConciliacionBancariaClearingDocumentoSupport::despuesDePar(
                        $lineasC[0]['mov'],
                        $lineasB[0]['mov'],
                        null,
                    );
                } elseif (count($lineasC) === 1 && count($lineasB) >= 1) {
                    $bancosConId = array_values(array_filter(
                        $lineasB,
                        fn ($l) => (int) ($l['mov']['id'] ?? 0) > 0
                    ));
                    if (count($bancosConId) === 1) {
                        ConciliacionBancariaClearingDocumentoSupport::despuesDePar(
                            $lineasC[0]['mov'],
                            $bancosConId[0]['mov'],
                            null,
                        );
                    }
                }

                return $grupo->load('lineas');
            });
        } catch (QueryException $e) {
            throw new RuntimeException('No se pudo guardar el grupo. Algún movimiento puede haber quedado conciliado en otra solapa.', 0, $e);
        }
    }

    /**
     * @param  array<string, mixed>  $mov
     * @param  array<string, string>  $mapaVigente  cheque canjeado → número vigente
     * @return array<string, mixed>
     */
    private function filaTableroContable(array $mov, array $mapaVigente = []): array
    {
        $importe = ConciliacionBancariaHashSupport::importeFirmadoContable($mov);
        $chequeRef = ConciliacionBancariaReferenciaSupport::extraerChequeParaAnulacion($mov);
        $chequeVigente = $chequeRef !== null
            ? (string) ($mapaVigente[$chequeRef] ?? $chequeRef)
            : '';

        return [
            'hash' => (string) ($mov['hash'] ?? ''),
            'fecha' => (string) ($mov['fecha'] ?? ''),
            'fecha_fmt' => (string) ($mov['fecha_fmt'] ?? ''),
            'tipo_comp' => (string) ($mov['tipo_comp'] ?? ''),
            'nro_asiento_fmt' => (string) ($mov['nro_asiento_fmt'] ?? ''),
            'nro' => (string) ($mov['nro'] ?? ''),
            // Cola del comprobante (…00069192): respaldo para cruzar OPP sin "#N" en el detalle.
            'comprobante' => (string) ($mov['comprobante'] ?? ''),
            'descripcion' => (string) ($mov['descripcion'] ?? ''),
            'debe' => (float) ($mov['debe'] ?? 0),
            'haber' => (float) ($mov['haber'] ?? 0),
            'importe' => $importe,
            'anterior' => ! empty($mov['anterior']),
            'origen' => 'mayor',
            'asiento_id' => (int) ($mov['asiento_id'] ?? 0),
            'caja_movimiento_id' => (int) ($mov['caja_movimiento_id'] ?? 0),
            'pagoproveedor_id' => (int) ($mov['pagoproveedor_id'] ?? 0),
            'ref_par_anulacion' => (string) ($mov['ref_par_anulacion'] ?? ''),
            'es_anulacion_caja' => ! empty($mov['es_anulacion_caja']),
            'es_anulacion_pago' => ! empty($mov['es_anulacion_pago']),
            'es_devolucion_retencion' => ! empty($mov['es_devolucion_retencion']),
            'cheque_id' => (int) ($mov['cheque_id'] ?? 0),
            'cheque_ref' => $chequeRef ?? '',
            'cheque_vigente' => $chequeVigente,
        ];
    }

    /**
     * Si el mes trae un canje y la OP/cheque original es de un mes anterior,
     * la suma aunque "Incluir anteriores" esté apagado. Si no, al buscar el canje no aparece el pago.
     *
     * @param  list<array<string, mixed>>  $contables
     * @return list<array<string, mixed>>
     */
    private function sumarOriginalesDeCanje(
        array $contables,
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
    ): array {
        $faltan = ConciliacionBancariaCanjeLegajoSupport::chequesCanjeSinOriginal($contables);
        if ($faltan === []) {
            return $contables;
        }

        $cuentacaja = Cuentacaja::query()->with('cuentacontables')->find($cuentacajaId);
        $cuentaContable = $cuentacaja?->cuentacontables;
        if (! $cuentaContable) {
            return $contables;
        }
        $codigoCuenta = MayorPlanoCuentaSupport::parsearCodigoCuenta((string) $cuentaContable->codigo);
        if ($codigoCuenta <= 0) {
            return $contables;
        }

        $fechaDesde = Carbon::createFromDate($anio, $mes, 1)->startOfDay();
        $lookback = ConciliacionBancariaReglasSupport::historicoLookbackMeses();
        $fechaDesdeHistorico = $fechaDesde->copy()->subMonths($lookback)->startOfDay();
        $fechaHastaHistorico = $fechaDesde->copy()->subDay()->endOfDay();
        if ($fechaHastaHistorico->lt($fechaDesdeHistorico)) {
            return $contables;
        }

        $resHist = $this->mayorPlanoService->generarDesdeFiltros([
            'empresa_ids' => [$empresaId],
            'moneda_id' => (int) ($cuentacaja->moneda_id ?? 1),
            'modo_periodo' => 'rango',
            'mes' => $mes,
            'anio' => $anio,
            'fecha_desde' => $fechaDesdeHistorico->toDateString(),
            'fecha_hasta' => $fechaHastaHistorico->toDateString(),
            'solo_moneda_origen' => false,
            'incluye_subdiario' => true,
            'modo_inclusion_asientos' => 'sin_cierre_ni_inflacion',
            'cuenta_desde' => $codigoCuenta,
            'cuenta_hasta' => $codigoCuenta,
            'filtro_texto' => '',
        ]);
        $hist = $this->extraerMovimientosContables(
            $this->mayorPlanoService->aplanarFilas($resHist, [], false),
            $cuentacajaId,
        );

        $vistos = [];
        foreach ($contables as $mov) {
            $vistos[(string) ($mov['hash'] ?? '')] = true;
        }
        $faltanMap = array_fill_keys($faltan, true);
        foreach ($hist as $mov) {
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash === '' || isset($vistos[$hash])) {
                continue;
            }
            $esOriginal = false;
            foreach (array_keys($faltanMap) as $cheque) {
                if (ConciliacionBancariaCanjeLegajoSupport::movimientoEsOriginalDeCheque($mov, (string) $cheque)) {
                    $esOriginal = true;
                    break;
                }
            }
            if (! $esOriginal) {
                continue;
            }
            $mov['anterior'] = true;
            $contables[] = $mov;
            $vistos[$hash] = true;
        }

        return $contables;
    }

    /**
     * @param  array<string, mixed>  $mov
     * @return array<string, mixed>
     */
    private function filaTableroBanco(array $mov): array
    {
        return [
            'hash' => (string) ($mov['hash'] ?? ''),
            'process_date' => (string) ($mov['process_date'] ?? ''),
            'code_description_ib' => (string) ($mov['code_description_ib'] ?? ''),
            'code_description_bank' => (string) ($mov['code_description_bank'] ?? ''),
            'voucher_number' => $mov['voucher_number'] ?? '',
            'amount' => (float) ($mov['amount'] ?? 0),
            'debit_credit_type' => (string) ($mov['debit_credit_type'] ?? ''),
            'importe' => ConciliacionBancariaHashSupport::importeFirmadoBanco($mov),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function filaTableroPar(ConciliacionBancariaPar $par): array
    {
        $cont = is_array($par->contable_json) ? $par->contable_json : [];
        $banco = is_array($par->banco_json) ? $par->banco_json : [];

        return [
            'id' => (int) $par->id,
            'tipo' => 'par',
            'grupo_id' => null,
            'par_id' => (int) $par->id,
            'hash_contable' => (string) $par->hash_contable,
            'hash_banco' => (string) $par->hash_banco,
            'n_contable' => 1,
            'n_banco' => 1,
            'importe' => (float) $par->importe,
            'fecha_contable' => $par->fecha_contable?->format('d/m/Y') ?? '',
            'fecha_banco' => $par->fecha_banco?->format('d/m/Y') ?? '',
            'modo' => (string) ($cont['conciliacion_modo'] ?? 'auto'),
            'detalle_contable' => (string) ($cont['descripcion'] ?? $cont['tipo_comp'] ?? ''),
            'detalle_banco' => (string) ($banco['code_description_ib'] ?? ''),
        ];
    }

    private function filaTableroMarca(ConciliacionBancariaMarca $m): array
    {
        $esErp = $m->lado === ConciliacionBancariaMarca::LADO_ERP;
        $detalle = trim((string) $m->tipo.' '.(string) $m->numero.' '.(string) $m->detalle);
        $fecha = $m->fecha_mov?->format('d/m/Y') ?? '';

        return [
            'id' => (int) $m->id,
            'tipo' => 'marca',
            'grupo_id' => null,
            'par_id' => null,
            'marca_id' => (int) $m->id,
            'hash_contable' => $esErp ? (string) $m->hash : '',
            'hash_banco' => $esErp ? '' : (string) $m->hash,
            'n_contable' => $esErp ? 1 : 0,
            'n_banco' => $esErp ? 0 : 1,
            'importe' => abs((float) $m->importe),
            'fecha_contable' => $esErp ? $fecha : '',
            'fecha_banco' => $esErp ? '' : $fecha,
            'modo' => (string) $m->origen,
            'detalle_contable' => $esErp ? $detalle : '',
            'detalle_banco' => $esErp ? '' : $detalle,
            'fecha_conciliacion' => $m->fecha_conciliacion?->format('d/m/Y') ?? '',
        ];
    }

    /**
     * Marca conciliado uno o más movimientos de un solo lado (sin contraparte).
     * Caso típico: gasto cargado en el mayor que no aparece en Interbanking.
     *
     * @param  list<array<string, mixed>>  $movimientos
     * @return list<ConciliacionBancariaMarca>
     */
    public function marcarUnaPata(
        int $empresaId,
        int $cuentacajaId,
        string $lado,
        array $movimientos,
        ?int $usuarioId,
    ): array {
        $lado = $lado === ConciliacionBancariaMarca::LADO_BANCO
            ? ConciliacionBancariaMarca::LADO_BANCO
            : ConciliacionBancariaMarca::LADO_ERP;
        $movimientos = array_values(array_filter($movimientos, 'is_array'));
        if ($movimientos === []) {
            throw new RuntimeException('Elegí al menos un movimiento para marcar como conciliado.');
        }

        $hashes = $this->hashesConciliadosCuenta($empresaId, $cuentacajaId);
        $claveHashes = $lado === ConciliacionBancariaMarca::LADO_BANCO ? 'banco' : 'contables';
        $marcas = [];
        $vistos = [];

        foreach ($movimientos as $mov) {
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash === '' || isset($vistos[$hash])) {
                continue;
            }
            if (isset($hashes[$claveHashes][$hash])) {
                throw new RuntimeException('Hay un movimiento que ya está conciliado.');
            }

            $fechaMov = $lado === ConciliacionBancariaMarca::LADO_BANCO
                ? self::fechaDesdeYmdOString($mov['process_date'] ?? $mov['fecha'] ?? null)
                : self::fechaDesdeYmdOString($mov['fecha'] ?? $mov['fecha_fmt'] ?? null);
            $this->assertEditableDesdeFechas(
                $empresaId,
                $cuentacajaId,
                $fechaMov,
                $lado === ConciliacionBancariaMarca::LADO_BANCO ? $fechaMov : null,
                $usuarioId,
            );

            $importe = $lado === ConciliacionBancariaMarca::LADO_BANCO
                ? ConciliacionBancariaHashSupport::importeFirmadoBanco($mov)
                : ConciliacionBancariaHashSupport::importeFirmadoContable($mov);

            $marca = ConciliacionBancariaMarcaSupport::marcarSuelta(
                $empresaId,
                $cuentacajaId,
                $lado,
                $hash,
                $mov,
                $usuarioId,
                $fechaMov,
                $importe,
                ConciliacionBancariaMarcaSupport::ORIGEN_UNA_PATA,
            );
            if ($marca === null) {
                throw new RuntimeException('No se pudo guardar la marca de conciliado.');
            }
            $marcas[] = $marca;
            $vistos[$hash] = true;
            $hashes[$claveHashes][$hash] = true;
        }

        if ($marcas === []) {
            throw new RuntimeException('Faltan movimientos válidos para marcar.');
        }

        return $marcas;
    }

    /**
     * Quita la marca de conciliado de un movimiento: vuelve a figurar como pendiente.
     */
    public function quitarMarca(int $empresaId, int $cuentacajaId, int $marcaId): void
    {
        $marca = ConciliacionBancariaMarca::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereNull('par_id')
            ->whereNull('grupo_id')
            ->whereKey($marcaId)
            ->first();
        if ($marca === null) {
            throw new RuntimeException('La marca no existe o no pertenece a esta cuenta.');
        }
        if ($marca->fecha_mov !== null) {
            ConciliacionBancariaPeriodoLockSupport::assertEditable(
                $empresaId,
                $cuentacajaId,
                (int) $marca->fecha_mov->month,
                (int) $marca->fecha_mov->year,
            );
        }

        $lado = (string) $marca->lado;
        $hashes = [(string) $marca->hash];
        if ($lado === ConciliacionBancariaMarca::LADO_ERP) {
            $identidad = ConciliacionBancariaMarcaSupport::hashIdentidadCheque([
                'tipo_comp' => (string) ($marca->tipo ?? ''),
                'nro' => (string) ($marca->numero ?? ''),
                'descripcion' => (string) ($marca->detalle ?? ''),
            ]);
            if ($identidad !== null) {
                $hashes[] = $identidad;
            }
        }
        foreach (array_unique($hashes) as $hash) {
            ConciliacionBancariaMarcaSupport::quitar($empresaId, $cuentacajaId, $lado, $hash);
        }
    }

    private function filaTableroGrupo(ConciliacionBancariaGrupo $grupo): array
    {
        $lineas = $grupo->relationLoaded('lineas') ? $grupo->lineas : $grupo->lineas()->get();
        $contables = $lineas->where('lado', ConciliacionBancariaGrupoLinea::LADO_CONTABLE)->values();
        $bancos = $lineas->where('lado', ConciliacionBancariaGrupoLinea::LADO_BANCO)->values();
        $detC = $contables->map(function ($l) {
            $m = is_array($l->movimiento_json) ? $l->movimiento_json : [];

            return trim((string) ($m['tipo_comp'] ?? '').' '.($m['descripcion'] ?? ''));
        })->filter()->take(3)->implode(' · ');
        $detB = $bancos->map(function ($l) {
            $m = is_array($l->movimiento_json) ? $l->movimiento_json : [];

            return trim((string) ($m['code_description_ib'] ?? $m['code_description_bank'] ?? ''));
        })->filter()->take(3)->implode(' · ');

        return [
            'id' => (int) $grupo->id,
            'tipo' => 'grupo',
            'grupo_id' => (int) $grupo->id,
            'par_id' => null,
            'hash_contable' => (string) ($contables->first()->hash ?? ''),
            'hash_banco' => (string) ($bancos->first()->hash ?? ''),
            'n_contable' => $contables->count(),
            'n_banco' => $bancos->count(),
            'importe' => (float) $grupo->importe_contable,
            'fecha_contable' => optional($contables->first()?->fecha)->format('d/m/Y') ?? '',
            'fecha_banco' => optional($bancos->first()?->fecha)->format('d/m/Y') ?? '',
            'modo' => (string) $grupo->modo,
            'detalle_contable' => $detC !== '' ? $detC : ($contables->count().' mov. contables'),
            'detalle_banco' => $detB !== '' ? $detB : ($bancos->count().' mov. banco'),
        ];
    }

    /**
     * @return array{estado: string, cerrado_at: ?string, cerrado_por_usuario_id: ?int, ejecucion_id: ?int}
     */
    public function estadoCierrePeriodo(int $empresaId, int $cuentacajaId, int $mes, int $anio): array
    {
        $ejec = ConciliacionBancariaEjecucion::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('mes', $mes)
            ->where('anio', $anio)
            ->orderByDesc('id')
            ->first();

        if ($ejec === null) {
            return [
                'estado' => 'sin_ejecucion',
                'cerrado_at' => null,
                'cerrado_por_usuario_id' => null,
                'ejecucion_id' => null,
            ];
        }

        return [
            'estado' => (string) ($ejec->estado ?? 'borrador'),
            'cerrado_at' => $ejec->cerrado_at?->format('d/m/Y H:i'),
            'cerrado_por_usuario_id' => $ejec->cerrado_por_usuario_id ? (int) $ejec->cerrado_por_usuario_id : null,
            'aprobado_at' => $ejec->aprobado_at?->format('d/m/Y H:i'),
            'aprobado_por_usuario_id' => $ejec->aprobado_por_usuario_id ? (int) $ejec->aprobado_por_usuario_id : null,
            'ejecucion_id' => (int) $ejec->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function cerrarPeriodo(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?int $usuarioId,
        array $snapshot = [],
    ): ConciliacionBancariaEjecucion {
        $ejec = ConciliacionBancariaEjecucion::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('mes', $mes)
            ->where('anio', $anio)
            ->orderByDesc('id')
            ->first();

        if ($ejec === null) {
            $desde = Carbon::createFromDate($anio, $mes, 1)->startOfDay();
            $ejec = ConciliacionBancariaEjecucion::query()->create([
                'empresa_id' => $empresaId,
                'cuentacaja_id' => $cuentacajaId,
                'mes' => $mes,
                'anio' => $anio,
                'fecha_desde' => $desde,
                'fecha_hasta' => $desde->copy()->endOfMonth(),
                'usuario_id' => $usuarioId,
                'estado' => 'borrador',
            ]);
        }

        if ((string) ($ejec->estado ?? '') === 'cerrado') {
            throw new RuntimeException('El período ya está cerrado.');
        }
        if ((string) ($ejec->estado ?? '') === 'aprobado') {
            throw new RuntimeException('El período ya está aprobado.');
        }

        $cerradoAt = now();
        $ejec->estado = 'cerrado';
        $ejec->cerrado_at = $cerradoAt;
        $ejec->cerrado_por_usuario_id = $usuarioId;
        $ejec->cierre_snapshot_json = $snapshot !== [] ? $snapshot : [
            'pares' => ConciliacionBancariaPar::query()
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->count(),
            'grupos' => ConciliacionBancariaGrupo::query()
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->count(),
            'cerrado_desde' => 'manual',
        ];
        $ejec->kpi_json = ConciliacionBancariaKpiSupport::enriquecerAlCerrar($ejec, $cerradoAt);
        $ejec->save();

        return $ejec;
    }

    public function reabrirPeriodo(int $empresaId, int $cuentacajaId, int $mes, int $anio): ConciliacionBancariaEjecucion
    {
        $ejec = ConciliacionBancariaEjecucion::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('mes', $mes)
            ->where('anio', $anio)
            ->orderByDesc('id')
            ->first();

        if ($ejec === null) {
            throw new RuntimeException('No hay ejecución de conciliación para reabrir.');
        }

        if ((string) ($ejec->estado ?? '') === 'aprobado') {
            throw new RuntimeException('El período está aprobado. Solo un administrador con permiso puede reabrirlo tras desaprobar.');
        }

        $ejec->estado = 'borrador';
        $ejec->cerrado_at = null;
        $ejec->cerrado_por_usuario_id = null;
        $ejec->save();

        return $ejec;
    }

    public function aprobarPeriodo(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?int $usuarioId,
    ): ConciliacionBancariaEjecucion {
        $ejec = ConciliacionBancariaEjecucion::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('mes', $mes)
            ->where('anio', $anio)
            ->orderByDesc('id')
            ->first();

        if ($ejec === null) {
            throw new RuntimeException('No hay ejecución para aprobar. Cerrá el período primero.');
        }
        if ((string) ($ejec->estado ?? '') !== 'cerrado') {
            throw new RuntimeException('Solo se aprueba un período cerrado (estado actual: '.($ejec->estado ?? 'borrador').').');
        }

        if (ConciliacionBancariaReglasSupport::aprobarDistintoDeCerrar()
            && $usuarioId !== null
            && (int) ($ejec->cerrado_por_usuario_id ?? 0) === (int) $usuarioId
        ) {
            throw new RuntimeException(
                'SoD: quien cerró el período no puede aprobarlo. Pedí a otro usuario con permiso de aprobación.'
            );
        }

        $ejec->estado = 'aprobado';
        $ejec->aprobado_at = now();
        $ejec->aprobado_por_usuario_id = $usuarioId;
        $ejec->save();

        return $ejec;
    }

    /**
     * Evidencia SoD: adjunto al cierre o aprobación.
     *
     * @param  list<UploadedFile>  $archivos
     * @return list<ConciliacionBancariaEjecucionArchivo>
     */
    public function adjuntarEvidencia(
        int $ejecucionId,
        array $archivos,
        string $etapa,
        ?int $usuarioId,
    ): array {
        $ejec = ConciliacionBancariaEjecucion::query()->findOrFail($ejecucionId);
        $dir = storage_path('app/archivos/conciliacion_bancaria/'.$ejecucionId);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $guardados = [];
        foreach ($archivos as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $orig = $file->getClientOriginalName();
            $safe = preg_replace('/[^a-zA-Z0-9._-]+/', '_', $orig) ?: ('evidencia_'.uniqid());
            $safe = mb_substr($safe, 0, 180);
            $file->move($dir, $safe);
            $guardados[] = ConciliacionBancariaEjecucionArchivo::query()->create([
                'ejecucion_id' => $ejecucionId,
                'nombrearchivo' => $safe,
                'nombre_original' => mb_substr($orig, 0, 255),
                'etapa' => in_array($etapa, ['cierre', 'aprobacion'], true) ? $etapa : 'cierre',
                'usuario_id' => $usuarioId,
            ]);
        }

        return $guardados;
    }

    /**
     * @return list<array{id:int,nombre:string,etapa:string,usuario:string|null,fecha:string|null}>
     */
    public function listarEvidencias(int $ejecucionId): array
    {
        if ($ejecucionId <= 0) {
            return [];
        }

        return ConciliacionBancariaEjecucionArchivo::query()
            ->with(['usuario:id,nombre'])
            ->where('ejecucion_id', $ejecucionId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (ConciliacionBancariaEjecucionArchivo $a) => [
                'id' => (int) $a->id,
                'nombre' => (string) ($a->nombre_original ?: $a->nombrearchivo),
                'etapa' => (string) ($a->etapa ?? 'cierre'),
                'usuario' => $a->usuario?->nombre,
                'fecha' => $a->created_at?->format('d/m/Y H:i'),
            ])
            ->all();
    }

    public function rutaEvidencia(ConciliacionBancariaEjecucionArchivo $archivo): string
    {
        return storage_path(
            'app/archivos/conciliacion_bancaria/'.$archivo->ejecucion_id.'/'.$archivo->nombrearchivo
        );
    }

    /**
     * @param  list<array{contables: list<array<string,mixed>>, bancos: list<array<string,mixed>>, score?: int}>  $grupos
     */
    private function persistirGruposAuto(
        int $empresaId,
        int $cuentacajaId,
        array $grupos,
        ?int $usuarioId,
    ): void {
        foreach ($grupos as $grupo) {
            $contables = $grupo['contables'] ?? [];
            $bancos = $grupo['bancos'] ?? [];
            if ($contables === [] || $bancos === []) {
                continue;
            }
            try {
                $this->conciliarGrupoManual(
                    $empresaId,
                    $cuentacajaId,
                    $contables,
                    $bancos,
                    $usuarioId,
                    false,
                    'auto_multi',
                );
            } catch (RuntimeException) {
                // Otro proceso pudo tomar el hash; se omite.
            }
        }
    }

    /**
     * Tablero de avance por cuenta (mes/año).
     *
     * @param  list<int>  $empresaIds
     * @return list<array<string, mixed>>
     */
    public function tableroAvance(array $empresaIds, int $mes, int $anio): array
    {
        $filas = [];
        foreach ($empresaIds as $empresaId) {
            $cuentas = Cuentacaja::query()
                ->paraEmpresa($empresaId)
                ->operativa()
                ->with('cuentacontables')
                ->orderBy('codigo')
                ->get();

            foreach ($cuentas as $cuenta) {
                if (! $cuenta->cuentacontables) {
                    continue;
                }
                $hashes = $this->hashesConciliadosCuenta($empresaId, (int) $cuenta->id);
                $cierre = $this->estadoCierrePeriodo($empresaId, (int) $cuenta->id, $mes, $anio);
                $nPares = ConciliacionBancariaPar::query()
                    ->where('empresa_id', $empresaId)
                    ->where('cuentacaja_id', $cuenta->id)
                    ->whereMonth('fecha_contable', $mes)
                    ->whereYear('fecha_contable', $anio)
                    ->count();
                $nGrupos = ConciliacionBancariaGrupo::query()
                    ->where('empresa_id', $empresaId)
                    ->where('cuentacaja_id', $cuenta->id)
                    ->whereMonth('conciliado_at', $mes)
                    ->whereYear('conciliado_at', $anio)
                    ->count();
                $origenes = ConciliacionBancariaKpiSupport::conteosOrigenMes(
                    $empresaId,
                    (int) $cuenta->id,
                    $mes,
                    $anio,
                );
                $ejec = ConciliacionBancariaEjecucion::query()
                    ->where('empresa_id', $empresaId)
                    ->where('cuentacaja_id', $cuenta->id)
                    ->where('mes', $mes)
                    ->where('anio', $anio)
                    ->orderByDesc('id')
                    ->first();
                $kpi = is_array($ejec?->kpi_json) ? $ejec->kpi_json : [];
                $pct = isset($kpi['pct_conciliado']) ? (float) $kpi['pct_conciliado'] : null;
                $diasCierre = isset($kpi['dias_a_cierre']) ? (int) $kpi['dias_a_cierre'] : null;
                $filas[] = [
                    'empresa_id' => $empresaId,
                    'cuentacaja_id' => (int) $cuenta->id,
                    'codigo' => (string) $cuenta->codigo,
                    'nombre' => (string) $cuenta->nombre,
                    'tiene_interbanking' => trim((string) ($cuenta->cuenta_interbanking ?? '')) !== '',
                    'pares_mes' => $nPares,
                    'grupos_mes' => $nGrupos,
                    'pares_auto' => $origenes['pares_auto'],
                    'pares_manual' => $origenes['pares_manual'],
                    'pct_conciliado' => $pct,
                    'dias_a_cierre' => $diasCierre,
                    'agenda_cerrada' => ConciliacionBancariaPeriodoLockSupport::estaMesCerradoEnAgenda($empresaId, $mes, $anio),
                    'agenda_bloqueada' => ConciliacionBancariaPeriodoLockSupport::mesBloqueadoParaUsuario($empresaId, $mes, $anio),
                    'hashes_contables' => count($hashes['contables']),
                    'hashes_banco' => count($hashes['banco']),
                    'estado' => $cierre['estado'],
                    'cerrado_at' => $cierre['cerrado_at'],
                    'pendientes_hint' => (int) ($kpi['pendientes_contables'] ?? 0) + (int) ($kpi['pendientes_banco'] ?? 0),
                ];
            }
        }

        return $filas;
    }

    /**
     * Aging de pendientes del tablero manual (contable + banco) a una fecha de corte.
     *
     * @return array{filas: list<array<string,mixed>>, resumen: array<string, mixed>}
     */
    /**
     * Reporte «sin conciliar» (pantalla, Excel, PDF, CSV): exactamente lo que la pantalla de conciliación
     * muestra como pendiente del ERP, o sea movimientos del mayor (período + anteriores) que no están en ningún cruce.
     *
     * @return array{
     *   filas: list<array<string, mixed>>,
     *   totales: array{n: int, debitos: float, creditos: float},
     *   meta: array<string, mixed>
     * }
     */
    public function movimientosSinConciliar(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?string $hasta = null,
    ): array {
        $tablero = $this->tableroManualCrudo($empresaId, $cuentacajaId, $mes, $anio, true, null);

        return $this->reporteErpDesdeTablero($tablero, $empresaId, $cuentacajaId, $mes, $anio, $hasta);
    }

    /**
     * Pendiente del ERP (mayor + cheques de stock) a partir de un tablero ya armado.
     *
     * @param  array<string, mixed>  $tablero  salida de tableroManualCrudo(incluirAnteriores = true)
     * @return array<string, mixed>
     */
    private function reporteErpDesdeTablero(
        array $tablero,
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?string $hasta = null,
    ): array {
        // Con "hasta": estado a esa fecha. Solo se excluye lo marcado ese día o antes.
        // Lo conciliado después sigue en el listado (F.Conc muestra esa fecha posterior).
        $hastaNorm = is_string($hasta) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) === 1 ? $hasta : null;
        if ($hastaNorm !== null) {
            $usados = ConciliacionBancariaMarcaSupport::hashes(
                $empresaId,
                $cuentacajaId,
                $hastaNorm,
            )[ConciliacionBancariaMarcaSupport::LADO_ERP];
        } else {
            $usados = array_fill_keys($tablero['hashes_contables'], true);
        }
        $pendientes = array_values(array_filter(
            $tablero['contables'],
            static fn (array $mov): bool => ! ConciliacionBancariaMarcaSupport::movimientoCubierto($mov, $usados),
        ));

        $cabecera = $this->cabeceraReporteSinConciliar($empresaId, $cuentacajaId, $mes, $anio);
        if ($hastaNorm !== null) {
            $cabecera['fecha_hasta'] = $hastaNorm;
        }
        $reporte = ConciliacionBancariaSinConciliarReporteSupport::armarDesdeTablero(
            $pendientes,
            $cabecera,
        );
        // Cheques y cobranzas que el mayor no trae (anteriores a su ventana o sin asiento): salen del stock de cheques.
        $clavesMayor = [];
        foreach ($tablero['contables'] as $mov) {
            $i = ConciliacionBancariaSinConciliarReporteSupport::identidadContable($mov);
            if ($i['tip'] !== '') {
                $clavesMayor[strtoupper(trim($i['tip'])).'|'.(ltrim(trim($i['numero']), '0') ?: '0')] = true;
            }
        }
        $reporte = ConciliacionBancariaSinConciliarReporteSupport::sumarChequesDeStock(
            $reporte,
            $empresaId,
            $cuentacajaId,
            $tablero['ventana_hist_desde'] ?? null,
            $usados,
            $clavesMayor,
            $hastaNorm,
        );
        if ($hastaNorm !== null) {
            $reporte = ConciliacionBancariaSinConciliarReporteSupport::limitarHasta($reporte, $hastaNorm);
            $reporte = ConciliacionBancariaSinConciliarReporteSupport::completarFConcPosteriores(
                $reporte,
                ConciliacionBancariaMarcaSupport::fechasPosterioresAlCorte($empresaId, $cuentacajaId, $hastaNorm),
            );
        }

        return ConciliacionBancariaSinConciliarReporteSupport::marcarChequesAnulados($reporte, $empresaId, $cuentacajaId);
    }

    /**
     * Mismo listado, del lado Interbanking: movimientos del extracto que la pantalla de conciliación
     * muestra como pendientes del banco (no están en ningún cruce).
     *
     * @return array<string, mixed>
     */
    public function movimientosInterbankingSinConciliar(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?string $hasta = null,
    ): array {
        $tablero = $this->tableroManualCrudo($empresaId, $cuentacajaId, $mes, $anio, true, null, true);
        $hastaNorm = is_string($hasta) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) === 1 ? $hasta : null;
        if ($hastaNorm !== null) {
            $usados = ConciliacionBancariaMarcaSupport::hashes(
                $empresaId,
                $cuentacajaId,
                $hastaNorm,
            )[ConciliacionBancariaMarcaSupport::LADO_BANCO];
        } else {
            $usados = array_fill_keys($tablero['hashes_banco'], true);
        }
        $pendientes = array_values(array_filter(
            $tablero['banco'],
            static fn (array $mov): bool => ! isset($usados[(string) ($mov['hash'] ?? '')]),
        ));

        $cabecera = $this->cabeceraReporteSinConciliar($empresaId, $cuentacajaId, $mes, $anio);
        if ($hastaNorm !== null) {
            $cabecera['fecha_hasta'] = $hastaNorm;
        }
        $cabecera['pendientes_banco'] = $pendientes;
        $reporte = ConciliacionBancariaSinConciliarReporteSupport::armarInterbanking($cabecera);
        if ($hastaNorm !== null) {
            $reporte = ConciliacionBancariaSinConciliarReporteSupport::limitarHasta($reporte, $hastaNorm);
        }

        return $reporte;
    }

    /**
     * Todo lo que hoy figura pendiente (sin cruce ni marca) del lado ERP y del banco, con el hash de cada movimiento.
     * Lo usa el comando que carga las marcas de conciliado desde el Excel de Contaduría.
     *
     * @return array{contables: list<array<string, mixed>>, banco: list<array<string, mixed>>, ventana_hist_desde: ?string}
     */
    public function universoPendiente(int $empresaId, int $cuentacajaId, int $mes, int $anio): array
    {
        $tablero = $this->tableroManualCrudo($empresaId, $cuentacajaId, $mes, $anio, true, null, true);
        $usadosC = array_fill_keys($tablero['hashes_contables'], true);
        $usadosB = array_fill_keys($tablero['hashes_banco'], true);

        return [
            'contables' => array_values(array_filter(
                $tablero['contables'],
                static fn (array $m): bool => ! ConciliacionBancariaMarcaSupport::movimientoCubierto($m, $usadosC),
            )),
            'banco' => array_values(array_filter(
                $tablero['banco'],
                static fn (array $m): bool => ! isset($usadosB[(string) ($m['hash'] ?? '')]),
            )),
            'ventana_hist_desde' => $tablero['ventana_hist_desde'] ?? null,
        ];
    }

    /**
     * Hace que las solapas de la pantalla de conciliación muestren lo mismo que el módulo: lo pendiente es lo que
     * no tiene cruce, grupo ni marca de conciliado (igual que los reportes «sin conciliar»), del lado ERP y del
     * lado banco. La carátula se recalcula con esas mismas listas, así que «Diferencia» cierra solo cuando todo
     * lo que falta conciliar está a la vista.
     *
     * @param  array<string, mixed>  $resultado  Salida armada de ejecutar() (cabecera, banco, saldos)
     * @return array<string, mixed>
     */
    public function alinearResultadoConModulo(array $resultado): array
    {
        $empresaId = (int) ($resultado['empresa_id'] ?? 0);
        $cuentacaja = $resultado['cuentacaja'] ?? null;
        $cuentacajaId = (int) (is_object($cuentacaja) ? $cuentacaja->id : ($cuentacaja['id'] ?? 0));
        $mes = (int) ($resultado['mes'] ?? 0);
        $anio = (int) ($resultado['anio'] ?? 0);
        $fechaHasta = (string) ($resultado['fecha_hasta'] ?? '');
        if ($empresaId <= 0 || $cuentacajaId <= 0 || $mes <= 0 || $anio <= 0) {
            return $resultado;
        }

        $tablero = $this->tableroManualCrudo($empresaId, $cuentacajaId, $mes, $anio, true, null, true);
        $erp = $this->reporteErpDesdeTablero($tablero, $empresaId, $cuentacajaId, $mes, $anio, $fechaHasta);

        // Mismo criterio que el lado ERP / Interbanking sin conciliar: con fecha_hasta del período
        // solo cuentan marcas ≤ ese día. Lo conciliado después (p. ej. 11/12) sigue pendiente en noviembre.
        $hastaNorm = is_string($fechaHasta) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaHasta) === 1
            ? $fechaHasta
            : null;
        if ($hastaNorm !== null) {
            $usadosB = ConciliacionBancariaMarcaSupport::hashes(
                $empresaId,
                $cuentacajaId,
                $hastaNorm,
            )[ConciliacionBancariaMarcaSupport::LADO_BANCO];
        } else {
            $usadosB = array_fill_keys($tablero['hashes_banco'], true);
        }
        $pendBanco = array_values(array_filter(
            $tablero['banco'],
            static fn (array $mov): bool => ! isset($usadosB[(string) ($mov['hash'] ?? '')]),
        ));
        $hashPendBanco = [];
        foreach ($pendBanco as $mov) {
            $hashPendBanco[(string) ($mov['hash'] ?? '')] = true;
        }

        $cheques = [];
        $anulas = [];
        $otros = [];
        $netoCheques = 0.0;
        $netoAnulas = 0.0;
        $netoOtros = 0.0;
        foreach ($erp['filas'] as $fila) {
            $tip = strtoupper(trim((string) ($fila['tip'] ?? '')));
            $neto = (float) ($fila['debito'] ?? 0) - (float) ($fila['credito'] ?? 0);
            if (in_array($tip, ['ANULA', 'ACP'], true)) {
                $anulas[] = $this->filaChequePantalla($fila);
                $netoAnulas += $neto;
            } elseif (in_array($tip, ['CHP', 'CHD', 'CHQ', 'CHE'], true)) {
                $cheques[] = $this->filaChequePantalla($fila);
                $netoCheques += $neto;
            } else {
                $otros[] = $this->filaOtroPantalla($fila);
                $netoOtros += $neto;
            }
        }
        $netoCheques = round($netoCheques, 2);
        $netoAnulas = round($netoAnulas, 2);
        $netoOtros = round($netoOtros, 2);
        $sumaCheques = round($netoCheques + $netoAnulas, 2);

        $partBanco = ConciliacionBancariaPendienteSupport::particionarBanco($pendBanco);
        $sumaBanco = round((float) $partBanco['suma_creditos'] + (float) $partBanco['suma_debitos'], 2);

        // Gastos de Interbanking que todavía no tienen asiento. Los que siguen sin conciliar
        // ya están en «Pendientes banco». Los cruzados contra un egreso u otro asiento no se suman.
        $documentoGastos = is_array($resultado['documento_gastos'] ?? null) ? $resultado['documento_gastos'] : [];
        $gastosPendientes = 0.0;
        if (empty($documentoGastos['ya_generado'])) {
            $movimientosBancoGastos = is_array($resultado['movimientos_banco'] ?? null) ? array_values($resultado['movimientos_banco']) : [];
            $codigosGastos = is_array($resultado['codigos_saldo_excel'] ?? null) ? $resultado['codigos_saldo_excel'] : [];
            $gastosPendientes = ConciliacionBancariaCodificacionSupport::sumarGastosSinContabilizar(
                $movimientosBancoGastos,
                $codigosGastos,
                $hashPendBanco,
                $this->hashesBancoConAsiento($cuentacajaId, $movimientosBancoGastos),
            );
        }

        $saldoBanco = (float) ($resultado['saldo_banco'] ?? 0);
        $saldoContable = (float) ($resultado['saldo_contable'] ?? 0);
        $saldoAjustado = round($saldoBanco + $sumaCheques + $netoOtros - $sumaBanco - $gastosPendientes, 2);
        $diferencia = round($saldoContable - $saldoAjustado, 2);

        $resultado['pendientes_erp_modulo'] = $erp['filas'];
        $resultado['pendientes_cheques_cpromae'] = $cheques;
        $resultado['pendientes_cheques_anulas'] = $anulas;
        $resultado['pendientes_cheques_caratula'] = $cheques;
        $resultado['pendientes_cheques_fuente'] = 'erp_modulo';
        $resultado['suma_pendientes_cheques'] = round(-1 * $netoCheques, 2);
        $resultado['suma_pendientes_cheques_caratula'] = round(-1 * $netoCheques, 2);
        $resultado['suma_anulas_cheque_caratula'] = $netoAnulas;
        $resultado['pendientes_contables_otros'] = $otros;
        $resultado['suma_pendientes_contables_otros'] = $netoOtros;
        $resultado['suma_pendientes_contables'] = $sumaCheques;
        $resultado['pendientes_banco'] = $pendBanco;
        $resultado['pendientes_banco_caratula'] = $pendBanco;
        $resultado['pendientes_banco_creditos'] = $partBanco['creditos'];
        $resultado['pendientes_banco_debitos'] = $partBanco['debitos'];
        $resultado['suma_pendientes_banco'] = $sumaBanco;
        $resultado['suma_pendientes_banco_creditos'] = $partBanco['suma_creditos'];
        $resultado['suma_pendientes_banco_debitos'] = $partBanco['suma_debitos'];
        $resultado['saldo_banco_ajustado'] = $saldoAjustado;
        $resultado['diferencia'] = $diferencia;
        $resultado['residuales'] = ConciliacionBancariaResidualReglaSupport::clasificarPendientes($pendBanco);

        $caratula = is_array($resultado['caratula'] ?? null) ? $resultado['caratula'] : [];
        $caratula['cheques_no_acreditados'] = $sumaCheques;
        $caratula['pendientes_erp_otros'] = $netoOtros;
        $caratula['pendientes_banco_neto'] = round(-1 * $sumaBanco, 2);
        $caratula['gastos_bancarios_pendientes'] = round(-1 * $gastosPendientes, 2);
        // «Movimientos pendientes de soporte»: otros del ERP, pendientes del banco y gastos de
        // Interbanking que todavía no tienen asiento.
        $caratula['movimientos_pendientes_banco'] = round($netoOtros - $sumaBanco - $gastosPendientes, 2);
        $caratula['saldo_banco_ajustado'] = $saldoAjustado;
        $caratula['diferencia'] = $diferencia;
        $caratula['cheques_modo'] = 'erp_modulo';
        $caratula['cheques_pendientes_n'] = count($cheques) + count($anulas);
        $caratula['cheques_caratula_n'] = count($cheques) + count($anulas);
        $resultado['caratula'] = $caratula;
        $resultado['alineado_modulo'] = true;

        // Estado de conciliación de cada movimiento bancario del mes, según el módulo.
        $movimientosBanco = is_array($resultado['movimientos_banco'] ?? null) ? array_values($resultado['movimientos_banco']) : [];
        if (is_array($resultado['movimientos_saldo'] ?? null)) {
            foreach (array_values($resultado['movimientos_saldo']) as $i => $fila) {
                $hash = (string) ($movimientosBanco[$i]['hash'] ?? '');
                $fila['hash'] = $hash;
                $fila['conciliado'] = $hash !== '' && ! isset($hashPendBanco[$hash]);
                $resultado['movimientos_saldo'][$i] = $fila;
            }
        }
        if (is_array($resultado['cruce_cheques_ib']['filas'] ?? null)) {
            foreach ($resultado['cruce_cheques_ib']['filas'] as $i => $fila) {
                $hash = (string) ($fila['hash'] ?? '');
                $resultado['cruce_cheques_ib']['filas'][$i]['conciliado'] = $hash !== '' && ! isset($hashPendBanco[$hash]);
            }
        }
        $resultado['gastos_resumen'] = ConciliacionBancariaCodificacionSupport::resumirGastosDiarios(
            $movimientosBanco,
            is_array($resultado['codigos_saldo_excel'] ?? null) ? $resultado['codigos_saldo_excel'] : [],
            $hashPendBanco,
        );

        return $resultado;
    }

    /**
     * Hashes de Interbanking cruzados contra un movimiento del mayor (par 1:1 o grupo con lado contable).
     *
     * @param  list<array<string, mixed>>  $movimientos
     * @return array<string, true>
     */
    private function hashesBancoConAsiento(int $cuentacajaId, array $movimientos): array
    {
        $hashes = [];
        foreach ($movimientos as $mov) {
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash !== '') {
                $hashes[$hash] = true;
            }
        }
        if ($hashes === [] || $cuentacajaId <= 0) {
            return [];
        }

        $buscados = array_keys($hashes);
        $conAsiento = [];

        $lineas = ConciliacionBancariaGrupoLinea::query()
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('lado', ConciliacionBancariaGrupoLinea::LADO_BANCO)
            ->whereIn('hash', $buscados)
            ->get(['hash', 'grupo_id']);
        $grupoIds = $lineas->pluck('grupo_id')->unique()->filter()->values();
        $gruposConContable = $grupoIds->isEmpty()
            ? []
            : ConciliacionBancariaGrupoLinea::query()
                ->whereIn('grupo_id', $grupoIds)
                ->where('lado', ConciliacionBancariaGrupoLinea::LADO_CONTABLE)
                ->pluck('grupo_id')
                ->flip()
                ->all();
        foreach ($lineas as $linea) {
            if (isset($gruposConContable[$linea->grupo_id])) {
                $conAsiento[(string) $linea->hash] = true;
            }
        }

        ConciliacionBancariaPar::query()
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereIn('hash_banco', $buscados)
            ->whereNotNull('hash_contable')
            ->where('hash_contable', '!=', '')
            ->pluck('hash_banco')
            ->each(function ($hash) use (&$conAsiento): void {
                $hash = (string) $hash;
                if ($hash !== '') {
                    $conAsiento[$hash] = true;
                }
            });

        return $conAsiento;
    }

    /**
     * Fila del reporte «sin conciliar» → forma que usan la pantalla y el Excel en la solapa de cheques.
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    private function filaChequePantalla(array $fila): array
    {
        $debe = round((float) ($fila['debito'] ?? 0), 2);
        $haber = round((float) ($fila['credito'] ?? 0), 2);

        return [
            'tip' => (string) ($fila['tip'] ?? ''),
            'numero_cheque' => (string) ($fila['numero'] ?? ''),
            'fecha_emision' => $this->isoDesdeOrdenOTexto($fila['f_mov_ord'] ?? null),
            'fecha_cheque' => $this->isoDesdeOrdenOTexto($fila['f_dev'] ?? null),
            'fecha_entrega' => $this->isoDesdeOrdenOTexto($fila['f_entr'] ?? null),
            'fecha_conciliacion' => null,
            'entregado_a' => (string) ($fila['detalle'] ?? ''),
            'importe' => $haber > 0 ? $haber : -$debe,
            'debe' => $debe > 0 ? $debe : null,
            'haber' => $haber > 0 ? $haber : null,
            'incluye_caratula' => true,
            'hash' => (string) ($fila['hash'] ?? ''),
            'cheque_id' => $fila['cheque_id'] ?? null,
            'asiento_id' => (int) ($fila['asiento_id'] ?? 0),
        ];
    }

    /**
     * Fila del reporte «sin conciliar» → forma de movimiento del mayor (solapa «Pendientes otros»).
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    private function filaOtroPantalla(array $fila): array
    {
        $iso = $this->isoDesdeOrdenOTexto($fila['f_mov_ord'] ?? null);
        $numero = trim((string) ($fila['numero'] ?? ''));
        $detalle = trim((string) ($fila['detalle'] ?? ''));

        return [
            'fecha' => $iso,
            'fecha_fmt' => $iso !== null ? Carbon::parse($iso)->format('d/m/Y') : '',
            'tipo_comp' => (string) ($fila['tip'] ?? ''),
            'nro_asiento_fmt' => $numero !== '' ? $numero : ((int) ($fila['asiento_id'] ?? 0) > 0 ? (string) $fila['asiento_id'] : ''),
            'descripcion' => $detalle !== '' ? $detalle : trim((string) ($fila['detalle_concepto'] ?? '')),
            'debe' => round((float) ($fila['debito'] ?? 0), 2),
            'haber' => round((float) ($fila['credito'] ?? 0), 2),
            'hash' => (string) ($fila['hash'] ?? ''),
        ];
    }

    /**
     * Acepta `Ymd` (orden) o el texto `d/m/y` / `d/m/Y` del reporte; devuelve `Y-m-d` o null.
     */
    private function isoDesdeOrdenOTexto(mixed $raw): ?string
    {
        $s = trim((string) $raw);
        if ($s === '' || $s === '---' || $s === '00000000') {
            return null;
        }
        try {
            if (preg_match('/^\d{8}$/', $s)) {
                return Carbon::createFromFormat('Ymd', $s)->toDateString();
            }
            if (preg_match('#^\d{1,2}/\d{1,2}/\d{2}$#', $s)) {
                return Carbon::createFromFormat('d/m/y', $s)->toDateString();
            }
            if (preg_match('#^\d{1,2}/\d{1,2}/\d{4}$#', $s)) {
                return Carbon::createFromFormat('d/m/Y', $s)->toDateString();
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function cabeceraReporteSinConciliar(int $empresaId, int $cuentacajaId, int $mes, int $anio): array
    {
        $desde = Carbon::createFromDate($anio, $mes, 1)->startOfDay();

        return [
            'empresa_id' => $empresaId,
            'cuentacaja' => Cuentacaja::query()->find($cuentacajaId),
            'mes' => $mes,
            'anio' => $anio,
            'fecha_desde' => $desde->toDateString(),
            'fecha_hasta' => $desde->copy()->endOfMonth()->toDateString(),
        ];
    }

    public function agingPendientes(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        ?string $fechaCorte = null,
    ): array {
        $tablero = $this->tableroManual($empresaId, $cuentacajaId, $mes, $anio, true, null);
        $corte = $fechaCorte ? Carbon::parse($fechaCorte)->startOfDay() : Carbon::createFromDate($anio, $mes, 1)->endOfMonth();
        $hashesC = array_fill_keys($tablero['hashes_contables'] ?? [], true);
        $hashesB = array_fill_keys($tablero['hashes_banco'] ?? [], true);

        $filas = [];
        foreach ($tablero['contables'] ?? [] as $mov) {
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash !== '' && isset($hashesC[$hash])) {
                continue;
            }
            $fecha = Carbon::parse(substr((string) ($mov['fecha'] ?? $corte->toDateString()), 0, 10));
            $dias = (int) $fecha->diffInDays($corte, false);
            if ($dias < 0) {
                $dias = 0;
            }
            $filas[] = [
                'lado' => 'contable',
                'fecha' => $fecha->format('d/m/Y'),
                'dias' => $dias,
                'bucket' => self::bucketAging($dias),
                'detalle' => trim(($mov['tipo_comp'] ?? '').' '.($mov['descripcion'] ?? '')),
                'importe' => (float) ($mov['importe'] ?? 0),
                'hash' => $hash,
            ];
        }
        foreach ($tablero['banco'] ?? [] as $mov) {
            $hash = (string) ($mov['hash'] ?? '');
            if ($hash !== '' && isset($hashesB[$hash])) {
                continue;
            }
            $fecha = Carbon::parse(substr((string) ($mov['process_date'] ?? $corte->toDateString()), 0, 10));
            $dias = (int) $fecha->diffInDays($corte, false);
            if ($dias < 0) {
                $dias = 0;
            }
            $filas[] = [
                'lado' => 'banco',
                'fecha' => $fecha->format('d/m/Y'),
                'dias' => $dias,
                'bucket' => self::bucketAging($dias),
                'detalle' => trim(($mov['code_description_ib'] ?? '').' '.($mov['voucher_number'] ?? '')),
                'importe' => (float) ($mov['importe'] ?? 0),
                'hash' => $hash,
            ];
        }

        usort($filas, static fn ($a, $b) => $b['dias'] <=> $a['dias']);

        $resumen = [
            '0-7' => 0,
            '8-30' => 0,
            '31-60' => 0,
            '61+' => 0,
            'total' => count($filas),
            'importe_abs' => 0.0,
        ];
        foreach ($filas as $f) {
            $resumen[$f['bucket']]++;
            $resumen['importe_abs'] += abs((float) $f['importe']);
        }

        return ['filas' => $filas, 'resumen' => $resumen];
    }

    private static function bucketAging(int $dias): string
    {
        if ($dias <= 7) {
            return '0-7';
        }
        if ($dias <= 30) {
            return '8-30';
        }
        if ($dias <= 60) {
            return '31-60';
        }

        return '61+';
    }

    /**
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function enriquecerConGobernanzaIa(
        array $resultado,
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
    ): array {
        $skill = SugerirParesConciliacionBancariaSkill::NOMBRE;
        if (! $this->skillRegistry->tiene($skill) || ! $this->aiPolicy->puedeEjecutar($skill)) {
            return $resultado;
        }

        $snapshot = [
            'pares_nuevos' => $resultado['pares_nuevos'] ?? [],
            'pendientes_contables' => $resultado['pendientes_contables_cheques']
                ?? $resultado['pendientes_contables']
                ?? [],
            'pendientes_contables_todos' => $resultado['pendientes_contables'] ?? [],
            'pendientes_contables_otros' => $resultado['pendientes_contables_otros'] ?? [],
            'pendientes_banco' => $resultado['pendientes_banco'] ?? [],
            'diferencia' => $resultado['diferencia'] ?? 0,
            'suma_pendientes_contables' => $resultado['suma_pendientes_contables'] ?? 0,
            'suma_pendientes_contables_otros' => $resultado['suma_pendientes_contables_otros'] ?? 0,
            'suma_pendientes_banco' => $resultado['suma_pendientes_banco'] ?? 0,
            'excel_comparacion' => $resultado['excel_comparacion'] ?? null,
        ];

        $skillResult = $this->skillRegistry->ejecutar($skill, new AiSkillContext(
            entradas: [
                'snapshot' => $snapshot,
                'cuentacaja_id' => $cuentacajaId,
                'mes' => $mes,
                'anio' => $anio,
            ],
            empresaId: $empresaId,
            entidadTipo: SugerirParesConciliacionBancariaSkill::ENTIDAD,
        ));

        if (! $skillResult->ok) {
            $resultado['ai_anomalias'] = [];
            $resultado['ai_score'] = null;
            $resultado['ai_advertencias'] = [$skillResult->error ?? 'No se pudo evaluar anomalías IA.'];

            return $resultado;
        }

        $resultado['ai_decision_id'] = $skillResult->decisionId;
        $resultado['ai_score'] = $skillResult->score;
        $resultado['ai_anomalias'] = $skillResult->datos['anomalias'] ?? [];
        $resultado['ai_resumen'] = $skillResult->datos['resumen'] ?? [];
        $resultado['ai_advertencias'] = $skillResult->advertencias;

        $anomalias = is_array($resultado['ai_anomalias']) ? $resultado['ai_anomalias'] : [];
        if ($anomalias !== []) {
            $resultado['ai_plan'] = AiAgenteOperativoSupport::planDesdeAnomaliasConciliacion(
                $anomalias,
                [
                    'mes' => $mes,
                    'anio' => $anio,
                    'cuentacaja_id' => $cuentacajaId,
                ]
            );
            $evento = AiAgenteEventoDispatcherSupport::registrar([
                'evento' => AiAgenteOperativoSupport::EVENTO_DESVIO_CONCILIACION,
                'origen' => 'contable.conciliacion_bancaria',
                'severidad' => count(array_filter($anomalias, static fn ($a) => ($a['severidad'] ?? '') === 'alta')) > 0
                    ? 'alta'
                    : 'media',
                'entidad_tipo' => 'cuentacaja',
                'entidad_id' => $cuentacajaId,
                'empresa_id' => $empresaId,
                'resumen' => $resultado['ai_plan']['resumen'] ?? (count($anomalias).' anomalía(s) de conciliación'),
                'payload' => [
                    'mes' => $mes,
                    'anio' => $anio,
                    'anomalias' => count($anomalias),
                    'ai_decision_id' => $skillResult->decisionId,
                ],
                'plan_params' => [
                    'fecha_desde' => sprintf('%04d-%02d-01', $anio, $mes),
                    'fecha_hasta' => date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $anio, $mes))),
                ],
            ]);
            if ($evento) {
                $resultado['ai_agente_evento_id'] = $evento->id;
            }
        }

        return $resultado;
    }

    /**
     * @param  list<array<string, mixed>>  $filasMayor
     * @return list<array<string, mixed>>
     */
    private function extraerMovimientosContables(array $filasMayor, int $cuentacajaId): array
    {
        $movs = [];
        $marcados = $this->hashesMarcaErpCuenta($cuentacajaId);

        foreach ($filasMayor as $fila) {
            if (($fila['tipo_fila'] ?? '') !== 'detalle') {
                continue;
            }

            $fila['origen'] = 'mayor';
            $fila['hash'] = ConciliacionBancariaHashSupport::resolverHashContable($cuentacajaId, $fila, $marcados);
            $movs[] = $fila;
        }

        return ConciliacionBancariaReemplazoEcheqSupport::enriquecer($movs, 0, $cuentacajaId);
    }

    /** @var array<int, array<string, true>> */
    private array $hashesMarcaErpPorCuenta = [];

    /**
     * Hashes del lado ERP ya marcados en la cuenta (sin filtros de ignorados): sirven solo para
     * reconocer con qué variante de la descripción quedó grabada la marca.
     *
     * @return array<string, true>
     */
    private function hashesMarcaErpCuenta(int $cuentacajaId): array
    {
        if (isset($this->hashesMarcaErpPorCuenta[$cuentacajaId])) {
            return $this->hashesMarcaErpPorCuenta[$cuentacajaId];
        }

        $out = [];
        if (Schema::hasTable('conciliacion_bancaria_marca')) {
            foreach (DB::table('conciliacion_bancaria_marca')
                ->where('cuentacaja_id', $cuentacajaId)
                ->where('lado', ConciliacionBancariaMarcaSupport::LADO_ERP)
                ->pluck('hash') as $hash) {
                $out[(string) $hash] = true;
            }
        }

        return $this->hashesMarcaErpPorCuenta[$cuentacajaId] = $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cargarMovimientosInterbanking(
        int $empresaId,
        string $cuentaInterbanking,
        Carbon $desde,
        Carbon $hasta,
        int $cuentacajaId,
    ): array {
        if ($hasta->lt($desde)) {
            return [];
        }

        $rows = InterbankingMovimiento::query()
            ->where('empresa_id', $empresaId)
            ->where('account_number', $cuentaInterbanking)
            ->whereDate('process_date', '>=', $desde->toDateString())
            ->whereDate('process_date', '<=', $hasta->toDateString())
            ->orderBy('process_date')
            ->orderBy('id')
            ->get();

        $movs = [];
        foreach ($rows as $row) {
            $arr = $row->toArray();
            $arr['hash'] = ConciliacionBancariaHashSupport::hashBanco($cuentacajaId, (string) $row->dedupe_hash);
            $movs[] = $arr;
        }

        return ConciliacionBancariaMovimientoBancoSupport::descartarDuplicadoDiaAnteriores($movs);
    }

    /**
     * Vacío = último día del mes. Una fecha pedida tiene que caer dentro del período.
     */
    private function acotarFechaHasta(Carbon $fechaDesde, Carbon $finMes, mixed $pedida): Carbon
    {
        if ($pedida === null || $pedida === '') {
            return $finMes->copy();
        }

        try {
            $fecha = $pedida instanceof Carbon
                ? $pedida->copy()->startOfDay()
                : Carbon::parse((string) $pedida)->startOfDay();
        } catch (\Throwable) {
            throw new RuntimeException('La fecha hasta no es válida.');
        }

        if ($fecha->lt($fechaDesde) || $fecha->gt($finMes->copy()->startOfDay())) {
            throw new RuntimeException(
                'La fecha hasta '.$fecha->format('d/m/Y').' tiene que estar dentro de '.$fechaDesde->format('m/Y').'.'
            );
        }

        return $fecha->endOfDay();
    }

    private function resolverSaldoBanco(int $empresaId, string $cuentaInterbanking, Carbon $fechaHasta): float
    {
        return InterbankingSaldoResolverSupport::saldoEnFecha($empresaId, $cuentaInterbanking, $fechaHasta);
    }

    private function resolverFechaMinimaInterbanking(int $empresaId, string $cuentaInterbanking): ?Carbon
    {
        $min = InterbankingMovimiento::query()
            ->where('empresa_id', $empresaId)
            ->where('account_number', $cuentaInterbanking)
            ->min('process_date');

        if ($min === null || $min === '') {
            return null;
        }

        try {
            return Carbon::parse($min)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $resultadoMayor
     */
    private function resolverSaldoContable(array $resultadoMayor, int $codigoCuenta): float
    {
        foreach ($resultadoMayor['secciones'] ?? [] as $seccion) {
            if ((int) ($seccion['cuenta'] ?? 0) !== $codigoCuenta) {
                continue;
            }

            $saldoInicial = (float) ($seccion['saldo_ejercicio_inicial'] ?? $seccion['saldo_inicial'] ?? 0);
            $delta = (float) ($seccion['total_debe'] ?? 0) - (float) ($seccion['total_haber'] ?? 0);

            return round($saldoInicial + $delta, 2);
        }

        return 0.0;
    }

    /**
     * @param  list<array{contable: array<string,mixed>, banco: array<string,mixed>}>  $pares
     */
    public function persistirParesConciliados(int $empresaId, int $cuentacajaId, array $pares, ?int $usuarioId): int
    {
        $antes = ConciliacionBancariaPar::query()->where('cuentacaja_id', $cuentacajaId)->count();
        $this->persistirPares($empresaId, $cuentacajaId, $pares, $usuarioId);

        return ConciliacionBancariaPar::query()->where('cuentacaja_id', $cuentacajaId)->count() - $antes;
    }

    /**
     * Hashes ya conciliados de la cuenta (todos los períodos): un movimiento está conciliado si y solo si
     * tiene marca. Los cruces y grupos escriben sus marcas (ver los observers); acá no se deduce nada.
     *
     * Con $hastaYmd: solo marcas con fecha_conciliacion ≤ esa fecha (estado “al día” del período).
     *
     * @return array{contables: array<string, true>, banco: array<string, true>}
     */
    public function hashesConciliadosCuenta(int $empresaId, int $cuentacajaId, ?string $hastaYmd = null): array
    {
        $marcas = ConciliacionBancariaMarcaSupport::hashes($empresaId, $cuentacajaId, $hastaYmd);

        return [
            'contables' => $marcas[ConciliacionBancariaMarcaSupport::LADO_ERP],
            'banco' => $marcas[ConciliacionBancariaMarcaSupport::LADO_BANCO],
        ];
    }

    /**
     * Marca el egreso de gastos bancarios generado por el proceso de conciliación.
     * El extracto ya se concilió; el EGR es el documento contable y queda con marca (fecha + usuario).
     * Idempotente: si ya tiene marca, no hace nada.
     */
    public function marcarEgresoGastosBancarios(
        int $empresaId,
        int $cuentacajaId,
        int $cajaMovimientoId,
        int $mes,
        int $anio,
        ?int $usuarioId,
    ): ?ConciliacionBancariaPar {
        if ($cajaMovimientoId <= 0) {
            return null;
        }

        $contable = $this->buscarContablePorCajaMovimiento($empresaId, $cuentacajaId, $cajaMovimientoId, $mes, $anio);
        if ($contable === null) {
            throw new RuntimeException(
                'Se generó el egreso de gastos, pero no aparece en el mayor para marcarlo conciliado.'
            );
        }

        $hashC = (string) ($contable['hash'] ?? '');
        $hashes = $this->hashesConciliadosCuenta($empresaId, $cuentacajaId);
        if ($hashC !== '' && isset($hashes['contables'][$hashC])) {
            return ConciliacionBancariaPar::query()
                ->where('cuentacaja_id', $cuentacajaId)
                ->where('hash_contable', $hashC)
                ->first();
        }

        return $this->marcarContableConParSintetico($empresaId, $cuentacajaId, $contable, $usuarioId, 'gasto_doc');
    }

    /**
     * Cierre de un movimiento contable sin línea real de banco (documento de gastos / cierre Contaduría).
     * Escribe el par sintético; el observer deja la marca (fecha + usuario).
     *
     * @param  array<string, mixed>  $contable
     */
    public function marcarContableConParSintetico(
        int $empresaId,
        int $cuentacajaId,
        array $contable,
        ?int $usuarioId,
        string $origen = 'gasto_doc',
    ): ConciliacionBancariaPar {
        $hashC = (string) ($contable['hash'] ?? '');
        if ($hashC === '') {
            throw new RuntimeException('El movimiento contable no tiene identificador para conciliar.');
        }
        if (ConciliacionBancariaPar::query()->where('cuentacaja_id', $cuentacajaId)->where('hash_contable', $hashC)->exists()) {
            return ConciliacionBancariaPar::query()
                ->where('cuentacaja_id', $cuentacajaId)
                ->where('hash_contable', $hashC)
                ->firstOrFail();
        }

        $parSint = $this->parSinteticoDesdeContable($contable);
        $fechaCont = self::fechaDesdeYmdOString($contable['fecha'] ?? $contable['fecha_fmt'] ?? null);
        $this->assertEditableDesdeFechas($empresaId, $cuentacajaId, $fechaCont, $fechaCont, $usuarioId);

        $cuando = $fechaCont !== null
            ? Carbon::parse($fechaCont)->endOfDay()
            : now();
        if ($cuando->isFuture()) {
            $cuando = now();
        }

        try {
            $par = ConciliacionBancariaPar::query()->create([
                'empresa_id' => $empresaId,
                'cuentacaja_id' => $cuentacajaId,
                'hash_contable' => $hashC,
                'hash_banco' => (string) $parSint['banco']['hash'],
                'contable_json' => $parSint['contable'],
                'banco_json' => $parSint['banco'],
                'fecha_contable' => $fechaCont,
                'fecha_banco' => $fechaCont,
                'importe' => ConciliacionBancariaHashSupport::importeFirmadoContable($contable),
                'origen' => mb_substr($origen !== '' ? $origen : 'gasto_doc', 0, 20),
                'score' => null,
                'conciliado_por_usuario_id' => $usuarioId,
                'conciliado_at' => $cuando,
            ]);

            return $par->fresh() ?? $par;
        } catch (QueryException $e) {
            throw new RuntimeException('No se pudo marcar el egreso de gastos como conciliado.', 0, $e);
        }
    }

    /**
     * @return array{contable: array<string,mixed>, banco: array<string,mixed>}
     */
    private function parSinteticoDesdeContable(array $mov): array
    {
        $hashC = (string) ($mov['hash'] ?? '');
        $imp = ConciliacionBancariaHashSupport::importeFirmadoContable($mov);
        $mov['conciliacion_modo'] = 'gasto_documento';
        $hashB = hash('sha256', 'cierre_excel|banco|'.$hashC);

        return [
            'contable' => $mov,
            'banco' => [
                'hash' => $hashB,
                'process_date' => (string) ($mov['fecha'] ?? ''),
                'code_description_ib' => 'GASTO DOCUMENTO',
                'code_description_bank' => 'Egreso de gastos bancarios',
                'voucher_number' => 0,
                'amount' => abs($imp),
                'debit_credit_type' => $imp < 0 ? 'D' : 'C',
                'conciliacion_modo' => 'gasto_documento',
                'dedupe_hash' => 'cierre_excel|banco|'.$hashC,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buscarContablePorCajaMovimiento(
        int $empresaId,
        int $cuentacajaId,
        int $cajaMovimientoId,
        int $mes,
        int $anio,
    ): ?array {
        $tablero = $this->tableroManualCrudo($empresaId, $cuentacajaId, $mes, $anio, true, null);
        foreach ($tablero['contables'] as $mov) {
            if (! is_array($mov)) {
                continue;
            }
            $id = (int) ($mov['caja_movimiento_id'] ?? 0);
            if ($id <= 0) {
                $id = (int) (($mov['asiento_fks']['caja_movimiento_id'] ?? 0));
            }
            if ($id === $cajaMovimientoId) {
                return $mov;
            }
        }

        $nro = (string) (DB::table('caja_movimiento')->where('id', $cajaMovimientoId)->value('numerotransaccion') ?? '');
        $nro = ltrim($nro, '0') ?: $nro;
        if ($nro === '') {
            return null;
        }
        foreach ($tablero['contables'] as $mov) {
            if (! is_array($mov)) {
                continue;
            }
            if (strtoupper(trim((string) ($mov['tipo_comp'] ?? ''))) !== 'EGR') {
                continue;
            }
            $nroMov = ltrim((string) ($mov['nro'] ?? ''), '0') ?: (string) ($mov['nro'] ?? '');
            if ($nroMov === $nro) {
                return $mov;
            }
        }

        return null;
    }

    /**
     * @param  list<array{contable: array<string,mixed>, banco: array<string,mixed>}>  $pares
     */
    private function persistirPares(int $empresaId, int $cuentacajaId, array $pares, ?int $usuarioId): void
    {
        DB::transaction(function () use ($empresaId, $cuentacajaId, $pares, $usuarioId) {
            foreach ($pares as $par) {
                $cont = $par['contable'];
                $banco = $par['banco'];
                $hashC = (string) ($cont['hash'] ?? '');
                $hashB = (string) ($banco['hash'] ?? '');

                if ($hashC === '' || $hashB === '') {
                    continue;
                }

                if (ConciliacionBancariaPar::query()->where('cuentacaja_id', $cuentacajaId)->where('hash_contable', $hashC)->exists()) {
                    continue;
                }
                if (ConciliacionBancariaPar::query()->where('cuentacaja_id', $cuentacajaId)->where('hash_banco', $hashB)->exists()) {
                    continue;
                }

                $creado = ConciliacionBancariaPar::query()->create([
                    'empresa_id' => $empresaId,
                    'cuentacaja_id' => $cuentacajaId,
                    'hash_contable' => $hashC,
                    'hash_banco' => $hashB,
                    'contable_json' => $cont,
                    'banco_json' => $banco,
                    'fecha_contable' => self::fechaDesdeYmdOString($cont['fecha'] ?? $cont['fecha_fmt'] ?? null),
                    'fecha_banco' => self::fechaDesdeYmdOString($banco['process_date'] ?? $banco['fecha'] ?? null),
                    'importe' => ConciliacionBancariaHashSupport::importeFirmadoContable($cont),
                    'origen' => 'auto',
                    'score' => isset($par['score']) ? (int) $par['score'] : null,
                    'conciliado_por_usuario_id' => $usuarioId,
                    'conciliado_at' => now(),
                ]);
                ConciliacionBancariaClearingDocumentoSupport::despuesDePar($cont, $banco, $creado);
            }
        });
    }

    private function assertEditableDesdeFechas(
        int $empresaId,
        int $cuentacajaId,
        ?string $fechaCont,
        ?string $fechaBan,
        ?int $usuarioId = null,
    ): void {
        $fecha = $fechaCont ?? $fechaBan ?? now()->toDateString();
        try {
            $c = Carbon::parse($fecha);
        } catch (\Throwable) {
            $c = now();
        }
        ConciliacionBancariaPeriodoLockSupport::assertEditable(
            $empresaId,
            $cuentacajaId,
            (int) $c->month,
            (int) $c->year,
            $usuarioId,
        );
    }

    public static function cuentaExtractoExterno(string $codigoCuentacaja): string
    {
        $codigo = preg_replace('/\D+/', '', $codigoCuentacaja) ?: '0';

        return 'EXT-'.$codigo;
    }

    private static function fechaDesdeYmdOString(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        if (is_int($valor) && $valor > 0) {
            $s = str_pad((string) $valor, 8, '0', STR_PAD_LEFT);

            return substr($s, 0, 4).'-'.substr($s, 4, 2).'-'.substr($s, 6, 2);
        }

        try {
            return Carbon::parse((string) $valor)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function armarCaratula(
        Cuentacaja $cuentacaja,
        $cuentaContable,
        Carbon $fechaHasta,
        float $saldoBanco,
        float $sumaPendCont,
        float $sumaPendBanco,
        float $saldoBancoAjustado,
        float $saldoContable,
        float $diferencia,
    ): array {
        return [
            'empresa' => $cuentacaja->empresas?->nombre ?? '',
            'cuenta_codigo' => MayorPlanoCuentaSupport::formatearCodigoCuenta(
                MayorPlanoCuentaSupport::parsearCodigoCuenta((string) $cuentaContable->codigo),
            ),
            'cuenta_nombre' => $cuentaContable->nombre ?? '',
            'cuentacaja_codigo' => $cuentacaja->codigo,
            'cuentacaja_nombre' => $cuentacaja->nombre,
            'cbu' => $cuentacaja->cbu ?? '',
            'cuenta_interbanking' => $cuentacaja->cuenta_interbanking ?? '',
            'fecha_corte' => $fechaHasta->format('d.m.y'),
            'saldo_banco_extracto' => $saldoBanco,
            // Firmado contable (debe−haber): cheques emitidos quedan negativos, igual que Excel Contaduría.
            'cheques_no_acreditados' => round($sumaPendCont, 2),
            // Firmado banco invertido en display: créditos IB no contabilizados restan al extracto.
            'movimientos_pendientes_banco' => round(-$sumaPendBanco, 2),
            'saldo_banco_ajustado' => $saldoBancoAjustado,
            'saldo_contable' => $saldoContable,
            'diferencia' => $diferencia,
        ];
    }

    /**
     * Compara la carátula ERP contra el Excel de Contaduría.
     * El stock armado en el ERP no se reemplaza por la solapa Pendientes del Excel.
     *
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    public function compararContraExcel(array $resultado, string $rutaExcel): array
    {
        $excel = ConciliacionBancariaExcelReferenciaSupport::leerCaratula($rutaExcel);
        $detalle = ConciliacionBancariaExcelReferenciaSupport::leerPendientesDetalle($rutaExcel);

        $fuenteActual = (string) ($resultado['pendientes_cheques_fuente'] ?? '');
        if (! str_contains($fuenteActual, 'erp') && $fuenteActual !== 'cpromae_semilla_excel') {
            $cc = $resultado['cuentacaja'] ?? null;
            $fechaHasta = Carbon::parse((string) ($resultado['fecha_hasta'] ?? 'now'));
            $semilla = ConciliacionBancariaPendientesCpromaeSupport::semillaDesdeExcelDetalle($detalle['cheques']);
            $arm = (new ConciliacionBancariaPendientesCpromaeSupport())->armar(
                (string) ($cc->codigo ?? ''),
                (int) ($resultado['empresa_id'] ?? 0),
                $fechaHasta,
                array_keys($semilla),
                $semilla,
                false,
            );
            $cuentaId = (int) ($resultado['cuenta_contable']->id ?? 0);
            $arm = $this->aplicarReclaCheques($arm, $cuentaId, $fechaHasta);
            $resultado['pendientes_cheques_cpromae'] = $arm['pendientes'];
            $resultado['pendientes_cheques_caratula'] = $arm['caratula'];
            $resultado['pendientes_cheques_fuente'] = $arm['fuente'];
            $resultado['suma_pendientes_cheques'] = $arm['suma_pendientes'];
            $resultado['suma_pendientes_cheques_caratula'] = $arm['suma_caratula'];

            $sumaAnulasCheque = ConciliacionBancariaPendienteSupport::sumaAnulasChequeParaCaratula(
                is_array($resultado['pendientes_contables'] ?? null)
                    ? $resultado['pendientes_contables']
                    : [],
            );
            $sumaCheques = round(-1 * (float) $arm['suma_caratula'] + $sumaAnulasCheque, 2);
            $sumaBancoCar = (float) ($resultado['suma_pendientes_banco'] ?? 0);
            $saldoBanco = (float) ($resultado['saldo_banco'] ?? 0);
            $saldoContable = (float) ($resultado['saldo_contable'] ?? 0);
            $saldoAjustado = round($saldoBanco + $sumaCheques - $sumaBancoCar, 2);
            $diferencia = round($saldoContable - $saldoAjustado, 2);

            $resultado['suma_anulas_cheque_caratula'] = $sumaAnulasCheque;
            $resultado['suma_pendientes_contables'] = $sumaCheques;
            $resultado['saldo_banco_ajustado'] = $saldoAjustado;
            $resultado['diferencia'] = $diferencia;
            if (is_array($resultado['caratula'] ?? null)) {
                $resultado['caratula']['cheques_no_acreditados'] = $sumaCheques;
                $resultado['caratula']['saldo_banco_ajustado'] = $saldoAjustado;
                $resultado['caratula']['diferencia'] = $diferencia;
                $resultado['caratula']['cheques_modo'] = 'cpromae_semilla_excel';
                $resultado['caratula']['cheques_pendientes_n'] = count($arm['pendientes']);
                $resultado['caratula']['cheques_caratula_n'] = count($arm['caratula']);
            }
        }

        $numsExcel = [];
        foreach ($detalle['cheques'] as $ch) {
            if ($ch['numero'] !== '') {
                $numsExcel[$ch['numero']] = true;
            }
        }
        $erpNums = [];
        foreach ($resultado['pendientes_cheques_cpromae'] ?? [] as $ch) {
            $n = (string) ($ch['numero_cheque'] ?? '');
            if ($n !== '') {
                $erpNums[$n] = true;
            }
        }
        $inter = array_intersect_key($erpNums, $numsExcel);
        $resultado['excel_pendientes_cobertura'] = [
            'excel_n' => count($numsExcel),
            'erp_n' => count($erpNums),
            'interseccion_n' => count($inter),
            'solo_excel' => array_values(array_diff_key($numsExcel, $erpNums)),
            'solo_erp' => array_values(array_diff_key($erpNums, $numsExcel)),
        ];
        $resultado['excel_pendientes_detalle'] = $detalle;
        $resultado['pendientes_contables_cheques_excel'] = $resultado['pendientes_cheques_caratula'] ?? [];

        $cmp = ConciliacionBancariaExcelReferenciaSupport::comparar(
            is_array($resultado['caratula'] ?? null) ? $resultado['caratula'] : [],
            $excel,
        );

        $resultado['excel_referencia'] = $excel;
        $resultado['excel_comparacion'] = $cmp;

        $eval = ConciliacionBancariaAnomaliaSupport::evaluar([
            'pares_nuevos' => $resultado['pares_nuevos'] ?? [],
            'pendientes_contables' => $resultado['pendientes_cheques_caratula'] ?? [],
            'pendientes_contables_otros' => $resultado['pendientes_contables_otros'] ?? [],
            'pendientes_banco' => $resultado['pendientes_banco'] ?? [],
            'diferencia' => (float) ($resultado['diferencia'] ?? 0),
            'suma_pendientes_contables' => (float) ($resultado['suma_pendientes_contables'] ?? 0),
            'suma_pendientes_contables_otros' => $resultado['suma_pendientes_contables_otros'] ?? 0,
            'suma_pendientes_banco' => (float) ($resultado['suma_pendientes_banco'] ?? 0),
            'excel_comparacion' => $cmp,
        ]);
        $resultado['ai_score'] = $eval['score'];
        $resultado['ai_anomalias'] = $eval['anomalias'];
        $resultado['ai_resumen'] = $eval['resumen'];

        return $resultado;
    }

    /**
     * Códigos Contaduría (solapa Saldo del Excel): primero del Excel de la corrida,
     * si no del último snapshot del mismo período (para que la UI no pierda el tipificado).
     *
     * @param  array<string, mixed>  $opciones
     * @return array<string, int>
     */
    private function resolverCodigosSaldoExcel(
        int $empresaId,
        int $cuentacajaId,
        int $mes,
        int $anio,
        array $opciones,
    ): array {
        $rutaExcel = trim((string) ($opciones['pendientes_excel'] ?? ''));
        if ($rutaExcel !== '') {
            try {
                return ConciliacionBancariaExcelReferenciaSupport::mapaCodigosDesdeSaldo($rutaExcel);
            } catch (\Throwable) {
                // sin mapa: sigue clasificación automática
            }
        }

        $prev = ConciliacionBancariaEjecucion::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('mes', $mes)
            ->where('anio', $anio)
            ->orderByDesc('id')
            ->value('resumen_json');

        if (! is_array($prev)) {
            return [];
        }

        $mapa = $prev['codigos_saldo_excel'] ?? null;
        if (! is_array($mapa) || $mapa === []) {
            return [];
        }

        $out = [];
        foreach ($mapa as $clave => $codigo) {
            if (! is_string($clave) || ! is_numeric($codigo)) {
                continue;
            }
            $out[$clave] = (int) $codigo;
        }

        return $out;
    }

    /**
     * @param  list<array<string,mixed>>  $pendientesContables
     * @param  array<string, mixed>  $opciones
     * @return array{
     *   pendientes: list<array<string,mixed>>,
     *   caratula: list<array<string,mixed>>,
     *   suma_pendientes: float,
     *   suma_caratula: float,
     *   fuente: string
     * }
     */
    private function armarPendientesCpromae(
        string $codigoCuentacaja,
        int $empresaId,
        int $cuentacajaId,
        Carbon $fechaCorte,
        array $pendientesContables,
        array $opciones = [],
    ): array {
        $support = new ConciliacionBancariaPendientesCpromaeSupport();
        $rutaExcel = trim((string) ($opciones['pendientes_excel'] ?? ''));
        $desdeExcel = null;
        $chequesOpcion = $opciones['pendientes_cheques'] ?? null;
        if (is_array($chequesOpcion)) {
            $desdeExcel = [
                'cheques' => $chequesOpcion,
                'banco_pendientes' => is_array($opciones['pendientes_banco_excel'] ?? null)
                    ? $opciones['pendientes_banco_excel']
                    : [],
            ];
        } elseif ($rutaExcel !== '' && is_readable($rutaExcel)) {
            $desdeExcel = ConciliacionBancariaExcelReferenciaSupport::leerPendientesDetalle($rutaExcel);
        }

        if (is_array($desdeExcel)) {
            $semilla = ConciliacionBancariaPendientesCpromaeSupport::semillaDesdeExcelDetalle($desdeExcel['cheques'] ?? []);
            $altas = 0;
            // Emisiones ERP del mes de corte (p. ej. cheque nuevo de un canje) aunque el Excel no las traiga.
            $desdeAltas = $fechaCorte->copy()->startOfMonth()->subDay();
        } else {
            $snap = $this->snapshotPrevio($empresaId, $cuentacajaId, (int) $fechaCorte->month, (int) $fechaCorte->year);
            $semilla = $snap['semilla'];
            $altas = 0;
            $periodoSnap = ((int) $snap['anio'] * 100) + (int) $snap['mes'];
            $periodoCorte = ((int) $fechaCorte->year * 100) + (int) $fechaCorte->month;
            // Antes solo sumaba altas si el snapshot era de un mes anterior: un canje del
            // mismo mes que el corte nunca entraba (el CHP viejo sí venía en la semilla).
            if ($semilla !== [] && $periodoSnap > 0 && $periodoSnap < $periodoCorte) {
                $desdeAltas = Carbon::create((int) $snap['anio'], (int) $snap['mes'], 1)->endOfMonth();
            } else {
                $desdeAltas = $fechaCorte->copy()->startOfMonth()->subDay();
            }
        }

        if (isset($desdeAltas) && $desdeAltas->lt($fechaCorte)) {
            $emitidos = $this->chequesEmitidosErp($empresaId, $cuentacajaId, $desdeAltas, $fechaCorte);
            $enCartera = $this->numerosChequeActivosEnCartera(
                $empresaId,
                $cuentacajaId,
                array_keys($emitidos),
            );
            foreach ($emitidos as $nro => $seed) {
                if (! isset($semilla[$nro])) {
                    // No reabrir CHP ya conciliados: solo altas aún en cartera (p. ej. canje).
                    if (! isset($enCartera[$nro])) {
                        continue;
                    }
                    $semilla[$nro] = $seed;
                    $altas++;
                    continue;
                }
                foreach (['detalle', 'nro_op', 'proveedor_codigo', 'fecha_emision', 'fecha_cheque'] as $campo) {
                    $actual = trim((string) ($semilla[$nro][$campo] ?? ''));
                    $nuevo = trim((string) ($seed[$campo] ?? ''));
                    if ($actual === '' && $nuevo !== '') {
                        $semilla[$nro][$campo] = $seed[$campo];
                    }
                }
                if (abs((float) ($semilla[$nro]['importe'] ?? 0)) < 0.005
                    && abs((float) ($seed['importe'] ?? 0)) > 0.005) {
                    $semilla[$nro]['importe'] = $seed['importe'];
                }
            }
        }

        $numeros = array_keys($semilla);
        if ($numeros === []) {
            foreach ($pendientesContables as $mov) {
                $n = ConciliacionBancariaReferenciaSupport::extraerChequeContable($mov);
                if ($n !== null) {
                    $numeros[] = $n;
                }
            }
            $numeros = array_values(array_unique($numeros));
        }

        $arm = $support->armar(
            $codigoCuentacaja,
            $empresaId,
            $fechaCorte,
            $numeros,
            $semilla,
            $semilla === [],
        );
        $arm['altas_cheques_erp'] = $altas;

        if ($semilla !== []) {
            $arm['fuente'] = is_array($desdeExcel) ? 'erp_semilla_excel' : 'erp_stock';
            if ($fechaCorte->gte(Carbon::parse('2026-06-01'))) {
                foreach ($arm['pendientes'] as &$fila) {
                    $fila['incluye_caratula'] = true;
                }
                unset($fila);
                $arm['caratula'] = $arm['pendientes'];
                $arm['suma_caratula'] = (float) $arm['suma_pendientes'];
            }
        }

        if (is_array($desdeExcel)) {
            $filasBanco = [];
            foreach ($desdeExcel['banco_pendientes'] ?? [] as $fila) {
                $importe = (float) ($fila['importe'] ?? 0);
                $filasBanco[] = [
                    'process_date' => $fila['fecha'] ?? null,
                    'voucher_number' => $fila['referencia'] ?? '',
                    'code_description_ib' => $fila['concepto'] ?? '',
                    'amount' => abs($importe),
                    'debit_credit_type' => $importe < 0 ? 'D' : 'C',
                ];
            }
            $arm['suma_banco_excel'] = round((float) ($desdeExcel['suma_banco_pendientes'] ?? 0), 2);
            $arm['filas_banco_excel'] = $filasBanco;
        }

        return $arm;
    }

    /**
     * Último stock de cheques guardado en el ERP, el período más cercano al corte (mismo mes o el anterior).
     *
     * @return array{semilla: array<string, array{tip: string, importe: float, fecha_emision?: string|null, fecha_cheque?: string|null}>, mes: int, anio: int}
     */
    private function snapshotPrevio(int $empresaId, int $cuentacajaId, ?int $mes, ?int $anio): array
    {
        $vacio = ['semilla' => [], 'mes' => 0, 'anio' => 0];
        if (! \Illuminate\Support\Facades\Schema::hasTable('conciliacion_bancaria_cheque_pendiente')) {
            return $vacio;
        }

        $candidatos = ConciliacionBancariaEjecucion::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->whereHas('chequesPendientes')
            ->orderByDesc('id')
            ->limit(40)
            ->get(['id', 'mes', 'anio']);

        if ($candidatos->isEmpty()) {
            return $vacio;
        }

        $pedido = ($mes && $anio) ? ($anio * 100 + $mes) : null;
        $mejor = $candidatos->sortBy(function (ConciliacionBancariaEjecucion $e) use ($pedido): array {
            $periodo = ((int) $e->anio * 100) + (int) $e->mes;
            if ($pedido === null) {
                $dist = 0;
            } elseif ($periodo <= $pedido) {
                $dist = $pedido - $periodo;
            } else {
                $dist = 10000 + ($periodo - $pedido);
            }

            return [$dist, -1 * (int) $e->id];
        })->first();

        if (! $mejor) {
            return $vacio;
        }

        $rows = ConciliacionBancariaChequePendiente::query()
            ->where('ejecucion_id', $mejor->id)
            ->get();
        if ($rows->isEmpty()) {
            return $vacio;
        }

        $out = [];
        foreach ($rows as $row) {
            $n = ltrim((string) preg_replace('/\D/', '', (string) $row->numero_cheque), '0');
            if ($n === '' || $n === '0') {
                continue;
            }
            $tip = (string) ($row->tip ?: 'CHP');
            $imp = (float) $row->importe;
            $esCheque = in_array(strtoupper($tip), ['CHP', 'CHD', 'CHQ', 'CHE', 'ACP'], true);
            $seed = [
                'tip' => $tip,
                // Solo los CH* van en absoluto; TED/COB/EGR conservan el signo Anita (− = Débitos).
                'importe' => $esCheque ? abs($imp) : round($imp, 2),
                'fecha_emision' => optional($row->fecha_emision)?->toDateString(),
                'fecha_cheque' => optional($row->fecha_cheque)?->toDateString(),
            ];
            if (! $esCheque) {
                $seed['debe'] = $imp < -0.005 ? round(abs($imp), 2) : null;
                $seed['haber'] = $imp > 0.005 ? round($imp, 2) : null;
            }
            $detalle = trim((string) ($row->entregado_a ?? ''));
            if ($detalle !== '') {
                $seed['detalle'] = $detalle;
            }
            $nroOp = trim((string) ($row->nro_op ?? ''));
            if ($nroOp !== '') {
                $seed['nro_op'] = $nroOp;
            }
            $prov = trim((string) ($row->proveedor_codigo ?? ''));
            if ($prov !== '') {
                $seed['proveedor_codigo'] = $prov;
            }
            $out[$n] = $seed;
        }

        return [
            'semilla' => $out,
            'mes' => (int) $mejor->mes,
            'anio' => (int) $mejor->anio,
        ];
    }

    /**
     * Números aún en cartera ERP (posición activa o reemplazo de canje no anulado).
     *
     * @param  list<string>  $nros
     * @return array<string, true>
     */
    private function numerosChequeActivosEnCartera(int $empresaId, int $cuentacajaId, array $nros): array
    {
        $nros = array_values(array_filter(array_map(
            static fn ($n) => ltrim((string) preg_replace('/\D/', '', (string) $n), '0'),
            $nros,
        ), static fn (string $n) => $n !== '' && $n !== '0'));
        if ($nros === []) {
            return [];
        }

        $activos = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('posicion_bancaria_cheque')) {
            $rows = \App\Models\Tesoreria\PosicionBancariaCheque::query()
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->whereIn('numero_cheque', $nros)
                ->where('activo', true)
                ->pluck('numero_cheque');
            foreach ($rows as $nro) {
                $n = ltrim((string) preg_replace('/\D/', '', (string) $nro), '0');
                if ($n !== '' && $n !== '0') {
                    $activos[$n] = true;
                }
            }
        }

        // Canje recién grabado: a veces aún no hay fila en posición; el cheque nuevo trae cheque_reemplaza_id.
        if (\Illuminate\Support\Facades\Schema::hasColumn('cheque', 'cheque_reemplaza_id')) {
            $q = Cheque::query()
                ->whereIn('numerocheque', $nros)
                ->where('origen', 'E')
                ->whereNotNull('cheque_reemplaza_id')
                ->where('cheque_reemplaza_id', '>', 0)
                ->where(function ($q): void {
                    $q->whereNull('estado')->orWhere('estado', '<>', 'A');
                });
            if ($empresaId > 0) {
                $q->where('empresa_id', $empresaId);
            }
            if ($cuentacajaId > 0) {
                $q->where('cuentacaja_id', $cuentacajaId);
            }
            foreach ($q->pluck('numerocheque') as $nro) {
                $n = ltrim((string) preg_replace('/\D/', '', (string) $nro), '0');
                if ($n !== '' && $n !== '0') {
                    $activos[$n] = true;
                }
            }
        }

        return $activos;
    }

    /**
     * Cheques propios emitidos en el ERP después del último corte, todavía no anulados.
     *
     * @return array<string, array{tip: string, importe: float, fecha_emision: ?string, fecha_cheque: ?string, detalle: string}>
     */
    private function chequesEmitidosErp(int $empresaId, int $cuentacajaId, Carbon $desde, Carbon $hasta): array
    {
        $rows = Cheque::query()
            ->with(['proveedores:id,codigo,nombre', 'pagoproveedores:id,numerotransaccion'])
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('origen', 'E')
            ->where(function ($q): void {
                $q->whereNull('estado')->orWhere('estado', '<>', 'A');
            })
            ->whereDate('fechaemision', '>', $desde->toDateString())
            ->whereDate('fechaemision', '<=', $hasta->toDateString())
            ->get(['id', 'numerocheque', 'monto', 'fechaemision', 'fechapago', 'anombrede', 'proveedor_id', 'pagoproveedor_id']);

        $out = [];
        foreach ($rows as $row) {
            $n = ltrim((string) preg_replace('/\D/', '', (string) $row->numerocheque), '0');
            if ($n === '' || $n === '0') {
                continue;
            }
            $emision = $row->fechaemision;
            $pago = $row->fechapago;
            $nombreProv = trim((string) ($row->proveedores->nombre ?? ''));
            $anombre = trim((string) ($row->anombrede ?? ''));
            $nroOp = '';
            if ($row->pagoproveedores) {
                $nroOp = ltrim((string) preg_replace('/\D/', '', (string) $row->pagoproveedores->numerotransaccion), '0');
            }
            $out[$n] = [
                'tip' => 'CHP',
                'importe' => abs((float) $row->monto),
                'fecha_emision' => $emision instanceof \DateTimeInterface ? $emision->format('Y-m-d') : ($emision ? substr((string) $emision, 0, 10) : null),
                'fecha_cheque' => $pago instanceof \DateTimeInterface ? $pago->format('Y-m-d') : ($pago ? substr((string) $pago, 0, 10) : null),
                'detalle' => $nombreProv !== '' ? $nombreProv : $anombre,
                'proveedor_codigo' => ltrim((string) ($row->proveedores->codigo ?? ''), '0'),
                'nro_op' => $nroOp,
            ];
        }

        return $out;
    }

    /**
     * @param  list<array<string,mixed>>  $pendientes
     */
    private function persistirPendientesCheques(
        int $ejecucionId,
        int $empresaId,
        int $cuentacajaId,
        array $pendientes,
    ): void {
        if (! \Illuminate\Support\Facades\Schema::hasTable('conciliacion_bancaria_cheque_pendiente')) {
            return;
        }

        $now = now();
        $chunks = array_chunk($pendientes, 200);
        foreach ($chunks as $chunk) {
            $rows = [];
            foreach ($chunk as $p) {
                $rows[] = [
                    'ejecucion_id' => $ejecucionId,
                    'empresa_id' => $empresaId,
                    'cuentacaja_id' => $cuentacajaId,
                    'tip' => (string) ($p['tip'] ?? 'CHP'),
                    'numero_cheque' => (string) ($p['numero_cheque'] ?? ''),
                    'fecha_emision' => $p['fecha_emision'] ?? null,
                    'fecha_cheque' => $p['fecha_cheque'] ?? null,
                    'fecha_entrega' => $p['fecha_entrega'] ?? null,
                    'fecha_conciliacion' => $p['fecha_conciliacion'] ?? null,
                    'importe' => (float) ($p['importe'] ?? 0),
                    'estado' => $p['estado'] ?? null,
                    'estado_banco' => $p['estado_banco'] ?? null,
                    'entregado_a' => $p['entregado_a'] ?? null,
                    'proveedor_codigo' => $p['proveedor_codigo'] ?? null,
                    'nro_op' => $p['nro_op'] ?? null,
                    'para_dep' => $p['para_dep'] ?? null,
                    'incluye_caratula' => ! empty($p['incluye_caratula']),
                    'origen_json' => isset($p['origen_json']) ? json_encode($p['origen_json']) : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            ConciliacionBancariaChequePendiente::query()->insert($rows);
        }
    }

    /**
     * Desde junio 2026 la carátula resta el asiento RECLA del cierre al stock de Pendientes.
     *
     * @param  array<string, mixed>  $arm
     * @return array<string, mixed>
     */
    private function aplicarReclaCheques(array $arm, int $cuentacontableId, Carbon $fechaCorte): array
    {
        // Contaduría ya trae el stock de Pendientes “de carátula”; no netear RECLA encima
        // (en ex Itaú RSA el RECLA ≈ stock y dejaba cheques en 0 vs Excel).
        $fuente = (string) ($arm['fuente'] ?? '');
        if (str_contains($fuente, 'excel')) {
            $arm['recla_cheques'] = 0.0;

            return $arm;
        }

        $recla = ConciliacionBancariaReclaSupport::netaAlCierre($cuentacontableId, $fechaCorte);
        $arm['recla_cheques'] = $recla;
        if (abs($recla) < 0.5) {
            return $arm;
        }

        $stock = (float) ($arm['suma_pendientes'] ?? 0);
        if ($stock < 0.5) {
            return $arm;
        }

        $arm['suma_caratula'] = round($stock - $recla, 2);
        $arm['fuente'] = $fuente.'+recla';

        return $arm;
    }
}
