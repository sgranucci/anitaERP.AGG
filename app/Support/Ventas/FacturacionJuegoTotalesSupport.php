<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Caja\Flash\FlashCrown;
use App\Support\Caja\Flash\FlashCrownCalculoSupport;

/**
 * Totales por rubro desde flash_crown (paridad genera_datos en p-resultado.c + online/Betsur).
 */
final class FacturacionJuegoTotalesSupport
{
    public static function resultadoMesa(FlashCrown $flash): float
    {
        return round(
            (float) $flash->blackjack_r
            + (float) $flash->wheel_r
            + (float) $flash->baccarat_r
            + (float) $flash->caribbean_r
            + (float) $flash->poker_r
            + (float) $flash->crap_r
            + (float) $flash->seven_r
            + (float) $flash->super_peek_r
            + (float) $flash->multi_r,
            2,
        );
    }

    /**
     * p-resultado.c vigente (ventas/, 2024): resulol.slot_r; sin fila en resulol, resul_slot_r.
     * El soft_count no entra desde 09/2019.
     */
    public static function resultadoSlot(FlashCrown $flash): float
    {
        return round((float) $flash->slot_r, 2);
    }

    public static function resultadoRuletaEl(FlashCrown $flash): float
    {
        return round((float) $flash->ruleta_el_r, 2);
    }

    public static function resultadoDelRio(FlashCrown $flash): float
    {
        return round((float) $flash->ol_win, 2);
    }

    public static function resultadoBetsur(FlashCrown $flash): float
    {
        return round((float) $flash->bs_win, 2);
    }

    public static function resultadoApuestas(FlashCrown $flash): float
    {
        return round((float) ($flash->ad_win ?? 0), 2);
    }

    /**
     * Win online del día. La carga vive en casino online; flash.ol_win no se persiste.
     *
     * @param  array<string, mixed>  $valores  claves ol_win / bs_win / ad_win
     */
    public static function resultadoOnlineDesdeValores(array $valores, string $rubro): float
    {
        $clave = match ($rubro) {
            FacturacionJuegoTipoSupport::RUBRO_DEL_RIO => 'ol_win',
            FacturacionJuegoTipoSupport::RUBRO_BETSUR => 'bs_win',
            FacturacionJuegoTipoSupport::RUBRO_APUESTAS => 'ad_win',
            default => null,
        };
        if ($clave === null) {
            return 0.0;
        }

        return round((float) ($valores[$clave] ?? 0), 2);
    }

    public static function resultadoOnlineVivo(string $fechaYmd, string $rubro): float
    {
        return self::resultadoOnlineDesdeValores(
            FlashCrownCalculoSupport::valoresOnlineGlobal($fechaYmd),
            $rubro,
        );
    }

    public static function resultadoRubro(FlashCrown $flash, string $rubro): float
    {
        return match ($rubro) {
            FacturacionJuegoTipoSupport::RUBRO_MESA => self::resultadoMesa($flash),
            FacturacionJuegoTipoSupport::RUBRO_SLOT => self::resultadoSlot($flash),
            FacturacionJuegoTipoSupport::RUBRO_RULETA_EL => self::resultadoRuletaEl($flash),
            FacturacionJuegoTipoSupport::RUBRO_DEL_RIO => self::resultadoDelRio($flash),
            FacturacionJuegoTipoSupport::RUBRO_BETSUR => self::resultadoBetsur($flash),
            FacturacionJuegoTipoSupport::RUBRO_APUESTAS => self::resultadoApuestas($flash),
            default => 0.0,
        };
    }

    public static function esCero(float $monto): bool
    {
        return abs($monto) < 0.009;
    }

    public static function procesado(FlashCrown $flash, string $rubro): bool
    {
        $flag = match ($rubro) {
            FacturacionJuegoTipoSupport::RUBRO_MESA => (string) ($flash->proc_mesa ?? ' '),
            FacturacionJuegoTipoSupport::RUBRO_SLOT => (string) ($flash->proc_slot ?? ' '),
            FacturacionJuegoTipoSupport::RUBRO_RULETA_EL => (string) ($flash->proc_ruleta_el ?? ' '),
            FacturacionJuegoTipoSupport::RUBRO_DEL_RIO => (string) ($flash->proc_del_rio ?? ' '),
            FacturacionJuegoTipoSupport::RUBRO_BETSUR => (string) ($flash->proc_betsur ?? ' '),
            FacturacionJuegoTipoSupport::RUBRO_APUESTAS => (string) ($flash->proc_apuestas ?? ' '),
            default => '*',
        };

        return trim($flag) === '*';
    }
}
