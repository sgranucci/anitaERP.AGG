<?php

declare(strict_types=1);

namespace App\Console\Commands\Stock;

use App\Models\Stock\Articulo_Proveedor;
use App\Support\Stock\ArticuloProveedorLineasSupport;
use App\Support\Stock\RecepcionProveedorConversionSupport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repone los proveedores que un artículo perdió porque otro se guardó con el mismo código de proveedor.
 * Solo agrega renglones: no modifica ni borra los existentes. Sin --ejecutar no graba.
 */
class RecuperarArticuloProveedorCommand extends Command
{
    protected $signature = 'stock:recuperar-articulo-proveedor
        {--ejecutar : Graba los renglones (sin esto solo analiza)}
        {--csv= : Archivo donde dejar el detalle}';

    protected $description = 'Repone proveedores de artículos perdidos por código de proveedor repetido (dry-run por defecto)';

    public function handle(): int
    {
        $filas = $this->armarFilas();
        $this->mostrar($filas);
        if ($ruta = $this->option('csv')) {
            $this->guardarCsv((string) $ruta, $filas);
        }
        if (! $this->option('ejecutar')) {
            $this->warn('Análisis: no se grabó nada.');

            return self::SUCCESS;
        }

        $ids = DB::transaction(static fn (): array => array_map(
            static fn (array $f): int => (int) Articulo_Proveedor::query()->create($f['payload'])->id,
            $filas,
        ));
        $this->info('Renglones creados: '.count($ids).($ids !== [] ? ' (id '.min($ids).' a '.max($ids).')' : ''));

        return self::SUCCESS;
    }

    /**
     * @return list<array{payload: array<string, mixed>, info: array<string, mixed>}>
     */
    private function armarFilas(): array
    {
        $filas = [];
        $codigos = [];
        foreach ($this->renglonesPerdidos() as $r) {
            $articuloId = (int) $r['articulo_id'];
            $proveedorId = (int) $r['proveedor_id'];
            $articulo = DB::table('articulo')->where('id', $articuloId)->first(['sku', 'descripcion', 'unidadmedida_id', 'estado']);
            $proveedor = DB::table('proveedor')->where('id', $proveedorId)->first(['nombre']);
            if ($articulo === null || $proveedor === null
                || Articulo_Proveedor::query()->where('articulo_id', $articuloId)->where('proveedor_id', $proveedorId)->exists()) {
                continue;
            }
            // Sin lista activa el proveedor pudo haberse dado de baja a propósito.
            if (! ArticuloProveedorLineasSupport::precargaDesdeListaPrecio($articuloId)
                ->contains(static fn ($l): bool => (int) $l->proveedor_id === $proveedorId)) {
                continue;
            }

            $umArticulo = (int) ($articulo->unidadmedida_id ?? 0) ?: null;
            $um = (int) ($r['unidadmedida_compra_id'] ?? 0) ?: $umArticulo;
            $coef = (float) ($r['coeficiente_conversion'] ?? 1);
            $codigo = trim((string) ($r['codigo_articulo_proveedor'] ?? '')) ?: null;
            $libre = $codigo !== null
                && ! isset($codigos[$proveedorId.'|'.mb_strtoupper($codigo)])
                && ! Articulo_Proveedor::query()->where('proveedor_id', $proveedorId)->where('codigo_articulo_proveedor', $codigo)->exists();
            if ($libre) {
                $codigos[$proveedorId.'|'.mb_strtoupper($codigo)] = true;
            }

            $filas[] = [
                'payload' => [
                    'articulo_id' => $articuloId,
                    'proveedor_id' => $proveedorId,
                    'nombre_articulo_proveedor' => ($r['nombre_articulo_proveedor'] ?? null) ?: mb_substr((string) $articulo->descripcion, 0, 255),
                    'codigobarra' => ($r['codigobarra'] ?? null) ?: null,
                    'codigo_articulo_proveedor' => $libre ? $codigo : null,
                    'unidadmedida_compra_id' => $um,
                    'coeficiente_conversion' => RecepcionProveedorConversionSupport::normalizarCoeficienteMismaUm($coef > 0 ? $coef : 1.0, $um, $umArticulo),
                    'activo' => (bool) ($r['activo'] ?? true),
                    'preferido' => false,
                ],
                'info' => [
                    'sku' => $articulo->sku,
                    'articulo' => $articulo->descripcion,
                    'estado' => $articulo->estado,
                    'proveedor' => $proveedor->nombre,
                    'codigo_anterior' => $codigo,
                    'perdido' => $r['perdido'],
                    'era_preferido' => (bool) ($r['preferido'] ?? false),
                    'dudoso' => $r['dudoso'],
                ],
            ];
        }

        return $filas;
    }

