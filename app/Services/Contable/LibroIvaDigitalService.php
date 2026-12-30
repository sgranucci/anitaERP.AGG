<?php

namespace App\Services\Contable;

use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalAnuladosGenerador;
use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalComprasGenerador;
use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalImportacionesGenerador;
use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalIvaSimpleGenerador;
use App\Services\Contable\LibroIvaDigital\LibroIvaDigitalVentasGenerador;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalArchivosSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalCacheSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalMapeosSupport;
use App\Support\Contable\LibroIvaDigital\LibroIvaDigitalValidacionSupport;
use Illuminate\Support\Facades\Log;
use ZipArchive;

class LibroIvaDigitalService
{
    public function __construct(
        private readonly LibroIvaDigitalVentasGenerador $ventasGenerador,
        private readonly LibroIvaDigitalComprasGenerador $comprasGenerador,
        private readonly LibroIvaDigitalIvaSimpleGenerador $ivaSimpleGenerador,
        private readonly LibroIvaDigitalAnuladosGenerador $anuladosGenerador,
        private readonly LibroIvaDigitalImportacionesGenerador $importacionesGenerador,
    ) {
    }

    /**
     * @param  array{
     *     por_fecha_jornada?: bool,
     *     prorrateo_cf_global?: bool,
     *     coeficiente_iva_indirecto?: float,
     *     completar_compras_anita?: bool,
     *     completar_fsl_anita?: bool
     * }  $opciones
     * @return array<string, mixed>
     */
    public function generar(int $empresaId, int $anio, int $mes, array $opciones = []): array
    {
        $t0 = microtime(true);
        $ventas = $this->ventasGenerador->generar($empresaId, $anio, $mes, $opciones);
        Log::info('libro_iva_digital.generar.ventas', [
            'empresa_id' => $empresaId,
            'periodo' => sprintf('%04d-%02d', $anio, $mes),
            'comprobantes' => $ventas['resumen']['comprobantes'] ?? 0,
            'ms' => round((microtime(true) - $t0) * 1000, 1),
        ]);

        $t1 = microtime(true);
        $compras = $this->comprasGenerador->generar($empresaId, $anio, $mes, $opciones);
        Log::info('libro_iva_digital.generar.compras', [
            'empresa_id' => $empresaId,
            'comprobantes' => $compras['resumen']['comprobantes'] ?? 0,
            'ms' => round((microtime(true) - $t1) * 1000, 1),
        ]);

        $importaciones = $this->importacionesGenerador->generar($empresaId, $anio, $mes, $opciones);
        $anulados = $this->anuladosGenerador->generar($empresaId, $anio, $mes, $opciones);

        // Compras con CUIT país (50/55) no van a COMPRAS_CBTE: el Portal las rechaza.
        // Se agregan al archivo de importación de servicios (donde ARCA admite CUIT país).
        $serviciosDesdeCompras = trim((string) ($compras['importacion_servicios'] ?? ''));
        if ($serviciosDesdeCompras !== '') {
            $serviciosBase = trim((string) ($importaciones['importacion_servicios'] ?? ''));
            $importaciones['importacion_servicios'] = $serviciosBase === ''
                ? $serviciosDesdeCompras
                : $serviciosBase."\r\n".$serviciosDesdeCompras;
            $importaciones['resumen']['servicios'] = (int) ($importaciones['resumen']['servicios'] ?? 0)
                + (int) ($compras['resumen']['desviados_importacion_servicios'] ?? 0);
        }

        // Despachos (flag ABM) desviados a 066 + filas auxiliares (dedupe por despacho).
        $this->fusionarImportacionBienesDesdeCompras($compras, $importaciones);

        $comprasRegistros = array_merge(
            $compras['registros'] ?? [],
            $importaciones['registros'] ?? [],
            $compras['registros_importacion_servicios'] ?? [],
            $compras['registros_importacion_bienes'] ?? [],
        );
        $ivaSimple = $this->ivaSimpleGenerador->generar($empresaId, $anio, $mes, array_merge($opciones, [
            'ventas_registros' => $ventas['registros'] ?? [],
            'compras_registros' => $comprasRegistros,
        ]));

        $cabecerasImportacion = $importaciones['compras_cbte_importacion'] ?? [];
        if ($cabecerasImportacion !== []) {
            $comprasCbte = trim((string) ($compras['compras_cbte'] ?? ''));
            $extra = implode("\r\n", $cabecerasImportacion);
            $compras['compras_cbte'] = $comprasCbte === '' ? $extra : $comprasCbte."\r\n".$extra;
            $compras['resumen']['comprobantes'] = (int) ($compras['resumen']['comprobantes'] ?? 0) + count($cabecerasImportacion);
        }

        $resultado = [
            'ventas' => $ventas,
            'compras' => $compras,
            'importaciones' => $importaciones,
            'anulados' => $anulados,
            'iva_simple' => $ivaSimple,
            'periodo' => [
                'anio' => $anio,
                'mes' => $mes,
                'etiqueta' => sprintf('%04d-%02d', $anio, $mes),
            ],
            'opciones' => [
                'por_fecha_jornada' => (bool) ($opciones['por_fecha_jornada'] ?? false),
                'prorrateo_cf_global' => (bool) ($opciones['prorrateo_cf_global'] ?? false),
                'coeficiente_iva_indirecto' => max(0.0, (float) ($opciones['coeficiente_iva_indirecto'] ?? 1.0)),
                'completar_compras_anita' => (bool) ($opciones['completar_compras_anita'] ?? true),
                'completar_fsl_anita' => (bool) ($opciones['completar_fsl_anita'] ?? true),
                'compras_fecha_iva' => (bool) ($opciones['compras_fecha_iva'] ?? false),
            ],
            'validaciones' => [],
        ];

        $resultado['validaciones'] = LibroIvaDigitalValidacionSupport::validar($resultado);

        Log::info('libro_iva_digital.generar.ok', [
            'empresa_id' => $empresaId,
            'periodo' => sprintf('%04d-%02d', $anio, $mes),
            'ms' => round((microtime(true) - $t0) * 1000, 1),
            'mem_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
        ]);

        return $resultado;
    }

