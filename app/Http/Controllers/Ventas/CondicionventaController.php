<?php

namespace App\Http\Controllers\Ventas;

use App\Http\Controllers\Controller;
use App\Http\Requests\EliminarMasivoCondicionventaRequest;
use App\Http\Requests\GuardarCondicionventaRequest;
use App\Http\Requests\ActualizarCondicionventaRequest;
use App\Models\Ventas\Condicionventa;
use App\Models\Ventas\Condicionventacuota;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class CondicionventaController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        can('listar-condiciones-de-venta');
        $condicionesventa = Condicionventa::with('condicionventacuotas')->orderBy('id')->get();

		if ($condicionesventa->isEmpty())
		{
			$Condicionventa = new Condicionventa();
        	$Condicionventa->sincronizarConAnita();
	
        	$condicionesventa = Condicionventa::orderBy('id')->get();
		}
		
	  	$colTipoPlazo = collect([
							['id' => '1', 'valor' => 'D', 'nombre'  => 'Dias'],
    						['id' => '2', 'valor' => 'F', 'nombre'  => 'Vto. fijo'],
    						['id' => '3', 'valor' => 'O', 'nombre'  => 'Vto. por operacion'],
							['id' => '4', 'valor' => 'R', 'nombre'  => 'Vto. por rangos']
								]);

        return view('ventas.condicionventa.index', compact('condicionesventa', 'colTipoPlazo'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function crear()
    {
        can('crear-condiciones-de-venta');

	  	$colTipoPlazo = collect([
							['id' => '1', 'valor' => 'D', 'nombre'  => 'Dias'],
    						['id' => '2', 'valor' => 'F', 'nombre'  => 'Vto. fijo'],
    						['id' => '3', 'valor' => 'O', 'nombre'  => 'Vto. por operacion'],
							]);

        return view('ventas.condicionventa.crear', compact('colTipoPlazo'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function guardar(GuardarCondicionventaRequest $request)
    {
        $data = $request->all();
        $data['abre_cobranza'] = $request->boolean('abre_cobranza');
        $condicionventa = Condicionventa::create($data);

		if ($condicionventa)
		{
			if (trim((string) ($condicionventa->codigo ?? '')) === '') {
				$condicionventa->update(['codigo' => (string) $condicionventa->id]);
				$condicionventa->refresh();
			}
    		$cuotas = $request->input('cuotas', []);
    		$tiposplazo = $request->input('tiposplazo', []);
    		$plazos = $request->input('plazos', []);
    		$fechasvencimiento = $request->input('fechasvencimiento', []);
    		$porcentajes = $request->input('porcentajes', []);
    		$intereses = $request->input('intereses', []);
    		for ($i_cuota=0; $i_cuota < count($cuotas); $i_cuota++) {
        		if ($cuotas[$i_cuota] != '') 
				{
				  	// Si el tipo de plazo es fijo graba la fecha de vencimiento
					$fecha = NULL;
				  	if ($tiposplazo[$i_cuota] == 'F')
						$fecha = Carbon::createFromFormat( 'd-m-Y', $fechasvencimiento[$i_cuota]);
        			$condicionventacuota = Condicionventacuota::create([
					  									'condicionventa_id' => $condicionventa->id,
            											'cuota' => $cuotas[$i_cuota], 
														'tipoplazo' => $tiposplazo[$i_cuota], 
														'plazo' => $plazos[$i_cuota],
														'fechavencimiento' => $fecha,
														'porcentaje' => $porcentajes[$i_cuota],
														'interes' => $intereses[$i_cuota],
														]);
        		}
    		}

			// Graba anita
			$Condicionventa = new Condicionventa();
        	$Condicionventa->guardarAnita($request, $condicionventa->codigo, $cuotas, $tiposplazo, $plazos, $fechasvencimiento, $porcentajes, $intereses);
		}

    	return redirect('ventas/condicionventa')->with('mensaje', 'Condicion de venta creada con exito');
	}

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function editar($id)
    {
        can('editar-condiciones-de-venta');

		$condicionventa = Condicionventa::with('condicionventacuotas')->where('id', $id)->first();

	  	$colTipoPlazo = collect([
							['id' => '1', 'valor' => 'D', 'nombre'  => 'Dias'],
    						['id' => '2', 'valor' => 'F', 'nombre'  => 'Vto. fijo'],
    						['id' => '3', 'valor' => 'O', 'nombre'  => 'Vto. por operacion'],
							]);

        return view('ventas.condicionventa.editar', compact('condicionventa', 'colTipoPlazo'));
    }

    /**
     * Updote the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function actualizar(ActualizarCondicionventaRequest $request, $id)
    {
        can('actualizar-condiciones-de-venta');
        $data = $request->all();
        $data['abre_cobranza'] = $request->boolean('abre_cobranza');
        Condicionventa::findOrFail($id)->update($data);

		$condicionventa = Condicionventa::findOrFail($id);

		// Borra cuotas
		if ($condicionventa)
		{
        	$condicionventacuota = Condicionventacuota::where('condicionventa_id', $request->id)->delete();
	
    		$cuotas = $request->input('cuotas', []);
    		$tiposplazo = $request->input('tiposplazo', []);
    		$plazos = $request->input('plazos', []);
    		$fechasvencimiento = $request->input('fechasvencimiento', []);
    		$porcentajes = $request->input('porcentajes', []);
    		$intereses = $request->input('intereses', []);
    		for ($i_cuota=0; $i_cuota < count($cuotas); $i_cuota++) {
        		if ($cuotas[$i_cuota] != '') 
				{
				  	// Si el tipo de plazo es fijo graba la fecha de vencimiento
					$fecha = NULL;
				  	if ($tiposplazo[$i_cuota] == 'F')
						$fecha = Carbon::createFromFormat( 'd-m-Y', $fechasvencimiento[$i_cuota]);
        			$condicionventacuota = Condicionventacuota::create([
					  									'condicionventa_id' => $id,
            											'cuota' => $cuotas[$i_cuota], 
														'tipoplazo' => $tiposplazo[$i_cuota], 
														'plazo' => $plazos[$i_cuota],
														'fechavencimiento' => $fecha,
														'porcentaje' => $porcentajes[$i_cuota],
														'interes' => $intereses[$i_cuota],
														]);
        		}
			}

			// Actualiza anita
			$Condicionventa = new Condicionventa();
        	$codigoAnita = trim((string) ($condicionventa->codigo ?? ''));
			if ($codigoAnita === '') {
				$codigoAnita = (string) $condicionventa->id;
				$condicionventa->update(['codigo' => $codigoAnita]);
			}
        		$Condicionventa->actualizarAnita($request, $codigoAnita, $cuotas, $tiposplazo, $plazos, $fechasvencimiento, $porcentajes, $intereses);
		}
        return redirect('ventas/condicionventa')->with('mensaje', 'Condicion de venta actualizada con exito');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function consultaCondicionventa(Request $request)
    {
        if (
            ! can('listar-condiciones-de-venta', false)
            && ! can('crear-factura', false)
            && ! can('editar-factura', false)
            && ! can('generar-nota-de-credito', false)
            && ! can('crear-pedidos', false)
            && ! can('editar-pedidos', false)
        ) {
            can('listar-condiciones-de-venta');
        }

        $consulta = trim((string) $request->input('consulta', ''));
        $q = Condicionventa::query()->orderBy('codigo')->orderBy('nombre');
        if ($consulta !== '') {
            $q->where(function ($w) use ($consulta) {
                $w->where('codigo', 'like', '%'.$consulta.'%')
                    ->orWhere('nombre', 'like', '%'.$consulta.'%');
            });
        }
        $html = '';
        foreach ($q->limit(80)->get() as $row) {
            $html .= '<tr data-id="'.(int) $row->id
                .'" data-codigo="'.e((string) $row->codigo)
                .'" data-nombre="'.e((string) $row->nombre)
                .'" data-abre-cobranza="'.((bool) $row->abre_cobranza ? '1' : '0').'">';
            $html .= '<td class="d-none">'.$row->id.'</td>';
            $html .= '<td>'.e((string) $row->codigo).'</td>';
            $html .= '<td>'.e((string) $row->nombre).'</td>';
            $html .= '<td>'.((bool) $row->abre_cobranza ? 'Sí' : '').'</td>';
            $html .= '<td class="text-nowrap">';
            $html .= '<a class="btn btn-warning btn-sm eligeconsultacondicionventa">Elegir</a>';
            if (can('editar-condiciones-de-venta', false) || can('listar-condiciones-de-venta', false)) {
                $url = route('editar_condicionventa', [
                    'id' => $row->id,
                    'origen' => 'modal_consulta',
                    'vista' => 'consulta',
                ]);
                $html .= ' <a class="btn btn-info btn-sm" href="'.e($url).'" target="_blank" rel="noopener">Consultar</a>';
            }
            $html .= '</td></tr>';
        }

        return response()->json(['data' => $html !== '' ? $html : '<tr><td colspan="5" class="text-muted">Sin resultados</td></tr>']);
    }

    public function leerPorCodigo(string $codigo)
    {
        $cod = trim($codigo);
        $row = Condicionventa::query()
            ->where(function ($q) use ($cod) {
                $q->where('codigo', $cod);
                if (ctype_digit($cod)) {
                    $q->orWhere('id', (int) $cod);
                }
            })
            ->first();

        if (! $row) {
            return response()->json([]);
        }

        return response()->json([
            'id' => (int) $row->id,
            'codigo' => (string) $row->codigo,
            'nombre' => (string) $row->nombre,
            'abre_cobranza' => (bool) $row->abre_cobranza,
        ]);
    }

    public function leerPorId($id)
    {
        $row = Condicionventa::query()->find((int) $id);
        if (! $row) {
            return response()->json([]);
        }

        return response()->json([
            'id' => (int) $row->id,
            'codigo' => (string) $row->codigo,
            'nombre' => (string) $row->nombre,
            'abre_cobranza' => (bool) $row->abre_cobranza,
        ]);
    }

    public function eliminar(Request $request, $id)
    {
        can('borrar-condiciones-de-venta');

        if ($request->ajax()) 
		{
			$condicionventa = Condicionventa::findOrFail($id);

			// Elimina anita
			$Condicionventa = new Condicionventa();
        	$codigoAnita = trim((string) ($condicionventa->codigo ?? ''));
			if ($codigoAnita === '') {
				$codigoAnita = (string) $condicionventa->id;
			}
        	$Condicionventa->eliminarAnita($codigoAnita);

			$fl_borro = false;
            if (($condicionventa = Condicionventa::destroy($id)))
				$fl_borro = true;

            if ($fl_borro) {
        		Condicionventacuota::where('condicionventa_id', $id)->delete();

                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }

    public function eliminarcompleto(EliminarMasivoCondicionventaRequest $request)
    {
        can('borrar-condiciones-de-venta');

        if ($request->ajax()) {
            if (Condicionventa::whereIn('id', request('ids'))->delete()) {
				Condicionventacuota::whereIn('id', request('ids'))->delete();

                return response()->json(['mensaje' => 'ok']);
            } else {
                return response()->json(['mensaje' => 'ng']);
            }
        } else {
            abort(404);
        }
    }
}
