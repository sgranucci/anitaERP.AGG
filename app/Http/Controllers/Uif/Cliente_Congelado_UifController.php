<?php

namespace App\Http\Controllers\Uif;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use App\Imports\Uif\Cliente_Congelado_UifImport;
use App\Http\Requests\ValidacionCliente_Congelado_Uif;
use App\Repositories\Uif\Cliente_Congelado_UifRepositoryInterface;

class Cliente_Congelado_UifController extends Controller
{
	private $repository;

    public function __construct(Cliente_Congelado_UifRepositoryInterface $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        can('listar-cliente-congelado-uif');
		$datas = $this->repository->all();

        return view('uif.cliente_congelado_uif.index', compact('datas'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear()
    {
        can('crear-cliente-congelado-uif');

        return view('uif.cliente_congelado_uif.crear');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(ValidacionCliente_Congelado_Uif $request)
    {
		$this->repository->create($request->all());

        return redirect('uif/cliente_congelado_uif')->with('mensaje', 'Cliente congelado creado con éxito');
    }


    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar(Request $request, $id)
    {
        $origenModal = $request->query('origen') === 'modal_consulta';
        $puedeEditar = can('editar-cliente-congelado-uif', false);
        $puedeConsultar = $puedeEditar
            || can('listar-cliente-congelado-uif', false);

        if ($origenModal) {
            if (! $puedeConsultar) {
                abort(403);
            }
        } else {
            can('editar-cliente-congelado-uif');
        }

        $data = $this->repository->findOrFail($id);
        $ocultarVolver = $origenModal;
        $soloConsulta = $origenModal && ! can('actualizar-cliente-congelado-uif', false);

        return view('uif.cliente_congelado_uif.editar', compact('data', 'ocultarVolver', 'soloConsulta'));
    }

    /**
     * Updote the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ValidacionCliente_Congelado_Uif $request, $id)
    {
        can('actualizar-cliente-congelado-uif');

        $this->repository->update($request->all(), $id);

        if ($request->query('origen') === 'modal_consulta' || $request->input('origen') === 'modal_consulta') {
            return redirect()
                ->route('edita_cliente_congelado_uif', [
                    'id' => $id,
                    'origen' => 'modal_consulta',
                    'vista' => 'consulta',
                ])
                ->with('mensaje', 'Cliente congelado actualizado con éxito');
        }

        return redirect('uif/cliente_congelado_uif')->with('mensaje', 'Cliente congelado actualizado con éxito');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function eliminar(Request $request, $id)
    {
        can('borrar-cliente-congelado-uif');

        if ($request->ajax()) {
        	if ($this->repository->delete($id)) {
                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }

    public function consultaCliente_Congelado_Uif(Request $request)
    {
        return ($this->repository->leeCliente_Congelado_Uif($request->consulta));
	}

    public function leeUnCliente_Congelado_Uif($cliente_congelado_uif_id)
    {
        $row = $this->repository->find((int) $cliente_congelado_uif_id);

        return response()->json([
            'id' => (int) $row->id,
            'nombre' => (string) ($row->nombre ?? ''),
            'numerodocumento' => (string) ($row->numerodocumento ?? ''),
            'resolucion' => (string) ($row->resolucion ?? ''),
            'fechacaducidad' => $row->fechacaducidad,
        ], 200, [], JSON_UNESCAPED_UNICODE);
    }
    
    // Importar clientes congelados desde excel

    public function crearImportacionCliente_Congelado_Uif()
    {
        can('importar-cliente-congelado-uif');
		
        return view('uif.cliente_congelado_uif.crearimportacion');
    }

	public function importarCliente_Congelado_Uif(Request $request)
    {
        can('importar-cliente-congelado-uif');

        $this->validate(request(), [
            'file' => 'required|mimetypes:'.
                'application/vnd.ms-office,'.
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,'.
                'application/vnd.ms-excel',
        ]);

        try {
            set_time_limit(0);

            DB::beginTransaction();
            Excel::import(new Cliente_Congelado_UifImport($this->repository), request('file'));
            DB::commit();

            return back()
                ->with('mensaje', 'Clientes Congelados importados correctamente');
        } catch (\Exception $exception) {
            DB::rollBack();
            
            return back()
                ->with('mensaje', $exception->getMessage());
        }
    }

}
