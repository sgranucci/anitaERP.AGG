<?php

namespace App\Services\Sueldos;

use App\Models\Configuracion\Empresa;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Models\Sueldos\Novedad_Sueldos;
use App\Repositories\Sueldos\Liquidacion_SueldosRepositoryInterface;
use App\Support\Sueldos\EmpleadoEstados;
use App\Support\Sueldos\LiquidacionReplicaDestino;
use App\Support\Sueldos\NovedadSueldosCatalogo;
use App\Support\Sueldos\NovedadSueldosVigencia;
use Illuminate\Support\Facades\DB;

/**
 * Alta de corrida en la empresa actual, copia opcional de la cabecera
 * a otras empresas y copia opcional de las novedades del período al grupo.
 */
class LiquidacionReplicaService
{
    public function __construct(
        private Liquidacion_SueldosRepositoryInterface $repository,
        private NovedadMultiempresaReplicatorService $novedadesMultiempresa,
    ) {}

    /**
     * @param  array<string, mixed>  $data  payload validado del alta
     * @param  list<int>  $grupoIds  empresas asignadas al usuario
     * @return array{mensaje: string, principal: Liquidacion_Sueldos}
     */
    public function crear(array $data, array $grupoIds): array
    {
        $empresaActual = (int) ($data['empresa_id'] ?? 0);
        $modo = (string) ($data['destino_corrida'] ?? LiquidacionReplicaDestino::SOLO_ACTUAL);
        $elegidas = array_map('intval', (array) ($data['replica_empresa_ids'] ?? []));
        $replicarNovedades = (bool) ($data['replicar_novedades'] ?? false);
        $elegidasNovedades = array_key_exists('novedad_empresa_ids', $data) && $data['novedad_empresa_ids'] !== null
            ? array_map('intval', (array) $data['novedad_empresa_ids'])
            : null;

        $destinos = LiquidacionReplicaDestino::resolver(
            $modo,
            $empresaActual,
            $grupoIds,
            $elegidas,
            $replicarNovedades,
            $elegidasNovedades
        );

        $payloadBase = $data;
        unset(
            $payloadBase['destino_corrida'],
            $payloadBase['replica_empresa_ids'],
            $payloadBase['replicar_novedades'],
            $payloadBase['novedad_empresa_ids'],
            $payloadBase['novedad_empresas_elegidas']
        );

        return DB::transaction(function () use ($payloadBase, $empresaActual, $destinos, $replicarNovedades) {
            $idsNombre = array_values(array_unique(array_merge([$empresaActual], $destinos['corridas'], $destinos['novedades'])));
            $nombres = Empresa::query()->whereIn('id', $idsNombre)->pluck('nombre', 'id');
            $nombreDe = function (int $id) use ($nombres): string {
                $nombre = trim((string) ($nombres[$id] ?? ''));

                return $nombre !== '' ? $nombre : ('Empresa '.$id);
            };

            $principal = $this->repository->create($payloadBase);
            $numero = (int) $principal->numero;

            $legajosOrigen = $this->legajosDeEmpleados(array_map('intval', (array) ($payloadBase['empleado_ids'] ?? [])));
            $avisos = [];
            $replicas = [];

            foreach ($destinos['corridas'] as $destId) {
                $payload = $payloadBase;
                $payload['empresa_id'] = $destId;
                if ($this->repository->contarPorNumero($numero, $destId) > 0) {
                    $payload['numero'] = $this->repository->proximoNumero($destId);
                    $avisos[] = 'En '.$nombreDe($destId).' el código Anita '.$numero.' ya existía y se asignó otro.';
                } else {
                    $payload['numero'] = $numero;
                }

                if ((string) ($payload['empleados_modo'] ?? 'todos') === 'seleccion') {
                    $mapa = $this->empleadosPorLegajo($destId, array_values($legajosOrigen));
                    $ids = [];
                    foreach ((array) ($payload['empleado_ids'] ?? []) as $origenId) {
                        $legajo = (int) ($legajosOrigen[(int) $origenId] ?? 0);
                        if ($legajo > 0 && isset($mapa[$legajo])) {
                            $ids[] = $mapa[$legajo];
                        }
                    }
                    $payload['empleado_ids'] = array_values(array_unique($ids));
                    if ($payload['empleado_ids'] === []) {
                        $avisos[] = 'En '.$nombreDe($destId).' no había legajos equivalentes a la selección; esa corrida quedó sin empleados.';
                    }
                }

                $replicas[] = $this->repository->create($payload);
            }

            $novedades = ['creadas' => 0, 'existentes' => 0, 'sin_legajo' => 0];
            if ($replicarNovedades && $destinos['novedades'] !== []) {
                $periodo = (int) preg_replace('/\D+/', '', (string) ($principal->periodo ?? $payloadBase['periodo'] ?? ''));
                $novedades = $this->replicarNovedades($empresaActual, $destinos['novedades'], $periodo);
            }

            return [
                'principal' => $principal,
                'mensaje' => $this->mensaje(
                    $principal,
                    $nombreDe($empresaActual),
                    $replicas,
                    $nombres->all(),
                    $replicarNovedades,
                    $novedades,
                    $avisos
                ),
            ];
        });
    }

