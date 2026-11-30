<?php

namespace App\Services\Sueldos;

use App\Models\Sueldos\Liquidacion_Recibo_Sueldos;
use App\Models\Sueldos\Liquidacion_Sueldos;
use App\Support\Sueldos\LiquidacionConfidencialSeguridadSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Jurosh\PDFMerge\PDFMerger;

/**
 * Emite PDF Anexo III de un conjunto de recibos (toda una corrida o un listado),
 * con opción multiempresa.
 */
class ReciboLotePdfService
{
    private const CHUNK = 20;

    public function __construct(
        private ReciboAnexoIIIArmadorService $armador,
        private ReciboMultiempresaService $multi,
    ) {}

    /**
     * PDF de toda la corrida.
     *
     * @return array{ruta:string,nombre:string}
     */
    public function generar(Liquidacion_Sueldos $liq, bool $multiempresa): array
    {
        LiquidacionConfidencialSeguridadSupport::assertLiquidacionVisible($liq);

        $query = Liquidacion_Recibo_Sueldos::query()
            ->where('liquidacion_id', $liq->id)
            ->with(['detalles', 'empleado', 'liquidacion.empresa'])
            ->orderBy('numero_recibo')
            ->orderBy('id');
        LiquidacionConfidencialSeguridadSupport::aplicarVisibilidadRecibos($query);

        return $this->generarDesdeRecibos(
            $query->get(),
            $multiempresa,
            'recibos_corrida_'.$liq->numero,
            $liq
        );
    }

    /**
     * PDF de una lista de recibos (puede abarcar varias corridas).
     * Quien llame debe haber aplicado antes la visibilidad y las empresas permitidas.
     *
     * @param  Collection<int, Liquidacion_Recibo_Sueldos>  $recibos
     * @return array{ruta:string,nombre:string}
     */
    public function generarDesdeRecibos(
        Collection $recibos,
        bool $multiempresa,
        string $nombreBase,
        ?Liquidacion_Sueldos $liq = null,
    ): array {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        if ($recibos->isEmpty()) {
            throw new \RuntimeException('No hay recibos visibles para emitir.');
        }

        $liqRef = $liq ?? $recibos->first()->liquidacion;
        $recibo = $recibos->first();

        $cadenas = $this->multi->cadenasPorRecibos($recibos, $multiempresa);
        $todos = $cadenas->flatten(1)->unique('id')->values();
        $dtos = $this->armador->armarMuchos($todos);

        $dir = storage_path('pdf/recibos_lote');
        File::ensureDirectoryExists($dir);
        // Alineado con storage/pdf/*: grupo www-data y escritura compartida.
        @chmod($dir, 02775);
        $stamp = ($liqRef->id ?? 0).'_'.date('YmdHis').'_'.bin2hex(random_bytes(3));
        $partes = [];
        $bloquesFlat = [];

        foreach ($cadenas as $cadena) {
            foreach ($cadena as $idx => $rec) {
                $datos = $dtos->get($rec->id) ?? $this->armador->armar($rec);
                $datos['modo_preview'] = false;
                $datos['multiempresa_activo'] = $multiempresa && $cadena->count() > 1;
                $datos['multiempresa_indice'] = $idx + 1;
                $datos['multiempresa_total'] = $cadena->count();
                $bloquesFlat[] = $datos;
            }
        }

        $nombre = $nombreBase.($multiempresa ? '_multi' : '').'.pdf';

        try {
            foreach (array_chunk($bloquesFlat, self::CHUNK) as $i => $chunk) {
                $pdf = \App::make('dompdf.wrapper');
                $pdf->loadView('sueldos.liquidacion.recibo_anexo_iii_cadena', [
                    'bloques' => $chunk,
                    'es_pdf' => true,
                    'liq' => $liqRef,
                    'recibo' => $recibo,
                    'multiempresa' => $multiempresa,
                ])->setPaper('a4', 'portrait');

                $rutaParte = $dir.'/parte_'.$stamp.'_'.$i.'.pdf';
                file_put_contents($rutaParte, $pdf->output());
                $partes[] = $rutaParte;
            }

            $rutaFinal = $dir.'/'.$stamp.'_'.$nombre;

            if (count($partes) === 1) {
                rename($partes[0], $rutaFinal);
                $partes = [];
            } else {
                $merger = new PDFMerger;
                foreach ($partes as $p) {
                    $merger->addPDF($p, 'all', 'vertical');
                }
                $merger->merge('file', $rutaFinal);
            }

            return ['ruta' => $rutaFinal, 'nombre' => $nombre];
        } finally {
            foreach ($partes as $p) {
                if (is_file($p)) {
                    @unlink($p);
                }
            }
        }
    }
}
