<?php

namespace App\Http\Controllers\Produccion;

use App\Http\Controllers\Controller;
use App\Models\Produccion\PlanProduccionCatalogo;
use App\Models\Produccion\PlanProduccionColumna;
use App\Services\Produccion\PlanProduccionService;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Produccion\PlanProduccionAnitaSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlanProduccionConfigController extends Controller
{
    public function __construct(private PlanProduccionService $service) {}

    public function index()
    {
        $this->asegurar();
        can('configurar-plan-produccion');
        if (! $this->service->tablasListas()) {
            return view('produccion.planificacion.sin_tablas');
        }

        return view('produccion.planificacion.configuracion', [
            'catalogo' => PlanProduccionCatalogo::query()->orderBy('orden')->get(),
            'columnas' => PlanProduccionColumna::query()->orderBy('orden')->get(),
            'depositos' => implode(', ', PlanProduccionAnitaSupport::depositosConfigurados()),
        ]);
    }

    public function guardar(Request $request)
    {
        $this->asegurar();
        can('configurar-plan-produccion');

        $depositos = trim((string) $request->input('depositos_stock', '1'));
        $existe = DB::table('produccion_plan_parametro')->where('clave', 'depositos_stock')->exists();
        if ($existe) {
            DB::table('produccion_plan_parametro')->where('clave', 'depositos_stock')->update([
                'valor' => $depositos,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('produccion_plan_parametro')->insert([
                'clave' => 'depositos_stock',
                'valor' => $depositos,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ((array) $request->input('col', []) as $id => $datos) {
            $col = PlanProduccionColumna::query()->find((int) $id);
            if (! $col) {
                continue;
            }
            $col->nombre = trim((string) ($datos['nombre'] ?? $col->nombre));
            $col->kg_carro = $this->decimal($datos['kg_carro'] ?? null);
            $col->pct_inyeccion = $this->decimal($datos['pct_inyeccion'] ?? null);
            $col->activo = ! empty($datos['activo']);
            $col->save();
        }

        foreach ((array) $request->input('art', []) as $id => $datos) {
            $art = PlanProduccionCatalogo::query()->find((int) $id);
            if (! $art) {
                continue;
            }
            $art->nombre = trim((string) ($datos['nombre'] ?? $art->nombre));
            $art->columna_codigo = trim((string) ($datos['columna_codigo'] ?? '')) ?: null;
            $art->kg_unidad = $this->decimal($datos['kg_unidad'] ?? null);
            $art->abre_calculo = ! empty($datos['abre_calculo']);
            $art->activo = ! empty($datos['activo']);
            $art->save();
        }

        return redirect()->route('plan_produccion_config')->with('mensaje', 'Configuración guardada.');
    }

    private function decimal(mixed $valor): ?float
    {
        $texto = trim(str_replace(',', '.', (string) $valor));
        if ($texto === '' || ! is_numeric($texto)) {
            return null;
        }

        return (float) $texto;
    }

    private function asegurar(): void
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            abort(404);
        }
    }
}
