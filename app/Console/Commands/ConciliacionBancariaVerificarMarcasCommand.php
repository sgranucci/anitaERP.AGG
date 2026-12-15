<?php

namespace App\Console\Commands;

use App\Models\Contable\ConciliacionBancariaGrupo;
use App\Models\Contable\ConciliacionBancariaGrupoLinea;
use App\Models\Contable\ConciliacionBancariaMarca;
use App\Models\Contable\ConciliacionBancariaPar;
use App\Support\Contable\ConciliacionBancaria\ConciliacionBancariaMarcaSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Compara las marcas de conciliado contra los cruces y grupos guardados, cuenta por cuenta.
 *
 * Tiene que dar cero diferencias. Si no:
 *  - FALTAN: un cruce o grupo sin marca en alguno de sus movimientos (el movimiento figuraría como pendiente).
 *  - HUÉRFANAS: marcas de un cruce o grupo que ya no existe (el movimiento figuraría como conciliado).
 *
 * Sin --reparar solo informa. Con --reparar escribe las marcas que faltan y borra las huérfanas
 * (idempotente: se puede correr las veces que haga falta, también para el relleno inicial).
 */
class ConciliacionBancariaVerificarMarcasCommand extends Command
{
    protected $signature = 'conciliacion-bancaria:verificar-marcas
        {--cuenta= : ID de cuenta de caja (por defecto todas)}
        {--reparar : Escribe las marcas que faltan y borra las huérfanas}';

    protected $description = 'Verifica (y opcionalmente repara) que cada cruce de conciliación bancaria tenga sus marcas de conciliado.';

    public function handle(): int
    {
        $reparar = (bool) $this->option('reparar');
        $cuentas = $this->cuentas();
        if ($cuentas === []) {
            $this->info('No hay cuentas con conciliaciones.');

            return self::SUCCESS;
        }

        $totalProblemas = 0;
        $filas = [];
        foreach ($cuentas as $c) {
            $r = $this->verificarCuenta((int) $c->empresa_id, (int) $c->cuentacaja_id, $reparar);
            $totalProblemas += $r['faltan'] + $r['huerfanas'];
            $filas[] = [
                $c->empresa_id,
                $c->cuentacaja_id,
                $r['pares'],
                $r['grupos'],
                $r['marcas'],
                $r['faltan'],
                $r['huerfanas'],
                $reparar ? $r['reparadas'] : '-',
            ];
        }

        $this->table(['Empresa', 'Cuenta', 'Cruces', 'Grupos', 'Marcas', 'FALTAN', 'HUÉRFANAS', 'Reparadas'], $filas);

        if ($totalProblemas === 0) {
            $this->info('OK: cada cruce tiene sus marcas y no hay marcas huérfanas.');

            return self::SUCCESS;
        }

        if ($reparar) {
            $this->warn("Se repararon {$totalProblemas} diferencias. Corré de nuevo sin --reparar: tiene que dar OK.");

            return self::SUCCESS;
        }

        $this->error("Hay {$totalProblemas} diferencias. Corré con --reparar para corregirlas.");

        return self::FAILURE;
    }

    /**
     * @return list<object{empresa_id:int, cuentacaja_id:int}>
     */
    private function cuentas(): array
    {
        $filtro = $this->option('cuenta');
        $q = DB::table('conciliacion_bancaria_par')->select('empresa_id', 'cuentacaja_id')
            ->union(DB::table('conciliacion_bancaria_grupo')->select('empresa_id', 'cuentacaja_id'))
            ->union(DB::table('conciliacion_bancaria_marca')->select('empresa_id', 'cuentacaja_id'));

        $rows = DB::query()->fromSub($q, 'x')->select('empresa_id', 'cuentacaja_id')
            ->when($filtro !== null && $filtro !== '', fn ($qq) => $qq->where('cuentacaja_id', (int) $filtro))
            ->orderBy('empresa_id')->orderBy('cuentacaja_id')->get();

        return $rows->all();
    }

