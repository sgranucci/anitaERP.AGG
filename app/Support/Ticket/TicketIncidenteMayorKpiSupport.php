<?php

declare(strict_types=1);

namespace App\Support\Ticket;

use App\Models\Ticket\Ticket;
use App\Models\Ticket\Ticket_Incidente_Mayor_Avance;
use App\Support\Navegacion\ModoConsultaUrlSupport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Contrato JSON para Dashboard KPI de incidentes mayores.
 */
final class TicketIncidenteMayorKpiSupport
{
    /**
     * @param  array{
     *   solo_abiertos?: bool,
     *   areadestino_id?: int|null,
     *   incluir_sin_avance?: bool,
     *   limit?: int|null
     * }  $opciones
     * @return array<string, mixed>
     */
    public static function resumen(array $opciones = []): array
    {
        $soloAbiertos = array_key_exists('solo_abiertos', $opciones)
            ? (bool) $opciones['solo_abiertos']
            : true;
        $areadestinoId = isset($opciones['areadestino_id']) ? (int) $opciones['areadestino_id'] : 0;
        $limit = isset($opciones['limit']) ? max(1, min(500, (int) $opciones['limit'])) : 200;
        $ahora = Carbon::now();

        $query = Ticket::query()
            ->where('es_incidente_mayor', 1)
            ->with([
                'salas:id,nombre',
                'areadestinos:id,nombre',
                'sectores:id,nombre',
                'imMarcadoPor:id,nombre,usuario',
            ])
            ->orderByDesc('im_marcado_at')
            ->orderByDesc('id');

        if ($soloAbiertos) {
            $query->whereIn('estado_ticket', AdministracionTicketListadoFiltros::ESTADOS_EN_CURSO);
        }

        if ($areadestinoId > 0) {
            $query->where('areadestino_id', $areadestinoId);
        }

        /** @var Collection<int, Ticket> $tickets */
        $tickets = (clone $query)->limit($limit)->get();
        $totalHistorico = (int) Ticket::query()->where('es_incidente_mayor', 1)->count();
        $totalAbiertos = (int) Ticket::query()
            ->where('es_incidente_mayor', 1)
            ->whereIn('estado_ticket', AdministracionTicketListadoFiltros::ESTADOS_EN_CURSO)
            ->when($areadestinoId > 0, static fn (Builder $q) => $q->where('areadestino_id', $areadestinoId))
            ->count();

        $ultimos = self::ultimosAvancesPorTicket(
            $tickets->pluck('id')->map(static fn ($id) => (int) $id)->all()
        );

        $filas = [];
        $conAvisoVencido = 0;
        $sinAvance = 0;

        foreach ($tickets as $ticket) {
            $ticketId = (int) $ticket->id;
            $avance = $ultimos[$ticketId] ?? null;
            $proximo = $avance['proximo_aviso_at'] ?? null;
            $proximoCarbon = $proximo ? Carbon::parse($proximo) : null;
            $vencido = $proximoCarbon !== null && $proximoCarbon->lt($ahora);
            $tieneAvance = $avance !== null;
            if (! $tieneAvance) {
                $sinAvance++;
            }
            if ($vencido) {
                $conAvisoVencido++;
            }

            $horasDesdeAvance = null;
            if ($tieneAvance && ! empty($avance['created_at'])) {
                $horasDesdeAvance = round(
                    Carbon::parse((string) $avance['created_at'])->diffInMinutes($ahora) / 60,
                    2
                );
            } elseif ($ticket->im_marcado_at) {
                $horasDesdeAvance = round(
                    $ticket->im_marcado_at->diffInMinutes($ahora) / 60,
                    2
                );
            }

            $filas[] = [
                'id' => $ticketId,
                'titulo' => (string) ($ticket->titulo ?? ''),
                'estado_ticket' => (string) ($ticket->estado_ticket ?? ''),
                'sala' => (string) (optional($ticket->salas)->nombre ?? ''),
                'sector' => (string) (optional($ticket->sectores)->nombre ?? ''),
                'area' => (string) (optional($ticket->areadestinos)->nombre ?? ''),
                'areadestino_id' => (int) ($ticket->areadestino_id ?? 0),
                'im_marcado_at' => $ticket->im_marcado_at
                    ? $ticket->im_marcado_at->format('Y-m-d H:i:s')
                    : null,
                'im_marcado_por' => (string) (optional($ticket->imMarcadoPor)->nombre
                    ?? optional($ticket->imMarcadoPor)->usuario
                    ?? ''),
                'url' => ModoConsultaUrlSupport::urlAbsolutaConConsulta(
                    'ticket/administracion_ticket/'.$ticketId.'/editar'
                ),
                'sin_avance' => ! $tieneAvance,
                'proximo_aviso_at' => $proximo,
                'proximo_aviso_vencido' => $vencido,
                'horas_desde_ultimo_avance' => $horasDesdeAvance,
                'ultimo_avance' => $avance,
            ];
        }

        usort($filas, static function (array $a, array $b): int {
            // Prioridad: aviso vencido → sin avance → más antiguo sin update
            if (($a['proximo_aviso_vencido'] ?? false) !== ($b['proximo_aviso_vencido'] ?? false)) {
                return ($b['proximo_aviso_vencido'] ? 1 : 0) <=> ($a['proximo_aviso_vencido'] ? 1 : 0);
            }
            if (($a['sin_avance'] ?? false) !== ($b['sin_avance'] ?? false)) {
                return ($b['sin_avance'] ? 1 : 0) <=> ($a['sin_avance'] ? 1 : 0);
            }
            $ha = $a['horas_desde_ultimo_avance'];
            $hb = $b['horas_desde_ultimo_avance'];
            if ($ha === null && $hb === null) {
                return ((int) $b['id']) <=> ((int) $a['id']);
            }
            if ($ha === null) {
                return 1;
            }
            if ($hb === null) {
                return -1;
            }

            return $hb <=> $ha;
        });

        return [
            'ok' => true,
            'generado_at' => $ahora->format('Y-m-d H:i:s'),
            'filtros' => [
                'solo_abiertos' => $soloAbiertos,
                'areadestino_id' => $areadestinoId > 0 ? $areadestinoId : null,
                'limit' => $limit,
            ],
            'resumen' => [
                'abiertos' => $totalAbiertos,
                'listados' => count($filas),
                'con_aviso_vencido' => $conAvisoVencido,
                'sin_avance' => $sinAvance,
                'total_historico' => $totalHistorico,
            ],
            'tickets' => $filas,
        ];
    }