    /**
     * @param  list<int>  $empleadoIds
     * @return array<int, int> empleado_id => legajo
     */
    private function legajosDeEmpleados(array $empleadoIds): array
    {
        $empleadoIds = array_values(array_filter($empleadoIds, fn (int $id) => $id > 0));
        if ($empleadoIds === []) {
            return [];
        }

        $map = [];
        foreach (Empleado_Sueldos::query()->whereIn('id', $empleadoIds)->get(['id', 'legajo']) as $empleado) {
            $legajo = (int) ($empleado->legajo ?? 0);
            if ($legajo > 0) {
                $map[(int) $empleado->id] = $legajo;
            }
        }

        return $map;
    }

    /**
     * @param  list<int>  $legajos
     * @return array<int, int> legajo => empleado_id (prioriza activo)
     */
    private function empleadosPorLegajo(int $empresaId, array $legajos): array
    {
        $legajos = array_values(array_unique(array_filter($legajos, fn (int $l) => $l > 0)));
        if ($empresaId <= 0 || $legajos === []) {
            return [];
        }

        $rows = Empleado_Sueldos::query()
            ->where('empresa_id', $empresaId)
            ->whereIn('legajo', $legajos)
            ->orderByRaw('CASE WHEN estado = ? THEN 0 WHEN estado = ? THEN 1 ELSE 2 END', [
                EmpleadoEstados::ACTIVO,
                EmpleadoEstados::PROVISORIO,
            ])
            ->orderBy('id')
            ->get(['id', 'legajo']);

        $map = [];
        foreach ($rows as $row) {
            $legajo = (int) $row->legajo;
            if ($legajo > 0 && ! isset($map[$legajo])) {
                $map[$legajo] = (int) $row->id;
            }
        }

        return $map;
    }

