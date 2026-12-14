<?php

namespace App\Support\Sueldos;

/**
 * Catálogos de estado y origen de novedades de liquidación.
 */
class NovedadSueldosCatalogo
{
    /** Disponible para el motor. Reemplaza a pendiente e incluida. */
    public const ESTADO_ACTIVA = 'activa';

    public const ESTADO_ANULADA = 'anulada';

    public const SITUACION_ANULADA = 'anulada';

    public const SITUACION_VIGENTE = 'vigente';

    public const SITUACION_LIQUIDADA = 'liquidada';

    public const SITUACION_SIN_LIQUIDAR = 'sin_liquidar';

    /**
     * Corrida que ya tomó la novedad. Borrador y anulada no cuentan.
     *
     * @var list<string>
     */
    public const ESTADOS_CORRIDA_LIQUIDADA = [
        'calculada',
        'revisada',
        'cerrada',
        'contabilizada',
        'pagada',
    ];

    /** @var array<string, string> */
    public const ESTADOS = [
        self::ESTADO_ACTIVA => 'Activa',
        self::ESTADO_ANULADA => 'Anulada',
    ];

    public const ORIGEN_MANUAL = 'manual';

    public const ORIGEN_IMPORT = 'import';

    public const ORIGEN_AUSENCIA = 'ausencia';

    public const ORIGEN_RELOJ = 'reloj';

    public const ORIGEN_PLAN_CUOTA = 'plan_cuota';

    public const ORIGEN_SYNC_ANITA = 'sync_anita';

    public const ORIGEN_DESCUENTO_FALLO = 'descuento_fallo';

    public const ORIGEN_SANCION = 'sancion';

    /** @var array<string, string> */
    public const ORIGENES = [
        self::ORIGEN_MANUAL => 'Manual',
        self::ORIGEN_IMPORT => 'Importación Excel',
        self::ORIGEN_AUSENCIA => 'Ausencia / licencia',
        self::ORIGEN_RELOJ => 'Reloj / control horario',
        self::ORIGEN_PLAN_CUOTA => 'Plan de cuotas',
        self::ORIGEN_SYNC_ANITA => 'Sync Anita',
        self::ORIGEN_DESCUENTO_FALLO => 'Descuento por fallo',
        self::ORIGEN_SANCION => 'Sanción disciplinaria',
    ];

    public static function etiquetaEstado(?string $estado): string
    {
        $normalizado = self::normalizarEstado($estado);

        return self::ESTADOS[$normalizado] ?? $normalizado;
    }

    /**
     * Etiqueta de lectura: no se graba. Recurrente → Vigente.
     * One-shot en corrida ya calculada o cerrada → Liquidada. Si no → Sin liquidar.
     *
     * @param  object|array<string, mixed>  $row
     */
    public static function codigoSituacion(object|array $row): string
    {
        if (self::normalizarEstado(self::texto(data_get($row, 'estado'))) === self::ESTADO_ANULADA) {
            return self::SITUACION_ANULADA;
        }

        $desde = data_get($row, 'fecha_desde');
        if ($desde !== null && $desde !== '') {
            return self::SITUACION_VIGENTE;
        }

        $liqId = (int) (data_get($row, 'liquidacion_id') ?? 0);
        $liqEstado = (string) (data_get($row, 'liquidacion_estado') ?? '');
        if ($liqEstado === '') {
            $liqEstado = (string) (data_get($row, 'liquidacion.estado') ?? '');
        }
        if ($liqId > 0 && self::corridaYaLiquidada($liqEstado)) {
            return self::SITUACION_LIQUIDADA;
        }

        return self::SITUACION_SIN_LIQUIDAR;
    }

    /**
     * @param  object|array<string, mixed>  $row
     */
    public static function etiquetaSituacion(object|array $row): string
    {
        return match (self::codigoSituacion($row)) {
            self::SITUACION_ANULADA => 'Anulada',
            self::SITUACION_VIGENTE => 'Vigente',
            self::SITUACION_LIQUIDADA => self::textoLiquidada($row),
            default => 'Sin liquidar',
        };
    }

    public static function corridaYaLiquidada(?string $estadoLiquidacion): bool
    {
        return in_array((string) $estadoLiquidacion, self::ESTADOS_CORRIDA_LIQUIDADA, true);
    }

    public static function etiquetaOrigen(?string $origen): string
    {
        return self::ORIGENES[$origen] ?? (string) $origen;
    }

    public static function normalizarEstado(?string $estado): string
    {
        $estado = strtolower(trim((string) $estado));
        $estado = strtr($estado, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        ]);

        if (in_array($estado, [self::ESTADO_ANULADA, 'a', 'b', 'x'], true)) {
            return self::ESTADO_ANULADA;
        }

        return self::ESTADO_ACTIVA;
    }

    /**
     * Estado leído de Excel. Vacío = activa. null = texto no reconocido.
     */
    public static function interpretarEstadoImport(mixed $valor): ?string
    {
        $texto = strtolower(trim((string) $valor));
        if ($texto === '') {
            return self::ESTADO_ACTIVA;
        }

        $texto = strtr($texto, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
        ]);
        $texto = preg_replace('/[^a-z0-9]+/', '_', $texto) ?? $texto;
        $texto = trim($texto, '_');

        $mapa = [
            'activa' => self::ESTADO_ACTIVA,
            'pendiente' => self::ESTADO_ACTIVA,
            'p' => self::ESTADO_ACTIVA,
            '0' => self::ESTADO_ACTIVA,
            'incluida' => self::ESTADO_ACTIVA,
            'incluida_en_liquidacion' => self::ESTADO_ACTIVA,
            'i' => self::ESTADO_ACTIVA,
            'l' => self::ESTADO_ACTIVA,
            '1' => self::ESTADO_ACTIVA,
            'anulada' => self::ESTADO_ANULADA,
            'a' => self::ESTADO_ANULADA,
            'b' => self::ESTADO_ANULADA,
            'x' => self::ESTADO_ANULADA,
        ];

        return $mapa[$texto] ?? null;
    }

    public static function normalizarOrigen(?string $origen): string
    {
        $origen = trim((string) $origen);

        return isset(self::ORIGENES[$origen]) ? $origen : self::ORIGEN_MANUAL;
    }

    /** @return list<string> */
    public static function estadosPermitidos(): array
    {
        return array_keys(self::ESTADOS);
    }

    /** @return list<string> */
    public static function origenesPermitidos(): array
    {
        return array_keys(self::ORIGENES);
    }

    /**
     * @param  object|array<string, mixed>  $row
     */
    private static function textoLiquidada(object|array $row): string
    {
        $numero = data_get($row, 'liquidacion_numero');
        if ($numero === null || $numero === '') {
            $numero = data_get($row, 'liquidacion.numero');
        }
        $numero = trim((string) $numero);

        return $numero !== '' ? 'Liquidada · N° '.$numero : 'Liquidada';
    }

    private static function texto(mixed $valor): string
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('Y-m-d');
        }

        return trim((string) $valor);
    }
}
