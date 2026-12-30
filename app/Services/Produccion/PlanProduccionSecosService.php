<?php

namespace App\Services\Produccion;

use App\Models\Produccion\PlanProduccionCatalogo;
use App\Models\Produccion\PlanProduccionNumero;
use App\Models\Produccion\PlanProduccionSecadero;
use App\Models\Produccion\PlanProduccionSemana;
use App\Support\Produccion\PlanProduccionVentaSupport;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Planilla de producción y venta diaria de secos, en unidades, de lunes a viernes.
 *
 * S/A = S/T del día anterior - venta. S/T = S/A + producción pedida.
 * La producción pedida es el mismo número de piezas del cálculo diario.
 */
class PlanProduccionSecosService
{
    public const BLOQUES = [
        'blancos' => 'Blancos',
        'colorados' => 'Colorados',
        'fuet' => 'Fuet',
        'milanes' => 'Milanes',
    ];

    private const STOCK_ANTERIOR = 'stock_ant';

    private const VENTA = 'venta_dia';

    private const PRODUCCION = 'piezas';

    public function __construct(private PlanProduccionService $plan) {}

    public function secaderosListos(): bool
    {
        return Schema::hasTable('produccion_plan_secadero');
    }

    /** @return list<string> fechas Y-m-d de lunes a viernes */
    public function fechas(PlanProduccionSemana $semana): array
    {
        return array_slice($this->plan->fechasOrganizacion($semana), 0, 5);
    }

    /**
     * @return array<string, list<array<string, mixed>>> bloque => filas de la planilla
     */
    public function filas(PlanProduccionSemana $semana): array
    {
        $fechas = $this->fechas($semana);
        $mapa = $this->plan->mapaNumeros($semana->id);
        $cierres = $this->cierresSemanaAnterior($semana);
        $grupos = array_fill_keys(array_keys(self::BLOQUES), []);

        foreach ($this->catalogo() as $item) {
            $claveInicial = $this->plan->claveCatalogo($item->id, null, self::STOCK_ANTERIOR);
            $guardado = $this->plan->valor($mapa, $claveInicial);
            $stock = $guardado ?? ($cierres[$item->id] ?? null);
            $fila = [
                'item' => $item,
                'clave_inicial' => $claveInicial,
                'inicial' => $stock,
                'inicial_heredado' => $guardado === null && $stock !== null,
                'dias' => [],
                'produccion_semana' => null,
                'venta_semana' => null,
            ];

            foreach ($fechas as $fecha) {
                $claveVenta = $this->plan->claveCatalogo($item->id, $fecha, self::VENTA);
                $claveProduccion = $this->plan->claveCatalogo($item->id, $fecha, self::PRODUCCION);
                $venta = $this->plan->valor($mapa, $claveVenta);
                $produccion = $this->plan->valor($mapa, $claveProduccion);
                $cargado = $stock !== null && ($venta !== null || $produccion !== null);
                $disponible = $stock === null ? null : $stock - (float) $venta;
                $stock = $disponible === null ? null : $disponible + (float) $produccion;

                if ($venta !== null) {
                    $fila['venta_semana'] = (float) $fila['venta_semana'] + $venta;
                }
                if ($produccion !== null) {
                    $fila['produccion_semana'] = (float) $fila['produccion_semana'] + $produccion;
                }
                $fila['dias'][$fecha] = [
                    'clave_venta' => $claveVenta,
                    'clave_produccion' => $claveProduccion,
                    'venta' => $venta,
                    'venta_sugerida' => isset($mapa[$claveVenta]) && $mapa[$claveVenta]->valor_sugerido !== null
                        ? (float) $mapa[$claveVenta]->valor_sugerido
                        : null,
                    'produccion' => $produccion,
                    'sa' => $cargado ? $disponible : null,
                    'st' => $cargado ? $stock : null,
                ];
            }
            $grupos[$item->bloque_calculo][] = $fila;
        }

        return array_filter($grupos);
    }

    /** @return array<string, array<string, string>> bloque => fecha => secaderos */
    public function secaderos(PlanProduccionSemana $semana): array
    {
        if (! $this->secaderosListos()) {
            return [];
        }
        $mapa = [];
        foreach (PlanProduccionSecadero::query()->where('semana_id', $semana->id)->get() as $fila) {
            $mapa[$fila->bloque][$fila->fecha->format('Y-m-d')] = (string) $fila->secaderos;
        }

        return $mapa;
    }

