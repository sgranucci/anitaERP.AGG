<?php

declare(strict_types=1);

namespace App\Support\Ventas\Gastronomia;

use App\ApiAnita;
use App\Models\Caja\Flash\FlashCaja;
use App\Models\Configuracion\Empresa;
use App\Support\Caja\Flash\FlashCajaAnitaMapeoSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Totales diarios del flash: Σ flash_ayb + flash_estac por empresa y jornada.
 * Mientras el ERP envía el flash a Anita se lee de Informix (caja); con ese envío apagado, de flash_caja.
 * En ambos casos flash_ayb incluye vending, como esperan los controles.
 */
final class GastronomiaControlFlashSupport
{
    private static bool $tablaAusente = false;

    private static bool $tablaAusenteAvisada = false;

    public static function leeDesdeErp(): bool
    {
        return ! (bool) config('flash_caja_anita.escritura_habilitada', true);
    }

    /**
     * @param  list<int>  $empresaCodigos  Código Anita (flash_empresa), alineado con empresa.codigo ERP.
     * @return array<int, array<string, float>> codigo empresa => Y-m-d => total
     */
    public function totalesPorEmpresaJornada(string $fechaDesde, string $fechaHasta, array $empresaCodigos): array
    {
        $map = [];
        foreach ($this->desglosePorEmpresaJornada($fechaDesde, $fechaHasta, $empresaCodigos) as $empresa => $dias) {
            foreach ($dias as $fecha => $partes) {
                $map[$empresa][$fecha] = round($partes['flash_ayb'] + $partes['flash_estac'], 2);
            }
        }

        return $map;
    }

    /**
     * Desglose flash_ayb / flash_estac por empresa y jornada (suma salas).
     *
     * @param  list<int>  $empresaCodigos
     * @return array<int, array<string, array{flash_ayb: float, flash_estac: float}>>
     */
    public function desglosePorEmpresaJornada(string $fechaDesde, string $fechaHasta, array $empresaCodigos): array
    {
        $desde = Carbon::parse($fechaDesde)->toDateString();
        $hasta = Carbon::parse($fechaHasta)->toDateString();

        $codigos = array_values(array_unique(array_filter(array_map(
            static fn ($c): int => (int) $c,
            $empresaCodigos,
        ), static fn (int $c): bool => $c > 0)));

        if ($codigos === []) {
            return [];
        }

        return self::leeDesdeErp()
            ? $this->desgloseDesdeErp($desde, $hasta, $codigos)
            : $this->desgloseDesdeAnita($desde, $hasta, $codigos);
    }

    /**
     * @param  list<int>  $codigos
     * @return array<int, array<string, array{flash_ayb: float, flash_estac: float}>>
     */
    private function desgloseDesdeErp(string $desde, string $hasta, array $codigos): array
    {
        $codigoPorEmpresa = [];
        foreach (Empresa::query()->get(['id', 'codigo']) as $empresa) {
            $codigo = (int) ($empresa->codigo ?? 0) > 0 ? (int) $empresa->codigo : (int) $empresa->id;
            if (in_array($codigo, $codigos, true)) {
                $codigoPorEmpresa[(int) $empresa->id] = $codigo;
            }
        }

        // El historial anterior al primer flash del ERP solo existe en Anita.
        $map = [];
        $primerDiaErp = FlashCaja::query()->min('fecha');
        $primerDiaErp = $primerDiaErp !== null ? Carbon::parse($primerDiaErp)->toDateString() : null;
        if ($primerDiaErp !== null && $desde < $primerDiaErp) {
            $hastaHistorico = min($hasta, Carbon::parse($primerDiaErp)->subDay()->toDateString());
            $map = $this->desgloseDesdeAnita($desde, $hastaHistorico, $codigos);
        }

        if ($codigoPorEmpresa === []) {
            return $map;
        }

        $incluyeVending = (bool) config('gastronomia.conciliacion_diaria_reporte.control_flash_ayb_incluye_vending', true);
        $filas = FlashCaja::query()
            ->whereIn('empresa_id', array_keys($codigoPorEmpresa))
            ->whereBetween('fecha', [$desde, $hasta])
            ->orderBy('empresa_id')
            ->orderBy('fecha')
            ->get(['id', 'empresa_id', 'fecha', 'ayb', 'vending', 'estac']);

        foreach ($filas as $flash) {
            $codigo = $codigoPorEmpresa[(int) $flash->empresa_id];
            $fecha = $flash->fecha->format('Y-m-d');
            $ayb = $incluyeVending
                ? FlashCajaAnitaMapeoSupport::flashAybParaAnita($flash)
                : round((float) ($flash->ayb ?? 0), 2);
            $map[$codigo][$fecha] = [
                'flash_ayb' => round(($map[$codigo][$fecha]['flash_ayb'] ?? 0) + $ayb, 2),
                'flash_estac' => round(($map[$codigo][$fecha]['flash_estac'] ?? 0) + (float) ($flash->estac ?? 0), 2),
            ];
        }

        return $map;
    }