    /**
     * Arma el libro de nuevo y deja solo lo que usan la pantalla y el ZIP.
     *
     * @param  array{por_fecha_jornada?: bool, prorrateo_cf_global?: bool, completar_compras_anita?: bool, completar_fsl_anita?: bool}  $opciones
     * @return array<string, mixed>
     */
    public function generarCompacto(int $empresaId, int $anio, int $mes, array $opciones = []): array
    {
        return LibroIvaDigitalCacheSupport::compactar(
            $this->generar($empresaId, $anio, $mes, $opciones),
        );
    }

    /**
     * Cada descarga vuelve a armar el libro. No reutiliza un ZIP anterior.
     *
     * @param  array{por_fecha_jornada?: bool, prorrateo_cf_global?: bool, completar_compras_anita?: bool, completar_fsl_anita?: bool}  $opciones
     * @return array<string, mixed>
     */
    public function obtenerParaExportar(int $empresaId, int $anio, int $mes, array $opciones = []): array
    {
        return $this->generarCompacto($empresaId, $anio, $mes, $opciones);
    }

    /**
     * @param  array{por_fecha_jornada?: bool, prorrateo_cf_global?: bool, completar_compras_anita?: bool}  $opciones
     * @return array<string, mixed>
     */
    public function generarIvaSimple(int $empresaId, int $anio, int $mes, array $opciones = []): array
    {
        $ventas = $this->ventasGenerador->generar($empresaId, $anio, $mes, $opciones);
        $compras = $this->comprasGenerador->generar($empresaId, $anio, $mes, $opciones);
        $importaciones = $this->importacionesGenerador->generar($empresaId, $anio, $mes, $opciones);

        $this->fusionarImportacionBienesDesdeCompras($compras, $importaciones);

        return [
            'iva_simple' => $this->ivaSimpleGenerador->generar($empresaId, $anio, $mes, array_merge($opciones, [
                'ventas_registros' => $ventas['registros'] ?? [],
                'compras_registros' => array_merge(
                    $compras['registros'] ?? [],
                    $importaciones['registros'] ?? [],
                    $compras['registros_importacion_servicios'] ?? [],
                    $compras['registros_importacion_bienes'] ?? [],
                ),
            ])),
            'periodo' => [
                'anio' => $anio,
                'mes' => $mes,
                'etiqueta' => sprintf('%04d-%02d', $anio, $mes),
            ],
            'opciones' => [
                'por_fecha_jornada' => (bool) ($opciones['por_fecha_jornada'] ?? false),
            ],
        ];
    }

