<?php

namespace App\Support\Ventas;

/**
 * Remito Z (F5 / asignar kilos Villafranca).
 * Se persiste en remito.origen = asignakilos (Anita: penm_ref_tipo Z).
 * El COT lo excluye siempre (ERP, pendmae y comprob).
 */
final class RemitoZSupport
{
    public const ORIGEN = 'asignakilos';

    /** Valor Informix char(3) histórico en WHERE de p-cot / import. */
    public const REF_TIPO_ANITA_PAD = 'Z  ';

    public static function esOrigen(?string $origen): bool
    {
        return trim((string) $origen) === self::ORIGEN;
    }

    public static function esRemito(object $remito): bool
    {
        return self::esOrigen($remito->origen ?? null);
    }

    /** Anita pendmae: penm_ref_tipo Z (con o sin padding). */
    public static function esRefTipoAnita(?string $refTipo): bool
    {
        return strtoupper(trim((string) $refTipo)) === 'Z';
    }

    /** Fragmento WHERE Informix para excluir remito Z en pendmae. */
    public static function sqlExcluyeRefTipoAnita(string $columna = 'penm_ref_tipo'): string
    {
        return ' AND '.$columna." <> '".self::REF_TIPO_ANITA_PAD."' ";
    }
}
