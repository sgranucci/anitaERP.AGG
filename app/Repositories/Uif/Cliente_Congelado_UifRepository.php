<?php

namespace App\Repositories\Uif;

use App\Models\Uif\Cliente_Congelado_Uif;
use App\Repositories\Uif\Cliente_Congelado_UifRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Auth;

class Cliente_Congelado_UifRepository implements Cliente_Congelado_UifRepositoryInterface
{
    protected $model;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Cliente_Congelado_Uif $cliente_congelado_uif)
    {
        $this->model = $cliente_congelado_uif;
    }

    public function all()
    {
        $cliente_congelado_uif = $this->model->get();

        return $cliente_congelado_uif;
    }

    public function create(array $data)
    {
        $data['usuario_id'] = Auth::user()->id;

        $cliente_congelado_uif = $this->model->create($data);

        return($cliente_congelado_uif);
    }

    public function update(array $data, $id)
    {
        $data['usuario_id'] = Auth::user()->id;

        $cliente_congelado_uif = $this->model->findOrFail($id)->update($data);

		return $cliente_congelado_uif;
    }

    public function delete($id)
    {
    	$cliente_congelado_uif = $this->model->find($id);

        $cliente_congelado_uif = $this->model->destroy($id);

		return $cliente_congelado_uif;
    }

    public function find($id)
    {
        if (null == $cliente_congelado_uif = $this->model->find($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $cliente_congelado_uif;
    }

    public function findOrFail($id)
    {
        if (null == $cliente_congelado_uif = $this->model->findOrFail($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $cliente_congelado_uif;
    }

    public function leeCliente_Congelado_Uif($consulta)
    {
        $columns = [
            'cliente_congelado_uif.id',
            'cliente_congelado_uif.nombre',
            'cliente_congelado_uif.numerodocumento',
            'cliente_congelado_uif.resolucion',
            'cliente_congelado_uif.fechacaducidad',
        ];
        $columnsOut = ['id', 'nombre', 'documento', 'resolucion', 'fechacaducidad'];
        $colspan = count($columnsOut) + 1;
        $consulta = strtoupper(trim((string) $consulta));
        $limite = 250;

        $query = $this->model->select(
            'cliente_congelado_uif.id as id',
            'cliente_congelado_uif.nombre as nombre',
            'cliente_congelado_uif.numerodocumento as documento',
            'cliente_congelado_uif.resolucion as resolucion',
            'cliente_congelado_uif.fechacaducidad as fechacaducidad'
        );

        if ($consulta !== '') {
            $count = count($columns);
            $query->where(function ($q) use ($count, $consulta, $columns) {
                for ($i = 0; $i < $count; $i++) {
                    $q->orWhere($columns[$i], 'LIKE', '%'.$consulta.'%');
                }
            });
        }

        $rows = $query->orderBy('cliente_congelado_uif.nombre')->limit($limite)->get();

        $puedeAbrirAbm = function_exists('can') && (
            can('editar-cliente-congelado-uif', false)
            || can('listar-cliente-congelado-uif', false)
        );

        $output = ['data' => ''];
        if (count($rows) > 0) {
            foreach ($rows as $row) {
                $output['data'] .= '<tr>';
                foreach ($columnsOut as $col) {
                    $valor = $row->{$col} ?? '';
                    if ($col === 'fechacaducidad' && $valor) {
                        try {
                            $valor = \Carbon\Carbon::parse($valor)->format('d/m/Y');
                        } catch (\Throwable $e) {
                            // deja el valor crudo
                        }
                    }
                    $output['data'] .= '<td class="'.e($col).'">'.e((string) $valor).'</td>';
                }
                $output['data'] .= '<td class="text-nowrap">';
                $output['data'] .= '<a href="javascript:void(0)" class="btn btn-warning btn-sm eligeconsultacliente_congelado_uif">Elegir</a>';
                if ($puedeAbrirAbm) {
                    $url = route('edita_cliente_congelado_uif', [
                        'id' => (int) $row->id,
                        'origen' => 'modal_consulta',
                        'vista' => 'consulta',
                    ]);
                    $output['data'] .= ' <a class="btn btn-info btn-sm" href="'.e($url).'" target="_blank" rel="noopener">Consultar</a>';
                }
                $output['data'] .= '</td></tr>';
            }
            if (count($rows) >= $limite) {
                $output['data'] .= '<tr><td colspan="'.$colspan.'" class="text-muted small">Mostrando los primeros '
                    .$limite.' resultados. Escribí en Buscar para acotar.</td></tr>';
            }
        } else {
            $output['data'] = '<tr><td colspan="'.$colspan.'" class="text-muted">Sin resultados</td></tr>';
        }

        return json_encode($output, JSON_UNESCAPED_UNICODE);
    }

    // Busca cliente congelado por nombre + numerodocumento + resolucion + fechacaducidad

    public function buscaCliente_Congelado_Uif($numerodocumento)
    {
        return $this->model->where('numerodocumento', (string) $numerodocumento)->first();
    }
}
