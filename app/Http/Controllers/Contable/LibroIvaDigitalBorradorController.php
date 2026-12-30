<?php

namespace App\Http\Controllers\Contable;

use App\Http\Controllers\Controller;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalBorradorService;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalBorradorAlertasSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaPeriodoPresentadoSupport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

class LibroIvaDigitalBorradorController extends Controller
{
    public function __construct(
        private readonly LibroIvaDigitalBorradorService $borradorService,
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {
    }

    public function corregir(Request $request): RedirectResponse
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $reglas = ['motivo' => ['required', 'string', 'min:5', 'max:500']];
        foreach (LibroIvaDigitalBorradorService::CAMPOS_CORREGIBLES as $campo) {
            $reglas['valores.'.$campo] = ['nullable', 'numeric'];
            $reglas['anteriores.'.$campo] = ['nullable', 'string', 'max:60'];
        }
        $datos = $request->validate($reglas);

        $borrador = $this->borradorService->obtenerOCrearBorrador($empresaId, $anio, $mes);
        if ($borrador->estado !== LibroIvaDigitalBorradorService::ESTADO_BORRADOR) {
            return $this->volver($empresaId, $anio, $mes, 'errores', 'El período no está en Borrador: reabralo para corregir datos.');
        }

        $correcciones = json_decode((string) ($borrador->correcciones ?? ''), true) ?: [];
        $cambios = 0;
        foreach (LibroIvaDigitalBorradorService::CAMPOS_CORREGIBLES as $campo) {
            $crudo = $datos['valores'][$campo] ?? null;
            $nuevo = $crudo === null || $crudo === '' ? null : (float) $crudo;
            $actual = isset($correcciones[$campo]) ? (float) $correcciones[$campo] : null;
            $anterior = (string) ($datos['anteriores'][$campo] ?? '');
            $sinCambio = $nuevo === null
                ? $actual === null
                : ($actual !== null ? abs($nuevo - $actual) < 1e-12 : (string) $nuevo === $anterior || abs($nuevo - (float) $anterior) < 1e-12);
            if ($sinCambio) {
                continue;
            }
            if ($nuevo === null) {
                unset($correcciones[$campo]);
            } else {
                $correcciones[$campo] = $nuevo;
            }
            $this->borradorService->registrarHistorial(
                (int) $borrador->id,
                'corregir',
                $campo,
                $anterior,
                $nuevo === null ? 'calculado' : (string) $nuevo,
                $datos['motivo'],
            );
            $cambios++;
        }

        if ($cambios === 0) {
            return $this->volver($empresaId, $anio, $mes, 'errores', 'No hay cambios para guardar en los datos del mes.');
        }

        DB::table('libro_iva_borrador_periodo')->where('id', $borrador->id)->update([
            'correcciones' => json_encode((object) $correcciones),
            'updated_at' => now(),
        ]);

        return $this->volver($empresaId, $anio, $mes, 'mensaje', "Datos del mes guardados ({$cambios} cambio(s)).");
    }

