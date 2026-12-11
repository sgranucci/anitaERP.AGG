<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Models\Compras\Pagoproveedor;
use App\Support\Compras\PagoproveedorImputacionApSupport;
use App\Support\Compras\PagoproveedorPdfLoteFiltros;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Jurosh\PDFMerge\PDFMerger;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Lista y emite PDF de OPP/OPA por rango de número (estilo Anita): PDF único o ZIP.
 */
class PagoproveedorPdfLoteService
{
    public function __construct(
        private readonly PagoproveedorComprobantePdfService $pagoPdf,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, array<string, mixed>>
     */
    public function listar(array $filtros): Collection
    {
        if (! PagoproveedorPdfLoteFiltros::tieneCriteriosAplicados($filtros)) {
            return collect();
        }

        return $this->query($filtros)
            ->limit(PagoproveedorPdfLoteFiltros::MAX_OP + 1)
            ->get()
            ->map(fn (Pagoproveedor $pago) => $this->fila($pago))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  list<int>  $ids
     * @return array{ruta: string, nombre: string, incluidos: int, faltantes: int}
     */
    public function armarZip(array $filtros, array $ids = []): array
    {
        $pagos = $this->pagosParaEmitir($filtros, $ids);
        if ($pagos->isEmpty()) {
            throw new RuntimeException('No hay órdenes de pago para armar el ZIP.');
        }

        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir, 0775);
        $ruta = $dir.'/op_pdf_'.date('Ymd_His').'_'.uniqid('', true).'.zip';

        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }

        $usados = [];
        $incluidos = 0;
        $faltantes = [];

        foreach ($pagos as $pago) {
            try {
                $archivo = $this->pagoPdf->generarArchivo((int) $pago->id);
                $nombre = $this->nombreUnicoZip($archivo['nombre'], $usados);
                if (! is_readable($archivo['ruta'])) {
                    $faltantes[] = $pago->etiquetaComprobante().' — PDF no legible';
                    continue;
                }
                $zip->addFile($archivo['ruta'], $nombre);
                $zip->setCompressionName($nombre, ZipArchive::CM_STORE);
                $incluidos++;
            } catch (Throwable $e) {
                report($e);
                $faltantes[] = $pago->etiquetaComprobante().' — '.$e->getMessage();
            }
        }

        if ($faltantes !== []) {
            $zip->addFromString(
                'sin_pdf.txt',
                "Órdenes de pago sin PDF en este lote.\n\n".implode("\n", $faltantes)."\n"
            );
        }

        if ($incluidos === 0) {
            $zip->close();
            @unlink($ruta);
            throw new RuntimeException(
                $faltantes !== []
                    ? 'No se pudo generar ningún PDF: '.implode('; ', array_slice($faltantes, 0, 3))
                    : 'No se generó ningún PDF.'
            );
        }

        $zip->close();

        $nombre = $this->nombreLote($filtros, 'zip');

        return [
            'ruta' => $ruta,
            'nombre' => $nombre,
            'incluidos' => $incluidos,
            'faltantes' => count($faltantes),
        ];
    }

    /**
     * Un solo PDF con todas las OP del rango (una tras otra).
     *
     * @param  array<string, mixed>  $filtros
     * @param  list<int>  $ids
     * @return array{ruta: string, nombre: string, incluidos: int, faltantes: int}
     */
    public function armarPdfUnico(array $filtros, array $ids = []): array
    {
        $pagos = $this->pagosParaEmitir($filtros, $ids);
        if ($pagos->isEmpty()) {
            throw new RuntimeException('No hay órdenes de pago para armar el PDF.');
        }

        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir, 0775);
        $stamp = date('Ymd_His').'_'.uniqid('', true);
        $partes = [];
        $faltantes = [];

        try {
            foreach ($pagos as $pago) {
                try {
                    $archivo = $this->pagoPdf->generarArchivo((int) $pago->id);
                    if (! is_readable($archivo['ruta'])) {
                        $faltantes[] = $pago->etiquetaComprobante();
                        continue;
                    }
                    $partes[] = $archivo['ruta'];
                } catch (Throwable $e) {
                    report($e);
                    $faltantes[] = $pago->etiquetaComprobante();
                }
            }

            if ($partes === []) {
                throw new RuntimeException(
                    $faltantes !== []
                        ? 'No se pudo generar ningún PDF: '.implode(', ', array_slice($faltantes, 0, 5))
                        : 'No se generó ningún PDF.'
                );
            }

            $rutaFinal = $dir.'/op_lote_'.$stamp.'.pdf';
            if (count($partes) === 1) {
                if (! @copy($partes[0], $rutaFinal)) {
                    throw new RuntimeException('No se pudo copiar el PDF generado.');
                }
            } else {
                $merger = new PDFMerger;
                foreach ($partes as $parte) {
                    $merger->addPDF($parte, 'all', 'vertical');
                }
                $merger->merge('file', $rutaFinal);
            }

            return [
                'ruta' => $rutaFinal,
                'nombre' => $this->nombreLote($filtros, 'pdf'),
                'incluidos' => count($partes),
                'faltantes' => count($faltantes),
            ];
        } finally {
            // Los PDF individuales viven en storage/pdf/pagoproveedor y se reusan; no borrar.
        }
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  list<int>  $ids
     * @return Collection<int, Pagoproveedor>
     */
    private function pagosParaEmitir(array $filtros, array $ids): Collection
    {
        if (! PagoproveedorPdfLoteFiltros::tieneCriteriosAplicados($filtros)) {
            throw new RuntimeException(
                PagoproveedorPdfLoteFiltros::mensajeError($filtros) ?? 'Filtros incompletos.'
            );
        }

        $query = $this->query($filtros);
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }

        $pagos = $query->limit(PagoproveedorPdfLoteFiltros::MAX_OP + 1)->get();
        if ($pagos->count() > PagoproveedorPdfLoteFiltros::MAX_OP) {
            throw new RuntimeException(
                'El rango supera el máximo de '.PagoproveedorPdfLoteFiltros::MAX_OP
                .' órdenes de pago. Achique el rango o marque un subconjunto.'
            );
        }

        return $pagos;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return Builder<Pagoproveedor>
     */
    private function query(array $filtros): Builder
    {
        $tipos = array_map('strtoupper', $filtros['tipos'] ?? []);

        $query = Pagoproveedor::query()
            ->with(['proveedores', 'empresas'])
            ->where('empresa_id', (int) $filtros['empresa_id'])
            ->whereIn('tipocomprobante', $tipos);

        if (($filtros['sucursal'] ?? null) !== null) {
            $query->where('sucursal', (int) $filtros['sucursal']);
        }

        $desde = $filtros['numero_desde'] ?? null;
        $hasta = $filtros['numero_hasta'] ?? null;
        if ($desde !== null) {
            $query->whereRaw('CAST(numerotransaccion AS UNSIGNED) >= ?', [(int) $desde]);
        }
        if ($hasta !== null) {
            $query->whereRaw('CAST(numerotransaccion AS UNSIGNED) <= ?', [(int) $hasta]);
        }

        $fDesde = (string) ($filtros['fecha_desde'] ?? '');
        $fHasta = (string) ($filtros['fecha_hasta'] ?? '');
        if ($fDesde !== '') {
            $query->whereDate('fecha', '>=', $fDesde);
        }
        if ($fHasta !== '') {
            $query->whereDate('fecha', '<=', $fHasta);
        }

        if (! empty($filtros['solo_activas'])) {
            $query->whereIn('estado', PagoproveedorImputacionApSupport::ESTADOS_ACTIVOS);
        }

        return $query
            ->orderByRaw('CAST(numerotransaccion AS UNSIGNED)')
            ->orderBy('sucursal')
            ->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(Pagoproveedor $pago): array
    {
        $fecha = $pago->fecha;
        $fechaTxt = '';
        if ($fecha) {
            try {
                $fechaTxt = \Carbon\Carbon::parse($fecha)->format('d/m/Y');
            } catch (Throwable) {
                $fechaTxt = (string) $fecha;
            }
        }

        return [
            'id' => (int) $pago->id,
            'etiqueta' => $pago->etiquetaComprobante(),
            'fecha' => $fechaTxt,
            'proveedor' => (string) ($pago->proveedores->nombre ?? ''),
            'estado' => (string) ($pago->estado ?? ''),
            'monto' => (float) ($pago->monto ?? 0),
            'tipo' => strtoupper((string) ($pago->tipocomprobante ?? 'OPP')),
            'numero' => (int) preg_replace('/\D/', '', (string) $pago->numerotransaccion),
            'pdf_url' => route('imprimir_pagoproveedor', ['id' => $pago->id]),
            'editar_url' => route('editar_pagoproveedor', ['id' => $pago->id]),
        ];
    }

    /**
     * @param  array<string, true>  $usados
     */
    private function nombreUnicoZip(string $nombre, array &$usados): string
    {
        $base = $nombre;
        $i = 1;
        while (isset($usados[$nombre])) {
            $nombre = preg_replace('/\.pdf$/i', '', $base).'_'.$i.'.pdf';
            $i++;
        }
        $usados[$nombre] = true;

        return $nombre;
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function nombreLote(array $filtros, string $ext): string
    {
        $desde = $filtros['numero_desde'] ?? 'x';
        $hasta = $filtros['numero_hasta'] ?? 'x';

        return sprintf('ordenes_pago_%s_%s.%s', $desde, $hasta, $ext);
    }
}
