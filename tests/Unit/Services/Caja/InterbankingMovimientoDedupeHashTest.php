<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Caja;

use App\Services\Caja\InterbankingMovimientoPersistenciaService;
use PHPUnit\Framework\TestCase;

/**
 * Débitos IB idénticos (mismo día, voucher 0, mismo importe) no deben compartir hash.
 */
class InterbankingMovimientoDedupeHashTest extends TestCase
{
    public function test_ocurrencia_cero_conserva_hash_historico(): void
    {
        $svc = new InterbankingMovimientoPersistenciaService;
        $mov = $this->movimientoDebAut(9499998);

        $legacy = $svc->dedupeHash(1, '393003227159100', '285', 'ARS', 'anteriores', $mov);
        $occ0 = $svc->dedupeHash(1, '393003227159100', '285', 'ARS', 'anteriores', $mov, 0);

        $this->assertSame($legacy, $occ0);
    }

    public function test_replicas_mismo_importe_tienen_hashes_distintos(): void
    {
        $svc = new InterbankingMovimientoPersistenciaService;
        $mov = $this->movimientoDebAut(9500000);

        $h0 = $svc->dedupeHash(1, '393003227159100', '285', 'ARS', 'anteriores', $mov, 0);
        $h1 = $svc->dedupeHash(1, '393003227159100', '285', 'ARS', 'anteriores', $mov, 1);
        $h2 = $svc->dedupeHash(1, '393003227159100', '285', 'ARS', 'anteriores', $mov, 2);

        $this->assertNotSame($h0, $h1);
        $this->assertNotSame($h0, $h2);
        $this->assertNotSame($h1, $h2);
        $this->assertCount(3, array_unique([$h0, $h1, $h2]));
    }

    /**
     * @return array<string, mixed>
     */
    private function movimientoDebAut(float|int $amount): array
    {
        return [
            // Formato típico de process_date que llega desde la API IB.
            'process_date' => '2026-12-10T00:00:00',
            'voucher_number' => 0,
            'operation_code_ib' => '471',
            'amount' => (float) $amount,
            'debit_credit_type' => 'D',
            'account_cbu' => '                      ',
        ];
    }
}
