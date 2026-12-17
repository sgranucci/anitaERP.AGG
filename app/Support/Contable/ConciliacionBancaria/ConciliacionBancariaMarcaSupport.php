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
 * marca suelta: import de Anita o conciliación de una sola pata). Pantallas, reportes y corrida automática
 * leen el estado solo de ConciliacionBancariaService::hashesConciliadosCuenta, que lee esta tabla.
 *
 * Las marcas de un cruce las escriben los observers de ConciliacionBancariaPar y
 * ConciliacionBancariaGrupoLinea: crear el cruce marca, desconciliar borra la marca.
 *
     * Un movimiento de stock (cheque, cobranza u OPP/OPA) tiene identidad CHEQ|TIP|número
     * (ver {@see hashChequeStock}) además del hash del mayor: se marcan las dos, así el stock
     * y la cartera lo ven conciliado y no lo reinyectan como pendiente.
     * Si hubo canje, también se marca el cheque_vigente (el número que quedó en cartera /
     * extracto), porque el mayor sigue diciendo "Ch:" del cheque viejo.
     */
final class ConciliacionBancariaMarcaSupport
{
    public const LADO_ERP = ConciliacionBancariaMarca::LADO_ERP;

    public const LADO_BANCO = ConciliacionBancariaMarca::LADO_BANCO;

    public const ORIGEN_ANITA = 'anita';

    /** Marca manual de un solo lado (sin contraparte en el otro). */
    public const ORIGEN_UNA_PATA = 'una_pata';

    /**
     * Tips con identidad estable CHEQ|TIP|número (stock/cartera y semillas Excel).
     * Incluye OPP/OPA: el stock las guarda así y, sin esta marca, el reporte las reinyecta
     * aunque el mayor ya esté conciliado con otro hash.
     */
    private const TIPS_IDENTIDAD_STOCK = ['CHP', 'COB', 'COA', 'COC', 'OPP', 'OPA'];

    private static ?bool $tabla = null;

    /**
     * Fecha de negocio (Y-m-d) para marcas creadas dentro de {@see conFechaConciliacion}.
     * Separa el corte del reporte (“al día”) de conciliado_at (momento del clic).
     */
    private static ?string $fechaConciliacionOverride = null;

    /** @var array{marcas: array{C: array<string, true>, B: array<string, true>}, pares: array<int, true>, grupos: array<int, true>, ignorar: array{C: array<string, true>, B: array<string, true>}}|null */
    private static ?array $simulacion = null;

    /**
     * Ejecuta el alta de cruces/marcas con una fecha de conciliación de negocio.
     * Si $fechaYmd es null o inválida, se usa el comportamiento histórico (fecha = conciliado_at / f. mov.).
     *
     * @template T
     * @param  callable(): T  $fn
     * @return T
     */
    public static function conFechaConciliacion(?string $fechaYmd, callable $fn): mixed
    {
        $prev = self::$fechaConciliacionOverride;
        $norm = self::normalizarFechaNegocio($fechaYmd);
        self::$fechaConciliacionOverride = $norm;
        try {
            return $fn();
        } finally {
            self::$fechaConciliacionOverride = $prev;
        }
    }

