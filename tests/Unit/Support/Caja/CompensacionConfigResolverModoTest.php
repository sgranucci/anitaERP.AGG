<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Caja;

use App\Models\Caja\Compensacion;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Configuracion\ArbolAprobacionContextoSupport;
use PHPUnit\Framework\TestCase;

/**
 * Tests puros (sin BD) de constantes / etiquetas CMP.
 */
final class CompensacionConfigResolverModoTest extends TestCase
{
    public function test_modos_asiento_y_prefijo(): void
    {
        $this->assertSame('PUENTE', CompensacionConfigSupport::MODO_PUENTE);
        $this->assertSame('DIRECTO', CompensacionConfigSupport::MODO_DIRECTO);
        $this->assertSame('COMP', CompensacionConfigSupport::TIPO_ASIENTO_DEFAULT);
        $this->assertSame('CMP', Compensacion::PREFIJO);
    }

    public function test_defaults_mail_y_reintentos(): void
    {
        $d = CompensacionConfigSupport::defaults();
        $this->assertTrue((bool) $d['mail_activo']);
        $this->assertSame(3, (int) $d['anita_reintentos_max']);
        $this->assertFalse((bool) ($d['anita_rollback_duro'] ?? true));
        $this->assertSame(CompensacionConfigSupport::MODO_PUENTE, $d['modo_asiento_default']);
    }

    public function test_etiqueta_tipo_cp_en_contexto_arbol(): void
    {
        $this->assertSame('compensacion', ArbolAprobacionContextoSupport::entidadTipoAi('CP'));
        $this->assertSame('Compensación cliente-proveedor', ArbolAprobacionContextoSupport::etiquetaTipo('CP'));
    }

    public function test_numero_formateado_sin_persistir(): void
    {
        $cmp = new Compensacion(['numero' => 15]);
        $this->assertSame('CMP 00000015', $cmp->numeroFormateado());
    }
}
