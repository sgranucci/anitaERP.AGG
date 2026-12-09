<?php

declare(strict_types=1);

namespace App\Support\Ticket;

use App\Support\Listado\ListadoOrdenamientoSupport;

/**
 * Columnas de la grilla de administración de tickets.
 * El alcance por rol no vive acá: lo aplica TicketQuery.
 */
final class AdministracionTicketListadoColumnas
{
    public const RECURSO = 'ticket.administracion';

    /**
     * @return array<string, array{label: string, type: string, source: string, attr: string, filterable: bool, group: string}>
     */
    public static function catalogo(): array
    {
        return [
            'id' => self::col('ID', 'entero', 'ticket.id', 'id', true, 56),
            'fecha' => self::col('Fecha', 'fecha', 'ticket.fecha', 'fecha', true, 86),
            'sala' => self::col('Sala', 'texto', 'sala.nombre', 'nombresala', true, 80),
            'sector' => self::col('Sector', 'texto', 'sector_ticket.nombre', 'nombresector', true, 86),
            'areadestino' => self::col('Área de destino', 'texto', 'areadestino.nombre', 'nombreareadestino', true, 100),
            'usuario' => self::col('Generó usuario', 'texto', 'usuario.nombre', 'nombreusuario', true, 100),
            'categoria' => self::col('Categoría', 'texto', 'categoria_ticket.nombre', 'nombrecategoria_ticket', true, 96),
            'subcategoria' => self::col('Subcategoría', 'texto', 'subcategoria_ticket.nombre', 'nombresubcategoria_ticket', true, 100),
            'estado' => self::col('Estado', 'texto', 'ticket.estado_ticket', 'estado', true, 86),
            'incidente_mayor' => self::col('IM', 'entero', 'ticket.es_incidente_mayor', 'es_incidente_mayor', true, 48),
            'titulo' => self::col('Título', 'texto', 'ticket.titulo', 'titulo', true, 120),
            // Comentario / resolución / tiempo: se suman desde Diseñar vista (activa sticky Acciones).
            'comentario' => self::col('Comentario', 'texto', 'ticket.comentario', 'comentario', false, 160),
            'tecnico' => self::col('Técnico asignado', 'texto', 'tickets_tarea.nombretecnico', 'nombretecnico', true, 110),
            'fecha_resolucion' => self::col('Resolución', 'fecha', 'ticket.fecha_resolucion', 'fecha_resolucion', false, 100),
            'tiempo_insumido' => self::col('Tiempo insumido (min)', 'entero', 'ticket.tiempo_insumido_total', 'tiempo_insumido_total', false, 90),
        ];
    }

    /**
     * @return array<string, array{label: string, type: string, source: string, attr: string, filterable: bool, group: string}>
     */
    public static function catalogoActivo(): array
    {
        return self::catalogo();
    }

    /**
     * @return list<string>
     */
    public static function defaultsVisibles(): array
    {
        $out = [];
        foreach (self::catalogo() as $key => $meta) {
            if (! empty($meta['default'])) {
                $out[] = $key;
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string}>
     */
    public static function camposFiltrables(): array
    {
        $out = [];
        foreach (self::catalogoActivo() as $key => $meta) {
            $out[$key] = [
                'label' => $meta['label'],
                'type' => $meta['type'],
                'column' => $meta['source'],
            ];
        }

        return $out;
    }

    /**
     * @return array<string, array{label: string, type: string, column: string}>
     */
    public static function camposOrdenables(): array
    {
        $out = [];
        foreach (self::camposFiltrables() as $key => $meta) {
            if (! ListadoOrdenamientoSupport::esColumnaSqlSegura($meta['column'])) {
                continue;
            }
            $out[$key] = $meta;
        }

        return $out;
    }

    public static function valorCelda(object $row, string $key): string
    {
        return match ($key) {
            'fecha' => self::fecha($row->fecha ?? null),
            'fecha_resolucion' => TicketEstadisticaSupport::formatearResolucionDisplay(
                $row->fecha_resolucion ?? null,
                $row->hora_resolucion ?? null
            ),
            'tiempo_insumido' => TicketEstadisticaSupport::formatearTiempoInsumido($row->tiempo_insumido_total ?? null),
            'tecnico' => self::tecnicos($row),
            'incidente_mayor' => ((int) ($row->es_incidente_mayor ?? 0) === 1) ? 'Sí' : '',
            default => trim((string) ($row->{self::catalogo()[$key]['attr'] ?? 'id'} ?? '')),
        };
    }

    public static function valorAgrupacion(object $row, string $key): string
    {
        $texto = self::valorCelda($row, $key);

        return $texto !== '' ? $texto : '(vacío)';
    }

    private static function tecnicos(object $row): string
    {
        $nombres = [];
        foreach ($row->ticket_tareas ?? [] as $tarea) {
            $nombre = trim((string) ($tarea->tecnicos->nombre ?? ''));
            if ($nombre !== '' && ! in_array($nombre, $nombres, true)) {
                $nombres[] = $nombre;
            }
        }
        if ($nombres !== []) {
            return implode(', ', $nombres);
        }

        return trim((string) ($row->nombretecnico ?? ''));
    }

    private static function fecha(mixed $valor): string
    {
        $texto = trim((string) $valor);
        if ($texto === '' || str_starts_with($texto, '0000')) {
            return '';
        }
        $ts = strtotime($texto);

        return $ts ? date('d/m/Y', $ts) : $texto;
    }

    /**
     * @return array{label: string, type: string, source: string, attr: string, filterable: bool, default: bool, ancho: int, group: string}
     */
    private static function col(
        string $label,
        string $type,
        string $source,
        string $attr,
        bool $default = true,
        int $ancho = 110
    ): array {
        return [
            'label' => $label,
            'type' => $type,
            'source' => $source,
            'attr' => $attr,
            'filterable' => true,
            'default' => $default,
            'ancho' => $ancho,
            'group' => 'Ticket',
        ];
    }
}
