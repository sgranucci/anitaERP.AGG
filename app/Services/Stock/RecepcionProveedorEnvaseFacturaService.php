<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Models\Configuracion\ModuloAvisoTipo;
use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Proveedor;
use App\Models\Stock\Recepcion_Proveedor;
use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Compras\PrecargaFacturaScanPathResolver;
use App\Support\Stock\ArticuloCambioEnvaseSupport;
use App\Support\Stock\FacturaEnvaseLectorSupport;
use App\Support\Stock\RecepcionProveedorEstados;
use App\Support\Stock\RecepcionProveedorOcr\RecepcionProveedorOcrTextoExtractor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Compara el envase que declara la factura del proveedor («6X500», «CAJA X 48») con el coeficiente
 * de los artículos recibidos que alimentan un insumo. Detecta el cambio de pack que nadie cargó.
 */
final class RecepcionProveedorEnvaseFacturaService
{
    public const AVISO_MODULO = 'stock';

    public const AVISO_CODIGO = 'recepcion_proveedor_envase_factura';

    /** Respaldo si el aviso no tiene cargado «No repetir la misma diferencia por (días)». */
    private const DIAS_SIN_REPETIR = 30;

    public function __construct(
        private readonly ModuloAvisoService $avisos,
        private readonly PrecargaFacturaScanPathResolver $rutas,
        private readonly RecepcionProveedorOcrTextoExtractor $ocr,
    ) {}

    /** @return bool false si este worker no conoce el handler del aviso y conviene reintentar más tarde */
    public function revisarYAvisar(int $precargaId, int $recepcionId): bool
    {
        $tipo = ModuloAvisoTipo::query()
            ->where('modulo', self::AVISO_MODULO)
            ->where('codigo', self::AVISO_CODIGO)
            ->where('activo', true)
            ->first();
        // Sin destinatarios no se gasta el OCR (instalaciones que no usan el aviso).
        if ($tipo === null || ! $tipo->destinatarios()->where('activo', true)->exists()) {
            return true;
        }

        // Un worker levantado antes del deploy no conoce el handler: no dar la factura por revisada.
        if (! isset(config('modulo_aviso.handlers', [])[self::AVISO_MODULO.'.'.self::AVISO_CODIGO])) {
            return false;
        }

        $dias = $tipo->parametro_dias !== null ? (int) $tipo->parametro_dias : self::DIAS_SIN_REPETIR;
        // Compras puede rearmar la asignación varias veces: la misma factura se lee una sola vez.
        $claveLeida = 'envase_factura:leida:'.$precargaId.':'.$recepcionId;
        if (Cache::has($claveLeida)) {
            return true;
        }

        $nuevas = [];
        foreach ($this->diferencias($precargaId, $recepcionId) as $d) {
            $clave = implode(':', ['envase_factura:avisada', $d['proveedor_id'], $d['articulo_id'], $d['unidades'], $d['coeficiente']]);
            if ($dias === 0 || Cache::add($clave, $recepcionId, now()->addDays($dias))) {
                $nuevas[] = $d;
            }
        }
        Cache::put($claveLeida, true, now()->addDays(max(1, $dias)));
        if ($nuevas === []) {
            return true;
        }

        $this->avisos->enviar(self::AVISO_MODULO, self::AVISO_CODIGO, $recepcionId, [
            'factura' => $this->numeroFactura($precargaId),
            'cantidad_diferencias' => count($nuevas),
            'diferencias' => implode("\n\n", array_column($nuevas, 'texto')),
        ]);

        return true;
    }