    public function aprobarAlerta(Request $request): RedirectResponse
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $datos = $request->validate([
            'claves' => ['required', 'array', 'min:1'],
            'claves.*' => ['string', 'max:140'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $borrador = $this->borradorService->obtenerOCrearBorrador($empresaId, $anio, $mes);
        if ($borrador->estado !== LibroIvaDigitalBorradorService::ESTADO_BORRADOR) {
            return $this->volver($empresaId, $anio, $mes, 'errores', 'El período no está en Borrador.');
        }

        foreach ($datos['claves'] as $clave) {
            [$codigo, $referencia] = array_pad(explode('|', $clave, 2), 2, '');
            DB::table('libro_iva_alerta_aprobada')->updateOrInsert(
                ['empresa_id' => $empresaId, 'anio' => $anio, 'mes' => $mes, 'codigo' => $codigo, 'referencia' => $referencia],
                ['motivo' => $datos['motivo'], 'usuario_id' => auth()->id(), 'updated_at' => now(), 'created_at' => now()],
            );
            $this->borradorService->registrarHistorial((int) $borrador->id, 'aprobar_alerta', $codigo, null, $referencia, $datos['motivo']);
        }

        return $this->volver($empresaId, $anio, $mes, 'mensaje', count($datos['claves']).' alerta(s) aprobada(s).');
    }

    public function confirmar(Request $request): RedirectResponse
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $this->prepararRuntime();

        $borrador = $this->borradorService->obtenerOCrearBorrador($empresaId, $anio, $mes);
        if ($borrador->estado !== LibroIvaDigitalBorradorService::ESTADO_BORRADOR) {
            return $this->volver($empresaId, $anio, $mes, 'errores', 'El período ya está confirmado.');
        }

        $calculado = $this->borradorService->calcular($empresaId, $anio, $mes, $this->opciones($request));
        $pendientes = LibroIvaDigitalBorradorAlertasSupport::pendientes($calculado['calculo']['alertas']);
        if ($pendientes > 0) {
            return $this->volver($empresaId, $anio, $mes, 'errores', "No se puede confirmar: hay {$pendientes} error(es) o alerta(s) sin aprobar en el bloque A.");
        }

        $config = $this->borradorService->config($empresaId);
        $nombre = $this->borradorService->nombreZip($config['codigo_corto'], $anio, $mes, LibroIvaDigitalBorradorService::ESTADO_CONFIRMADO);
        $ruta = $this->borradorService->rutaZipGuardado($empresaId, $anio, $mes, $nombre);
        $this->borradorService->crearZip($calculado['archivos'], $ruta);

        DB::table('libro_iva_borrador_periodo')->where('id', $borrador->id)->update([
            'estado' => LibroIvaDigitalBorradorService::ESTADO_CONFIRMADO,
            'calculo' => json_encode($calculado['calculo']),
            'zip_ruta' => $ruta,
            'zip_nombre' => $nombre,
            'confirmado_en' => now(),
            'confirmado_por' => auth()->id(),
            'updated_at' => now(),
        ]);
        $this->borradorService->registrarHistorial((int) $borrador->id, 'confirmar');

        return $this->volver($empresaId, $anio, $mes, 'mensaje', 'Período confirmado. Ya podés descargar el ZIP definitivo.');
    }

    public function reabrir(Request $request): RedirectResponse
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']]);

        $borrador = $this->borradorService->borrador($empresaId, $anio, $mes);
        if ($borrador === null || $borrador->estado === LibroIvaDigitalBorradorService::ESTADO_BORRADOR) {
            return $this->volver($empresaId, $anio, $mes, 'errores', 'El período ya está en Borrador.');
        }

        $estadoAnterior = (string) $borrador->estado;
        DB::table('libro_iva_borrador_periodo')->where('id', $borrador->id)->update([
            'estado' => LibroIvaDigitalBorradorService::ESTADO_BORRADOR,
            'calculo' => null,
            'zip_ruta' => null,
            'zip_nombre' => null,
            'updated_at' => now(),
        ]);
        $this->borradorService->registrarHistorial((int) $borrador->id, 'reabrir', 'estado', $estadoAnterior, LibroIvaDigitalBorradorService::ESTADO_BORRADOR, $datos['motivo']);
        if ($estadoAnterior === LibroIvaDigitalBorradorService::ESTADO_PRESENTADO) {
            Log::warning('libro_iva_digital.reabrir_presentado', [
                'empresa_id' => $empresaId,
                'periodo' => sprintf('%04d-%02d', $anio, $mes),
                'usuario_id' => auth()->id(),
                'motivo' => $datos['motivo'],
            ]);
            LibroIvaPeriodoPresentadoSupport::notificarReapertura($empresaId, $anio, $mes, $datos['motivo'], auth()->id());
        }

        return $this->volver($empresaId, $anio, $mes, 'mensaje', 'Período reabierto en Borrador.');
    }

    public function vincular(Request $request): RedirectResponse
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $datos = $request->validate([
            'asiento_id' => ['required', 'integer', 'min:1'],
            'comprobante_proveedor_id' => ['required', 'integer', 'min:1'],
        ]);