    /** Normaliza Y-m-d; futuras → hoy; inválida → null. */
    public static function normalizarFechaNegocio(?string $fechaYmd): ?string
    {
        if ($fechaYmd === null || trim($fechaYmd) === '') {
            return null;
        }
        try {
            $d = Carbon::parse(trim($fechaYmd))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
        $hoy = now()->startOfDay();
        if ($d->greaterThan($hoy)) {
            $d = $hoy;
        }

        return $d->toDateString();
    }

    public static function existeTabla(): bool
    {
        return self::$tabla ??= Schema::hasTable('conciliacion_bancaria_marca');
    }

    /**
     * Hashes conciliados de la cuenta (todos los períodos), leídos de las marcas.
     *
     * Con $hastaYmd (Y-m-d): solo cuentan las marcas con fecha_conciliacion ≤ esa fecha.
     * Lo conciliado después del corte (p. ej. en diciembre) sigue pendiente al mirar noviembre.
     *
     * @return array{C: array<string, true>, B: array<string, true>}
     */
    public static function hashes(int $empresaId, int $cuentacajaId, ?string $hastaYmd = null): array
    {
        $out = [self::LADO_ERP => [], self::LADO_BANCO => []];
        $hasta = self::normalizarHasta($hastaYmd);
        if (self::existeTabla()) {
            $q = self::marcasConFechaEfectiva($empresaId, $cuentacajaId)
                ->addSelect(['m.lado', 'm.hash', 'm.tipo', 'm.numero', 'm.par_id', 'm.grupo_id', 'm.detalle']);
            if ($hasta !== null) {
                $q->whereRaw(self::fechaEfectivaSql().' <= ?', [$hasta]);
            }
            $q->chunkById(5000, function ($chunk) use (&$out): void {
                    foreach ($chunk as $m) {
                        if (! isset($out[$m->lado])) {
                            continue;
                        }
                        if (($m->par_id !== null && self::parIgnorado((int) $m->par_id))
                            || ($m->grupo_id !== null && self::grupoIgnorado((int) $m->grupo_id))
                            || self::hashIgnorado((string) $m->lado, (string) $m->hash)) {
                            continue;
                        }
                        $out[$m->lado][(string) $m->hash] = true;
                        // Marca del mayor con tipo+número: también cubre la identidad del stock
                        // (CHEQ|TIP|n), aunque esa fila extra aún no se haya escrito.
                        if ($m->lado === self::LADO_ERP) {
                            foreach (self::identidadesStock($m) as $identidad) {
                                if (self::hashIgnorado(self::LADO_ERP, $identidad)) {
                                    continue;
                                }
                                $out[self::LADO_ERP][$identidad] = true;
                            }
                        }
                    }
                }, 'm.id', 'id');
        }
        if (self::$simulacion !== null) {
            foreach ([self::LADO_ERP, self::LADO_BANCO] as $lado) {
                foreach (self::$simulacion['marcas'][$lado] as $h => $_) {
                    if (! self::hashIgnorado($lado, (string) $h)) {
                        $out[$lado][(string) $h] = true;
                    }
                }
            }
        }

        return $out;
    }

    private static function normalizarHasta(?string $hastaYmd): ?string
    {
        $hastaYmd = trim((string) $hastaYmd);
        if ($hastaYmd === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $hastaYmd)) {
            return null;
        }

        return $hastaYmd;
    }

    /**
     * Fecha efectiva de la marca a efectos del corte: la fecha de la marca (cuándo se concilió).
     */
    private static function fechaEfectivaSql(): string
    {
        return 'DATE(m.fecha_conciliacion)';
    }

    private static function marcasConFechaEfectiva(int $empresaId, int $cuentacajaId): \Illuminate\Database\Query\Builder
    {
        return DB::table('conciliacion_bancaria_marca as m')
            ->where('m.empresa_id', $empresaId)
            ->where('m.cuentacaja_id', $cuentacajaId)
            ->select(['m.id', DB::raw(self::fechaEfectivaSql().' AS fecha_efectiva')]);
    }

    /**
     * Claves de stock (CHEQ|TIP|n) que cubre una marca del mayor: por tipo+número y por "Ch: N" del detalle.
     *
     * @return list<string>
     */
    private static function identidadesStock(object $m): array
    {
        $out = [];
        $identidad = self::hashIdentidadDesdeTipoNumero((string) ($m->tipo ?? ''), (string) ($m->numero ?? ''));
        if ($identidad !== null) {
            $out[] = $identidad;
        }
        if (preg_match('/\bCh:\s*(\d+)/i', (string) ($m->detalle ?? ''), $ch) === 1) {
            $out[] = self::hashChequeStock('CHP', $ch[1]);
        }

        return $out;
    }