    /**
     * @param  list<int>  $codigos
     * @return array<int, array<string, array{flash_ayb: float, flash_estac: float}>>
     */
    private function desgloseDesdeAnita(string $desde, string $hasta, array $codigos): array
    {
        if (self::$tablaAusente) {
            return [];
        }

        $desdeEntera = (int) str_replace('-', '', $desde);
        $hastaEntera = (int) str_replace('-', '', $hasta);

        $where = ' WHERE flash_fecha >= \''.$desdeEntera.'\''
            .' AND flash_fecha <= \''.$hastaEntera.'\''
            .' AND flash_empresa IN ('.implode(',', $codigos).')';

        $sistema = trim((string) config('gastronomia.control_ctamov_rendg_dia_anita.flash_sistema', 'caja'));
        if ($sistema === '') {
            $sistema = 'caja';
        }

        $parsed = ApiAnita::parsearRespuestaLista((new ApiAnita)->apiCall([
            'acc' => 'list',
            'sistema' => $sistema,
            'tabla' => 'flash',
            'campos' => 'flash_empresa, flash_fecha, flash_sala, flash_ayb, flash_estac',
            'whereArmado' => $where,
            'orderBy' => 'flash_empresa, flash_fecha, flash_sala',
        ]));

        if ($parsed['error_lectura'] !== null) {
            if (ApiAnita::esTablaInformixAusente($parsed['error_lectura'])) {
                $this->avisarTablaFlashAusente($parsed['error_lectura']);

                return [];
            }
            throw new \RuntimeException('No se pudo listar flash Anita (caja): '.$parsed['error_lectura']);
        }

        /** @var array<int, array<string, array{flash_ayb: float, flash_estac: float}>> $map */
        $map = [];
        foreach ($parsed['filas'] as $fila) {
            $empresa = (int) preg_replace('/\D+/', '', (string) ($fila->flash_empresa ?? ''));
            $fechaEntera = (int) preg_replace('/\D+/', '', (string) ($fila->flash_fecha ?? ''));
            if ($empresa <= 0 || $fechaEntera <= 0) {
                continue;
            }

            $fecha = substr((string) $fechaEntera, 0, 4).'-'
                .substr((string) $fechaEntera, 4, 2).'-'
                .substr((string) $fechaEntera, 6, 2);

            $ayb = round((float) ($fila->flash_ayb ?? 0), 2);
            $estac = round((float) ($fila->flash_estac ?? 0), 2);
            $map[$empresa][$fecha]['flash_ayb'] = round(($map[$empresa][$fecha]['flash_ayb'] ?? 0) + $ayb, 2);
            $map[$empresa][$fecha]['flash_estac'] = round(($map[$empresa][$fecha]['flash_estac'] ?? 0) + $estac, 2);
        }

        return $map;
    }

    private function avisarTablaFlashAusente(string $error): void
    {
        self::$tablaAusente = true;
        if (self::$tablaAusenteAvisada) {
            return;
        }
        self::$tablaAusenteAvisada = true;
        Log::info('gastronomia.flash.tabla_ausente', [
            'msg' => $error,
        ]);
    }
}
