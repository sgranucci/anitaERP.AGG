<?php

namespace App\Services\Compras;

use App\Models\Compras\Ordencompra;
use App\Models\Compras\Ordencompra_Articulo;
use App\Models\Compras\Ordencompra_Articulo_Precio_Historia;
use App\Models\Compras\Ordencompra_Historia;
use App\Models\Stock\Recepcion_Proveedor;
use App\Models\Stock\Recepcion_Proveedor_Articulo;
use App\Support\Compras\OrdencompraArticuloPrecioHistoriaOrigen;
use App\Support\Compras\OrdencompraPrecioCambioSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class OrdencompraArticuloPrecioHistoriaService
{
    public function registrar(
        Ordencompra_Articulo $ocArt,
        float $precioAnterior,
        float $precioNuevo,
        ?Recepcion_Proveedor $recepcion,
        ?Recepcion_Proveedor_Articulo $linea,
        string $origen,
        ?string $comentario = null,
        ?int $usuarioId = null,
    ): Ordencompra_Articulo_Precio_Historia {
        $comentarioFinal = trim((string) ($comentario ?? ''));
        if ($comentarioFinal === '' && $linea !== null) {
            $comentarioFinal = trim((string) ($linea->comentario_precio ?? ''));
        }

        return Ordencompra_Articulo_Precio_Historia::create([
            'ordencompra_id' => (int) $ocArt->ordencompra_id,
            'ordencompra_articulo_id' => (int) $ocArt->id,
            'articulo_id' => (int) ($ocArt->articulo_id ?? 0) ?: null,
            'precio_anterior' => $precioAnterior,
            'precio_nuevo' => $precioNuevo,
            'recepcion_proveedor_id' => $recepcion !== null ? (int) $recepcion->id : null,
            'recepcion_proveedor_articulo_id' => $linea !== null ? (int) $linea->id : null,
            'origen' => $origen,
            'comentario' => $comentarioFinal !== '' ? $comentarioFinal : null,
            'usuario_id' => $this->resolverUsuarioId($usuarioId, $recepcion),
            'fecha' => Carbon::now(),
        ]);
    }

    public function registrarEdicionOc(
        Ordencompra_Articulo $ocArt,
        float $precioAnterior,
        float $precioNuevo,
        ?int $usuarioId = null,
    ): ?Ordencompra_Articulo_Precio_Historia {
        if (abs($precioAnterior - $precioNuevo) <= 0.00005) {
            return null;
        }

        return $this->registrar(
            $ocArt,
            $precioAnterior,
            $precioNuevo,
            null,
            null,
            OrdencompraArticuloPrecioHistoriaOrigen::EDICION_OC,
            'Cambio de precio al guardar la orden de compra',
            $usuarioId,
        );
    }

    /**
     * @param  list<array{sku: string, precio_anterior: float, precio_nuevo: float}>  $cambios
     */
    public function registrarResumenLegajo(
        Ordencompra $oc,
        Recepcion_Proveedor $recepcion,
        array $cambios,
        string $origen,
        ?int $usuarioId = null,
    ): void {
        if ($cambios === []) {
            return;
        }

        $sectorId = (int) ($oc->sector_legajocompra_id ?? 0);
        if ($sectorId <= 0) {
            return;
        }

        $lineasLeyenda = [];
        foreach ($cambios as $cambio) {
            $lineasLeyenda[] = sprintf(
                '%s: %s → %s',
                $cambio['sku'],
                $this->formatearPrecio($cambio['precio_anterior']),
                $this->formatearPrecio($cambio['precio_nuevo'])
            );
        }

        $docRecepcion = $this->documentoRecepcion($recepcion);
        $origenEtiqueta = OrdencompraArticuloPrecioHistoriaOrigen::etiqueta($origen);

        Ordencompra_Historia::create([
            'ordencompra_id' => (int) $oc->id,
            'sector_legajocompra_id' => $sectorId,
            'fecha' => Carbon::now(),
            'observacion' => 'Actualización de precio desde recepción ('.$origenEtiqueta.')',
            'leyenda' => $docRecepcion.': '.implode('; ', $lineasLeyenda),
            'creousuario_id' => $this->resolverUsuarioId($usuarioId, $recepcion),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listarPorOrdencompra(int $ordencompraId): array
    {
        $filas = Ordencompra_Articulo_Precio_Historia::query()
            ->where('ordencompra_id', $ordencompraId)
            ->with([
                'articulos:id,sku,descripcion',
                'usuarios:id,nombre',
                'recepcion_proveedores:id,numerorecepcion,anita_tipo,anita_letra,anita_sucursal,anita_nro,tipo',
            ])
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();

        $items = [];
        foreach ($filas as $fila) {
            $rec = $fila->recepcion_proveedores;
            $items[] = [
                'id' => (int) $fila->id,
                'ordencompra_articulo_id' => (int) $fila->ordencompra_articulo_id,
                'fecha' => $fila->fecha?->format('Y-m-d H:i:s'),
                'sku' => $fila->articulos?->sku,
                'descripcion' => $fila->articulos?->descripcion,
                'precio_anterior' => (float) $fila->precio_anterior,
                'precio_nuevo' => (float) $fila->precio_nuevo,
                'origen' => (string) $fila->origen,
                'origen_etiqueta' => OrdencompraArticuloPrecioHistoriaOrigen::etiqueta((string) $fila->origen),
                'comentario' => $fila->comentario,
                'usuario' => $fila->usuarios?->nombre,
                'recepcion_id' => $rec ? (int) $rec->id : null,
                'recepcion_documento' => $rec ? $this->documentoRecepcion($rec) : null,
                'recepcion_url' => $rec ? route('editar_recepcion_proveedor', ['id' => $rec->id]) : null,
            ];
        }

        foreach (OrdencompraPrecioCambioSupport::cambiosAuditoriaPorOrdencompra($ordencompraId) as $cambio) {
            if ($this->cambioAuditoriaYaEnHistoria($cambio, $items)) {
                continue;
            }
            $items[] = [
                'id' => 0,
                'ordencompra_articulo_id' => (int) $cambio['ordencompra_articulo_id'],
                'fecha' => $cambio['fecha'],
                'sku' => $cambio['sku'],
                'descripcion' => $cambio['descripcion'],
                'precio_anterior' => (float) $cambio['precio_anterior'],
                'precio_nuevo' => (float) $cambio['precio_nuevo'],
                'origen' => OrdencompraArticuloPrecioHistoriaOrigen::EDICION_OC,
                'origen_etiqueta' => OrdencompraArticuloPrecioHistoriaOrigen::etiqueta(
                    OrdencompraArticuloPrecioHistoriaOrigen::EDICION_OC
                ),
                'comentario' => 'Cambio de precio al guardar la orden de compra',
                'usuario' => $cambio['usuario'],
                'recepcion_id' => null,
                'recepcion_documento' => null,
                'recepcion_url' => null,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            $cmp = strcmp((string) ($b['fecha'] ?? ''), (string) ($a['fecha'] ?? ''));
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) ($a['sku'] ?? ''), (string) ($b['sku'] ?? ''));
        });

        return $items;
    }

    /**
     * @param  array{ordencompra_articulo_id: int, precio_anterior: float, precio_nuevo: float, fecha: string}  $cambio
     * @param  list<array<string, mixed>>  $historia
     */
    private function cambioAuditoriaYaEnHistoria(array $cambio, array $historia): bool
    {
        $lineaId = (int) $cambio['ordencompra_articulo_id'];
        $fechaCambio = strtotime((string) $cambio['fecha']) ?: 0;
        foreach ($historia as $fila) {
            if ((int) ($fila['ordencompra_articulo_id'] ?? 0) !== $lineaId) {
                continue;
            }
            if (! OrdencompraPrecioCambioSupport::mismoPrecioGrabado(
                (float) ($fila['precio_anterior'] ?? 0),
                (float) $cambio['precio_anterior']
            )) {
                continue;
            }
            if (! OrdencompraPrecioCambioSupport::mismoPrecioGrabado(
                (float) ($fila['precio_nuevo'] ?? 0),
                (float) $cambio['precio_nuevo']
            )) {
                continue;
            }
            $fechaHist = strtotime((string) ($fila['fecha'] ?? '')) ?: 0;
            if ($fechaCambio === 0 || $fechaHist === 0 || abs($fechaCambio - $fechaHist) <= 300) {
                return true;
            }
        }

        return false;
    }

    private function resolverUsuarioId(?int $usuarioId, ?Recepcion_Proveedor $recepcion): int
    {
        if ($usuarioId !== null && $usuarioId > 0) {
            return $usuarioId;
        }

        $authId = Auth::id();
        if ($authId) {
            return (int) $authId;
        }

        return (int) ($recepcion?->creousuario_id ?? 1);
    }

    private function documentoRecepcion(Recepcion_Proveedor $rec): string
    {
        $prefijo = $rec->tipo === Recepcion_Proveedor::TIPO_DEVOLUCION ? 'DEV' : 'COM';

        if ($rec->anita_tipo && $rec->anita_sucursal && $rec->anita_nro) {
            return sprintf(
                '%s %s %c %d-%d',
                $prefijo,
                $rec->anita_tipo,
                $rec->anita_letra ?? ' ',
                $rec->anita_sucursal,
                $rec->anita_nro
            );
        }

        $nro = $rec->numerorecepcion ?: $rec->id;

        return $prefijo.' #'.$nro;
    }

    private function formatearPrecio(float $valor): string
    {
        return number_format($valor, 4, ',', '.');
    }
}
