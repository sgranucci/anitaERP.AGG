<?php

namespace App\Services\Ventas;

use App\Models\Configuracion\Modeloetiqueta;
use App\Models\Ventas\Cliente;
use App\Repositories\Configuracion\SeteoModeloetiquetaRepositoryInterface;
use App\Repositories\Configuracion\SeteosalidaRepositoryInterface;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Configuracion\SeteoSalidaProgramaSupport;
use App\Support\Ventas\ClienteEtiquetaBierzoSupport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ClienteEtiquetaBierzoImpresionService
{
    public function __construct(
        private SeteoModeloetiquetaRepositoryInterface $seteoModeloetiquetaRepository,
        private SeteosalidaRepositoryInterface $seteoSalidaRepository,
    ) {
    }

    /**
     * @return array{ok:bool,mensaje:string,errores:list<string>}
     */
    public function imprimir(int $clienteId, int $cantidad, int $villa): array
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return $this->fail('La etiqueta de cliente Zebra solo aplica en El Bierzo.');
        }

        if ($cantidad < 1 || $cantidad > ClienteEtiquetaBierzoSupport::MAX_ETIQUETAS) {
            return $this->fail(
                'Indique una cantidad válida de etiquetas (1 a '.ClienteEtiquetaBierzoSupport::MAX_ETIQUETAS.').'
            );
        }

        $cliente = Cliente::query()
            ->with(['localidades:id,nombre', 'provincias:id,nombre'])
            ->find($clienteId);

        if (! $cliente) {
            return $this->fail('Cliente inexistente.');
        }

        $plantilla = $this->resolverPlantilla();
        if ($plantilla === null || trim($plantilla) === '') {
            return $this->fail(
                'No hay modelo de etiqueta configurado. Use «Configura etiqueta» o cree el modelo en Formatos de etiquetas.'
            );
        }

        $etiquetaUna = ClienteEtiquetaBierzoSupport::aplicarPlantilla($plantilla, $cliente, $villa);
        $payload = str_repeat($etiquetaUna, $cantidad);

        $usuarioId = (int) Auth::id();
        $seteoSalida = $this->seteoSalidaRepository->buscaSeteo(
            $usuarioId,
            SeteoSalidaProgramaSupport::VENTAS_CLIENTE_ETIQUETA
        );

        if (! $seteoSalida || ! $seteoSalida->salidas) {
            return $this->fail(
                'No hay impresora configurada para etiquetas de cliente. Use «Configura salida» en el listado.'
            );
        }

        $comando = \App\Support\Ventas\NcjetdirectSalidaSupport::normalizarPlantilla(trim((string) $seteoSalida->salidas->comando));
        if ($comando === '' || ! str_contains($comando, '%s')) {
            return $this->fail(
                'El comando de la impresora configurada debe incluir %s (ruta del archivo de etiqueta).'
            );
        }

        $nombreArchivo = 'tmp/eti-cliente-'.Str::random(10).'.txt';
        Storage::disk('local')->put($nombreArchivo, $payload);
        $path = Storage::path($nombreArchivo);

        $exitCode = 0;
        passthru(sprintf($comando, $path), $exitCode);
        Storage::disk('local')->delete($nombreArchivo);

        if ($exitCode !== 0) {
            return $this->fail(
                'No se pudo enviar la etiqueta a la impresora. Verifique la cola CUPS / red y el comando Zebra.'
            );
        }

        $mensaje = $cantidad > 1
            ? 'Se imprimieron '.$cantidad.' etiquetas con éxito.'
            : 'La etiqueta del cliente se imprimió con éxito.';

        return ['ok' => true, 'mensaje' => $mensaje, 'errores' => []];
    }

    private function resolverPlantilla(): ?string
    {
        $usuarioId = (int) Auth::id();
        $seteo = $this->seteoModeloetiquetaRepository->buscaSeteoModeloetiqueta(
            $usuarioId,
            SeteoSalidaProgramaSupport::VENTAS_CLIENTE_ETIQUETA
        );

        if ($seteo && $seteo->modeloetiquetas && (string) $seteo->modeloetiquetas->estado === 'A') {
            return (string) $seteo->modeloetiquetas->codigoetiqueta;
        }

        $fallbacks = Modeloetiqueta::query()
            ->where('estado', 'A')
            ->whereIn('nombre', [
                ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_GRANDE,
                ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_CHICA,
            ])
            ->get(['id', 'nombre', 'codigoetiqueta']);

        $grande = $fallbacks->firstWhere('nombre', ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_GRANDE);
        if ($grande) {
            return (string) $grande->codigoetiqueta;
        }

        $chica = $fallbacks->firstWhere('nombre', ClienteEtiquetaBierzoSupport::MODELO_NOMBRE_CHICA);

        return $chica ? (string) $chica->codigoetiqueta : null;
    }

    /**
     * @return array{ok:bool,mensaje:string,errores:list<string>}
     */
    private function fail(string $mensaje): array
    {
        return ['ok' => false, 'mensaje' => '', 'errores' => [$mensaje]];
    }
}