    /**
     * @param  array<string, mixed>  $valores  clave de número => valor
     * @param  array<string, array<string, mixed>>  $secaderos  bloque => fecha => texto
     */
    public function guardar(PlanProduccionSemana $semana, array $valores, array $secaderos): void
    {
        $this->assertBorrador($semana);
        $fechas = $this->fechasLaborables($semana);
        $cierres = $this->cierresSemanaAnterior($semana);

        DB::transaction(function () use ($semana, $valores, $secaderos, $fechas, $cierres) {
            $mapa = $this->plan->mapaNumeros($semana->id);
            foreach ($this->catalogo() as $item) {
                $this->guardarManual($semana, $mapa, $item->id, null, self::STOCK_ANTERIOR, $valores, $cierres[$item->id] ?? null);
                foreach ($fechas as $fecha) {
                    $this->guardarManual($semana, $mapa, $item->id, $fecha, self::VENTA, $valores);
                    $this->guardarManual($semana, $mapa, $item->id, $fecha, self::PRODUCCION, $valores);
                }
            }
            if ($this->secaderosListos()) {
                $this->guardarSecaderos($semana, $secaderos, $fechas);
            }
        });
    }

    /**
     * Trae la venta en unidades de cada día. No pisa lo corregido a mano salvo que se pida.
     *
     * @return string aviso de lectura, vacío si salió bien
     */
    public function actualizarVentas(PlanProduccionSemana $semana, bool $pisarCorregidos): string
    {
        $this->assertBorrador($semana);
        $hoy = Carbon::today()->toDateString();
        $laborables = array_values(array_filter($this->fechasLaborables($semana), fn (string $f) => $f <= $hoy));
        if ($laborables === []) {
            return 'La semana todavía no tiene días con venta.';
        }

        $catalogo = $this->catalogo()->filter(fn ($item) => trim((string) $item->sku) !== '');
        $leido = PlanProduccionVentaSupport::ventasUnidadesPorDia(
            $this->inicioVentas($semana),
            $laborables[count($laborables) - 1],
            $catalogo->pluck('sku')->map(fn ($sku) => (string) $sku)->all()
        );
        // Con un sistema sin leer, el total quedaría corto y parecería la venta real.
        if ($leido['aviso'] !== '') {
            return 'No se actualizó la venta. '.$leido['aviso'];
        }

        DB::transaction(function () use ($semana, $catalogo, $laborables, $leido, $pisarCorregidos) {
            $mapa = $this->plan->mapaNumeros($semana->id);
            foreach ($catalogo as $item) {
                $porDia = array_fill_keys($laborables, 0.0);
                foreach ($leido['por_sku'][(string) $item->sku] ?? [] as $fecha => $unidades) {
                    $destino = $this->diaDeVenta($fecha, $laborables);
                    if ($destino !== null) {
                        $porDia[$destino] += $unidades;
                    }
                }
                foreach ($porDia as $fecha => $unidades) {
                    $numero = $this->numero($semana, $mapa, $item->id, $fecha, self::VENTA);
                    $numero->valor_sugerido = round($unidades);
                    if ($pisarCorregidos || ! $numero->corregido_manual) {
                        $numero->valor = round($unidades);
                        $numero->corregido_manual = false;
                    }
                    $numero->save();
                }
            }
        });

        return '';
    }

    /** @return Collection<int, PlanProduccionCatalogo> */
    private function catalogo(): Collection
    {
        return PlanProduccionCatalogo::query()
            ->where('activo', true)
            ->where('bloque', 'secos')
            ->whereIn('bloque_calculo', array_keys(self::BLOQUES))
            ->orderBy('orden')
            ->get();
    }

    /** @return list<string> */
    private function fechasLaborables(PlanProduccionSemana $semana): array
    {
        $fechas = $this->fechas($semana);
        $feriados = $this->plan->feriadosDelSistema($fechas[0], $fechas[4]);

        return array_values(array_filter($fechas, fn (string $fecha) => ! isset($feriados[$fecha])));
    }

    /** Lo facturado un fin de semana o feriado se descuenta el primer día hábil siguiente. */
    private function diaDeVenta(string $fecha, array $laborables): ?string
    {
        foreach ($laborables as $laborable) {
            if ($laborable >= $fecha) {
                return $laborable;
            }
        }

        return null;
    }

    /** Día siguiente al último hábil de la semana anterior: desde ahí la venta no está descontada. */
    private function inicioVentas(PlanProduccionSemana $semana): string
    {
        $dia = $semana->fecha_desde->copy()->subDay();
        $feriados = $this->plan->feriadosDelSistema($dia->copy()->subDays(13)->toDateString(), $dia->toDateString());
        for ($i = 0; $i < 13 && ($dia->isWeekend() || isset($feriados[$dia->toDateString()])); $i++) {
            $dia->subDay();
        }

        return $dia->addDay()->toDateString();
    }

