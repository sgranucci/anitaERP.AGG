<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaGastoDocumentoSupport;
use RuntimeException;
use Tests\TestCase;

class ConciliacionBancariaGastoDocumentoFechaTest extends TestCase
{
    public function test_fecha_vacia_usa_el_ultimo_dia_del_mes(): void
    {
        $this->assertSame(
            '2026-11-30',
            ConciliacionBancariaGastoDocumentoSupport::normalizarFechaEgreso(null, 11, 2026),
        );
        $this->assertSame(
            '2026-11-30',
            ConciliacionBancariaGastoDocumentoSupport::normalizarFechaEgreso('  ', 11, 2026),
        );
    }

    public function test_acepta_un_dia_dentro_del_periodo(): void
    {
        $this->assertSame(
            '2026-11-12',
            ConciliacionBancariaGastoDocumentoSupport::normalizarFechaEgreso('2026-11-12', 11, 2026),
        );
    }

    public function test_rechaza_un_dia_fuera_del_periodo(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tiene que estar dentro de 11/2026');

        ConciliacionBancariaGastoDocumentoSupport::normalizarFechaEgreso('2026-12-01', 11, 2026);
    }

    public function test_rechaza_una_fecha_invalida(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no es válida');

        ConciliacionBancariaGastoDocumentoSupport::normalizarFechaEgreso('no-es-fecha', 11, 2026);
    }
}