        $asiento = DB::table('asiento')->where('id', $datos['asiento_id'])->where('empresa_id', $empresaId)->first(['id', 'numeroasiento']);
        $comprobante = DB::table('comprobante_proveedor')->where('id', $datos['comprobante_proveedor_id'])->where('empresa_id', $empresaId)->first(['id', 'sucursal', 'numerocomprobante']);
        if ($asiento === null || $comprobante === null) {
            return $this->volver($empresaId, $anio, $mes, 'errores', 'El asiento o el comprobante no son de esta empresa.');
        }
        DB::table('libro_iva_vinculo')->updateOrInsert(
            ['asiento_id' => $asiento->id, 'comprobante_proveedor_id' => $comprobante->id],
            ['empresa_id' => $empresaId, 'usuario_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]
        );
        $borrador = $this->borradorService->borrador($empresaId, $anio, $mes);
        if ($borrador !== null) {
            $this->borradorService->registrarHistorial((int) $borrador->id, 'vincular', 'asiento '.$asiento->numeroasiento, null,
                sprintf('%04d-%08d', (int) $comprobante->sucursal, (int) $comprobante->numerocomprobante));
        }

        return $this->volver($empresaId, $anio, $mes, 'mensaje', 'Asiento '.$asiento->numeroasiento.' vinculado. Recalculá para ver el bloque A actualizado.');
    }

    public function marcarPresentado(Request $request): RedirectResponse
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $datos = $request->validate([
            'fecha_presentacion_arca' => ['required', 'date'],
            'transaccion_arca' => ['required', 'string', 'max:40'],
        ]);

        $borrador = $this->borradorService->borrador($empresaId, $anio, $mes);
        if ($borrador === null || $borrador->estado !== LibroIvaDigitalBorradorService::ESTADO_CONFIRMADO) {
            return $this->volver($empresaId, $anio, $mes, 'errores', 'Solo se puede marcar como presentado un período confirmado.');
        }

        DB::table('libro_iva_borrador_periodo')->where('id', $borrador->id)->update([
            'estado' => LibroIvaDigitalBorradorService::ESTADO_PRESENTADO,
            'fecha_presentacion_arca' => $datos['fecha_presentacion_arca'],
            'transaccion_arca' => $datos['transaccion_arca'],
            'presentado_en' => now(),
            'presentado_por' => auth()->id(),
            'updated_at' => now(),
        ]);
        $this->borradorService->registrarHistorial((int) $borrador->id, 'presentar', 'transaccion_arca', null, $datos['transaccion_arca']);

