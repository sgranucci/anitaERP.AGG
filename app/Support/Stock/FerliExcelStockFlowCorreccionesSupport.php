<?php

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Combinacion;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Correcciones del Excel artesanal «STOCK FLOW» (hombre/mujer) antes del plan CONOT+ALTAP.
 * No persiste stock: solo normaliza filas y arma el reporte de verificación.
 */
final class FerliExcelStockFlowCorreccionesSupport
{
    /**
     * @param  list<array<string, mixed>>  $filas
     * @return array{filas: list<array<string, mixed>>, correcciones: list<array<string, mixed>>, omitidas: list<array<string, mixed>>}
     */
    public static function aplicar(array $filas): array
    {
        $out = [];
        $correcciones = [];
        $omitidas = [];

        foreach ($filas as $fila) {
            $skuDigits = (string) ($fila['sku'] ?? '');
            if ($skuDigits === '') {
                $skuDigits = FerliExcelStockImportParser::extraerSkuDigits((string) ($fila['sku_excel'] ?? ''));
            }
            $colorNorm = self::normColor((string) ($fila['descripcion'] ?? ''));
            $corr = null;

            // ROSE NUDE/FLAMINGO vino en M 02; en ERP está en M 01 como ROSA NUDE-FLAMINGO.
            if ($skuDigits === '43504202' && self::esRosaNudeFlamingo($colorNorm)) {
                $corr = [
                    'tipo' => 'articulo_y_combinacion',
                    'motivo' => 'ROSE NUDE/FLAMINGO no existe en FLOW M 02; en ERP es FLOW M 01 / ROSA NUDE-FLAMINGO',
                    'sku_antes' => (string) $fila['sku_excel'],
                    'combinacion_antes' => (string) $fila['descripcion'],
                    'sku_despues' => 'FLOW M 01 43504201',
                    'combinacion_despues' => 'ROSA NUDE-FLAMINGO',
                ];
                $fila['sku_excel'] = 'FLOW M 01                    43-5042-01';
                $fila['sku'] = '43504201';
                $fila['descripcion'] = 'ROSA NUDE-FLAMINGO';
                $fila['codigo_combinacion'] = '';
            }

            // CINZA NEVOA/SPLASH G → CINZA NEV-SPL GOIABA (mismo artículo).
            if ($skuDigits === '43504201' && str_contains($colorNorm, 'CINZANEV') && str_contains($colorNorm, 'SPLASH')) {
                $corr = [
                    'tipo' => 'combinacion',
                    'motivo' => 'Nombre Excel CINZA NEVOA/SPLASH G → ERP CINZA NEV-SPL GOIABA',
                    'sku_antes' => (string) $fila['sku_excel'],
                    'combinacion_antes' => (string) $fila['descripcion'],
                    'sku_despues' => (string) $fila['sku_excel'],
                    'combinacion_despues' => 'CINZA NEV-SPL GOIABA',
                ];
                $fila['descripcion'] = 'CINZA NEV-SPL GOIABA';
                $fila['codigo_combinacion'] = '';
            }

            // CANELA-FLAMINGO → CANELA/FLAMINGO.
            if ($skuDigits === '43504202' && $colorNorm === 'CANELAFLAMINGO') {
                $corr = [
                    'tipo' => 'combinacion',
                    'motivo' => 'Nombre Excel CANELA-FLAMINGO → ERP CANELA/FLAMINGO',
                    'sku_antes' => (string) $fila['sku_excel'],
                    'combinacion_antes' => (string) $fila['descripcion'],
                    'sku_despues' => (string) $fila['sku_excel'],
                    'combinacion_despues' => 'CANELA/FLAMINGO',
                ];
                $fila['descripcion'] = 'CANELA/FLAMINGO';
                $fila['codigo_combinacion'] = '';
            }

            // GRAFITE/SPLASH en H 03 → GRAFITE-NIMBUS (misma SKU 43504503).
            if ($skuDigits === '43504503' && str_contains($colorNorm, 'GRAFITE') && str_contains($colorNorm, 'SPLASH')) {
                $corr = [
                    'tipo' => 'combinacion',
                    'motivo' => 'GRAFITE/SPLASH no existe en H 03; en ERP del mismo artículo: GRAFITE-NIMBUS. (Alternativa H 02 GRAFITTI-SPLASH GRA — no usada)',
                    'sku_antes' => (string) $fila['sku_excel'],
                    'combinacion_antes' => (string) $fila['descripcion'],
                    'sku_despues' => (string) $fila['sku_excel'],
                    'combinacion_despues' => 'GRAFITE-NIMBUS',
                ];
                $fila['descripcion'] = 'GRAFITE-NIMBUS';
                $fila['codigo_combinacion'] = '';
            }

            // «FLOW NEW H 02» con SKU 43-5045-02 (H 02) + PRETO-CREPPE → SKU NEW H 02 43508202.
            if (
                $skuDigits === '43504502'
                && (str_contains(strtoupper((string) $fila['sku_excel']), 'NEW') || self::esPretoCreppe($colorNorm))
                && self::esPretoCreppe($colorNorm)
            ) {
                $corr = [
                    'tipo' => 'sku',
                    'motivo' => 'SKU 43-5045-02 es FLOW H 02; PRETO-CREPPE existe en FLOW NEW H 02 (43-5082-02). Se corrige el SKU',
                    'sku_antes' => (string) $fila['sku_excel'],
                    'combinacion_antes' => (string) $fila['descripcion'],
                    'sku_despues' => 'FLOW NEW H 02 43-5082-02',
                    'combinacion_despues' => 'PRETO-CREPPE',
                ];
                $fila['sku_excel'] = 'FLOW NEW H 02         43-5082-02';
                $fila['sku'] = '43508202';
                $fila['descripcion'] = 'PRETO-CREPPE';
                $fila['codigo_combinacion'] = '';
            }

            // PRETO-CREPPE-ROJO → PRETO-CREPPE.
            if ($skuDigits === '43508202' && $colorNorm === 'PRETOCREPPEROJO') {
                $corr = [
                    'tipo' => 'combinacion',
                    'motivo' => 'PRETO-CREPPE-ROJO no existe; se carga como PRETO-CREPPE',
                    'sku_antes' => (string) $fila['sku_excel'],
                    'combinacion_antes' => (string) $fila['descripcion'],
                    'sku_despues' => (string) $fila['sku_excel'],
                    'combinacion_despues' => 'PRETO-CREPPE',
                ];
                $fila['descripcion'] = 'PRETO-CREPPE';
                $fila['codigo_combinacion'] = '';
            }

            if ($corr !== null) {
                $corr['hoja'] = (string) ($fila['hoja'] ?? '');
                $corr['fila'] = (int) ($fila['fila'] ?? 0);
                $corr['pares'] = (float) ($fila['pares'] ?? 0);
                $corr['modulos'] = (int) ($fila['modulos'] ?? 0);
                $corr['talles'] = $fila['talles'] ?? [];
                $correcciones[] = $corr;
            }

            // No listar «sin_deposito»: el planner puede completar depósito default después.
            if (! empty($fila['omitir']) && $fila['omitir'] !== 'sin_deposito') {
                $omitidas[] = [
                    'hoja' => (string) ($fila['hoja'] ?? ''),
                    'fila' => (int) ($fila['fila'] ?? 0),
                    'sku_excel' => (string) ($fila['sku_excel'] ?? ''),
                    'combinacion' => (string) ($fila['descripcion'] ?? ''),
                    'motivo' => (string) $fila['omitir'],
                    'pares' => (float) ($fila['pares'] ?? 0),
                ];
            }

            $out[] = $fila;
        }

        return [
            'filas' => $out,
            'correcciones' => $correcciones,
            'omitidas' => $omitidas,
        ];
    }

