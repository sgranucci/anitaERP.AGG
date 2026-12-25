<?php

namespace App\Support\Contable;

use App\Models\Contable\Asiento;
use App\Support\Configuracion\SistemaNumeradorSupport;

/**
 * Numerador de asientos propio del ERP (sistema_numerador 'contable.asiento' por empresa).
 * Con la fila activa y numera_en_erp, el número no se pide al numerador de Anita
 * (501 / numabm a-ctamov.c) ni se consulta ctamov: el rango ERP arranca por encima de
 * todo lo que numera Anita, así que no puede chocar.
 */
final class AsientoNumeradorErpSupport
{
    public const CODIGO = 'contable.asiento';

    public static function habilitado(int $empresaId): bool
    {
        return $empresaId > 0 && SistemaNumeradorSupport::numeraEnErp(self::CODIGO, $empresaId);
    }

    /**
     * Próximo número del ERP, o null si la empresa sigue numerando en Anita.
     */
    public static function reservarSiHabilitado(int $empresaId): ?int
    {
        return SistemaNumeradorSupport::reservarAutonomoSiNumeraEnErp(
            self::CODIGO,
            $empresaId,
            0,
            static fn (int $numero): bool => Asiento::query()
                ->where('empresa_id', $empresaId)
                ->where('numeroasiento', $numero)
                ->exists(),
        );
    }
}