    /**
     * Misma réplica que la solapa Novedades del legajo: 420/422/423/430
     * (y momento vacaciones) al legajo activo de las empresas destino.
     * Si la copia ya existe, se actualiza.
     *
     * @param  list<int>  $empresasDestino
     * @return array{creadas: int, existentes: int, sin_legajo: int}
     */
    private function replicarNovedades(int $empresaOrigen, array $empresasDestino, int $periodoYm): array
    {
        $creadas = 0;
        $existentes = 0;
        $sinLegajo = 0;
        if ($empresaOrigen <= 0 || $periodoYm <= 0 || $empresasDestino === []) {
            return ['creadas' => 0, 'existentes' => 0, 'sin_legajo' => 0];
        }

        [$ini, $fin] = NovedadSueldosVigencia::limitesPeriodo($periodoYm);
        $iniDia = $ini->toDateString();
        $finDia = $fin->toDateString();

        $codigosVacaciones = NovedadMultiempresaReplicatorService::CONCEPTOS_VACACIONES;
        $novedades = Novedad_Sueldos::query()
            ->with('concepto:id,codigo,momento')
            ->where('empresa_id', $empresaOrigen)
            ->where('estado', '!=', NovedadSueldosCatalogo::ESTADO_ANULADA)
            ->where(function ($q) use ($codigosVacaciones) {
                $q->whereIn('concepto_codigo', $codigosVacaciones)
                    ->orWhereIn('concepto_id', function ($sub) {
                        $sub->select('id')
                            ->from('concepto_sueldos')
                            ->where('momento', 'like', 'vacaciones%');
                    });
            })
            ->where(function ($q) use ($periodoYm, $iniDia, $finDia) {
                $q->where(function ($q2) use ($periodoYm) {
                    $q2->whereNull('fecha_desde')->where('periodo', $periodoYm);
                })->orWhere(function ($q2) use ($iniDia, $finDia) {
                    $q2->whereNotNull('fecha_desde')
                        ->whereDate('fecha_desde', '<=', $finDia)
                        ->where(function ($q3) use ($iniDia) {
                            $q3->whereNull('fecha_hasta')->orWhereDate('fecha_hasta', '>=', $iniDia);
                        });
                });
            })
            ->orderBy('id')
            ->get()
            ->filter(fn (Novedad_Sueldos $n) => NovedadMultiempresaReplicatorService::esNovedadVacacionesReplicable($n))
            ->values();

        if ($novedades->isEmpty()) {
            return ['creadas' => 0, 'existentes' => 0, 'sin_legajo' => 0];
        }

        foreach ($novedades as $origen) {
            $escritas = $this->novedadesMultiempresa->replicarNovedad($origen, $empresasDestino);
            if ($escritas === 0) {
                $sinLegajo++;
            } else {
                $creadas++;
            }
        }

        return ['creadas' => $creadas, 'existentes' => 0, 'sin_legajo' => $sinLegajo];
    }

    /**
     * @param  list<Liquidacion_Sueldos>  $replicas
     * @param  array<int|string, string>  $nombres
     * @param  array{creadas: int, existentes: int, sin_legajo: int}  $novedades
     * @param  list<string>  $avisos
     */
    private function mensaje(
        Liquidacion_Sueldos $principal,
        string $nombreOrigen,
        array $replicas,
        array $nombres,
        bool $replicarNovedades,
        array $novedades,
        array $avisos
    ): string {
        $txt = 'Corrida de liquidación creada (cód. Anita '.$principal->numero.')';
        if ($nombreOrigen !== '') {
            $txt .= ' en '.$nombreOrigen;
        }
        $txt .= '.';

        if ($replicas !== []) {
            $pedazos = [];
            foreach ($replicas as $replica) {
                $nombre = (string) ($nombres[(int) $replica->empresa_id] ?? ('Empresa '.$replica->empresa_id));
                $pedazos[] = $nombre.' (cód. '.$replica->numero.')';
            }
            $txt .= ' Replicada en '.implode(', ', $pedazos).'.';
        }

        if ($replicarNovedades) {
            if ((int) $novedades['creadas'] === 0 && (int) $novedades['existentes'] === 0 && (int) $novedades['sin_legajo'] === 0) {
                $txt .= ' No había novedades de vacaciones del período para copiar a las otras empresas.';
            } else {
                $txt .= ' Novedades de vacaciones replicadas: '.(int) $novedades['creadas'].'.';
                if ((int) $novedades['sin_legajo'] > 0) {
                    $txt .= ' Sin legajo activo en el destino: '.(int) $novedades['sin_legajo'].'.';
                }
            }
        }

        if ($avisos !== []) {
            $txt .= ' '.implode(' ', $avisos);
        }

        return $txt;
    }
}