    /**
     * @param  list<int>  $ticketIds
     * @return array<int, array<string, mixed>>
     */
    private static function ultimosAvancesPorTicket(array $ticketIds): array
    {
        if ($ticketIds === []) {
            return [];
        }

        $avances = Ticket_Incidente_Mayor_Avance::query()
            ->whereIn('ticket_id', $ticketIds)
            ->with('usuarios:id,nombre,usuario')
            ->orderByDesc('id')
            ->get();

        $out = [];
        foreach ($avances as $avance) {
            $ticketId = (int) $avance->ticket_id;
            if (isset($out[$ticketId])) {
                continue;
            }
            $out[$ticketId] = [
                'id' => (int) $avance->id,
                'hecho' => (string) ($avance->hecho ?? ''),
                'pendiente' => (string) ($avance->pendiente ?? ''),
                'proximo_aviso_at' => $avance->proximo_aviso_at
                    ? $avance->proximo_aviso_at->format('Y-m-d H:i:s')
                    : null,
                'usuario' => (string) (optional($avance->usuarios)->nombre
                    ?? optional($avance->usuarios)->usuario
                    ?? ''),
                'created_at' => $avance->created_at
                    ? $avance->created_at->format('Y-m-d H:i:s')
                    : null,
            ];
        }

        return $out;
    }
}
