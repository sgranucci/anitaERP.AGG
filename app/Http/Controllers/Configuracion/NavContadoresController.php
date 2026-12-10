<?php

namespace App\Http\Controllers\Configuracion;

use App\Http\Controllers\Controller;
use App\Services\Configuracion\AnitaNotificacionService;
use App\Services\Configuracion\UserTaskBandejaService;
use App\Services\Ticket\TicketBandejaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Schema;

/**
 * Un solo poll del header: notificaciones + aprobaciones + tickets.
 */
class NavContadoresController extends Controller
{
    public function __invoke(
        AnitaNotificacionService $notificaciones,
        UserTaskBandejaService $aprobaciones,
        TicketBandejaService $tickets,
    ): JsonResponse {
        $usuarioId = (int) (auth()->id() ?? 0);

        $unread = 0;
        try {
            if ($usuarioId > 0 && Schema::hasTable('anita_notificacion')) {
                $unread = $notificaciones->contarNoLeidas($usuarioId);
            }
        } catch (\Throwable) {
            $unread = 0;
        }

        $aprobCount = 0;
        try {
            if ($usuarioId > 0 && $aprobaciones->puedeAcceder()) {
                $aprobCount = $aprobaciones->contarPendientes($usuarioId);
            }
        } catch (\Throwable) {
            $aprobCount = 0;
        }

        $ticketCount = 0;
        try {
            if (can('listar-bandeja-ticket', false)) {
                $ticketCount = $tickets->contarBadge();
            }
        } catch (\Throwable) {
            $ticketCount = 0;
        }

        return response()->json([
            'ok' => true,
            'notificaciones' => $unread,
            'aprobaciones' => $aprobCount,
            'tickets' => $ticketCount,
        ]);
    }
}
