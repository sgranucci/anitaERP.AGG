<?php

namespace App\Repositories\Sueldos;

use App\ApiAnita;
use App\Models\Sueldos\Empleado_Archivo_Sueldos;
use App\Models\Sueldos\Empleado_Base_Sueldos;
use App\Models\Sueldos\Empleado_Ingreso_Sueldos;
use App\Models\Sueldos\Empleado_Leyenda_Sueldos;
use App\Models\Sueldos\Empleado_Sueldos;
use App\Models\Sueldos\Lsd_Empleado_Revista_Sueldos;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Sueldos\EmpleadoDomicilioVinculador;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Sueldos\CategoriaOrigenBases;
use App\Support\Sueldos\EmpleadoEstados;
use App\Support\Sueldos\EmpleadoSueldosListadoColumnas;
use App\Support\Sueldos\EmpleadoSueldosListadoFiltros;
use App\Support\Sueldos\VacacionFechaAnita;
use App\Models\Sueldos\Categoria_Sueldos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Empleado_SueldosRepository implements Empleado_SueldosRepositoryInterface
{
    public function __construct(
        protected Empleado_Sueldos $model,
        protected EmpresaRepositoryInterface $empresaRepository,
    ) {
    }

    public function all()
    {
        $query = $this->model->newQuery()->orderBy('legajo');
        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'empleado_sueldos.empresa_id');

        return $query->get();
    }

    public function find($id)
    {
        return $this->model->find($id);
    }

    public function findOrFail($id)
    {
        $emp = $this->model->newQuery()
            ->with([
                'empresa', 'categoria', 'agrupamiento', 'lugartrabajo', 'centrocosto',
                'obrasocial', 'sindicato', 'vacacion', 'art', 'motivoegreso',
                'leyendas', 'ingresos.motivoegreso', 'archivos', 'paisNacimiento', 'revistasLsd',
                'pais', 'provinciaDomicilio', 'localidadDomicilio',
            ])
            ->findOrFail($id);

        if (! $this->empresaRepository->empresaIdPermitida((int) $emp->empresa_id)) {
            abort(403, 'No tiene acceso a la empresa del empleado.');
        }

        return $emp;
    }

    public function findOperativo(int $id)
    {
        return $this->findOrFail($id);
    }

    public function findOperativoPorLegajo(int $legajo, ?int $empresaId = null)
    {
        $query = $this->queryOperativaParaConsulta($empresaId)
            ->where('empleado_sueldos.legajo', $legajo);

        return $query->first();
    }

    public function consultaOperativa(string $texto = '', ?int $empresaId = null, int $limite = 100)
    {
        $query = $this->queryOperativaParaConsulta($empresaId);
        $texto = trim($texto);

        if ($texto !== '') {
            $query->where(function ($q) use ($texto) {
                $q->where('empleado_sueldos.nombre', 'like', '%'.$texto.'%')
                    ->orWhere('empleado_sueldos.documento', 'like', '%'.$texto.'%')
                    ->orWhere('empleado_sueldos.cuil', 'like', '%'.$texto.'%');

                if (ctype_digit($texto)) {
                    $q->orWhere('empleado_sueldos.legajo', (int) $texto);
                }
            });
        }

        return $query
            ->orderBy('empleado_sueldos.legajo')
            ->limit(max(1, min($limite, 200)))
            ->get();
    }

    public function proximoLegajo(int $empresaId): int
    {
        $max = (int) $this->model->newQuery()
            ->where('empresa_id', $empresaId)
            ->max('legajo');

        return $max + 1;
    }

    private function queryOperativaParaConsulta(?int $empresaId = null)
    {
        $query = $this->model->newQuery()
            ->select([
                'empleado_sueldos.id',
                'empleado_sueldos.empresa_id',
                'empleado_sueldos.legajo',
                'empleado_sueldos.nombre',
                'empleado_sueldos.documento',
                'empleado_sueldos.cuil',
                'empleado_sueldos.estado',
            ])
            ->where(function ($q) {
                $q->whereNull('empleado_sueldos.estado')
                    ->orWhere('empleado_sueldos.estado', '!=', EmpleadoEstados::BAJA);
            });

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'empleado_sueldos.empresa_id');
        if ($empresaId !== null && $empresaId > 0) {
            if (! $this->empresaRepository->empresaIdPermitida($empresaId)) {
                abort(403, 'Empresa no permitida.');
            }
            $query->where('empleado_sueldos.empresa_id', $empresaId);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>|string|null  $filtros
     */
    public function leeEmpleado($filtros, $flPaginando = null)
    {
        if (is_string($filtros)) {
            $texto = trim($filtros);
            $filtros = array_merge(EmpleadoSueldosListadoFiltros::filtrosVacios(), [
                'valor' => $texto,
                'busqueda' => $texto,
            ]);
        } elseif (! is_array($filtros)) {
            $filtros = EmpleadoSueldosListadoFiltros::filtrosVacios();
        }

        $query = $this->queryEmpleadoListado($filtros);

        $perPage = (int) ($filtros['_per_page'] ?? 15);
        if ($perPage < 1) {
            $perPage = 15;
        }

        $result = isset($flPaginando) && $flPaginando
            ? $query->paginate($perPage)
            : $query->get();

        $items = method_exists($result, 'items') ? $result->items() : $result;
        foreach ($items as $row) {
            if (trim((string) ($row->nombreempresa ?? '')) === '') {
                $row->setAttribute('nombreempresa', optional($row->empresa)->nombre);
            }
            if (trim((string) ($row->nombrecategoria ?? '')) === '') {
                $row->setAttribute('nombrecategoria', optional($row->categoria)->descripcion);
            }
            if (trim((string) ($row->nombrecentrocosto ?? '')) === '') {
                $row->setAttribute('nombrecentrocosto', optional($row->centrocosto)->nombre);
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function queryEmpleadoListado(array $filtros)
    {
        $query = $this->model->newQuery()
            ->select([
                'empleado_sueldos.*',
                'empresa.nombre as nombreempresa',
                'empresa_cuenta.codigo as codigocuentaempresa',
                'empresa_cuenta.nombre as nombrecuentaempresa',
                'categoria_sueldos.descripcion as nombrecategoria',
                'centrocosto.nombre as nombrecentrocosto',
                'lugartrabajo_sueldos.nombre as nombrelugartrabajo',
                'agrupamiento_sueldos.descripcion as nombreagrupamiento',
                'obrasocial_sueldos.descripcion as nombreobrasocial',
                'sindicato_sueldos.descripcion as nombresindicato',
                'localidad.nombre as nombrelocalidad',
                'provincia.nombre as nombreprovincia',
            ])
            ->leftJoin('empresa', 'empresa.id', '=', 'empleado_sueldos.empresa_id')
            ->leftJoin('empresa as empresa_cuenta', 'empresa_cuenta.id', '=', 'empleado_sueldos.cuenta_empresa_id')
            ->leftJoin('categoria_sueldos', 'categoria_sueldos.id', '=', 'empleado_sueldos.categoria_id')
            ->leftJoin('centrocosto', 'centrocosto.id', '=', 'empleado_sueldos.centrocosto_id')
            ->leftJoin('lugartrabajo_sueldos', 'lugartrabajo_sueldos.id', '=', 'empleado_sueldos.lugartrabajo_id')
            ->leftJoin('agrupamiento_sueldos', 'agrupamiento_sueldos.id', '=', 'empleado_sueldos.agrupamiento_id')
            ->leftJoin('obrasocial_sueldos', 'obrasocial_sueldos.id', '=', 'empleado_sueldos.obrasocial_id')
            ->leftJoin('sindicato_sueldos', 'sindicato_sueldos.id', '=', 'empleado_sueldos.sindicato_id')
            ->leftJoin('localidad', 'localidad.id', '=', 'empleado_sueldos.localidad_id')
            ->leftJoin('provincia', 'provincia.id', '=', 'empleado_sueldos.provincia_id');

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'empleado_sueldos.empresa_id');
        EmpleadoSueldosListadoFiltros::aplicar($query, $filtros);
        EmpleadoSueldosListadoFiltros::aplicarOrden($query, $filtros);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesEmpleado(array $filtros): array
    {
        $campos = EmpleadoSueldosListadoFiltros::camposOrdenables();
        $agrupar = \App\Support\Listado\ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        $etiquetas = \App\Support\Listado\ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            EmpleadoSueldosListadoColumnas::RECURSO,
            EmpleadoSueldosListadoColumnas::catalogoActivo()
        );

        return \App\Support\Listado\ListadoCortesSupport::calcular(
            $this->queryEmpleadoListado($filtros),
            $agrupar,
            $campos,
            'empleado_sueldos.id',
            static fn (object $row, string $key): string => EmpleadoSueldosListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => EmpleadoSueldosListadoColumnas::sqlAgrupacion($key),
            $etiquetas,
            EmpleadoSueldosListadoColumnas::MEDIDAS
        );
    }

    public function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $empresaId = (int) ($data['empresa_id'] ?? 0);
            if (! $this->empresaRepository->empresaIdPermitida($empresaId)) {
                abort(403, 'Empresa no permitida.');
            }

            $leyendas = $this->extraerLeyendas($data);
            $archivos = $data['nombrearchivos'] ?? [];
            unset($data['nombrearchivos'], $data['nombresanteriores'], $data['leyendas'], $data['foto_archivo']);

            $data = $this->mapearDomicilioDescripcion($data);
            $data = $this->omitirRemuneracionSiCategoriaTabla($data, null);
            $data['estado'] = $data['estado'] ?? EmpleadoEstados::PROVISORIO;
            $data['usuario_alta_id'] = Auth::id();
            if (empty($data['legajo'])) {
                $data['legajo'] = $this->proximoLegajo($empresaId);
            }
            if (empty($data['cuenta_empresa_id'])) {
                $data['cuenta_empresa_id'] = $empresaId;
            }

            $emp = $this->model->create($this->soloFillable($data));
            $this->sincronizarLeyendas((int) $emp->id, $leyendas);
            $this->sincronizarRevistasLsd((int) $emp->id, $data['lsd_revista'] ?? []);

            if (! empty($data['fecha_ingreso'])) {
                Empleado_Ingreso_Sueldos::create([
                    'empleado_id' => $emp->id,
                    'fecha_ingreso' => $data['fecha_ingreso'],
                    'fecha_egreso' => null,
                    'tipo_movimiento' => 'I',
                    'usuario_id' => Auth::id(),
                ]);
            }

            $this->guardarArchivosNuevos($emp, $archivos);

            return $emp->fresh(['leyendas', 'archivos', 'ingresos']);
        });
    }

    public function update(array $data, $id)
    {
        return DB::transaction(function () use ($data, $id) {
            $emp = $this->findOrFail($id);
            $leyendas = $this->extraerLeyendas($data);
            $archivosNuevos = $data['nombrearchivos'] ?? [];
            $conservar = $data['nombresanteriores'] ?? null;
            $fotoArchivo = $data['foto_archivo'] ?? null;
            unset($data['nombrearchivos'], $data['nombresanteriores'], $data['leyendas'], $data['foto_archivo'], $data['estado']);

            // No permitir cambiar empresa en edición
            unset($data['empresa_id']);

            $data = $this->mapearDomicilioDescripcion($data);
            $data = $this->omitirRemuneracionSiCategoriaTabla($data, $emp);
            $emp->update($this->soloFillable($data));
            $this->sincronizarLeyendas((int) $emp->id, $leyendas);
            $this->sincronizarRevistasLsd((int) $emp->id, $data['lsd_revista'] ?? []);

            if (is_array($conservar)) {
                $this->sincronizarArchivosConservados($emp, $conservar);
            }
            $this->guardarArchivosNuevos($emp, $archivosNuevos);

            if ($fotoArchivo instanceof UploadedFile) {
                $this->guardarFoto($emp, $fotoArchivo);
            }

            return $emp->fresh(['leyendas', 'archivos', 'ingresos']);
        });
    }

    public function delete($id)
    {
        $emp = $this->findOrFail($id);
        $bloqueo = $this->mensajeBloqueoEliminacion($emp);
        if ($bloqueo !== null) {
            throw new \InvalidArgumentException($bloqueo);
        }

        $dir = 'public/archivos/empleados/'.$emp->id;
        if (Storage::exists($dir)) {
            Storage::deleteDirectory($dir);
        }

        return (bool) $emp->delete();
    }

    /**
     * Motivos RESTRICT / NO ACTION que impiden borrar el legajo.
     */
    private function mensajeBloqueoEliminacion(Empleado_Sueldos $emp): ?string
    {
        $motivos = [];

        $ppEmpleado = (int) DB::table('perdida_personal')
            ->where('empleado_sueldos_id', $emp->id)
            ->count();
        if ($ppEmpleado > 0) {
            $ejemplos = DB::table('perdida_personal')
                ->where('empleado_sueldos_id', $emp->id)
                ->orderByDesc('fecha')
                ->limit(3)
                ->pluck('numero')
                ->map(static fn ($n) => (string) $n)
                ->all();
            $extra = $ejemplos !== [] ? ' (ej. nro '.implode(', ', $ejemplos).')' : '';
            $motivos[] = $ppEmpleado.' pérdida(s) de personal como empleado'.$extra;
        }

        $ppSupervisor = (int) DB::table('perdida_personal')
            ->where('supervisor_empleado_sueldos_id', $emp->id)
            ->count();
        if ($ppSupervisor > 0) {
            $motivos[] = $ppSupervisor.' pérdida(s) de personal como supervisor';
        }

        $recibos = (int) DB::table('liquidacion_recibo_sueldos')
            ->where('empleado_id', $emp->id)
            ->count();
        if ($recibos > 0) {
            $motivos[] = $recibos.' recibo(s) de liquidación';
        }

        $reemplazos = (int) DB::table('empleado_contrato_sueldos')
            ->where('empleado_reemplazo_id', $emp->id)
            ->count();
        if ($reemplazos > 0) {
            $motivos[] = $reemplazos.' contrato(s) donde figura como reemplazo';
        }

        if ($motivos === []) {
            return null;
        }

        $legajo = (string) ($emp->legajo ?? $emp->id);

        return 'No se puede eliminar el legajo '.$legajo.': tiene '
            .implode('; ', $motivos)
            .'. Eliminá o reasigná esos registros antes de borrar el empleado.';
    }

    /** @param  list<string>  $leyendas */
    private function sincronizarLeyendas(int $empleadoId, array $leyendas): void
    {
        Empleado_Leyenda_Sueldos::query()->where('empleado_id', $empleadoId)->delete();
        $linea = 1;
        foreach ($leyendas as $texto) {
            $texto = trim((string) $texto);
            if ($texto === '') {
                continue;
            }
            Empleado_Leyenda_Sueldos::create([
                'empleado_id' => $empleadoId,
                'linea' => $linea++,
                'leyenda' => mb_substr($texto, 0, 80),
            ]);
        }
    }

    /** @param  list<array<string, mixed>>  $filas */
    private function sincronizarRevistasLsd(int $empleadoId, $filas): void
    {
        if (! is_array($filas)) {
            $filas = [];
        }
        $idsConservar = [];
        $nro = 1;
        foreach ($filas as $fila) {
            if ($nro > 3) {
                break;
            }
            $sit = preg_replace('/\D+/', '', (string) ($fila['situacion'] ?? '')) ?? '';
            if ($sit === '') {
                continue;
            }
            $periodo = (int) ($fila['periodo'] ?? 0);
            $payload = [
                'empleado_id' => $empleadoId,
                'periodo' => $periodo >= 200001 ? $periodo : null,
                'nro' => $nro++,
                'situacion' => str_pad(substr($sit, -2), 2, '0', STR_PAD_LEFT),
                'dia_inicio' => max(1, min(31, (int) ($fila['dia_inicio'] ?? 1))),
            ];
            $id = (int) ($fila['id'] ?? 0);
            if ($id > 0) {
                $ex = Lsd_Empleado_Revista_Sueldos::query()
                    ->where('empleado_id', $empleadoId)
                    ->where('id', $id)
                    ->first();
                if ($ex) {
                    $ex->update($payload);
                    $idsConservar[] = (int) $ex->id;

                    continue;
                }
            }
            $idsConservar[] = (int) Lsd_Empleado_Revista_Sueldos::create($payload)->id;
        }
        $borrar = Lsd_Empleado_Revista_Sueldos::query()->where('empleado_id', $empleadoId);
        if ($idsConservar !== []) {
            $borrar->whereNotIn('id', $idsConservar);
        }
        EloquentAuditDeleteSupport::each($borrar);
    }

    /** @return list<string> */
    private function extraerLeyendas(array &$data): array
    {
        $raw = $data['leyendas'] ?? '';
        unset($data['leyendas']);

        if (is_array($raw)) {
            $lineas = $raw;
        } else {
            $lineas = preg_split("/\r\n|\n|\r/", (string) $raw) ?: [];
        }

        $out = [];
        foreach ($lineas as $texto) {
            $texto = (string) $texto;
            if ($texto === '') {
                continue;
            }
            // Anita empley: 80 chars por línea; partir renglones largos sin perder texto
            while (mb_strlen($texto) > 80) {
                $out[] = mb_substr($texto, 0, 80);
                $texto = mb_substr($texto, 80);
            }
            if ($texto !== '') {
                $out[] = $texto;
            }
        }

        return $out;
    }

    /**
     * Vincula los textos de provincia/localidad de empleados ya cargados con los maestros reales.
     * Idempotente: sólo toca filas con provincia_id, localidad_id o pais_id en null. Bypass Eloquent/auditoría.
     *
     * @return array<string, mixed>
     */
    public function vincularDomicilios(bool $ejecutar = true): array
    {
        $vinc = new EmpleadoDomicilioVinculador();
        $creadas = $vinc->asegurarLocalidadesFaltantes($ejecutar);
        $paisArgentinaId = (int) (DB::table('pais')->where('nombre', 'Argentina')->value('id') ?: 1);

        $stats = [
            'procesados' => 0,
            'a_actualizar' => 0,
            'provincia_vinculada' => 0,
            'provincia_corregida' => 0,
            'localidad_vinculada' => 0,
            'pais_vinculado' => 0,
            'cp_completado' => 0,
            'localidades_creadas' => $creadas['creadas'] ?? 0,
            'localidades_ya_existian' => $creadas['existentes'] ?? 0,
            'ejecutado' => $ejecutar,
        ];
        $sinProv = [];
        $sinLoc = [];

        $this->model->newQuery()
            ->where(function ($q) {
                $q->whereNull('provincia_id')->orWhereNull('localidad_id')->orWhereNull('pais_id');
            })
            ->where(function ($q) {
                $q->where(fn ($qq) => $qq->whereNotNull('provincia')->where('provincia', '!=', ''))
                    ->orWhere(fn ($qq) => $qq->whereNotNull('localidad')->where('localidad', '!=', ''));
            })
            ->select('id', 'provincia', 'localidad', 'provincia_id', 'localidad_id', 'pais_id', 'codigo_postal')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($vinc, $paisArgentinaId, $ejecutar, &$stats, &$sinProv, &$sinLoc) {
                foreach ($rows as $e) {
                    $stats['procesados']++;
                    $update = [];
                    $provId = $e->provincia_id ? (int) $e->provincia_id : null;

                    if (! $provId && trim((string) $e->provincia) !== '') {
                        $m = $vinc->matchProvincia($e->provincia);
                        if ($m) {
                            $provId = $m;
                            $update['provincia_id'] = $m;
                            $stats['provincia_vinculada']++;
                        } else {
                            $k = mb_strtoupper(trim((string) $e->provincia));
                            $sinProv[$k] = ($sinProv[$k] ?? 0) + 1;
                        }
                    }

                    if (! $e->localidad_id && trim((string) $e->localidad) !== '') {
                        $r = $vinc->matchLocalidad($e->localidad, $provId);
                        if ($r['localidad_id']) {
                            $update['localidad_id'] = $r['localidad_id'];
                            $stats['localidad_vinculada']++;

                            if ($r['provincia_id'] && (! $provId || (! empty($r['forzar_provincia']) && (int) $r['provincia_id'] !== $provId))) {
                                $stats[$provId ? 'provincia_corregida' : 'provincia_vinculada']++;
                                $update['provincia_id'] = (int) $r['provincia_id'];
                                $provId = (int) $r['provincia_id'];
                            }

                            if (trim((string) $e->codigo_postal) === '' && $r['cp']) {
                                $update['codigo_postal'] = $r['cp'];
                                $stats['cp_completado']++;
                            }
                        } elseif (! empty($r['forzar_provincia']) && $r['provincia_id']) {
                            if (! $provId || (int) $r['provincia_id'] !== $provId) {
                                $stats[$provId ? 'provincia_corregida' : 'provincia_vinculada']++;
                                $update['provincia_id'] = (int) $r['provincia_id'];
                                $provId = (int) $r['provincia_id'];
                            }
                            $k = mb_strtoupper(trim((string) $e->localidad));
                            $sinLoc[$k] = ($sinLoc[$k] ?? 0) + 1;
                        } else {
                            $k = mb_strtoupper(trim((string) $e->localidad));
                            $sinLoc[$k] = ($sinLoc[$k] ?? 0) + 1;
                        }
                    }

                    $quedaraProv = isset($update['provincia_id']) ? (int) $update['provincia_id'] : $provId;
                    $quedaraLoc = isset($update['localidad_id']) ? (int) $update['localidad_id'] : ($e->localidad_id ? (int) $e->localidad_id : null);
                    if (! $e->pais_id && ($quedaraProv || $quedaraLoc)) {
                        $update['pais_id'] = $paisArgentinaId;
                        $stats['pais_vinculado']++;
                    }

                    if ($update !== []) {
                        $stats['a_actualizar']++;
                        if ($ejecutar) {
                            DB::table('empleado_sueldos')->where('id', $e->id)->update($update);
                        }
                    }
                }
            });

        arsort($sinProv);
        arsort($sinLoc);
        $stats['sin_provincia_textos'] = count($sinProv);
        $stats['sin_localidad_textos'] = count($sinLoc);
        $stats['muestra_sin_provincia'] = array_slice($sinProv, 0, 15, true);
        $stats['muestra_sin_localidad'] = array_slice($sinLoc, 0, 15, true);

        return $stats;
    }

    private function soloFillable(array $data): array
    {
        $fillable = array_flip($this->model->getFillable());

        return array_intersect_key($data, $fillable);
    }

    /**
     * Con categoría origen T la remuneración B1–B3 vive en la categoría:
     * no se graba desde el ABM del legajo (evita pisar con el readonly del form).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function omitirRemuneracionSiCategoriaTabla(array $data, ?Empleado_Sueldos $existente): array
    {
        $categoriaId = (int) ($data['categoria_id'] ?? $existente?->categoria_id ?? 0);
        if ($categoriaId <= 0) {
            return $data;
        }

        $origen = Categoria_Sueldos::query()->where('id', $categoriaId)->value('origen_bases');
        if (! CategoriaOrigenBases::usaTablaCategoria($origen)) {
            return $data;
        }

        unset($data['sueldo_basico'], $data['jornal_dia'], $data['jornal_hora']);

        return $data;
    }

    /**
     * Domicilio vinculado (como proveedores): la descripción de la consulta se guarda
     * en la columna de texto denormalizada (provincia / localidad).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mapearDomicilioDescripcion(array $data): array
    {
        if (array_key_exists('desc_provincia', $data) && trim((string) $data['desc_provincia']) !== '') {
            $data['provincia'] = mb_substr(trim((string) $data['desc_provincia']), 0, 40);
        }
        if (array_key_exists('desc_localidad', $data) && trim((string) $data['desc_localidad']) !== '') {
            $data['localidad'] = mb_substr(trim((string) $data['desc_localidad']), 0, 60);
        }

        return $data;
    }

    /** @param  list<UploadedFile|mixed>  $archivos */
    private function guardarArchivosNuevos(Empleado_Sueldos $emp, array $archivos): void
    {
        foreach ($archivos as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $nombre = $file->getClientOriginalName();
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $nombre) ?: 'archivo';
            $destino = 'archivos/empleados/'.$emp->id;
            $file->storeAs('public/'.$destino, $safe);
            Empleado_Archivo_Sueldos::create([
                'empleado_id' => $emp->id,
                'nombrearchivo' => $safe,
            ]);
        }
    }

    /** @param  list<string>  $conservar */
    private function sincronizarArchivosConservados(Empleado_Sueldos $emp, array $conservar): void
    {
        $conservar = array_map('strval', $conservar);
        $actuales = Empleado_Archivo_Sueldos::query()->where('empleado_id', $emp->id)->get();
        foreach ($actuales as $arch) {
            if (! in_array($arch->nombrearchivo, $conservar, true)) {
                Storage::delete('public/archivos/empleados/'.$emp->id.'/'.$arch->nombrearchivo);
                $arch->delete();
            }
        }
    }

    private function guardarFoto(Empleado_Sueldos $emp, UploadedFile $file): void
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $ext = 'jpg';
        }
        $nombre = 'foto.'.$ext;
        $file->storeAs('public/archivos/empleados/'.$emp->id, $nombre);
        $emp->update(['foto' => $nombre]);
    }

    /**
     * Columnas reales de la tabla Anita sueldos.empleado (verificadas contra el bridge).
     * El orden importa: el bridge legacy mapea el CSV por posición de esta lista.
     * El Bierzo (syscolumns): no tiene emp_pais_nac.
     */
    private const CAMPOS_ANITA_EMPLEADO = 'emp_empresa, emp_legajo, emp_nombre, emp_domicilio, emp_localidad, '
        .'emp_nacionalidad, emp_documento, emp_fec_nac, emp_fec_ing, emp_fec_egr, emp_categoria, emp_sueldo, '
        .'emp_codigo_o_soc, emp_gremio, emp_men_quin, emp_antig_ant, emp_sexo, emp_est_civil, emp_flag_estado, '
        .'emp_cta_bancaria, emp_centro_costos, emp_afil_jubil, emp_jornal_dia, emp_jornal_hora, emp_base4, '
        .'emp_base5, emp_base6, emp_base7, emp_base8, emp_base9, emp_base10, emp_base11, emp_cod_agrup, '
        .'emp_telefono, emp_contratado, emp_mo_dir_ind, emp_cod_postal, emp_codigo_afjp, emp_codigo_art, '
        .'emp_situacion, emp_condicion, emp_modalidad, emp_provincia, emp_siniestrado, emp_marca_red, '
        .'emp_tipo_empresa, emp_regimen, emp_lugartrabajo, emp_cbu, emp_motivoegr, emp_entre_calles, '
        .'emp_cod_banco, emp_pais_nac, emp_grp1, emp_grp2, emp_grp3,'
        .'emp_actividad, emp_zonageo';

    private const CAMPOS_ANITA_EMPLEADO_EL_BIERZO = 'emp_empresa, emp_legajo, emp_nombre, emp_domicilio, emp_localidad, '
        .'emp_nacionalidad, emp_documento, emp_fec_nac, emp_fec_ing, emp_fec_egr, emp_categoria, emp_sueldo, '
        .'emp_codigo_o_soc, emp_gremio, emp_men_quin, emp_antig_ant, emp_sexo, emp_est_civil, emp_flag_estado, '
        .'emp_cta_bancaria, emp_centro_costos, emp_afil_jubil, emp_jornal_dia, emp_jornal_hora, emp_base4, '
        .'emp_base5, emp_base6, emp_base7, emp_base8, emp_base9, emp_base10, emp_base11, emp_cod_agrup, '
        .'emp_telefono, emp_contratado, emp_mo_dir_ind, emp_cod_postal, emp_codigo_afjp, emp_codigo_art, '
        .'emp_situacion, emp_condicion, emp_modalidad, emp_provincia, emp_siniestrado, emp_marca_red, '
        .'emp_tipo_empresa, emp_regimen, emp_lugartrabajo, emp_cbu, emp_motivoegr, emp_entre_calles, '
        .'emp_cod_banco, emp_grp1, emp_grp2, emp_grp3,'
        .'emp_actividad, emp_zonageo';

    /** Interforming (syscolumns): sin emp_entre_calles, emp_cod_banco ni emp_pais_nac. */
    private const CAMPOS_ANITA_EMPLEADO_INTERFORMING = 'emp_empresa, emp_legajo, emp_nombre, emp_domicilio, emp_localidad, '
        .'emp_nacionalidad, emp_documento, emp_fec_nac, emp_fec_ing, emp_fec_egr, emp_categoria, emp_sueldo, '
        .'emp_codigo_o_soc, emp_gremio, emp_men_quin, emp_antig_ant, emp_sexo, emp_est_civil, emp_flag_estado, '
        .'emp_cta_bancaria, emp_centro_costos, emp_afil_jubil, emp_jornal_dia, emp_jornal_hora, emp_base4, '
        .'emp_base5, emp_base6, emp_base7, emp_base8, emp_base9, emp_base10, emp_base11, emp_cod_agrup, '
        .'emp_telefono, emp_contratado, emp_mo_dir_ind, emp_cod_postal, emp_codigo_afjp, emp_codigo_art, '
        .'emp_situacion, emp_condicion, emp_modalidad, emp_provincia, emp_siniestrado, emp_marca_red, '
        .'emp_tipo_empresa, emp_regimen, emp_lugartrabajo, emp_cbu, emp_motivoegr, '
        .'emp_grp1, emp_grp2, emp_grp3,'
        .'emp_actividad, emp_zonageo';

    private function camposAnitaEmpleado(): string
    {
        return match (true) {
            EntornoEmpresaSupport::esElBierzo() => self::CAMPOS_ANITA_EMPLEADO_EL_BIERZO,
            EntornoEmpresaSupport::esInterforming() => self::CAMPOS_ANITA_EMPLEADO_INTERFORMING,
            default => self::CAMPOS_ANITA_EMPLEADO,
        };
    }

    /** Documentos mal cargados en el ERP que se corrigen al valor de conf (empresa:legajo => documento). */
    private const DOCUMENTO_CORREGIR = ['1:26583465' => '26583465'];

    /**
     * Legajos confidenciales: completa en el ERP los campos VACÍOS desde conf (/usr2/conf).
     * Nunca pisa un valor que ya tiene el ERP. No toca CBU, banco, estado de ingreso ni bases de categoría.
     * El documento solo se corrige en DOCUMENTO_CORREGIR o cuando es "DU NNN" con el mismo DNI de conf.
     *
     * @param  list<array<string,mixed>>  $filasConf  filas de conf empleado (emp_empresa, emp_legajo, emp_documento y campos de completar)
     * @return array{updates: array<int, array<string,mixed>>, resumen: array<string,mixed>, hash: string}
     */
    public function planCompletarConfidencialDesdeConf(array $filasConf): array
    {
        $empresaPorCodigo = $this->mapaCodigoId('empresa');
        $maps = [
            'motivoegreso_id' => $this->mapaCodigoId('motivoegreso_sueldos'),
            'agrupamiento_id' => $this->mapaCodigoId('agrupamiento_sueldos'),
            'lugartrabajo_id' => $this->mapaCodigoId('lugartrabajo_sueldos'),
            'centrocosto_id' => $this->mapaCodigoId('centrocosto'),
            'obrasocial_id' => $this->mapaCodigoId('obrasocial_sueldos'),
            'sindicato_id' => $this->mapaCodigoId('sindicato_sueldos'),
            'art_id' => $this->mapaCodigoId('art_sueldos'),
            'pais_nacimiento_id' => $this->mapaCodigoId('pais'),
        ];
        $categoriaPorCodigo = $this->mapaCategoria();

        $legajos = [];
        foreach ($filasConf as $f) {
            $legajos[(int) ($f['emp_legajo'] ?? 0)] = true;
        }
        $erp = [];
        foreach (Empleado_Sueldos::query()->whereIn('legajo', array_keys($legajos))->get() as $e) {
            $erp[(int) $e->empresa_id.':'.(int) $e->legajo] = $e;
        }

        // campo => [mapeo desde fila conf, columna conf de origen]
        $campos = [
            'domicilio' => [fn ($f) => $this->txt($f['emp_domicilio'] ?? null, 80), 'emp_domicilio'],
            'entre_calles' => [fn ($f) => $this->txt($f['emp_entre_calles'] ?? null, 80), 'emp_entre_calles'],
            'localidad' => [fn ($f) => $this->txt($f['emp_localidad'] ?? null, 60), 'emp_localidad'],
            'codigo_postal' => [fn ($f) => $this->txt($f['emp_cod_postal'] ?? null, 12), 'emp_cod_postal'],
            'provincia' => [fn ($f) => $this->txt($f['emp_provincia'] ?? null, 40), 'emp_provincia'],
            'telefono' => [fn ($f) => $this->txt($f['emp_telefono'] ?? null, 40), 'emp_telefono'],
            'nacionalidad' => [fn ($f) => $this->txt($f['emp_nacionalidad'] ?? null, 40), 'emp_nacionalidad'],
            'pais_nacimiento_id' => [fn ($f) => $this->fk($maps['pais_nacimiento_id'], $f['emp_pais_nac'] ?? null), 'emp_pais_nac'],
            'fecha_nacimiento' => [fn ($f) => VacacionFechaAnita::erpDesdeAnita($f['emp_fec_nac'] ?? 0), 'emp_fec_nac'],
            'cuil' => [fn ($f) => $this->txt($f['emp_afil_jubil'] ?? null, 15), 'emp_afil_jubil'],
            'sexo' => [fn ($f) => $this->sexo($f['emp_sexo'] ?? null), 'emp_sexo'],
            'estado_civil' => [fn ($f) => $this->intNull($f['emp_est_civil'] ?? null), 'emp_est_civil'],
            'categoria_id' => [function ($f) use ($categoriaPorCodigo) {
                $c = $this->normCodigo($f['emp_categoria'] ?? null);

                return $c !== null ? ($categoriaPorCodigo[$c]['id'] ?? null) : null;
            }, 'emp_categoria'],
            'agrupamiento_id' => [fn ($f) => $this->fk($maps['agrupamiento_id'], $f['emp_cod_agrup'] ?? null), 'emp_cod_agrup'],
            'lugartrabajo_id' => [fn ($f) => $this->fk($maps['lugartrabajo_id'], $f['emp_lugartrabajo'] ?? null), 'emp_lugartrabajo'],
            'centrocosto_id' => [fn ($f) => $this->fk($maps['centrocosto_id'], $f['emp_centro_costos'] ?? null), 'emp_centro_costos'],
            'obrasocial_id' => [fn ($f) => $this->fk($maps['obrasocial_id'], $f['emp_codigo_o_soc'] ?? null), 'emp_codigo_o_soc'],
            'sindicato_id' => [fn ($f) => $this->fk($maps['sindicato_id'], $f['emp_gremio'] ?? null), 'emp_gremio'],
            'art_id' => [fn ($f) => $this->fk($maps['art_id'], $f['emp_codigo_art'] ?? null), 'emp_codigo_art'],
            'motivoegreso_id' => [fn ($f) => $this->fk($maps['motivoegreso_id'], $f['emp_motivoegr'] ?? null), 'emp_motivoegr'],
            'fecha_egreso' => [fn ($f) => VacacionFechaAnita::erpDesdeAnita($f['emp_fec_egr'] ?? 0), 'emp_fec_egr'],
            'grupo_concepto_1_codigo' => [fn ($f) => $this->intNull($f['emp_grp1'] ?? null), 'emp_grp1'],
            'grupo_concepto_2_codigo' => [fn ($f) => $this->intNull($f['emp_grp2'] ?? null), 'emp_grp2'],
            'grupo_concepto_3_codigo' => [fn ($f) => $this->intNull($f['emp_grp3'] ?? null), 'emp_grp3'],
            'sueldo_basico' => [fn ($f) => $this->numPositivo($f['emp_sueldo'] ?? null), 'emp_sueldo'],
            'jornal_dia' => [fn ($f) => $this->numPositivo($f['emp_jornal_dia'] ?? null), 'emp_jornal_dia'],
            'jornal_hora' => [fn ($f) => $this->numPositivo($f['emp_jornal_hora'] ?? null), 'emp_jornal_hora'],
            'codigo_liquidacion' => [fn ($f) => $this->txt($f['emp_men_quin'] ?? null, 20), 'emp_men_quin'],
            'antiguedad_anterior' => [fn ($f) => $this->txt($f['emp_antig_ant'] ?? null, 12), 'emp_antig_ant'],
            'mano_obra' => [fn ($f) => $this->char1($f['emp_mo_dir_ind'] ?? null), 'emp_mo_dir_ind'],
            'personal_contratado' => [fn ($f) => $this->char1($f['emp_contratado'] ?? null), 'emp_contratado'],
            'codigo_afjp' => [fn ($f) => $this->txt($f['emp_codigo_afjp'] ?? null, 20), 'emp_codigo_afjp'],
            'situacion_sijp' => [fn ($f) => $this->txt($f['emp_situacion'] ?? null, 4), 'emp_situacion'],
            'condicion_sijp' => [fn ($f) => $this->txt($f['emp_condicion'] ?? null, 4), 'emp_condicion'],
            'modalidad_sijp' => [fn ($f) => $this->txt($f['emp_modalidad'] ?? null, 6), 'emp_modalidad'],
            'siniestrado_sijp' => [fn ($f) => $this->txt($f['emp_siniestrado'] ?? null, 4), 'emp_siniestrado'],
            'marca_reduccion_sijp' => [fn ($f) => $this->char1($f['emp_marca_red'] ?? null), 'emp_marca_red'],
            'tipo_empresa_sijp' => [fn ($f) => $this->char1($f['emp_tipo_empresa'] ?? null), 'emp_tipo_empresa'],
            'regimen_sijp' => [fn ($f) => $this->char1($f['emp_regimen'] ?? null), 'emp_regimen'],
        ];

        $updates = [];
        $resumen = [
            'filas_conf' => count($filasConf),
            'sin_fila_erp' => 0,
            'legajos_con_cambios' => 0,
            'completados' => [],
            'sin_mapeo' => [],
            'documento_corregido' => [],
        ];

        foreach ($filasConf as $f) {
            $codEmp = $this->normCodigo($f['emp_empresa'] ?? null);
            $empresaId = $codEmp !== null ? ($empresaPorCodigo[$codEmp] ?? null) : null;
            $legajo = (int) ($f['emp_legajo'] ?? 0);
            $fila = $empresaId !== null ? ($erp[$empresaId.':'.$legajo] ?? null) : null;
            if ($fila === null) {
                $resumen['sin_fila_erp']++;

                continue;
            }

            $key = $codEmp.':'.$legajo;
            $patch = [];

            $docConf = $this->txt($f['emp_documento'] ?? null, 30);
            $docErp = trim((string) $fila->documento);
            if ($docConf !== null && $docErp !== $docConf) {
                $corregirExplicito = (self::DOCUMENTO_CORREGIR[$key] ?? null) === $docConf;
                $esDuConMismoDni = preg_match('/^DU\s*(\d+)$/', $docErp, $m) === 1 && $m[1] === $docConf;
                if ($corregirExplicito || $esDuConMismoDni) {
                    $patch['documento'] = $docConf;
                    $resumen['documento_corregido'][] = $key.' '.$docErp.' => '.$docConf;
                }
            }

            foreach ($campos as $campo => [$mapear, $rawKey]) {
                if (! $this->vacioParaCompletar($fila->{$campo} ?? null)) {
                    continue;
                }
                $nuevo = $mapear($f);
                if ($nuevo === null || $nuevo === '') {
                    if (! $this->vacioParaCompletar($f[$rawKey] ?? null)) {
                        $resumen['sin_mapeo'][$campo] = ($resumen['sin_mapeo'][$campo] ?? 0) + 1;
                    }

                    continue;
                }
                $patch[$campo] = $nuevo;
                $resumen['completados'][$campo] = ($resumen['completados'][$campo] ?? 0) + 1;
            }

            if ($patch !== []) {
                $updates[(int) $fila->id] = $patch;
                $resumen['legajos_con_cambios']++;
            }
        }

        ksort($updates);

        return [
            'updates' => $updates,
            'resumen' => $resumen,
            'hash' => hash('sha256', json_encode($updates)),
        ];
    }

    /**
     * Aplica el plan de completar confidencial. Eloquent (con auditoría), en transacción.
     *
     * @param  array<int, array<string,mixed>>  $updates
     */
    public function aplicarCompletarConfidencialDesdeConf(array $updates): int
    {
        return DB::transaction(function () use ($updates) {
            $n = 0;
            foreach ($updates as $id => $patch) {
                Empleado_Sueldos::query()->findOrFail((int) $id)->forceFill($patch)->save();
                $n++;
            }

            return $n;
        });
    }

    private function vacioParaCompletar($v): bool
    {
        if ($v === null) {
            return true;
        }
        if (is_numeric($v)) {
            return (float) $v == 0.0;
        }

        return trim((string) $v) === '';
    }

    private function numPositivo($v): ?float
    {
        $n = $this->num($v);

        return $n !== null && $n > 0 ? round($n, 4) : null;
    }

    /**
     * Sync desde Anita (sueldos.empleado + emping + empley).
     * Inserta legajos faltantes por (empresa, legajo) y re-sincroniza egreso/estado,
     * remuneración del legajo (sueldo / jornal día / jornal hora),
     * datos organizativos (centro de costo, categoría, lugar de trabajo, etc.)
     * y el CBU (con cuenta y banco) en los ya existentes. No genera auditoría ni observers.
     *
     * @return array{en_anita:int, importados:int, ya_existia:int, actualizados_egreso:int, actualizados_datos:int, actualizados_sueldo:int, actualizados_banco:int, actualizados_vacacion:int, actualizados_cuenta:int, sin_empresa:int, omitidos:int, historia:int, leyendas:int, bases:int, errores:list<string>}
     */
    public function sincronizarConAnita(): array
    {
        ini_set('max_execution_time', '1800');
        ini_set('memory_limit', '1024M');

        $res = [
            'en_anita' => 0, 'importados' => 0, 'ya_existia' => 0, 'actualizados_egreso' => 0,
            'actualizados_datos' => 0, 'actualizados_sueldo' => 0, 'actualizados_banco' => 0, 'actualizados_vacacion' => 0, 'actualizados_cuenta' => 0,
            'sin_empresa' => 0,
            'omitidos' => 0, 'historia' => 0, 'leyendas' => 0, 'bases' => 0, 'errores' => [],
        ];

        $empresaPorCodigo = $this->mapaCodigoId('empresa');
        if ($empresaPorCodigo === []) {
            $res['errores'][] = 'No hay empresas cargadas en el ERP.';

            return $res;
        }

        $categoriaPorCodigo = $this->mapaCategoria();
        $nombrebasePorCodigo = $this->mapaCodigoId('nombrebase_sueldos');
        $maps = [
            'obrasocial_id' => $this->mapaCodigoId('obrasocial_sueldos'),
            'sindicato_id' => $this->mapaCodigoId('sindicato_sueldos'),
            'agrupamiento_id' => $this->mapaCodigoId('agrupamiento_sueldos'),
            'lugartrabajo_id' => $this->mapaCodigoId('lugartrabajo_sueldos'),
            'centrocosto_id' => $this->mapaCodigoId('centrocosto'),
            'art_id' => $this->mapaCodigoId('art_sueldos'),
            'motivoegreso_id' => $this->mapaCodigoId('motivoegreso_sueldos'),
            'pais_nacimiento_id' => $this->mapaCodigoId('pais'),
        ];

        $api = new ApiAnita();
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list', 'sistema' => 'sueldos', 'tabla' => 'empleado',
            'campos' => $this->camposAnitaEmpleado(), 'orderBy' => 'emp_empresa, emp_legajo',
        ]));
        if (! empty($parsed['error_lectura'])) {
            $res['errores'][] = 'Lectura empleado: '.$parsed['error_lectura'];

            return $res;
        }

        $existentes = []; // key => estado actual comparable
        foreach (DB::table('empleado_sueldos')->select(
            'id', 'empresa_id', 'legajo', 'estado', 'fecha_egreso', 'motivoegreso_id',
            'centrocosto_id', 'categoria_id', 'agrupamiento_id', 'lugartrabajo_id',
            'obrasocial_id', 'sindicato_id', 'art_id', 'cbu', 'cuenta_bancaria', 'banco_codigo',
            'sueldo_basico', 'jornal_dia', 'jornal_hora'
        )->get() as $e) {
            $existentes[$e->empresa_id.':'.$e->legajo] = [
                'id' => (int) $e->id,
                'estado' => (string) $e->estado,
                'fecha_egreso' => $e->fecha_egreso ? substr((string) $e->fecha_egreso, 0, 10) : null,
                'motivoegreso_id' => $e->motivoegreso_id !== null ? (int) $e->motivoegreso_id : null,
                'centrocosto_id' => $e->centrocosto_id !== null ? (int) $e->centrocosto_id : null,
                'categoria_id' => $e->categoria_id !== null ? (int) $e->categoria_id : null,
                'agrupamiento_id' => $e->agrupamiento_id !== null ? (int) $e->agrupamiento_id : null,
                'lugartrabajo_id' => $e->lugartrabajo_id !== null ? (int) $e->lugartrabajo_id : null,
                'obrasocial_id' => $e->obrasocial_id !== null ? (int) $e->obrasocial_id : null,
                'sindicato_id' => $e->sindicato_id !== null ? (int) $e->sindicato_id : null,
                'art_id' => $e->art_id !== null ? (int) $e->art_id : null,
                'cbu' => $this->txt($e->cbu ?? null, 30),
                'cuenta_bancaria' => $this->txt($e->cuenta_bancaria ?? null, 30),
                'banco_codigo' => $this->intNull($e->banco_codigo ?? null),
                'sueldo_basico' => round((float) ($e->sueldo_basico ?? 0), 4),
                'jornal_dia' => round((float) ($e->jornal_dia ?? 0), 4),
                'jornal_hora' => round((float) ($e->jornal_hora ?? 0), 4),
            ];
        }

        $now = now();
        $insertRows = [];
        $empleadoUpdates = []; // id => patch
        $meta = [];   // key => ['origen'=>?, 'bases'=>[cod=>valor], 'feing'=>?]
        $seen = [];

        foreach ($parsed['filas'] as $f) {
            $res['en_anita']++;
            $codEmp = $this->normCodigo($f->emp_empresa ?? null);
            $empresaId = $codEmp !== null ? ($empresaPorCodigo[$codEmp] ?? null) : null;
            if ($empresaId === null) {
                $res['sin_empresa']++;
                continue;
            }
            $legajo = (int) ($f->emp_legajo ?? 0);
            if ($legajo <= 0) {
                $res['omitidos']++;
                continue;
            }
            $key = $empresaId.':'.$legajo;
            $feing = VacacionFechaAnita::erpDesdeAnita($f->emp_fec_ing ?? 0);
            $feegr = VacacionFechaAnita::erpDesdeAnita($f->emp_fec_egr ?? 0);
            // Flag B = definitiva. Fecha egreso con flag vacío/activo = provisoria (estado A + fecha).
            $estado = EmpleadoEstados::desdeFlagAnita($f->emp_flag_estado ?? null);
            $motivoId = $this->fk($maps['motivoegreso_id'], $f->emp_motivoegr ?? null);
            $catCod = $this->normCodigo($f->emp_categoria ?? null);
            $categoria = $catCod !== null ? ($categoriaPorCodigo[$catCod] ?? null) : null;
            $categoriaId = $categoria['id'] ?? null;
            $centrocostoId = $this->fk($maps['centrocosto_id'], $f->emp_centro_costos ?? null);
            $agrupamientoId = $this->fk($maps['agrupamiento_id'], $f->emp_cod_agrup ?? null);
            $lugartrabajoId = $this->fk($maps['lugartrabajo_id'], $f->emp_lugartrabajo ?? null);
            $obrasocialId = $this->fk($maps['obrasocial_id'], $f->emp_codigo_o_soc ?? null);
            $sindicatoId = $this->fk($maps['sindicato_id'], $f->emp_gremio ?? null);
            $artId = $this->fk($maps['art_id'], $f->emp_codigo_art ?? null);
            $cbuAnita = $this->txt($f->emp_cbu ?? null, 30);
            $cuentaAnita = $this->txt($f->emp_cta_bancaria ?? null, 30);
            $bancoAnita = $this->intNull($f->emp_cod_banco ?? null);

            // Las bases 4..11 pueden ser excepciones individuales aun cuando la
            // categoría use tabla (origen T). Conservar metadata también para
            // empleados preexistentes permite completar bases faltantes al re-sync.
            $meta[$key] = [
                'origen' => $categoria['origen'] ?? null,
                'feing' => $feing,
                'bases' => [
                    4 => $this->num($f->emp_base4 ?? null),
                    5 => $this->num($f->emp_base5 ?? null),
                    6 => $this->num($f->emp_base6 ?? null),
                    7 => $this->num($f->emp_base7 ?? null),
                    8 => $this->num($f->emp_base8 ?? null),
                    9 => $this->num($f->emp_base9 ?? null),
                    10 => $this->num($f->emp_base10 ?? null),
                    11 => $this->num($f->emp_base11 ?? null),
                ],
            ];

            $sueldoAnita = round((float) ($this->num($f->emp_sueldo ?? null) ?? 0), 4);
            $jornalDiaAnita = round((float) ($this->num($f->emp_jornal_dia ?? null) ?? 0), 4);
            $jornalHoraAnita = round((float) ($this->num($f->emp_jornal_hora ?? null) ?? 0), 4);

            if (isset($existentes[$key])) {
                $res['ya_existia']++;
                // Re-sync: egreso/estado + remuneración legajo + datos organizativos (Anita es fuente).
                $cur = $existentes[$key];
                $feegrStr = $feegr ? substr((string) $feegr, 0, 10) : null;
                $patch = [];
                $tocaEgreso = false;
                $tocaDatos = false;
                $tocaSueldo = false;
                $tocaBanco = false;
                if ($cur['estado'] !== $estado) {
                    $patch['estado'] = $estado;
                    $tocaEgreso = true;
                }
                if ($cur['fecha_egreso'] !== $feegrStr) {
                    $patch['fecha_egreso'] = $feegrStr;
                    $tocaEgreso = true;
                }
                if ($cur['motivoegreso_id'] !== $motivoId) {
                    $patch['motivoegreso_id'] = $motivoId;
                    $tocaEgreso = true;
                }
                if ($cur['centrocosto_id'] !== $centrocostoId) {
                    $patch['centrocosto_id'] = $centrocostoId;
                    $tocaDatos = true;
                }
                if ($cur['categoria_id'] !== $categoriaId) {
                    $patch['categoria_id'] = $categoriaId;
                    $tocaDatos = true;
                }
                if ($cur['agrupamiento_id'] !== $agrupamientoId) {
                    $patch['agrupamiento_id'] = $agrupamientoId;
                    $tocaDatos = true;
                }
                if ($cur['lugartrabajo_id'] !== $lugartrabajoId) {
                    $patch['lugartrabajo_id'] = $lugartrabajoId;
                    $tocaDatos = true;
                }
                if ($cur['obrasocial_id'] !== $obrasocialId) {
                    $patch['obrasocial_id'] = $obrasocialId;
                    $tocaDatos = true;
                }
                if ($cur['sindicato_id'] !== $sindicatoId) {
                    $patch['sindicato_id'] = $sindicatoId;
                    $tocaDatos = true;
                }
                if ($cur['art_id'] !== $artId) {
                    $patch['art_id'] = $artId;
                    $tocaDatos = true;
                }
                if (abs($cur['sueldo_basico'] - $sueldoAnita) > 0.00005) {
                    $patch['sueldo_basico'] = $sueldoAnita;
                    $tocaSueldo = true;
                }
                if (abs($cur['jornal_dia'] - $jornalDiaAnita) > 0.00005) {
                    $patch['jornal_dia'] = $jornalDiaAnita;
                    $tocaSueldo = true;
                }
                if (abs($cur['jornal_hora'] - $jornalHoraAnita) > 0.00005) {
                    $patch['jornal_hora'] = $jornalHoraAnita;
                    $tocaSueldo = true;
                }
                // CBU vacío en Anita no pisa uno cargado en el ERP.
                if ($cbuAnita !== null && (
                    $cur['cbu'] !== $cbuAnita
                    || $cur['cuenta_bancaria'] !== $cuentaAnita
                    || $cur['banco_codigo'] !== $bancoAnita
                )) {
                    $patch['cbu'] = $cbuAnita;
                    $patch['cuenta_bancaria'] = $cuentaAnita;
                    $patch['banco_codigo'] = $bancoAnita;
                    $tocaBanco = true;
                }
                if ($patch !== []) {
                    $patch['updated_at'] = $now;
                    $empleadoUpdates[$cur['id']] = $patch;
                    if ($tocaEgreso) {
                        $res['actualizados_egreso']++;
                    }
                    if ($tocaDatos) {
                        $res['actualizados_datos']++;
                    }
                    if ($tocaSueldo) {
                        $res['actualizados_sueldo']++;
                    }
                    if ($tocaBanco) {
                        $res['actualizados_banco']++;
                    }
                    $existentes[$key] = array_merge($cur, [
                        'estado' => $patch['estado'] ?? $cur['estado'],
                        'fecha_egreso' => array_key_exists('fecha_egreso', $patch) ? $feegrStr : $cur['fecha_egreso'],
                        'motivoegreso_id' => array_key_exists('motivoegreso_id', $patch) ? $motivoId : $cur['motivoegreso_id'],
                        'centrocosto_id' => array_key_exists('centrocosto_id', $patch) ? $centrocostoId : $cur['centrocosto_id'],
                        'categoria_id' => array_key_exists('categoria_id', $patch) ? $categoriaId : $cur['categoria_id'],
                        'agrupamiento_id' => array_key_exists('agrupamiento_id', $patch) ? $agrupamientoId : $cur['agrupamiento_id'],
                        'lugartrabajo_id' => array_key_exists('lugartrabajo_id', $patch) ? $lugartrabajoId : $cur['lugartrabajo_id'],
                        'obrasocial_id' => array_key_exists('obrasocial_id', $patch) ? $obrasocialId : $cur['obrasocial_id'],
                        'sindicato_id' => array_key_exists('sindicato_id', $patch) ? $sindicatoId : $cur['sindicato_id'],
                        'art_id' => array_key_exists('art_id', $patch) ? $artId : $cur['art_id'],
                        'sueldo_basico' => array_key_exists('sueldo_basico', $patch) ? $sueldoAnita : $cur['sueldo_basico'],
                        'jornal_dia' => array_key_exists('jornal_dia', $patch) ? $jornalDiaAnita : $cur['jornal_dia'],
                        'jornal_hora' => array_key_exists('jornal_hora', $patch) ? $jornalHoraAnita : $cur['jornal_hora'],
                        'cbu' => array_key_exists('cbu', $patch) ? $cbuAnita : $cur['cbu'],
                        'cuenta_bancaria' => array_key_exists('cuenta_bancaria', $patch) ? $cuentaAnita : $cur['cuenta_bancaria'],
                        'banco_codigo' => array_key_exists('banco_codigo', $patch) ? $bancoAnita : $cur['banco_codigo'],
                    ]);
                }
                continue;
            }
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $insertRows[] = [
                'empresa_id' => $empresaId,
                'legajo' => $legajo,
                'nombre' => $this->txt($f->emp_nombre ?? null, 80) ?? (string) $legajo,
                'domicilio' => $this->txt($f->emp_domicilio ?? null, 80),
                'entre_calles' => $this->txt($f->emp_entre_calles ?? null, 80),
                'localidad' => $this->txt($f->emp_localidad ?? null, 60),
                'codigo_postal' => $this->txt($f->emp_cod_postal ?? null, 12),
                'provincia' => $this->txt($f->emp_provincia ?? null, 40),
                'telefono' => $this->txt($f->emp_telefono ?? null, 40),
                'nacionalidad' => $this->txt($f->emp_nacionalidad ?? null, 40),
                'pais_nacimiento_id' => $this->fk($maps['pais_nacimiento_id'], $f->emp_pais_nac ?? null),
                'documento' => $this->txt($f->emp_documento ?? null, 30),
                'fecha_nacimiento' => VacacionFechaAnita::erpDesdeAnita($f->emp_fec_nac ?? 0),
                'cuil' => $this->txt($f->emp_afil_jubil ?? null, 15),
                'sexo' => $this->sexo($f->emp_sexo ?? null),
                'estado_civil' => $this->intNull($f->emp_est_civil ?? null),
                'estado' => $estado,
                'fecha_ingreso' => $feing,
                'fecha_egreso' => $feegr,
                'motivoegreso_id' => $motivoId,
                'categoria_id' => $categoriaId,
                'agrupamiento_id' => $agrupamientoId,
                'lugartrabajo_id' => $lugartrabajoId,
                'centrocosto_id' => $centrocostoId,
                'obrasocial_id' => $obrasocialId,
                'sindicato_id' => $sindicatoId,
                'art_id' => $artId,
                'grupo_concepto_1_codigo' => $this->intNull($f->emp_grp1 ?? null),
                'grupo_concepto_2_codigo' => $this->intNull($f->emp_grp2 ?? null),
                'grupo_concepto_3_codigo' => $this->intNull($f->emp_grp3 ?? null),
                'sueldo_basico' => $sueldoAnita,
                'jornal_dia' => $jornalDiaAnita,
                'jornal_hora' => $jornalHoraAnita,
                'codigo_liquidacion' => $this->txt($f->emp_men_quin ?? null, 20),
                'antiguedad_anterior' => $this->txt($f->emp_antig_ant ?? null, 12),
                'cbu' => $this->txt($f->emp_cbu ?? null, 30),
                'cuenta_bancaria' => $this->txt($f->emp_cta_bancaria ?? null, 30),
                'banco_codigo' => $this->intNull($f->emp_cod_banco ?? null),
                'mano_obra' => $this->char1($f->emp_mo_dir_ind ?? null),
                'personal_contratado' => $this->char1($f->emp_contratado ?? null),
                'codigo_afjp' => $this->txt($f->emp_codigo_afjp ?? null, 20),
                'situacion_sijp' => $this->txt($f->emp_situacion ?? null, 4),
                'condicion_sijp' => $this->txt($f->emp_condicion ?? null, 4),
                'modalidad_sijp' => $this->txt($f->emp_modalidad ?? null, 6),
                'siniestrado_sijp' => $this->txt($f->emp_siniestrado ?? null, 4),
                'marca_reduccion_sijp' => $this->char1($f->emp_marca_red ?? null),
                'tipo_empresa_sijp' => $this->char1($f->emp_tipo_empresa ?? null),
                'regimen_sijp' => $this->char1($f->emp_regimen ?? null),
                'actividad_sijp' => str_pad((string) max(0, (int) ($f->emp_actividad ?? 0)), 3, '0', STR_PAD_LEFT),
                'localidad_afip' => str_pad((string) max(0, min(99, (int) ($f->emp_zonageo ?? 0))), 2, '0', STR_PAD_LEFT),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($empleadoUpdates as $empId => $patch) {
            DB::table('empleado_sueldos')->where('id', $empId)->update($patch);
        }

        foreach (array_chunk($insertRows, 400) as $chunk) {
            DB::table('empleado_sueldos')->insert($chunk);
        }
        $res['importados'] = count($insertRows);

        // Mapa (empresa_id:legajo) => id de los recién importados (y también preexistentes).
        $idPorKey = [];
        foreach (DB::table('empleado_sueldos')->select('id', 'empresa_id', 'legajo')->get() as $e) {
            $idPorKey[$e->empresa_id.':'.$e->legajo] = (int) $e->id;
        }
        // codigo empresa Anita => empresa_id ERP (para emping/empley que traen el codigo).
        $empresaIdPorCodigo = $empresaPorCodigo;

        $res['bases'] = $this->importarBasesInicial($meta, $idPorKey, $nombrebasePorCodigo, $now);
        // Historia: recién insertados + existentes sin filas en empleado_ingreso_sueldos
        // (cubre re-sync tras un fallo de lectura de emping, p.ej. esquema El Bierzo).
        $keysHistoria = $seen;
        $conIngreso = DB::table('empleado_ingreso_sueldos')->distinct()->pluck('empleado_id')
            ->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        foreach ($idPorKey as $key => $empId) {
            if (! isset($conIngreso[(int) $empId])) {
                $keysHistoria[$key] = true;
            }
        }
        $res['historia'] = $this->importarEmpingInicial(
            $api, $empresaIdPorCodigo, $idPorKey, $maps['motivoegreso_id'], $now, $meta, $keysHistoria
        );
        $res['leyendas'] = $this->importarEmpleyInicial($api, $empresaIdPorCodigo, $idPorKey, $now);
        $vacacion = $this->sincronizarCodigoVacacionDesdeAnita($empresaPorCodigo);
        $res['actualizados_vacacion'] = $vacacion['actualizados'];
        if ($vacacion['errores'] !== []) {
            $res['errores'] = array_merge($res['errores'], $vacacion['errores']);
        }
        $res['actualizados_cuenta'] = $this->sincronizarCuentaEmpresaDesdeAnita($empresaPorCodigo);
        // Textos Anita → IDs de país / provincia / localidad (no pisa IDs ya cargados).
        $res['domicilios'] = $this->vincularDomicilios(true);

        return $res;
    }

    /**
     * Código de tabla de vacaciones del legajo: Anita emp_cantvac → vacacion_sueldos.
     * No viaja en el listado grande de empleado (el bridge mapea ese CSV por posición).
     * Un 0 o un código sin maestro en el ERP no pisa una tabla ya asignada.
     *
     * @param  array<string,int>|null  $empresaPorCodigo
     * @return array{leidos:int, actualizados:int, sin_maestro:int, errores:list<string>}
     */
    public function sincronizarCodigoVacacionDesdeAnita(?array $empresaPorCodigo = null): array
    {
        $res = ['leidos' => 0, 'actualizados' => 0, 'sin_maestro' => 0, 'errores' => []];
        $empresaPorCodigo = $empresaPorCodigo ?? $this->mapaCodigoId('empresa');
        if ($empresaPorCodigo === []) {
            $res['errores'][] = 'No hay empresas cargadas en el ERP.';

            return $res;
        }

        $vacacionPorCodigo = $this->mapaCodigoId('vacacion_sueldos');
        $api = new ApiAnita();
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => 'sueldos',
            'tabla' => 'empleado',
            'campos' => 'emp_empresa, emp_legajo, emp_cantvac',
            'orderBy' => 'emp_empresa, emp_legajo',
        ]));
        if (! empty($parsed['error_lectura'])) {
            $res['errores'][] = 'Lectura código de vacaciones: '.$parsed['error_lectura'];

            return $res;
        }

        $actual = [];
        foreach (DB::table('empleado_sueldos')->select('id', 'empresa_id', 'legajo', 'vacacion_id')->get() as $e) {
            $actual[$e->empresa_id.':'.$e->legajo] = [
                'id' => (int) $e->id,
                'vacacion_id' => $e->vacacion_id !== null ? (int) $e->vacacion_id : null,
            ];
        }

        $porVacacion = [];
        foreach ($parsed['filas'] as $f) {
            $res['leidos']++;
            $codEmp = $this->normCodigo($f->emp_empresa ?? null);
            $empresaId = $codEmp !== null ? ($empresaPorCodigo[$codEmp] ?? null) : null;
            $legajo = (int) ($f->emp_legajo ?? 0);
            if ($empresaId === null || $legajo <= 0) {
                continue;
            }
            $key = $empresaId.':'.$legajo;
            if (! isset($actual[$key])) {
                continue;
            }
            $codigo = $this->normCodigo($f->emp_cantvac ?? null);
            if ($codigo === null || $codigo === '0') {
                continue;
            }
            $vacacionId = $vacacionPorCodigo[$codigo] ?? null;
            if ($vacacionId === null) {
                $res['sin_maestro']++;

                continue;
            }
            if ($vacacionId === $actual[$key]['vacacion_id']) {
                continue;
            }
            $porVacacion[$vacacionId][] = $actual[$key]['id'];
            $actual[$key]['vacacion_id'] = $vacacionId;
        }

        $now = now();
        foreach ($porVacacion as $vacacionId => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                $res['actualizados'] += DB::table('empleado_sueldos')->whereIn('id', $chunk)->update([
                    'vacacion_id' => $vacacionId,
                    'updated_at' => $now,
                ]);
            }
        }

        return $res;
    }

    /**
     * Anita emp_coche (emp_cuenta_empresa): empresa en la que cuenta el legajo.
     * Un 0 de Anita no pisa un valor ya cargado en el ERP.
     *
     * @param  array<string,int>|null  $empresaPorCodigo
     */
    public function sincronizarCuentaEmpresaDesdeAnita(?array $empresaPorCodigo = null): int
    {
        $empresaPorCodigo = $empresaPorCodigo ?? $this->mapaCodigoId('empresa');
        if ($empresaPorCodigo === []) {
            return 0;
        }

        $api = new ApiAnita();
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list',
            'sistema' => 'sueldos',
            'tabla' => 'empleado',
            'campos' => 'emp_empresa, emp_legajo, emp_coche',
            'orderBy' => 'emp_empresa, emp_legajo',
        ]));
        if (! empty($parsed['error_lectura'])) {
            return 0;
        }

        $actual = [];
        foreach (DB::table('empleado_sueldos')->select('id', 'empresa_id', 'legajo', 'cuenta_empresa_id')->get() as $e) {
            $actual[$e->empresa_id.':'.$e->legajo] = [
                'id' => (int) $e->id,
                'cuenta_empresa_id' => $e->cuenta_empresa_id !== null ? (int) $e->cuenta_empresa_id : null,
            ];
        }

        $porCuenta = [];
        foreach ($parsed['filas'] as $f) {
            $codEmp = $this->normCodigo($f->emp_empresa ?? null);
            $empresaId = $codEmp !== null ? ($empresaPorCodigo[$codEmp] ?? null) : null;
            $legajo = (int) ($f->emp_legajo ?? 0);
            if ($empresaId === null || $legajo <= 0) {
                continue;
            }
            $key = $empresaId.':'.$legajo;
            if (! isset($actual[$key])) {
                continue;
            }
            $cuentaId = $this->fk($empresaPorCodigo, $f->emp_coche ?? null);
            if ($cuentaId === null || $cuentaId === $actual[$key]['cuenta_empresa_id']) {
                continue;
            }
            $porCuenta[$cuentaId][] = $actual[$key]['id'];
            $actual[$key]['cuenta_empresa_id'] = $cuentaId;
        }

        $actualizados = 0;
        $now = now();
        foreach ($porCuenta as $cuentaId => $ids) {
            foreach (array_chunk($ids, 500) as $chunk) {
                $actualizados += DB::table('empleado_sueldos')->whereIn('id', $chunk)->update([
                    'cuenta_empresa_id' => $cuentaId,
                    'updated_at' => $now,
                ]);
            }
        }

        return $actualizados;
    }

    /**
     * @param  array<string, array{origen:?string, feing:?string, bases:array<int,?float>}>  $meta
     * @param  array<string,int>  $idPorKey
     * @param  array<string,int>  $nombrebasePorCodigo
     */
    private function importarBasesInicial(array $meta, array $idPorKey, array $nombrebasePorCodigo, $now): int
    {
        $filas = [];
        $empleadoIds = array_values(array_unique(array_map('intval', array_values($idPorKey))));
        $nombrebaseIds = array_values(array_unique(array_map('intval', array_values($nombrebasePorCodigo))));
        $existentes = [];
        if ($empleadoIds !== [] && $nombrebaseIds !== []) {
            foreach (DB::table('empleado_base_sueldos')
                ->whereIn('empleado_id', $empleadoIds)
                ->whereIn('nombrebase_id', $nombrebaseIds)
                ->orderBy('fecha_vigencia')
                ->get(['empleado_id', 'nombrebase_id', 'valor']) as $filaExistente) {
                $existentes[(int) $filaExistente->empleado_id.':'.(int) $filaExistente->nombrebase_id] = (float) $filaExistente->valor;
            }
        }
        $vigenciaNueva = now()->startOfMonth()->toDateString();

        foreach ($meta as $key => $m) {
            $empleadoId = $idPorKey[$key] ?? null;
            if ($empleadoId === null) {
                continue;
            }
            $fecha = $m['feing'] ?? now()->toDateString();
            foreach ($m['bases'] as $cod => $valor) {
                if ($valor === null || (float) $valor == 0.0) {
                    continue;
                }
                $nbId = $nombrebasePorCodigo[(string) $cod] ?? null;
                if ($nbId === null) {
                    continue;
                }
                $par = (int) $empleadoId.':'.(int) $nbId;
                $valorNuevo = (float) $valor;
                if (isset($existentes[$par])) {
                    if (abs($existentes[$par] - $valorNuevo) < 0.0001) {
                        continue;
                    }
                    $filas[] = [
                        'empleado_id' => $empleadoId,
                        'nombrebase_id' => $nbId,
                        'valor' => $valorNuevo,
                        'fecha_vigencia' => $vigenciaNueva,
                        'valor_anterior' => $existentes[$par],
                        'usuario_id' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $existentes[$par] = $valorNuevo;

                    continue;
                }
                $filas[] = [
                    'empleado_id' => $empleadoId,
                    'nombrebase_id' => $nbId,
                    'valor' => $valorNuevo,
                    'fecha_vigencia' => $fecha,
                    'valor_anterior' => null,
                    'usuario_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $existentes[$par] = $valorNuevo;
            }
        }
        foreach (array_chunk($filas, 500) as $chunk) {
            DB::table('empleado_base_sueldos')->insert($chunk);
        }

        return count($filas);
    }

    /**
     * @param  array<string,int>  $empresaIdPorCodigo
     * @param  array<string,int>  $idPorKey
     * @param  array<string,int>  $motivoPorCodigo
     * @param  array<string, array{origen:?string, feing:?string, bases:array<int,?float>}>  $meta
     * @param  array<string,bool>  $keysNuevos  Solo estos (empresa:legajo) reciben emping; evita duplicar en re-sync.
     */
    private function importarEmpingInicial(
        ApiAnita $api,
        array $empresaIdPorCodigo,
        array $idPorKey,
        array $motivoPorCodigo,
        $now,
        array $meta,
        array $keysNuevos
    ): int {
        if ($keysNuevos === []) {
            return 0;
        }

        // El Bierzo (syscolumns): sin empi_coment_baja.
        $camposEmping = EntornoEmpresaSupport::esElBierzo()
            ? 'empi_empresa, empi_legajo, empi_fecha_ing, empi_fecha_egr, empi_motivoegr'
            : 'empi_empresa, empi_legajo, empi_fecha_ing, empi_fecha_egr, empi_motivoegr, empi_coment_baja';
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list', 'sistema' => 'sueldos', 'tabla' => 'emping',
            'campos' => $camposEmping,
            'orderBy' => 'empi_empresa, empi_legajo, empi_fecha_ing',
        ]));
        if (! empty($parsed['error_lectura'])) {
            return 0;
        }

        $filas = [];
        $vistos = [];
        $conHistoria = [];
        foreach ($parsed['filas'] as $r) {
            $codEmp = $this->normCodigo($r->empi_empresa ?? null);
            $empresaId = $codEmp !== null ? ($empresaIdPorCodigo[$codEmp] ?? null) : null;
            if ($empresaId === null) {
                continue;
            }
            $legajo = (int) ($r->empi_legajo ?? 0);
            $key = $empresaId.':'.$legajo;
            $empleadoId = $idPorKey[$key] ?? null;
            // Solo historia de empleados recién importados (evita duplicar en re-ejecución).
            if ($empleadoId === null || ! isset($keysNuevos[$key])) {
                continue;
            }
            $feing = VacacionFechaAnita::erpDesdeAnita($r->empi_fecha_ing ?? 0);
            if ($feing === null) {
                continue;
            }
            $dedupe = $empleadoId.'|'.$feing;
            if (isset($vistos[$dedupe])) {
                continue;
            }
            $vistos[$dedupe] = true;
            $conHistoria[$key] = true;
            $feegr = VacacionFechaAnita::erpDesdeAnita($r->empi_fecha_egr ?? 0);

            $filas[] = [
                'empleado_id' => $empleadoId,
                'fecha_ingreso' => $feing,
                'fecha_egreso' => $feegr,
                'motivoegreso_id' => $this->fk($motivoPorCodigo, $r->empi_motivoegr ?? null),
                'comentario_baja' => $this->comentario($r->empi_coment_baja ?? null),
                'tipo_movimiento' => $feegr !== null ? 'B' : 'I',
                'usuario_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        // Empleados recién importados sin historia en emping: al menos su ingreso inicial.
        foreach ($keysNuevos as $key => $_) {
            $empleadoId = $idPorKey[$key] ?? null;
            $m = $meta[$key] ?? null;
            if ($empleadoId === null || $m === null || isset($conHistoria[$key])) {
                continue;
            }
            $feing = $m['feing'] ?? null;
            if ($feing === null) {
                continue;
            }
            $filas[] = [
                'empleado_id' => $empleadoId,
                'fecha_ingreso' => $feing,
                'fecha_egreso' => null,
                'motivoegreso_id' => null,
                'comentario_baja' => null,
                'tipo_movimiento' => 'I',
                'usuario_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($filas, 500) as $chunk) {
            DB::table('empleado_ingreso_sueldos')->insert($chunk);
        }

        return count($filas);
    }

    /**
     * @param  array<string,int>  $empresaIdPorCodigo
     * @param  array<string,int>  $idPorKey
     */
    private function importarEmpleyInicial(ApiAnita $api, array $empresaIdPorCodigo, array $idPorKey, $now): int
    {
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall([
            'acc' => 'list', 'sistema' => 'sueldos', 'tabla' => 'empley',
            'campos' => 'eml_empresa, eml_legajo, eml_linea, eml_leyenda',
            'orderBy' => 'eml_empresa, eml_legajo, eml_linea',
        ]));
        if (! empty($parsed['error_lectura'])) {
            return 0;
        }

        $porEmpleado = [];
        foreach ($parsed['filas'] as $r) {
            $codEmp = $this->normCodigo($r->eml_empresa ?? null);
            $empresaId = $codEmp !== null ? ($empresaIdPorCodigo[$codEmp] ?? null) : null;
            if ($empresaId === null) {
                continue;
            }
            $legajo = (int) ($r->eml_legajo ?? 0);
            $empleadoId = $idPorKey[$empresaId.':'.$legajo] ?? null;
            if ($empleadoId === null) {
                continue;
            }
            $texto = $this->txt($r->eml_leyenda ?? null, 80);
            if ($texto === null) {
                continue;
            }
            $porEmpleado[$empleadoId][] = $texto;
        }

        $filas = [];
        $conLeyenda = DB::table('empleado_leyenda_sueldos')
            ->whereIn('empleado_id', array_keys($porEmpleado) ?: [0])
            ->distinct()->pluck('empleado_id')->all();
        $conLeyenda = array_flip($conLeyenda);

        foreach ($porEmpleado as $empleadoId => $textos) {
            if (isset($conLeyenda[$empleadoId])) {
                continue;
            }
            $linea = 1;
            foreach ($textos as $texto) {
                $filas[] = [
                    'empleado_id' => $empleadoId,
                    'linea' => $linea++,
                    'leyenda' => $texto,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($filas, 500) as $chunk) {
            DB::table('empleado_leyenda_sueldos')->insert($chunk);
        }

        return count($filas);
    }

    /** @return array<string,int> */
    private function mapaCodigoId(string $tabla): array
    {
        $out = [];
        foreach (DB::table($tabla)->select('id', 'codigo')->get() as $r) {
            $k = $this->normCodigo($r->codigo);
            if ($k !== null && ! isset($out[$k])) {
                $out[$k] = (int) $r->id;
            }
        }

        return $out;
    }

    /** @return array<string, array{id:int, origen:?string}> */
    private function mapaCategoria(): array
    {
        $out = [];
        foreach (DB::table('categoria_sueldos')->select('id', 'codigo', 'origen_bases')->get() as $r) {
            $k = $this->normCodigo($r->codigo);
            if ($k !== null && ! isset($out[$k])) {
                $out[$k] = ['id' => (int) $r->id, 'origen' => $r->origen_bases];
            }
        }

        return $out;
    }

    private function normCodigo($v): ?string
    {
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (is_numeric($s)) {
            return (string) (int) $s;
        }

        return mb_strtoupper($s);
    }

    /** @param  array<string,int>  $mapa */
    private function fk(array $mapa, $codigo): ?int
    {
        $k = $this->normCodigo($codigo);

        return $k !== null ? ($mapa[$k] ?? null) : null;
    }

    private function txt($v, int $len): ?string
    {
        $s = trim((string) $v);
        if ($s === '' || $s === '0') {
            return null;
        }

        return mb_substr($s, 0, $len);
    }

    private function comentario($v): ?string
    {
        $s = trim((string) $v);
        if ($s === '' || $s === '0') {
            return null;
        }

        return mb_substr($s, 0, 80);
    }

    private function char1($v): ?string
    {
        $s = strtoupper(trim((string) $v));
        if ($s === '' || $s === '0') {
            return null;
        }

        return mb_substr($s, 0, 1);
    }

    private function sexo($v): ?string
    {
        $s = trim((string) $v);

        return in_array($s, ['1', '2'], true) ? $s : null;
    }

    private function intNull($v): ?int
    {
        $n = (int) $v;

        return $n > 0 ? $n : null;
    }

    private function num($v): ?float
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }

        return (float) $v;
    }
}