    /**
     * S/T con que cerró la semana anterior, encadenando semanas consecutivas hasta un stock cargado.
     * Suma también las piezas de sábado y domingo del cálculo diario, que esta hoja no muestra.
     *
     * @return array<int, float> catalogo_id => unidades
     */
    private function cierresSemanaAnterior(PlanProduccionSemana $semana): array
    {
        $semanas = PlanProduccionSemana::query()
            ->whereDate('fecha_desde', '<', $semana->fecha_desde->toDateString())
            ->orderByDesc('fecha_desde')
            ->get(['id', 'fecha_desde']);
        $cadena = [];
        $esperada = $semana->fecha_desde->copy()->subDays(7);
        foreach ($semanas as $anterior) {
            if ($anterior->fecha_desde->toDateString() !== $esperada->toDateString()) {
                break;
            }
            $cadena[] = $anterior->id;
            $esperada->subDays(7);
        }
        if ($cadena === []) {
            return [];
        }

        $sumas = [];
        $filas = PlanProduccionNumero::query()
            ->whereIn('semana_id', $cadena)
            ->whereIn('concepto', [self::STOCK_ANTERIOR, self::VENTA, self::PRODUCCION])
            ->whereNotNull('valor')
            ->groupBy('semana_id', 'catalogo_id', 'concepto')
            ->selectRaw('semana_id, catalogo_id, concepto, SUM(valor) AS total')
            ->toBase()
            ->get();
        foreach ($filas as $fila) {
            $sumas[(int) $fila->catalogo_id][(int) $fila->semana_id][$fila->concepto] = (float) $fila->total;
        }

        $cierres = [];
        foreach ($sumas as $catalogoId => $porSemana) {
            $movimiento = 0.0;
            foreach ($cadena as $semanaId) {
                $datos = $porSemana[$semanaId] ?? [];
                $movimiento += ($datos[self::PRODUCCION] ?? 0) - ($datos[self::VENTA] ?? 0);
                if (isset($datos[self::STOCK_ANTERIOR])) {
                    $cierres[$catalogoId] = round($datos[self::STOCK_ANTERIOR] + $movimiento, 3);
                    break;
                }
            }
        }

        return $cierres;
    }

    /**
     * @param  array<string, PlanProduccionNumero>  $mapa
     * @param  array<string, mixed>  $valores
     * @param  float|null  $heredado  valor que la pantalla muestra sin estar guardado
     */
    private function guardarManual(PlanProduccionSemana $semana, array $mapa, int $catalogoId, ?string $fecha, string $concepto, array $valores, ?float $heredado = null): void
    {
        $clave = $this->plan->claveCatalogo($catalogoId, $fecha, $concepto);
        if (! array_key_exists($clave, $valores)) {
            return;
        }
        $nuevo = $this->numeroONull($valores[$clave]);
        $actual = $this->plan->valor($mapa, $clave) ?? $heredado;
        if ($nuevo === $actual || ($nuevo !== null && $actual !== null && abs($nuevo - $actual) < 0.0005)) {
            return;
        }
        $numero = $this->numero($semana, $mapa, $catalogoId, $fecha, $concepto);
        $numero->valor = $nuevo;
        $numero->corregido_manual = true;
        $numero->save();
    }

    /** @param  array<string, PlanProduccionNumero>  $mapa */
    private function numero(PlanProduccionSemana $semana, array $mapa, int $catalogoId, ?string $fecha, string $concepto): PlanProduccionNumero
    {
        $clave = $this->plan->claveCatalogo($catalogoId, $fecha, $concepto);

        return $mapa[$clave] ?? new PlanProduccionNumero([
            'semana_id' => $semana->id,
            'clave' => $clave,
            'catalogo_id' => $catalogoId,
            'fecha' => $fecha,
            'concepto' => $concepto,
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $secaderos
     * @param  list<string>  $fechas
     */
    private function guardarSecaderos(PlanProduccionSemana $semana, array $secaderos, array $fechas): void
    {
        $existentes = PlanProduccionSecadero::query()
            ->where('semana_id', $semana->id)
            ->get()
            ->keyBy(fn ($fila) => $fila->bloque.'|'.$fila->fecha->format('Y-m-d'));

        foreach (array_keys(self::BLOQUES) as $bloque) {
            foreach ($fechas as $fecha) {
                if (! isset($secaderos[$bloque]) || ! array_key_exists($fecha, $secaderos[$bloque])) {
                    continue;
                }
                $texto = mb_substr(trim((string) $secaderos[$bloque][$fecha]), 0, 40);
                $fila = $existentes[$bloque.'|'.$fecha] ?? null;
                if ($texto === '') {
                    $fila?->delete();
                    continue;
                }
                $fila ??= new PlanProduccionSecadero([
                    'semana_id' => $semana->id,
                    'fecha' => $fecha,
                    'bloque' => $bloque,
                ]);
                $fila->secaderos = $texto;
                $fila->save();
            }
        }
    }

    private function assertBorrador(PlanProduccionSemana $semana): void
    {
        if (! $semana->esBorrador()) {
            throw new \RuntimeException('La semana está confirmada. Reabrila para modificar números.');
        }
    }

    private function numeroONull(mixed $valor): ?float
    {
        $texto = trim(str_replace(',', '.', (string) $valor));

        return is_numeric($texto) ? round((float) $texto, 3) : null;
    }
}
