<?php

declare(strict_types=1);

namespace App\Mail\Caja;

use App\Models\Caja\Compensacion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class CompensacionPosteadaMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Compensacion $compensacion,
        public string $nombreArchivo,
        public string $contenidoPdf,
    ) {
        $this->subject('Compensación '.$compensacion->numeroFormateado());
    }

    public function build(): self
    {
        return $this->view('mails.caja.compensacion_posteada', [
            'cmp' => $this->compensacion,
        ])->attachData($this->contenidoPdf, $this->nombreArchivo, [
            'mime' => 'application/pdf',
        ]);
    }
}
