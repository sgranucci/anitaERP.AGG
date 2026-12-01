<?php

namespace App\Support\Contable\ConciliacionBancaria;

use App\Models\Contable\ConciliacionBancariaGrupo;
use App\Models\Contable\ConciliacionBancariaGrupoLinea;
use App\Models\Contable\ConciliacionBancariaMarca;
use App\Models\Contable\ConciliacionBancariaPar;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marca de conciliado por movimiento: ÚNICA fuente del estado "conciliado".
 *
 * Un movimiento (lado C = ERP, lado B = banco) con marca está conciliado; sin marca está pendiente.
 * La marca guarda cuándo (fecha y hora), quién y de qué cruce nace (par_id / grupo_id; sin ninguno es una
 * marca suelta, p. ej. import de Anita). Pantallas, reportes y corrida automática leen el estado solo de
 * ConciliacionBancariaService::hashesConciliadosCuenta, que lee esta tabla.
 *
 * Las marcas de un cruce las escriben los observers de ConciliacionBancariaPar y
 * ConciliacionBancariaGrupoLinea: crear el cruce marca, desconciliar borra la marca.
 *
 * Un cheque tiene una sola identidad (CHEQ|TIP|número, ver {@see hashChequeStock}) además del hash del
 * movimiento del mayor: se marcan las dos, así la cartera y el stock de cheques lo ven conciliado.
 */
final class ConciliacionBancariaMarcaSupport
{
    public const LADO_ERP = ConciliacionBancariaMarca::LADO_ERP;

    public const LADO_BANCO = ConciliacionBancariaMarca::LADO_BANCO;

    public const ORIGEN_ANITA = 'anita';

    /** Tipos del reporte cuya identidad estable es CHEQ|TIP|número (cheques y cobranzas). */
    private const TIPS_IDENTIDAD_CHEQUE = ['CHP', 'COB', 'COA', 'COC'];

    private static ?bool $tabla = null;

    /** @var array{marcas: array{C: array<string, true>, B: array<string, true>}, pares: array<int, true>, grupos: array<int, true>}|null */
    private static ?array $simulacion = null;

    public static function existeTabla(): bool
    {
        return self::$tabla ??= Schema::hasTable('conciliacion_bancaria_marca');
    }

    /**
     * Hashes conciliados de la cuenta (todos los períodos), leídos de las marcas.
     *
     * @return array{C: array<string, true>, B: array<string, true>}
     */
    public static function hashes(int $empresaId, int $cuentacajaId): array
    {
        $out = [self::LADO_ERP => [], self::LADO_BANCO => []];
        if (self::existeTabla()) {
            DB::table('conciliacion_bancaria_marca')
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->select(['id', 'lado', 'hash', 'par_id', 'grupo_id'])
                ->orderBy('id')
                ->chunkById(5000, function ($chunk) use (&$out): void {
                    foreach ($chunk as $m) {
                        if (! isset($out[$m->lado])) {
                            continue;
                        }
                        if (($m->par_id !== null && self::parIgnorado((int) $m->par_id))
                            || ($m->grupo_id !== null && self::grupoIgnorado((int) $m->grupo_id))) {
                            continue;
                        }
                        $out[$m->lado][(string) $m->hash] = true;
                    }
                });
        }
        if (self::$simulacion !== null) {
            $out[self::LADO_ERP] += self::$simulacion['marcas'][self::LADO_ERP];
            $out[self::LADO_BANCO] += self::$simulacion['marcas'][self::LADO_BANCO];
        }

        return $out;
    }

    /**
     * Dry-run: calcula pantallas y reportes como si estas marcas existieran y esos cruces no, sin escribir nada.
     *
     * @param  array{C: array<string, true>, B: array<string, true>}  $marcas
     * @param  list<int>  $paresIgnorados
     * @param  list<int>  $gruposIgnorados
     */
    public static function simular(array $marcas, array $paresIgnorados = [], array $gruposIgnorados = []): void
    {
        self::$simulacion = [
            'marcas' => [
                self::LADO_ERP => $marcas[self::LADO_ERP] ?? [],
                self::LADO_BANCO => $marcas[self::LADO_BANCO] ?? [],
            ],
            'pares' => array_fill_keys($paresIgnorados, true),
            'grupos' => array_fill_keys($gruposIgnorados, true),
        ];
    }

    public static function dejarDeSimular(): void
    {
        self::$simulacion = null;
    }

    public static function parIgnorado(int $parId): bool
    {
        return self::$simulacion !== null && isset(self::$simulacion['pares'][$parId]);
    }

