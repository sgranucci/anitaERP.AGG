<?php

declare(strict_types=1);

namespace App\Support\Compras;

/**
 * Marca visible de legajos devueltos a COMPRAS (diferencia de importe, rechazo, etc.).
 * Prefijo en nota_legajo + detección de motivos de historia para bandeja/atajo.
 */
final class OrdencompraLegajoDevueltoSupport
{
    public const PREFIJO_NOTA = 'Devuelto:';

    public static function esNotaDevuelto(?string $nota): bool
    {
        $nota = trim((string) $nota);

        return $nota !== '' && str_starts_with(mb_strtolower($nota), mb_strtolower(self::PREFIJO_NOTA));
    }

    public static function motivoDesdeNota(?string $nota): string
    {
        $nota = trim((string) $nota);
        if (! self::esNotaDevuelto($nota)) {
            return '';
        }
        $resto = trim(mb_substr($nota, mb_strlen(self::PREFIJO_NOTA)));
        // Si había nota previa concatenada con " | ", mostrar solo el motivo de devolución.
        $pipe = mb_strpos($resto, ' | ');
        if ($pipe !== false) {
            return trim(mb_substr($resto, 0, $pipe));
        }

        return $resto;
    }

    /**
     * Arma/actualiza la nota con prefijo Devuelto, conservando texto previo no-devuelto.
     */
    public static function marcarNota(string $motivo, string $detalle = '', ?string $notaActual = null): string
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            $motivo = 'Pendiente de corrección';
        }
        $detalle = trim($detalle);
        $texto = $motivo;
        if ($detalle !== '' && ! str_contains(mb_strtolower($motivo), mb_strtolower(mb_substr($detalle, 0, 40)))) {
            $texto = $motivo.' — '.$detalle;
        }
        $texto = self::PREFIJO_NOTA.' '.mb_substr($texto, 0, 500);

        $previa = trim((string) $notaActual);
        if ($previa !== '' && ! self::esNotaDevuelto($previa)) {
            $texto .= ' | '.mb_substr($previa, 0, 500);
        }

        return mb_substr($texto, 0, 4000);
    }

    /**
     * Quita el prefijo Devuelto al reenviar a CxP; conserva el resto de la nota si había.
     */
    public static function quitarMarca(?string $nota): ?string
    {
        $nota = trim((string) $nota);
        if ($nota === '') {
            return null;
        }
        if (! self::esNotaDevuelto($nota)) {
            return $nota;
        }
        $resto = trim(mb_substr($nota, mb_strlen(self::PREFIJO_NOTA)));
        $pipe = mb_strpos($resto, ' | ');
        if ($pipe === false) {
            return null;
        }
        $previa = trim(mb_substr($resto, $pipe + 3));

        return $previa !== '' ? mb_substr($previa, 0, 4000) : null;
    }

    public static function esObservacionDevolucion(?string $observacion): bool
    {
        $obs = mb_strtolower(trim((string) $observacion));
        if ($obs === '') {
            return false;
        }
        if (str_starts_with($obs, mb_strtolower(self::PREFIJO_NOTA))) {
            return true;
        }
        if (str_contains($obs, 'diferencia de importe')) {
            return true;
        }
        if (str_contains($obs, 'rechazo gastronom')) {
            return true;
        }
        if (str_contains($obs, 'devuelto a compras')) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{observacion?: string|null, leyenda?: string|null}|null  $hist
     */
    public static function esDevueltoPendiente(?string $nota, ?array $hist, bool $enCompras): bool
    {
        if (! $enCompras) {
            return false;
        }
        if (self::esNotaDevuelto($nota)) {
            return true;
        }

        return self::esObservacionDevolucion($hist['observacion'] ?? null)
            || self::esObservacionDevolucion($hist['leyenda'] ?? null);
    }

    /**
     * @param  array{observacion?: string|null, leyenda?: string|null}|null  $hist
     */
    public static function motivoVisible(?string $nota, ?array $hist): string
    {
        $desdeNota = self::motivoDesdeNota($nota);
        if ($desdeNota !== '') {
            return $desdeNota;
        }
        $obs = trim((string) ($hist['observacion'] ?? ''));
        if ($obs !== '') {
            return $obs;
        }

        return trim((string) ($hist['leyenda'] ?? ''));
    }
}
