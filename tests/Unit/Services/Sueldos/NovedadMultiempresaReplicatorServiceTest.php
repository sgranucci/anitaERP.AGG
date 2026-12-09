<?php

namespace Tests\Unit\Services\Sueldos;

use App\Models\Sueldos\Concepto_Sueldos;
use App\Models\Sueldos\Novedad_Sueldos;
use App\Services\Sueldos\NovedadMultiempresaReplicatorService;
use PHPUnit\Framework\TestCase;

class NovedadMultiempresaReplicatorServiceTest extends TestCase
{
    public function test_replica_codigos_de_vacaciones(): void
    {
        foreach ([420, 422, 423, 430] as $codigo) {
            $novedad = new Novedad_Sueldos(['concepto_codigo' => $codigo]);
            $this->assertTrue(
                NovedadMultiempresaReplicatorService::esNovedadVacacionesReplicable($novedad),
                "Código {$codigo} debería replicarse"
            );
        }
    }

    public function test_no_replica_guarderia_196(): void
    {
        $concepto = new Concepto_Sueldos([
            'codigo' => 196,
            'momento' => 'mensual',
            'descripcion' => 'ADICIONAL GUARDERIA NO REM.',
        ]);
        $novedad = new Novedad_Sueldos(['concepto_codigo' => 196, 'concepto_id' => 46]);
        $novedad->setRelation('concepto', $concepto);

        $this->assertFalse(
            NovedadMultiempresaReplicatorService::esNovedadVacacionesReplicable($novedad)
        );
    }

    public function test_replica_por_momento_vacaciones(): void
    {
        $concepto = new Concepto_Sueldos([
            'codigo' => 9999,
            'momento' => 'vacaciones_1q',
        ]);
        $novedad = new Novedad_Sueldos(['concepto_codigo' => 9999]);
        $novedad->setRelation('concepto', $concepto);

        $this->assertTrue(
            NovedadMultiempresaReplicatorService::esNovedadVacacionesReplicable($novedad)
        );
    }
}
