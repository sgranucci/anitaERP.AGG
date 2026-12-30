<?php

namespace App\Support\Compras;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Reglas puras del control diario de cambios de tipo de comprobante respecto de la precarga.
 * La abreviatura fina de AGG es [familia F/C/D][IVA I/D/N/P][clase B/S/L/U/A].
 */
final class PrecargaCambioTipoSupport
{
    public const CLASE = 'clase';

    public const FAMILIA = 'familia';

    public const IVA = 'iva';

    public const OTRO = 'otro';

    public const MOMENTO_PRECARGA = 'En la precarga';

    public const MOMENTO_CARGA = 'Al cargar la factura';

    public const MOMENTO_EDICION = 'Editando la factura';

    /** Tope de días que recupera una corrida si el aviso estuvo sin ejecutarse. */
    public const MAX_DIAS_RECUPERO = 31;

    private const ETIQUETAS = [
        self::CLASE => 'Clase (bien / servicio / bien de uso)',
        self::FAMILIA => 'Familia (factura / nota de débito / nota de crédito)',
        self::IVA => 'Tratamiento del IVA',
        self::OTRO => 'Otros cambios',
    ];

    private const CLASES = [
        'B' => 'Bien',
        'S' => 'Servicio',
        'L' => 'Locación',
        'U' => 'Bien de uso',
        'A' => 'Alquiler',
    ];

    private const IVAS = [
        'I' => 'IVA indirecto',
        'D' => 'IVA directo',
        'N' => 'IVA no computable',
        'P' => 'IVA prorrateado',
    ];

    private const FAMILIAS = [
        'FC' => 'Factura',
        'ND' => 'Nota de débito',
        'NC' => 'Nota de crédito',
        'REC' => 'Recibo',
    ];

    public static function etiquetaCategoria(string $categoria): string
    {
        return self::ETIQUETAS[$categoria] ?? self::ETIQUETAS[self::OTRO];
    }

    /** @return list<string> */
    public static function categorias(): array
    {
        return array_keys(self::ETIQUETAS);
    }

    /**
     * Período a controlar. Sin fechas explícitas va desde el día de la última corrida hasta ayer,
     * así un lunes cubre viernes, sábado y domingo.
     *
     * @return array{0: string, 1: string}
     */
    public static function periodo(string $hoy, ?string $ultimaCorrida, ?string $desde = null, ?string $hasta = null): array
    {
        $dia = self::fecha($hoy);
        $ayer = $dia->modify('-1 day');

        if (($desde ?? '') !== '' || ($hasta ?? '') !== '') {
            $fin = ($hasta ?? '') !== '' ? self::fecha((string) $hasta) : max(self::fecha((string) $desde), $ayer);
            $inicio = ($desde ?? '') !== '' ? self::fecha((string) $desde) : $fin;
            if ($inicio > $fin) {
                throw new InvalidArgumentException('La fecha desde es posterior a la fecha hasta.');
            }

            return [$inicio->format('Y-m-d'), $fin->format('Y-m-d')];
        }

        $inicio = $ayer;
        if (($ultimaCorrida ?? '') !== '') {
            $ultima = self::fecha(substr((string) $ultimaCorrida, 0, 10));
            if ($ultima < $ayer) {
                $inicio = max($ultima, $dia->modify('-'.self::MAX_DIAS_RECUPERO.' days'));
            }
        }

        return [$inicio->format('Y-m-d'), $ayer->format('Y-m-d')];
    }

    /**
     * Reconstruye el recorrido del tipo: con qué nació la precarga, quién lo cambió y cuándo.
     *
     * @param  list<array{event: string, old: ?int, new: ?int, user_id: ?int, fecha: string}>  $auditsPrecarga  en orden cronológico
     * @param  list<array{event: string, old: ?int, new: ?int, user_id: ?int, fecha: string}>  $auditsComprobante
     * @return array{original: int, sin_auditoria: bool, momentos: list<string>, usuario_id: ?int, ultima_edicion: ?string}
     */
    public static function recorrido(
        array $auditsPrecarga,
        int $tipoPrecarga,
        array $auditsComprobante,
        int $tipoComprobante,
        ?int $creadorId,
    ): array {
        $original = self::tipoInicial($auditsPrecarga);
        $sinAuditoria = $original === null;
        $original ??= $tipoPrecarga;

        $momentos = [];
        $usuario = $creadorId;

        if ($original !== $tipoPrecarga) {
            $momentos[] = self::MOMENTO_PRECARGA;
            $usuario = self::ultimaEdicion($auditsPrecarga)['user_id'] ?? null;
        }

        $alCargar = self::tipoInicial($auditsComprobante) ?? $tipoComprobante;
        if ($alCargar !== $tipoPrecarga) {
            $momentos[] = self::MOMENTO_CARGA;
            $usuario = $creadorId;
        }

        $edicion = null;
        if ($alCargar !== $tipoComprobante) {
            $momentos[] = self::MOMENTO_EDICION;
            $edicion = self::ultimaEdicion($auditsComprobante);
            $usuario = $edicion['user_id'] ?? null;
        }

        return [
            'original' => $original,
            'sin_auditoria' => $sinAuditoria,
            'momentos' => $momentos,
            'usuario_id' => $usuario,
            'ultima_edicion' => $edicion['fecha'] ?? null,
        ];
    }