    /**
     * Filas del Excel sin SKU usable (ej. HOMBRE fila 6 con curva pero sin artículo).
     *
     * @return list<array<string, mixed>>
     */
    public static function filasSinArticulo(string $path): array
    {
        $wb = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $omitidas = [];
        foreach ($wb->getAllSheets() as $ws) {
            $rows = $ws->toArray(null, true, true, false);
            if ($rows === []) {
                continue;
            }
            $header = $rows[0] ?? [];
            $hasCurve = false;
            foreach ($header as $cell) {
                if (is_numeric($cell) && (int) $cell >= 5 && (int) $cell <= 47) {
                    $hasCurve = true;
                    break;
                }
            }
            if (! $hasCurve) {
                continue;
            }
            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $art = trim((string) ($row[1] ?? ''));
                $comb = trim((string) ($row[2] ?? ''));
                $nums = 0.0;
                for ($c = 3; $c <= 8; $c++) {
                    if (is_numeric($row[$c] ?? null) && (float) $row[$c] > 0) {
                        $nums += (float) $row[$c];
                    }
                }
                $modulos = is_numeric($row[11] ?? null) ? (float) $row[11] : 0.0;
                if ($art === '' && $comb === '' && $nums > 0) {
                    $omitidas[] = [
                        'hoja' => $ws->getTitle(),
                        'fila' => $i + 1,
                        'sku_excel' => '',
                        'combinacion' => '',
                        'motivo' => 'Fila con curva/módulos sin artículo ni combinación (no se carga)',
                        'pares' => $nums * max(1, $modulos),
                        'modulos' => $modulos,
                        'curva_ps' => $nums,
                    ];
                }
            }
        }