    /**
     * @return array{pares:int, grupos:int, marcas:int, faltan:int, huerfanas:int, reparadas:int}
     */
    private function verificarCuenta(int $empresaId, int $cuentacajaId, bool $reparar): array
    {
        $marcas = ConciliacionBancariaMarcaSupport::hashes($empresaId, $cuentacajaId);
        $faltan = 0;
        $reparadas = 0;
        $pares = 0;

        // 1) Cruces 1:1 sin marca en alguno de sus lados (o sin la identidad del cheque).
        ConciliacionBancariaPar::query()
            ->where('empresa_id', $empresaId)->where('cuentacaja_id', $cuentacajaId)
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$marcas, &$faltan, &$reparadas, &$pares, $reparar): void {
                foreach ($chunk as $par) {
                    $pares++;
                    $contable = is_array($par->contable_json) ? $par->contable_json : [];
                    $identidades = ConciliacionBancariaMarcaSupport::hashesIdentidadCheque($contable);
                    $falta = ! isset($marcas['C'][(string) $par->hash_contable])
                        || ! isset($marcas['B'][(string) $par->hash_banco]);
                    foreach ($identidades as $identidad) {
                        if (! isset($marcas['C'][$identidad])) {
                            $falta = true;
                            break;
                        }
                    }
                    if (! $falta) {
                        continue;
                    }
                    $faltan++;
                    if ($reparar) {
                        $reparadas += ConciliacionBancariaMarcaSupport::marcarDesdePar($par);
                    }
                }
            });

        // 2) Líneas de grupo sin marca.
        ConciliacionBancariaGrupoLinea::query()
            ->where('cuentacaja_id', $cuentacajaId)
            ->orderBy('id')
            ->chunkById(2000, function ($chunk) use (&$marcas, &$faltan, &$reparadas, $reparar): void {
                foreach ($chunk as $linea) {
                    $lado = $linea->lado === ConciliacionBancariaGrupoLinea::LADO_BANCO ? 'B' : 'C';
                    $identidades = $lado === 'C'
                        ? ConciliacionBancariaMarcaSupport::hashesIdentidadCheque(is_array($linea->movimiento_json) ? $linea->movimiento_json : [])
                        : [];
                    $falta = ! isset($marcas[$lado][(string) $linea->hash]);
                    foreach ($identidades as $identidad) {
                        if (! isset($marcas['C'][$identidad])) {
                            $falta = true;
                            break;
                        }
                    }
                    if (! $falta) {
                        continue;
                    }
                    $faltan++;
                    if ($reparar) {
                        $reparadas += ConciliacionBancariaMarcaSupport::marcarDesdeGrupoLinea($linea);
                    }
                }
            });

        // 3) Marcas de un cruce o grupo que ya no existe.
        $huerfanas = 0;
        $huerfanasQ = ConciliacionBancariaMarca::query()
            ->where('empresa_id', $empresaId)->where('cuentacaja_id', $cuentacajaId)
            ->where(function ($q): void {
                $q->where(function ($q2): void {
                    $q2->whereNotNull('par_id')
                        ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('conciliacion_bancaria_par')
                            ->whereColumn('conciliacion_bancaria_par.id', 'conciliacion_bancaria_marca.par_id'));
                })->orWhere(function ($q2): void {
                    $q2->whereNotNull('grupo_id')
                        ->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('conciliacion_bancaria_grupo')
                            ->whereColumn('conciliacion_bancaria_grupo.id', 'conciliacion_bancaria_marca.grupo_id'));
                });
            });
        foreach ($huerfanasQ->get() as $marca) {
            $huerfanas++;
            if ($reparar) {
                $marca->delete();
                $reparadas++;
            }
        }

        $total = ConciliacionBancariaMarca::query()
            ->where('empresa_id', $empresaId)->where('cuentacaja_id', $cuentacajaId)->count();

        return [
            'pares' => $pares,
            'grupos' => ConciliacionBancariaGrupo::query()->where('empresa_id', $empresaId)->where('cuentacaja_id', $cuentacajaId)->count(),
            'marcas' => $total,
            'faltan' => $faltan,
            'huerfanas' => $huerfanas,
            'reparadas' => $reparadas,
        ];
    }
}
