<?php

declare(strict_types=1);

namespace App\Console\Commands\Contable;

use App\ApiAnita;
use App\Support\Compras\PagoproveedorAnitaAuditoriaCompareSupport as Compare;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Control de SOLO LECTURA de la numeración de asientos tras la renumeración de transferencias
 * y el salto del numerador Anita (numabm a-ctamov.c). No escribe ERP ni Anita.
 */
class ControlNumeracionAsientosCommand extends Command
{
    protected $signature = 'contable:control-numeracion-asientos
                            {--empresa=1 : Código de empresa (ERP y Anita)}
                            {--mapeo= : CSV asiento_id,numero_actual,numero_nuevo (default: storage/app/renumeracion-transferencias/mapeo_ejecutado.csv)}
                            {--ventana=500 : Cuántos números por encima del numerador revisar}
                            {--asiento-op=635104 : id de un asiento ERP de OP para comparar contra ctamov}';

    protected $description = 'Control de solo lectura: duplicados, mapeo de renumeración, bloque movido, numerador Anita vs ERP/ctamov y una OP de control';

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $resultados = [];

    public function handle(): int
    {
        $empresa = (int) $this->option('empresa');
        $ventana = max(1, (int) $this->option('ventana'));
        $mapeoPath = $this->option('mapeo') ?: base_path('storage/app/renumeracion-transferencias/mapeo_ejecutado.csv');

        $api = new ApiAnita();
        $mapa = $this->leerMapeo($mapeoPath);

        $this->controlDuplicados();
        $this->controlMapeo($mapa);
        $this->controlBloqueMovido($mapa);

        $numerador = $this->leerNumerador($api, $empresa);
        $this->controlNumerador($numerador, $ventana, $api, $empresa);
        $this->controlTransferenciasNoMovidas($mapa);
        $this->controlOpDeControl($api, $empresa, (int) $this->option('asiento-op'));

        $this->table(['Control', 'Estado', 'Detalle'], $this->resultados);

        $fallas = collect($this->resultados)->where(1, 'FAIL')->count();
        $this->line($fallas === 0 ? 'RESULTADO: OK' : "RESULTADO: {$fallas} control(es) con FAIL");

        return $fallas === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function registrar(string $control, bool $ok, string $detalle, bool $informativo = false): void
    {
        $estado = $informativo ? 'INFO' : ($ok ? 'OK' : 'FAIL');
        $this->resultados[] = [$control, $estado, $detalle];
    }

    /**
     * @return array<int, array{id: int, actual: int, nuevo: int}>
     */
    private function leerMapeo(string $path): array
    {
        if (! is_file($path)) {
            $this->registrar('Mapeo ejecutado', false, 'no existe: '.$path);

            return [];
        }

        $lineas = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        array_shift($lineas);

        $mapa = [];
        foreach ($lineas as $linea) {
            [$id, $actual, $nuevo] = array_map('intval', explode(',', $linea));
            $mapa[$id] = ['id' => $id, 'actual' => $actual, 'nuevo' => $nuevo];
        }

        return $mapa;
    }

    private function controlDuplicados(): void
    {
        $grupos = DB::table('asiento')
            ->select('numeroasiento')
            ->groupBy('numeroasiento')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        $this->registrar('Números duplicados en asiento', $grupos === 0, $grupos.' número(s) repetido(s)');
    }

    /**
     * @param  array<int, array{id: int, actual: int, nuevo: int}>  $mapa
     */
    private function controlMapeo(array $mapa): void
    {
        if ($mapa === []) {
            return;
        }

        $distintos = 0;
        $noTransferencia = 0;
        $faltantes = 0;

        foreach (array_chunk(array_keys($mapa), 1000) as $lote) {
            $filas = DB::table('asiento')
                ->whereIn('id', $lote)
                ->get(['id', 'numeroasiento', 'anita_origen']);

            $encontrados = [];
            foreach ($filas as $fila) {
                $encontrados[(int) $fila->id] = true;
                if ((int) $fila->numeroasiento !== $mapa[(int) $fila->id]['nuevo']) {
                    $distintos++;
                }
                if ((string) $fila->anita_origen !== 'transferencia') {
                    $noTransferencia++;
                }
            }
            $faltantes += count($lote) - count($encontrados);
        }

        $this->registrar(
            'Mapeo ejecutado vs base',
            $distintos === 0 && $faltantes === 0,
            count($mapa).' filas; distintas: '.$distintos.'; no encontradas: '.$faltantes,
        );
        $this->registrar(
            'Filas movidas siguen siendo transferencias',
            $noTransferencia === 0,
            'no transferencia: '.$noTransferencia,
        );
    }

    /**
     * @param  array<int, array{id: int, actual: int, nuevo: int}>  $mapa
     */
    private function controlBloqueMovido(array $mapa): void
    {
        if ($mapa === []) {
            return;
        }

        $nuevos = array_column($mapa, 'nuevo');
        $min = min($nuevos);
        $max = max($nuevos);
        $ids = array_keys($mapa);

        $intrusos = DB::table('asiento')
            ->whereBetween('numeroasiento', [$min, $max])
            ->whereNotIn('id', $ids)
            ->count();

        $this->registrar(
            'Bloque movido sin intrusos',
            $intrusos === 0,
            $min.'..'.$max.'; asientos ajenos en el bloque: '.$intrusos,
        );
    }

    private function leerNumerador(ApiAnita $api, int $empresa): ?int
    {
        $where = " WHERE numa_sistema='contab' and numa_programa='a-ctamov.c' and numa_referencia='".$empresa."'";
        $parsed = ApiAnita::parsearRespuestaLista((string) $api->apiCall([
            'acc' => 'list',
            'tabla' => 'numabm',
            'sistema' => 'shared',
            'campos' => 'numa_ult_numero',
            'whereArmado' => $where,
        ]));

        if ($parsed['error_lectura'] !== null || $parsed['filas'] === []) {
            $this->registrar('Numerador Anita (numabm)', false, 'no se pudo leer: '.($parsed['error_lectura'] ?? 'sin filas'));

            return null;
        }

        return (int) ($parsed['filas'][0]->numa_ult_numero ?? 0);
    }

    private function controlNumerador(?int $numerador, int $ventana, ApiAnita $api, int $empresa): void
    {
        if ($numerador === null) {
            return;
        }

        $desde = $numerador + 1;
        $hasta = $numerador + $ventana;

        $usadosErp = DB::table('asiento')
            ->whereBetween('numeroasiento', [$desde, $hasta])
            ->count();

        $this->registrar(
            'Numerador por delante de los asientos ERP',
            $usadosErp === 0,
            'numerador '.$numerador.'; asientos ERP en '.$desde.'..'.$hasta.': '.$usadosErp,
        );

        $parsed = ApiAnita::parsearRespuestaLista((string) $api->apiCall([
            'acc' => 'list',
            'tabla' => 'ctamov',
            'sistema' => 'contab',
            'campos' => 'ctav_empresa,ctav_nro_asiento',
            'whereArmado' => ' WHERE ctav_empresa = '.$empresa
                .' AND ctav_nro_asiento >= '.$desde.' AND ctav_nro_asiento <= '.$hasta,
        ]));

        if ($parsed['error_lectura'] !== null) {
            $this->registrar('ctamov por encima del numerador', false, 'error de lectura: '.$parsed['error_lectura']);

            return;
        }

        $this->registrar(
            'ctamov por encima del numerador',
            count($parsed['filas']) === 0,
            'líneas en '.$desde.'..'.$hasta.': '.count($parsed['filas']),
        );
    }

    /**
     * @param  array<int, array{id: int, actual: int, nuevo: int}>  $mapa
     */
    private function controlTransferenciasNoMovidas(array $mapa): void
    {
        $ids = array_keys($mapa);
        $consulta = DB::table('asiento')
            ->where('anita_origen', 'transferencia')
            ->whereBetween('numeroasiento', [825760, 839663]);

        if ($ids !== []) {
            $consulta->whereNotIn('id', $ids);
        }

        $this->registrar(
            'Transferencias sin colisión (no movidas)',
            true,
            'en 825760..839663: '.$consulta->count().' (no se tocan; son números únicos)',
            informativo: true,
        );
    }

    private function controlOpDeControl(ApiAnita $api, int $empresa, int $asientoId): void
    {
        $asiento = DB::table('asiento')->where('id', $asientoId)->first(['id', 'numeroasiento']);
        if ($asiento === null) {
            $this->registrar('OP de control vs ctamov', false, 'asiento '.$asientoId.' no existe');

            return;
        }

        $movs = DB::table('asiento_movimiento')->where('asiento_id', $asientoId)->get(['monto']);
        $erpTotales = Compare::balanceDesdeAsientoMovimientos($movs);

        $parsed = ApiAnita::parsearRespuestaLista((string) $api->apiCall([
            'acc' => 'list',
            'tabla' => 'ctamov',
            'sistema' => 'contab',
            'campos' => 'ctav_empresa,ctav_nro_asiento,ctav_nro_linea,ctav_d_h,ctav_importe,ctav_tipo,ctav_nro',
            'whereArmado' => ' WHERE ctav_empresa = '.$empresa.' AND ctav_nro_asiento = '.(int) $asiento->numeroasiento,
        ]));

        if ($parsed['error_lectura'] !== null) {
            $this->registrar('OP de control vs ctamov', false, 'error de lectura: '.$parsed['error_lectura']);

            return;
        }

        $problemas = Compare::discrepanciasCtamovVsErp($erpTotales, Compare::totalesDesdeCtamov($parsed['filas']));
        $ctamovPropio = Compare::ctamovTieneOtroComprobante($parsed['filas'], 'OPP', 0) === false;

        $this->registrar(
            'OP de control vs ctamov (asiento '.$asiento->numeroasiento.')',
            $problemas === [] && $ctamovPropio,
            $problemas === [] ? 'cuadra con ctamov' : implode('; ', $problemas),
        );
    }
}
