<?php

declare(strict_types=1);

namespace App\Support\Compras;

use App\Models\Compras\Ordencompra;
use App\Models\Compras\Ordencompra_Articulo;
use App\Models\Compras\Ordencompra_Novedad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Novedades posteriores al alta de una OC: cantidad, ítems y condiciones.
 * El precio sigue en ordencompra_articulo_precio_historia.
 */
final class OrdencompraNovedadSupport
{
    public const CANTIDAD = 'cantidad';

    public const ITEM_ALTA = 'item_alta';

    public const ITEM_BAJA = 'item_baja';

    public const ITEM_ARTICULO = 'item_articulo';

    public const PROVEEDOR = 'proveedor';

    public const CONDICION_PAGO = 'condicion_pago';

    public const DESCUENTO = 'descuento';

    public const TRATAMIENTO = 'tratamiento';

    public const GRUPO_CANTIDAD = 'cantidad';

    public const GRUPO_ITEMS = 'items';

    public const GRUPO_CONDICIONES = 'condiciones';

    /** @var array<string, list<string>> */
    public const GRUPOS = [
        self::GRUPO_CANTIDAD => [self::CANTIDAD],
        self::GRUPO_ITEMS => [self::ITEM_ALTA, self::ITEM_BAJA, self::ITEM_ARTICULO],
        self::GRUPO_CONDICIONES => [self::PROVEEDOR, self::CONDICION_PAGO, self::DESCUENTO, self::TRATAMIENTO],
    ];

    public static function tablaLista(): bool
    {
        return Schema::hasTable('ordencompra_novedad');
    }

    public static function registrar(
        int $ordencompraId,
        string $tipo,
        ?string $valorAnterior,
        ?string $valorNuevo,
        ?int $ordencompraArticuloId = null,
        ?int $usuarioId = null,
        ?string $fecha = null,
    ): void {
        if ($ordencompraId <= 0 || ! self::tablaLista() || self::etiquetaTipo($tipo) === null) {
            return;
        }

        Ordencompra_Novedad::query()->create([
            'ordencompra_id' => $ordencompraId,
            'ordencompra_articulo_id' => $ordencompraArticuloId && $ordencompraArticuloId > 0 ? $ordencompraArticuloId : null,
            'tipo' => $tipo,
            'valor_anterior' => self::recortar($valorAnterior),
            'valor_nuevo' => self::recortar($valorNuevo),
            'usuario_id' => $usuarioId && $usuarioId > 0 ? $usuarioId : null,
            'fecha' => $fecha ?: now()->format('Y-m-d H:i:s'),
        ]);
    }

    public static function registrarCambioLinea(
        Ordencompra_Articulo $linea,
        float $cantidadAnterior,
        float $cantidadNueva,
        int $articuloAnterior,
        int $articuloNuevo,
        ?int $usuarioId = null,
    ): void {
        $sku = self::skuDeArticulo($articuloNuevo > 0 ? $articuloNuevo : $articuloAnterior);
        if (abs($cantidadAnterior - $cantidadNueva) > 0.00005) {
            self::registrar(
                (int) $linea->ordencompra_id,
                self::CANTIDAD,
                self::textoCantidad($sku, $cantidadAnterior),
                self::textoCantidad($sku, $cantidadNueva),
                (int) $linea->id,
                $usuarioId,
            );
        }
        if ($articuloAnterior > 0 && $articuloNuevo > 0 && $articuloAnterior !== $articuloNuevo) {
            self::registrar(
                (int) $linea->ordencompra_id,
                self::ITEM_ARTICULO,
                self::skuDeArticulo($articuloAnterior),
                self::skuDeArticulo($articuloNuevo),
                (int) $linea->id,
                $usuarioId,
            );
        }
    }

    public static function registrarAltaLinea(Ordencompra_Articulo $linea, ?int $usuarioId = null): void
    {
        $sku = self::skuDeArticulo((int) ($linea->articulo_id ?? 0));
        self::registrar(
            (int) $linea->ordencompra_id,
            self::ITEM_ALTA,
            null,
            self::textoCantidad($sku, (float) $linea->cantidad),
            (int) $linea->id,
            $usuarioId,
        );
    }

