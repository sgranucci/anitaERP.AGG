<?php

namespace App\Services\Sueldos;

use App\Models\Sueldos\Tipo_Ausencia_Sueldos;
use App\Support\Sueldos\NovedadSueldosCatalogo;
use App\Support\Sueldos\VacacionPlanAnitaMapper;
use App\Support\Sueldos\VacacionRealExcelParser;
use Illuminate\Support\Facades\DB;

/**
 * Carga en el legajo las fechas reales de salida del Excel de vacaciones.
 * Cada fila queda planificada: no descuenta saldo ni genera novedad de liquidación.
 * Reemplaza, del año del archivo, las planificadas que vinieron de Anita (vacempl)
 * o de una importación anterior de este Excel. No toca tomadas, liquidadas ni carga manual.
 */
class VacacionRealExcelImportService
{
    public const MARCA = 'Plan Excel vacaciones reales';

    public const MARCA_ANITA = 'Plan Anita vacempl';

    public function __construct(private VacacionRealExcelParser $parser)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function importar(string $path, bool $dryRun, ?int $usuarioId = null): array
    {
        ini_set('max_execution_time', '0');

        $leido = $this->parser->leer($path);
        $res = [
            'dry_run' => $dryRun,
            'leidas' => count($leido['filas']) + $leido['duplicadas'],
            'unicas' => count($leido['filas']),
            'duplicadas' => $leido['duplicadas'],
            'listas' => 0,
            'sin_empleado' => [],
            'sin_empleado_total' => 0,
            'omitidas_protegidas' => [],
            'omitidas_total' => 0,
            'dejadas_por_liquidacion' => [],
            'dejadas_por_liquidacion_total' => 0,
            'reemplazar' => 0,
            'novedades_a_anular' => 0,
            'anios' => [],
            'muestra' => [],
            'errores' => $leido['errores'],
            'bloqueado' => false,
            'importadas' => 0,
        ];

        if ($leido['filas'] === []) {
            if ($res['errores'] === []) {
                $res['errores'][] = 'El archivo no tiene filas de vacaciones.';
            }

            return $res;
        }

        $tipo = Tipo_Ausencia_Sueldos::query()
            ->where('categoria', 'vacaciones')
            ->orderBy('codigo')
            ->first();
        if ($tipo === null) {
            $res['errores'][] = 'No hay un tipo de ausencia de categoría vacaciones.';

            return $res;
        }

        $empresaIdPorCodigo = [];
        foreach (DB::table('empresa')->select('id', 'codigo')->get() as $empresa) {
            $codigo = $this->codigo($empresa->codigo);
            if ($codigo !== null) {
                $empresaIdPorCodigo[$codigo] = (int) $empresa->id;
            }
        }

        $legajos = array_values(array_unique(array_map(fn ($f) => $f['legajo'], $leido['filas'])));
        $empleadoPorClave = [];
        foreach (array_chunk($legajos, 500) as $lote) {
            foreach (DB::table('empleado_sueldos')->select('id', 'empresa_id', 'legajo')->whereIn('legajo', $lote)->get() as $emp) {
                $empleadoPorClave[(int) $emp->empresa_id.'|'.(int) $emp->legajo] = (int) $emp->id;
            }
        }

        $filas = [];
        $anios = [];
        foreach ($leido['filas'] as $fila) {
            $codigoEmpresa = (string) $fila['empresa'];
            $empresaId = $empresaIdPorCodigo[$codigoEmpresa] ?? null;
            $empleadoId = $empresaId !== null ? ($empleadoPorClave[$empresaId.'|'.$fila['legajo']] ?? null) : null;
            if ($empleadoId === null) {
                $res['sin_empleado_total']++;
                if (count($res['sin_empleado']) < 40) {
                    $res['sin_empleado'][] = sprintf(
                        'Fila %d: empresa %d legajo %d %s no está en el legajo.',
                        $fila['fila'],
                        $fila['empresa'],
                        $fila['legajo'],
                        $fila['nombre']
                    );
                }
                continue;
            }

            $evento = VacacionPlanAnitaMapper::evento(
                $fila['periodo'],
                $fila['sale_anita'],
                0,
                (float) $fila['cantidad'],
                false
            );
            if ($evento === null) {
                $res['errores'][] = 'Fila '.$fila['fila'].' ('.$fila['nombre'].'): no se pudo armar el tramo.';
                continue;
            }

            $anios[$evento['anio']] = true;
            $filas[] = [
                'empleado_id' => $empleadoId,
                'tipo_ausencia_id' => (int) $tipo->id,
                'anio_imputacion' => $evento['anio'],
                'fecha_desde' => $evento['fecha_desde'],
                'fecha_hasta' => $evento['fecha_hasta'],
                'fecha_programada' => null,
                'fecha_real' => $evento['fecha_desde'],
                'dias' => $evento['dias'],
                'tipo_dias' => 'corridos',
                'modalidad_vacaciones' => null,
                'estado' => 'planificada',
                'observacion' => self::MARCA.' '.$fila['periodo'],
                'usuario_id' => $usuarioId,
                'nombre' => $fila['nombre'],
                'empresa' => $fila['empresa'],
                'legajo' => $fila['legajo'],
            ];
        }

        $res['anios'] = array_keys($anios);
        sort($res['anios']);

        $empleadoIds = array_column($filas, 'empleado_id');
        $protegidas = $this->fechasProtegidas($empleadoIds, $res['anios']);
        $idsCandidatos = $this->idsAReemplazar($empleadoIds, $res['anios']);
        $bloqueados = $this->ausenciasEnLiquidacionCerrada($idsCandidatos);
        foreach ($bloqueados as $bloqueada) {
            $protegidas[$bloqueada['empleado_id'].'|'.$bloqueada['fecha_desde']] = true;
            $res['dejadas_por_liquidacion_total']++;
            if (count($res['dejadas_por_liquidacion']) < 20) {
                $res['dejadas_por_liquidacion'][] = sprintf(
                    'Legajo %d, salida %s (%s días): ya entró en una liquidación cerrada y se deja como está.',
                    $bloqueada['legajo'],
                    $bloqueada['fecha_desde'],
                    $bloqueada['dias']
                );
            }
        }

        $listas = [];
        foreach ($filas as $fila) {
            $clave = $fila['empleado_id'].'|'.$fila['fecha_desde'];
            if (isset($protegidas[$clave])) {
                $res['omitidas_total']++;
                if (count($res['omitidas_protegidas']) < 40) {
                    $res['omitidas_protegidas'][] = sprintf(
                        '%s (empresa %d legajo %d) ya tiene un tramo el %s que no se pisa (manual, tomada, liquidada o ya liquidada en sueldos).',
                        $fila['nombre'],
                        $fila['empresa'],
                        $fila['legajo'],
                        $fila['fecha_desde']
                    );
                }
                continue;
            }
            $listas[] = $fila;
        }

        $idsBloqueados = array_column($bloqueados, 'id');
        $idsReemplazo = array_values(array_diff($idsCandidatos, $idsBloqueados));
        $res['reemplazar'] = count($idsReemplazo);
        $res['listas'] = count($listas);
        $res['muestra'] = array_map(fn ($f) => [
            'empresa' => $f['empresa'],
            'legajo' => $f['legajo'],
            'nombre' => $f['nombre'],
            'anio' => $f['anio_imputacion'],
            'desde' => $f['fecha_desde'],
            'hasta' => $f['fecha_hasta'],
            'dias' => $f['dias'],
        ], array_slice($listas, 0, 12));

        $res['novedades_a_anular'] = $this->contarNovedadesActivas($idsReemplazo);

        if ($dryRun) {
            return $res;
        }

        $ahora = now();
        DB::transaction(function () use ($listas, $idsReemplazo, $ahora, &$res) {
            if ($idsReemplazo !== []) {
                DB::table('novedad_sueldos')
                    ->whereIn('ausencia_id', $idsReemplazo)
                    ->where('estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA)
                    ->update([
                        'estado' => NovedadSueldosCatalogo::ESTADO_ANULADA,
                        'observacion' => 'Anulada por importación de vacaciones reales desde Excel',
                        'updated_at' => $ahora,
                    ]);
                foreach (array_chunk($idsReemplazo, 400) as $lote) {
                    DB::table('empleado_ausencia_sueldos')->whereIn('id', $lote)->delete();
                }
            }

            $insertar = [];
            foreach ($listas as $fila) {
                unset($fila['nombre'], $fila['empresa'], $fila['legajo']);
                $fila['created_at'] = $ahora;
                $fila['updated_at'] = $ahora;
                $insertar[] = $fila;
            }
            foreach (array_chunk($insertar, 400) as $lote) {
                DB::table('empleado_ausencia_sueldos')->insert($lote);
            }
            $res['importadas'] = count($insertar);
        });

        return $res;
    }

    /**
     * @param  list<int>  $empleadoIds
     * @param  list<int>  $anios
     * @return array<string, true>
     */
    private function fechasProtegidas(array $empleadoIds, array $anios): array
    {
        $protegidas = [];
        $empleadoIds = array_values(array_unique(array_filter($empleadoIds)));
        if ($empleadoIds === [] || $anios === []) {
            return $protegidas;
        }

        foreach (array_chunk($empleadoIds, 500) as $lote) {
            $rows = DB::table('empleado_ausencia_sueldos')
                ->whereIn('empleado_id', $lote)
                ->whereIn('anio_imputacion', $anios)
                ->where('estado', '<>', 'anulada')
                ->get(['empleado_id', 'fecha_desde', 'estado', 'observacion']);
            foreach ($rows as $row) {
                if ($this->esReemplazable((string) $row->estado, (string) ($row->observacion ?? ''))) {
                    continue;
                }
                $fecha = substr((string) $row->fecha_desde, 0, 10);
                $protegidas[(int) $row->empleado_id.'|'.$fecha] = true;
            }
        }

        return $protegidas;
    }

    /**
     * @param  list<int>  $empleadoIds
     * @param  list<int>  $anios
     * @return list<int>
     */
    private function idsAReemplazar(array $empleadoIds, array $anios): array
    {
        $ids = [];
        $empleadoIds = array_values(array_unique(array_filter($empleadoIds)));
        if ($empleadoIds === [] || $anios === []) {
            return $ids;
        }

        foreach (array_chunk($empleadoIds, 500) as $lote) {
            $rows = DB::table('empleado_ausencia_sueldos')
                ->whereIn('empleado_id', $lote)
                ->whereIn('anio_imputacion', $anios)
                ->where('estado', 'planificada')
                ->where(function ($q) {
                    $q->where('observacion', 'like', self::MARCA.'%')
                        ->orWhere('observacion', 'like', self::MARCA_ANITA.'%');
                })
                ->pluck('id');
            foreach ($rows as $id) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    private function esReemplazable(string $estado, string $observacion): bool
    {
        if ($estado !== 'planificada') {
            return false;
        }

        return str_starts_with($observacion, self::MARCA)
            || str_starts_with($observacion, self::MARCA_ANITA);
    }

    /**
     * Planificadas que ya entraron en una corrida cerrada: no se borran.
     *
     * @param  list<int>  $ausenciaIds
     * @return list<array{id:int,empleado_id:int,legajo:int,fecha_desde:string,dias:string}>
     */
    private function ausenciasEnLiquidacionCerrada(array $ausenciaIds): array
    {
        if ($ausenciaIds === []) {
            return [];
        }

        $filas = [];
        $vistas = [];
        foreach (array_chunk($ausenciaIds, 500) as $lote) {
            $rows = DB::table('novedad_sueldos as n')
                ->join('liquidacion_sueldos as l', 'l.id', '=', 'n.liquidacion_id')
                ->join('empleado_ausencia_sueldos as a', 'a.id', '=', 'n.ausencia_id')
                ->join('empleado_sueldos as e', 'e.id', '=', 'a.empleado_id')
                ->whereIn('n.ausencia_id', $lote)
                ->where('n.estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA)
                ->whereIn('l.estado', NovedadSueldosCatalogo::ESTADOS_CORRIDA_LIQUIDADA)
                ->get(['a.id', 'a.empleado_id', 'a.fecha_desde', 'a.dias', 'e.legajo']);
            foreach ($rows as $row) {
                if (isset($vistas[(int) $row->id])) {
                    continue;
                }
                $vistas[(int) $row->id] = true;
                $filas[] = [
                    'id' => (int) $row->id,
                    'empleado_id' => (int) $row->empleado_id,
                    'legajo' => (int) $row->legajo,
                    'fecha_desde' => substr((string) $row->fecha_desde, 0, 10),
                    'dias' => (string) $row->dias,
                ];
            }
        }

        return $filas;
    }

    /**
     * @param  list<int>  $ausenciaIds
     */
    private function contarNovedadesActivas(array $ausenciaIds): int
    {
        if ($ausenciaIds === []) {
            return 0;
        }
        $total = 0;
        foreach (array_chunk($ausenciaIds, 500) as $lote) {
            $total += (int) DB::table('novedad_sueldos')
                ->whereIn('ausencia_id', $lote)
                ->where('estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA)
                ->count();
        }

        return $total;
    }

    private function codigo(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        if (is_numeric($texto)) {
            return (string) (int) $texto;
        }

        return mb_strtoupper($texto);
    }
}