        return $this->volver($empresaId, $anio, $mes, 'mensaje', 'Período marcado como presentado.');
    }

    public function descargarZip(Request $request): BinaryFileResponse|RedirectResponse
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $this->prepararRuntime();

        $borrador = $this->borradorService->borrador($empresaId, $anio, $mes);
        if ($borrador !== null && $borrador->estado !== LibroIvaDigitalBorradorService::ESTADO_BORRADOR) {
            if (empty($borrador->zip_ruta) || ! is_file((string) $borrador->zip_ruta)) {
                abort(404, 'No se encontró el ZIP guardado del período confirmado.');
            }

            return response()->download((string) $borrador->zip_ruta, (string) $borrador->zip_nombre);
        }

        $calculado = $this->borradorService->calcular($empresaId, $anio, $mes, $this->opciones($request));
        $aviso = $this->avisoErroresSinConfirmar($request, $calculado['calculo']['alertas']);
        if ($aviso !== null) {
            return $this->volver($empresaId, $anio, $mes, 'errores', $aviso);
        }

        $config = $this->borradorService->config($empresaId);
        $nombre = $this->borradorService->nombreZip($config['codigo_corto'], $anio, $mes, LibroIvaDigitalBorradorService::ESTADO_BORRADOR);
        $ruta = storage_path('app/tmp/'.bin2hex(random_bytes(8)).'_'.$nombre);
        $this->borradorService->crearZip($calculado['archivos'], $ruta);

        return response()->download($ruta, $nombre)->deleteFileAfterSend(true);
    }

    public function descargarArchivo(Request $request): Response
    {
        can('exportar-libro-iva-digital');
        [$empresaId, $anio, $mes] = $this->periodo($request);
        $ruta = (string) $request->query('ruta', '');
        $this->prepararRuntime();

        $borrador = $this->borradorService->borrador($empresaId, $anio, $mes);
        if ($borrador !== null && $borrador->estado !== LibroIvaDigitalBorradorService::ESTADO_BORRADOR) {
            $zip = new ZipArchive();
            if (empty($borrador->zip_ruta) || $zip->open((string) $borrador->zip_ruta) !== true) {
                abort(404, 'No se encontró el ZIP guardado del período confirmado.');
            }
            $contenido = $zip->getFromName($ruta);
            $zip->close();
        } else {
            $calculado = $this->borradorService->calcular($empresaId, $anio, $mes, $this->opciones($request));
            $aviso = $this->avisoErroresSinConfirmar($request, $calculado['calculo']['alertas']);
            if ($aviso !== null) {
                return $this->volver($empresaId, $anio, $mes, 'errores', $aviso);
            }
            $contenido = $calculado['archivos'][$ruta] ?? false;
        }
        if ($contenido === false) {
            abort(404, 'Archivo inexistente.');
        }

        return response($contenido, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.basename($ruta).'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Los errores no impiden descargar, pero hay que haber confirmado esa cantidad en la pantalla.
     * Cada descarga recalcula: si aparecieron más errores que los confirmados, se vuelve a avisar.
     *
     * @param  list<array<string, mixed>>  $alertas
     */
    private function avisoErroresSinConfirmar(Request $request, array $alertas): ?string
    {
        $errores = LibroIvaDigitalBorradorAlertasSupport::errores($alertas);
        if ($errores === 0) {
            return null;
        }
        if ($request->integer('errores_confirmados') < $errores) {
            return "No se descargó: ahora hay {$errores} error(es) en el bloque A. Revisalos y volvé a descargar para confirmar.";
        }
        Log::info('libro_iva_digital.descarga_con_errores', [
            'empresa_id' => (int) $request->input('empresa_id'),
            'periodo' => sprintf('%04d-%02d', (int) $request->input('anio'), (int) $request->input('mes')),
            'errores' => $errores,
            'usuario_id' => auth()->id(),
        ]);

        return null;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function periodo(Request $request): array
    {
        $empresaId = (int) $request->input('empresa_id');
        $anio = (int) $request->input('anio');
        $mes = (int) $request->input('mes');
        $permitidas = $this->empresaRepository->allFiltrado()->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($empresaId <= 0 || ! in_array($empresaId, $permitidas, true) || $anio < 2000 || $anio > 2100 || $mes < 1 || $mes > 12) {
            abort(422, 'Empresa o período inválido.');
        }
        $config = $this->borradorService->config($empresaId);
        if ($config === null || ! $config['activo']) {
            abort(422, 'La solapa Borrador no está activa para esta empresa.');
        }

        return [$empresaId, $anio, $mes];
    }

    /**
     * @return array<string, bool>
     */
    private function opciones(Request $request): array
    {
        return [
            'por_fecha_jornada' => $request->boolean('por_fecha_jornada', true),
            'completar_compras_anita' => $request->boolean('completar_compras_anita', true),
            'completar_fsl_anita' => $request->boolean('completar_fsl_anita', true),
            'compras_fecha_iva' => $request->boolean('compras_fecha_iva'),
        ];
    }

    private function volver(int $empresaId, int $anio, int $mes, string $tipo, string $texto): RedirectResponse
    {
        return redirect()
            ->route('libro_iva_digital', [
                'empresa_id' => $empresaId,
                'anio' => $anio,
                'mes' => $mes,
                'mostrado' => 1,
                'tab' => 'borrador',
            ] + array_map(fn ($v) => $v ? 1 : 0, $this->opciones(request())))
            ->with($tipo, $tipo === 'errores' ? [$texto] : $texto);
    }

    private function prepararRuntime(): void
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');
    }
}
