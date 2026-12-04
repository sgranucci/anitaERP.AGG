<?php

namespace App\Support\Caja;

use App\Models\Caja\TesoreriaCrownJornada;
use App\Models\Caja\TesoreriaCrownMesa;
use App\Models\Caja\TesoreriaCrownMesaJuego;
use App\Models\Caja\TesoreriaCrownValor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Control FILL (reposición) + CREDIT (crédito) del día de mesas.
 *
 * Bloque A: suma de líneas de movimientos confirmados vigentes R y C.
 * Bloque B: delta banca vigente − estado final (F); positivo = FILL, negativo = CREDIT.
 */
final class TesoreriaCrownMesaFillCreditSupport
{
    /**
     * @return array{
     *     fecha: string,
     *     fecha_fmt: string,
     *     sala_id: int,
     *     sala_nombre: string,
     *     valores: list<array{id: int, serie: string, descripcion: string, denominacion: float, etiqueta: string}>,
     *     operativo: array{fill: array, credit: array},
     *     teorico: array{fill: array, credit: array},
     *     avisos: array{sin_estado_final: list<string>, sin_banca: list<string>, banca_sin_lineas: list<string>}
     * }
     */
    public static function generar(TesoreriaCrownJornada $jornada): array
    {
        $jornada->loadMissing('sala');
        $salaId = (int) $jornada->sala_id;
        $fechaYmd = $jornada->fecha->format('Y-m-d');
        $valores = self::catalogoFichas($salaId);
        $valorIds = array_column($valores, 'id');

        $mesas = TesoreriaCrownMesaSupport::mesas($salaId);
        $mesasPorId = $mesas->keyBy('id');

        $juegos = TesoreriaCrownMesaJuego::query()
            ->whereIn('deposito_id', $mesas->pluck('id'))
            ->get()
            ->keyBy('deposito_id');

        $bancasPorCodigo = [];
        $codigosBanca = $juegos->pluck('banca_codigo')->map(fn ($c) => (int) $c)->filter(fn ($c) => $c > 0)->unique()->values();
        foreach ($codigosBanca as $codigo) {
            $banca = TesoreriaCrownMesaSupport::bancaVigente($salaId, (int) $codigo, $fechaYmd);
            if ($banca !== null) {
                $bancasPorCodigo[(int) $codigo] = $banca;
            }
        }

        $bancaIds = collect($bancasPorCodigo)->pluck('id')->unique()->values()->all();
        $lineasBanca = $bancaIds === []
            ? collect()
            : DB::table('tesoreria_crown_banca_linea')
                ->whereIn('banca_id', $bancaIds)
                ->get()
                ->groupBy('banca_id');

        $movimientos = TesoreriaCrownMesa::query()
            ->with(['lineas', 'reversa', 'deposito'])
            ->where('jornada_id', $jornada->id)
            ->where('estado', TesoreriaCrownMesa::CONFIRMADO)
            ->whereIn('tipo', ['A', 'R', 'C', 'F'])
            ->orderBy('numero')
            ->get()
            ->filter(fn (TesoreriaCrownMesa $m) => $m->puedeRevertir());

        $fillOp = [];
        $creditOp = [];
        $estadoFinalPorMesa = [];
        $mesasConActividad = [];
        foreach ($movimientos as $mov) {
            $depositoId = (int) $mov->deposito_id;
            $mesasConActividad[$depositoId] = true;
            $cantidades = [];
            foreach ($mov->lineas as $linea) {
                $valorId = (int) $linea->valor_id;
                if ($valorIds !== [] && ! in_array($valorId, $valorIds, true)) {
                    continue;
                }
                $cantidades[$valorId] = ($cantidades[$valorId] ?? 0.0) + (float) $linea->cantidad;
            }
            if ($mov->tipo === 'R') {
                self::acumularMatriz($fillOp, $depositoId, $cantidades);
            } elseif ($mov->tipo === 'C') {
                self::acumularMatriz($creditOp, $depositoId, $cantidades);
            } elseif ($mov->tipo === 'F') {
                // Último F del día por número (orden asc → pisa).
                $estadoFinalPorMesa[$depositoId] = $cantidades;
            }
        }

        $fillTeo = [];
        $creditTeo = [];
        $avisos = [
            'sin_estado_final' => [],
            'sin_banca' => [],
            'banca_sin_lineas' => [],
        ];

        foreach ($mesas as $mesa) {
            $depositoId = (int) $mesa->id;
            $etiquetaMesa = self::etiquetaMesa((string) $mesa->codigo, (string) $mesa->nombre);
            $juego = $juegos->get($depositoId);
            $codigoBanca = $juego ? (int) $juego->banca_codigo : 0;
            $banca = $codigoBanca > 0 ? ($bancasPorCodigo[$codigoBanca] ?? null) : null;

            $tuvoActividad = isset($mesasConActividad[$depositoId]);

            if ($banca === null) {
                if ($tuvoActividad) {
                    $avisos['sin_banca'][] = $etiquetaMesa;
                }
                continue;
            }

            $lineas = $lineasBanca->get((int) $banca->id, collect());
            if ($lineas->isEmpty()) {
                if ($tuvoActividad) {
                    $avisos['banca_sin_lineas'][] = $etiquetaMesa.' (banca '.$banca->codigo.')';
                }
                continue;
            }

            if (! isset($estadoFinalPorMesa[$depositoId])) {
                if ($tuvoActividad) {
                    $avisos['sin_estado_final'][] = $etiquetaMesa;
                }
                continue;
            }

            $bancaCant = [];
            foreach ($lineas as $linea) {
                $valorId = (int) $linea->valor_id;
                if ($valorIds !== [] && ! in_array($valorId, $valorIds, true)) {
                    continue;
                }
                $bancaCant[$valorId] = (float) $linea->cantidad;
            }
            $finalCant = $estadoFinalPorMesa[$depositoId];
            $ids = array_unique(array_merge(array_keys($bancaCant), array_keys($finalCant)));
            $fillDelta = [];
            $creditDelta = [];
            foreach ($ids as $valorId) {
                $delta = ($bancaCant[$valorId] ?? 0.0) - ($finalCant[$valorId] ?? 0.0);
                if ($delta > 0.0001) {
                    $fillDelta[$valorId] = $delta;
                } elseif ($delta < -0.0001) {
                    $creditDelta[$valorId] = abs($delta);
                }
            }
            if ($fillDelta !== []) {
                self::acumularMatriz($fillTeo, $depositoId, $fillDelta);
            }
            if ($creditDelta !== []) {
                self::acumularMatriz($creditTeo, $depositoId, $creditDelta);
            }
        }

        return [
            'fecha' => $fechaYmd,
            'fecha_fmt' => $jornada->fecha->format('d/m/Y'),
            'sala_id' => $salaId,
            'sala_nombre' => trim(($jornada->sala->codigo ?? '').' — '.($jornada->sala->nombre ?? '')),
            'valores' => $valores,
            'operativo' => [
                'fill' => self::armarSeccion($fillOp, $valores, $mesasPorId),
                'credit' => self::armarSeccion($creditOp, $valores, $mesasPorId),
            ],
            'teorico' => [
                'fill' => self::armarSeccion($fillTeo, $valores, $mesasPorId),
                'credit' => self::armarSeccion($creditTeo, $valores, $mesasPorId),
            ],
            'avisos' => [
                'sin_estado_final' => array_values(array_unique($avisos['sin_estado_final'])),
                'sin_banca' => array_values(array_unique($avisos['sin_banca'])),
                'banca_sin_lineas' => array_values(array_unique($avisos['banca_sin_lineas'])),
            ],
        ];
    }

