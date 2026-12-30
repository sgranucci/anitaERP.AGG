<?php

namespace App\Repositories\Contable;

use App\ApiAnita;
use App\Models\Contable\Centrocosto_Grupo;
use App\Support\Contable\CentrocostoGrupoListadoFiltros;
use App\Support\Contable\CentrocostoGrupoSupport;
use App\Support\Database\SqlDialectSupport;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CentrocostoGrupoRepository implements CentrocostoGrupoRepositoryInterface
{
    public function __construct(
        private Centrocosto_Grupo $model,
        private CentrocostoRepositoryInterface $centrocostoRepository,
    ) {
    }

    public function leeCentrocostoGrupo($filtros, bool $paginar)
    {
        $query = $this->model->newQuery()->select('centrocosto_grupo.*');
        if (is_array($filtros) && CentrocostoGrupoListadoFiltros::tieneCriteriosAplicados($filtros)) {
            CentrocostoGrupoListadoFiltros::aplicar($query, $filtros);
        }
        $query->orderByRaw(SqlDialectSupport::ordenCodigoAsc('centrocosto_grupo.codigo'))
            ->orderBy('centrocosto_grupo.nombre');

        return $paginar ? $query->paginate(10) : $query->get();
    }

    public function create(array $data)
    {
        $grupo = $this->model->create([
            'codigo' => CentrocostoGrupoSupport::codigoCanonico((string) ($data['codigo'] ?? '')),
            'nombre' => trim((string) ($data['nombre'] ?? '')),
        ]);
        $this->guardarAnita($grupo->only(['codigo', 'nombre']));

        return $grupo;
    }

    public function update(array $data, $id)
    {
        $grupo = $this->findOrFail($id);
        $codigoAnterior = (string) $grupo->codigo;
        $grupo->codigo = CentrocostoGrupoSupport::codigoCanonico((string) ($data['codigo'] ?? ''));
        $grupo->nombre = trim((string) ($data['nombre'] ?? ''));
        $grupo->save();
        CentrocostoGrupoSupport::propagarNombreYCodigo($grupo);
        $this->actualizarAnita($grupo->only(['codigo', 'nombre']), $codigoAnterior);

        if (! empty($data['centrocosto_ids_sync'])) {
            $cambiados = CentrocostoGrupoSupport::sincronizarCentros(
                $grupo,
                is_array($data['centrocosto_ids'] ?? null) ? $data['centrocosto_ids'] : [],
            );
            foreach ($cambiados as $cc) {
                $grupoCc = CentrocostoGrupoSupport::grupoDeCentrocosto($cc);
                $this->centrocostoRepository->actualizarGrupoAnita(
                    (string) $cc->codigo,
                    $grupoCc['codigo'] ?? '0',
                );
            }
        } elseif ($codigoAnterior !== (string) $grupo->codigo) {
            foreach ($grupo->centrocostos()->get(['id', 'codigo']) as $cc) {
                $this->centrocostoRepository->actualizarGrupoAnita(
                    (string) $cc->codigo,
                    (string) $grupo->codigo,
                );
            }
        }

        return $grupo;
    }

    public function delete($id)
    {
        $grupo = $this->model->find($id);
        if (! $grupo) {
            return false;
        }
        if (CentrocostoGrupoSupport::cantidadCentros((int) $grupo->id) > 0) {
            return false;
        }
        $codigo = (string) $grupo->codigo;
        $ok = (bool) $grupo->delete();
        if ($ok) {
            $this->eliminarAnita($codigo);
        }

        return $ok;
    }

    public function find($id)
    {
        $grupo = $this->model->find($id);
        if ($grupo === null) {
            throw new ModelNotFoundException('Registro no encontrado');
        }

        return $grupo;
    }

    public function findOrFail($id)
    {
        return $this->model->findOrFail($id);
    }

    public function guardarAnita(array $data): void
    {
        $apiAnita = new ApiAnita;
        $apiAnita->apiCallEscritura([
            'tabla' => 'ccosgrupo',
            'acc' => 'insert',
            'sistema' => 'contab',
            'campos' => 'ccosg_grupo, ccosg_desc',
            'valores' => " '".addslashes((string) $data['codigo'])."', '".addslashes((string) $data['nombre'])."' ",
        ]);
    }

    public function actualizarAnita(array $data, string $codigoAnterior): void
    {
        $apiAnita = new ApiAnita;
        $apiAnita->apiCallEscritura([
            'acc' => 'update',
            'tabla' => 'ccosgrupo',
            'sistema' => 'contab',
            'valores' => " ccosg_grupo = '".addslashes((string) $data['codigo'])."', ccosg_desc = '".addslashes((string) $data['nombre'])."' ",
            'whereArmado' => " WHERE ccosg_grupo = '".addslashes($codigoAnterior)."' ",
        ]);
    }

    public function eliminarAnita(string $codigo): void
    {
        $apiAnita = new ApiAnita;
        $apiAnita->apiCallEscritura([
            'acc' => 'delete',
            'tabla' => 'ccosgrupo',
            'sistema' => 'contab',
            'whereArmado' => " WHERE ccosg_grupo = '".addslashes($codigo)."' ",
        ]);
    }
}
