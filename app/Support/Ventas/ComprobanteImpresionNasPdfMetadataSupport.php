<?php

namespace App\Support\Ventas;

use setasign\Fpdi\Fpdi;

/**
 * Inyecta metadatos PDF (Title/Author/Subject/Keywords) solo en la copia que va al NAS.
 * No modifica el PDF de papel/sesión: escribe un temporal nuevo.
 */
final class ComprobanteImpresionNasPdfMetadataSupport
{
    /**
     * @param  array{
     *   cuit?: string|null,
     *   codigo?: string|null,
     *   fecha?: string|null,
     *   nombre?: string|null,
     *   formulario?: string|null
     * }  $meta
     */
    public static function prepararCopiaConMetadatos(string $rutaPdfOrigen, array $meta): string
    {
        if (! is_file($rutaPdfOrigen)) {
            throw new \RuntimeException('PDF inexistente para metadatos NAS: '.$rutaPdfOrigen);
        }

        $cuit = ComprobanteImpresionNasPathSupport::cuitConGuiones((string) ($meta['cuit'] ?? ''));
        $codigo = trim((string) ($meta['codigo'] ?? ''));
        $fecha = ComprobanteImpresionNasPathSupport::normalizarFechaYmd((string) ($meta['fecha'] ?? ''))
            ?? trim((string) ($meta['fecha'] ?? ''));
        $nombre = trim((string) ($meta['nombre'] ?? ''));
        $formulario = trim((string) ($meta['formulario'] ?? ComprobanteImpresionFormulario::FACTURA));
        $etiqueta = ComprobanteImpresionFormulario::etiquetas()[$formulario] ?? $formulario;

        $titulo = trim(implode(' — ', array_filter([$codigo !== '' ? $codigo : $etiqueta, $nombre])));
        if ($titulo === '') {
            $titulo = 'Comprobante '.$etiqueta;
        }

        $autor = $cuit !== '' ? $cuit : config('app.name', 'anitaERP');
        $asunto = trim($etiqueta.($fecha !== '' ? ' '.$fecha : '').($cuit !== '' ? ' CUIT '.$cuit : ''));
        $keywords = implode('; ', array_filter([
            $cuit !== '' ? 'CUIT '.$cuit : null,
            $cuit !== '' ? CuitFormatoValidacionSupport::soloDigitos($cuit) : null,
            $codigo !== '' ? $codigo : null,
            $fecha !== '' ? $fecha : null,
            $etiqueta,
            $nombre !== '' ? $nombre : null,
            'anitaERP',
            'comprobante',
        ]));

        $destino = tempnam(sys_get_temp_dir(), 'nas_pdf_');
        if ($destino === false) {
            throw new \RuntimeException('No se pudo crear temporal para metadatos NAS');
        }
        $destinoPdf = $destino.'.pdf';
        @unlink($destino);

        try {
            $pdf = new Fpdi;
            $pdf->SetTitle($titulo, true);
            $pdf->SetAuthor($autor, true);
            $pdf->SetSubject($asunto, true);
            $pdf->SetKeywords($keywords, true);
            $pdf->SetCreator(config('app.name', 'anitaERP'), true);

            $pageCount = $pdf->setSourceFile($rutaPdfOrigen);
            for ($pagina = 1; $pagina <= $pageCount; $pagina++) {
                $tpl = $pdf->importPage($pagina);
                $size = $pdf->getTemplateSize($tpl);
                $orientacion = ($size['width'] > $size['height']) ? 'L' : 'P';
                $pdf->AddPage($orientacion, [$size['width'], $size['height']]);
                $pdf->useTemplate($tpl);
            }

            $pdf->Output('F', $destinoPdf);
        } catch (\Throwable $e) {
            @unlink($destinoPdf);
            throw $e;
        }

        if (! is_file($destinoPdf)) {
            throw new \RuntimeException('Falló la generación del PDF con metadatos NAS');
        }

        return $destinoPdf;
    }
}
