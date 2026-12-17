<?php

namespace App\Services\Ventas;

use App\Support\Ventas\ComprobanteImpresionNasPathSupport;
use App\Support\Ventas\ComprobantesNasBusquedaFiltros;
use App\Support\Ventas\CuitFormatoValidacionSupport;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;

class ComprobantesNasBusquedaService
{
    /** @var list<string> */
    private array $avisos = [];

    /** @return list<string> */
    public function avisos(): array
    {
        return $this->avisos;
    }

    /**
     * @param  array{cuit: string, fecha_desde: string, fecha_hasta: string, tipo: string}  $filtros
     */
    public function paginar(array $filtros, int $perPage = 50, int $page = 1): LengthAwarePaginator
    {
        $this->avisos = [];
        $filas = $this->buscar($filtros);
        $total = $filas->count();
        $perPage = max(10, min(200, $perPage));
        $page = max(1, $page);
        $slice = $filas->slice(($page - 1) * $perPage, $perPage)->values();

        return new LengthAwarePaginator($slice, $total, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'query' => request()->query(),
        ]);
    }

    /**
     * @param  array{cuit: string, fecha_desde: string, fecha_hasta: string, tipo: string}  $filtros
     * @return Collection<int, object>
     */
    public function buscar(array $filtros): Collection
    {
        $this->avisos = [];

        if (! ComprobantesNasBusquedaFiltros::tieneCriteriosAplicados($filtros)) {
            return collect();
        }

        if (! ComprobanteImpresionNasPathSupport::nasMontado()) {
            $this->avisos[] = 'El NAS no está montado. No se pueden listar comprobantes físicos.';

            return collect();
        }

        $cuitDigitos = CuitFormatoValidacionSupport::soloDigitos($filtros['cuit']);
        $desde = (string) $filtros['fecha_desde'];
        $hasta = (string) $filtros['fecha_hasta'];
        $raices = $this->raicesABuscar((string) ($filtros['tipo'] ?? ''));
        $periodos = array_values(array_unique(array_merge(
            ComprobanteImpresionNasPathSupport::periodosEntre($desde, $hasta),
            ComprobanteImpresionNasPathSupport::periodosHistoricosEntre($desde, $hasta),
        )));

        $encontrados = collect();
        foreach ($raices as $meta) {
            $raiz = rtrim($meta['raiz'], '/');
            $etiqueta = $meta['etiqueta'];
            if ($raiz === '' || ! is_dir($raiz)) {
                $this->avisos[] = 'No existe la carpeta NAS de '.$etiqueta.': '.$raiz;
                continue;
            }

            foreach ($periodos as $periodo) {
                $dir = $raiz.'/'.$periodo;
                if (! is_dir($dir)) {
                    continue;
                }
                $handle = @opendir($dir);
                if ($handle === false) {
                    continue;
                }
                while (($entry = readdir($handle)) !== false) {
                    if ($entry === '.' || $entry === '..' || ! str_ends_with(strtolower($entry), '.pdf')) {
                        continue;
                    }
                    $parseado = ComprobanteImpresionNasPathSupport::parsearNombreArchivo($entry);
                    if ($parseado === null) {
                        continue;
                    }
                    if ($parseado['cuit_digitos'] !== $cuitDigitos
                        && ! str_contains(CuitFormatoValidacionSupport::soloDigitos($entry), $cuitDigitos)) {
                        continue;
                    }
                    $fecha = $parseado['fecha'];
                    if ($fecha === null || $fecha < $desde || $fecha > $hasta) {
                        continue;
                    }
                    $ruta = $dir.'/'.$entry;
                    $encontrados->push((object) [
                        'tipo' => $meta['tipo'],
                        'formulario_etiqueta' => $etiqueta,
                        'cuit' => $parseado['cuit'],
                        'codigo' => $parseado['codigo'],
                        'fecha' => $fecha,
                        'nombre' => $parseado['nombre'],
                        'archivo' => $entry,
                        'ruta' => $ruta,
                        'existe' => is_file($ruta),
                        'token' => $this->tokenRuta($ruta),
                    ]);
                }
                closedir($handle);
            }
        }

        return $encontrados
            ->sortBy([
                ['fecha', 'desc'],
                ['codigo', 'asc'],
                ['archivo', 'asc'],
            ])
            ->values();
    }

    public function resolverRutaPorToken(string $token): ?string
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        try {
            $payload = Crypt::decryptString($token);
        } catch (\Throwable) {
            return null;
        }

        $ruta = trim((string) $payload);
        if ($ruta === '' || ! is_file($ruta) || ! $this->rutaDentroDeNas($ruta)) {
            return null;
        }

        return $ruta;
    }

    public function tokenRuta(string $rutaAbsoluta): string
    {
        return Crypt::encryptString($rutaAbsoluta);
    }

    public function rutaDentroDeNas(string $ruta): bool
    {
        $real = realpath($ruta);
        if ($real === false) {
            return false;
        }
        $raiz = realpath((string) config('impresion_comprobante.nas_raiz', '/NAS'));
        if ($raiz === false) {
            return false;
        }

        return str_starts_with($real, rtrim($raiz, '/').'/') || $real === $raiz;
    }

    /**
     * @return list<array{tipo: string, etiqueta: string, raiz: string}>
     */
    private function raicesABuscar(string $tipo): array
    {
        $mapa = [
            ComprobantesNasBusquedaFiltros::TIPO_FACTURAS => [
                'tipo' => ComprobantesNasBusquedaFiltros::TIPO_FACTURAS,
                'etiqueta' => 'Facturas',
                'raiz' => (string) config('impresion_comprobante.nas_facturas'),
            ],
            ComprobantesNasBusquedaFiltros::TIPO_NOTAS_DEBITO => [
                'tipo' => ComprobantesNasBusquedaFiltros::TIPO_NOTAS_DEBITO,
                'etiqueta' => 'Notas de débito',
                'raiz' => (string) config('impresion_comprobante.nas_notas_debito'),
            ],
            ComprobantesNasBusquedaFiltros::TIPO_NOTAS_CREDITO => [
                'tipo' => ComprobantesNasBusquedaFiltros::TIPO_NOTAS_CREDITO,
                'etiqueta' => 'Notas de crédito',
                'raiz' => (string) config('impresion_comprobante.nas_notas_credito'),
            ],
            ComprobantesNasBusquedaFiltros::TIPO_REMITOS => [
                'tipo' => ComprobantesNasBusquedaFiltros::TIPO_REMITOS,
                'etiqueta' => 'Remitos',
                'raiz' => (string) config('impresion_comprobante.nas_remitos'),
            ],
            ComprobantesNasBusquedaFiltros::TIPO_PEDIDOS => [
                'tipo' => ComprobantesNasBusquedaFiltros::TIPO_PEDIDOS,
                'etiqueta' => 'Pedidos',
                'raiz' => (string) config('impresion_comprobante.nas_pedidos'),
            ],
        ];

        if ($tipo === ComprobantesNasBusquedaFiltros::TIPO_TODOS) {
            return array_values($mapa);
        }

        return [$mapa[$tipo] ?? $mapa[ComprobantesNasBusquedaFiltros::TIPO_FACTURAS]];
    }
}