    public static function grupoIgnorado(int $grupoId): bool
    {
        return self::$simulacion !== null && isset(self::$simulacion['grupos'][$grupoId]);
    }

    /** Hash de un cheque o cobranza que viene del stock de cheques y no del mayor. */
    public static function hashChequeStock(string $tip, string $numero): string
    {
        return 'CHEQ|'.strtoupper(trim($tip)).'|'.(ltrim(trim($numero), '0') ?: '0');
    }

    /**
     * Identidad estable (CHEQ|TIP|número) de un movimiento del mayor que es un cheque o una cobranza.
     * Null si no lo es, o si es una anulación (la marca del cheque la pone el movimiento original).
     *
     * @param  array<string, mixed>  $contable
     */
    public static function hashIdentidadCheque(array $contable): ?string
    {
        if (preg_match('/\bANULA\b/i', (string) ($contable['descripcion'] ?? '')) === 1) {
            return null;
        }
        $i = ConciliacionBancariaSinConciliarReporteSupport::identidadContable($contable);
        $tip = strtoupper(trim($i['tip']));
        $numero = ltrim(trim($i['numero']), '0');
        if (! in_array($tip, self::TIPS_IDENTIDAD_CHEQUE, true) || $numero === '') {
            return null;
        }

        return self::hashChequeStock($tip, $numero);
    }

    /**
     * Marca los dos lados de un cruce 1:1. Devuelve cuántas marcas nuevas se escribieron.
     */
    public static function marcarDesdePar(ConciliacionBancariaPar $par): int
    {
        if (! self::existeTabla()) {
            return 0;
        }
        $cuando = self::cuando($par->conciliado_at ?? $par->created_at);
        $base = [
            'empresa_id' => (int) $par->empresa_id,
            'cuentacaja_id' => (int) $par->cuentacaja_id,
            'origen' => self::origen((string) $par->origen),
            'usuario_id' => $par->conciliado_por_usuario_id !== null ? (int) $par->conciliado_por_usuario_id : null,
            'par_id' => (int) $par->id,
            'grupo_id' => null,
            'importe' => $par->importe,
        ];
        $contable = is_array($par->contable_json) ? $par->contable_json : [];
        $banco = is_array($par->banco_json) ? $par->banco_json : [];

        $n = 0;
        $n += self::insertar($base, $cuando, self::LADO_ERP, (string) $par->hash_contable, $contable, $par->fecha_contable);
        $n += self::insertar($base, $cuando, self::LADO_BANCO, (string) $par->hash_banco, $banco, $par->fecha_banco);
        $n += self::insertarIdentidadCheque($base, $cuando, $contable, $par->fecha_contable);

        return $n;
    }

    /**
     * Marca una línea de grupo (contable o banco). Devuelve cuántas marcas nuevas se escribieron.
     */
    public static function marcarDesdeGrupoLinea(ConciliacionBancariaGrupoLinea $linea, ?ConciliacionBancariaGrupo $grupo = null): int
    {
        if (! self::existeTabla()) {
            return 0;
        }
        $grupo ??= ConciliacionBancariaGrupo::query()->find($linea->grupo_id);
        if ($grupo === null) {
            return 0;
        }
        $cuando = self::cuando($grupo->conciliado_at ?? $grupo->created_at);
        $base = [
            'empresa_id' => (int) $grupo->empresa_id,
            'cuentacaja_id' => (int) $linea->cuentacaja_id,
            'origen' => self::origen((string) ($grupo->modo ?? 'grupo')),
            'usuario_id' => $grupo->conciliado_por_usuario_id !== null ? (int) $grupo->conciliado_por_usuario_id : null,
            'par_id' => null,
            'grupo_id' => (int) $linea->grupo_id,
            'importe' => $linea->importe,
        ];
        $mov = is_array($linea->movimiento_json) ? $linea->movimiento_json : [];
        $lado = $linea->lado === ConciliacionBancariaGrupoLinea::LADO_BANCO ? self::LADO_BANCO : self::LADO_ERP;

        $n = self::insertar($base, $cuando, $lado, (string) $linea->hash, $mov, $linea->fecha);
        if ($lado === self::LADO_ERP) {
            $n += self::insertarIdentidadCheque($base, $cuando, $mov, $linea->fecha);
        }

        return $n;
    }

    /** Desconciliar un cruce 1:1: se van sus marcas. */
    public static function quitarDePar(int $parId): int
    {
        if (! self::existeTabla() || $parId <= 0) {
            return 0;
        }

        return self::borrar(ConciliacionBancariaMarca::query()->where('par_id', $parId));
    }