    /**
     * @return list<array{articulo_id: int, proveedor_id: int, unidades: int, coeficiente: float, texto: string}>
     */
    public function diferencias(int $precargaId, int $recepcionId, ?string $textoFactura = null): array
    {
        $recepcion = Recepcion_Proveedor::query()
            ->where('estado', RecepcionProveedorEstados::CONFIRMADA)
            ->where('tipo', Recepcion_Proveedor::TIPO_RECEPCION)
            ->find($recepcionId, ['id', 'empresa_id', 'proveedor_id']);
        if ($recepcion === null) {
            return [];
        }

        $lineas = DB::table('recepcion_proveedor_articulo')
            ->where('recepcion_proveedor_id', $recepcionId)
            ->where('cantidad', '>', 0)
            ->orderBy('id')
            ->get(['articulo_id', 'precio', 'moneda_id', 'coeficienteconversion'])
            ->unique('articulo_id')
            ->keyBy('articulo_id');
        // Con coeficiente 1 el artículo se compra en su propia unidad: el envase no interviene en el costo.
        $articulos = Articulo::query()
            ->whereIn('id', $lineas->keys())
            ->where('coeficienteconversion', '>', 1)
            ->get(['id', 'sku', 'descripcion', 'empresa_id', 'skualternativo', 'coeficienteconversion']);

        $candidatos = [];
        foreach ($articulos as $articulo) {
            $insumo = ArticuloCambioEnvaseSupport::insumoPorSkuAlternativo(
                (int) $articulo->id,
                (int) ($articulo->empresa_id ?? 0) ?: null,
                (string) ($articulo->skualternativo ?? ''),
            );
            if ($insumo !== null) {
                $candidatos[] = [$articulo, $insumo];
            }
        }
        if ($candidatos === []) {
            return [];
        }

        $textoFactura ??= $this->leerFactura($precargaId);
        $codigos = Articulo_Proveedor::query()
            ->where('proveedor_id', (int) $recepcion->proveedor_id)
            ->whereIn('articulo_id', array_map(static fn (array $c): int => (int) $c[0]->id, $candidatos))
            ->get(['articulo_id', 'codigo_articulo_proveedor'])
            ->groupBy('articulo_id');

        $diferencias = [];
        foreach ($candidatos as [$articulo, $insumo]) {
            $linea = $lineas[(int) $articulo->id];
            $hallado = FacturaEnvaseLectorSupport::buscar(
                $textoFactura,
                ($codigos[(int) $articulo->id] ?? collect())->pluck('codigo_articulo_proveedor')->map(fn ($c) => (string) $c)->all(),
                (string) $articulo->descripcion,
                (float) $linea->precio,
            );
            if ($hallado === null) {
                continue;
            }
            $coef = (float) $articulo->coeficienteconversion;
            $coefLinea = max(1.0, (float) ($linea->coeficienteconversion ?? 1));
            // La línea pudo recibirse en bultos: vale que el envase coincida con cualquiera de los niveles.
            foreach ([$coef, $coefLinea, $coef * $coefLinea] as $valido) {
                if (abs($valido - $hallado['unidades']) < 0.001) {
                    continue 2;
                }
            }

            $diferencias[] = [
                'articulo_id' => (int) $articulo->id,
                'proveedor_id' => (int) $recepcion->proveedor_id,
                'unidades' => $hallado['unidades'],
                'coeficiente' => $coef,
                'texto' => $this->texto($articulo, $insumo, $linea, $hallado, $coef * $coefLinea),
            ];
        }

        return $diferencias;
    }

    private function leerFactura(int $precargaId): string
    {
        $precarga = Precarga_Comprobante_Proveedor::query()->findOrFail($precargaId);
        $ruta = $this->rutas->resolve((string) $precarga->rutaalmacenamiento);
        if ($ruta === null) {
            throw new \RuntimeException('No se encontró el PDF de la factura.');
        }

        return $this->ocr->extraer($ruta);
    }

    /**
     * @param  array{unidades: int, renglon: string, por: string}  $hallado
     */
    private function texto(Articulo $articulo, Articulo $insumo, object $linea, array $hallado, float $coefActual): string
    {
        $partes = [
            trim($articulo->sku.' '.$articulo->descripcion),
            sprintf('Factura: %d por envase («%s»)', $hallado['unidades'], mb_strimwidth($hallado['renglon'], 0, 90, '…')),
            'Coeficiente cargado en el artículo: '.$this->numero((float) $articulo->coeficienteconversion),
            'Insumo: '.trim($insumo->sku.' '.$insumo->descripcion),
        ];

        $precio = (float) $linea->precio;
        if ($precio > 0) {
            $moneda = '$';
            if ((int) ($linea->moneda_id ?? 1) > 1) {
                $moneda = trim((string) DB::table('moneda')->where('id', (int) $linea->moneda_id)->value('abreviatura')) ?: '$';
            }
            $partes[] = sprintf(
                'Costo por unidad de insumo: hoy %s %s; con el envase de la factura %s %s',
                $moneda,
                number_format($precio / $coefActual, 2, ',', '.'),
                $moneda,
                number_format($precio / $hallado['unidades'], 2, ',', '.'),
            );
        }

        $partes[] = 'Recetas que lo usan: '.count(ArticuloCambioEnvaseSupport::recetasDeInsumos([(int) $insumo->id]));

        return implode("\n", $partes);
    }

    private function numeroFactura(int $precargaId): string
    {
        $p = Precarga_Comprobante_Proveedor::query()->find($precargaId, ['id', 'letra', 'sucursal', 'numerocomprobante']);

        return $p === null ? '' : trim(sprintf('%s %05d-%08d', $p->letra, (int) $p->sucursal, (int) $p->numerocomprobante));
    }

    private function numero(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }
}
