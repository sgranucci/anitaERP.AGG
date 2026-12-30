<?php

declare(strict_types=1);

namespace App\Support\Stock;

use App\Models\Stock\Articulo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cambio de envase de un artículo de compra (coeficiente, unidad, unidades por envase, insumo)
 * y qué insumo, costo y recetas alcanza. Lo usan el aviso inmediato y el auditor diario de costos.
 */
final class ArticuloCambioEnvaseSupport
{
    public const CAMPOS_ARTICULO = ['coeficienteconversion', 'unidadmedida_id', 'unidadesxenvase', 'skualternativo'];

    public const CAMPOS_PROVEEDOR = ['coeficiente_conversion', 'unidadmedida_compra_id'];

    private const ETIQUETAS = [
        'coeficienteconversion' => 'Coeficiente de conversión',
        'unidadmedida_id' => 'Unidad de medida',
        'unidadesxenvase' => 'Unidades por envase',
        'skualternativo' => 'SKU alternativo / insumo',
        'coeficiente_conversion' => 'Coeficiente del proveedor',
        'unidadmedida_compra_id' => 'Unidad de compra del proveedor',
    ];

    private const MAX_NIVELES_RECETA = 6;

    /** @var array<int, string>|null */
    private static ?array $unidades = null;

    /** @var array<int, true>|null */
    private static ?array $tiposExcluidos = null;

    /**
     * Cambios reales entre dos estados. "6.000000" y 6 son iguales; null, '' y 0 también.
     *
     * @param  array<string, mixed>  $antes
     * @param  array<string, mixed>  $despues
     * @param  list<string>  $campos
     * @return array<string, array{antes: string, despues: string}>
     */
    public static function cambios(array $antes, array $despues, array $campos): array
    {
        $cambios = [];
        foreach ($campos as $campo) {
            if (! array_key_exists($campo, $antes) || ! array_key_exists($campo, $despues)) {
                continue;
            }
            $a = self::normalizar($campo, $antes[$campo]);
            $d = self::normalizar($campo, $despues[$campo]);
            if ($a !== $d) {
                $cambios[$campo] = ['antes' => $a, 'despues' => $d];
            }
        }

        return $cambios;
    }

    /**
     * En el catálogo del proveedor, completar un dato vacío es carga inicial y no un cambio de envase.
     *
     * @param  array<string, array{antes: string, despues: string}>  $cambios
     * @return array<string, array{antes: string, despues: string}>
     */
    public static function sinCargaInicial(array $cambios): array
    {
        return array_filter($cambios, static fn (array $c): bool => $c['antes'] !== '');
    }

    /**
     * @param  array<string, array{antes: string, despues: string}>  $cambios
     * @return list<string>
     */
    public static function textosCambios(array $cambios, string $sufijo = ''): array
    {
        $textos = [];
        foreach ($cambios as $campo => $c) {
            $textos[] = sprintf(
                '%s%s: %s → %s',
                self::ETIQUETAS[$campo] ?? $campo,
                $sufijo,
                self::valorLegible($campo, $c['antes']),
                self::valorLegible($campo, $c['despues']),
            );
        }

        return $textos;
    }

    /**
     * Insumo vinculado a un artículo de compra con el SKU alternativo indicado.
     */
    public static function insumoPorSkuAlternativo(int $articuloId, ?int $empresaId, string $skuAlternativo): ?Articulo
    {
        if (RecepcionProveedorDepositoSupport::candidatosSkuInsumo($skuAlternativo) === []) {
            return null;
        }

        $compra = new Articulo;
        $compra->setRawAttributes([
            'id' => $articuloId,
            'empresa_id' => $empresaId,
            'skualternativo' => $skuAlternativo,
        ], true);

        // La caché es por artículo y acá se consulta el mismo artículo con el vínculo anterior y el nuevo.
        RecepcionProveedorDepositoSupport::reiniciarCache();
        $insumo = RecepcionProveedorDepositoSupport::resolverArticuloInsumo($compra, $empresaId);
        RecepcionProveedorDepositoSupport::reiniciarCache();

        if ($insumo === null || (int) $insumo->id === $articuloId) {
            return null;
        }

        return Articulo::query()->find((int) $insumo->id, ['id', 'sku', 'descripcion', 'coeficienteconversion']);
    }