    /**
     * Une 066 desde compras marcadas como despacho con la tabla auxiliar (dedupe por despacho).
     *
     * @param  array<string, mixed>  $compras
     * @param  array<string, mixed>  $importaciones
     */
    private function fusionarImportacionBienesDesdeCompras(array &$compras, array &$importaciones): void
    {
        /** @var array<string, true> $despachosAux */
        $despachosAux = [];
        foreach ($this->lineasTxt((string) ($importaciones['importacion_bienes_alicuotas'] ?? '')) as $linea) {
            if (strlen($linea) < 16) {
                continue;
            }
            $clave = LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion(rtrim(substr($linea, 0, 16)));
            if ($clave !== '') {
                $despachosAux[$clave] = true;
            }
        }

        $cbtesExtra = [];
        $alicExtra = [];
        $regsExtra = [];
        $agregados = 0;
        $lineasAlicCompras = $this->lineasTxt((string) ($compras['importacion_bienes_alicuotas'] ?? ''));
        foreach ($compras['compras_cbte_importacion'] ?? [] as $i => $lineaCbte) {
            $despacho = '';
            if (is_string($lineaCbte) && strlen($lineaCbte) >= 52) {
                $despacho = LibroIvaDigitalMapeosSupport::normalizarDespachoImportacion(
                    rtrim(substr($lineaCbte, 36, 16))
                );
            }
            if ($despacho !== '' && isset($despachosAux[$despacho])) {
                continue;
            }
            $cbtesExtra[] = $lineaCbte;
            if (isset($lineasAlicCompras[$i])) {
                $alicExtra[] = $lineasAlicCompras[$i];
            }
            $regs = $compras['registros_importacion_bienes'] ?? [];
            if (isset($regs[$i])) {
                $regsExtra[] = $regs[$i];
            }
            $agregados++;
        }

        if ($cbtesExtra !== []) {
            $importaciones['compras_cbte_importacion'] = array_values(array_merge(
                $importaciones['compras_cbte_importacion'] ?? [],
                $cbtesExtra,
            ));
        }
        if ($alicExtra !== []) {
            $baseAlic = trim((string) ($importaciones['importacion_bienes_alicuotas'] ?? ''));
            $extraAlic = implode("\r\n", $alicExtra);
            $importaciones['importacion_bienes_alicuotas'] = $baseAlic === ''
                ? $extraAlic
                : $baseAlic."\r\n".$extraAlic;
        }
        if ($regsExtra !== []) {
            $importaciones['registros'] = array_values(array_merge(
                $importaciones['registros'] ?? [],
                $regsExtra,
            ));
        }
        $importaciones['resumen']['bienes'] = (int) ($importaciones['resumen']['bienes'] ?? 0) + $agregados;
    }

    /**
     * @return list<string>
     */
    private function lineasTxt(string $contenido): array
    {
        $contenido = rtrim($contenido, "\r\n");
        if ($contenido === '') {
            return [];
        }

        return preg_split('/\r\n|\n|\r/', $contenido) ?: [];
    }

    /**
     * @param  array<string, mixed>  $resultado
     */
    public function crearZipDescarga(array $resultado, int $empresaId): string
    {
        $archivos = array_merge(
            LibroIvaDigitalArchivosSupport::archivosLibroIvaDigital($resultado),
            LibroIvaDigitalArchivosSupport::archivosIvaSimple($resultado),
        );

        return $this->crearZip($resultado, $empresaId, $archivos, 'libro_iva_digital');
    }

    public function nombreZipDescarga(array $resultado, int $empresaId, string $prefijoZip = 'libro_iva_digital'): string
    {
        return $this->nombreZip($resultado, $empresaId, $prefijoZip);
    }

    /**
     * @param  array<string, mixed>  $resultado
     */
    public function crearZipIvaSimple(array $resultado, int $empresaId): string
    {
        return $this->crearZip(
            $resultado,
            $empresaId,
            LibroIvaDigitalArchivosSupport::archivosIvaSimple($resultado),
            'iva_simple',
        );
    }

    /**
     * @param  array<string, mixed>  $resultado
     * @param  array<string, string>  $archivos
     */
    private function crearZip(array $resultado, int $empresaId, array $archivos, string $prefijoZip): string
    {
        $dir = storage_path('app/tmp');
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear el directorio temporal del Libro IVA Digital.');
        }

        $zipPath = $dir.'/'.$this->nombreZip($resultado, $empresaId, $prefijoZip);
        $zipPath = substr($zipPath, 0, -4).'_'.bin2hex(random_bytes(8)).'.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('No se pudo crear el archivo ZIP de Libro IVA Digital.');
        }

        foreach ($archivos as $nombre => $contenido) {
            $zip->addFromString($nombre, $contenido);
        }
        $zip->close();

        return $zipPath;
    }

    /**
     * @param  array<string, mixed>  $resultado
     */
    private function nombreZip(array $resultado, int $empresaId, string $prefijoZip): string
    {
        $periodo = (string) ($resultado['periodo']['etiqueta'] ?? date('Y-m'));
        $sufijoFecha = ! empty($resultado['opciones']['por_fecha_jornada']) ? '_jornada' : '';
        $sufijoProrrateo = ! empty($resultado['opciones']['prorrateo_cf_global']) ? '_prorrateo' : '';
        $sufijoComprasFecha = ! empty($resultado['opciones']['compras_fecha_iva']) ? '_fechaiva' : '';

        return $prefijoZip.'_'.$empresaId.'_'.$periodo.$sufijoFecha.$sufijoProrrateo.$sufijoComprasFecha.'.zip';
    }
}
