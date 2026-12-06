<?php

declare(strict_types=1);

namespace App\Http\Controllers\Caja;

use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Caja\MultichequeSaldoSupport;
use App\Support\Reportes\DompdfListadoSupport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

class MultichequeSaldoController extends Controller
{
    public function __construct(
        private readonly EmpresaRepositoryInterface $empresaRepository
    ) {
    }

    public function index(Request $request)
    {
        can('listar-saldo-multicheque');

        $empresa_query = $this->empresaRepository->allFiltrado();
        $filtros = MultichequeSaldoSupport::filtrosDesdeRequest($request->all(), $empresa_query);
        $consultar = (string) $request->input('consultar', '') === '1';
        $resultado = null;

        if ($consultar && $filtros['empresa_id'] > 0) {
            $resultado = MultichequeSaldoSupport::consultar(
                $filtros['empresa_id'],
                $filtros['fecha_desde'],
                $filtros['fecha_hasta']
            );
        }

        $filtrosQuery = array_merge($filtros, $consultar ? ['consultar' => 1] : []);

        return view('caja.multicheque.saldo', compact(
            'empresa_query',
            'filtros',
            'filtrosQuery',
            'consultar',
            'resultado'
        ));
    }

    public function exportar(Request $request, string $formato)
    {
        can('listar-saldo-multicheque');

        ini_set('memory_limit', '512M');
        set_time_limit(120);

        $empresa_query = $this->empresaRepository->allFiltrado();
        $filtros = MultichequeSaldoSupport::filtrosDesdeRequest($request->all(), $empresa_query);
        if ($filtros['empresa_id'] <= 0) {
            return redirect()->route('saldo_multicheque', $filtros)
                ->withErrors(['empresa_id' => 'Indique empresa.']);
        }

        $resultado = MultichequeSaldoSupport::consultar(
            $filtros['empresa_id'],
            $filtros['fecha_desde'],
            $filtros['fecha_hasta']
        );

        $formato = strtoupper($formato);
        if ($formato === 'PDF') {
            $html = View::make('caja.multicheque.saldo_listado', [
                'resultado' => $resultado,
                'filtros' => $filtros,
                'titulo' => 'Saldo Multicheque',
            ])->render();
            $ruta = storage_path('pdf/listados/saldo_multicheque.pdf');
            DompdfListadoSupport::guardarLegalLandscape($html, $ruta, [
                'titulo_corto' => 'Saldo Multicheque',
            ]);

            return response()->download($ruta);
        }

        if (in_array($formato, ['CSV', 'EXCEL'], true)) {
            $lineas = [];
            $lineas[] = ['Fecha', 'Comprobante', 'Detalle', 'Debe', 'Haber', 'Saldo'];
            foreach ($resultado['filas'] as $fila) {
                $lineas[] = [
                    $fila['fecha'],
                    $fila['comprobante'],
                    $fila['detalle'],
                    $fila['debe'] > 0 ? number_format($fila['debe'], 2, '.', '') : '',
                    $fila['haber'] > 0 ? number_format($fila['haber'], 2, '.', '') : '',
                    number_format($fila['saldo'], 2, '.', ''),
                ];
            }
            $lineas[] = [
                '',
                '',
                'Totales',
                number_format($resultado['total_debe'], 2, '.', ''),
                number_format($resultado['total_haber'], 2, '.', ''),
                number_format($resultado['saldo_final'], 2, '.', ''),
            ];

            $csv = '';
            foreach ($lineas as $fila) {
                $csv .= implode(';', array_map(static function ($v) {
                    $v = (string) $v;
                    if (str_contains($v, ';') || str_contains($v, '"')) {
                        return '"'.str_replace('"', '""', $v).'"';
                    }

                    return $v;
                }, $fila))."\n";
            }

            $nombre = $formato === 'EXCEL' ? 'saldo_multicheque.xls' : 'saldo_multicheque.csv';

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$nombre.'"',
            ]);
        }

        return redirect()->route('saldo_multicheque', array_merge($filtros, ['consultar' => 1]));
    }
}