    /**
     * Tipos de artículo ajenos a gastronomía (servicios, bienes de uso…), con la misma
     * configuración que el auditor diario de costos.
     */
    public static function esTipoExcluido(?int $tipoarticuloId, string $sku): bool
    {
        $config = (array) config('recepcion_proveedor.auditoria_costos_diaria', []);
        if (self::$tiposExcluidos === null) {
            $nombres = array_map('mb_strtoupper', (array) ($config['tipos_articulo_excluidos'] ?? []));
            self::$tiposExcluidos = $nombres === [] ? [] : DB::table('tipoarticulo')
                ->whereIn(DB::raw('UPPER(nombre)'), $nombres)
                ->pluck('id')
                ->mapWithKeys(static fn ($id): array => [(int) $id => true])
                ->all();
        }
        if (! isset(self::$tiposExcluidos[(int) $tipoarticuloId])) {
            return false;
        }
        foreach ((array) ($config['prefijos_sku_incluidos'] ?? []) as $prefijo) {
            if (trim((string) $prefijo) !== '' && stripos($sku, trim((string) $prefijo)) === 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ficha del cambio. Null si el artículo no tiene ni tenía insumo, o si solo se desvinculó
     * un artículo ajeno a gastronomía (corrección de un vínculo mal cargado).
     *
     * @param  array<string, array{antes: string, despues: string}>  $cambios  cambios del maestro
     * @param  list<string>  $textosProveedor  cambios ya redactados de la solapa Proveedores
     * @param  array{precio: float|null, moneda_id: int|null}|null  $precioCompra  última compra ya resuelta (procesos por lote)
     * @return array{cambios: string, insumo: string, costo: string, recetas: string, cantidad_recetas: int, atencion: string, desvinculado: bool}|null
     */
    public static function ficha(Articulo $articulo, array $cambios, array $textosProveedor = [], ?array $precioCompra = null): ?array
    {
        $articuloId = (int) $articulo->id;
        $empresaId = (int) ($articulo->empresa_id ?? 0) ?: null;
        $altNuevo = isset($cambios['skualternativo'])
            ? $cambios['skualternativo']['despues']
            : (string) ($articulo->skualternativo ?? '');
        $insumo = self::insumoPorSkuAlternativo($articuloId, $empresaId, $altNuevo);
        $insumoAnterior = isset($cambios['skualternativo'])
            ? self::insumoPorSkuAlternativo($articuloId, $empresaId, $cambios['skualternativo']['antes'])
            : $insumo;
        if ($insumo === null && $insumoAnterior === null) {
            return null;
        }
        if ($insumo === null && self::esTipoExcluido((int) ($articulo->tipoarticulo_id ?? 0), (string) $articulo->sku)) {
            return null;
        }

        $insumoTexto = self::textoArticulo($insumo);
        if ((int) ($insumo->id ?? 0) !== (int) ($insumoAnterior->id ?? 0)) {
            $insumoTexto = self::textoArticulo($insumoAnterior).' → '.$insumoTexto;
        }

        $coefNuevo = isset($cambios['coeficienteconversion'])
            ? (float) $cambios['coeficienteconversion']['despues']
            : (float) ($articulo->coeficienteconversion ?? 0);
        $coefAnterior = isset($cambios['coeficienteconversion'])
            ? (float) $cambios['coeficienteconversion']['antes']
            : $coefNuevo;
        $uxeNuevo = isset($cambios['unidadesxenvase'])
            ? (float) $cambios['unidadesxenvase']['despues']
            : (float) ($articulo->unidadesxenvase ?? 0);
        $uxeAnterior = isset($cambios['unidadesxenvase'])
            ? (float) $cambios['unidadesxenvase']['antes']
            : $uxeNuevo;

        $insumoIds = array_values(array_unique(array_filter([
            (int) ($insumo->id ?? 0),
            (int) ($insumoAnterior->id ?? 0),
        ])));
        $recetas = self::recetasDeInsumos($insumoIds);

        return [
            'cambios' => implode("\n", array_merge(self::textosCambios($cambios), $textosProveedor)),
            'insumo' => $insumoTexto,
            'desvinculado' => $insumo === null,
            'costo' => self::textoCosto(
                $articulo,
                $insumo,
                self::coeficienteEfectivo($coefAnterior, $insumo),
                self::coeficienteEfectivo($coefNuevo, $insumo),
                $precioCompra,
            ),
            'recetas' => self::textoRecetas($recetas),
            'cantidad_recetas' => count($recetas),
            'atencion' => implode("\n", self::atenciones(
                $coefAnterior,
                $coefNuevo,
                $uxeAnterior,
                $uxeNuevo,
                $insumo !== null ? (float) ($insumo->coeficienteconversion ?? 0) : null,
                $textosProveedor !== [] && ! isset($cambios['coeficienteconversion']),
            )),
        ];
    }

    /**
     * Situaciones que piden revisar algo más que el dato cambiado.
     *
     * @return list<string>
     */
    public static function atenciones(
        float $coefAnterior,
        float $coefNuevo,
        float $uxeAnterior,
        float $uxeNuevo,
        ?float $coefInsumo,
        bool $soloProveedor,
    ): array {
        $avisos = [];
        $eranIguales = $coefAnterior > 0 && abs($coefAnterior - $uxeAnterior) < 0.000001;
        if ($eranIguales && $uxeNuevo > 0 && $coefNuevo > 0 && abs($coefNuevo - $uxeNuevo) >= 0.000001) {
            $avisos[] = sprintf(
                'Unidades por envase quedó en %s y el coeficiente en %s. Antes coincidían: puede faltar actualizar uno de los dos.',
                self::numero($uxeNuevo),
                self::numero($coefNuevo),
            );
        }
        if ($coefNuevo <= 0 && $coefInsumo !== null) {
            $avisos[] = $coefInsumo > 0
                ? sprintf('El artículo de compra no tiene coeficiente: se usa el del insumo (%s).', self::numero($coefInsumo))
                : 'Ni el artículo de compra ni el insumo tienen coeficiente: el insumo toma el precio del envase completo.';
        }
        if ($soloProveedor && $coefNuevo > 0) {
            $avisos[] = sprintf(
                'El cambio es en la solapa Proveedores. El costo del insumo usa el coeficiente del artículo, que sigue en %s.',
                self::numero($coefNuevo),
            );
        }

        return $avisos;
    }

    /**
     * Recetas activas que usan los insumos, directo o a través de una preparación.
     *
     * @param  list<int>  $insumoIds
     * @return array<int, string> formula_id => nombre
     */
    public static function recetasDeInsumos(array $insumoIds): array
    {
        if ($insumoIds === [] || ! Schema::hasTable('formula_articulo') || ! Schema::hasTable('formula_articulo_hijo')) {
            return [];
        }

        $encontradas = [];
        $pendientes = self::formulasPadre('articulo_id', $insumoIds);
        for ($nivel = 0; $nivel < self::MAX_NIVELES_RECETA && $pendientes !== []; $nivel++) {
            $nuevas = array_diff_key($pendientes, $encontradas);
            $encontradas += $nuevas;
            $pendientes = $nuevas === [] ? [] : self::formulasPadre('formula_hija_id', array_keys($nuevas));
        }
        asort($encontradas);

        return $encontradas;
    }

    /**
     * @param  array<int, string>  $recetas
     */
    public static function textoRecetas(array $recetas, int $maximo = 15): string
    {
        if ($recetas === []) {
            return 'Ninguna receta activa usa este insumo.';
        }
        $texto = implode(', ', array_slice(array_values($recetas), 0, $maximo));
        $resto = count($recetas) - $maximo;

        return $resto > 0 ? $texto.' y '.$resto.' más' : $texto;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function formulasPadre(string $columna, array $ids): array
    {
        return DB::table('formula_articulo_hijo as h')
            ->join('formula_articulo as f', 'f.id', '=', 'h.formula_articulo_id')
            ->whereIn('h.'.$columna, $ids)
            ->where('f.estado', 'ACTIVA')
            ->distinct()
            ->get(['f.id', 'f.codigo', 'f.detalle'])
            ->mapWithKeys(static fn ($f): array => [
                (int) $f->id => trim((string) $f->detalle) !== ''
                    ? trim((string) $f->detalle)
                    : 'Receta '.trim((string) $f->codigo),
            ])
            ->all();
    }

    /** Misma prioridad que {@see RecepcionProveedorDepositoSupport::coeficienteConversionFormula()}. */
    private static function coeficienteEfectivo(float $coefCompra, ?Articulo $insumo): float
    {
        if ($coefCompra > 0) {
            return $coefCompra;
        }
        $coefInsumo = (float) ($insumo->coeficienteconversion ?? 0);

        return $coefInsumo > 0 ? $coefInsumo : 1.0;
    }

    /**
     * @param  array{precio: float|null, moneda_id: int|null}|null  $precioCompra
     */
    private static function textoCosto(
        Articulo $articulo,
        ?Articulo $insumo,
        float $coefAnterior,
        float $coefNuevo,
        ?array $precioCompra,
    ): string {
        if ($insumo === null) {
            return 'El artículo ya no alimenta el costo de ningún insumo.';
        }

        $dato = $precioCompra ?? ArticuloPrecioUltimaCompraSupport::resolverPorArticulo($articulo);
        $precio = (float) ($dato['precio'] ?? 0);
        if ($precio <= 0) {
            return 'Sin precio de compra para calcularlo.';
        }

        $moneda = '$';
        $monedaId = (int) ($dato['moneda_id'] ?? 0);
        if ($monedaId > 1) {
            $moneda = trim((string) DB::table('moneda')->where('id', $monedaId)->value('abreviatura')) ?: '$';
        }
        $importe = static fn (float $n): string => $moneda.' '.number_format($n, 2, ',', '.');

        if (abs($coefAnterior - $coefNuevo) < 0.000001) {
            return sprintf(
                '%s por unidad de insumo (última compra %s ÷ %s). No cambia.',
                $importe($precio / $coefNuevo),
                $importe($precio),
                self::numero($coefNuevo),
            );
        }

        return sprintf(
            "%s → %s por unidad de insumo (última compra %s ÷ %s y ÷ %s).\nSi esa compra fue con el envase anterior, el costo correcto sale con la próxima recepción.",
            $importe($precio / $coefAnterior),
            $importe($precio / $coefNuevo),
            $importe($precio),
            self::numero($coefAnterior),
            self::numero($coefNuevo),
        );
    }

    private static function textoArticulo(?Articulo $articulo): string
    {
        return $articulo === null
            ? 'sin insumo'
            : trim($articulo->sku.' '.$articulo->descripcion);
    }

    private static function valorLegible(string $campo, string $valor): string
    {
        if ($valor === '') {
            return 'vacío';
        }
        if ($campo === 'unidadmedida_id' || $campo === 'unidadmedida_compra_id') {
            self::$unidades ??= DB::table('unidadmedida')->pluck('abreviatura', 'id')
                ->map(static fn ($v): string => trim((string) $v))
                ->all();

            return self::$unidades[(int) $valor] ?? '#'.$valor;
        }

        return is_numeric($valor) && $campo !== 'skualternativo' ? self::numero((float) $valor) : $valor;
    }

    private static function normalizar(string $campo, mixed $valor): string
    {
        $texto = trim((string) $valor);
        if ($texto === '' || $texto === '0') {
            return '';
        }
        // Un SKU es texto: «0689» no se toca.
        if ($campo === 'skualternativo' || ! is_numeric($texto)) {
            return $texto;
        }
        $numero = rtrim(rtrim(number_format((float) $texto, 6, '.', ''), '0'), '.');

        return $numero === '0' || $numero === '-0' ? '' : $numero;
    }

    private static function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 6, ',', '.'), '0'), ',');
    }
}