    public static function registrarBajaLinea(Ordencompra_Articulo $linea, ?int $usuarioId = null): void
    {
        $sku = self::skuDeArticulo((int) ($linea->articulo_id ?? 0));
        self::registrar(
            (int) $linea->ordencompra_id,
            self::ITEM_BAJA,
            self::textoCantidad($sku, (float) $linea->cantidad),
            null,
            (int) $linea->id,
            $usuarioId,
        );
    }

    /**
     * @param  array<string, mixed>  $cabNueva
     */
    public static function registrarCambiosCabecera(Ordencompra $antes, array $cabNueva, ?int $usuarioId = null): void
    {
        $ocId = (int) $antes->id;
        self::registrarSiCambio($ocId, self::PROVEEDOR, $antes->proveedor_id ?? null, $cabNueva['proveedor_id'] ?? $antes->proveedor_id, $usuarioId);
        self::registrarSiCambio($ocId, self::CONDICION_PAGO, $antes->condicionpago_id ?? null, $cabNueva['condicionpago_id'] ?? $antes->condicionpago_id, $usuarioId);

        $descAntes = self::textoDescuento($antes->descuento ?? null, $antes->descuento_tipo ?? null);
        $descNuevo = self::textoDescuento(
            array_key_exists('descuento', $cabNueva) ? $cabNueva['descuento'] : ($antes->descuento ?? null),
            array_key_exists('descuento_tipo', $cabNueva) ? $cabNueva['descuento_tipo'] : ($antes->descuento_tipo ?? null),
        );
        if ($descAntes !== $descNuevo) {
            self::registrar($ocId, self::DESCUENTO, $descAntes, $descNuevo, null, $usuarioId);
        }

        $tratAntes = self::textoTratamiento($antes->tratamiento ?? null, $antes->pct_anticipo ?? null);
        $tratNuevo = self::textoTratamiento(
            array_key_exists('tratamiento', $cabNueva) ? $cabNueva['tratamiento'] : ($antes->tratamiento ?? null),
            array_key_exists('pct_anticipo', $cabNueva) ? $cabNueva['pct_anticipo'] : ($antes->pct_anticipo ?? null),
        );
        if ($tratAntes !== $tratNuevo) {
            self::registrar($ocId, self::TRATAMIENTO, $tratAntes, $tratNuevo, null, $usuarioId);
        }
    }

