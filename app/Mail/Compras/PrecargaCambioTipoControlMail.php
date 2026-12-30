<?php

namespace App\Mail\Compras;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PrecargaCambioTipoControlMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  array<string, mixed>  $informe */
    public function __construct(
        public array $informe,
        public string $asunto,
        public string $titulo,
        public string $introduccion,
        public bool $conLinks = true,
    ) {}

    public function build(): self
    {
        return $this->subject($this->asunto)->view('mails.compras.precarga_cambio_tipo_control');
    }
}
