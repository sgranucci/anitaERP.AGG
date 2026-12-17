<?php

namespace App\Support\Contable\ConciliacionBancaria;

final class ConciliacionBancariaHashSupport
{
    /**
     * @param  array<string, mixed>  $movimiento
     */
    public static function hashContable(int $cuentacajaId, array $movimiento): string
    {
        return self::hashConDescripcion($cuentacajaId, $movimiento, trim((string) ($movimiento['descripcion'] ?? '')));
    }

    /**
     * Hash con el que el movimiento quedó marcado, si alguna variante de la descripción lo está.
     * Las marcas viejas se grabaron con la descripción completa («X Ch: N» o «X Ch N»); después
     * el texto puede ganar o normalizar el « Ch: N». Sin marca, el hash es el de la descripción completa.
     *
     * @param  array<string, mixed>  $movimiento
     * @param  array<string, mixed>  $hashesMarcados  hash => true
     */
    public static function resolverHashContable(int $cuentacajaId, array $movimiento, array $hashesMarcados): string
    {
        $candidatos = self::hashesContableCandidatos($cuentacajaId, $movimiento);
        foreach ($candidatos as $hash) {
            if (isset($hashesMarcados[$hash])) {
                return $hash;
            }
        }

        return $candidatos[0];
    }

    /**
     * @param  array<string, mixed>  $movimiento
     * @return list<string>
     */
    public static function hashesContableCandidatos(int $cuentacajaId, array $movimiento): array
    {
        $completa = trim((string) ($movimiento['descripcion'] ?? ''));
        $descripciones = [
            $completa,
            self::descripcionEstableParaHash($movimiento),
            trim(preg_replace('/\bCh:\s*(\d+)/u', 'Ch $1', $completa) ?? $completa),
            trim(preg_replace('/\bCh:\s*(\d+)/u', 'CH $1', $completa) ?? $completa),
        ];

        $hashes = [];
        foreach (array_unique($descripciones) as $desc) {
            $hashes[] = self::hashConDescripcion($cuentacajaId, $movimiento, $desc);
        }

        return $hashes;
    }

    /**
     * @param  array<string, mixed>  $movimiento
     */
    private static function hashConDescripcion(int $cuentacajaId, array $movimiento, string $descripcion): string
    {
        $payload = implode('|', [
            $cuentacajaId,
            (string) ($movimiento['origen'] ?? 'mayor'),
            (string) ($movimiento['fecha'] ?? ''),
            (string) ($movimiento['nro_asiento'] ?? ''),
            (string) ($movimiento['tipo_comp'] ?? ''),
            (string) ($movimiento['nro'] ?? ''),
            number_format((float) ($movimiento['debe'] ?? 0), 2, '.', ''),
            number_format((float) ($movimiento['haber'] ?? 0), 2, '.', ''),
            mb_substr($descripcion, 0, 120),
        ]);

        return hash('sha256', $payload);
    }

    /**
     * Descripción sin el sufijo « Ch: N» que el mayor agrega después (cheque vigente del canje).
     *
     * @param  array<string, mixed>  $movimiento
     */
    public static function descripcionEstableParaHash(array $movimiento): string
    {
        $desc = trim((string) ($movimiento['descripcion'] ?? ''));
        // Sufijo de vínculo al cheque vigente (enriquecido post-conciliación).
        $desc = preg_replace('/\s+Ch:\s*\d+\s*$/u', '', $desc) ?? $desc;

        return trim($desc);
    }

    public static function hashBanco(int $cuentacajaId, string $dedupeHash): string
    {
        return hash('sha256', $cuentacajaId.'|'.$dedupeHash);
    }

    /**
     * Importe firmado desde el mayor (cuenta banco activo: debe − haber).
     *
     * @param  array<string, mixed>  $movimiento
     */
    public static function importeFirmadoContable(array $movimiento): float
    {
        return round((float) ($movimiento['debe'] ?? 0) - (float) ($movimiento['haber'] ?? 0), 2);
    }

    /**
     * @param  array<string, mixed>  $movimiento
     */
    public static function importeFirmadoBanco(array $movimiento): float
    {
        $monto = (float) ($movimiento['amount'] ?? 0);
        $tipo = strtoupper(trim((string) ($movimiento['debit_credit_type'] ?? '')));

        if ($tipo === 'D') {
            return round(-abs($monto), 2);
        }

        return round(abs($monto), 2);
    }
}