    /**
     * @return list<array{id: int, serie: string, descripcion: string, denominacion: float, etiqueta: string}>
     */
    public static function catalogoFichas(int $salaId): array
    {
        $valores = TesoreriaCrownValor::query()
            ->with('tipoValor')
            ->where('sala_id', $salaId)
            ->where('activo', true)
            ->whereHas('tipoValor', fn ($q) => $q->where('codigo', 'FVAL'))
            ->orderBy('orden')
            ->orderByDesc('denominacion')
            ->get();

        $filas = [];
        foreach ($valores as $valor) {
            $serie = trim((string) $valor->serie);
            $desc = trim((string) $valor->descripcion);
            $filas[] = [
                'id' => (int) $valor->id,
                'serie' => $serie,
                'descripcion' => $desc,
                'denominacion' => (float) $valor->denominacion,
                'etiqueta' => $serie !== '' ? $serie : ($desc !== '' ? $desc : (string) $valor->id),
            ];
        }

        return $filas;
    }

    /**
     * @param  array<int, array<int, float>>  $matriz  deposito_id => [valor_id => cantidad]
     * @param  array<int, float>  $cantidades
     */
    private static function acumularMatriz(array &$matriz, int $depositoId, array $cantidades): void
    {
        if (! isset($matriz[$depositoId])) {
            $matriz[$depositoId] = [];
        }
        foreach ($cantidades as $valorId => $cantidad) {
            if (abs($cantidad) < 0.0001) {
                continue;
            }
            $matriz[$depositoId][$valorId] = ($matriz[$depositoId][$valorId] ?? 0.0) + (float) $cantidad;
        }
    }

