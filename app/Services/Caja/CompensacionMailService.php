<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Mail\Caja\CompensacionPosteadaMail;
use App\Models\Caja\Compensacion;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Configuracion\EmpresaLogoArchivo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class CompensacionMailService
{
    public function enviarSiCorresponde(Compensacion $cmp): void
    {
        if ($cmp->estado !== Compensacion::ESTADO_POSTEADA) {
            return;
        }

        $cfg = CompensacionConfigSupport::configParaEmpresa((int) $cmp->empresa_id);
        if (! (bool) $cfg->mail_activo) {
            return;
        }

        $cmp->loadMissing(['cliente', 'proveedor', 'moneda', 'empresa', 'asiento']);
        $destinos = $this->destinatarios($cmp);
        if ($destinos === []) {
            return;
        }

        try {
            $pdf = $this->contenidoPdf($cmp);
            Mail::to($destinos)->send(new CompensacionPosteadaMail(
                $cmp,
                $cmp->numeroFormateado().'.pdf',
                $pdf,
            ));
        } catch (Throwable $e) {
            Log::warning('compensacion.mail.fallo', [
                'compensacion_id' => $cmp->id,
                'mensaje' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function destinatarios(Compensacion $cmp): array
    {
        $mails = CompensacionConfigSupport::mailsActivos((int) $cmp->empresa_id)
            ->pluck('email')
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->all();

        foreach ([
            $cmp->cliente->email ?? null,
            $cmp->proveedor->email ?? null,
        ] as $extra) {
            $e = strtolower(trim((string) $extra));
            if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                $mails[] = $e;
            }
        }

        return array_values(array_unique($mails));
    }

    private function contenidoPdf(Compensacion $cmp): string
    {
        $cmp->setAttribute('nombreempresa', $cmp->empresa->nombre ?? '');
        $logos = EmpresaLogoArchivo::logosCabeceraDesdeColeccion(collect([$cmp]));

        return Pdf::loadView('caja.compensacion.comprobante', [
            'data' => $cmp,
            'logosCabecera' => $logos,
        ])->setPaper('a4')->output();
    }
}
