<?php

namespace App\Support\Ventas;

/**
 * Clasifica líneas del pack: papel (impresora / PDF Acrobat), NAS (archivo) y Mail.
 */
final class ComprobanteImpresionPackSupport
{
    public static function esNas(array $linea): bool
    {
        if (($linea['medio'] ?? '') === 'ARCHIVO') {
            return true;
        }

        return ! empty($linea['es_nas']);
    }

    public static function esMail(array $linea): bool
    {
        if (($linea['medio'] ?? '') === 'MAIL') {
            return true;
        }

        return ! empty($linea['es_mail']);
    }

    public static function vaAlPdfSesion(array $linea): bool
    {
        if (self::esNas($linea) || self::esMail($linea)) {
            return false;
        }

        return (bool) ($linea['incluir_en_pdf_sesion'] ?? true);
    }

    /**
     * @param  list<array<string, mixed>>  $pack
     * @param  list<int>|null  $idxsElegidos
     * @return array{papel: list<int>, nas: list<int>, mail: list<int>}
     */
    public static function idxsPapelYNas(array $pack, ?array $idxsElegidos, bool $soloCopia): array
    {
        $papel = [];
        $nas = [];
        $mail = [];

        foreach ($pack as $idx => $linea) {
            $lineaArr = is_array($linea) ? $linea : [];
            $esNas = self::esNas($lineaArr);
            $esMail = self::esMail($lineaArr);
            if ($soloCopia) {
                if ($idxsElegidos !== null && in_array((int) $idx, $idxsElegidos, true)) {
                    if ($esMail) {
                        $mail[] = (int) $idx;
                    } elseif ($esNas) {
                        $nas[] = (int) $idx;
                    } else {
                        $papel[] = (int) $idx;
                    }
                }

                continue;
            }

            if ($esMail) {
                $esEnvio = ($lineaArr['formulario'] ?? '') === ComprobanteImpresionFormulario::ENVIO;
                if ($esEnvio && $idxsElegidos !== null && ! in_array((int) $idx, $idxsElegidos, true)) {
                    continue;
                }
                $mail[] = (int) $idx;

                continue;
            }

            if ($esNas) {
                $esEnvio = ($lineaArr['formulario'] ?? '') === ComprobanteImpresionFormulario::ENVIO;
                if ($esEnvio && $idxsElegidos !== null && ! in_array((int) $idx, $idxsElegidos, true)) {
                    continue;
                }
                $nas[] = (int) $idx;

                continue;
            }

            if ($idxsElegidos === null || in_array((int) $idx, $idxsElegidos, true)) {
                $papel[] = (int) $idx;
            }
        }

        return ['papel' => $papel, 'nas' => $nas, 'mail' => $mail];
    }

    /**
     * Reusa el PDF de papel del mismo documento para no volver a renderizar el NAS.
     *
     * @param  array<string, mixed>  $lineaNas
     * @param  array<int, array<string, mixed>>  $resultadosPapel
     */
    public static function pdfReusoParaNas(array $lineaNas, array $resultadosPapel): ?string
    {
        $formulario = (string) ($lineaNas['formulario'] ?? '');
        $documentoId = (int) ($lineaNas['documento_id'] ?? 0);
        $leyenda = (string) ($lineaNas['leyenda'] ?? '');
        $mismoLeyenda = null;
        $original = null;
        $cualquiera = null;

        foreach ($resultadosPapel as $resultado) {
            if (self::esNas($resultado) || self::esMail($resultado)) {
                continue;
            }
            if ((string) ($resultado['formulario'] ?? '') !== $formulario) {
                continue;
            }
            if ((int) ($resultado['documento_id'] ?? 0) !== $documentoId) {
                continue;
            }
            $ruta = (string) ($resultado['pdf_path'] ?? '');
            if ($ruta === '' || ! is_file($ruta)) {
                continue;
            }
            $cualquiera ??= $ruta;
            $leyendaPapel = (string) ($resultado['leyenda'] ?? '');
            if (strcasecmp($leyendaPapel, $leyenda) === 0) {
                $mismoLeyenda = $ruta;
            }
            if (self::esLeyendaOriginal($leyendaPapel)) {
                $original ??= $ruta;
            }
        }

        return $mismoLeyenda ?? $original ?? $cualquiera;
    }

    public static function esOriginal(array $linea): bool
    {
        $codigo = strtoupper(trim((string) ($linea['copia_codigo'] ?? '')));
        $leyenda = strtoupper(trim((string) ($linea['leyenda'] ?? '')));

        return $codigo === 'ORI' || $codigo === 'ORIGINAL' || self::esLeyendaOriginal($leyenda);
    }

    public static function esLeyendaOriginal(string $leyenda): bool
    {
        $texto = strtoupper(trim($leyenda));

        return $texto === 'ORIGINAL' || $texto === 'ORI';
    }
}
