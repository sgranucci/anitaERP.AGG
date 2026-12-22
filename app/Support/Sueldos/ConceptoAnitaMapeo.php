<?php

namespace App\Support\Sueldos;

/**
 * Mapeo Anita (haberes) → campos del ERP (concepto_sueldos).
 *
 * Los rangos salen de infohab del cliente (AnitaInfohabRangosSupport).
 * Defaults = Biyemas / AGG, por si el bridge no está disponible en un test:
 *   phab–uhab 1–1000 remuneración
 *   pret–uret 1001–2000 retención
 *   pasi–uasi 2001–2999 asignación
 *   papo–uapo 3000–999999 p/listados (contribuciones + auxiliares)
 *
 * Interforming (infohab real): haber 1–100, retención 101–200, asignación 201–300, papo 301.
 *
 * Dentro de papo–uapo, hab_va_recibo diferencia:
 *   != 1 → va al recibo Anexo III (contribución empleador, salvo el ajuste por redondeo)
 *   == 1 → solo reportes / AS / bases (no imprime ni afecta neto)
 *
 * Nota: el help de a-concepto.c dice "1=va al recibo", pero l-recibolargo.c
 * salta cuando hab_va_recibo=='1' con comentario "no va al recibo". En datos
 * reales Biyemas usa 0/1 (nunca 2); se sigue el comportamiento del listado.
 */
class ConceptoAnitaMapeo
{
    /** @var array<int, string> hab_momento → ConceptoTipo::MOMENTOS */
    public const MOMENTOS = [
        1 => 'mensual',
        2 => 'quincena_1',
        3 => 'quincena_2',
        4 => 'mensual_2q',
        5 => 'no_liquida',
        6 => 'vacaciones',
        7 => 'vacaciones_1q',
        8 => 'vacaciones_2q',
    ];

    /** Defaults alineados a infohab Biyemas. El sync lee infohab del cliente. */
    public const RANGO_REM_HASTA = 1000;

    public const RANGO_RETENCION_DESDE = 1001;

    public const RANGO_RETENCION_HASTA = 2000;

    public const RANGO_ASIGNACION_DESDE = 2001;

    public const RANGO_ASIGNACION_HASTA = 2999;

    public const RANGO_PAPO = 3000;

    public const RANGO_UAPO = 999999;

    /**
     * Histórico: la migración 2026_11_25 corrige la fórmula del 3000 en clientes
     * Biyemas. El runtime identifica el redondeo con {@see ConceptoAjusteRedondeoSupport}.
     */
    public const CODIGO_AJUSTE_REDONDEO = 3000;

    /**
     * Anita `_d:=REDON(tg)` → ajuste al peso entero (techo − neto parcial).
     * TG se resuelve como acum("NETO") virtual (REM+NOREM+ASIG−DESC).
     */
    public const FORMULA_AJUSTE_REDONDEO = 'redondear(techo(acum("NETO")) - acum("NETO"), 2)';

    public static function esAjusteRedondeo(int $codigo): bool
    {
        return ConceptoAjusteRedondeoSupport::esCodigo($codigo);
    }

    /**
     * Importe de redondeo en renglones ya liquidados.
     *
     * @param  iterable<int, array<string, mixed>|object>  $lineas
     */
    public static function importeAjusteRedondeo(iterable $lineas): float
    {
        $suma = 0.0;
        foreach ($lineas as $l) {
            if (ConceptoAjusteRedondeoSupport::esConcepto($l)) {
                $importe = is_array($l)
                    ? (float) ($l['importe'] ?? 0)
                    : (float) ($l->importe ?? 0);
                $suma += $importe;

                continue;
            }
            $codigo = is_array($l)
                ? (int) ($l['codigo'] ?? $l['concepto_codigo'] ?? 0)
                : (int) ($l->codigo ?? $l->concepto_codigo ?? 0);
            if (! self::esAjusteRedondeo($codigo)) {
                continue;
            }
            $importe = is_array($l)
                ? (float) ($l['importe'] ?? 0)
                : (float) ($l->importe ?? 0);
            $suma += $importe;
        }

        return round($suma, 2);
    }

