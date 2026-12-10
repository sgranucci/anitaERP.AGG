<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Mail\Ventas\VentaCtamovAuditoriaDiariaMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Mail de la auditoría diaria ctamov (ventas:sincronizar-solo-erp-anita en dry-run).
 */
final class VentaCtamovAuditoriaNotificacionService
{
    /**
     * @param  array{
     *   desde: string,
     *   hasta: string,
     *   solo_erp: int,
     *   ctamov_a_grabar: int,
     *   ctamov_revisar: int,
     *   ventas: list<string>
     * }  $informe
     * @return array{enviado: bool, destino?: string, error?: string, omitido?: string}
     */
    public function enviarSiCorresponde(array $informe): array
    {
        $aGrabar = (int) ($informe['ctamov_a_grabar'] ?? 0);
        $revisar = (int) ($informe['ctamov_revisar'] ?? 0);
        $soloErp = (int) ($informe['solo_erp'] ?? 0);
        if ($aGrabar <= 0 && $revisar <= 0 && $soloErp <= 0) {
            return ['enviado' => false, 'omitido' => 'sin_pendientes'];
        }

        $destino = trim((string) config('facturacion.CTAMOV_AUDITORIA_EMAIL', ''));
        if ($destino === '') {
            return ['enviado' => false, 'error' => 'Sin destino (BIERZO_VENTAS_CTAMOV_AUDITORIA_EMAIL)'];
        }

        $throttleMin = max(0, (int) config('facturacion.CTAMOV_AUDITORIA_EMAIL_THROTTLE_MINUTOS', 60));
        $cacheKey = 'ventas_ctamov_auditoria_mail:'.md5(
            ($informe['desde'] ?? '').'|'.($informe['hasta'] ?? '').'|'.$aGrabar.'|'.$revisar.'|'.$soloErp
        );
        if ($throttleMin > 0 && Cache::has($cacheKey)) {
            return ['enviado' => false, 'destino' => $destino, 'omitido' => 'throttle'];
        }

        $destinos = array_values(array_filter(array_map(
            static fn (string $e): string => trim($e),
            preg_split('/[,;]+/', $destino) ?: [],
        )));
        if ($destinos === []) {
            return ['enviado' => false, 'error' => 'Destino vacío tras parsear'];
        }

        try {
            Mail::to($destinos)->send(new VentaCtamovAuditoriaDiariaMail($informe));
            if ($throttleMin > 0) {
                Cache::put($cacheKey, true, now()->addMinutes($throttleMin));
            }
            Log::info('ventas.ctamov_auditoria.mail_ok', [
                'destino' => implode(',', $destinos),
                'desde' => $informe['desde'] ?? null,
                'hasta' => $informe['hasta'] ?? null,
                'ctamov_a_grabar' => $aGrabar,
                'ctamov_revisar' => $revisar,
                'solo_erp' => $soloErp,
            ]);

            return ['enviado' => true, 'destino' => implode(',', $destinos)];
        } catch (\Throwable $e) {
            Log::error('ventas.ctamov_auditoria.mail_fallo', [
                'destino' => implode(',', $destinos),
                'msg' => $e->getMessage(),
            ]);

            return ['enviado' => false, 'destino' => implode(',', $destinos), 'error' => $e->getMessage()];
        }
    }
}