    /**
     * Marcas del mayor con fecha_conciliacion posterior al corte, indexadas por hash (y por CHEQ|TIP|n).
     * Sirve para completar F.Conc en el reporte “al día” y para recuperar esos cheques de la cartera.
     *
     * @return array<string, string> hash => Y-m-d
     */
    public static function fechasPosterioresAlCorte(int $empresaId, int $cuentacajaId, string $hastaYmd): array
    {
        $hasta = self::normalizarHasta($hastaYmd);
        if ($hasta === null || ! self::existeTabla()) {
            return [];
        }
        $out = [];
        self::marcasConFechaEfectiva($empresaId, $cuentacajaId)
            ->where('m.lado', self::LADO_ERP)
            ->whereRaw(self::fechaEfectivaSql().' > ?', [$hasta])
            ->addSelect(['m.hash', 'm.tipo', 'm.numero', 'm.detalle'])
            ->chunkById(5000, function ($chunk) use (&$out): void {
                foreach ($chunk as $m) {
                    $fecha = substr((string) $m->fecha_efectiva, 0, 10);
                    if ($fecha === '') {
                        continue;
                    }
                    $out[(string) $m->hash] = $fecha;
                    foreach (self::identidadesStock($m) as $identidad) {
                        $out[$identidad] = $fecha;
                    }
                }
            }, 'm.id', 'id');

        return $out;
    }

