<?php

namespace App\Http\Controllers\Sueldos;

use App\Http\Controllers\Controller;
use App\Services\Sueldos\VacacionRealExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VacacionRealExcelImportController extends Controller
{
    private const SESSION_ARCHIVO = 'vacaciones_reales_excel';

    public function __construct(private VacacionRealExcelImportService $importacion)
    {
    }

    public function index()
    {
        can('importar-vacaciones-reales-sueldos');

        return view('sueldos.vacacion.importar_reales', [
            'resultado' => session('vacaciones_reales_preview'),
            'puedeConfirmar' => session(self::SESSION_ARCHIVO) !== null,
        ]);
    }

    public function previsualizar(Request $request)
    {
        can('importar-vacaciones-reales-sueldos');

        $request->validate([
            'archivo' => 'required|file|mimes:xlsx,xls|max:10240',
        ]);

        $this->olvidarArchivoPrevio();
        $nombre = Str::uuid()->toString().'.'.$request->file('archivo')->getClientOriginalExtension();
        $ruta = $request->file('archivo')->storeAs('sueldos/vacaciones-reales', $nombre);
        session([self::SESSION_ARCHIVO => $ruta]);

        $resultado = $this->importacion->importar(Storage::path($ruta), true, $this->usuarioId());
        session(['vacaciones_reales_preview' => $resultado]);

        return redirect()
            ->route('importar_vacaciones_reales_sueldos')
            ->with('mensaje-aviso', 'Previsualización. Todavía no se grabó nada en los legajos.');
    }

    public function confirmar(Request $request)
    {
        can('importar-vacaciones-reales-sueldos');

        $ruta = session(self::SESSION_ARCHIVO);
        if (! is_string($ruta) || $ruta === '' || ! Storage::exists($ruta)) {
            return redirect()
                ->route('importar_vacaciones_reales_sueldos')
                ->with('mensaje-error', 'Volvé a elegir el Excel: la previsualización ya no está disponible.');
        }

        $resultado = $this->importacion->importar(Storage::path($ruta), false, $this->usuarioId());
        $this->olvidarArchivoPrevio();
        session()->forget('vacaciones_reales_preview');

        if (! empty($resultado['bloqueado']) || (int) ($resultado['importadas'] ?? 0) === 0) {
            return redirect()
                ->route('importar_vacaciones_reales_sueldos')
                ->with('mensaje-error', implode(' ', $resultado['errores']))
                ->with('vacaciones_reales_preview', $resultado);
        }

        return redirect()
            ->route('importar_vacaciones_reales_sueldos')
            ->with('mensaje', sprintf(
                'Se cargaron %d tramos planificados. Se reemplazaron %d planificadas previas de Anita o de una importación anterior.',
                (int) $resultado['importadas'],
                (int) $resultado['reemplazar']
            ))
            ->with('vacaciones_reales_preview', $resultado);
    }

    private function olvidarArchivoPrevio(): void
    {
        $anterior = session(self::SESSION_ARCHIVO);
        if (is_string($anterior) && $anterior !== '' && Storage::exists($anterior)) {
            Storage::delete($anterior);
        }
        session()->forget(self::SESSION_ARCHIVO);
    }

    private function usuarioId(): ?int
    {
        $id = auth()->id();

        return $id ? (int) $id : null;
    }
}