    /**
     * @param  Builder<\App\Models\Compras\Ordencompra>  $query
     */
    public static function aplicarFiltroGrupo(Builder $query, string $grupo): void
    {
        $tipos = self::GRUPOS[$grupo] ?? [];
        if ($tipos === [] || ! self::tablaLista()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereExists(function ($sub) use ($tipos) {
            $sub->selectRaw('1')
                ->from('ordencompra_novedad as ocn')
                ->whereColumn('ocn.ordencompra_id', 'ordencompra.id')
                ->whereIn('ocn.tipo', $tipos);
        });
    }

    /**
     * @param  Collection<int, object>  $filas
     */
    public static function hidratarFilasListado(Collection $filas): void
    {
        if ($filas->isEmpty()) {
            return;
        }

        $ids = $filas->pluck('id')->map(static fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $porOc = [];
        if ($ids !== [] && self::tablaLista()) {
            $rows = DB::table('ordencompra_novedad')
                ->whereIn('ordencompra_id', $ids)
                ->distinct()
                ->get(['ordencompra_id', 'tipo']);
            foreach ($rows as $row) {
                $porOc[(int) $row->ordencompra_id][(string) $row->tipo] = true;
            }
        }

        foreach ($filas as $fila) {
            $tipos = $porOc[(int) $fila->id] ?? [];
            $fila->setAttribute('cambio_cantidad', isset($tipos[self::CANTIDAD]) ? 1 : 0);
            $fila->setAttribute('cambio_items', self::tieneAlguno($tipos, self::GRUPOS[self::GRUPO_ITEMS]) ? 1 : 0);
            $fila->setAttribute('cambio_condiciones', self::tieneAlguno($tipos, self::GRUPOS[self::GRUPO_CONDICIONES]) ? 1 : 0);
        }
    }

    /**
     * Copia a la tabla las novedades que todavía están solo en auditoría.
     *
     * @return array{cantidad: int, items: int, condiciones: int, omitidas: int}
     */
    public static function backfillDesdeAuditoria(): array
    {
        $res = ['cantidad' => 0, 'items' => 0, 'condiciones' => 0, 'omitidas' => 0];
        if (! self::tablaLista() || ! Schema::hasTable('audits')) {
            return $res;
        }

        $existentes = [];
        foreach (DB::table('ordencompra_novedad')->get(['ordencompra_id', 'tipo', 'ordencompra_articulo_id', 'valor_anterior', 'valor_nuevo', 'fecha']) as $fila) {
            $existentes[self::claveBackfill($fila)] = true;
        }

        $lineas = DB::table('ordencompra_articulo as oa')
            ->leftJoin('articulo as a', 'a.id', '=', 'oa.articulo_id')
            ->get(['oa.id', 'oa.ordencompra_id', 'oa.articulo_id', 'oa.cantidad', 'a.sku'])
            ->keyBy('id');

        $tipoLinea = Ordencompra_Articulo::class;
        foreach (DB::table('audits')->where('auditable_type', $tipoLinea)->where('event', 'updated')->orderBy('id')->cursor() as $audit) {
            $linea = $lineas[(int) $audit->auditable_id] ?? null;
            if ($linea === null) {
                $res['omitidas']++;
                continue;
            }
            $old = json_decode((string) $audit->old_values, true) ?: [];
            $new = json_decode((string) $audit->new_values, true) ?: [];
            $fecha = self::fechaAudit($audit->created_at ?? null);
            $uid = (int) ($audit->user_id ?? 0) ?: null;
            $sku = (string) ($linea->sku ?? '');

            if (array_key_exists('cantidad', $old) || array_key_exists('cantidad', $new)) {
                $ant = (float) ($old['cantidad'] ?? $new['cantidad'] ?? 0);
                $nue = (float) ($new['cantidad'] ?? $old['cantidad'] ?? 0);
                if (abs($ant - $nue) > 0.00005) {
                    $ok = self::insertarBackfill($existentes, [
                        'ordencompra_id' => (int) $linea->ordencompra_id,
                        'ordencompra_articulo_id' => (int) $linea->id,
                        'tipo' => self::CANTIDAD,
                        'valor_anterior' => self::textoCantidad($sku, $ant),
                        'valor_nuevo' => self::textoCantidad($sku, $nue),
                        'usuario_id' => $uid,
                        'fecha' => $fecha,
                    ]);
                    $ok ? $res['cantidad']++ : $res['omitidas']++;
                }
            }

            if (array_key_exists('articulo_id', $old) || array_key_exists('articulo_id', $new)) {
                $ant = (int) ($old['articulo_id'] ?? 0);
                $nue = (int) ($new['articulo_id'] ?? $ant);
                if ($ant > 0 && $nue > 0 && $ant !== $nue) {
                    $ok = self::insertarBackfill($existentes, [
                        'ordencompra_id' => (int) $linea->ordencompra_id,
                        'ordencompra_articulo_id' => (int) $linea->id,
                        'tipo' => self::ITEM_ARTICULO,
                        'valor_anterior' => self::skuDeArticulo($ant),
                        'valor_nuevo' => self::skuDeArticulo($nue),
                        'usuario_id' => $uid,
                        'fecha' => $fecha,
                    ]);
                    $ok ? $res['items']++ : $res['omitidas']++;
                }
            }
        }

        $ocCreated = DB::table('ordencompra')->pluck('created_at', 'id');
        foreach (DB::table('audits')->where('auditable_type', $tipoLinea)->where('event', 'created')->orderBy('id')->cursor() as $audit) {
            $linea = $lineas[(int) $audit->auditable_id] ?? null;
            if ($linea === null) {
                continue;
            }
            $altaOc = strtotime((string) ($ocCreated[(int) $linea->ordencompra_id] ?? '')) ?: 0;
            $altaLinea = strtotime((string) ($audit->created_at ?? '')) ?: 0;
            if ($altaOc <= 0 || $altaLinea <= $altaOc + 120) {
                continue;
            }
            $ok = self::insertarBackfill($existentes, [
                'ordencompra_id' => (int) $linea->ordencompra_id,
                'ordencompra_articulo_id' => (int) $linea->id,
                'tipo' => self::ITEM_ALTA,
                'valor_anterior' => null,
                'valor_nuevo' => self::textoCantidad((string) ($linea->sku ?? ''), (float) $linea->cantidad),
                'usuario_id' => (int) ($audit->user_id ?? 0) ?: null,
                'fecha' => self::fechaAudit($audit->created_at ?? null),
            ]);
            $ok ? $res['items']++ : $res['omitidas']++;
        }

        $tipoOc = Ordencompra::class;
        foreach (DB::table('audits')->where('auditable_type', $tipoOc)->where('event', 'updated')->orderBy('id')->cursor() as $audit) {
            $ocId = (int) $audit->auditable_id;
            if ($ocId <= 0 || ! isset($ocCreated[$ocId])) {
                $res['omitidas']++;
                continue;
            }
            $old = json_decode((string) $audit->old_values, true) ?: [];
            $new = json_decode((string) $audit->new_values, true) ?: [];
            $fecha = self::fechaAudit($audit->created_at ?? null);
            $uid = (int) ($audit->user_id ?? 0) ?: null;

            $pares = [
                self::PROVEEDOR => 'proveedor_id',
                self::CONDICION_PAGO => 'condicionpago_id',
            ];
            foreach ($pares as $tipo => $campo) {
                if (! array_key_exists($campo, $old) && ! array_key_exists($campo, $new)) {
                    continue;
                }
                $ant = (string) ($old[$campo] ?? '');
                $nue = (string) ($new[$campo] ?? $ant);
                if ($ant === $nue) {
                    continue;
                }
                $ok = self::insertarBackfill($existentes, [
                    'ordencompra_id' => $ocId,
                    'ordencompra_articulo_id' => null,
                    'tipo' => $tipo,
                    'valor_anterior' => $ant,
                    'valor_nuevo' => $nue,
                    'usuario_id' => $uid,
                    'fecha' => $fecha,
                ]);
                $ok ? $res['condiciones']++ : $res['omitidas']++;
            }

            if (self::auditToca($old, $new, ['descuento', 'descuento_tipo'])) {
                $ant = self::textoDescuento($old['descuento'] ?? null, $old['descuento_tipo'] ?? null);
                $nue = self::textoDescuento(
                    array_key_exists('descuento', $new) ? $new['descuento'] : ($old['descuento'] ?? null),
                    array_key_exists('descuento_tipo', $new) ? $new['descuento_tipo'] : ($old['descuento_tipo'] ?? null),
                );
                if ($ant !== $nue) {
                    $ok = self::insertarBackfill($existentes, [
                        'ordencompra_id' => $ocId,
                        'ordencompra_articulo_id' => null,
                        'tipo' => self::DESCUENTO,
                        'valor_anterior' => $ant,
                        'valor_nuevo' => $nue,
                        'usuario_id' => $uid,
                        'fecha' => $fecha,
                    ]);
                    $ok ? $res['condiciones']++ : $res['omitidas']++;
                }
            }

            if (self::auditToca($old, $new, ['tratamiento', 'pct_anticipo'])) {
                $ant = self::textoTratamiento($old['tratamiento'] ?? null, $old['pct_anticipo'] ?? null);
                $nue = self::textoTratamiento(
                    array_key_exists('tratamiento', $new) ? $new['tratamiento'] : ($old['tratamiento'] ?? null),
                    array_key_exists('pct_anticipo', $new) ? $new['pct_anticipo'] : ($old['pct_anticipo'] ?? null),
                );
                if ($ant !== $nue) {
                    $ok = self::insertarBackfill($existentes, [
                        'ordencompra_id' => $ocId,
                        'ordencompra_articulo_id' => null,
                        'tipo' => self::TRATAMIENTO,
                        'valor_anterior' => $ant,
                        'valor_nuevo' => $nue,
                        'usuario_id' => $uid,
                        'fecha' => $fecha,
                    ]);
                    $ok ? $res['condiciones']++ : $res['omitidas']++;
                }
            }
        }

        return $res;
    }

    private static function registrarSiCambio(int $ocId, string $tipo, mixed $antes, mixed $nuevo, ?int $usuarioId): void
    {
        $a = trim((string) ($antes ?? ''));
        $n = trim((string) ($nuevo ?? ''));
        if ($a === $n) {
            return;
        }
        self::registrar($ocId, $tipo, $a, $n, null, $usuarioId);
    }

    /**
     * @param  array<string, true>  $existentes
     * @param  array<string, mixed>  $fila
     */
    private static function insertarBackfill(array &$existentes, array $fila): bool
    {
        $clave = self::claveBackfill((object) $fila);
        if (isset($existentes[$clave])) {
            return false;
        }
        $fila['valor_anterior'] = self::recortar($fila['valor_anterior'] ?? null);
        $fila['valor_nuevo'] = self::recortar($fila['valor_nuevo'] ?? null);
        $fila['created_at'] = now();
        $fila['updated_at'] = now();
        DB::table('ordencompra_novedad')->insert($fila);
        $existentes[$clave] = true;

        return true;
    }

    private static function claveBackfill(object $fila): string
    {
        return implode('|', [
            (int) $fila->ordencompra_id,
            (string) $fila->tipo,
            (int) ($fila->ordencompra_articulo_id ?? 0),
            (string) ($fila->valor_anterior ?? ''),
            (string) ($fila->valor_nuevo ?? ''),
            substr((string) ($fila->fecha ?? ''), 0, 19),
        ]);
    }

    /** @param  array<string, mixed>  $old @param  array<string, mixed>  $new @param  list<string>  $campos */
    private static function auditToca(array $old, array $new, array $campos): bool
    {
        foreach ($campos as $campo) {
            if (array_key_exists($campo, $old) || array_key_exists($campo, $new)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, true>  $tipos @param  list<string>  $grupo */
    private static function tieneAlguno(array $tipos, array $grupo): bool
    {
        foreach ($grupo as $tipo) {
            if (isset($tipos[$tipo])) {
                return true;
            }
        }

        return false;
    }

    private static function textoCantidad(string $sku, float $cantidad): string
    {
        $cant = rtrim(rtrim(number_format($cantidad, 4, '.', ''), '0'), '.');
        $sku = trim($sku);

        return ($sku !== '' ? $sku.' ' : '').$cant;
    }

    private static function textoDescuento(mixed $descuento, mixed $tipo): string
    {
        $valor = is_numeric($descuento) ? rtrim(rtrim(number_format((float) $descuento, 4, '.', ''), '0'), '.') : '0';
        $tipoTxt = trim((string) ($tipo ?? ''));

        return trim($valor.' '.$tipoTxt);
    }

    private static function textoTratamiento(mixed $tratamiento, mixed $pct): string
    {
        $trat = trim((string) ($tratamiento ?? ''));
        $pctTxt = is_numeric($pct) ? rtrim(rtrim(number_format((float) $pct, 2, '.', ''), '0'), '.') : '';

        return trim($trat.($pctTxt !== '' && $pctTxt !== '0' ? ' '.$pctTxt.'%' : ''));
    }

    private static function skuDeArticulo(int $articuloId): string
    {
        if ($articuloId <= 0) {
            return '';
        }
        static $cache = [];
        if (! array_key_exists($articuloId, $cache)) {
            $cache[$articuloId] = (string) (DB::table('articulo')->where('id', $articuloId)->value('sku') ?? '');
        }

        return $cache[$articuloId];
    }

    private static function fechaAudit(mixed $fecha): string
    {
        $txt = substr(str_replace('T', ' ', (string) $fecha), 0, 19);

        return $txt !== '' ? $txt : now()->format('Y-m-d H:i:s');
    }

    private static function recortar(mixed $valor): ?string
    {
        $txt = trim((string) ($valor ?? ''));
        if ($txt === '') {
            return null;
        }

        return mb_substr($txt, 0, 120);
    }

    private static function etiquetaTipo(string $tipo): ?string
    {
        return match ($tipo) {
            self::CANTIDAD, self::ITEM_ALTA, self::ITEM_BAJA, self::ITEM_ARTICULO,
            self::PROVEEDOR, self::CONDICION_PAGO, self::DESCUENTO, self::TRATAMIENTO => $tipo,
            default => null,
        };
    }
}
