<?php

declare(strict_types=1);

namespace App\Services\Compras;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Compras\Pagoproveedor;
use App\Services\Caja\IngresoEgresoComprobantePdfService;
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
 * Lista y emite PDF de OPP/OPA por rango de número: órdenes a proveedor
 * e ingresos/egresos de caja que no tienen orden de pago a proveedor.
 */
class PagoproveedorPdfLoteService
{
    public function __construct(
        private readonly PagoproveedorComprobantePdfService $pagoPdf,
        private readonly IngresoEgresoComprobantePdfService $iePdf,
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

        $filas = $this->filasPagoproveedor($filtros)
            ->concat($this->filasIngresoEgreso($filtros))
            ->sortBy([
                ['numero', 'asc'],
                ['sucursal', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        return $filas->take(PagoproveedorPdfLoteFiltros::MAX_OP + 1)->values();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array{pp: list<int>, ie: list<int>}|null  $seleccion  null = todo el rango
     * @return array{ruta: string, nombre: string, incluidos: int, faltantes: int}
     */
    public function armarZip(array $filtros, ?array $seleccion = null): array
    {
        $docs = $this->documentosParaEmitir($filtros, $seleccion);
        if ($docs->isEmpty()) {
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

        foreach ($docs as $doc) {
            try {
                $archivo = $this->archivoDe($doc);
                $nombre = $this->nombreUnicoZip($archivo['nombre'], $usados);
                if (! is_readable($archivo['ruta'])) {
                    $faltantes[] = $doc['etiqueta'].' — PDF no legible';
                    continue;
                }
                $zip->addFile($archivo['ruta'], $nombre);
                $zip->setCompressionName($nombre, ZipArchive::CM_STORE);
                $incluidos++;
            } catch (Throwable $e) {
                report($e);
                $faltantes[] = $doc['etiqueta'].' — '.$e->getMessage();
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

        return [
            'ruta' => $ruta,
            'nombre' => $this->nombreLote($filtros, 'zip'),
            'incluidos' => $incluidos,
            'faltantes' => count($faltantes),
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array{pp: list<int>, ie: list<int>}|null  $seleccion
     * @return array{ruta: string, nombre: string, incluidos: int, faltantes: int}
     */
    public function armarPdfUnico(array $filtros, ?array $seleccion = null): array
    {
        $docs = $this->documentosParaEmitir($filtros, $seleccion);
        if ($docs->isEmpty()) {
            throw new RuntimeException('No hay órdenes de pago para armar el PDF.');
        }

        $dir = storage_path('app/tmp');
        File::ensureDirectoryExists($dir, 0775);
        $stamp = date('Ymd_His').'_'.uniqid('', true);
        $partes = [];
        $faltantes = [];

        try {
            foreach ($docs as $doc) {
                try {
                    $archivo = $this->archivoDe($doc);
                    if (! is_readable($archivo['ruta'])) {
                        $faltantes[] = $doc['etiqueta'];
                        continue;
                    }
                    $partes[] = $archivo['ruta'];
                } catch (Throwable $e) {
                    report($e);
                    $faltantes[] = $doc['etiqueta'];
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
            // Los PDF individuales viven en storage y se reusan; no borrar.
        }
    }

    /**
     * @param  array{origen: string, id: int}  $doc
     * @return array{ruta: string, nombre: string}
     */
    private function archivoDe(array $doc): array
    {
        if ($doc['origen'] === 'ie') {
            return $this->iePdf->generarArchivo((int) $doc['id']);
        }

        return $this->pagoPdf->generarArchivo((int) $doc['id']);
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @param  array{pp: list<int>, ie: list<int>}|null  $seleccion
     * @return Collection<int, array{origen: string, id: int, etiqueta: string, numero: int, sucursal: int}>
     */
    private function documentosParaEmitir(array $filtros, ?array $seleccion): Collection
    {
        if (! PagoproveedorPdfLoteFiltros::tieneCriteriosAplicados($filtros)) {
            throw new RuntimeException(
                PagoproveedorPdfLoteFiltros::mensajeError($filtros) ?? 'Filtros incompletos.'
            );
        }

        $pp = $this->query($filtros);
        $ie = $this->queryIe($filtros);
        if ($seleccion !== null) {
            $ppIds = $seleccion['pp'] ?? [];
            $ieIds = $seleccion['ie'] ?? [];
            $pp->whereIn('id', $ppIds === [] ? [0] : $ppIds);
            if ($ie !== null) {
                $ie->whereIn('id', $ieIds === [] ? [0] : $ieIds);
            }
        }

        $docs = $pp->limit(PagoproveedorPdfLoteFiltros::MAX_OP + 1)->get()
            ->map(function (Pagoproveedor $pago): array {
                return [
                    'origen' => 'pp',
                    'id' => (int) $pago->id,
                    'etiqueta' => $pago->etiquetaComprobante(),
                    'numero' => (int) preg_replace('/\D/', '', (string) $pago->numerotransaccion),
                    'sucursal' => (int) $pago->sucursal,
                ];
            });

        if ($ie !== null) {
            $docs = $docs->concat(
                $ie->limit(PagoproveedorPdfLoteFiltros::MAX_OP + 1)->get()->map(function (Caja_Movimiento $mov): array {
                    $tipo = strtoupper(trim((string) ($mov->tipotransaccioncajas->abreviatura ?? 'OPP')));

                    return [
                        'origen' => 'ie',
                        'id' => (int) $mov->id,
                        'etiqueta' => sprintf('%s %d-%s', $tipo, (int) $mov->empresa_id, $mov->numerotransaccion),
                        'numero' => (int) preg_replace('/\D/', '', (string) $mov->numerotransaccion),
                        'sucursal' => (int) $mov->empresa_id,
                    ];
                })
            );
        }

        $docs = $docs->sortBy([
            ['numero', 'asc'],
            ['sucursal', 'asc'],
            ['id', 'asc'],
        ])->values();

        if ($docs->count() > PagoproveedorPdfLoteFiltros::MAX_OP) {
            throw new RuntimeException(
                'El rango supera el máximo de '.PagoproveedorPdfLoteFiltros::MAX_OP
                .' órdenes de pago. Achique el rango o marque un subconjunto.'
            );
        }

        return $docs;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, array<string, mixed>>
     */
    private function filasPagoproveedor(array $filtros): Collection
    {
        return $this->query($filtros)
            ->limit(PagoproveedorPdfLoteFiltros::MAX_OP + 1)
            ->get()
            ->map(fn (Pagoproveedor $pago) => $this->fila($pago));
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return Collection<int, array<string, mixed>>
     */
    private function filasIngresoEgreso(array $filtros): Collection
    {
        $query = $this->queryIe($filtros);
        if ($query === null) {
            return collect();
        }

        return $query
            ->limit(PagoproveedorPdfLoteFiltros::MAX_OP + 1)
            ->get()
            ->map(fn (Caja_Movimiento $mov) => $this->filaIe($mov));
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

        $this->aplicarNumeroYFecha($query, $filtros);

        if (! empty($filtros['solo_activas'])) {
            $query->whereIn('estado', PagoproveedorImputacionApSupport::ESTADOS_ACTIVOS);
        }

        return $query
            ->orderByRaw('CAST(numerotransaccion AS UNSIGNED)')
            ->orderBy('sucursal')
            ->orderBy('id');
    }

    /**
     * OPP/OPA de ingresos y egresos sin fila en pagoproveedor.
     * No tienen sucursal propia: el número visible es {empresa}-{nro}.
     *
     * @param  array<string, mixed>  $filtros
     * @return Builder<Caja_Movimiento>|null
     */
    private function queryIe(array $filtros): ?Builder
    {
        $sucursal = $filtros['sucursal'] ?? null;
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        if ($sucursal !== null && (int) $sucursal !== $empresaId) {
            return null;
        }

        $tipos = array_values(array_filter(array_map(
            static fn ($t) => strtoupper(trim((string) $t)),
            $filtros['tipos'] ?? []
        )));
        if ($tipos === []) {
            return null;
        }

        $query = Caja_Movimiento::query()
            ->with(['proveedores', 'tipotransaccioncajas', 'caja_movimiento_cuentacajas'])
            ->where('empresa_id', $empresaId)
            ->whereNull('pagoproveedor_id')
            ->whereNull('caja_movimiento_origen_id')
            ->whereNull('caja_movimiento_revertido_por_id')
            ->whereHas('tipotransaccioncajas', function (Builder $q) use ($tipos) {
                $placeholders = implode(',', array_fill(0, count($tipos), '?'));
                $q->whereRaw('UPPER(TRIM(abreviatura)) IN ('.$placeholders.')', $tipos);
            });

        $this->aplicarNumeroYFecha($query, $filtros);

        return $query
            ->orderByRaw('CAST(numerotransaccion AS UNSIGNED)')
            ->orderBy('id');
    }

    /**
     * @param  Builder<Pagoproveedor>|Builder<Caja_Movimiento>  $query
     * @param  array<string, mixed>  $filtros
     */
    private function aplicarNumeroYFecha(Builder $query, array $filtros): void
    {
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
    }

    /**
     * @return array<string, mixed>
     */
    private function fila(Pagoproveedor $pago): array
    {
        $tipo = strtoupper((string) ($pago->tipocomprobante ?? 'OPP'));
        $numero = (int) preg_replace('/\D/', '', (string) $pago->numerotransaccion);

        return [
            'id' => (int) $pago->id,
            'origen' => 'pp',
            'etiqueta' => $pago->etiquetaComprobante(),
            'fecha' => $this->fechaTxt($pago->fecha),
            'proveedor' => (string) ($pago->proveedores->nombre ?? ''),
            'estado' => (string) ($pago->estado ?? ''),
            'monto' => (float) ($pago->monto ?? 0),
            'tipo' => $tipo,
            'numero' => $numero,
            'sucursal' => (int) $pago->sucursal,
            'pdf_url' => route('imprimir_pagoproveedor', ['id' => $pago->id]),
            'editar_url' => route('editar_pagoproveedor', ['id' => $pago->id]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function filaIe(Caja_Movimiento $mov): array
    {
        $tipo = strtoupper(trim((string) ($mov->tipotransaccioncajas->abreviatura ?? 'OPP')));
        $numero = (int) preg_replace('/\D/', '', (string) $mov->numerotransaccion);
        $sucursal = (int) $mov->empresa_id;

        return [
            'id' => (int) $mov->id,
            'origen' => 'ie',
            'etiqueta' => sprintf('%s %d-%s', $tipo, $sucursal, $mov->numerotransaccion),
            'fecha' => $this->fechaTxt($mov->fecha),
            'proveedor' => (string) ($mov->proveedores->nombre ?? ''),
            'estado' => 'Ingresos y egresos',
            'monto' => $this->montoIe($mov),
            'tipo' => $tipo,
            'numero' => $numero,
            'sucursal' => $sucursal,
            'pdf_url' => route('imprimir_ingresoegreso', ['id' => $mov->id]),
            'editar_url' => null,
        ];
    }

    private function montoIe(Caja_Movimiento $mov): float
    {
        $total = 0.0;
        foreach ($mov->caja_movimiento_cuentacajas as $linea) {
            $moneda = (int) ($linea->moneda_id ?? 1);
            $cotiz = $moneda > 1 ? (float) ($linea->cotizacion ?? 1) : 1.0;
            if ($cotiz <= 0) {
                $cotiz = 1.0;
            }
            $total += abs((float) ($linea->monto ?? 0) * $cotiz);
        }

        return round($total, 2);
    }

    private function fechaTxt(mixed $fecha): string
    {
        if (! $fecha) {
            return '';
        }
        try {
            return \Carbon\Carbon::parse($fecha)->format('d/m/Y');
        } catch (Throwable) {
            return (string) $fecha;
        }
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