    /** Familia genérica (FC/ND/NC/REC) según el código AFIP del maestro. */
    public static function familia(string $abreviatura, ?string $codigoAfip): ?string
    {
        $abreviatura = strtoupper(trim($abreviatura));
        if ($abreviatura === 'REC') {
            return 'REC';
        }

        return match ((int) $codigoAfip) {
            1, 6, 11, 51, 201, 206, 211 => 'FC',
            2, 7, 12, 52, 202, 207, 212 => 'ND',
            3, 8, 13, 53, 203, 208, 213 => 'NC',
            default => null,
        };
    }

    /**
     * Un cambio cuenta en una sola categoría (clase, luego familia, luego IVA); el detalle nombra todo lo que cambió.
     *
     * @param  list<string>  $letrasExtra  letras de clase cargadas en el maestro de tipos de artículo
     * @return array{categoria: string, detalle: string, cambia_clase: bool}
     */
    public static function clasificar(string $desde, ?string $familiaDesde, string $hasta, ?string $familiaHasta, array $letrasExtra = []): array
    {
        $a = self::partes($desde, $letrasExtra);
        $b = self::partes($hasta, $letrasExtra);

        $cambiaClase = $a !== null && $b !== null && $a['clase'] !== $b['clase'];
        $cambiaIva = $a !== null && $b !== null && $a['iva'] !== $b['iva'];
        $cambiaFamilia = $familiaDesde !== null && $familiaHasta !== null && $familiaDesde !== $familiaHasta;

        $detalle = [];
        if ($cambiaClase) {
            $detalle[] = self::nombreClase($a['clase']).' → '.self::nombreClase($b['clase']);
        }
        if ($cambiaFamilia) {
            $detalle[] = (self::FAMILIAS[$familiaDesde] ?? $familiaDesde).' → '.(self::FAMILIAS[$familiaHasta] ?? $familiaHasta);
        }
        if ($cambiaIva) {
            $detalle[] = self::IVAS[$a['iva']].' → '.self::IVAS[$b['iva']];
        }

        $categoria = match (true) {
            $cambiaClase => self::CLASE,
            $cambiaFamilia => self::FAMILIA,
            $cambiaIva => self::IVA,
            default => self::OTRO,
        };

        return [
            'categoria' => $categoria,
            'detalle' => $detalle !== [] ? implode(' · ', $detalle) : self::ETIQUETAS[self::OTRO],
            'cambia_clase' => $cambiaClase,
        ];
    }

    public static function porcentaje(int $parte, int $total): string
    {
        return number_format($total > 0 ? $parte * 100 / $total : 0, 1, ',', '.').' %';
    }

    /**
     * @param  array<string, array<string, mixed>&array{cantidad: int}>  $grupos
     * @return list<array<string, mixed>>
     */
    public static function ranking(array $grupos, int $tope): array
    {
        uasort($grupos, static fn (array $x, array $y): int => $y['cantidad'] <=> $x['cantidad']);

        return array_slice(array_values($grupos), 0, $tope);
    }

    public static function fechaLegible(string $ymd): string
    {
        return self::fecha(substr($ymd, 0, 10))->format('d/m/Y');
    }

    public static function periodoLegible(string $desde, string $hasta): string
    {
        return $desde === $hasta
            ? self::fechaLegible($desde)
            : self::fechaLegible($desde).' al '.self::fechaLegible($hasta);
    }

    /**
     * @param  list<string>  $letrasExtra
     * @return array{iva: string, clase: string}|null
     */
    private static function partes(string $abreviatura, array $letrasExtra): ?array
    {
        $abreviatura = strtoupper(trim($abreviatura));
        if (preg_match('/^[FCD]([IDNP])([A-Z])$/', $abreviatura, $m) !== 1) {
            return null;
        }
        if (! isset(self::CLASES[$m[2]]) && ! in_array($m[2], $letrasExtra, true)) {
            return null;
        }

        return ['iva' => $m[1], 'clase' => $m[2]];
    }

    private static function nombreClase(string $letra): string
    {
        return self::CLASES[$letra] ?? 'Clase '.$letra;
    }

    /** @param  list<array{event: string, old: ?int, new: ?int, user_id: ?int, fecha: string}>  $audits */
    private static function tipoInicial(array $audits): ?int
    {
        foreach ($audits as $audit) {
            $tipo = $audit['event'] === 'created' ? $audit['new'] : $audit['old'];
            if ($tipo) {
                return $tipo;
            }
        }

        return null;
    }

    /**
     * @param  list<array{event: string, old: ?int, new: ?int, user_id: ?int, fecha: string}>  $audits
     * @return array{event: string, old: ?int, new: ?int, user_id: ?int, fecha: string}|null
     */
    private static function ultimaEdicion(array $audits): ?array
    {
        foreach (array_reverse($audits) as $audit) {
            if ($audit['event'] === 'updated' && $audit['new'] && $audit['new'] !== $audit['old']) {
                return $audit;
            }
        }

        return null;
    }

    private static function fecha(string $ymd): DateTimeImmutable
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', trim($ymd));
        if ($fecha === false || $fecha->format('Y-m-d') !== trim($ymd)) {
            throw new InvalidArgumentException("Fecha inválida «{$ymd}»: usar AAAA-MM-DD.");
        }

        return $fecha;
    }
}