    /** Se va una línea de grupo: salen sus marcas (la propia y la identidad de cheque que pidió). */
    public static function quitarDeGrupoLinea(int $grupoId, string $hash, array $movimiento = []): int
    {
        if (! self::existeTabla() || $grupoId <= 0) {
            return 0;
        }
        $hashes = [$hash];
        $identidad = self::hashIdentidadCheque($movimiento);
        if ($identidad !== null) {
            $hashes[] = $identidad;
        }

        return self::borrar(ConciliacionBancariaMarca::query()->where('grupo_id', $grupoId)->whereIn('hash', $hashes));
    }

    /** Quita la marca de un movimiento (vuelve a figurar como pendiente). */
    public static function quitar(int $empresaId, int $cuentacajaId, string $lado, string $hash): int
    {
        if (! self::existeTabla() || $hash === '') {
            return 0;
        }

        return self::borrar(
            ConciliacionBancariaMarca::query()
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->where('lado', $lado)
                ->where('hash', $hash)
        );
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<ConciliacionBancariaMarca>  $query
     */
    private static function borrar($query): int
    {
        $n = 0;
        // Uno por uno: dispara la auditoría del modelo.
        foreach ($query->get() as $marca) {
            $marca->delete();
            $n++;
        }

        return $n;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $mov
     */
    private static function insertarIdentidadCheque(array $base, Carbon $cuando, array $mov, mixed $fechaMov): int
    {
        $hash = self::hashIdentidadCheque($mov);
        if ($hash === null) {
            return 0;
        }

        return self::insertar($base, $cuando, self::LADO_ERP, $hash, [
            'tipo_comp' => explode('|', $hash)[1] ?? 'CHP',
            'nro' => explode('|', $hash)[2] ?? '',
            'descripcion' => (string) ($mov['descripcion'] ?? ''),
        ], $fechaMov);
    }

    /**
     * Escribe una marca si el movimiento todavía no la tiene (clave única cuenta + lado + hash).
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $mov
     */
    private static function insertar(array $base, Carbon $cuando, string $lado, string $hash, array $mov, mixed $fechaMov): int
    {
        if ($hash === '') {
            return 0;
        }
        $banco = $lado === self::LADO_BANCO;
        $tipo = $banco
            ? (string) ($mov['code_description_ib'] ?? '')
            : (string) ($mov['tipo_comp'] ?? '');
        $numero = $banco
            ? (string) ($mov['voucher_number'] ?? '')
            : (string) ($mov['nro'] ?? '');
        $detalle = $banco
            ? (string) ($mov['code_description_bank'] ?? $mov['depositor_description'] ?? '')
            : (string) ($mov['descripcion'] ?? '');

        $ahora = now();
        $fila = [
            'empresa_id' => $base['empresa_id'],
            'cuentacaja_id' => $base['cuentacaja_id'],
            'lado' => $lado,
            'hash' => mb_substr($hash, 0, 100),
            'fecha_conciliacion' => $cuando->toDateString(),
            'conciliado_at' => $cuando->toDateTimeString(),
            'origen' => $base['origen'],
            'tipo' => mb_substr($tipo, 0, 20) ?: null,
            'numero' => mb_substr($numero, 0, 40) ?: null,
            'fecha_mov' => self::fechaOrNull($fechaMov),
            'importe' => $base['importe'] !== null ? (float) $base['importe'] : null,
            'detalle' => mb_substr($detalle, 0, 255) ?: null,
            'usuario_id' => $base['usuario_id'],
            'par_id' => $base['par_id'],
            'grupo_id' => $base['grupo_id'],
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ];

        return DB::table('conciliacion_bancaria_marca')->insertOrIgnore([$fila]);
    }

    private static function cuando(mixed $valor): Carbon
    {
        if ($valor instanceof \DateTimeInterface) {
            return Carbon::instance($valor);
        }
        if (is_string($valor) && $valor !== '') {
            try {
                return Carbon::parse($valor);
            } catch (\Throwable) {
            }
        }

        return now();
    }

    private static function fechaOrNull(mixed $valor): ?string
    {
        if ($valor instanceof \DateTimeInterface) {
            return Carbon::instance($valor)->toDateString();
        }
        if (is_string($valor) && $valor !== '') {
            try {
                return Carbon::parse($valor)->toDateString();
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private static function origen(string $origen): string
    {
        $origen = trim($origen);

        return mb_substr($origen !== '' ? $origen : 'manual', 0, 20);
    }
}
