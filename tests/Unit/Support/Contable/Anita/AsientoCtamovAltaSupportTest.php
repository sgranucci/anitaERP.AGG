<?php

declare(strict_types=1);

namespace Tests\Unit\Support\Contable\Anita;

use App\Support\Contable\Anita\AsientoCtamovAltaSupport;
use PHPUnit\Framework\TestCase;

class AsientoCtamovAltaSupportTest extends TestCase
{
    public function test_espejo_nativo_subdiario_sincroniza_subd_no_ctamov(): void
    {
        $data = [
            'anita_origen' => 'subdiario',
            'numeroasiento' => 7993914,
            'copia_de_numeroasiento' => null,
        ];

        $this->assertTrue(AsientoCtamovAltaSupport::debeSincronizarSubdiarioNativo($data));
        $this->assertFalse(AsientoCtamovAltaSupport::esAltaOCopiaErp($data));
    }

    public function test_copia_con_origen_subdiario_va_a_ctamov(): void
    {
        $data = [
            'anita_origen' => 'subdiario',
            'numeroasiento' => 825110,
            'copia_de_numeroasiento' => 7993914,
        ];

        $this->assertFalse(AsientoCtamovAltaSupport::debeSincronizarSubdiarioNativo($data));
        $this->assertTrue(AsientoCtamovAltaSupport::esAltaOCopiaErp($data));
    }

    public function test_forzar_ctamov_en_alta_abm(): void
    {
        $data = [
            'anita_origen' => 'subdiario',
            'forzar_ctamov' => true,
        ];

        $this->assertTrue(AsientoCtamovAltaSupport::esAltaOCopiaErp($data));
        $this->assertFalse(AsientoCtamovAltaSupport::debeSincronizarSubdiarioNativo($data));
    }

    public function test_asiento_erp_puro_no_es_subdiario_nativo(): void
    {
        $data = [
            'anita_origen' => null,
            'numeroasiento' => 900001,
        ];

        $this->assertFalse(AsientoCtamovAltaSupport::debeSincronizarSubdiarioNativo($data));
        $this->assertFalse(AsientoCtamovAltaSupport::esAltaOCopiaErp($data));
    }

    public function test_transferencia_fac_no_sincroniza_subdiario(): void
    {
        $data = [
            'anita_origen' => 'transferencia',
            'anita_tipo' => 'FAC',
            'anita_letra' => 'A',
            'anita_sucursal' => 131,
            'anita_nro' => 2070,
            'numeroasiento' => 844539,
        ];

        $this->assertFalse(AsientoCtamovAltaSupport::debeSincronizarSubdiarioNativo($data));
        $this->assertFalse(AsientoCtamovAltaSupport::esAltaOCopiaErp($data));
    }
}
