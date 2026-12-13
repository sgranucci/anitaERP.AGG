<?php

namespace App\Queries\Compras;

use App\Models\Compras\Proveedor;

class ProveedorQuery implements ProveedorQueryInterface
{
    protected $model;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Proveedor $proveedor)
    {
        $this->model = $proveedor;
    }

    public function first()
    {
        return $this->model->first();
    }

    public function all()
    {
        return $this->model->get();
    }

    public function allQuery(array $campos)
    {
        return $this->model->select($campos)->get();
    }

    public function allQueryOrdenado(array $campos, $orden)
    {
        return $this->model->select($campos)->orderBy($orden)->where('nombre', '!=', ' ')->get();
    }

    public function allQueryporEstado(array $campos, $estado, $orden = null)
    {
        $proveedor = $this->model->select($campos)
                ->orderBy('nombre','ASC')
                ->where('estado',$estado)
                ->where('nombre','!=',' ');

        if ($orden)
            $proveedor = $proveedor->orderBy($orden);

        $proveedor = $proveedor->get();

        return($proveedor);
    }

    public function traeProveedorporCodigo($codigo, ?int $empresaId = null)
    {
        $query = $this->model->select('id','codigo','nombre','empresa_id')->where('codigo',$codigo);
        if (config('proveedor.filtro_empresa') && $empresaId !== null && $empresaId > 0) {
            $query->paraEmpresa($empresaId);
        }

        return $query->first();
    }

    public function traeProveedorporId($id, $campos = null)
    {
	  	if ($campos)
        	return $this->model->with('condicionivas')->select($campos)->where('id',$id)->first();
		else
        	return $this->model->with('condicionivas')->where('id',$id)->with('paises')->first();
    }

    // Datos para informe maestro de proveedores

    public function generaDatosRepProveedor($desdeproveedor_id, $hastaproveedor_id, $estado, $tiposuspensionproveedor_id,
                                        $desdevendedor_id, $hastavendedor_id)
    {
        $data = $this->model->select('proveedor.*')
            ->with('localidades')
            ->with('provincias')
            ->with('tipossuspensionproveedor')
            ->orderBy('nombre','ASC');

        switch($estado)
        {
            case 'TODOS':
                $data = $data
                    ->where([['nombre','!=',' ']]);
                break;
            case 'ACTIVOS':
                $data = $data
                    ->where([['estado','0'],['nombre','!=',' ']]);
                break;
            case 'SUSPENDIDOS':
                if ($tiposuspensionproveedor_id != 0)
                    $data = $data
                        ->where([['estado','!=','0'],['nombre','!=',' '],['tiposuspension_id',$tiposuspensionproveedor_id]]);
                else
                    $data = $data
                        ->where([['estado','!=','0'],['nombre','!=',' ']]);
                break;
        }
        // Filtra por proveedor 
        if ($hastaproveedor_id != 99999999 || $desdeproveedor_id != 0)
            $data = $data->where('proveedor.id', '>=', $desdeproveedor_id)
                        ->where('proveedor.id', '<=', $hastaproveedor_id);

        // Filtra por vendedor
        if ($hastavendedor_id != 99999999 || $desdevendedor_id != 0)
            $data = $data->where('proveedor.vendedor_id', '>=', $desdevendedor_id)
                        ->where('proveedor.vendedor_id', '<=', $hastavendedor_id);

        $data = $data->get();
        return $data;
    }

    public function consultaProveedor(
        $consulta,
        ?int $empresaId = null,
        bool $incluirSuspendidos = false,
        string $modalidad = 'generica'
    ): array {
		$columns = ['proveedor.id', 'proveedor.codigo', 'proveedor.nombre', 'proveedor.nroinscripcion', 'proveedor.domicilio', 'localidad.nombre', 'proveedor.telefono'];
		$columnsOut = ['proveedor_id', 'codigoproveedor', 'nombreproveedor', 'cuit', 'domicilio', 'localidad', 'telefono'];

        $count = count($columns);
        $consulta = trim((string) $consulta);
        $modalidad = strtolower(trim($modalidad)) === 'nombre_empieza' ? 'nombre_empieza' : 'generica';
        $limite = 250;
        $filtroEmpresaAplicado = config('proveedor.filtro_empresa') && $empresaId !== null && $empresaId > 0;
        // Siempre listamos Suspendido para que el usuario vea que existe (en rojo / no elegible),
        // salvo pantallas que permiten elegirlos ($incluirSuspendidos = true → CP avisar / CC).
        $estados = Proveedor::estadosHabilitadosOperacion();
        $estados[] = 'Suspendido';
        $puedeElegirSuspendidos = $incluirSuspendidos;

        $query = $this->model->select('proveedor.id as proveedor_id', 'proveedor.codigo as codigoproveedor',
                'proveedor.nombre as nombreproveedor', 'proveedor.nroinscripcion as cuit',
                'proveedor.domicilio as domicilio', 'localidad.nombre as localidad',
                'proveedor.telefono as telefono', 'proveedor.estado as estado')
				->leftJoin('localidad', 'proveedor.localidad_id', '=', 'localidad.id')
                ->whereIn('proveedor.estado', $estados);

        if ($filtroEmpresaAplicado) {
            $query->paraEmpresa($empresaId);
        }

        if ($consulta !== '') {
            if ($modalidad === 'nombre_empieza') {
                $query->where('proveedor.nombre', 'LIKE', $consulta.'%');
            } else {
                $digitosCuit = preg_replace('/\D+/', '', $consulta) ?? '';
                $query->where(function ($q) use ($count, $consulta, $columns, $digitosCuit) {
                    for ($i = 0; $i < $count; $i++) {
                        $q->orWhere($columns[$i], 'LIKE', '%'.$consulta.'%');
                    }
                    // 30-71419817-9 también se encuentra escribiendo 30714198179.
                    if ($digitosCuit !== '') {
                        $q->orWhereRaw(
                            "REPLACE(REPLACE(REPLACE(IFNULL(proveedor.nroinscripcion, ''), '-', ''), '.', ''), ' ', '') LIKE ?",
                            ['%'.$digitosCuit.'%']
                        );
                    }
                });
            }
        }

        $rows = $query->orderBy('proveedor.nombre')->limit($limite)->get();

        $output = [
            'data' => '',
            'empresa_id' => $filtroEmpresaAplicado ? $empresaId : null,
            'total' => count($rows),
            'limit' => $limite,
        ];
        $flSinDatos = true;
		if (count($rows) > 0)
		{
			foreach ($rows as $row)
			{
                $flSinDatos = false;
                $estadoFila = (string) ($row->estado ?? '');
                $esSuspendido = $estadoFila === 'Suspendido';
                $elegible = ! $esSuspendido || $puedeElegirSuspendidos;
                $trClass = $esSuspendido && ! $elegible ? ' class="text-danger table-danger"' : '';
                $output['data'] .= '<tr'.$trClass
                    .' data-estado="'.htmlspecialchars($estadoFila, ENT_QUOTES, 'UTF-8').'"'
                    .' data-elegible="'.($elegible ? '1' : '0').'">';
                for ($i = 0; $i < $count; $i++) {
                    $valor = htmlspecialchars((string) ($row[$columnsOut[$i]] ?? ''), ENT_QUOTES, 'UTF-8');
                    if ($columnsOut[$i] === 'nombreproveedor' && $esSuspendido) {
                        $badgeClass = $elegible ? 'badge-warning' : 'badge-danger';
                        $valor .= ' <span class="badge '.$badgeClass.'">Suspendido</span>';
                    }
                    $output['data'] .= '<td class="'.$columnsOut[$i].'">' . $valor . '</td>';
                }
                if ($elegible) {
                    $output['data'] .= '<td><a href="#" class="btn btn-warning btn-sm eligeconsultaproveedor">Elegir</a></td>';
                } else {
                    $output['data'] .= '<td class="small font-weight-bold" title="El proveedor tiene un problema (p. ej. padrón ARCA). Contactá a Compras.">'
                        .'No se puede elegir — avisá a Compras</td>';
                }
                $output['data'] .= '<td><a href="#" class="btn btn-info btn-sm consultaproveedor">Consultar</a></td>';
                $output['data'] .= '</tr>';
			}
            if (count($rows) >= $limite) {
                $output['data'] .= '<tr><td colspan="9" class="text-muted small">Mostrando los primeros '
                    .$limite.' resultados. Escribí en Buscar para acotar.</td></tr>';
            }
		}

        if ($flSinDatos)
		{
            if ($filtroEmpresaAplicado) {
                $output['data'] .= '<tr><td colspan="9">Sin proveedores para la empresa seleccionada (id '
                    .(int) $empresaId
                    .'). Si es una OC Surmar, elegí la empresa <strong>SURMAR</strong> en la cabecera: '
                    .'los proveedores importados están asociados a esa empresa.</td></tr>';
            } else {
                $output['data'] .= '<tr><td colspan="9">Sin resultados</td></tr>';
            }
		}

		return $output;
	}

}