        return $omitidas;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  list<array<string, mixed>>  $correcciones
     * @param  list<array<string, mixed>>  $omitidas
     */
    public static function escribirReporteVerificacion(
        string $path,
        array $plan,
        array $correcciones,
        array $omitidas
    ): string {
        $ss = new Spreadsheet();

        $ws = $ss->getActiveSheet();
        $ws->setTitle('ALTAP propuesto');
        $ws->fromArray([
            'Hoja', 'Fila Excel', 'SKU Excel', 'SKU ERP', 'Artículo', 'Combinación Excel→ERP',
            'Cód. comb.', 'Depósito', 'Lote (nuevo)', 'Módulos', 'Pares', 'Talles (medida=cant)',
                            'Stock actual mismo dep./comb.', 'Estado resolución',
        ], null, 'A1');
        $r = 2;
        foreach ($plan['altap'] ?? [] as $a) {
            $depFila = (string) ($a['deposito_codigo'] ?? ($plan['opciones']['deposito_default'] ?? '1'));
            $stockActual = self::saldoCombinacionEnDepositoCodigo(
                (int) $a['articulo_id'],
                (int) $a['combinacion_id'],
                $depFila
            );
            $tallesTxt = [];
            foreach ($a['talles'] as $med => $cant) {
                $tallesTxt[] = $med.'='.$cant;
            }
            $ws->fromArray([[
                $a['archivo'] ?? '',
                $a['fila'] ?? '',
                $a['sku_excel'] ?? '',
                $a['sku'] ?? '',
                Articulo::query()->whereKey($a['articulo_id'])->value('descripcion') ?? '',
                Combinacion::query()->whereKey($a['combinacion_id'])->value('nombre') ?? '',
                $a['codigo_combinacion'] ?? '',
                $a['deposito_codigo'] ?? '',
                $a['lote'] ?? '',
                $a['modulos'] ?? '',
                $a['pares'] ?? '',
                implode(' ', $tallesTxt),
                $stockActual,
                ($a['errores'] ?? []) === [] ? 'OK' : implode('; ', $a['errores'] ?? []),
            ]], null, 'A'.$r);
            $r++;
        }

        $ws2 = $ss->createSheet();
        $ws2->setTitle('Correcciones');
        $ws2->fromArray([
            'Hoja', 'Fila', 'Tipo', 'Motivo', 'SKU antes', 'Comb. antes', 'SKU después', 'Comb. después', 'Pares', 'Módulos',
        ], null, 'A1');
        $r = 2;
        foreach ($correcciones as $c) {
            $ws2->fromArray([[
                $c['hoja'] ?? '',
                $c['fila'] ?? '',
                $c['tipo'] ?? '',
                $c['motivo'] ?? '',
                $c['sku_antes'] ?? '',
                $c['combinacion_antes'] ?? '',
                $c['sku_despues'] ?? '',
                $c['combinacion_despues'] ?? '',
                $c['pares'] ?? '',
                $c['modulos'] ?? '',
            ]], null, 'A'.$r);
            $r++;
        }

        $ws3 = $ss->createSheet();
        $ws3->setTitle('Omitidas y avisos');
        $ws3->fromArray(['Hoja', 'Fila', 'SKU', 'Combinación', 'Motivo', 'Pares'], null, 'A1');
        $r = 2;
        foreach ($omitidas as $o) {
            $ws3->fromArray([[
                $o['hoja'] ?? '',
                $o['fila'] ?? '',
                $o['sku_excel'] ?? '',
                $o['combinacion'] ?? '',
                $o['motivo'] ?? '',
                $o['pares'] ?? '',
            ]], null, 'A'.$r);
            $r++;
        }

        // Aviso: FLOW H 02 con stock en el depósito del plan y no entra en el Excel corregido.
        $depPlan = (string) ($plan['opciones']['deposito_default'] ?? '1');
        $h02 = Articulo::query()->where('sku', '43504502')->first();
        if ($h02) {
            $saldoH02 = self::saldoArticuloEnDepositoCodigo((int) $h02->id, $depPlan);
            if (abs($saldoH02) > 0.001) {
                $ws3->fromArray([[
                    '',
                    '',
                    '43504502',
                    '(todas)',
                    'AVISO: FLOW H 02 tiene '.$saldoH02.' pares en depósito '.$depPlan.' y no figura en el Excel corregido → el CONOT no lo toca',
                    $saldoH02,
                ]], null, 'A'.$r);
            }
        }

        $ws4 = $ss->createSheet();
        $ws4->setTitle('CONOT dep 1');
        $ws4->fromArray([
            'Tipo', 'Lote', 'Artículo ID', 'SKU', 'Combinación', 'Depósito', 'Pares a anular/ajustar',
        ], null, 'A1');
        $r = 2;
        $artCache = [];
        $combCache = [];
        foreach ($plan['conot']['grupos'] ?? [] as $g) {
            $aid = (int) $g['articulo_id'];
            $cid = (int) $g['combinacion_id'];
            if (! isset($artCache[$aid])) {
                $artCache[$aid] = (string) (Articulo::query()->whereKey($aid)->value('sku') ?? '');
            }
            if (! isset($combCache[$cid])) {
                $combCache[$cid] = (string) (Combinacion::query()->whereKey($cid)->value('nombre') ?? '');
            }
            $ws4->fromArray([[
                $g['tipo'] ?? '',
                $g['lote'] ?? '',
                $aid,
                $artCache[$aid],
                $combCache[$cid],
                $g['deposito_codigo'] ?? '',
                $g['pares'] ?? '',
            ]], null, 'A'.$r);
            $r++;
        }

        $ws5 = $ss->createSheet();
        $ws5->setTitle('Resumen');
        $ws5->fromArray([
            ['Métrica', 'Valor'],
            ['Depósito ALTAP/CONOT', (string) (($plan['opciones']['deposito_default'] ?? '') !== ''
                ? $plan['opciones']['deposito_default']
                : '(según Excel)')],
            ['ALTAP filas', $plan['altap_filas'] ?? 0],
            ['ALTAP pares', $plan['altap_pares'] ?? 0],
            ['CONOT grupos', $plan['conot']['grupos_count'] ?? 0],
            ['CONOT pares positivos', $plan['conot']['pares_positivos'] ?? 0],
            ['ALTAP ajuste (negativos)', abs((float) ($plan['conot']['pares_negativos'] ?? 0))],
            ['Correcciones aplicadas', count($correcciones)],
            ['Omitidas / avisos', count($omitidas)],
            ['Errores de resolución', count($plan['errores'] ?? [])],
        ], null, 'A1');

        $writer = new Xlsx($ss);
        $writer->save($path);

        return $path;
    }

