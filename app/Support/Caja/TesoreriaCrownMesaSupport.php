<?php

namespace App\Support\Caja;

use App\Models\Admin\Permiso;
use App\Models\Caja\CajeroCrown;
use App\Models\Caja\TesoreriaCrownBanca;
use App\Models\Caja\TesoreriaCrownDeposito;
use App\Models\Caja\TesoreriaCrownJornada;
use App\Models\Caja\TesoreriaCrownMesa;
use App\Models\Caja\TesoreriaCrownMesaJuego;
use App\Models\Caja\TesoreriaCrownValor;
use App\Models\Seguridad\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class TesoreriaCrownMesaSupport
{
    /** @var array<string, string> */
    public const TIPOS = [
        'A' => 'Habilitación',
        'R' => 'Reposición',
        'C' => 'Crédito',
        'F' => 'Estado final',
        'D' => 'Drop',
        'P' => 'Propina',
    ];

    /** @var array<string, string> */
    public const AYUDA = [
        'A' => 'Fichas con las que arranca la mesa. Se precarga la banca tipo configurada; podés ajustarla. Suman al stock.',
        'R' => 'Fichas que se agregan durante el juego. Suman al stock.',
        'C' => 'Fichas que salen de la mesa. Restan del stock.',
        'F' => 'Conteo al cerrar (fichas). La propina se carga solo con monto (neutro, sin billetaje): va al Anexo II y al reporte de propinas por casino. Queda como apertura del día siguiente.',
        'D' => 'Drop de la mesa: billetes de 10.000 y 20.000 y/o vouchers. Nunca fichas. No mueve el stock de fichas.',
        'P' => 'Inhabilitado: la propina se carga en Estado final (solo monto, sin billetaje).',
    ];

    /** Únicas denominaciones ARS admitidas en el drop de mesa (billetaje). */
    public const DROP_DENOMINACIONES_ARS = [20000.0, 10000.0];

    /** Habilitación y reposición suman fichas a la mesa. El crédito las saca. El estado final y el drop son conteos. */
    public const EFECTO = [
        'A' => 1,
        'R' => 1,
        'C' => -1,
        'F' => 0,
        'D' => 0,
        'P' => 0,
    ];

    public static function tipo(string $codigo): string
    {
        return self::TIPOS[$codigo] ?? $codigo;
    }

    public static function ayuda(string $codigo): string
    {
        return self::AYUDA[$codigo] ?? '';
    }

    public static function estado(string $codigo): string
    {
        return match ($codigo) {
            TesoreriaCrownMesa::BORRADOR => 'Borrador',
            TesoreriaCrownMesa::CONFIRMADO => 'Confirmado',
            TesoreriaCrownMesa::ANULADO => 'Anulado',
            default => $codigo,
        };
    }

    public const PERMISO_VIGENCIA_BANCA = 'cambiar-vigencia-tesoreria-crown-banca';

    /**
     * El cambio de banca tipo / vigencia queda en un permiso propio.
     * Mientras ese permiso no exista en la base, sigue valiendo editar mesa.
     */
    public static function puedeCambiarVigenciaBanca(): bool
    {
        if (Schema::hasTable('permiso')
            && Permiso::query()->where('slug', self::PERMISO_VIGENCIA_BANCA)->exists()) {
            return can(self::PERMISO_VIGENCIA_BANCA, false);
        }

        return can('editar-tesoreria-crown-mesa', false);
    }

    public static function puedeConfirmar(Usuario $usuario): bool
    {
        $roles = $usuario->roles()->get(['rol.id', 'rol.nombre']);
        if ($roles->contains(fn ($rol) => (string) $rol->nombre === 'administrador')) {
            return true;
        }

        return Permiso::query()
            ->where('slug', 'editar-tesoreria-crown-mesa')
            ->whereHas('roles', fn ($q) => $q->whereIn('rol.id', $roles->pluck('id')))
            ->exists();
    }

    /**
     * Movimientos de mesa: se pueden cargar con la jornada abierta, o con la
     * jornada cerrada si la inmediata siguiente (+1 día calendario) de la
     * misma sala ya está abierta (máximo una jornada atrás).
     */
    public static function permiteCarga(?TesoreriaCrownJornada $jornada): bool
    {
        if ($jornada === null) {
            return false;
        }
        if ($jornada->estaAbierta()) {
            return true;
        }
        $fecha = $jornada->fecha?->format('Y-m-d');
        if ($fecha === null) {
            return false;
        }
        $siguiente = $jornada->fecha->copy()->addDay()->format('Y-m-d');

        return TesoreriaCrownJornada::query()
            ->where('sala_id', $jornada->sala_id)
            ->whereDate('fecha', $siguiente)
            ->where('estado', TesoreriaCrownJornada::ABIERTA)
            ->exists();
    }

    public static function mensajeSinCarga(): string
    {
        return 'La jornada no admite carga. Solo la abierta o, como máximo, una jornada atrás si la siguiente ya está abierta.';
    }

    /**
     * Destino preferido de «Nuevo movimiento»: prioriza el día anterior
     * cuando la jornada abierta es la siguiente (carga lag +1).
     */
    public static function jornadaPreferidaParaAlta(int $salaId): ?TesoreriaCrownJornada
    {
        $abierta = TesoreriaCrownJornada::query()
            ->where('sala_id', $salaId)
            ->where('estado', TesoreriaCrownJornada::ABIERTA)
            ->orderByDesc('fecha')
            ->first();
        if ($abierta === null) {
            return null;
        }
        $fechaPrev = $abierta->fecha->copy()->subDay()->format('Y-m-d');
        $anterior = TesoreriaCrownJornada::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fechaPrev)
            ->first();
        if ($anterior !== null && self::permiteCarga($anterior)) {
            return $anterior;
        }

        return $abierta;
    }

    /**
     * Jornadas donde se puede dar de alta un movimiento de mesa (abierta y, si aplica, la anterior).
     *
     * @return Collection<int, TesoreriaCrownJornada>
     */
    public static function jornadasCargablesParaAlta(int $salaId): Collection
    {
        $abierta = TesoreriaCrownJornada::query()
            ->where('sala_id', $salaId)
            ->where('estado', TesoreriaCrownJornada::ABIERTA)
            ->orderByDesc('fecha')
            ->first();
        if ($abierta === null) {
            return collect();
        }
        $lista = collect([$abierta]);
        $fechaPrev = $abierta->fecha->copy()->subDay()->format('Y-m-d');
        $anterior = TesoreriaCrownJornada::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fechaPrev)
            ->first();
        if ($anterior !== null && self::permiteCarga($anterior)) {
            $lista->push($anterior);
        }

        return $lista->sortByDesc(fn (TesoreriaCrownJornada $j) => $j->fecha->format('Y-m-d'))->values();
    }

    /**
     * Billetes ARS 10.000 / 20.000 para el drop de mesa.
     *
     * @return Collection<int, TesoreriaCrownValor>
     */
    public static function billetesDropPesos(int $salaId): Collection
    {
        $permitidas = array_map(
            static fn ($d) => round((float) $d, 2),
            self::DROP_DENOMINACIONES_ARS
        );

        return TesoreriaCrownValor::query()
            ->with('tipoValor')
            ->where('sala_id', $salaId)
            ->where('activo', true)
            ->whereHas('tipoValor', fn ($q) => $q->where('codigo', 'ARS'))
            ->orderByDesc('denominacion')
            ->get()
            ->filter(fn (TesoreriaCrownValor $valor) => in_array(round((float) $valor->denominacion, 2), $permitidas, true))
            ->values();
    }

    /**
     * Normaliza billetaje del drop: solo 10k/20k, cantidades enteras > 0.
     *
     * @param  array<int|string, mixed>  $cantidades
     * @return array{0: array<int, int>, 1: float} [lineas, total]
     */
    public static function normalizarDropBilletaje(int $salaId, array $cantidades): array
    {
        $idsOk = [];
        foreach (self::billetesDropPesos($salaId) as $valor) {
            $idsOk[(int) $valor->id] = (float) $valor->denominacion;
        }
        $lineas = [];
        $total = 0.0;
        foreach ($cantidades as $valorId => $cantidad) {
            $valorId = (int) $valorId;
            $cantidad = (int) $cantidad;
            if ($cantidad <= 0 || ! isset($idsOk[$valorId])) {
                continue;
            }
            $lineas[$valorId] = $cantidad;
            $total += $cantidad * $idsOk[$valorId];
        }

        return [$lineas, round($total, 2)];
    }

    /**
     * La banca que regía en esa fecha. Una vigencia posterior no pisa los días anteriores.
     */
    public static function bancaVigente(int $salaId, int $codigo, string $fechaYmd): ?TesoreriaCrownBanca
    {
        if ($codigo <= 0) {
            return null;
        }

        return TesoreriaCrownBanca::query()
            ->where('sala_id', $salaId)
            ->where('codigo', $codigo)
            ->whereDate('vigencia_desde', '<=', $fechaYmd)
            ->orderByDesc('vigencia_desde')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Piso del día: cada mesa con la banca de esa fecha y el estado de sus movimientos, sin recalcular el stock ficha por ficha.
     *
     * @return array{mesas: list<array{mesa: TesoreriaCrownDeposito, banca: ?TesoreriaCrownBanca, movimientos: Collection, estado: string, drop: bool, borradores: int}>, movimientos: Collection}
     */
    public static function tablero(TesoreriaCrownJornada $jornada): array
    {
        $fecha = $jornada->fecha->format('Y-m-d');
        $mesas = self::mesas((int) $jornada->sala_id);
        if ($mesas->isEmpty()) {
            return ['mesas' => [], 'movimientos' => collect()];
        }
        $juegos = TesoreriaCrownMesaJuego::query()
            ->whereIn('deposito_id', $mesas->pluck('id'))
            ->get()
            ->keyBy('deposito_id');
        $bancas = TesoreriaCrownBanca::query()
            ->where('sala_id', $jornada->sala_id)
            ->whereDate('vigencia_desde', '<=', $fecha)
            ->orderByDesc('vigencia_desde')
            ->orderByDesc('id')
            ->get()
            ->unique('codigo')
            ->keyBy(fn (TesoreriaCrownBanca $banca) => (int) $banca->codigo);
        $movimientos = TesoreriaCrownMesa::query()
            ->with(['deposito', 'cajero', 'reversa'])
            ->where('jornada_id', $jornada->id)
            ->where('estado', '<>', TesoreriaCrownMesa::ANULADO)
            ->orderBy('numero')
            ->get();
        $porMesa = $movimientos->groupBy('deposito_id');
        $filas = [];
        foreach ($mesas as $mesa) {
            $juego = $juegos->get($mesa->id);
            $codigoBanca = $juego ? (int) $juego->banca_codigo : 0;
            $movs = $porMesa->get($mesa->id, collect());
            $confirmados = $movs->where('estado', TesoreriaCrownMesa::CONFIRMADO);
            $vigentes = $confirmados->filter(fn (TesoreriaCrownMesa $movimiento) => $movimiento->puedeRevertir());
            $borradores = $movs->where('estado', TesoreriaCrownMesa::BORRADOR)->count();
            $tieneFinal = $vigentes->contains(fn ($movimiento) => $movimiento->tipo === 'F');
            $enJuego = $vigentes->contains(fn ($movimiento) => in_array($movimiento->tipo, ['A', 'R', 'C'], true));
            $tieneDrop = $vigentes->contains(fn ($movimiento) => $movimiento->tipo === 'D');
            $estado = 'vacia';
            if ($borradores > 0) {
                $estado = 'borrador';
            } elseif ($tieneFinal) {
                $estado = 'final';
            } elseif ($enJuego || $tieneDrop) {
                $estado = 'juego';
            }
            $filas[] = [
                'mesa' => $mesa,
                'banca' => $codigoBanca > 0 ? $bancas->get($codigoBanca) : null,
                'movimientos' => $movs,
                'estado' => $estado,
                'drop' => $tieneDrop,
                'borradores' => $borradores,
            ];
        }

        return [
            'mesas' => $filas,
            'movimientos' => $movimientos,
        ];
    }

    /**
     * @return Collection<int, TesoreriaCrownDeposito>
     */
    public static function mesas(int $salaId): Collection
    {
        return TesoreriaCrownDeposito::query()
            ->with('tipoDeposito')
            ->where('sala_id', $salaId)
            ->where('activo', true)
            ->whereHas('tipoDeposito', fn ($q) => $q->where('codigo', 'MESA'))
            ->orderBy('orden')
            ->orderBy('codigo')
            ->get();
    }

    public static function cajeroPorNumero(int $salaId, string $numero): CajeroCrown|string|null
    {
        $numero = trim($numero);
        if ($numero === '') {
            return null;
        }
        $numero = (int) preg_replace('/\D/', '', $numero);
        if ($numero <= 0) {
            return 'Ingresá el número de cajero.';
        }
        $base = CajeroCrown::query()->where('sala_id', $salaId)->where('activo', true);
        $candidato = (clone $base)->where('codigo', $numero)->first();
        if ($candidato === null) {
            $porLegajo = (clone $base)->where('legajo', $numero)->orderBy('codigo')->get();
            if ($porLegajo->count() > 1) {
                return 'Hay varios cajeros con ese legajo. Ingresá el código de cajero.';
            }
            $candidato = $porLegajo->first();
        }

        return $candidato ?? 'No hay un cajero activo con ese número.';
    }

    /**
     * @return array{
     *     banca: ?TesoreriaCrownBanca,
     *     apertura: array<int, float>,
     *     saldo: array<int, float>,
     *     estado_final: array<int, float>,
     *     drop: array<int, float>,
     *     drop_total: float,
     *     drop_efectivo: float,
     *     drop_voucher: float
     * }
     */
    public static function stock(int $depositoId, int $salaId, string $fechaYmd): array
    {
        $juego = TesoreriaCrownMesaJuego::query()->where('deposito_id', $depositoId)->first();
        $banca = $juego ? self::bancaVigente($salaId, (int) $juego->banca_codigo, $fechaYmd) : null;
        $apertura = self::cantidadesDelMovimiento(self::ultimoEstadoFinalAntes($depositoId, $fechaYmd));
        if ($apertura === [] && $banca !== null) {
            $apertura = self::cantidadesDeBanca((int) $banca->id);
        }
        $saldo = $apertura;
        foreach (self::movimientosDelDia($depositoId, $fechaYmd, ['A', 'R', 'C']) as $movimiento) {
            $efecto = self::EFECTO[$movimiento->tipo] ?? 0;
            foreach (self::cantidadesDelMovimiento($movimiento) as $valorId => $cantidad) {
                $saldo[$valorId] = ($saldo[$valorId] ?? 0.0) + ($cantidad * $efecto);
            }
        }
        $cierre = self::ultimoEstadoFinalDelDia($depositoId, $fechaYmd);
        $dropEfectivo = 0.0;
        $dropVoucher = 0.0;
        foreach (self::movimientosDelDia($depositoId, $fechaYmd, ['D']) as $drop) {
            if (! $drop->puedeRevertir()) {
                continue;
            }
            $dropEfectivo = round($dropEfectivo + self::efectivoDrop($drop), 2);
            $dropVoucher = round($dropVoucher + self::voucherDrop($drop), 2);
        }

        return [
            'banca' => $banca,
            'apertura' => $apertura,
            'saldo' => $saldo,
            'estado_final' => self::cantidadesDelMovimiento($cierre),
            'drop' => self::sumarTipo($depositoId, $fechaYmd, 'D'),
            'drop_total' => round($dropEfectivo + $dropVoucher, 2),
            'drop_efectivo' => $dropEfectivo,
            'drop_voucher' => $dropVoucher,
        ];
    }

    /**
     * @param  array<int, float>  $cantidades
     * @return list<array{valor: TesoreriaCrownValor, cantidad: float, monto: float}>
     */
    public static function filas(int $salaId, array $cantidades): array
    {
        if ($cantidades === []) {
            return [];
        }
        $valores = TesoreriaCrownValor::query()
            ->with('tipoValor')
            ->where('sala_id', $salaId)
            ->whereIn('id', array_keys($cantidades))
            ->get()
            ->keyBy('id');
        $filas = [];
        foreach ($cantidades as $valorId => $cantidad) {
            if (abs($cantidad) < 0.0001) {
                continue;
            }
            $valor = $valores->get((int) $valorId);
            if ($valor === null) {
                continue;
            }
            $filas[] = [
                'valor' => $valor,
                'cantidad' => $cantidad,
                'monto' => $cantidad * (float) $valor->denominacion,
            ];
        }

        return $filas;
    }

    /**
     * @return array<int, array{codigo: string, titulo: string, filas: mixed}>
     */
    public static function grupos(int $salaId, string $tipo): array
    {
        // Drop: solo billetes 10k/20k (sin fichas ni otras denominaciones).
        if ($tipo === 'D') {
            $filas = self::billetesDropPesos($salaId);
            if ($filas->isEmpty()) {
                return [];
            }

            return [[
                'codigo' => 'ARS',
                'titulo' => 'Efectivo (billetes 10.000 / 20.000)',
                'filas' => $filas,
            ]];
        }
        $grupos = TesoreriaCrownComprobanteSupport::gruposEdicion($salaId, TesoreriaCrownComprobanteSupport::RENDICION);
        if ($tipo === 'P') {
            return $grupos;
        }

        return array_values(array_filter(
            $grupos,
            fn (array $grupo) => in_array($grupo['codigo'], ['FVAL', 'FCOL'], true)
        ));
    }

    /**
     * Efectivo del drop: columna nueva, o billetaje ARS legado en líneas.
     */
    public static function efectivoDrop(TesoreriaCrownMesa $movimiento): float
    {
        if ($movimiento->tipo !== 'D') {
            return 0.0;
        }
        $columna = round((float) ($movimiento->efectivo ?? 0), 2);
        if ($columna > 0.0001) {
            return $columna;
        }
        $movimiento->loadMissing(['lineas.valor.tipoValor']);
        $total = 0.0;
        foreach ($movimiento->lineas as $linea) {
            $codigo = strtoupper((string) ($linea->valor->tipoValor->codigo ?? ''));
            if ($codigo !== 'ARS') {
                continue;
            }
            $total += (float) $linea->cantidad * (float) ($linea->valor->denominacion ?? 0);
        }

        return round($total, 2);
    }

    /**
     * Voucher del drop (columna o comentario legado «voucher N»).
     */
    public static function voucherDrop(TesoreriaCrownMesa $movimiento): float
    {
        if ($movimiento->tipo !== 'D') {
            return 0.0;
        }
        $voucher = round((float) ($movimiento->voucher ?? 0), 2);
        if ($voucher > 0.0001) {
            return $voucher;
        }
        $comentario = (string) ($movimiento->comentario ?? '');
        if (! preg_match('/voucher\s+([\d.]+(?:,\d+)?)/iu', $comentario, $m)) {
            return 0.0;
        }
        $texto = str_replace('.', '', $m[1]);
        $texto = str_replace(',', '.', $texto);

        return round((float) $texto, 2);
    }

    /** Drop total = efectivo + voucher (Anexo II / métrica de mesa). */
    public static function totalDrop(TesoreriaCrownMesa $movimiento): float
    {
        return round(self::efectivoDrop($movimiento) + self::voucherDrop($movimiento), 2);
    }

    /**
     * Billetaje ARS de propina en estado final (Anexo II = total; bóveda = detalle).
     *
     * @return array<int, array{codigo: string, titulo: string, filas: mixed}>
     */
    public static function gruposPropinaBilletaje(int $salaId): array
    {
        $grupos = TesoreriaCrownComprobanteSupport::gruposEdicion($salaId, TesoreriaCrownComprobanteSupport::RENDICION);

        return array_values(array_filter(
            $grupos,
            fn (array $grupo) => ($grupo['codigo'] ?? '') === 'ARS'
        ));
    }

    /**
     * @return array<int, float> valor_id => cantidad
     */
    public static function cantidadesDeBanca(int $bancaId): array
    {
        return DB::table('tesoreria_crown_banca_linea')
            ->where('banca_id', $bancaId)
            ->pluck('cantidad', 'valor_id')
            ->map(fn ($cantidad) => (float) $cantidad)
            ->all();
    }

    /**
     * Normaliza billetaje de propina: solo cantidades > 0 de valores ARS activos de la sala.
     *
     * @param  array<int|string, mixed>  $cantidades
     * @return array{0: array<int, int>, 1: float} [lineas, total]
     */
    public static function normalizarPropinaBilletaje(int $salaId, array $cantidades): array
    {
        $idsArs = [];
        foreach (self::gruposPropinaBilletaje($salaId) as $grupo) {
            foreach ($grupo['filas'] as $valor) {
                $idsArs[(int) $valor->id] = (float) $valor->denominacion;
            }
        }
        $lineas = [];
        $total = 0.0;
        foreach ($cantidades as $valorId => $cantidad) {
            $valorId = (int) $valorId;
            $cantidad = (int) $cantidad;
            if ($cantidad <= 0 || ! isset($idsArs[$valorId])) {
                continue;
            }
            $lineas[$valorId] = $cantidad;
            $total += $cantidad * $idsArs[$valorId];
        }

        return [$lineas, round($total, 2)];
    }

    private static function ultimoEstadoFinalAntes(int $depositoId, string $fechaYmd): ?TesoreriaCrownMesa
    {
        return TesoreriaCrownMesa::query()
            ->where('deposito_id', $depositoId)
            ->where('tipo', 'F')
            ->where('estado', TesoreriaCrownMesa::CONFIRMADO)
            ->whereNull('revierte_id')
            ->whereDoesntHave('reversa')
            ->whereHas('jornada', fn ($q) => $q->whereDate('fecha', '<', $fechaYmd))
            ->orderByDesc('numero')
            ->first();
    }

    private static function ultimoEstadoFinalDelDia(int $depositoId, string $fechaYmd): ?TesoreriaCrownMesa
    {
        return self::movimientosDelDia($depositoId, $fechaYmd, ['F'])
            ->filter(fn (TesoreriaCrownMesa $movimiento) => $movimiento->puedeRevertir())
            ->sortByDesc('numero')
            ->first();
    }

    /**
     * @param  list<string>  $tipos
     * @return Collection<int, TesoreriaCrownMesa>
     */
    private static function movimientosDelDia(int $depositoId, string $fechaYmd, array $tipos): Collection
    {
        return TesoreriaCrownMesa::query()
            ->with(['lineas', 'reversa'])
            ->where('deposito_id', $depositoId)
            ->where('estado', TesoreriaCrownMesa::CONFIRMADO)
            ->whereIn('tipo', $tipos)
            ->whereHas('jornada', fn ($q) => $q->whereDate('fecha', $fechaYmd))
            ->get();
    }

    /**
     * @return array<int, float>
     */
    private static function sumarTipo(int $depositoId, string $fechaYmd, string $tipo): array
    {
        $total = [];
        foreach (self::movimientosDelDia($depositoId, $fechaYmd, [$tipo]) as $movimiento) {
            foreach (self::cantidadesDelMovimiento($movimiento) as $valorId => $cantidad) {
                $total[$valorId] = ($total[$valorId] ?? 0.0) + $cantidad;
            }
        }

        return $total;
    }

    /**
     * @return array<int, float>
     */
    private static function cantidadesDelMovimiento(?TesoreriaCrownMesa $movimiento): array
    {
        if ($movimiento === null) {
            return [];
        }
        $movimiento->loadMissing('lineas');
        $cantidades = [];
        foreach ($movimiento->lineas as $linea) {
            $cantidades[(int) $linea->valor_id] = (float) $linea->cantidad;
        }

        return $cantidades;
    }

}
