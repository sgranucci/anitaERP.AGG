<?php

namespace App\Mail\Contable;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class ProrrateoCcControlDiarioMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  array<string, mixed>  $informe */
    public function __construct(public array $informe) {}

    public function build(): self
    {
        $fecha = (string) ($this->informe['fecha_calendario'] ?? '');
        $n = (int) ($this->informe['total'] ?? 0);
        $nuevos = (int) ($this->informe['nuevos'] ?? 0);
        $estado = $n > 0 ? 'ALERTA ('.$n.', '.$nuevos.' nuevos)' : 'OK';

        return $this->subject(sprintf(
            '[%s] Prorrateo CC colapsado — %s — %s',
            config('app.name', 'anitaERP'),
            $fecha,
            $estado,
        ))->view('mails.contable.prorrateo_cc_control_diario');
    }
}
