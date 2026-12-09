<?php

declare(strict_types=1);

namespace App\Support\Ticket;

use App\Models\Ticket\Ticket;
use App\Models\Ticket\Ticket_Estado;
use App\Models\Ticket\Ticket_Incidente_Mayor_Avance;
use Carbon\Carbon;

/**
 * Helpers de incidente mayor nativo (flag + bitácora + sync En ejecución).
 */
final class TicketIncidenteMayorSupport
{
    public const ESTADO_HISTORIA_DECLARACION = 'Incidente mayor';

    public const ESTADO_HISTORIA_FIN = 'Fin incidente mayor';

    public static function normalizarFlagDesdeRequest(array $data): array
    {
        $raw = $data['es_incidente_mayor'] ?? 0;
        if (is_bool($raw)) {
            $data['es_incidente_mayor'] = $raw ? 1 : 0;
        } else {
            $data['es_incidente_mayor'] = in_array((string) $raw, ['1', 'true', 'on', 'yes'], true) ? 1 : 0;
        }

        return $data;
    }

    public static function aplicarMarcaAlGuardar(?Ticket $ticketActual, array $data, int $usuarioId): array
    {
        $data = self::normalizarFlagDesdeRequest($data);
        $nuevo = (int) $data['es_incidente_mayor'] === 1;
        $anterior = $ticketActual ? (bool) $ticketActual->es_incidente_mayor : false;

        if ($nuevo && ! $anterior) {
            $data['im_marcado_at'] = Carbon::now();
            $data['im_marcado_por_usuario_id'] = $usuarioId;
        } elseif (! $nuevo && $anterior) {
            $data['im_marcado_at'] = null;
            $data['im_marcado_por_usuario_id'] = null;
        } else {
            unset($data['im_marcado_at'], $data['im_marcado_por_usuario_id']);
        }

        return $data;
    }

    public static function cambioFlag(?Ticket $ticketActual, array $data): ?string
    {
        $nuevo = (int) ($data['es_incidente_mayor'] ?? 0) === 1;
        $anterior = $ticketActual ? (bool) $ticketActual->es_incidente_mayor : false;

        if ($nuevo && ! $anterior) {
            return 'declaracion';
        }
        if (! $nuevo && $anterior) {
            return 'fin';
        }

        return null;
    }

    public static function observacionHistoriaFlag(string $cambio): string
    {
        return match ($cambio) {
            'declaracion' => 'Ticket marcado como incidente mayor',
            'fin' => 'Se quitó la marca de incidente mayor',
            default => 'Cambio de incidente mayor',
        };
    }

    public static function estadoHistoriaFlag(string $cambio): string
    {
        return $cambio === 'fin'
            ? self::ESTADO_HISTORIA_FIN
            : self::ESTADO_HISTORIA_DECLARACION;
    }

    /**
     * @return array{sincronizo: bool, estado_ticket: string}
     */
    public static function sincronizarCabeceraEnEjecucion(Ticket $ticket): array
    {
        $estadoEnEjecucion = Ticket_Estado::$enumEstado[2]['nombre'] ?? 'En ejecución';
        $estadoActual = trim((string) ($ticket->estado_ticket ?? ''));
        $bloqueados = [
            TicketEstadisticaSupport::ESTADO_FINALIZADO,
            Ticket_Estado::$enumEstado[4]['nombre'] ?? 'Suspendido',
        ];

        if ($estadoActual === $estadoEnEjecucion || in_array($estadoActual, $bloqueados, true)) {
            return ['sincronizo' => false, 'estado_ticket' => $estadoActual];
        }

        $ticket->update(['estado_ticket' => $estadoEnEjecucion]);

        return ['sincronizo' => true, 'estado_ticket' => $estadoEnEjecucion];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function serializarAvances(int $ticketId): array
    {
        return Ticket_Incidente_Mayor_Avance::query()
            ->where('ticket_id', $ticketId)
            ->with('usuarios:id,nombre,usuario')
            ->orderByDesc('id')
            ->get()
            ->map(static function (Ticket_Incidente_Mayor_Avance $avance): array {
                return [
                    'id' => (int) $avance->id,
                    'ticket_id' => (int) $avance->ticket_id,
                    'hecho' => (string) ($avance->hecho ?? ''),
                    'pendiente' => (string) ($avance->pendiente ?? ''),
                    'proximo_aviso_at' => $avance->proximo_aviso_at
                        ? $avance->proximo_aviso_at->format('Y-m-d H:i:s')
                        : null,
                    'proximo_aviso_display' => $avance->proximo_aviso_at
                        ? $avance->proximo_aviso_at->format('d/m/Y H:i')
                        : '',
                    'usuario_id' => (int) $avance->usuario_id,
                    'usuario' => (string) (optional($avance->usuarios)->nombre
                        ?? optional($avance->usuarios)->usuario
                        ?? ''),
                    'created_at' => $avance->created_at
                        ? $avance->created_at->format('Y-m-d H:i:s')
                        : null,
                    'created_at_display' => $avance->created_at
                        ? $avance->created_at->format('d/m/Y H:i')
                        : '',
                ];
            })
            ->all();
    }
}
