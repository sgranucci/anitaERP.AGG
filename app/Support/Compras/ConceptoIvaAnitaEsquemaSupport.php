<?php

namespace App\Support\Compras;

use App\Support\Configuracion\EntornoEmpresaSupport;

/**
 * Esquema Anita `conccomp` / `concciva` / `ccostcomp` por instalación.
 *
 * Calzados Ferli (verificado 11/sep/2026 contra syscolumns /usr2/ferli):
 * - conccomp no tiene concc_tipo_conc, concc_alicuota_iva, concc_retiene_ibr.
 * - no existe la tabla concciva.
 * - no existe compras.ccostcomp (centros de costo por tipo de comprobante).
 *   t_comp y cont_comp sí existen (verificado 9/oct/2026).
 *
 * Crown /usr2/casino (verificado 10/nov/2026):
 * - conccomp completo (con tipo/alicuota/retiene) y concciva existen.
 * - no existe compras.ccostcomp. Los centros de costo del tipo están en
 *   compras.ccosvtcomp (ccosvt_tipo + ccosvt_ccosto). t_comp y cont_comp sí.
 *   Ver {@see \App\Support\Compras\AnitaSync\TipotransaccionCompra\TipotransaccionCompraAnitaEsquemaSupport}.
 *
 * El Bierzo /usr2/bierzo (verificado 7/dic/2026 contra systables/syscolumns):
 * - conccomp tiene concc_tipo_conc y concc_alicuota_iva; existe concciva.
 * - no tiene concc_retiene_ibr. Pedirla rompe el UNLOAD de conccomp.
 * - no existe compras.ccostcomp (ni ccosvtcomp). t_comp y cont_comp sí.
 */
final class ConceptoIvaAnitaEsquemaSupport
{
    /**
     * @return list<string>
     */
    public static function camposCabecera(): array
    {
        $campos = [
            'concc_concepto',
            'concc_desc',
            'concc_formula',
            'concc_columna_sub',
            'concc_contenido',
            'concc_cta_debe',
            'concc_cta_haber',
            'concc_ctapte_debe',
            'concc_ctapte_haber',
        ];

        if (self::incluyeTipoAlicuotaRetiene()) {
            $campos[] = 'concc_tipo_conc';
            $campos[] = 'concc_alicuota_iva';
            if (self::incluyeRetieneIbr()) {
                $campos[] = 'concc_retiene_ibr';
            }
        }

        return $campos;
    }

    public static function sqlCamposCabecera(): string
    {
        return implode(",\n                ", self::camposCabecera());
    }

    public static function incluyeTipoAlicuotaRetiene(): bool
    {
        return ! EntornoEmpresaSupport::esFerli();
    }

    /**
     * El Bierzo tiene tipo y alícuota, pero no la marca concc_retiene_ibr.
     */
    public static function incluyeRetieneIbr(): bool
    {
        return self::incluyeTipoAlicuotaRetiene()
            && ! EntornoEmpresaSupport::esElBierzo();
    }

    public static function leeConcciva(): bool
    {
        return ! EntornoEmpresaSupport::esFerli();
    }

    /**
     * Tabla compras.ccostcomp (AGG). Ferli y El Bierzo no la tienen.
     * Crown usa ccosvtcomp: no leer ni escribir ccostcomp ahí.
     */
    public static function leeCcostcomp(): bool
    {
        return ! EntornoEmpresaSupport::esFerli()
            && ! EntornoEmpresaSupport::esCrown()
            && ! EntornoEmpresaSupport::esElBierzo();
    }
}
