<?php

declare(strict_types=1);

namespace App\Support\Contable\Anita;

/**
 * Qué va a ctamov vs subdiario al sincronizar un asiento ERP con Anita.
 *
 * - Espejo importado (`anita_origen` subdiario/subhist, sin copia_de): al editar cuentas
 *   se empuja al subdiario (es la fuente del mayor de ese comprobante).
 * - Todo lo nacido en ERP (alta ABM, copia/reclasificación, transferencia FAC PXSOL/ARCA):
 *   siempre ctamov. Aunque en octubre hubiera FAC paralela en subd, no se reescribe subd
 *   en cada save; nov/2026 ya no hay esas FAC en subd.
 *
 * Incidente: copia Kangoo 825110 omitida el 24/nov/2026 por anita_origen=subdiario.
 */
final class AsientoCtamovAltaSupport
{
    /**
     * Alta/copia ABM: forzar ctamov aunque arrastre anita_origen nativo.
     *
     * @param  array<string, mixed>  $data
     */
    public static function esAltaOCopiaErp(array $data): bool
    {
        if (filter_var($data['forzar_ctamov'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        return (int) ($data['copia_de_numeroasiento'] ?? 0) > 0;
    }

    /**
     * Solo espejo importado puro → sync subdiario. Transferencia y resto → ctamov.
     *
     * @param  array<string, mixed>  $data
     */
    public static function debeSincronizarSubdiarioNativo(array $data): bool
    {
        if (self::esAltaOCopiaErp($data)) {
            return false;
        }

        $origen = strtolower(trim((string) ($data['anita_origen'] ?? '')));

        return in_array($origen, ['subdiario', 'subhist'], true);
    }
}
