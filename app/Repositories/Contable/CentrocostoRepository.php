<?php

namespace App\Repositories\Contable;

use App\Models\Contable\Centrocosto;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\ApiAnita;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Contable\CentrocostoGrupoSupport;
use App\Support\Contable\CentrocostoIntegridadSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CentrocostoRepository implements CentrocostoRepositoryInterface
{
    protected $model;
    protected $tableAnita = 'ccosto';
    protected $keyField = 'codigo';
    protected $keyFieldAnita = 'ccos_codigo';

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Centrocosto $centrocosto)
    {
        $this->model = $centrocosto;
    }

    public function all()
    {
        $query = $this->model->orderBy('nombre','ASC');
        if (CentrocostoGrupoSupport::columnaAsignacionLista()) {
            $query->with('grupo');
        }

        return $query->get();
    }

    public function create(array $data)
    {
        $this->assertCodigoUnico($data['codigo'] ?? '');
        $centrocosto = $this->model->create($this->payloadCentrocosto($data));
        $this->aplicarGrupoDesdeRequest($centrocosto, $data);
		self::guardarAnita($this->datosAnita($centrocosto->fresh()));
    }

    public function update(array $data, $id)
    {
        $centrocosto = $this->model->findOrFail($id);
        $this->assertCodigoUnico($data['codigo'] ?? '', (int) $centrocosto->id);
        $centrocosto->update($this->payloadCentrocosto($data));
        $this->aplicarGrupoDesdeRequest($centrocosto, $data);
		self::actualizarAnita($this->datosAnita($centrocosto->fresh()), $data['codigo'] ?? $centrocosto->codigo);

		return $centrocosto;
    }

    public function delete($id)
    {
        $centrocosto = $this->model->find($id);
        if (! $centrocosto) {
            return false;
        }

        $bloqueo = CentrocostoIntegridadSupport::mensajeBloqueoBaja((int) $centrocosto->id);
        if ($bloqueo !== null) {
            throw new \RuntimeException($bloqueo);
        }

        $codigo = trim((string) $centrocosto->codigo);
        // Anita identifica por código: si otro centro del ERP lo comparte, esa fila sigue en uso.
        $borrarEnAnita = $codigo !== ''
            && CentrocostoIntegridadSupport::duplicado($codigo, (int) $centrocosto->id) === null;

        // Primero el ERP: si una FK rechaza la baja, Anita queda intacto.
        // Si falla Anita, se revierte la baja en el ERP.
        return DB::transaction(function () use ($centrocosto, $codigo, $borrarEnAnita) {
            $borrado = (bool) $centrocosto->delete();
            if ($borrado && $borrarEnAnita) {
                $this->eliminarAnita($codigo);
            }

            return $borrado;
        });
    }

    private function assertCodigoUnico(mixed $codigo, ?int $id = null): void
    {
        $mensaje = CentrocostoIntegridadSupport::mensajeCodigoDuplicado($codigo, $id);
        if ($mensaje !== null) {
            throw ValidationException::withMessages(['codigo' => $mensaje]);
        }
    }

    public function find($id)
    {
        if (null == $centrocosto = $this->model->find($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $centrocosto;
    }

    public function findPorId($id)
    {
        $centrocosto = $this->model->where('id', $id)->first();

        return $centrocosto;
    }

    public function findPorCodigo($codigo)
    {
        $centrocosto = $this->model->where('codigo', $codigo)->first();

        return $centrocosto;
    }

    public function findPorNombre($nombre)
    {
        $centrocosto = $this->model->where('nombre', 'LIKE', '%'.$nombre.'%')->pluck('id')->toArray();

        return $centrocosto;
    }

    public function findOrFail($id)
    {
        if (null == $centrocosto = $this->model->findOrFail($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $centrocosto;
    }

    public function sincronizarConAnita(){
		ini_set('max_execution_time', '300');

        $apiAnita = new ApiAnita();
        $sinAbreviatura = $this->esquemaCcostoSinAbreviatura();
        $campos = $sinAbreviatura
            ? 'ccos_codigo, ccos_desc, ccos_grupo'
            : 'ccos_codigo, ccos_desc, ccos_grupo, ccos_abreviatura';
        $parsed = ApiAnita::parsearRespuestaLista($apiAnita->apiCall([
            'acc' => 'list',
            'sistema' => 'contab',
            'tabla' => $this->tableAnita,
            'campos' => $campos,
        ]));
        if ($parsed['error_lectura'] !== null) {
            // Ferli y otros Informix sin ccos_abreviatura: reintentar sin ese campo.
            if (! $sinAbreviatura) {
                $parsed = ApiAnita::parsearRespuestaLista($apiAnita->apiCall([
                    'acc' => 'list',
                    'sistema' => 'contab',
                    'tabla' => $this->tableAnita,
                    'campos' => 'ccos_codigo, ccos_desc, ccos_grupo',
                ]));
                $sinAbreviatura = true;
            }
        }
        if ($parsed['error_lectura'] !== null) {
            return;
        }

        $datosLocalArray = Centrocosto::query()->pluck($this->keyField)->map(
            fn ($c) => ltrim((string) $c, '0')
        )->all();

        foreach ($parsed['filas'] as $value) {
            $codigo = ltrim((string) ($value->ccos_codigo ?? ''), '0');
            if ($codigo === '' || in_array($codigo, $datosLocalArray, true)) {
                continue;
            }
            $desc = (string) ($value->ccos_desc ?? '');
            $abreviatura = $sinAbreviatura
                ? substr($desc, 0, 5)
                : (string) ($value->ccos_abreviatura ?? substr($desc, 0, 5));

            $nuevo = $this->model->create([
                'nombre' => $desc,
                'codigo' => (string) ($value->ccos_codigo ?? $codigo),
                'abreviatura' => $abreviatura,
            ]);
            $this->asignarGrupoDesdeCodigoAnita($nuevo, (string) ($value->ccos_grupo ?? ''));
            $datosLocalArray[] = $codigo;
        }

        $this->aplicarGruposDesdeAnita();
    }

    /**
     * Crown: ccosgrupo + ccos_grupo. No pisa centros que no estén en Anita.
     *
     * @return array{grupos: int, centros: int}
     */
    public function aplicarGruposDesdeAnita(): array
    {
        if (! EntornoEmpresaSupport::esCrown() || ! CentrocostoGrupoSupport::estructuraNuevaLista()) {
            return ['grupos' => 0, 'centros' => 0];
        }

        $apiAnita = new ApiAnita();
        $grupos = ApiAnita::parsearRespuestaLista($apiAnita->apiCall([
            'acc' => 'list',
            'sistema' => 'contab',
            'tabla' => 'ccosgrupo',
            'campos' => 'ccosg_grupo, ccosg_desc',
        ]));
        $nombrePorGrupo = [];
        foreach ($grupos['filas'] as $grupo) {
            $codigoGrupo = trim((string) ($grupo->ccosg_grupo ?? ''));
            if ($codigoGrupo === '') {
                continue;
            }
            $nombrePorGrupo[$codigoGrupo] = trim((string) ($grupo->ccosg_desc ?? ''));
            $nombrePorGrupo[ltrim($codigoGrupo, '0')] = trim((string) ($grupo->ccosg_desc ?? ''));
            CentrocostoGrupoSupport::upsertPorCodigo($codigoGrupo, (string) ($grupo->ccosg_desc ?? ''));
        }

        $centros = ApiAnita::parsearRespuestaLista($apiAnita->apiCall([
            'acc' => 'list',
            'sistema' => 'contab',
            'tabla' => 'ccosto',
            'campos' => 'ccos_codigo, ccos_grupo',
        ]));
        $actualizados = 0;
        foreach ($centros['filas'] as $row) {
            $codigo = trim((string) ($row->ccos_codigo ?? ''));
            $grupo = trim((string) ($row->ccos_grupo ?? ''));
            if ($codigo === '') {
                continue;
            }
            $nombreGrupo = $nombrePorGrupo[$grupo] ?? $nombrePorGrupo[ltrim($grupo, '0')] ?? null;
            $grupoModelo = ($grupo !== '' && $grupo !== '0')
                ? CentrocostoGrupoSupport::upsertPorCodigo($grupo, (string) ($nombreGrupo ?? ''))
                : null;

            $centrosErp = Centrocosto::query()->where('codigo', $codigo)->get();
            foreach ($centrosErp as $ccErp) {
                $yaAsignado = CentrocostoGrupoSupport::columnaAsignacionLista()
                    && (int) ($ccErp->centrocosto_grupo_id ?? 0) > 0;
                if ($yaAsignado) {
                    continue;
                }
                if ($grupoModelo) {
                    CentrocostoGrupoSupport::asignarACentrocosto($ccErp, (int) $grupoModelo->id);
                    $actualizados++;
                }
            }
        }

        return ['grupos' => count($grupos['filas']), 'centros' => $actualizados];
    }

    public function traerRegistroDeAnita($key){
        if ($key === null || $key === '') {
            return;
        }

        $apiAnita = new ApiAnita();
        $sinAbreviatura = $this->esquemaCcostoSinAbreviatura();
        $campos = $sinAbreviatura
            ? 'ccos_codigo, ccos_desc, ccos_grupo'
            : 'ccos_codigo, ccos_desc, ccos_grupo, ccos_abreviatura';

        $parsed = ApiAnita::parsearRespuestaLista($apiAnita->apiCall([
            'acc' => 'list',
            'tabla' => $this->tableAnita,
            'sistema' => 'contab',
            'campos' => $campos,
            'whereArmado' => ' WHERE '.$this->keyFieldAnita." = '".$key."' ",
        ]));
        if ($parsed['error_lectura'] !== null && ! $sinAbreviatura) {
            $sinAbreviatura = true;
            $parsed = ApiAnita::parsearRespuestaLista($apiAnita->apiCall([
                'acc' => 'list',
                'tabla' => $this->tableAnita,
                'sistema' => 'contab',
                'campos' => 'ccos_codigo, ccos_desc, ccos_grupo',
                'whereArmado' => ' WHERE '.$this->keyFieldAnita." = '".$key."' ",
            ]));
        }
        if ($parsed['error_lectura'] !== null || $parsed['filas'] === []) {
            return;
        }

        $data = $parsed['filas'][0];
        $desc = (string) ($data->ccos_desc ?? '');
        $abreviatura = $sinAbreviatura
            ? substr($desc, 0, 5)
            : (string) ($data->ccos_abreviatura ?? substr($desc, 0, 5));

        $nuevo = $this->model->create([
            'nombre' => $desc,
            'codigo' => $data->ccos_codigo,
            'abreviatura' => $abreviatura,
        ]);
        $this->asignarGrupoDesdeCodigoAnita($nuevo, (string) ($data->ccos_grupo ?? ''));
    }

    private function esquemaCcostoSinAbreviatura(): bool
    {
        return EntornoEmpresaSupport::esElBierzo()
            || EntornoEmpresaSupport::esInterforming()
            || EntornoEmpresaSupport::esFerli()
            || EntornoEmpresaSupport::esCrown();
    }

	public function guardarAnita($request) {
        $apiAnita = new ApiAnita();

        if ($this->esquemaCcostoSinAbreviatura())
            $data = array( 'tabla' => $this->tableAnita, 'acc' => 'insert',
                'sistema' => 'contab',
                'campos' => ' 
                    ccos_codigo,
                    ccos_desc,
                    ccos_grupo
                    ',
                    'valores' => " 
                    '".$request['codigo']."', 
                    '".$request['nombre']."',
                    '".$this->codigoGrupoAnita($request)."' "
            );
        else
            $data = array( 'tabla' => $this->tableAnita, 'acc' => 'insert',
                'sistema' => 'contab',
                'campos' => ' 
                    ccos_codigo,
                    ccos_desc,
                    ccos_grupo,
                    ccos_abreviatura
                    ',
                'valores' => " 
                    '".$request['codigo']."', 
                    '".$request['nombre']."',
                    '".$this->codigoGrupoAnita($request)."',
                    '".$request['abreviatura']."' "
            );            
        $apiAnita->apiCallEscritura($data);
	}

	public function actualizarAnita($request, $id) {
        $apiAnita = new ApiAnita();

        if ($this->esquemaCcostoSinAbreviatura())
            $data = array( 'acc' => 'update', 'tabla' => $this->tableAnita, 
                    'sistema' => 'contab',
                    'valores' => " 
                    ccos_codigo 	                = '".$request['codigo']."',
                    ccos_desc 	                    = '".$request['nombre']."',
                    ccos_grupo 	                    = '".$this->codigoGrupoAnita($request)."'"
                        ,
                    'whereArmado' => " WHERE ccos_codigo = '".$id."' " );
        else
            $data = array( 'acc' => 'update', 'tabla' => $this->tableAnita, 
                    'sistema' => 'contab',
                    'valores' => " 
                    ccos_codigo 	                = '".$request['codigo']."',
                    ccos_desc 	                    = '".$request['nombre']."',
                    ccos_grupo 	                    = '".$this->codigoGrupoAnita($request)."',
                    ccos_abreviatura 	            = '".$request['abreviatura']."' "
                        ,
                    'whereArmado' => " WHERE ccos_codigo = '".$id."' " );            
        $apiAnita->apiCallEscritura($data);
	}

    public function actualizarGrupoAnita(string $codigoCentrocosto, string $grupoCodigo): void
    {
        $codigoCentrocosto = trim($codigoCentrocosto);
        if ($codigoCentrocosto === '') {
            return;
        }
        $grupoCodigo = trim($grupoCodigo);
        if ($grupoCodigo === '') {
            $grupoCodigo = '0';
        }

        $apiAnita = new ApiAnita();
        $apiAnita->apiCallEscritura([
            'acc' => 'update',
            'tabla' => $this->tableAnita,
            'sistema' => 'contab',
            'valores' => " ccos_grupo = '".addslashes($grupoCodigo)."' ",
            'whereArmado' => " WHERE ccos_codigo = '".addslashes($codigoCentrocosto)."' ",
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payloadCentrocosto(array $data): array
    {
        return [
            'nombre' => $data['nombre'] ?? '',
            'codigo' => $data['codigo'] ?? '',
            'abreviatura' => $data['abreviatura'] ?? '',
            'tipoiva' => $data['tipoiva'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function aplicarGrupoDesdeRequest(Centrocosto $centrocosto, array $data): void
    {
        if (! CentrocostoGrupoSupport::tablaLista()) {
            return;
        }
        $grupoId = (int) ($data['centrocosto_grupo_id'] ?? 0);
        CentrocostoGrupoSupport::asignarACentrocosto($centrocosto, $grupoId > 0 ? $grupoId : null);
    }

    private function asignarGrupoDesdeCodigoAnita(Centrocosto $centrocosto, string $codigoGrupo): void
    {
        $grupo = CentrocostoGrupoSupport::findPorCodigo($codigoGrupo);
        if ($grupo) {
            CentrocostoGrupoSupport::asignarACentrocosto($centrocosto, (int) $grupo->id);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function datosAnita(Centrocosto $centrocosto): array
    {
        $grupo = CentrocostoGrupoSupport::grupoDeCentrocosto($centrocosto);

        return [
            'codigo' => $centrocosto->codigo,
            'nombre' => $centrocosto->nombre,
            'abreviatura' => $centrocosto->abreviatura,
            'grupo_codigo' => $grupo['codigo'] ?? '0',
            'centrocosto_grupo_id' => $grupo['id'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function codigoGrupoAnita(array $request): string
    {
        $grupoId = (int) ($request['centrocosto_grupo_id'] ?? 0);
        if ($grupoId > 0) {
            return CentrocostoGrupoSupport::codigoAnita(CentrocostoGrupoSupport::findPorId($grupoId));
        }

        return '0';
    }

	public function eliminarAnita($id) {
        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita, 
                'sistema' => 'contab',
				'whereArmado' => " WHERE ccos_codigo = '".$id."' " );
        $apiAnita->apiCallEscritura($data);
	}

}
