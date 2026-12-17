<?php

namespace App\Mail\Stock;

use App\Support\Stock\StkmovIntAgrupacionSemanalMailSupport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class StkmovIntAgrupacionSemanalMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $totales
     */
    public function __construct(
        public string $fechaDesde,
        public string $fechaHasta,
        public array $totales,
        public string $excelContenido,
        public string $nombreExcel,
        public string $subtitulo = '',
        public string $perfil = StkmovIntAgrupacionSemanalMailSupport::PERFIL_JUEVES,
        public string $titulo = '',
    ) {
    }

    public function build(): self
    {
        $meta = StkmovIntAgrupacionSemanalMailSupport::metaPerfil($this->perfil);
        $titulo = $this->titulo !== '' ? $this->titulo : $meta['titulo'];
        $desdeTxt = date('d/m/Y', strtotime($this->fechaDesde)) ?: $this->fechaDesde;
        $hastaTxt = date('d/m/Y', strtotime($this->fechaHasta)) ?: $this->fechaHasta;
        $asunto = sprintf('%s (%s al %s)', $meta['asunto_corto'], $desdeTxt, $hastaTxt);

        $mail = $this->subject($asunto)
            ->view('mails.stock.stkmov_int_agrupacion_semanal', [
                'fechaDesde' => $this->fechaDesde,
                'fechaHasta' => $this->fechaHasta,
                'totales' => $this->totales,
                'subtitulo' => $this->subtitulo,
                'perfil' => $meta['perfil'],
                'titulo' => $titulo,
                'etiquetaDesde' => $meta['etiqueta_desde'],
                'etiquetaHasta' => $meta['etiqueta_hasta'],
            ]);

        if ($this->excelContenido !== '') {
            $mail->attachData(
                $this->excelContenido,
                $this->nombreExcel,
                ['mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            );
        }

        return $mail;
    }
}