    /**
     * @param  array<int, array<int, float>>  $matriz  deposito_id => [valor_id => cantidad]
     * @param  list<array{id: int, serie: string, descripcion: string, denominacion: float, etiqueta: string}>  $valores
     * @param  Collection<int, mixed>  $mesasPorId
     * @return array{
     *     mesas: list<array{deposito_id: int, codigo: string, nombre: string, etiqueta: string}>,
     *     celdas: array<int, array<int, float>>,
     *     filas: list<array{valor_id: int, etiqueta: string, denominacion: float, por_mesa: array<int, float>, cantidad: float, importe: float}>,
     *     total_fichas: float,
     *     total_importe: float
     * }
     */
    private static function armarSeccion(array $matriz, array $valores, Collection $mesasPorId): array
    {
        $depositoIds = array_keys($matriz);
        sort($depositoIds);
        $mesas = [];
        foreach ($depositoIds as $depositoId) {
            $mesa = $mesasPorId->get($depositoId);
            if ($mesa === null) {
                continue;
            }
            $mesas[] = [
                'deposito_id' => $depositoId,
                'codigo' => (string) $mesa->codigo,
                'nombre' => (string) $mesa->nombre,
                'etiqueta' => self::etiquetaMesa((string) $mesa->codigo, (string) $mesa->nombre),
            ];
        }

        // Invertir a valor_id => deposito_id => cantidad
        $celdas = [];
        foreach ($matriz as $depositoId => $porValor) {
            foreach ($porValor as $valorId => $cantidad) {
                $celdas[$valorId][$depositoId] = round((float) $cantidad, 4);
            }
        }

        $filas = [];
        $totalFichas = 0.0;
        $totalImporte = 0.0;
        foreach ($valores as $valor) {
            $valorId = (int) $valor['id'];
            $porMesa = [];
            $cantidadFila = 0.0;
            foreach ($mesas as $col) {
                $depId = (int) $col['deposito_id'];
                $cant = (float) ($celdas[$valorId][$depId] ?? 0);
                if (abs($cant) >= 0.0001) {
                    $porMesa[$depId] = $cant;
                    $cantidadFila += $cant;
                }
            }
            if (abs($cantidadFila) < 0.0001 && $mesas === []) {
                continue;
            }
            // Mostrar fila si hay mesas en la sección (aunque cero en esta ficha) o si tiene cantidad.
            if ($mesas === [] && abs($cantidadFila) < 0.0001) {
                continue;
            }
            $importe = round($cantidadFila * (float) $valor['denominacion'], 2);
            $filas[] = [
                'valor_id' => $valorId,
                'etiqueta' => $valor['etiqueta'],
                'denominacion' => (float) $valor['denominacion'],
                'por_mesa' => $porMesa,
                'cantidad' => $cantidadFila,
                'importe' => $importe,
            ];
            $totalFichas += $cantidadFila;
            $totalImporte += $importe;
        }

        // Si no hay mesas, no dejar filas vacías.
        if ($mesas === []) {
            $filas = [];
            $totalFichas = 0.0;
            $totalImporte = 0.0;
        }

        return [
            'mesas' => $mesas,
            'celdas' => $celdas,
            'filas' => $filas,
            'total_fichas' => $totalFichas,
            'total_importe' => round($totalImporte, 2),
        ];
    }

    public static function etiquetaMesa(string $codigo, string $nombre): string
    {
        $codigo = trim($codigo);
        if ($codigo !== '') {
            return $codigo;
        }

        return trim($nombre) !== '' ? trim($nombre) : 'Mesa';
    }

    public static function subtitulo(array $informe): string
    {
        $partes = [];
        if (($informe['fecha_fmt'] ?? '') !== '') {
            $partes[] = 'Fecha '.$informe['fecha_fmt'];
        }
        if (($informe['sala_nombre'] ?? '') !== '') {
            $partes[] = 'Sala '.$informe['sala_nombre'];
        }

        return implode(' · ', $partes);
    }
}