    /**
     * Dry-run: calcula pantallas y reportes como si estas marcas existieran y esos cruces/hashes no, sin escribir nada.
     *
     * @param  array{C: array<string, true>, B: array<string, true>}  $marcas
     * @param  list<int>  $paresIgnorados
     * @param  list<int>  $gruposIgnorados
     * @param  array{C?: array<string, true>, B?: array<string, true>}  $hashesIgnorados
     */
    public static function simular(
        array $marcas,
        array $paresIgnorados = [],
        array $gruposIgnorados = [],
        array $hashesIgnorados = [],
    ): void {
        self::$simulacion = [
            'marcas' => [
                self::LADO_ERP => $marcas[self::LADO_ERP] ?? [],
                self::LADO_BANCO => $marcas[self::LADO_BANCO] ?? [],
            ],
            'pares' => array_fill_keys($paresIgnorados, true),
            'grupos' => array_fill_keys($gruposIgnorados, true),
            'ignorar' => [
                self::LADO_ERP => $hashesIgnorados[self::LADO_ERP] ?? [],
                self::LADO_BANCO => $hashesIgnorados[self::LADO_BANCO] ?? [],
            ],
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

    public static function hashIgnorado(string $lado, string $hash): bool
    {
        return self::$simulacion !== null && $hash !== '' && isset(self::$simulacion['ignorar'][$lado][$hash]);
    }

    /** Hash de un cheque o cobranza que viene del stock de cheques y no del mayor. */
    public static function hashChequeStock(string $tip, string $numero): string
    {
        return 'CHEQ|'.strtoupper(trim($tip)).'|'.(ltrim(trim($numero), '0') ?: '0');
    }

    /**
     * ¿El movimiento del mayor ya está cubierto por marcas?
     * Además del hash del mayor, cuenta la identidad CHEQ|TIP|N (p. ej. marca Anita de un CHP
     * cuyo asiento después cambió de forma y el sha256 ya no coincide).
     *
     * @param  array<string, mixed>  $contable
     * @param  array<string, true>  $hashesMarcados
     */
    public static function movimientoCubierto(array $contable, array $hashesMarcados): bool
    {
        $hash = (string) ($contable['hash'] ?? '');
        if ($hash !== '' && isset($hashesMarcados[$hash])) {
            return true;
        }
        foreach (self::hashesIdentidadCheque($contable) as $identidad) {
            if (isset($hashesMarcados[$identidad])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Identidad estable (CHEQ|TIP|número) de un movimiento del mayor que el stock también puede listar
     * (cheque, cobranza, OPP/OPA). Null si no aplica, o si es una anulación (la marca la pone el original).
     * Si hubo canje, preferí {@see hashesIdentidadCheque}: también incluye el cheque_vigente.
     *
     * @param  array<string, mixed>  $contable
     */
    public static function hashIdentidadCheque(array $contable): ?string
    {
        if (preg_match('/\bANULA\b/i', (string) ($contable['descripcion'] ?? '')) === 1) {
            return null;
        }
        $i = ConciliacionBancariaSinConciliarReporteSupport::identidadContable($contable);

        return self::hashIdentidadDesdeTipoNumero($i['tip'], $i['numero']);
    }

    /**
     * Identidades CHEQ a marcar/quitar junto con el hash del mayor.
     * Incluye la del comprobante (Ch: / tip+nro) y, post-canje, el cheque_vigente.
     *
     * @param  array<string, mixed>  $contable
     * @return list<string>
     */
    public static function hashesIdentidadCheque(array $contable): array
    {
        if (preg_match('/\bANULA\b/i', (string) ($contable['descripcion'] ?? '')) === 1) {
            return [];
        }

        $out = [];
        $principal = self::hashIdentidadCheque($contable);
        if ($principal !== null) {
            $out[$principal] = true;
        }

        // El stock pendiente post-canje es el cheque nuevo; el asiento puede traer "Ch:" del viejo
        // o "reemplazado por Ch N°" del vigente en el texto del canje.
        $vigenteRaw = preg_replace('/\D/', '', (string) ($contable['cheque_vigente'] ?? ''));
        $vigente = ltrim((string) $vigenteRaw, '0');
        if ($vigente === '') {
            $desdeTexto = ConciliacionBancariaReferenciaSupport::extraerChequeCanjeVigenteContable($contable);
            $vigente = $desdeTexto !== null ? ltrim($desdeTexto, '0') : '';
        }
        if ($vigente !== '') {
            $out[self::hashChequeStock('CHP', $vigente)] = true;
        }

        return array_keys($out);
    }

    /** Identidad de stock a partir de tipo y número ya normalizados (o crudos). */
    public static function hashIdentidadDesdeTipoNumero(string $tip, string $numero): ?string
    {
        $tip = strtoupper(trim($tip));
        $numero = ltrim(trim($numero), '0');
        if (! in_array($tip, self::TIPS_IDENTIDAD_STOCK, true) || $numero === '') {
            return null;
        }

        return self::hashChequeStock($tip, $numero);
    }

    /**
     * Marca un movimiento de un solo lado, sin par ni grupo (gasto sin Interbanking, etc.).
     * Idempotente: si ya hay marca para ese hash, la deja y sincroniza stock/cartera.
     *
     * @param  array<string, mixed>  $mov
     */
    public static function marcarSuelta(
        int $empresaId,
        int $cuentacajaId,
        string $lado,
        string $hash,
        array $mov,
        ?int $usuarioId,
        mixed $fechaMov = null,
        ?float $importe = null,
        string $origen = self::ORIGEN_UNA_PATA,
    ): ?ConciliacionBancariaMarca {
        if (! self::existeTabla() || $hash === '') {
            return null;
        }
        $lado = $lado === self::LADO_BANCO ? self::LADO_BANCO : self::LADO_ERP;
        [$fechaConc, $conciliadoAt] = self::resolverFechasMarca(self::cuando($fechaMov));
        $base = [
            'empresa_id' => $empresaId,
            'cuentacaja_id' => $cuentacajaId,
            'origen' => self::origen($origen !== '' ? $origen : self::ORIGEN_UNA_PATA),
            'usuario_id' => $usuarioId,
            'par_id' => null,
            'grupo_id' => null,
            'importe' => $importe,
        ];
        self::insertar($base, $fechaConc, $lado, $hash, $mov, $fechaMov, $conciliadoAt);
        if ($lado === self::LADO_ERP) {
            self::insertarIdentidadCheque($base, $fechaConc, $mov, $fechaMov, $conciliadoAt);
        }

        return ConciliacionBancariaMarca::query()
            ->where('empresa_id', $empresaId)
            ->where('cuentacaja_id', $cuentacajaId)
            ->where('lado', $lado)
            ->where('hash', mb_substr($hash, 0, 100))
            ->first();
    }

    /**
     * Marca los dos lados de un cruce 1:1. Devuelve cuántas marcas nuevas se escribieron.
     */
    public static function marcarDesdePar(ConciliacionBancariaPar $par): int
    {
        if (! self::existeTabla()) {
            return 0;
        }
        [$fechaConc, $conciliadoAt] = self::resolverFechasMarca(
            self::cuando($par->conciliado_at ?? $par->created_at)
        );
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
        $n += self::insertar($base, $fechaConc, self::LADO_ERP, (string) $par->hash_contable, $contable, $par->fecha_contable, $conciliadoAt);
        $n += self::insertar($base, $fechaConc, self::LADO_BANCO, (string) $par->hash_banco, $banco, $par->fecha_banco, $conciliadoAt);
        $n += self::insertarIdentidadCheque($base, $fechaConc, $contable, $par->fecha_contable, $conciliadoAt);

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
        [$fechaConc, $conciliadoAt] = self::resolverFechasMarca(
            self::cuando($grupo->conciliado_at ?? $grupo->created_at)
        );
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

        $n = self::insertar($base, $fechaConc, $lado, (string) $linea->hash, $mov, $linea->fecha, $conciliadoAt);
        if ($lado === self::LADO_ERP) {
            $n += self::insertarIdentidadCheque($base, $fechaConc, $mov, $linea->fecha, $conciliadoAt);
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

    /** Se va una línea de grupo: salen sus marcas (la propia y las identidades de cheque que pidió). */
    public static function quitarDeGrupoLinea(int $grupoId, string $hash, array $movimiento = []): int
    {
        if (! self::existeTabla() || $grupoId <= 0) {
            return 0;
        }
        $hashes = array_values(array_unique(array_merge([$hash], self::hashesIdentidadCheque($movimiento))));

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
            $snap = [
                'empresa_id' => (int) $marca->empresa_id,
                'cuentacaja_id' => (int) $marca->cuentacaja_id,
                'lado' => (string) $marca->lado,
                'hash' => (string) $marca->hash,
                'tipo' => (string) ($marca->tipo ?? ''),
                'numero' => (string) ($marca->numero ?? ''),
                'fecha_conciliacion' => $marca->fecha_conciliacion,
            ];
            $marca->delete();
            self::sincronizarStockYCartera($snap, false);
            $n++;
        }

        return $n;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $mov
     */
    private static function insertarIdentidadCheque(
        array $base,
        Carbon $fechaConciliacion,
        array $mov,
        mixed $fechaMov,
        ?Carbon $conciliadoAt = null,
    ): int {
        $n = 0;
        $descripcion = (string) ($mov['descripcion'] ?? '');
        foreach (self::hashesIdentidadCheque($mov) as $hash) {
            $n += self::insertar($base, $fechaConciliacion, self::LADO_ERP, $hash, [
                'tipo_comp' => explode('|', $hash)[1] ?? 'CHP',
                'nro' => explode('|', $hash)[2] ?? '',
                'descripcion' => $descripcion,
            ], $fechaMov, $conciliadoAt);
        }

        return $n;
    }

    /**
     * Escribe una marca si el movimiento todavía no la tiene (clave única cuenta + lado + hash).
     *
     * fecha_conciliacion = corte de negocio (“al día”); conciliado_at = cuándo se grabó el cruce.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $mov
     */
    private static function insertar(
        array $base,
        Carbon $fechaConciliacion,
        string $lado,
        string $hash,
        array $mov,
        mixed $fechaMov,
        ?Carbon $conciliadoAt = null,
    ): int {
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

        $conciliadoAt ??= $fechaConciliacion->copy();
        $ahora = now();
        $fila = [
            'empresa_id' => $base['empresa_id'],
            'cuentacaja_id' => $base['cuentacaja_id'],
            'lado' => $lado,
            'hash' => mb_substr($hash, 0, 100),
            'fecha_conciliacion' => $fechaConciliacion->toDateString(),
            'conciliado_at' => $conciliadoAt->toDateTimeString(),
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

        $inserted = DB::table('conciliacion_bancaria_marca')->insertOrIgnore([$fila]);
        // Siempre alinea stock/cartera: si la marca ya existía, igual puede estar desfasada.
        self::sincronizarStockYCartera($fila, true);

        return $inserted;
    }

    /**
     * La marca manda: el stock y la cartera tienen que reflejar conciliado/pendiente.
     * Así el reporte no puede reinyectar un cheque ya marcado.
     *
     * @param  array<string, mixed>  $marca
     */
    public static function sincronizarStockYCartera(array $marca, bool $conciliado): void
    {
        if ((string) ($marca['lado'] ?? '') !== self::LADO_ERP) {
            return;
        }
        $empresaId = (int) ($marca['empresa_id'] ?? 0);
        $cuentacajaId = (int) ($marca['cuentacaja_id'] ?? 0);
        if ($empresaId <= 0 || $cuentacajaId <= 0) {
            return;
        }

        $pares = [];
        $hash = (string) ($marca['hash'] ?? '');
        if (preg_match('/^CHEQ\|([A-Z0-9]+)\|(\d+)$/', $hash, $m) === 1) {
            $pares[] = [$m[1], $m[2]];
        }
        $desdeTipo = self::hashIdentidadDesdeTipoNumero(
            (string) ($marca['tipo'] ?? ''),
            (string) ($marca['numero'] ?? ''),
        );
        if ($desdeTipo !== null && preg_match('/^CHEQ\|([A-Z0-9]+)\|(\d+)$/', $desdeTipo, $m) === 1) {
            $pares[] = [$m[1], $m[2]];
        }
        // OPP/OPA con "Ch: N" en el detalle: la identidad estable es el cheque.
        if (preg_match('/\bCh:\s*(\d+)/i', (string) ($marca['detalle'] ?? ''), $m) === 1) {
            $pares[] = ['CHP', ltrim($m[1], '0') ?: '0'];
        }
        if ($pares === []) {
            return;
        }

        $fecha = null;
        if ($conciliado) {
            $raw = $marca['fecha_conciliacion'] ?? null;
            if ($raw instanceof \DateTimeInterface) {
                $fecha = Carbon::instance($raw)->toDateString();
            } elseif (is_string($raw) && $raw !== '') {
                $fecha = substr($raw, 0, 10);
            } else {
                $fecha = now()->toDateString();
            }
        }

        $vistos = [];
        foreach ($pares as [$tip, $numero]) {
            $clave = $tip.'|'.$numero;
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            if (! $conciliado) {
                // Si queda otra marca de esa identidad, no se reabre.
                if (isset(self::hashes($empresaId, $cuentacajaId)[self::LADO_ERP][self::hashChequeStock($tip, $numero)])) {
                    continue;
                }
            }
            self::aplicarStockYCartera($empresaId, $cuentacajaId, $tip, $numero, $conciliado, $fecha);
        }
    }

    private static function aplicarStockYCartera(
        int $empresaId,
        int $cuentacajaId,
        string $tip,
        string $numero,
        bool $conciliado,
        ?string $fechaConc,
    ): void {
        $numero = ltrim($numero, '0') ?: '0';
        $nums = array_values(array_unique(array_filter([$numero, str_pad($numero, 8, '0', STR_PAD_LEFT)])));

        if (Schema::hasTable('conciliacion_bancaria_cheque_pendiente')) {
            $q = DB::table('conciliacion_bancaria_cheque_pendiente')
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->where('tip', $tip)
                ->whereIn('numero_cheque', $nums);
            if ($conciliado) {
                $q->whereNull('fecha_conciliacion')->update(['fecha_conciliacion' => $fechaConc]);
            } else {
                $q->whereNotNull('fecha_conciliacion')->update(['fecha_conciliacion' => null]);
            }
        }

        if (Schema::hasTable('posicion_bancaria_cheque')) {
            $q = DB::table('posicion_bancaria_cheque')
                ->where('empresa_id', $empresaId)
                ->where('cuentacaja_id', $cuentacajaId)
                ->where('tip', $tip)
                ->whereIn('numero_cheque', $nums);
            if ($conciliado) {
                $q->where('activo', true)->update(['activo' => false, 'updated_at' => now()]);
            } else {
                // No reabrir CHP anulado/canjeado (estado A): el desconciliar de una marca
                // CHEQ no puede revivir un cheque que ya salió de cartera.
                $q->where('activo', false)
                    ->whereRaw("UPPER(TRIM(COALESCE(estado, ''))) <> 'A'")
                    ->update(['activo' => true, 'updated_at' => now()]);
            }
        }
    }

    /**
     * Alinea stock y cartera de una cuenta con las marcas CHEQ ya existentes (reparación).
     *
     * @return array{stock: int, cartera: int}
     */
    public static function realinearStockYCarteraCuenta(int $empresaId, int $cuentacajaId): array
    {
        $stock = 0;
        $cartera = 0;
        if (! self::existeTabla()) {
            return ['stock' => 0, 'cartera' => 0];
        }
        $fechas = [];
        self::marcasConFechaEfectiva($empresaId, $cuentacajaId)
            ->where('m.lado', self::LADO_ERP)
            ->where('m.hash', 'like', 'CHEQ|%')
            ->addSelect(['m.hash'])
            ->chunkById(5000, function ($chunk) use (&$fechas): void {
                foreach ($chunk as $r) {
                    $f = substr((string) $r->fecha_efectiva, 0, 10);
                    $fechas[(string) $r->hash] = min($fechas[(string) $r->hash] ?? $f, $f);
                }
            }, 'm.id', 'id');
        foreach ($fechas as $hash => $fecha) {
            if (preg_match('/^CHEQ\|([A-Z0-9]+)\|(\d+)$/', $hash, $m) !== 1) {
                continue;
            }
            $antesStock = 0;
            $antesCartera = 0;
            if (Schema::hasTable('conciliacion_bancaria_cheque_pendiente')) {
                $antesStock = (int) DB::table('conciliacion_bancaria_cheque_pendiente')
                    ->where('empresa_id', $empresaId)->where('cuentacaja_id', $cuentacajaId)
                    ->where('tip', $m[1])->where('numero_cheque', $m[2])->whereNull('fecha_conciliacion')->count();
            }
            if (Schema::hasTable('posicion_bancaria_cheque')) {
                $antesCartera = (int) DB::table('posicion_bancaria_cheque')
                    ->where('empresa_id', $empresaId)->where('cuentacaja_id', $cuentacajaId)
                    ->where('tip', $m[1])->where('numero_cheque', $m[2])->where('activo', true)->count();
            }
            self::aplicarStockYCartera($empresaId, $cuentacajaId, $m[1], $m[2], true, $fecha !== '' ? $fecha : now()->toDateString());
            $stock += $antesStock;
            $cartera += $antesCartera;
        }

        return ['stock' => $stock, 'cartera' => $cartera];
    }

    /**
     * Fecha de negocio (corte) + momento real del cruce.
     * Con override: F.Conc = fecha pedida, conciliado_at = ahora.
     * Sin override: ambas salen de $default (histórico: una pata = f. mov.; par/grupo = conciliado_at).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private static function resolverFechasMarca(Carbon $default): array
    {
        $conciliadoAt = $default->copy();
        if ($conciliadoAt->isFuture()) {
            $conciliadoAt = now();
        }

        $override = self::$fechaConciliacionOverride;
        if ($override === null || $override === '') {
            return [$conciliadoAt->copy()->startOfDay(), $conciliadoAt];
        }

        $fechaConc = self::cuando($override)->startOfDay();
        if ($fechaConc->isFuture()) {
            $fechaConc = now()->startOfDay();
        }

        return [$fechaConc, now()];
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
