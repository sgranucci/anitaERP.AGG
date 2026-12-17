<?php

declare(strict_types=1);

namespace App\Services\Contable\IngresosBrutos;

use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Provincia;
use App\Models\Contable\Iibb_Presentacion_Config;
use App\Repositories\Contable\Iibb_Presentacion_ConfigRepositoryInterface;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFuenteDatosSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoAgipSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoArbaSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoActaSaltaSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoRioNegroSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosFormatoSircarSupport;
use App\Support\Contable\IngresosBrutos\IngresosBrutosListadoFiltros;
use Illuminate\Support\Facades\Cache;

final class IngresosBrutosReporteService
{
    public function __construct(
        private readonly Iibb_Presentacion_ConfigRepositoryInterface $configRepository,
        private readonly IngresosBrutosRetencionesDatosService $retencionesDatosService,
        private readonly IngresosBrutosPercepcionesDatosService $percepcionesDatosService,
        private readonly IngresosBrutosConciliacionContableService $conciliacionService,
        private readonly IngresosBrutosActaSaltaDatosService $actaSaltaDatosService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function generar(array $filtros): array
    {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', '-1');

        $tipo = IngresosBrutosListadoFiltros::normalizarTipo(
            (string) ($filtros['tipo'] ?? IngresosBrutosListadoFiltros::TIPO_RETENCIONES)
        );
        $filtros['tipo'] = $tipo;

        if (IngresosBrutosListadoFiltros::esActaSalta($tipo)) {
            return $this->generarActaSalta($filtros);
        }

        if (IngresosBrutosListadoFiltros::esPresentacionAgip($tipo)) {
            return $this->generarAgip($filtros);
        }

        return $this->generarSimple($filtros);
    }

    /**
     * Ítems de pago a cuenta (actasalta.txt). No usa cuentas contables.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function generarActaSalta(array $filtros): array
    {
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        $fechaDesde = (string) ($filtros['fecha_desde'] ?? '');
        $fechaHasta = (string) ($filtros['fecha_hasta'] ?? '');
        $registros = $this->actaSaltaDatosService->generar($empresaId, $fechaDesde, $fechaHasta);
        $kilos = round(array_sum(array_map(static fn (array $r) => (float) ($r['cantidad'] ?? 0), $registros)), 2);
        $valuacion = round(array_sum(array_map(static fn (array $r) => (float) ($r['importe'] ?? 0), $registros)), 2);

        return [
            'registros' => $registros,
            'totales' => [
                'registros' => count($registros),
                'importe' => $valuacion,
                'base_calculo' => $kilos,
            ],
            'config' => null,
            'conciliacion' => ['habilitada' => false, 'items' => []],
            'archivo_arba' => IngresosBrutosFormatoActaSaltaSupport::generarArchivo($registros),
            'archivo_nc' => '',
            'nombre_archivo' => IngresosBrutosFormatoActaSaltaSupport::nombreArchivo(),
            'nombre_archivo_nc' => '',
            'mensaje_config' => null,
            'advertencia_datos' => null,
            'es_acta_salta' => true,
        ];
    }

    /**
     * e-ARCIBA: un TXT con retenciones (1) + percepciones (2) y otro con notas de crédito.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function generarAgip(array $filtros): array
    {
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        $provinciaId = (int) ($filtros['provincia_id'] ?? 0);
        $fechaDesde = (string) ($filtros['fecha_desde'] ?? '');
        $fechaHasta = (string) ($filtros['fecha_hasta'] ?? '');

        $configRet = $this->configRepository->findActivoPorProvinciaTipo(
            $provinciaId,
            IngresosBrutosListadoFiltros::TIPO_RETENCIONES,
        );
        $configPerc = $this->configRepository->findActivoPorProvinciaTipo(
            $provinciaId,
            IngresosBrutosListadoFiltros::TIPO_PERCEPCIONES,
        );

        if ($configRet === null && $configPerc === null) {
            return $this->resultadoVacio(
                'No hay configuración activa de retenciones ni de percepciones para CABA. Cargue Configuración IIBB.'
            );
        }

        $provincia = ($configRet?->provincia ?? $configPerc?->provincia)
            ?? Provincia::query()->find($provinciaId);
        if ($provincia === null) {
            return $this->resultadoVacio('Provincia no encontrada.');
        }

        $registros = [];
        $advertenciaDatos = null;
        $faltantes = [];

        $incluirAnita = ! empty($filtros['incluir_anita']);
        $retencionPorFactura = ! empty($filtros['retencion_por_factura']);

        if ($configRet !== null) {
            foreach ($this->retencionesDatosService->generar(
                $empresaId,
                $fechaDesde,
                $fechaHasta,
                $configRet,
                $provincia,
                $incluirAnita,
                $retencionPorFactura,
            ) as $reg) {
                $reg['es_retencion'] = true;
                $registros[] = $reg;
            }
            $advertenciaDatos = $this->retencionesDatosService->ultimaAdvertencia();
        } else {
            $faltantes[] = 'retenciones';
        }

        if ($configPerc !== null) {
            foreach ($this->percepcionesDatosService->generar(
                $empresaId,
                $fechaDesde,
                $fechaHasta,
                $configPerc,
                $provincia,
                $incluirAnita,
            ) as $reg) {
                $reg['es_retencion'] = false;
                $registros[] = $reg;
            }
        } else {
            $faltantes[] = 'percepciones';
        }

        $this->ordenarPorFecha($registros);

        $totales = $this->totalesDe($registros);
        $conciliacion = $this->conciliarAgip($filtros, $registros, $configRet, $configPerc);

        if (
            $advertenciaDatos === null
            && $totales['registros'] === 0
            && $configRet !== null
        ) {
            $totalMayor = 0.0;
            foreach ($conciliacion['items'] ?? [] as $item) {
                $totalMayor += abs((float) ($item['total_mayor'] ?? 0));
            }
            if ($totalMayor > 0.05) {
                $advertenciaDatos = $this->avisoRetencionesVacias($fechaDesde, $fechaHasta);
            }
        }

        if ($faltantes !== []) {
            $avisoCfg = 'Falta configuración activa de '.implode(' y ', $faltantes)
                .' CABA: el archivo e-ARCIBA solo incluye lo configurado.';
            $advertenciaDatos = $advertenciaDatos === null
                ? $avisoCfg
                : $advertenciaDatos.' '.$avisoCfg;
        }

        $empresa = Empresa::query()->find($empresaId);
        $cuitAgente = IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($empresa?->nroinscripcion ?? ''));
        $periodo = (string) ($filtros['periodo'] ?? date('Ym'));
        $archivos = IngresosBrutosFormatoAgipSupport::generar($registros);
        $advertenciaDatos = $this->avisarNcSinOrigen($registros, $archivos['cantidad_nc'], $advertenciaDatos);

        return [
            'registros' => $registros,
            'totales' => $totales,
            'config' => $configRet ?? $configPerc,
            'conciliacion' => $conciliacion,
            'archivo_arba' => $archivos['principal'],
            'archivo_nc' => $archivos['notas_credito'],
            'nombre_archivo' => IngresosBrutosFormatoAgipSupport::nombreArchivo($cuitAgente, $periodo, null),
            'nombre_archivo_nc' => IngresosBrutosFormatoAgipSupport::nombreArchivo($cuitAgente, $periodo, null, true),
            'mensaje_config' => null,
            'advertencia_datos' => $advertenciaDatos,
        ];
    }

    /**
     * ARBA / Río Negro (un solo tipo por consulta).
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    private function generarSimple(array $filtros): array
    {
        $empresaId = (int) ($filtros['empresa_id'] ?? 0);
        $provinciaId = (int) ($filtros['provincia_id'] ?? 0);
        $tipo = (string) ($filtros['tipo'] ?? IngresosBrutosListadoFiltros::TIPO_RETENCIONES);
        $fechaDesde = (string) ($filtros['fecha_desde'] ?? '');
        $fechaHasta = (string) ($filtros['fecha_hasta'] ?? '');

        $tipoConfig = IngresosBrutosListadoFiltros::tipoConfig($tipo);
        $config = $this->configRepository->findActivoPorProvinciaTipo($provinciaId, $tipoConfig);
        $sinConfigSalta = false;
        if ($config === null && IngresosBrutosListadoFiltros::esPresentacionSaltaSircar($tipo)) {
            $provinciaBorrador = Provincia::query()->find($provinciaId);
            if ($provinciaBorrador === null) {
                return $this->resultadoVacio('Provincia no encontrada.');
            }
            $config = new Iibb_Presentacion_Config([
                'provincia_id' => (int) $provinciaBorrador->id,
                'tipo' => $tipoConfig,
                'nombre' => 'Salta (SIRCAR)',
                'activo' => true,
            ]);
            $config->setRelation('provincia', $provinciaBorrador);
            $sinConfigSalta = true;
        }
        if ($config === null) {
            return $this->resultadoVacio(
                'No hay configuración activa para la provincia y tipo seleccionados. Cargue Configuración IIBB.'
            );
        }

        $provincia = $config->provincia ?? Provincia::query()->find($provinciaId);
        if ($provincia === null) {
            return $this->resultadoVacio('Provincia no encontrada.');
        }

        $advertenciaDatos = null;
        $incluirAnita = ! empty($filtros['incluir_anita']);
        $retencionPorFactura = ! empty($filtros['retencion_por_factura']);
        if ($tipoConfig === IngresosBrutosListadoFiltros::TIPO_PERCEPCIONES) {
            $registros = $this->percepcionesDatosService->generar(
                $empresaId,
                $fechaDesde,
                $fechaHasta,
                $config,
                $provincia,
                $incluirAnita,
            );
        } else {
            $registros = $this->retencionesDatosService->generar(
                $empresaId,
                $fechaDesde,
                $fechaHasta,
                $config,
                $provincia,
                $incluirAnita,
                $retencionPorFactura,
            );
            $advertenciaDatos = $this->retencionesDatosService->ultimaAdvertencia();
        }

        if (IngresosBrutosListadoFiltros::esPresentacionSaltaPercepciones($tipo)) {
            $registros = IngresosBrutosFormatoSircarSupport::aplicarBaseSujeto($registros);
        }
        if ($sinConfigSalta) {
            $avisoCfg = 'No hay configuración de cuentas de Salta: el archivo SIRCAR se arma igual y no se concilia contra el mayor.';
            $advertenciaDatos = $advertenciaDatos === null ? $avisoCfg : $advertenciaDatos.' '.$avisoCfg;
        }

        $this->ordenarPorFecha($registros);
        $totales = $this->totalesDe($registros);
        $conciliacion = $sinConfigSalta
            ? ['habilitada' => false, 'items' => []]
            : $this->conciliacionService->conciliar($filtros, $registros, $config);

        if (
            $advertenciaDatos === null
            && $totales['registros'] === 0
            && $tipoConfig === IngresosBrutosListadoFiltros::TIPO_RETENCIONES
        ) {
            $totalMayor = 0.0;
            foreach ($conciliacion['items'] ?? [] as $item) {
                $totalMayor += abs((float) ($item['total_mayor'] ?? 0));
            }
            if ($totalMayor > 0.05) {
                $advertenciaDatos = $this->avisoRetencionesVacias($fechaDesde, $fechaHasta);
            }
        }

        $esRetencion = IngresosBrutosListadoFiltros::esRetencion($tipo);
        $empresa = Empresa::query()->find($empresaId);
        $cuitAgente = IngresosBrutosFormatoArbaSupport::normalizarCuit((string) ($empresa?->nroinscripcion ?? ''));
        $periodo = (string) ($filtros['periodo'] ?? date('Ym'));
        $archivos = $this->armarArchivos($registros, $tipo, $esRetencion);

        if (IngresosBrutosListadoFiltros::esPresentacionRioNegro($tipo)) {
            $nombre = IngresosBrutosFormatoRioNegroSupport::nombreArchivo($cuitAgente, $periodo);
            $nombreNc = '';
            $avisoRn = IngresosBrutosFormatoRioNegroSupport::avisoDevoluciones($registros);
            if ($avisoRn !== null) {
                $advertenciaDatos = trim((string) $advertenciaDatos.' '.$avisoRn);
            }
        } elseif (IngresosBrutosListadoFiltros::esPresentacionSaltaSircar($tipo)) {
            $nombre = IngresosBrutosFormatoSircarSupport::nombreArchivo(
                $periodo,
                IngresosBrutosListadoFiltros::esPresentacionSaltaRetenciones($tipo),
            );
            $nombreNc = '';
        } else {
            $actividad = (int) ($config->codigo_actividad_arba
                ?? ($tipoConfig === IngresosBrutosListadoFiltros::TIPO_PERCEPCIONES
                    ? IngresosBrutosFormatoArbaSupport::ACTIVIDAD_PERCEPCIONES
                    : IngresosBrutosFormatoArbaSupport::ACTIVIDAD_RETENCIONES));
            $quincena = IngresosBrutosListadoFiltros::quincenaLote((int) ($filtros['liquidacion'] ?? 0));
            $lote = $this->loteVigente($empresaId, $periodo, $actividad, $quincena);
            $nombre = IngresosBrutosFormatoArbaSupport::nombreLote($cuitAgente, $periodo, $quincena, $actividad, $lote);
            $nombreNc = '';
        }

        return [
            'registros' => $registros,
            'totales' => $totales,
            'config' => $config,
            'conciliacion' => $conciliacion,
            'archivo_arba' => $archivos['principal'],
            'archivo_nc' => $archivos['notas_credito'],
            'nombre_archivo' => $nombre,
            'nombre_archivo_nc' => $nombreNc,
            'mensaje_config' => null,
            'advertencia_datos' => $advertenciaDatos,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     * @return array{principal: string, notas_credito: string, cantidad_nc: int}
     */
    private function armarArchivos(array $registros, string $tipo, bool $esRetencion): array
    {
        if (IngresosBrutosListadoFiltros::esPresentacionRioNegro($tipo)) {
            return [
                'principal' => IngresosBrutosFormatoRioNegroSupport::generarArchivo($registros),
                'notas_credito' => '',
                'cantidad_nc' => 0,
            ];
        }

        if (IngresosBrutosListadoFiltros::esPresentacionSaltaSircar($tipo)) {
            $archivo = IngresosBrutosListadoFiltros::esPresentacionSaltaRetenciones($tipo)
                ? IngresosBrutosFormatoSircarSupport::generarRetenciones($registros)
                : IngresosBrutosFormatoSircarSupport::generarPercepciones($registros);

            return [
                'principal' => $archivo,
                'notas_credito' => '',
                'cantidad_nc' => 0,
            ];
        }

        return [
            'principal' => IngresosBrutosFormatoArbaSupport::generarArchivo(
                $registros,
                IngresosBrutosListadoFiltros::tipoConfig($tipo),
            ),
            'notas_credito' => '',
            'cantidad_nc' => 0,
        ];
    }

    private function avisoRetencionesVacias(string $fechaDesde, string $fechaHasta): string
    {
        if (IngresosBrutosFuenteDatosSupport::prefiereErp($fechaDesde)) {
            return 'No hay retenciones en el ERP ni en Anita (retibrmov / retibmov) para el período,'
                .' pero el mayor contable tiene movimiento.';
        }

        return 'Anita (retibrmov / retibmov) no devolvió retenciones pero el mayor contable tiene movimiento'
            .' en el período. Reintente la consulta; si sigue vacío, revise el bridge Anita.';
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     * @return array<string, mixed>
     */
    private function conciliarAgip(
        array $filtros,
        array $registros,
        ?Iibb_Presentacion_Config $configRet,
        ?Iibb_Presentacion_Config $configPerc,
    ): array {
        $base = ['habilitada' => false, 'items' => []];
        $items = [];

        $bloques = [
            ['config' => $configRet, 'retencion' => true, 'etiqueta' => 'Retención'],
            ['config' => $configPerc, 'retencion' => false, 'etiqueta' => 'Percepción'],
        ];

        foreach ($bloques as $bloque) {
            /** @var Iibb_Presentacion_Config|null $config */
            $config = $bloque['config'];
            if ($config === null) {
                continue;
            }
            $subset = array_values(array_filter(
                $registros,
                static fn (array $r) => ((bool) ($r['es_retencion'] ?? false)) === $bloque['retencion'],
            ));
            $parcial = $this->conciliacionService->conciliar($filtros, $subset, $config);
            if (empty($parcial['habilitada'])) {
                continue;
            }
            if (empty($base['habilitada'])) {
                $base = $parcial;
                $base['items'] = [];
            }
            foreach ($parcial['items'] ?? [] as $item) {
                $nombre = trim((string) ($item['nombre'] ?? ''));
                $item['nombre'] = $nombre === ''
                    ? $bloque['etiqueta']
                    : $bloque['etiqueta'].' — '.$nombre;
                $item['origen_iibb'] = $bloque['retencion'] ? 'retencion' : 'percepcion';
                $items[] = $item;
            }
        }

        $base['items'] = $items;
        $base['habilitada'] = $items !== [];
        $base['control_periodo'] = ! empty($filtros['control_periodo']);

        return $base;
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     */
    private function ordenarPorFecha(array &$registros): void
    {
        usort($registros, static function (array $a, array $b): int {
            return strcmp((string) ($a['fecha_retencion'] ?? ''), (string) ($b['fecha_retencion'] ?? ''))
                ?: ((int) ($a['nro_cert'] ?? $a['nro_comp'] ?? 0)) <=> ((int) ($b['nro_cert'] ?? $b['nro_comp'] ?? 0));
        });
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     * @return array{registros: int, importe: float, base_calculo: float}
     */
    private function totalesDe(array $registros): array
    {
        return [
            'registros' => count($registros),
            'importe' => round(array_sum(array_map(static fn (array $r) => (float) ($r['importe'] ?? 0), $registros)), 2),
            'base_calculo' => round(array_sum(array_map(static fn (array $r) => (float) ($r['base_calculo'] ?? 0), $registros)), 2),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $registros
     */
    private function avisarNcSinOrigen(array $registros, int $cantidadNc, ?string $advertenciaDatos): ?string
    {
        if ($cantidadNc <= 0) {
            return $advertenciaDatos;
        }

        $sinOrigen = 0;
        foreach ($registros as $reg) {
            if (IngresosBrutosFormatoAgipSupport::esNotaCredito($reg) && (int) ($reg['origen_nro'] ?? 0) <= 0) {
                $sinOrigen++;
            }
        }
        if ($sinOrigen <= 0) {
            return $advertenciaDatos;
        }

        $avisoNc = 'Hay '.$sinOrigen.' nota'
            .($sinOrigen === 1 ? '' : 's').' de crédito sin la factura aplicada.'
            .' En el archivo se informó el número de la propia nota.'
            .' Si e-ARCIBA lo rechaza, hay que completar la factura de origen.';

        return $advertenciaDatos === null ? $avisoNc : $advertenciaDatos.' '.$avisoNc;
    }

    /**
     * @return array<string, mixed>
     */
    private function resultadoVacio(string $mensajeConfig): array
    {
        return [
            'registros' => [],
            'totales' => ['registros' => 0, 'importe' => 0.0, 'base_calculo' => 0.0],
            'conciliacion' => ['habilitada' => false, 'items' => []],
            'archivo_arba' => '',
            'archivo_nc' => '',
            'nombre_archivo' => 'iibb.txt',
            'nombre_archivo_nc' => '',
            'mensaje_config' => $mensajeConfig,
            'advertencia_datos' => null,
        ];
    }

    /**
     * El lote de una quincena no avanza al consultar ni al bajar de nuevo el archivo.
     * La primera vez queda en 1; las siguientes repiten el número ya usado.
     */
    private function loteVigente(int $empresaId, string $periodo, int $actividad, int $quincena): int
    {
        $key = generaKey(sprintf('iibb_arba_lote_%d_%s_%d_%d', $empresaId, $periodo, $actividad, $quincena));
        $n = (int) Cache::get($key, 0);
        if ($n > 0) {
            return $n;
        }

        Cache::forever($key, 1);

        return 1;
    }
}
