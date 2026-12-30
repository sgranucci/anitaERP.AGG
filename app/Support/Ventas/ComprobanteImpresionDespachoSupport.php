<?php

namespace App\Support\Ventas;

use App\Models\Configuracion\Salida;
use App\Support\Configuracion\SalidaImpresionFallbackSupport;
use Symfony\Component\Process\Process;

final class ComprobanteImpresionDespachoSupport
{
    /**
     * Hoja que bin/imprimir-pedido.sh pide a CUPS. Toda salida que use ese script tiene que
     * recibirla: sin las excepciones por cola, una impresora cargada con Letter retiene el trabajo A4.
     *
     * @return array<string, string>
     */
    public static function variablesEntornoPapel(): array
    {
        $variables = [];
        $media = trim((string) config('impresion_comprobante.papel_media', 'A4'));
        if ($media !== '') {
            $variables['IMPRESION_PAPEL_MEDIA'] = $media;
        }
        $mediaColas = trim((string) config('impresion_comprobante.papel_media_colas', ''));
        if ($mediaColas !== '') {
            $variables['IMPRESION_PAPEL_MEDIA_COLAS'] = $mediaColas;
        }

        return $variables;
    }

    /**
     * @param  array{
     *   cuit?: string|null,
     *   codigo?: string|null,
     *   fecha?: string|null,
     *   nombre?: string|null,
     *   formulario?: string|null
     * }|null  $metaNas  Metadatos solo para copia ARCHIVO (no altera el PDF de papel).
     * @return array{ok: bool, mensaje: string, medio: string}
     */
    public static function despachar(
        string $rutaPdf,
        ?Salida $salida,
        ?string $destinoNas = null,
        ?array $metaNas = null,
    ): array {
        if (! is_file($rutaPdf)) {
            return ['ok' => false, 'mensaje' => 'PDF inexistente: '.$rutaPdf, 'medio' => 'IMPRESORA'];
        }

        if ($salida === null) {
            return ['ok' => false, 'mensaje' => 'Sin salida configurada para esta copia', 'medio' => 'IMPRESORA'];
        }

        $comandoPlantilla = NcjetdirectSalidaSupport::normalizarPlantilla(trim((string) $salida->comando));
        $esArchivo = ComprobanteImpresionNasPathSupport::esSalidaArchivo($comandoPlantilla);
        $medio = $esArchivo ? 'ARCHIVO' : 'IMPRESORA';

        if ($esArchivo) {
            if (! ComprobanteImpresionNasPathSupport::nasMontado()) {
                return ['ok' => false, 'mensaje' => 'NAS no montado ('.$destinoNas.')', 'medio' => $medio];
            }
            if ($destinoNas === null || $destinoNas === '') {
                return ['ok' => false, 'mensaje' => 'Destino NAS vacío', 'medio' => $medio];
            }
        }

        if (! SalidaImpresionFallbackSupport::comandoPdfCompatible($salida)) {
            $marcadores = SalidaImpresionFallbackSupport::cantidadMarcadoresSprintf($comandoPlantilla);

            return [
                'ok' => false,
                'mensaje' => $marcadores === 0
                    ? 'El comando de la salida debe incluir un %s (ruta del PDF)'
                    : 'La salida «'.$salida->nombre.'» no sirve para facturas/PDF: su comando tiene '
                        .$marcadores.' marcadores %s (emisión OT). Configurá «Mi impresora» con una salida de un solo %s.',
                'medio' => $medio,
            ];
        }

        $rutaParaComando = $rutaPdf;
        $temporalNas = null;
        if ($esArchivo) {
            try {
                $temporalNas = ComprobanteImpresionNasPdfMetadataSupport::prepararCopiaConMetadatos(
                    $rutaPdf,
                    $metaNas ?? self::metaDesdeDestinoNas($destinoNas)
                );
                $rutaParaComando = $temporalNas;
            } catch (\Throwable $e) {
                report($e);

                return [
                    'ok' => false,
                    'mensaje' => 'No se pudieron aplicar metadatos al PDF NAS: '.$e->getMessage(),
                    'medio' => $medio,
                ];
            }
        }

        try {
            $comando = sprintf($comandoPlantilla, $rutaParaComando);
        } catch (\ArgumentCountError|\ValueError $e) {
            self::borrarTemporal($temporalNas);

            return [
                'ok' => false,
                'mensaje' => 'Comando de salida incompatible con PDF: '.$e->getMessage(),
                'medio' => $medio,
            ];
        }

        if ($destinoNas !== null && $destinoNas !== '') {
            $comando = 'IMPRESION_NAS_DESTINO='.escapeshellarg($destinoNas).' '.$comando;
        }
        foreach (self::variablesEntornoPapel() as $variable => $valor) {
            $comando = $variable.'='.escapeshellarg($valor).' '.$comando;
        }
        $process = Process::fromShellCommandline($comando);
        $process->setTimeout(60);
        $process->run();

        self::borrarTemporal($temporalNas);

        if ($process->isSuccessful()) {
            return ['ok' => true, 'mensaje' => $esArchivo ? 'Archivado en NAS' : 'Enviado a '.$salida->nombre, 'medio' => $medio];
        }

        $detalle = trim($process->getErrorOutput());
        if ($detalle === '') {
            $detalle = trim($process->getOutput());
        }

        return [
            'ok' => false,
            'mensaje' => $detalle !== '' ? $detalle : 'Falló el comando de '.$salida->nombre,
            'medio' => $medio,
        ];
    }

    /**
     * @return array{cuit: ?string, codigo: ?string, fecha: ?string, nombre: ?string}
     */
    private static function metaDesdeDestinoNas(?string $destinoNas): array
    {
        if ($destinoNas === null || $destinoNas === '') {
            return ['cuit' => null, 'codigo' => null, 'fecha' => null, 'nombre' => null];
        }
        $parseado = ComprobanteImpresionNasPathSupport::parsearNombreArchivo(basename($destinoNas));
        if ($parseado === null) {
            return ['cuit' => null, 'codigo' => null, 'fecha' => null, 'nombre' => null];
        }

        return [
            'cuit' => $parseado['cuit'],
            'codigo' => $parseado['codigo'],
            'fecha' => $parseado['fecha'],
            'nombre' => $parseado['nombre'],
        ];
    }

    private static function borrarTemporal(?string $ruta): void
    {
        if ($ruta !== null && $ruta !== '' && is_file($ruta)) {
            @unlink($ruta);
        }
    }
}