    /**
     * Fuerza fórmula ERP y protección local: Anita trae VA:=0 / hab_formula_valor=0
     * porque el redondeo lo calcula p-liquidacion.c, no habformula.
     */
    public static function sincronizarMaestroAjusteRedondeo(object $concepto, bool $forzar = false): bool
    {
        if (! $forzar
            && ! ConceptoAjusteRedondeoSupport::esConcepto($concepto)
            && ! self::esAjusteRedondeo((int) ($concepto->codigo ?? 0))) {
            return false;
        }

        $dirty = false;
        if ((string) ($concepto->formula ?? '') !== self::FORMULA_AJUSTE_REDONDEO) {
            $concepto->formula = self::FORMULA_AJUSTE_REDONDEO;
            $dirty = true;
        }
        if (filled($concepto->formula_cantidad ?? null)) {
            $concepto->formula_cantidad = null;
            $dirty = true;
        }
        if (filled($concepto->formula_valor ?? null)) {
            $concepto->formula_valor = null;
            $dirty = true;
        }
        if (property_exists($concepto, 'formula_local_protegida')
            || isset($concepto->formula_local_protegida)) {
            if (! (bool) ($concepto->formula_local_protegida ?? false)) {
                $concepto->formula_local_protegida = true;
                $dirty = true;
            }
        }
        if (property_exists($concepto, 'es_ajuste_redondeo')
            || isset($concepto->es_ajuste_redondeo)) {
            if (! (bool) ($concepto->es_ajuste_redondeo ?? false)) {
                $concepto->es_ajuste_redondeo = true;
                $dirty = true;
            }
        }

        return $dirty;
    }

    public static function momento(int $habMomento): string
    {
        return self::MOMENTOS[$habMomento] ?? ConceptoTipo::MOMENTO_DEFAULT;
    }

    /**
     * Tipo ERP a partir del código (infohab), hab_tipo y hab_va_recibo.
     */
    public static function tipo(
        int $codigo,
        int $habTipo,
        mixed $habVaRecibo = 0,
        ?AnitaInfohabRangos $rangos = null,
        bool $esAjusteRedondeo = false
    ): string {
        $rangos ??= AnitaInfohabRangos::biyemasDefault();

        if ($esAjusteRedondeo) {
            return self::tipoEnRangoPapo($codigo, $habTipo, $habVaRecibo, true);
        }

        if ($habTipo === 3) {
            return 'informativo';
        }

        if ($rangos->enPapo($codigo)) {
            return self::tipoEnRangoPapo($codigo, $habTipo, $habVaRecibo);
        }

        if ($rangos->enAsignacion($codigo)) {
            return 'asignacion';
        }

        if ($rangos->enRetencion($codigo)) {
            return 'retencion';
        }

        // Dentro de phab–uhab: tipo Anita 2 = no remunerativo; 1 = remunerativo.
        return $habTipo === 2 ? 'no_remunerativo' : 'remunerativo';
    }

    /**
     * papo–uapo: contribución al recibo vs auxiliar solo-reporte.
     */
    public static function tipoEnRangoPapo(
        int $codigo,
        int $habTipo,
        mixed $habVaRecibo,
        bool $esAjusteRedondeo = false
    ): string {
        // Redondeo: imprime en conceptos liquidados (norem), no en CE.
        if ($esAjusteRedondeo) {
            return $habTipo === 2 ? 'no_remunerativo' : 'remunerativo';
        }

        if (! self::vaRecibo($habVaRecibo)) {
            return 'informativo';
        }

        return 'contribucion';
    }

    public static function sumaA(string $tipoErp): ?string
    {
        return match ($tipoErp) {
            'remunerativo' => 'remunerativo',
            'no_remunerativo', 'asignacion' => 'no_remunerativo',
            'descuento', 'aporte', 'retencion' => 'descuentos',
            'neto' => 'neto',
            // Contribución empleador e informativos no alimentan bruto/neto/dto.
            'contribucion', 'informativo' => null,
            default => null,
        };
    }

    /**
     * Anita listado: salta si hab_va_recibo == '1' ("no va al recibo").
     * Datos Biyemas: 0 = va, 1 = no va; vacío/otro se trata como va.
     */
    public static function vaRecibo(mixed $habVaRecibo): bool
    {
        return (int) $habVaRecibo !== 1;
    }

    public static function factor(mixed $habFactor): ?float
    {
        if ($habFactor === null || $habFactor === '') {
            return null;
        }
        $f = (float) $habFactor;

        return abs($f) < 0.0000001 ? null : $f;
    }

    public static function textoFormula(mixed $valor): ?string
    {
        $t = trim((string) ($valor ?? ''));

        return $t === '' ? null : $t;
    }

    /**
     * ¿Es contribución empleador para sección CE / torta? (espejo Anita).
     */
    public static function esContribucionEmpleador(
        int $codigo,
        mixed $habVaRecibo,
        ?AnitaInfohabRangos $rangos = null,
        bool $esAjusteRedondeo = false
    ): bool {
        $rangos ??= AnitaInfohabRangos::biyemasDefault();
        if (! $rangos->enPapo($codigo)) {
            return false;
        }
        if ($esAjusteRedondeo) {
            return false;
        }

        return self::vaRecibo($habVaRecibo);
    }
}
