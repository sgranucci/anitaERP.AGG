<?php

namespace App\Mail\Stock;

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
    ) {
    }

    public function build(): self
    {
        $desdeTxt = date('d/m/Y', strtotime($this->fechaDesde)) ?: $this->fechaDesde;
        $hastaTxt = date('d/m/Y', strtotime($this->fechaHasta)) ?: $this->fechaHasta;
        $asunto = sprintf(
            'INFORME SEMANAL — Kilos vendidos totales por agrupación (%s al %s)',
            $desdeTxt,
            $hastaTxt
        );

        $mail = $this->subject($asunto)
            ->view('mails.stock.stkmov_int_agrupacion_semanal');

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
