<?php

namespace App\Support\Contable\ConciliacionBancaria;

use App\Models\Caja\Cheque;
use App\Models\Caja\Cuentacaja;
use App\Models\Tesoreria\PosicionBancariaCheque;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Arma la solapa Pendientes (CHP) preferiendo stock ERP (posicion_bancaria_cheque).
 * Fallback Anita cpromae solo si no hay datos ERP para la cuenta.
 */
final class ConciliacionBancariaPendientesCpromaeSupport
{
    public function __construct(
        private readonly ConciliacionBancariaCpromaeBridgeReader $bridge = new ConciliacionBancariaCpromaeBridgeReader(),
    ) {
    }

    /**
     * @param  list<string>  $numerosCheque  Números a resolver (Excel Contaduría o Ch: mayor)
     * @param  array<string, array{tip?: string, importe?: float, fecha_emision?: string|null, fecha_cheque?: string|null, detalle?: string}>  $semillaPorNumero
     * @return array{
     *   pendientes: list<array<string,mixed>>,
     *   caratula: list<array<string,mixed>>,
     *   suma_pendientes: float,
     *   suma_caratula: float,
     *   fuente: string
     * }
     */
    public function armar(
        string $codigoCuentacaja,
        int $empresaId,
        Carbon $fechaCorte,
        array $numerosCheque = [],
        array $semillaPorNumero = [],
        bool $excluirAnulados = true,
        bool $preferirErp = true,
    ): array {
        $corteYmd = (int) $fechaCorte->format('Ymd');
        $numeros = array_values(array_unique(array_filter(array_map(
            static fn ($n) => ltrim((string) preg_replace('/\D/', '', (string) $n), '0'),
            $numerosCheque !== [] ? $numerosCheque : array_keys($semillaPorNumero),
        ), static fn (string $n) => $n !== '' && $n !== '0')));

        $rows = [];
        $fuente = 'sin_datos';

        if ($preferirErp) {
            $erp = $this->listarDesdeErp($codigoCuentacaja, $empresaId, $numeros);
            if ($erp !== []) {
                $rows = $erp;
                $fuente = $semillaPorNumero !== []
                    ? 'erp_semilla'
                    : ($numeros !== [] ? 'erp_por_numeros' : 'erp_cuenta');
            }
        }

        if ($rows === []) {
            if ($numeros !== []) {
                $rows = $this->bridge->listarPorNumeros($codigoCuentacaja, $numeros, $empresaId);
                $fuente = $semillaPorNumero !== [] ? 'cpromae_semilla_excel' : 'cpromae_por_numeros';
            } else {
                $rows = $this->bridge->listarPorCuenta($codigoCuentacaja, $empresaId);
                $fuente = 'cpromae_cuenta';
            }
        }

        $byNumero = [];
        foreach ($rows as $row) {
            $mapped = is_array($row) && isset($row['numero_cheque'])
                ? $row
                : $this->mapearFila($row);
            if ($mapped === null) {
                continue;
            }
            if ($excluirAnulados && $this->estaAnulado($mapped) && abs((float) $mapped['importe']) < 0.005) {
                // Anulado con importe 0: si hay semilla Excel, se reinyecta abajo.
                continue;
            }
            if ($excluirAnulados && $this->estaAnulado($mapped) && $semillaPorNumero === []) {
                continue;
            }
            $nro = $mapped['numero_cheque'];
            if (! isset($byNumero[$nro]) || trim((string) $mapped['estado']) === '') {
                $byNumero[$nro] = $mapped;
            }
        }

        // Completa / sobreescribe con semilla Contaduría (importes y filas faltantes).
        foreach ($semillaPorNumero as $nroRaw => $seed) {
            $nro = ltrim((string) preg_replace('/\D/', '', (string) $nroRaw), '0');
            if ($nro === '' || $nro === '0') {
                continue;
            }
            $base = $byNumero[$nro] ?? [
                'tip' => (string) ($seed['tip'] ?? 'CHP'),
                'numero_cheque' => $nro,
                'fecha_emision' => $seed['fecha_emision'] ?? null,
                'fecha_cheque' => $seed['fecha_cheque'] ?? null,
                'fecha_entrega' => null,
                'fecha_conciliacion' => null,
                'importe' => 0.0,
                'estado' => '',
                'estado_banco' => '',
                'entregado_a' => '',
                'proveedor_codigo' => '',
                'nro_op' => '',
                'para_dep' => '',
                'incluye_caratula' => false,
                'origen_json' => ['semilla' => true],
            ];
            if (! empty($seed['fecha_emision'])) {
                $base['fecha_emision'] = $seed['fecha_emision'];
            }
            if (! empty($seed['fecha_cheque'])) {
                $base['fecha_cheque'] = $seed['fecha_cheque'];
            }
            if (isset($seed['tip']) && $seed['tip'] !== '') {
                $base['tip'] = (string) $seed['tip'];
            }
            // Débito/crédito Anita (TED en Débitos, CHP en Créditos, etc.).
            if (array_key_exists('debe', $seed) || array_key_exists('haber', $seed)) {
                $base['debe'] = isset($seed['debe']) && $seed['debe'] !== null
                    ? round((float) $seed['debe'], 2)
                    : null;
                $base['haber'] = isset($seed['haber']) && $seed['haber'] !== null
                    ? round((float) $seed['haber'], 2)
                    : null;
            }
            // Semilla con importe 0 no debe pisar un monto ERP/cpromae válido.
            $impSeed = isset($seed['importe']) ? round((float) $seed['importe'], 2) : null;
            if ($impSeed !== null && abs($impSeed) > 0.005) {
                $impBase = abs((float) ($base['importe'] ?? 0));
                if ($impBase < 0.005 || abs(abs($impSeed) - $impBase) > 0.02) {
                    // CH* quedan en absoluto (crédito pendiente). Resto conserva signo Anita (− = débito).
                    $tipSeed = strtoupper(trim((string) ($base['tip'] ?? $seed['tip'] ?? 'CHP')));
                    $esCheque = in_array($tipSeed, ['CHP', 'CHD', 'CHQ', 'CHE', 'ACP'], true) || $tipSeed === '';
                    $base['importe'] = $esCheque ? abs($impSeed) : $impSeed;
                    $base['origen_json'] = array_merge(
                        is_array($base['origen_json'] ?? null) ? $base['origen_json'] : [],
                        ['importe_desde_excel' => true],
                    );
                }
            }
            if (! empty($seed['detalle'])) {
                $base['entregado_a'] = $base['entregado_a'] !== ''
                    ? $base['entregado_a']
                    : (string) $seed['detalle'];
            }
            if (trim((string) ($base['nro_op'] ?? '')) === '' && ! empty($seed['nro_op'])) {
                $base['nro_op'] = (string) $seed['nro_op'];
            }
            if (trim((string) ($base['proveedor_codigo'] ?? '')) === '' && ! empty($seed['proveedor_codigo'])) {
                $base['proveedor_codigo'] = (string) $seed['proveedor_codigo'];
            }
            $byNumero[$nro] = $base;
        }

        $pendientes = array_values($byNumero);
        $ccId = $this->resolverCuentacajaId($codigoCuentacaja, $empresaId);
        $pendientes = ConciliacionBancariaChequeErpEnrichSupport::enriquecerPendientes(
            $pendientes,
            $empresaId,
            $ccId,
        );
        // Siempre: la semilla Excel/snapshot reinyecta CHP canjeados; hay que sacarlos
        // aunque excluirAnulados venga false ($semilla === [] en el caller).
        $pendientes = $this->quitarPendientesFueraDeCartera($pendientes, $empresaId, $ccId);
        usort($pendientes, static function (array $a, array $b): int {
            return [$a['fecha_emision'] ?? '', $a['numero_cheque']]
                <=> [$b['fecha_emision'] ?? '', $b['numero_cheque']];
        });

        $caratula = [];
        foreach ($pendientes as &$p) {
            $p['incluye_caratula'] = $this->incluyeEnCaratula($p, $corteYmd);
            if ($p['incluye_caratula']) {
                $caratula[] = $p;
            }
        }
        unset($p);

        $sumaPend = round(array_sum(array_map(static fn (array $p) => (float) $p['importe'], $pendientes)), 2);
        $sumaCar = round(array_sum(array_map(static fn (array $p) => (float) $p['importe'], $caratula)), 2);

        return [
            'pendientes' => $pendientes,
            'caratula' => $caratula,
            'suma_pendientes' => $sumaPend,
            'suma_caratula' => $sumaCar,
            'fuente' => $fuente,
        ];
    }

