<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Proveedor;
use App\Services\Configuracion\ModuloAvisoService;
use App\Support\Stock\ArticuloCambioEnvaseSupport;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Junta los cambios de envase de un pedido web y manda un solo aviso por artículo al terminar.
 * Compara contra lo que quedó en la base: si el guardado se deshizo, no avisa.
 */
final class ArticuloCambioEnvaseAvisoService
{
    public const AVISO_MODULO = 'stock';

    public const AVISO_CODIGO = 'articulo_cambio_envase';

    /** Una importación masiva no manda cientos de correos: el resto sale en el control diario de costos. */
    private const MAX_AVISOS_POR_PEDIDO = 20;

    /** @var array<int, array<string, mixed>> articulo_id => valores originales */
    private array $articulos = [];

    /** @var array<int, array{articulo_id: int, original: array<string, mixed>}> */
    private array $proveedores = [];

    private bool $programado = false;

    public function __construct(
        private readonly Application $app,
        private readonly ModuloAvisoService $avisos,
    ) {}

    public function registrarArticulo(Articulo $articulo): void
    {
        if (! $articulo->wasChanged(ArticuloCambioEnvaseSupport::CAMPOS_ARTICULO)) {
            return;
        }
        // Si se guarda dos veces en el mismo pedido, vale el primer original.
        $this->articulos[(int) $articulo->id] ??= $this->originales($articulo, ArticuloCambioEnvaseSupport::CAMPOS_ARTICULO);
        $this->programar();
    }

    public function registrarProveedor(Articulo_Proveedor $fila): void
    {
        // El renglón pasó a otro artículo: los valores previos son del artículo anterior, no un cambio de envase.
        if ($fila->wasChanged('articulo_id') || ! $fila->wasChanged(ArticuloCambioEnvaseSupport::CAMPOS_PROVEEDOR)) {
            return;
        }
        $this->proveedores[(int) $fila->id] ??= [
            'articulo_id' => (int) $fila->articulo_id,
            'original' => $this->originales($fila, ArticuloCambioEnvaseSupport::CAMPOS_PROVEEDOR),
        ];
        $this->programar();
    }

    public function despachar(): void
    {
        $articulos = $this->articulos;
        $proveedores = $this->proveedores;
        $this->articulos = [];
        $this->proveedores = [];
        $this->programado = false;

        try {
            $textosProveedor = $this->textosProveedor($proveedores);
            $ids = array_values(array_unique(array_merge(array_keys($articulos), array_keys($textosProveedor))));
            $enviados = 0;
            foreach (Articulo::query()->whereIn('id', $ids)->get() as $articulo) {
                $id = (int) $articulo->id;
                $cambios = ArticuloCambioEnvaseSupport::cambios(
                    $articulos[$id] ?? [],
                    $articulo->getAttributes(),
                    ArticuloCambioEnvaseSupport::CAMPOS_ARTICULO,
                );
                $textos = $textosProveedor[$id] ?? [];
                if ($cambios === [] && $textos === []) {
                    continue;
                }
                $ficha = ArticuloCambioEnvaseSupport::ficha($articulo, $cambios, $textos);
                if ($ficha === null) {
                    continue;
                }
                if ($enviados >= self::MAX_AVISOS_POR_PEDIDO) {
                    Log::warning('articulo_cambio_envase.tope', ['articulos' => count($ids), 'enviados' => $enviados]);
                    break;
                }
                $this->avisos->enviar(self::AVISO_MODULO, self::AVISO_CODIGO, $id, $ficha);
                $enviados++;
            }
        } catch (Throwable $e) {
            Log::warning('articulo_cambio_envase.aviso', ['error' => $e->getMessage()]);
        }
    }

    private function programar(): void
    {
        if ($this->programado) {
            return;
        }
        $this->programado = true;
        $this->app->terminating(fn () => $this->despachar());
    }

    /**
     * @param  array<int, array{articulo_id: int, original: array<string, mixed>}>  $proveedores
     * @return array<int, list<string>>
     */
    private function textosProveedor(array $proveedores): array
    {
        if ($proveedores === []) {
            return [];
        }

        $textos = [];
        $filas = Articulo_Proveedor::query()->with('proveedores:id,nombre')->whereIn('id', array_keys($proveedores))->get();
        foreach ($filas as $fila) {
            $cambios = ArticuloCambioEnvaseSupport::sinCargaInicial(ArticuloCambioEnvaseSupport::cambios(
                $proveedores[(int) $fila->id]['original'],
                $fila->getAttributes(),
                ArticuloCambioEnvaseSupport::CAMPOS_PROVEEDOR,
            ));
            if ($cambios === []) {
                continue;
            }
            $nombre = trim((string) optional($fila->proveedores)->nombre);
            $textos[(int) $fila->articulo_id] = array_merge(
                $textos[(int) $fila->articulo_id] ?? [],
                ArticuloCambioEnvaseSupport::textosCambios($cambios, $nombre !== '' ? ' ('.$nombre.')' : ''),
            );
        }

        return $textos;
    }

    /**
     * @param  list<string>  $campos
     * @return array<string, mixed>
     */
    private function originales(Articulo|Articulo_Proveedor $modelo, array $campos): array
    {
        $originales = [];
        foreach ($campos as $campo) {
            $originales[$campo] = $modelo->getRawOriginal($campo);
        }

        return $originales;
    }
}
