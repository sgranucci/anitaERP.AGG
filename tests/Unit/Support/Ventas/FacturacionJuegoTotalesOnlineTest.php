<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Ventas;

use App\Models\Caja\Flash\FlashCrown;
use App\Support\Ventas\FacturacionJuegoTipoSupport;
use App\Support\Ventas\FacturacionJuegoTotalesSupport;
use PHPUnit\Framework\TestCase;

final class FacturacionJuegoTotalesOnlineTest extends TestCase
{
    public function test_resultado_online_desde_ol_win_y_bs_win(): void
    {
        $flash = new FlashCrown();
        $flash->forceFill([
            'ol_win' => 1250.50,
            'bs_win' => -320.10,
            'ad_win' => 88.25,
            'proc_del_rio' => ' ',
            'proc_betsur' => '*',
            'proc_apuestas' => ' ',
        ]);

        self::assertSame(
            1250.50,
            FacturacionJuegoTotalesSupport::resultadoRubro($flash, FacturacionJuegoTipoSupport::RUBRO_DEL_RIO),
        );
        self::assertSame(
            -320.10,
            FacturacionJuegoTotalesSupport::resultadoRubro($flash, FacturacionJuegoTipoSupport::RUBRO_BETSUR),
        );
        self::assertSame(
            88.25,
            FacturacionJuegoTotalesSupport::resultadoRubro($flash, FacturacionJuegoTipoSupport::RUBRO_APUESTAS),
        );
        self::assertFalse(
            FacturacionJuegoTotalesSupport::procesado($flash, FacturacionJuegoTipoSupport::RUBRO_DEL_RIO),
        );
        self::assertTrue(
            FacturacionJuegoTotalesSupport::procesado($flash, FacturacionJuegoTipoSupport::RUBRO_BETSUR),
        );
        self::assertFalse(
            FacturacionJuegoTotalesSupport::procesado($flash, FacturacionJuegoTipoSupport::RUBRO_APUESTAS),
        );
    }

    public function test_resultado_online_desde_valores_del_dia(): void
    {
        $valores = [
            'ol_win' => 100.5,
            'bs_win' => -20.25,
            'ad_win' => 3.0,
        ];

        self::assertSame(
            100.5,
            FacturacionJuegoTotalesSupport::resultadoOnlineDesdeValores($valores, FacturacionJuegoTipoSupport::RUBRO_DEL_RIO),
        );
        self::assertSame(
            -20.25,
            FacturacionJuegoTotalesSupport::resultadoOnlineDesdeValores($valores, FacturacionJuegoTipoSupport::RUBRO_BETSUR),
        );
        self::assertSame(
            3.0,
            FacturacionJuegoTotalesSupport::resultadoOnlineDesdeValores($valores, FacturacionJuegoTipoSupport::RUBRO_APUESTAS),
        );
        self::assertSame(
            0.0,
            FacturacionJuegoTotalesSupport::resultadoOnlineDesdeValores($valores, FacturacionJuegoTipoSupport::RUBRO_MESA),
        );
    }

    public function test_rubros_incluye_online_betsur_y_apuestas(): void
    {
        $rubros = FacturacionJuegoTipoSupport::rubros();
        self::assertContains(FacturacionJuegoTipoSupport::RUBRO_DEL_RIO, $rubros);
        self::assertContains(FacturacionJuegoTipoSupport::RUBRO_BETSUR, $rubros);
        self::assertContains(FacturacionJuegoTipoSupport::RUBRO_APUESTAS, $rubros);
        self::assertTrue(FacturacionJuegoTipoSupport::esOnline(FacturacionJuegoTipoSupport::RUBRO_DEL_RIO));
        self::assertTrue(FacturacionJuegoTipoSupport::esOnline(FacturacionJuegoTipoSupport::RUBRO_APUESTAS));
        self::assertFalse(FacturacionJuegoTipoSupport::esOnline(FacturacionJuegoTipoSupport::RUBRO_SLOT));
        self::assertSame(
            FacturacionJuegoTipoSupport::rubrosOnline(),
            [
                FacturacionJuegoTipoSupport::RUBRO_DEL_RIO,
                FacturacionJuegoTipoSupport::RUBRO_BETSUR,
                FacturacionJuegoTipoSupport::RUBRO_APUESTAS,
            ],
        );
    }
}