    /**
     * Carátula Contaduría: cheques de Pendientes con F.Dev (cpro_fecha_cheque) en el mes de corte.
     * En mayo/26 eso replica exactamente -95.778.606,73 sobre la solapa Pendientes del Excel.
     *
     * @param  array<string, mixed>  $cheque
     */
    public function incluyeEnCaratula(array $cheque, int $fechaCorteYmd): bool
    {
        $venc = $this->fechaYmd($cheque['fecha_cheque'] ?? null);
        if ($venc <= 0) {
            return false;
        }

        return intdiv($venc, 100) === intdiv($fechaCorteYmd, 100);
    }

    /**
     * @param  list<array{tip: string, numero: string, importe: float, detalle?: string, fecha_emision?: string|null, fecha_cheque?: string|null}>  $chequesExcel
     * @return array<string, array{tip: string, importe: float, fecha_emision?: string|null, fecha_cheque?: string|null, detalle?: string}>
     */
    public static function semillaDesdeExcelDetalle(array $chequesExcel): array
    {
        $out = [];
        foreach ($chequesExcel as $ch) {
            $n = ltrim((string) preg_replace('/\D/', '', (string) ($ch['numero'] ?? '')), '0');
            if ($n === '' || $n === '0') {
                continue;
            }
            $tip = (string) ($ch['tip'] ?? 'CHP');
            $tipUp = strtoupper(trim($tip));
            $imp = (float) ($ch['importe'] ?? 0);
            // CH*: absoluto (crédito pendiente). Resto: conserva signo Anita (− = Débitos).
            $esCheque = in_array($tipUp, ['CHP', 'CHD', 'CHQ', 'CHE', 'ACP'], true) || $tipUp === '';
            $debe = array_key_exists('debe', $ch) ? $ch['debe'] : null;
            $haber = array_key_exists('haber', $ch) ? $ch['haber'] : null;
            if ($debe === null && $haber === null) {
                if ($imp < -0.005) {
                    $debe = abs($imp);
                } elseif ($imp > 0.005) {
                    $haber = abs($imp);
                }
            }
            $out[$n] = [
                'tip' => $tip !== '' ? $tip : 'CHP',
                'importe' => $esCheque ? abs($imp) : round($imp, 2),
                'debe' => $debe !== null ? round((float) $debe, 2) : null,
                'haber' => $haber !== null ? round((float) $haber, 2) : null,
                'fecha_emision' => $ch['fecha_emision'] ?? null,
                'fecha_cheque' => $ch['fecha_cheque'] ?? null,
                'detalle' => (string) ($ch['detalle'] ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Stock ERP (posicion_bancaria_cheque) ya sincronizado desde cpromae/Excel.
     *
     * @param  list<string>  $numeros  vacío = toda la cuenta
     * @return list<array<string,mixed>>
     */
    private function listarDesdeErp(string $codigoCuentacaja, int $empresaId, array $numeros): array
    {
        if (! Schema::hasTable('posicion_bancaria_cheque')) {
            return [];
        }

        $ccId = $this->resolverCuentacajaId($codigoCuentacaja, $empresaId);
        if ($ccId <= 0) {
            return [];
        }

        $q = PosicionBancariaCheque::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', (int) $ccId)
            ->where('activo', true);

        if ($numeros !== []) {
            $q->whereIn('numero_cheque', $numeros);
        }

        $out = [];
        foreach ($q->get() as $ch) {
            $paraDep = null;
            if (is_array($ch->origen_json)) {
                $paraDep = $ch->origen_json['para_dep'] ?? null;
            }
            $out[] = [
                'tip' => (string) ($ch->tip ?: 'CHP'),
                'numero_cheque' => (string) $ch->numero_cheque,
                'fecha_emision' => $ch->fecha_emision?->toDateString(),
                'fecha_cheque' => $ch->fecha_cheque?->toDateString(),
                'fecha_entrega' => $ch->fecha_entrega?->toDateString(),
                'fecha_conciliacion' => null,
                'importe' => round((float) $ch->importe, 2),
                'estado' => (string) ($ch->estado ?? ''),
                'estado_banco' => (string) ($ch->estado_banco ?? ''),
                'entregado_a' => (string) ($ch->entregado_a ?? ''),
                'proveedor_codigo' => (string) ($ch->proveedor_codigo ?? ''),
                'nro_op' => (string) ($ch->nro_op ?? ''),
                'para_dep' => (string) ($paraDep ?? ''),
                'incluye_caratula' => false,
                'origen_json' => [
                    'fuente' => 'posicion_bancaria_cheque',
                    'id' => $ch->id,
                ],
            ];
        }

        return $out;
    }

    /**
     * @param  object|array<string,mixed>  $row
     * @return array<string,mixed>|null
     */
    public function mapearFila(object|array $row): ?array
    {
        $r = is_array($row) ? (object) $row : $row;
        $nro = ltrim((string) preg_replace('/\D/', '', (string) ($r->cpro_nro_cheque ?? '')), '0');
        if ($nro === '' || $nro === '0') {
            return null;
        }

        $fechaEntrega = $this->parseFechaAnita($r->cpro_fecha_entrega ?? null);

        return [
            'tip' => 'CHP',
            'numero_cheque' => $nro,
            'fecha_emision' => $this->parseFechaAnita($r->cpro_fecha_emision ?? null)?->toDateString(),
            'fecha_cheque' => $this->parseFechaAnita($r->cpro_fecha_cheque ?? null)?->toDateString(),
            'fecha_entrega' => $fechaEntrega?->toDateString(),
            'fecha_conciliacion' => null,
            'importe' => round((float) ($r->cpro_importe ?? 0), 2),
            'estado' => (string) ($r->cpro_estado ?? ''),
            'estado_banco' => (string) ($r->cpro_estado_banco ?? ''),
            'entregado_a' => trim((string) ($r->cpro_entregado_a ?? '')),
            'proveedor_codigo' => ltrim((string) ($r->cpro_proveedor ?? ''), '0'),
            'nro_op' => (string) ($r->cpro_nro_op ?? ''),
            'para_dep' => (string) ($r->cpro_para_dep ?? ''),
            'incluye_caratula' => false,
            'origen_json' => [
                'cpro_cuenta' => (string) ($r->cpro_cuenta ?? ''),
                'cpro_empresa' => (string) ($r->cpro_empresa ?? ''),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $cheque
     */
    private function estaAnulado(array $cheque): bool
    {
        return strtoupper(trim((string) ($cheque['estado'] ?? ''))) === 'A';
    }

    /**
     * Saca de pendientes los CHP que el ERP ya anuló o canjeó (aunque la semilla Excel los traiga).
     *
     * @param  list<array<string, mixed>>  $pendientes
     * @return list<array<string, mixed>>
     */
    public function quitarPendientesFueraDeCartera(array $pendientes, int $empresaId, int $cuentacajaId): array
    {
        if ($pendientes === [] || ! Schema::hasTable('cheque')) {
            return $pendientes;
        }

        $nros = [];
        foreach ($pendientes as $p) {
            $n = ltrim((string) preg_replace('/\D/', '', (string) ($p['numero_cheque'] ?? '')), '0');
            if ($n !== '' && $n !== '0') {
                $nros[$n] = true;
            }
        }
        if ($nros === []) {
            return $pendientes;
        }

        $fuera = $this->numerosFueraDeCarteraErp(array_keys($nros), $empresaId, $cuentacajaId);
        if ($fuera === []) {
            return $pendientes;
        }

        return array_values(array_filter(
            $pendientes,
            static function (array $p) use ($fuera): bool {
                $n = ltrim((string) preg_replace('/\D/', '', (string) ($p['numero_cheque'] ?? '')), '0');

                return $n === '' || $n === '0' || ! isset($fuera[$n]);
            }
        ));
    }

    /**
     * @param  list<string>  $nros
     * @return array<string, true>
     */
    public function numerosFueraDeCarteraErp(array $nros, int $empresaId, int $cuentacajaId): array
    {
        if ($nros === [] || ! Schema::hasTable('cheque')) {
            return [];
        }

        $q = Cheque::query()
            ->whereIn('numerocheque', $nros)
            ->where('origen', 'E');
        if ($empresaId > 0 && Schema::hasColumn('cheque', 'empresa_id')) {
            $q->where('empresa_id', $empresaId);
        }
        if ($cuentacajaId > 0 && Schema::hasColumn('cheque', 'cuentacaja_id')) {
            $q->where('cuentacaja_id', $cuentacajaId);
        }

        $fuera = [];
        $ids = [];
        foreach ($q->get(['id', 'numerocheque', 'estado']) as $ch) {
            $n = ltrim((string) preg_replace('/\D/', '', (string) $ch->numerocheque), '0');
            if ($n === '' || $n === '0') {
                continue;
            }
            $ids[(int) $ch->id] = $n;
            if (strtoupper(trim((string) ($ch->estado ?? ''))) === 'A') {
                $fuera[$n] = true;
            }
        }

        // Canje: otro cheque apunta a este como cheque_reemplaza_id.
        if ($ids !== [] && Schema::hasColumn('cheque', 'cheque_reemplaza_id')) {
            $reemplazados = Cheque::query()
                ->whereIn('cheque_reemplaza_id', array_keys($ids))
                ->pluck('cheque_reemplaza_id');
            foreach ($reemplazados as $idReemplazado) {
                $n = $ids[(int) $idReemplazado] ?? null;
                if ($n !== null) {
                    $fuera[$n] = true;
                }
            }
        }

        // posicion_bancaria: baja por activo=0 o estado A (a veces activo quedó 1 tras canje).
        if ($cuentacajaId > 0 && Schema::hasTable('posicion_bancaria_cheque')) {
            $bajas = PosicionBancariaCheque::query()
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->whereIn('numero_cheque', $nros)
                ->where(function ($q): void {
                    $q->where('activo', false)
                        ->orWhereRaw("UPPER(TRIM(COALESCE(estado, ''))) = 'A'");
                })
                ->pluck('numero_cheque');
            foreach ($bajas as $nro) {
                $n = ltrim((string) preg_replace('/\D/', '', (string) $nro), '0');
                if ($n !== '' && $n !== '0') {
                    $fuera[$n] = true;
                }
            }
        }

        return $fuera;
    }

    private function parseFechaAnita(mixed $valor): ?Carbon
    {
        if ($valor === null || $valor === '' || $valor === '0' || $valor === 0) {
            return null;
        }
        $s = preg_replace('/\D/', '', (string) $valor) ?? '';
        if (strlen($s) !== 8) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Ymd', $s)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function fechaYmd(mixed $valor): int
    {
        if ($valor === null || $valor === '') {
            return 0;
        }
        try {
            return (int) Carbon::parse((string) $valor)->format('Ymd');
        } catch (\Throwable) {
            return 0;
        }
    }

    private function resolverCuentacajaId(string $codigoCuentacaja, int $empresaId): int
    {
        $codigoNorm = ltrim($codigoCuentacaja, '0');
        if ($codigoNorm === '') {
            $codigoNorm = '0';
        }
        $id = Cuentacaja::query()
            ->where('empresa_id', $empresaId)
            ->where(function ($q) use ($codigoCuentacaja, $codigoNorm) {
                $q->where('codigo', $codigoCuentacaja)
                    ->orWhere('codigo', $codigoNorm)
                    ->orWhere('codigo', str_pad($codigoNorm, 8, '0', STR_PAD_LEFT));
            })
            ->value('id');

        return (int) ($id ?? 0);
    }
}
