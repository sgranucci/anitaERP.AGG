<?php

declare(strict_types=1);

namespace App\Services\Contable;

use App\Models\Contable\Asiento;
use App\Models\Contable\LibroDiarioAgrupacionConfig;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Moneda;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Contable\LibroDiario\LibroDiarioAgrupacionSupport;
use App\Support\Contable\LibroDiario\LibroDiarioListadoFiltros;
use App\Support\Contable\LibroDiario\LibroDiarioModuloSupport;
use App\Support\Contable\MayorConcepto\MayorConceptoMonedaConverter;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Libro diario (l-ctamovb): borrador/definitivo con agrupación virtual de subsistemas.
 */
class LibroDiarioReporteService
{
    public function __construct(
        private readonly MayorConceptoMonedaConverter $monedaConverter,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{
     *   bloques: list<array<string, mixed>>,
     *   totales: array{debe: float, haber: float, asientos: int, lineas: int},
     *   subtitulo: string,
     *   criterios: array<string, array{modo: string, separar_por_moneda: bool}>,
     *   advertencias: list<string>
     * }
     */
    public function generarDesdeFiltros(array $filtros): array
    {
        $empresaIds = array_values(array_filter(array_map('intval', $filtros['empresa_ids'] ?? [])));
        if ($empresaIds === [] && (int) ($filtros['empresa_id'] ?? 0) > 0) {
            $empresaIds = [(int) $filtros['empresa_id']];
        }
        $empresaRef = $empresaIds[0] ?? 0;
        $criterios = $filtros['criterios_agrupacion']
            ?? LibroDiarioAgrupacionSupport::criteriosParaEmpresa($empresaRef > 0 ? $empresaRef : null);

        $consolidar = ! empty($filtros['consolidar_empresas']) || count($empresaIds) <= 1;
        $bloques = [];

        if ($consolidar) {
            $asientos = $this->cargarAsientos($filtros, $empresaIds);
            $bloques = $this->armarBloques($asientos, $criterios, $filtros);
            $bloques = $this->ordenarYNumerar($bloques, $filtros);
        } else {
            $nro = (int) ($filtros['nro_asiento_inicial'] ?? 1);
            foreach ($empresaIds as $empresaId) {
                $filtrosEmp = $filtros;
                $filtrosEmp['empresa_ids'] = [$empresaId];
                $criteriosEmp = $filtros['usar_override_agrupacion'] ?? false
                    ? $criterios
                    : LibroDiarioAgrupacionSupport::criteriosParaEmpresa($empresaId);
                $asientos = $this->cargarAsientos($filtrosEmp, [$empresaId]);
                $bloquesEmp = $this->armarBloques($asientos, $criteriosEmp, $filtrosEmp);
                $filtrosEmp['nro_asiento_inicial'] = $nro;
                $bloquesEmp = $this->ordenarYNumerar($bloquesEmp, $filtrosEmp);
                if ($bloquesEmp === []) {
                    continue;
                }
                $nombre = (string) (Empresa::query()->whereKey($empresaId)->value('nombre') ?? ('Empresa '.$empresaId));
                $bloques[] = [
                    'tipo' => 'header_empresa',
                    'virtual' => false,
                    'nombreempresa' => $nombre,
                    'empresa_id' => $empresaId,
                    'lineas' => [],
                    'total_debe' => 0.0,
                    'total_haber' => 0.0,
                    'balanceado' => true,
                    'nro_visual' => 0,
                    'numero_fisico' => 0,
                    'sort_fecha' => '0000-00-00',
                    'sort_numero' => 0,
                ];
                foreach ($bloquesEmp as $b) {
                    $bloques[] = $b;
                    if (($filtros['tipo_informe'] ?? '') === LibroDiarioListadoFiltros::TIPO_DEFINITIVO) {
                        $nro = max($nro, (int) ($b['nro_visual'] ?? 0) + 1);
                    }
                }
            }
        }

        $totDebe = 0.0;
        $totHaber = 0.0;
        $totLineas = 0;
        $totAsientos = 0;
        foreach ($bloques as $bloque) {
            if (($bloque['tipo'] ?? '') === 'header_empresa') {
                continue;
            }
            $totAsientos++;
            $totDebe += (float) ($bloque['total_debe'] ?? 0);
            $totHaber += (float) ($bloque['total_haber'] ?? 0);
            $totLineas += count($bloque['lineas'] ?? []);
        }

        return [
            'bloques' => $bloques,
            'totales' => [
                'debe' => round($totDebe, 2),
                'haber' => round($totHaber, 2),
                'asientos' => $totAsientos,
                'lineas' => $totLineas,
            ],
            'subtitulo' => $this->armarSubtitulo($filtros, $criterios),
            'criterios' => $criterios,
            'advertencias' => $this->advertencias($bloques),
        ];
    }

    /**
     * @param  array<string, mixed>  $resultado
     */
    public function paginarBloques(array $resultado, int $perPage, int $page = 1): LengthAwarePaginator
    {
        $bloques = $resultado['bloques'] ?? [];
        $perPage = max(5, min(100, $perPage));
        $page = max(1, $page);
        $total = count($bloques);
        $slice = array_slice($bloques, ($page - 1) * $perPage, $perPage);

        return new LengthAwarePaginator($slice, $total, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  list<int>  $empresaIds
     * @return Collection<int, object>
     */
    private function cargarAsientos(array $filtros, array $empresaIds): Collection
    {
        $fechaDesde = (string) ($filtros['fecha_desde'] ?? '');
        $fechaHasta = (string) ($filtros['fecha_hasta'] ?? '');
        $monedaReporteId = max(1, (int) ($filtros['moneda_id'] ?? 1));
        $soloOrigen = ! empty($filtros['solo_moneda_origen']);
        $abrevReporte = $this->monedaConverter->abreviaturaMoneda($monedaReporteId);

        $query = Asiento::query()
            ->with([
                'asiento_movimientos.cuentacontables',
                'asiento_movimientos.monedas',
                'tipoasientos',
                'empresas',
            ])
            ->whereIn('empresa_id', $empresaIds)
            ->whereDate('fecha', '>=', $fechaDesde)
            ->whereDate('fecha', '<=', $fechaHasta)
            ->orderBy('fecha')
            ->orderBy('numeroasiento');

        $asientos = $query->get();

        return $asientos->map(function (Asiento $asiento) use ($monedaReporteId, $soloOrigen, $filtros, $abrevReporte) {
            $lineas = [];
            $totalDebe = 0.0;
            $totalHaber = 0.0;
            $monedaIdAsiento = 1;
            $cotizacion = 1.0;
            $fechaStr = $asiento->fecha instanceof \DateTimeInterface
                ? $asiento->fecha->format('Y-m-d')
                : substr((string) $asiento->fecha, 0, 10);
            $fechaYmd = (int) str_replace('-', '', $fechaStr);

            foreach ($asiento->asiento_movimientos as $mov) {
                $monedaId = (int) ($mov->moneda_id ?? 1);
                if ($monedaId <= 0) {
                    $monedaId = 1;
                }
                $codMon = $this->monedaConverter->codigoAnitaDesdeMonedaId($monedaId);
                $cotizMov = (float) ($mov->cotizacion ?? 0);
                if (! $this->monedaConverter->movimientoVisible($codMon, $cotizMov, $monedaReporteId, $soloOrigen)) {
                    continue;
                }

                $monto = (float) $mov->monto;
                $debeNativo = $monto > 0 ? $monto : 0.0;
                $haberNativo = $monto < 0 ? abs($monto) : 0.0;
                if ($debeNativo < 0.00005 && $haberNativo < 0.00005) {
                    continue;
                }

                $debe = $this->monedaConverter->convertirImporte($debeNativo, $codMon, $cotizMov, $fechaYmd, $monedaReporteId);
                $haber = $this->monedaConverter->convertirImporte($haberNativo, $codMon, $cotizMov, $fechaYmd, $monedaReporteId);

                $cuenta = $mov->cuentacontables;
                $codigo = $cuenta ? (string) ($cuenta->codigo ?? '') : '';
                $nombre = $cuenta ? (string) ($cuenta->nombre ?? '') : 'Inexistente';
                $comp = $mov->etiquetaComprobanteOrigen();

                $lineas[] = [
                    'cuentacontable_id' => (int) $mov->cuentacontable_id,
                    'codigo_cuenta' => $codigo,
                    'nombre_cuenta' => $nombre,
                    'debe' => round($debe, 2),
                    'haber' => round($haber, 2),
                    'descripcion' => (string) ($mov->observacion ?? ''),
                    'comprobante' => $comp,
                    'moneda_id' => $monedaId,
                    'moneda_origen_id' => $monedaId,
                    'cotizacion' => $cotizMov > 0 ? $cotizMov : 1.0,
                    'abreviatura_moneda' => $abrevReporte,
                ];
                $totalDebe += $debe;
                $totalHaber += $haber;
                $monedaIdAsiento = $monedaId;
                $cotizacion = $cotizMov > 0 ? $cotizMov : 1.0;
            }

            if ($lineas === []) {
                return null;
            }

            $diff = abs(round($totalDebe - $totalHaber, 2));
            $balanceado = $diff <= AsientoBalanceSupport::TOLERANCIA;
            if (! empty($filtros['solo_balanceados']) && ! $balanceado) {
                return null;
            }

            $modulo = LibroDiarioModuloSupport::resolver($asiento);

            return (object) [
                'id' => (int) $asiento->id,
                'empresa_id' => (int) $asiento->empresa_id,
                'numeroasiento' => (int) $asiento->numeroasiento,
                'fecha' => $asiento->fecha instanceof \DateTimeInterface
                    ? $asiento->fecha->format('Y-m-d')
                    : substr((string) $asiento->fecha, 0, 10),
                'observacion' => (string) ($asiento->observacion ?? ''),
                'tipo_abreviatura' => (string) ($asiento->tipoasientos->abreviatura ?? ''),
                'anita_sistema' => (string) ($asiento->anita_sistema ?? ''),
                'anita_origen' => (string) ($asiento->anita_origen ?? ''),
                'modulo' => $modulo,
                'lineas' => $lineas,
                'total_debe' => round($totalDebe, 2),
                'total_haber' => round($totalHaber, 2),
                'balanceado' => $balanceado,
                'moneda_id' => $monedaIdAsiento,
                'cotizacion' => $cotizacion,
                'nombreempresa' => (string) ($asiento->empresas->nombre ?? ''),
            ];
        })->filter()->values();
    }

    /**
     * @param  Collection<int, object>  $asientos
     * @param  array<string, array{modo: string, separar_por_moneda: bool}>  $criterios
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function armarBloques(Collection $asientos, array $criterios, array $filtros): array
    {
        $grupos = [];
        $fisicos = [];

        foreach ($asientos as $asiento) {
            $modulo = (string) $asiento->modulo;
            $criterio = $criterios[$modulo] ?? [
                'modo' => LibroDiarioAgrupacionConfig::MODO_POR_OPERACION,
                'separar_por_moneda' => true,
            ];
            $modo = LibroDiarioAgrupacionSupport::normalizarModo((string) $criterio['modo']);

            if ($modo === LibroDiarioAgrupacionConfig::MODO_POR_OPERACION) {
                $fisicos[] = $this->bloqueFisico($asiento);
                continue;
            }

            $periodo = $this->periodoClave((string) $asiento->fecha, $modo);
            $monedaKey = ! empty($criterio['separar_por_moneda'])
                ? (string) (int) $asiento->moneda_id
                : '0';
            // Agrupa por empresa aunque se consolide el listado (no mezcla sociedades).
            $clave = ((int) $asiento->empresa_id).'|'.$modulo.'|'.$periodo.'|'.$monedaKey;
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'modulo' => $modulo,
                    'periodo' => $periodo,
                    'modo' => $modo,
                    'moneda_id' => (int) $asiento->moneda_id,
                    'separar_por_moneda' => ! empty($criterio['separar_por_moneda']),
                    'asientos' => [],
                ];
            }
            $grupos[$clave]['asientos'][] = $asiento;
        }

        $bloques = $fisicos;
        foreach ($grupos as $grupo) {
            if (count($grupo['asientos']) === 1) {
                $bloques[] = $this->bloqueFisico($grupo['asientos'][0]);
                continue;
            }
            $bloques[] = $this->bloqueVirtual($grupo);
        }

        return $bloques;
    }

    /**
     * @param  object  $asiento
     * @return array<string, mixed>
     */
    private function bloqueFisico(object $asiento): array
    {
        $fecha = (string) $asiento->fecha;

        return [
            'tipo' => 'fisico',
            'virtual' => false,
            'asiento_id' => (int) $asiento->id,
            'asiento_ids' => [(int) $asiento->id],
            'numero_fisico' => (int) $asiento->numeroasiento,
            'numeros_fisicos' => [(int) $asiento->numeroasiento],
            'fecha' => $fecha,
            'sort_fecha' => $fecha,
            'sort_numero' => (int) $asiento->numeroasiento,
            'modulo' => (string) $asiento->modulo,
            'titulo_extra' => '',
            'observacion' => (string) $asiento->observacion,
            'lineas' => $asiento->lineas,
            'total_debe' => (float) $asiento->total_debe,
            'total_haber' => (float) $asiento->total_haber,
            'balanceado' => (bool) $asiento->balanceado,
            'moneda_id' => (int) $asiento->moneda_id,
            'cotizacion' => (float) $asiento->cotizacion,
            'abreviatura_moneda' => $this->abreviaturaMoneda((int) $asiento->moneda_id, $asiento->lineas),
            'nombreempresa' => (string) ($asiento->nombreempresa ?? ''),
            'nro_visual' => (int) $asiento->numeroasiento,
        ];
    }

    /**
     * @param  array{modulo: string, periodo: string, modo: string, moneda_id: int, separar_por_moneda: bool, asientos: list<object>}  $grupo
     * @return array<string, mixed>
     */
    private function bloqueVirtual(array $grupo): array
    {
        $asientos = $grupo['asientos'];
        $numeros = [];
        $ids = [];
        $porCuenta = [];
        $totDebe = 0.0;
        $totHaber = 0.0;
        $cotizacion = 1.0;
        $abrev = '';
        $nombreEmpresa = '';

        foreach ($asientos as $asiento) {
            $ids[] = (int) $asiento->id;
            $numeros[] = (int) $asiento->numeroasiento;
            $nombreEmpresa = (string) ($asiento->nombreempresa ?? $nombreEmpresa);
            foreach ($asiento->lineas as $linea) {
                $cuentaId = (int) $linea['cuentacontable_id'];
                if (! isset($porCuenta[$cuentaId])) {
                    $porCuenta[$cuentaId] = [
                        'cuentacontable_id' => $cuentaId,
                        'codigo_cuenta' => $linea['codigo_cuenta'],
                        'nombre_cuenta' => $linea['nombre_cuenta'],
                        'debe' => 0.0,
                        'haber' => 0.0,
                        'descripcion' => '',
                        'comprobante' => '',
                        'moneda_id' => (int) $linea['moneda_id'],
                        'cotizacion' => (float) $linea['cotizacion'],
                        'abreviatura_moneda' => (string) ($linea['abreviatura_moneda'] ?? ''),
                    ];
                }
                $porCuenta[$cuentaId]['debe'] += (float) $linea['debe'];
                $porCuenta[$cuentaId]['haber'] += (float) $linea['haber'];
                $totDebe += (float) $linea['debe'];
                $totHaber += (float) $linea['haber'];
                $cotizacion = (float) $linea['cotizacion'];
                $abrev = (string) ($linea['abreviatura_moneda'] ?? $abrev);
            }
        }

        $lineas = [];
        usort($porCuenta, static fn ($a, $b) => strcmp((string) $a['codigo_cuenta'], (string) $b['codigo_cuenta']));
        foreach ($porCuenta as $linea) {
            $lineas[] = [
                'cuentacontable_id' => $linea['cuentacontable_id'],
                'codigo_cuenta' => $linea['codigo_cuenta'],
                'nombre_cuenta' => $linea['nombre_cuenta'],
                'debe' => round((float) $linea['debe'], 2),
                'haber' => round((float) $linea['haber'], 2),
                'descripcion' => $linea['descripcion'],
                'comprobante' => '',
                'moneda_id' => $linea['moneda_id'],
                'cotizacion' => $linea['cotizacion'],
                'abreviatura_moneda' => $linea['abreviatura_moneda'],
            ];
        }

        $fechaVirtual = $this->fechaFinPeriodo($grupo['periodo'], $grupo['modo']);
        $etiquetaModulo = LibroDiarioModuloSupport::etiquetas()[$grupo['modulo']] ?? $grupo['modulo'];
        $periodoTxt = $this->periodoTexto($grupo['periodo'], $grupo['modo']);
        $monedaTxt = '';
        if (! empty($grupo['separar_por_moneda'])) {
            $monedaTxt = ' — '.$this->abreviaturaMoneda((int) $grupo['moneda_id'], $lineas);
        }
        $titulo = trim($etiquetaModulo.' resumido '.$periodoTxt.$monedaTxt);
        sort($numeros);

        return [
            'tipo' => 'virtual',
            'virtual' => true,
            'asiento_id' => null,
            'asiento_ids' => $ids,
            'numero_fisico' => max($numeros),
            'numeros_fisicos' => $numeros,
            'fecha' => $fechaVirtual,
            'sort_fecha' => $fechaVirtual,
            'sort_numero' => max($numeros),
            'modulo' => $grupo['modulo'],
            'titulo_extra' => $titulo,
            'observacion' => $titulo.' ('.count($numeros).' asientos)',
            'lineas' => $lineas,
            'total_debe' => round($totDebe, 2),
            'total_haber' => round($totHaber, 2),
            'balanceado' => abs(round($totDebe - $totHaber, 2)) <= AsientoBalanceSupport::TOLERANCIA,
            'moneda_id' => (int) $grupo['moneda_id'],
            'cotizacion' => $cotizacion,
            'abreviatura_moneda' => $abrev !== '' ? $abrev : $this->abreviaturaMoneda((int) $grupo['moneda_id'], $lineas),
            'nombreempresa' => $nombreEmpresa,
            'nro_visual' => max($numeros),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $bloques
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function ordenarYNumerar(array $bloques, array $filtros): array
    {
        usort($bloques, static function (array $a, array $b): int {
            $cmp = strcmp((string) $a['sort_fecha'], (string) $b['sort_fecha']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return ((int) $a['sort_numero']) <=> ((int) $b['sort_numero']);
        });

        $definitivo = ($filtros['tipo_informe'] ?? '') === LibroDiarioListadoFiltros::TIPO_DEFINITIVO;
        $nro = (int) ($filtros['nro_asiento_inicial'] ?? 1);
        foreach ($bloques as &$bloque) {
            if ($definitivo) {
                $bloque['nro_visual'] = $nro;
                $nro++;
            } else {
                $bloque['nro_visual'] = (int) $bloque['numero_fisico'];
            }
            $bloque['mostrar_fisico_entre_parentesis'] = $definitivo;
        }
        unset($bloque);

        return $bloques;
    }

    private function periodoClave(string $fechaYmd, string $modo): string
    {
        $fecha = Carbon::parse($fechaYmd);
        if ($modo === LibroDiarioAgrupacionConfig::MODO_RESUMIDO_ANUAL) {
            return $fecha->format('Y');
        }

        return $fecha->format('Ym');
    }

    private function fechaFinPeriodo(string $periodo, string $modo): string
    {
        if ($modo === LibroDiarioAgrupacionConfig::MODO_RESUMIDO_ANUAL) {
            return sprintf('%04d-12-31', (int) $periodo);
        }
        $anio = (int) substr($periodo, 0, 4);
        $mes = (int) substr($periodo, 4, 2);

        return Carbon::create($anio, $mes, 1)->endOfMonth()->format('Y-m-d');
    }

    private function periodoTexto(string $periodo, string $modo): string
    {
        if ($modo === LibroDiarioAgrupacionConfig::MODO_RESUMIDO_ANUAL) {
            return $periodo;
        }
        $anio = substr($periodo, 0, 4);
        $mes = substr($periodo, 4, 2);

        return $mes.'/'.$anio;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     */
    private function abreviaturaMoneda(int $monedaId, array $lineas): string
    {
        foreach ($lineas as $linea) {
            $abr = trim((string) ($linea['abreviatura_moneda'] ?? ''));
            if ($abr !== '') {
                return $abr;
            }
        }
        if ($monedaId <= 0) {
            return '';
        }
        $moneda = Moneda::query()->find($monedaId);

        return (string) ($moneda->abreviatura ?? $moneda->nombre ?? '');
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array<string, array{modo: string, separar_por_moneda: bool}>  $criterios
     */
    private function armarSubtitulo(array $filtros, array $criterios): string
    {
        $partes = [];
        $tipo = ($filtros['tipo_informe'] ?? '') === LibroDiarioListadoFiltros::TIPO_DEFINITIVO
            ? 'Definitivo'
            : 'Borrador';
        $partes[] = 'Tipo: '.$tipo;
        $partes[] = 'Período: '
            .Carbon::parse((string) $filtros['fecha_desde'])->format('d/m/Y')
            .' — '
            .Carbon::parse((string) $filtros['fecha_hasta'])->format('d/m/Y');

        $empresaIds = array_values(array_filter(array_map('intval', $filtros['empresa_ids'] ?? [])));
        if ($empresaIds !== []) {
            $nombres = Empresa::query()->whereIn('id', $empresaIds)->orderBy('nombre')->pluck('nombre')->all();
            $partes[] = 'Empresa'.(count($nombres) > 1 ? 's' : '').': '.implode(', ', $nombres);
            if (count($empresaIds) > 1) {
                $partes[] = ! empty($filtros['consolidar_empresas']) ? 'Consolidado' : 'Por empresa';
            }
        }

        $monedaId = max(1, (int) ($filtros['moneda_id'] ?? 1));
        $moneda = Moneda::query()->find($monedaId);
        $partes[] = 'Expresado en: '.trim((string) (($moneda->nombre ?? '').' ('.($moneda->abreviatura ?? $this->monedaConverter->abreviaturaMoneda($monedaId)).')'));
        if (! empty($filtros['solo_moneda_origen'])) {
            $partes[] = 'Solo moneda origen';
        }

        $agrup = [];
        foreach ($criterios as $mod => $c) {
            $eti = LibroDiarioModuloSupport::etiquetas()[$mod] ?? $mod;
            $agrup[] = $eti.': '.LibroDiarioAgrupacionSupport::etiquetaModo($c['modo']);
        }
        if ($agrup !== []) {
            $partes[] = 'Agrupación: '.implode('; ', $agrup);
        }

        return implode(' | ', $partes);
    }

    public function formatearEmpresasTexto(array $filtros): string
    {
        $empresaIds = array_values(array_filter(array_map('intval', $filtros['empresa_ids'] ?? [])));
        if ($empresaIds === []) {
            return '';
        }
        $nombres = Empresa::query()->whereIn('id', $empresaIds)->orderBy('nombre')->pluck('nombre')->all();

        return implode(', ', $nombres);
    }

    /**
     * @param  list<array<string, mixed>>  $bloques
     * @return list<string>
     */
    private function advertencias(array $bloques): array
    {
        $avisos = [];
        $desbalanceados = 0;
        foreach ($bloques as $b) {
            if (($b['tipo'] ?? '') === 'header_empresa') {
                continue;
            }
            if (empty($b['balanceado'])) {
                $desbalanceados++;
            }
        }
        if ($desbalanceados > 0) {
            $avisos[] = $desbalanceados.' asiento(s) desbalanceado(s) en el listado.';
        }

        return $avisos;
    }

    public function formatearFechaVisual(string $ymd): string
    {
        try {
            return Carbon::parse($ymd)->format('d/m/Y');
        } catch (\Throwable) {
            return $ymd;
        }
    }
}
