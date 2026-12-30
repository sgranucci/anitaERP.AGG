<?php

namespace App\Services\Produccion;

use App\Models\Configuracion\Feriado;
use App\Models\Produccion\PlanProduccionCalculoDist;
use App\Models\Produccion\PlanProduccionCalculoNota;
use App\Models\Produccion\PlanProduccionCatalogo;
use App\Models\Produccion\PlanProduccionColumna;
use App\Models\Produccion\PlanProduccionNumero;
use App\Models\Produccion\PlanProduccionSemana;
use App\Support\Produccion\PlanProduccionGrupoSupport;
use App\Support\Produccion\PlanProduccionAnitaSupport;
use App\Support\Produccion\PlanProduccionVentaSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlanProduccionService
{
    /** Letras de la planilla de papel: martes y miércoles van los dos como M. */
    public const DIAS = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];

    public const DIAS_NOMBRE = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    public const DIAS_CORTO = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

    public function tablasListas(): bool
    {
        return Schema::hasTable('produccion_plan_semana')
            && Schema::hasTable('produccion_plan_numero')
            && Schema::hasTable('produccion_plan_catalogo');
    }

    public function lunesDe(string $fecha): Carbon
    {
        $dia = Carbon::parse($fecha)->startOfDay();
        if ((int) $dia->dayOfWeekIso !== 1) {
            $dia = $dia->startOfWeek(Carbon::MONDAY);
        }

        return $dia;
    }

    /** @return list<string> fechas Y-m-d de lunes a sábado */
    public function fechasSemana(PlanProduccionSemana $semana): array
    {
        return array_slice($this->fechasOrganizacion($semana), 0, 6);
    }

    public function etiquetaDia(string $fecha, int $indice): string
    {
        $nombre = self::DIAS_NOMBRE[$indice] ?? '';

        return trim($nombre.' '.Carbon::parse($fecha)->format('d/m'));
    }

    /**
     * Feriados del sistema (Configuración → Feriados), no una marca de la semana.
     *
     * @return array<string, string> fecha Y-m-d => nombre
     */
    public function feriadosDelSistema(string $desde, string $hasta): array
    {
        if (! Schema::hasTable('feriado')) {
            return [];
        }
        $mapa = [];
        foreach (Feriado::query()->whereDate('fecha', '>=', $desde)->whereDate('fecha', '<=', $hasta)->orderBy('fecha')->get(['fecha', 'nombre']) as $fila) {
            $fecha = Carbon::parse($fila->fecha)->format('Y-m-d');
            $mapa[$fecha] = trim((string) $fila->nombre);
        }

        return $mapa;
    }

    /** @return list<string> fechas Y-m-d de lunes a domingo, como la hoja de organización */
    public function fechasOrganizacion(PlanProduccionSemana $semana): array
    {
        $fechas = [];
        $dia = $semana->fecha_desde->copy();
        for ($i = 0; $i < 7; $i++) {
            $fechas[] = $dia->toDateString();
            $dia->addDay();
        }

        return $fechas;
    }

    public function crearSemana(string $fecha, ?int $usuarioId): PlanProduccionSemana
    {
        $lunes = $this->lunesDe($fecha);
        $existente = PlanProduccionSemana::query()->whereDate('fecha_desde', $lunes->toDateString())->first();
        if ($existente) {
            return $existente;
        }

        $semana = PlanProduccionSemana::query()->create([
            'fecha_desde' => $lunes->toDateString(),
            'fecha_hasta' => $lunes->copy()->addDays(5)->toDateString(),
            'estado' => 'borrador',
            'responsable_usuario_id' => $usuarioId,
        ]);
        $this->asegurarNumeros($semana);
        $this->actualizarVentaYStock($semana, false);

        return $semana->fresh();
    }

    public function asegurarNumeros(PlanProduccionSemana $semana): void
    {
        $fechas = $this->fechasSemana($semana);
        $fechasOrganizacion = $this->fechasOrganizacion($semana);
        $catalogo = PlanProduccionCatalogo::query()->where('activo', true)->orderBy('orden')->get();
        $columnas = PlanProduccionColumna::query()->where('activo', true)->get();
        $existentes = PlanProduccionNumero::query()->where('semana_id', $semana->id)->pluck('id', 'clave')->all();

        // En una sola transacción: son más de mil filas y grabarlas de a una demora medio minuto.
        DB::transaction(function () use ($semana, $fechas, $fechasOrganizacion, $catalogo, $columnas, $existentes) {
            foreach ($catalogo as $item) {
                foreach (['venta', 'stock', 'unidades', 'carros', 'carros_adelantados'] as $concepto) {
                    $this->numero($existentes, $semana->id, $this->claveCatalogo($item->id, null, $concepto), $item->id, null, null, $concepto);
                }
                foreach ($fechasOrganizacion as $fecha) {
                    $conceptos = $item->abre_calculo ? ['carros_dia', 'piezas', 'picadas'] : ['carros_dia'];
                    foreach ($conceptos as $concepto) {
                        $this->numero($existentes, $semana->id, $this->claveCatalogo($item->id, $fecha, $concepto), $item->id, null, $fecha, $concepto);
                    }
                }
            }
            foreach ($columnas as $col) {
                $this->numero($existentes, $semana->id, $this->claveColumna($col->codigo, null, 'carros'), null, $col->codigo, null, 'carros');
                foreach ($fechas as $fecha) {
                    $this->numero($existentes, $semana->id, $this->claveColumna($col->codigo, $fecha, 'carros_dia'), null, $col->codigo, $fecha, 'carros_dia');
                }
            }
        });
    }

    public function actualizarVentaYStock(PlanProduccionSemana $semana, bool $pisarCorregidos): void
    {
        $lunes = $semana->fecha_desde->copy();
        $desde = $lunes->copy()->subDays(7)->toDateString();
        $hasta = $lunes->copy()->subDay()->toDateString();
        $skus = PlanProduccionCatalogo::query()
            ->where('activo', true)
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->pluck('sku')
            ->map(fn ($sku) => (string) $sku)
            ->all();

        $ventas = PlanProduccionVentaSupport::ventasKgPorSku($desde, $hasta, $skus);
        // Pasado el corte no se lee stock: queda el cargado a mano, sin pisarlo.
        $stock = $hasta <= PlanProduccionVentaSupport::fechaCorte() ? PlanProduccionAnitaSupport::stockPorSku($skus) : null;
        $catalogo = PlanProduccionCatalogo::query()->where('activo', true)->whereNotNull('sku')->get()->keyBy('sku');

        foreach ($catalogo as $sku => $item) {
            $kgVenta = $ventas['por_sku'][$sku] ?? null;
            $this->aplicarSugerido($semana->id, $this->claveCatalogo($item->id, null, 'venta'), $kgVenta, $pisarCorregidos);
            if ($stock !== null) {
                $this->aplicarSugerido($semana->id, $this->claveCatalogo($item->id, null, 'stock'), $stock['por_sku'][$sku] ?? null, $pisarCorregidos, $stock['lecturas'][$sku] ?? null);
            }
        }

        $aviso = trim($ventas['aviso'].' '.($stock['aviso'] ?? ''));
        $semana->aviso_anita = $aviso !== '' ? mb_substr($aviso, 0, 500) : null;
        $semana->anita_actualizado_at = now();
        $semana->save();
    }

    /**
     * @param  array<string, mixed>  $valores  clave => valor
     */
    public function guardarOrganizacion(PlanProduccionSemana $semana, array $valores, ?string $observacion): void
    {
        $this->assertBorrador($semana);
        DB::transaction(function () use ($semana, $valores, $observacion) {
            foreach ($valores as $clave => $valor) {
                $this->guardarValor($semana->id, (string) $clave, $valor);
            }
            $this->igualarGrupos($semana, $valores);
            $this->sincronizarCarrosDesdeArticulos($semana);
            $semana->observacion = $observacion;
            $semana->save();
        });
    }

    /**
     * @param  array<string, mixed>  $valores
     */
    public function guardarPropuesta(PlanProduccionSemana $semana, array $valores): void
    {
        $this->assertBorrador($semana);
        DB::transaction(function () use ($semana, $valores) {
            foreach ($valores as $clave => $valor) {
                $this->guardarValor($semana->id, (string) $clave, $valor);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $piezas  catalogo_id => piezas
     * @param  array<string, mixed>  $picadas
     * @param  list<array<string, mixed>>  $distribucion
     * @param  array<string, array<string, mixed>>  $notas
     */
    public function guardarCalculo(PlanProduccionSemana $semana, string $fecha, array $piezas, array $picadas, array $distribucion, array $notas): void
    {
        $this->assertBorrador($semana);
        $fechas = $this->fechasOrganizacion($semana);
        if (isset($this->feriadosDelSistema($fechas[0], $fechas[count($fechas) - 1])[$fecha])) {
            throw new \RuntimeException('El '.Carbon::parse($fecha)->format('d/m/Y').' es feriado. No se carga cálculo ese día.');
        }
        DB::transaction(function () use ($semana, $fecha, $piezas, $picadas, $distribucion, $notas) {
            foreach ($piezas as $catalogoId => $valor) {
                $catalogoId = (int) $catalogoId;
                $this->guardarValor($semana->id, $this->claveCatalogo($catalogoId, $fecha, 'piezas'), $valor);
            }
            foreach ($picadas as $catalogoId => $valor) {
                $this->guardarValor($semana->id, $this->claveCatalogo((int) $catalogoId, $fecha, 'picadas'), $valor);
            }

            PlanProduccionCalculoDist::query()
                ->where('semana_id', $semana->id)
                ->whereDate('fecha', $fecha)
                ->get()
                ->each(fn (PlanProduccionCalculoDist $fila) => $fila->delete());

            foreach ($distribucion as $fila) {
                $catalogoId = (int) ($fila['catalogo_id'] ?? 0);
                if ($catalogoId <= 0) {
                    continue;
                }
                $piezasFila = $this->numeroONull($fila['piezas'] ?? null);
                $picadasFila = $this->numeroONull($fila['picadas'] ?? null);
                $fechaPieza = trim((string) ($fila['fecha_pieza'] ?? ''));
                $piezaNro = trim((string) ($fila['pieza_nro'] ?? ''));
                if ($piezasFila === null && $picadasFila === null && $fechaPieza === '' && $piezaNro === '') {
                    continue;
                }
                PlanProduccionCalculoDist::query()->create([
                    'semana_id' => $semana->id,
                    'fecha' => $fecha,
                    'catalogo_id' => $catalogoId,
                    'fecha_pieza' => $fechaPieza !== '' ? $fechaPieza : null,
                    'pieza_nro' => $piezaNro !== '' ? $piezaNro : null,
                    'piezas' => $piezasFila,
                    'picadas' => $picadasFila,
                ]);
            }

            foreach ($notas as $linea => $datos) {
                $nota = PlanProduccionCalculoNota::query()->firstOrNew([
                    'semana_id' => $semana->id,
                    'fecha' => $fecha,
                    'linea' => (string) $linea,
                ]);
                $nota->stock = $this->numeroONull($datos['stock'] ?? null);
                $nota->consumo = $this->numeroONull($datos['consumo'] ?? null);
                $nota->produccion = $this->numeroONull($datos['produccion'] ?? null);
                $nota->nota = trim((string) ($datos['nota'] ?? '')) ?: null;
                $nota->save();
            }
        });
    }

    public function confirmar(PlanProduccionSemana $semana): void
    {
        $this->assertBorrador($semana);
        $semana->estado = 'confirmada';
        $semana->save();
    }

    public function reabrir(PlanProduccionSemana $semana): void
    {
        $semana->estado = 'borrador';
        $semana->save();
    }

    /** @return array<string, PlanProduccionNumero> */
    public function mapaNumeros(int $semanaId): array
    {
        $mapa = [];
        foreach (PlanProduccionNumero::query()->where('semana_id', $semanaId)->get() as $numero) {
            $mapa[$numero->clave] = $numero;
        }

        return $mapa;
    }

    public function claveCatalogo(int $catalogoId, ?string $fecha, string $concepto): string
    {
        return 'a:'.$catalogoId.':'.($fecha ?: '-').':'.$concepto;
    }

    public function claveColumna(string $columna, ?string $fecha, string $concepto): string
    {
        return 'c:'.$columna.':'.($fecha ?: '-').':'.$concepto;
    }

    public function valor(?array $mapa, string $clave): ?float
    {
        $numero = $mapa[$clave] ?? null;
        if (! $numero || $numero->valor === null) {
            return null;
        }

        return (float) $numero->valor;
    }

    private function sincronizarCarrosDesdeArticulos(PlanProduccionSemana $semana): void
    {
        $mapa = $this->mapaNumeros($semana->id);
        $catalogo = PlanProduccionCatalogo::query()->where('activo', true)->orderBy('orden')->get();
        $fechas = $this->fechasOrganizacion($semana);
        $porColumna = [];
        $gruposContados = [];
        foreach ($catalogo as $item) {
            $grupo = PlanProduccionGrupoSupport::grupoCarrosDe(
                PlanProduccionGrupoSupport::claveDeFila($item->sku, $item->nombre)
            );
            if ($grupo !== null) {
                if (! isset($gruposContados[$grupo])) {
                    $gruposContados[$grupo] = true;
                    $codigoGrupo = PlanProduccionGrupoSupport::columnaDeGrupoCarros($grupo);
                    if ($codigoGrupo) {
                        $porColumna[$codigoGrupo]['semana'] = ($porColumna[$codigoGrupo]['semana'] ?? 0)
                            + (float) ($this->valorGrupo($mapa, $catalogo, $grupo, 'carros') ?? 0);
                    }
                }
            } elseif ($item->columna_codigo && ! PlanProduccionGrupoSupport::carrosSemanaSoloPlanilla($item->sku)) {
                $codigo = (string) $item->columna_codigo;
                $porColumna[$codigo]['semana'] = ($porColumna[$codigo]['semana'] ?? 0)
                    + (float) ($this->valor($mapa, $this->claveCatalogo($item->id, null, 'carros')) ?? 0);
            }
            if (! $item->columna_codigo) {
                continue;
            }
            $codigoDia = (string) $item->columna_codigo;
            foreach ($fechas as $fecha) {
                $porColumna[$codigoDia][$fecha] = ($porColumna[$codigoDia][$fecha] ?? 0)
                    + (float) ($this->valor($mapa, $this->claveCatalogo($item->id, $fecha, 'carros_dia')) ?? 0);
            }
        }
        foreach ($porColumna as $codigo => $totales) {
            $claveSemana = $this->claveColumna($codigo, null, 'carros');
            $actual = $mapa[$claveSemana] ?? null;
            if ($actual && ! $actual->corregido_manual) {
                $actual->valor = $totales['semana'];
                $actual->save();
            }
            foreach ($fechas as $fecha) {
                $claveDia = $this->claveColumna($codigo, $fecha, 'carros_dia');
                $dia = $mapa[$claveDia] ?? null;
                if ($dia && ! $dia->corregido_manual && ($totales[$fecha] ?? 0) != 0.0) {
                    $dia->valor = $totales[$fecha];
                    $dia->save();
                }
            }
        }
    }

    /** @param  array<string, mixed>  $valores */
    private function igualarGrupos(PlanProduccionSemana $semana, array $valores): void
    {
        $catalogo = PlanProduccionCatalogo::query()->where('activo', true)->orderBy('orden')->get();
        foreach (['carros' => 'grupoCarrosDe', 'carros_adelantados' => 'grupoAdelantadosDe', 'unidades' => 'grupoUnidadesDe'] as $concepto => $metodo) {
            $hechos = [];
            foreach ($catalogo as $item) {
                $grupo = PlanProduccionGrupoSupport::{$metodo}(
                    PlanProduccionGrupoSupport::claveDeFila($item->sku, $item->nombre)
                );
                if ($grupo === null || isset($hechos[$grupo])) {
                    continue;
                }
                $hechos[$grupo] = true;
                $miembros = $catalogo->filter(function ($otro) use ($metodo, $grupo) {
                    return PlanProduccionGrupoSupport::{$metodo}(
                        PlanProduccionGrupoSupport::claveDeFila($otro->sku, $otro->nombre)
                    ) === $grupo;
                })->values();
                $primero = $miembros->first();
                if (! $primero) {
                    continue;
                }
                $clave = $this->claveCatalogo($primero->id, null, $concepto);
                if (! array_key_exists($clave, $valores)) {
                    continue;
                }
                foreach ($miembros as $miembro) {
                    $this->guardarValor($semana->id, $this->claveCatalogo($miembro->id, null, $concepto), $valores[$clave]);
                }
            }
        }
    }

    /** @param  \Illuminate\Support\Collection<int, PlanProduccionCatalogo>  $catalogo */
    public function valorGrupo(?array $mapa, $catalogo, string $grupo, string $concepto): ?float
    {
        $metodo = match ($concepto) {
            'carros_adelantados' => 'grupoAdelantadosDe',
            'unidades' => 'grupoUnidadesDe',
            default => 'grupoCarrosDe',
        };
        foreach ($catalogo as $item) {
            if (PlanProduccionGrupoSupport::{$metodo}(
                PlanProduccionGrupoSupport::claveDeFila($item->sku, $item->nombre)
            ) !== $grupo) {
                continue;
            }
            $valor = $this->valor($mapa, $this->claveCatalogo($item->id, null, $concepto));
            if ($valor !== null) {
                return $valor;
            }
        }

        return null;
    }

    private function guardarValor(int $semanaId, string $clave, mixed $valor): void
    {
        $numero = PlanProduccionNumero::query()->where('semana_id', $semanaId)->where('clave', $clave)->first();
        if (! $numero) {
            return;
        }
        $nuevo = $this->numeroONull($valor);
        $anterior = $numero->valor === null ? null : (float) $numero->valor;
        if ($nuevo === $anterior || ($nuevo !== null && $anterior !== null && abs($nuevo - $anterior) < 0.0005)) {
            return;
        }
        $numero->valor = $nuevo;
        $numero->corregido_manual = true;
        $numero->save();
    }

    private function aplicarSugerido(int $semanaId, string $clave, ?float $sugerido, bool $pisar, ?float $lectura = null): void
    {
        $numero = PlanProduccionNumero::query()->where('semana_id', $semanaId)->where('clave', $clave)->first();
        if (! $numero) {
            return;
        }
        $numero->valor_sugerido = $sugerido ?? $lectura;
        if ($pisar || ! $numero->corregido_manual) {
            if ($sugerido !== null) {
                $numero->valor = round($sugerido, 3);
                $numero->corregido_manual = false;
            }
        }
        $numero->save();
    }

    /** @param  array<string, int>  $existentes  claves ya grabadas */
    private function numero(array $existentes, int $semanaId, string $clave, ?int $catalogoId, ?string $columna, ?string $fecha, string $concepto): void
    {
        if (isset($existentes[$clave])) {
            return;
        }
        PlanProduccionNumero::query()->create([
            'semana_id' => $semanaId,
            'clave' => $clave,
            'catalogo_id' => $catalogoId,
            'columna_codigo' => $columna,
            'fecha' => $fecha,
            'concepto' => $concepto,
        ]);
    }

    private function assertBorrador(PlanProduccionSemana $semana): void
    {
        if (! $semana->esBorrador()) {
            throw new \RuntimeException('La semana está confirmada. Reabrila para modificar números.');
        }
    }

    private function numeroONull(mixed $valor): ?float
    {
        if ($valor === null) {
            return null;
        }
        $texto = trim(str_replace(',', '.', (string) $valor));
        if ($texto === '') {
            return null;
        }
        if (! is_numeric($texto)) {
            return null;
        }

        return round((float) $texto, 3);
    }
}