    private static function saldoCombinacionEnDepositoCodigo(int $articuloId, int $combinacionId, string $depositoCodigo): float
    {
        $depId = self::depositoIdPorCodigo($depositoCodigo);
        if ($depId <= 0 || $articuloId <= 0 || $combinacionId <= 0) {
            return 0.0;
        }

        return (float) (DB::table('articulo_movimiento as am')
            ->join('articulo_movimiento_talle as amt', 'amt.articulo_movimiento_id', '=', 'am.id')
            ->where('am.articulo_id', $articuloId)
            ->where('am.combinacion_id', $combinacionId)
            ->where('am.deposito_id', $depId)
            ->sum('amt.cantidad') ?? 0);
    }

    private static function saldoArticuloEnDepositoCodigo(int $articuloId, string $depositoCodigo): float
    {
        $depId = self::depositoIdPorCodigo($depositoCodigo);
        if ($depId <= 0 || $articuloId <= 0) {
            return 0.0;
        }

        return (float) (DB::table('articulo_movimiento as am')
            ->join('articulo_movimiento_talle as amt', 'amt.articulo_movimiento_id', '=', 'am.id')
            ->where('am.articulo_id', $articuloId)
            ->where('am.deposito_id', $depId)
            ->sum('amt.cantidad') ?? 0);
    }

    private static function depositoIdPorCodigo(string $depositoCodigo): int
    {
        $codigo = FerliExcelStockImportParser::aliasDeposito($depositoCodigo) ?? trim($depositoCodigo);
        if ($codigo === '') {
            return 0;
        }

        return (int) DB::table('depmae')->where('codigo', $codigo)->where('empresa_id', 1)->value('id');
    }

    private static function esRosaNudeFlamingo(string $norm): bool
    {
        return str_contains($norm, 'ROSENUDE') || str_contains($norm, 'ROSANUDE');
    }

    private static function esPretoCreppe(string $norm): bool
    {
        return str_starts_with($norm, 'PRETOCREPPE');
    }

    private static function normColor(string $s): string
    {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        $t = strtoupper(trim($t !== false ? $t : $s));

        return preg_replace('/[^A-Z0-9]/', '', $t) ?? '';
    }
}
