<?php

namespace Tests\Unit\Support\Contable\ConciliacionBancaria;

use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMarcaSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Estado “al día”: una marca con fecha_conciliacion posterior al corte del período
 * no debe ocultar el movimiento al mirar ese mes (p. ej. marca 11/12 vs Excel de noviembre).
 */
class ConciliacionBancariaCorteMarcaTest extends TestCase
{
    public function test_hashes_con_corte_excluyen_marcas_posteriores(): void
    {
        if (! Schema::hasTable('conciliacion_bancaria_marca')) {
            $this->markTestSkipped('Sin tabla conciliacion_bancaria_marca.');
        }

        $empresaId = 1;
        $cuentacajaId = 52;
        $hash = '0fca6d6b148697200ad804b7369ab235eae334b91e29f82b22fb7ad9f8b86f87';

        $marca = DB::table('conciliacion_bancaria_marca')
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('lado', ConciliacionBancariaMarcaSupport::LADO_BANCO)
            ->where('hash', $hash)
            ->whereDate('fecha_conciliacion', '2026-12-11')
            ->first();

        if ($marca === null) {
            $this->markTestSkipped('No está la marca DEB.INTERN 7.5M del 11/12 (cuenta 127).');
        }

        $sinCorte = ConciliacionBancariaMarcaSupport::hashes($empresaId, $cuentacajaId);
        $alCorteNov = ConciliacionBancariaMarcaSupport::hashes($empresaId, $cuentacajaId, '2026-11-30');

        $this->assertArrayHasKey(
            $hash,
            $sinCorte[ConciliacionBancariaMarcaSupport::LADO_BANCO],
            'Sin corte, la marca de diciembre cuenta como conciliado.',
        );
        $this->assertArrayNotHasKey(
            $hash,
            $alCorteNov[ConciliacionBancariaMarcaSupport::LADO_BANCO],
            'Al 30/11 esa marca aún no existía: el movimiento sigue pendiente en noviembre.',
        );
    }
}
