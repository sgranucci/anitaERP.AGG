<?php

declare(strict_types=1);

namespace App\Support\Contable;

use Carbon\Carbon;

/**
 * Constantes y helpers de la solapa Impuestos del calendario impositivo.
 */
final class CalendarioImpositivoImpuestosSupport
{
    public const EMPRESA_BIYEMAS = 'BIYEMAS';

    public const EMPRESA_KANDIKO = 'KANDIKO';

    public const EMPRESA_REBISCO = 'REBISCO';

    public const EMPRESA_CONSOLIDADO = 'Consolidado';

    /** @var array<string, int> */
    public const EMPRESA_IDS = [
        self::EMPRESA_BIYEMAS => 1,
        self::EMPRESA_KANDIKO => 2,
        self::EMPRESA_REBISCO => 3,
    ];

    public const CUENTA_ESPECIFICO = 521120010;

    public const CUENTA_IVA_SAF = 114010004;

    public const CUENTA_IVA_DJ = 214010010;

    public const CUENTA_DEBITOS_CREDITOS = 214010005;

    public const CUENTA_IIBB_DEVENGADO = 521120007;

    public const CUENTA_IIBB_PAGAR_BA = 214010016;

    public const CUENTA_SAF_CABA_KSA_RSA = 214010023;

    public const CUENTA_SAF_CABA_BSA = 214010024;

    public const CUENTA_PUBLICIDAD_RSA = 521120003;

    public const VENTAS_DESDE = 410000000;

    public const VENTAS_HASTA = 419999999;

    /** @var list<string> */
    public const MESES_CORTO = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** @var array<string, string> */
    public const LINEAS_LABEL = [
        'inmobiliario' => 'Inmobiliario — SP concepto Inmobiliario',
        'patentes' => 'Patentes — SP concepto Patentes',
        'licencia_cfa' => 'Licencia CFA (IPLyC, art. 11 Res. 456)',
        'canon_ent_maq' => 'Canon entidades benéficas · máquinas',
        'canon_ent_bingo' => 'Canon entidades benéficas · bingo',
        'seguridad_higiene' => 'Seguridad e Higiene',
        'tasa_servicios_generales' => 'Tasa de Servicios Generales',
        'donacion' => 'Donación',
        'publicidad' => 'Publicidad y propaganda',
        'estructuras_publicitarias' => 'Estructuras publicitarias',
        'maquinas_entretenimiento' => 'Máquinas de entretenimiento (ruletas)',
        'motores' => 'Motores',
        'patentes_municipales' => 'Patentes municipales',
        'shows' => 'Shows',
        'canon_municipal_bingo' => 'Canon municipal bingo',
        'sin_clasificar' => 'Sin clasificar',
    ];

    /** @return list<string> */
    public static function empresasOpciones(): array
    {
        return [
            self::EMPRESA_BIYEMAS,
            self::EMPRESA_KANDIKO,
            self::EMPRESA_REBISCO,
            self::EMPRESA_CONSOLIDADO,
        ];
    }

    public static function normalizarEmpresa(?string $empresa): string
    {
        $empresa = trim((string) $empresa);
        if (in_array($empresa, self::empresasOpciones(), true)) {
            return $empresa;
        }

        return self::EMPRESA_BIYEMAS;
    }

    /** @return list<int> */
    public static function empresaIds(string $empresa): array
    {
        $empresa = self::normalizarEmpresa($empresa);
        if ($empresa === self::EMPRESA_CONSOLIDADO) {
            return array_values(self::EMPRESA_IDS);
        }

        return [self::EMPRESA_IDS[$empresa]];
    }

    public static function clavePorEmpresaId(int $empresaId): ?string
    {
        foreach (self::EMPRESA_IDS as $clave => $id) {
            if ($id === $empresaId) {
                return $clave;
            }
        }

        return null;
    }

    /**
     * Último mes cerrado inclusive (1..12). Si el año es el corriente, el mes anterior a hoy;
     * si es año pasado, 12; si es futuro, 0.
     */
    public static function ultimoMesCerrado(int $anio, ?Carbon $hoy = null): int
    {
        $hoy = $hoy ?? Carbon::today();
        if ($anio < (int) $hoy->year) {
            return 12;
        }
        if ($anio > (int) $hoy->year) {
            return 0;
        }

        return max(0, (int) $hoy->month - 1);
    }

    /** @return list<int> YYYYMM del año hasta último mes cerrado */
    public static function periodosMes(int $anio, ?Carbon $hoy = null): array
    {
        $hasta = self::ultimoMesCerrado($anio, $hoy);
        $out = [];
        for ($m = 1; $m <= $hasta; $m++) {
            $out[] = $anio * 100 + $m;
        }

        return $out;
    }

    public static function labelLinea(string $linea): string
    {
        return self::LINEAS_LABEL[$linea] ?? $linea;
    }

    public static function municipioLabel(string $empresa): string
    {
        return match (self::normalizarEmpresa($empresa)) {
            self::EMPRESA_REBISCO => 'Florencio Varela',
            self::EMPRESA_CONSOLIDADO => 'Avellaneda + Florencio Varela',
            default => 'Avellaneda',
        };
    }

    /**
     * Posición de IVA del mes, una sola cifra.
     * A pagar (positivo) = Haber del mes de 214010-010 sin asiento de apertura,
     * cuando ese haber es la posición (el saldo a favor de cierre no lo supera).
     * A favor (negativo) = saldo al cierre de 114010-004.
     */
    public static function saldoFinalIva(float $safCierre, float $haberPagar): float
    {
        $saf = $safCierre > 0 ? $safCierre : 0.0;
        $pagar = $haberPagar > 0 ? $haberPagar : 0.0;
        if ($pagar > 0.5 && $saf <= $pagar + 0.5) {
            return $pagar;
        }

        return -$saf;
    }
}
