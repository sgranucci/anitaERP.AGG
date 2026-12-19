<?php

namespace App\Support\Compras\Retencion;

use App\Support\Configuracion\EntornoEmpresaSupport;

/**
 * Diferencias de esquema Anita (módulo compras / retenciones) por instalación.
 *
 * Calzados Ferli y Crown:
 * - `retencion` y `retiva` no tienen base / cant_per / valor_unit.
 * - `retmov`, `retimov`, `retsmov` y `retibrmov` no tienen columna `*_empresa`.
 * - `provibr` usa `proib_porc_noins` (sin la "c" final de otras instalaciones).
 *
 * El Bierzo (porcinos):
 * - Retenciones IIBB CABA/Capital viven en `retibmov` (prefijo `retibv_*`),
 *   no en `retibrmov`. `retibv_tipo_ret = 'C'` = Capital.
 * - `retibrmov` local no tiene `retibr_empresa` ni `retibr_provincia`.
 */
final class AnitaRetencionEsquemaSupport
{
    public static function retencionIncluyeBasePeriodoValor(): bool
    {
        return ! EntornoEmpresaSupport::esFerli() && ! EntornoEmpresaSupport::esCrown();
    }

    public static function retivaIncluyeBasePeriodoValor(): bool
    {
        return ! EntornoEmpresaSupport::esFerli() && ! EntornoEmpresaSupport::esCrown();
    }

    public static function iibbCampoPorcNoInscripto(): string
    {
        return EntornoEmpresaSupport::esFerli() ? 'proib_porc_noins' : 'proib_porc_noinsc';
    }

    /**
     * Ferli no tiene `*_empresa` en retmov, retimov, retsmov ni retibrmov.
     * Crown no tiene retv_empresa, retiv_empresa ni retibr_empresa (sí retsv_empresa).
     * El Bierzo: retibrmov/retibmov tampoco traen columna empresa.
     * El flag apaga el filtro en las lecturas para no mandar una columna inexistente.
     */
    public static function movimientosTienenColumnaEmpresa(): bool
    {
        return ! EntornoEmpresaSupport::esFerli()
            && ! EntornoEmpresaSupport::esCrown()
            && ! EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * Ferli / El Bierzo: `retibrmov` no tiene `retibr_provincia`.
     * Ferli: el agente es solo CABA. Bierzo CABA usa `retibmov` (ver usaRetibmovCapital).
     */
    public static function retibrmovTieneProvincia(): bool
    {
        return ! EntornoEmpresaSupport::esFerli() && ! EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * El Bierzo graba retenciones IIBB de Capital (AGIP) en `retibmov` (retibv_*),
     * tabla distinta a `retibrmov` del resto de instalaciones.
     */
    public static function usaRetibmovCapital(): bool
    {
        return EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * Ferli: `venta` no tiene `ven_empresa` (una sola compañía en Anita).
     */
    public static function ventaTieneColumnaEmpresa(): bool
    {
        return ! EntornoEmpresaSupport::esFerli();
    }

    /**
     * Ferli y Crown: `compra` no tiene `com_empresa` (Informix 217 si se filtra).
     */
    public static function compraTieneColumnaEmpresa(): bool
    {
        return ! EntornoEmpresaSupport::esFerli() && ! EntornoEmpresaSupport::esCrown();
    }

    /**
     * Ferli y El Bierzo: `compra` no tiene `com_es_fce`.
     */
    public static function compraTieneColumnaEsFce(): bool
    {
        return ! EntornoEmpresaSupport::esFerli() && ! EntornoEmpresaSupport::esElBierzo();
    }
}