    /**
     * Estado de cada renglón justo antes de pasar a otro artículo, reconstruido desde la auditoría.
     *
     * @return array<string, array<string, mixed>>
     */
    private function renglonesPerdidos(): array
    {
        $porRenglon = DB::table('audits')
            ->where('auditable_type', Articulo_Proveedor::class)
            ->orderBy('id')
            ->get(['auditable_id', 'event', 'created_at', 'old_values', 'new_values'])
            ->groupBy('auditable_id');

        $perdidos = [];
        foreach ($porRenglon as $id => $eventos) {
            $estado = [];
            $actual = (array) (DB::table('articulo_proveedor')->where('id', $id)->first() ?? []);
            foreach ($eventos as $e) {
                $viejo = json_decode((string) $e->old_values, true) ?: [];
                $nuevo = json_decode((string) $e->new_values, true) ?: [];
                $antes = array_merge($estado, $viejo);
                if ($e->event === 'updated' && isset($viejo['articulo_id'])) {
                    $antes['proveedor_id'] ??= $actual['proveedor_id'] ?? null;
                    $antes['codigo_articulo_proveedor'] ??= $actual['codigo_articulo_proveedor'] ?? null;
                    if (! empty($antes['proveedor_id'])) {
                        $antes['perdido'] = (string) $e->created_at;
                        $antes['dudoso'] = ! isset($antes['unidadmedida_compra_id'], $antes['coeficiente_conversion']);
                        $clave = $antes['articulo_id'].'|'.$antes['proveedor_id'];
                        if (! isset($perdidos[$clave]) || $perdidos[$clave]['perdido'] <= $antes['perdido']) {
                            $perdidos[$clave] = $antes;
                        }
                    }
                }
                $estado = array_merge($antes, $nuevo);
            }
        }
        ksort($perdidos);

        return $perdidos;
    }

    /**
     * @param  list<array{payload: array<string, mixed>, info: array<string, mixed>}>  $filas
     */
    private function mostrar(array $filas): void
    {
        $c = collect($filas);
        $this->table(['Dato', 'Cantidad'], [
            ['Renglones a agregar', $c->count()],
            ['Artículos', $c->pluck('payload.articulo_id')->unique()->count()],
            ['Con código (está libre)', $c->whereNotNull('payload.codigo_articulo_proveedor')->count()],
            ['Sin código (lo usa otro artículo)', $c->whereNull('payload.codigo_articulo_proveedor')->count()],
            ['Coeficiente distinto de 1', $c->filter(static fn ($f) => abs((float) $f['payload']['coeficiente_conversion'] - 1) > 0.000001)->count()],
            ['Renglón inactivo', $c->where('payload.activo', false)->count()],
            ['Era preferido (se repone sin marcar)', $c->where('info.era_preferido', true)->count()],
            ['Unidad o coeficiente sin dato previo', $c->where('info.dudoso', true)->count()],
        ]);
        foreach ($c->countBy('info.estado') as $estado => $n) {
            $this->line("Estado del artículo {$estado}: {$n}");
        }
    }

    /**
     * @param  list<array{payload: array<string, mixed>, info: array<string, mixed>}>  $filas
     */
    private function guardarCsv(string $ruta, array $filas): void
    {
        $h = fopen($ruta, 'w');
        if ($h === false) {
            $this->error('No se pudo escribir '.$ruta);

            return;
        }
        $um = DB::table('unidadmedida')->pluck('nombre', 'id');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, ['SKU', 'Artículo', 'Estado', 'Proveedor', 'Código a grabar', 'Código que tenía', 'UM compra', 'Coeficiente', 'Activo', 'Lo perdió', 'Unidad/coef. sin dato previo'], ';');
        foreach ($filas as $f) {
            $p = $f['payload'];
            $i = $f['info'];
            fputcsv($h, [
                $i['sku'], $i['articulo'], $i['estado'], $i['proveedor'], $p['codigo_articulo_proveedor'] ?? '', $i['codigo_anterior'] ?? '',
                $um[$p['unidadmedida_compra_id']] ?? '', $p['coeficiente_conversion'], $p['activo'] ? 'SI' : 'NO', $i['perdido'], $i['dudoso'] ? 'SI' : '',
            ], ';');
        }
        fclose($h);
        $this->line('Detalle: '.$ruta);
    }
}
