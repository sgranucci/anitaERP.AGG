<?php

namespace App\Support\Sueldos;

/**
 * Elegibilidad de concepto por momento vs tipo de corrida.
 *
 * Espejo de cheq_momento() + filtro de grupos en p-liquidacion.c (Anita).
 *
 * Hab_momento Anita → ERP ({@see ConceptoAnitaMapeo::MOMENTOS}):
 *   1 SIEMPRE → mensual
 *   2 PQUINCENA → quincena_1
 *   3 SQUINCENA → quincena_2
 *   4 MENSUAL → mensual_2q
 *   5 (no_liquida) → nunca
 *   6 VACACIONES → vacaciones
 *   7 VAC_P_QUINCENA → vacaciones_1q
 *   8 VAC_S_QUINCENA → vacaciones_2q
 */
class ConceptoMomentoCorrida
{
    /**
     * ¿El concepto con este momento se liquida en la corrida? (cheq_momento).
     *
     * Liquidación final: mismo filtro que mensual (en Anita tipaban la corrida
     * como “mensual” para que pasen SIEMPRE / MENSUAL_2q / SQUINCENA) y además
     * los conceptos con momento final/especial.
     */
    public static function aplica(string $momento, string $tipoCorrida): bool
    {
        $momento = ConceptoTipo::normalizarMomento($momento);
        $tipo = self::normalizarTipoCorrida($tipoCorrida);

        if ($momento === 'no_liquida') {
            return false;
        }

        // Final ≈ mensual + pack exclusivo final/especial (sin mentir el tipo de corrida).
        if ($tipo === 'final') {
            if ($momento === 'especial' || $momento === 'final') {
                return true;
            }
            $tipo = 'mensual';
        }

        // SIEMPRE: todas las corridas (mensual, vacaciones, SAC, final, …).
        if ($momento === 'mensual') {
            return true;
        }

        // Momentos exclusivos de vacaciones: solo en corrida vacaciones.
        if ($momento === 'vacaciones') {
            return $tipo === 'vacaciones';
        }
        if ($momento === 'vacaciones_1q') {
            // ERP unifica vacaciones 1q/2q/plenas en tipo "vacaciones".
            return $tipo === 'vacaciones';
        }
        if ($momento === 'vacaciones_2q') {
            return $tipo === 'vacaciones';
        }

        // Momento "sac" (extensión ERP; Anita no tiene hab_momento SAC).
        if ($momento === 'sac') {
            return $tipo === 'sac';
        }

        if ($momento === 'quincena_1') {
            return $tipo === 'quincena_1';
        }

        // SQUINCENA: 2da quincena o mensual_squin (mensual/final en Biyemas, TLQ=3).
        if ($momento === 'quincena_2') {
            return in_array($tipo, ['quincena_2', 'mensual', 'final'], true);
        }

        // MENSUAL (hab 4): semanal / 2da quincena / mensual / mensual_squin.
        if ($momento === 'mensual_2q') {
            return in_array($tipo, ['quincena_2', 'mensual', 'final', 'semanal'], true);
        }

        // Especial / final / etc. en Anita: si no matcheó arriba → no.
        // "especial" ERP: permitir solo SIEMPRE (ya retornó true arriba).
        if ($momento === 'especial' || $momento === 'final') {
            return $tipo === $momento || $tipo === 'final';
        }

        return false;
    }

    /**
     * Momentos que el armado por grupos aporta en esta corrida.
     *
     * En Anita, corrida VACACIONES lee del grupo hab_momento==VACACIONES para
     * haberes; las retenciones SIEMPRE (jubilación, OS, sindicato, redondeo y
     * bases 999/1000) también entran al recibo de vacaciones.
     *
     * null = sin recorte extra (aplica solo {@see aplica()}).
     *
     * @return list<string>|null
     */
    public static function momentosPermitidosEnGrupo(string $tipoCorrida): ?array
    {
        $tipo = self::normalizarTipoCorrida($tipoCorrida);

        if ($tipo === 'vacaciones') {
            // Incluye "mensual" (SIEMPRE) para que el filtro de grupo no quite
            // retenciones/bases; {@see ConceptoSetEfectivoService} igual descarta
            // remunerativos SIEMPRE que no sean soporte (999/1000/3000).
            return ['vacaciones', 'vacaciones_1q', 'vacaciones_2q', 'mensual'];
        }

        if ($tipo === 'sac') {
            // Anita: en aguinaldo el grupo solo toma ciertos hab_forma; en ERP
            // acotamos a momento sac + SIEMPRE lo aporta cheq vía novedades/set.
            return ['sac', 'mensual'];
        }

        // Ajuste / complementaria / especial / gratificación / no remunerativo:
        // del grupo solo SIEMPRE (retenciones/bases); los haberes puntuales
        // entran por novedad, no por el pack mensual.
        if (self::esCorridaSoloNovedades($tipo)) {
            return ['mensual'];
        }

        return null;
    }

    /**
     * Corridas que no deben arrastrar el sueldo básico/antigüedad del grupo:
     * solo novedades cargadas + retenciones/contribuciones/bases/redondeo.
     */
    public static function esCorridaSoloNovedades(string $tipoCorrida): bool
    {
        return in_array(self::normalizarTipoCorrida($tipoCorrida), [
            'ajuste',
            'complementaria',
            'especial',
            'gratificacion',
            'no_remunerativo',
        ], true);
    }

    /**
     * En corrida vacaciones, un concepto con momento SIEMPRE (mensual) solo
     * aporta si es retención o soporte de bases/redondeo — no el sueldo básico.
     */
    public static function permiteMensualEnVacaciones(string $tipoConcepto, int $codigoConcepto): bool
    {
        return self::permiteMensualComoSoporte($tipoConcepto, $codigoConcepto);
    }

    /**
     * Retención/aporte/contribución/descuento, informativos AS (35xx y bases de
     * neto/bruto) o bases/redondeo (999/1000/1501/1502 y el concepto marcado como ajuste).
     * Usado en vacaciones y en corridas “solo novedades” (ajuste, etc.): el pack
     * AS tiene que entrar al set para que el asiento cuadre al cerrar.
     */
    public static function permiteMensualComoSoporte(
        string $tipoConcepto,
        int $codigoConcepto,
        bool $esAjusteRedondeo = false
    ): bool {
        if (in_array($tipoConcepto, ['retencion', 'aporte', 'contribucion', 'descuento'], true)) {
            return true;
        }
        // AS Anita y totales que alimentan 3501/3522 (im(3013), etc.).
        if ($tipoConcepto === 'informativo') {
            return true;
        }
        if ($esAjusteRedondeo) {
            return true;
        }

        return in_array($codigoConcepto, [999, 1000, 1501, 1502], true);
    }

    /**
     * @param  iterable<int, object|array<string, mixed>>  $conceptos  con clave/atributo momento
     * @return list<object|array<string, mixed>>
     */
    public static function filtrarConceptos(iterable $conceptos, string $tipoCorrida): array
    {
        $out = [];
        foreach ($conceptos as $c) {
            $momento = is_array($c)
                ? (string) ($c['momento'] ?? ConceptoTipo::MOMENTO_DEFAULT)
                : (string) ($c->momento ?? ConceptoTipo::MOMENTO_DEFAULT);
            if (self::aplica($momento, $tipoCorrida)) {
                $out[] = $c;
            }
        }

        return $out;
    }

    public static function normalizarTipoCorrida(string $tipoCorrida): string
    {
        $tipo = trim($tipoCorrida);

        return isset(\App\Models\Sueldos\Liquidacion_Sueldos::TIPOS[$tipo]) ? $tipo : 'mensual';
    }
}
