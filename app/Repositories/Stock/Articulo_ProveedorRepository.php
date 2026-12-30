<?php

namespace App\Repositories\Stock;

use App\Models\Stock\Articulo;
use App\Models\Stock\Articulo_Proveedor;
use App\Support\Compras\ArticuloProveedorCodigoSyncSupport;
use App\Support\Stock\ArticuloProveedorCodigoEnUsoSupport;
use App\Support\Stock\RecepcionProveedorConversionSupport;
use InvalidArgumentException;

class Articulo_ProveedorRepository implements Articulo_ProveedorRepositoryInterface
{
    protected $model;

    public function __construct(Articulo_Proveedor $model)
    {
        $this->model = $model;
    }

    public function syncFromRequest(array $data, int $articuloId): void
    {
        $preferidoProveedorId = isset($data['ap_preferido_proveedor_id']) && $data['ap_preferido_proveedor_id'] !== ''
            ? (int) $data['ap_preferido_proveedor_id']
            : null;

        if (! isset($data['ap_proveedor_ids']) || ! is_array($data['ap_proveedor_ids'])) {
            $this->model->where('articulo_id', $articuloId)->delete();

            return;
        }

        self::validarCodigosProveedorUnicosEnRequest(
            $data['ap_proveedor_ids'] ?? [],
            $data['ap_codigos_articulo_proveedor'] ?? []
        );

        $enUso = ArticuloProveedorCodigoEnUsoSupport::revisar($data, $articuloId);
        foreach ($enUso as $fila) {
            if (! $fila['heredado']) {
                throw new InvalidArgumentException($fila['mensaje']);
            }
        }

        $n = count($data['ap_proveedor_ids']);
        $idsGuardados = [];

        for ($i = 0; $i < $n; $i++) {
            $proveedorId = $data['ap_proveedor_ids'][$i] ?? null;
            $lineaIdRaw = $data['ap_linea_ids'][$i] ?? null;

            if ($proveedorId === null || $proveedorId === '') {
                if ($lineaIdRaw !== null && $lineaIdRaw !== '') {
                    $this->model->where('id', (int) $lineaIdRaw)
                        ->where('articulo_id', $articuloId)
                        ->delete();
                }

                continue;
            }

            $coef = (float) ($data['ap_coeficientes_conversion'][$i] ?? 1);
            if ($coef <= 0) {
                $coef = 1;
            }

            $activo = ($data['ap_activos'][$i] ?? '1') === '1' || ($data['ap_activos'][$i] ?? 1) === 1;
            $proveedorIdInt = (int) $proveedorId;
            $umCompraId = ! empty($data['ap_unidadmedida_compra_ids'][$i]) ? (int) $data['ap_unidadmedida_compra_ids'][$i] : null;
            $umArticuloId = (int) (Articulo::query()->whereKey($articuloId)->value('unidadmedida_id') ?? 0);
            $coef = RecepcionProveedorConversionSupport::normalizarCoeficienteMismaUm(
                $coef,
                $umCompraId,
                $umArticuloId > 0 ? $umArticuloId : null,
            );

            $payload = [
                'articulo_id' => $articuloId,
                'proveedor_id' => $proveedorIdInt,
                'nombre_articulo_proveedor' => substr((string) ($data['ap_nombres_articulo_proveedor'][$i] ?? ''), 0, 255) ?: null,
                'codigobarra' => substr((string) ($data['ap_codigosbarra'][$i] ?? ''), 0, 50) ?: null,
                'codigo_articulo_proveedor' => substr((string) ($data['ap_codigos_articulo_proveedor'][$i] ?? ''), 0, 100) ?: null,
                'unidadmedida_compra_id' => $umCompraId,
                'coeficiente_conversion' => $coef,
                'activo' => $activo,
                'preferido' => $preferidoProveedorId !== null && $preferidoProveedorId === $proveedorIdInt,
            ];

            if (isset($enUso[$i])) {
                // Código repetido en la lista de precios: el artículo conserva el proveedor, sin sacarle el código al otro.
                $payload['codigo_articulo_proveedor'] = null;
                $esNuevo = $lineaIdRaw === null || $lineaIdRaw === '';
                if ($esNuevo && $this->proveedorTieneOtroRenglon($data, $enUso, $i)) {
                    continue;
                }
            }

            $lineaId = $lineaIdRaw;
            $codigo = $payload['codigo_articulo_proveedor'];

            if ($lineaId !== null && $lineaId !== '') {
                // Por instancia: el update del Query Builder no deja auditoría ni dispara el aviso de cambio de envase.
                $this->model->newQuery()
                    ->where('id', (int) $lineaId)
                    ->where('articulo_id', $articuloId)
                    ->first()
                    ?->update($payload);
                $idsGuardados[] = (int) $lineaId;
            } elseif ($codigo !== null && $codigo !== '') {
                $existente = $this->model->query()
                    ->where('proveedor_id', $proveedorIdInt)
                    ->where('codigo_articulo_proveedor', $codigo)
                    ->where('articulo_id', $articuloId)
                    ->first();

                if ($existente !== null) {
                    $existente->update($payload);
                    $idsGuardados[] = (int) $existente->id;
                } else {
                    $row = $this->model->create($payload);
                    $idsGuardados[] = (int) $row->id;
                }
            } else {
                $row = $this->model->create($payload);
                $idsGuardados[] = (int) $row->id;
            }

            ArticuloProveedorCodigoSyncSupport::desdeCatalogo(
                $articuloId,
                $proveedorIdInt,
                $payload['codigo_articulo_proveedor']
            );
        }

        if ($idsGuardados !== []) {
            $this->model->where('articulo_id', $articuloId)
                ->whereNotIn('id', $idsGuardados)
                ->delete();
        } else {
            $this->model->where('articulo_id', $articuloId)->delete();
        }

        if ($preferidoProveedorId === null && $idsGuardados !== []) {
            $this->model->where('articulo_id', $articuloId)->update(['preferido' => false]);
        }
    }

    /**
     * El renglón sin código solo hace falta si el proveedor no queda ya cargado en el artículo.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $enUso
     */
    private function proveedorTieneOtroRenglon(array $data, array $enUso, int $indice): bool
    {
        foreach ($data['ap_proveedor_ids'] as $j => $proveedorId) {
            if ($j === $indice || (int) $proveedorId !== (int) $data['ap_proveedor_ids'][$indice]) {
                continue;
            }
            if (! isset($enUso[$j]) || $j < $indice || ! empty($data['ap_linea_ids'][$j])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, mixed>  $proveedorIds
     * @param  array<int, mixed>  $codigosArticuloProveedor
     */
    public static function validarCodigosProveedorUnicosEnRequest(array $proveedorIds, array $codigosArticuloProveedor): void
    {
        $vistos = [];

        foreach ($proveedorIds as $i => $proveedorId) {
            if ($proveedorId === null || $proveedorId === '') {
                continue;
            }

            $provId = (int) $proveedorId;
            if ($provId <= 0) {
                continue;
            }

            $codigo = trim((string) ($codigosArticuloProveedor[$i] ?? ''));
            if ($codigo === '') {
                continue;
            }

            $clave = $provId.'|'.$codigo;
            if (isset($vistos[$clave])) {
                throw new InvalidArgumentException(
                    'El código de artículo proveedor "'.$codigo.'" está repetido para el mismo proveedor en la solapa Proveedores.'
                );
            }

            $vistos[$clave] = true;
        }
    }

    /**
     * @deprecated Use validarCodigosProveedorUnicosEnRequest
     * @param  array<int, mixed>  $proveedorIds
     */
    public static function validarProveedoresUnicosEnRequest(array $proveedorIds): void
    {
        self::validarCodigosProveedorUnicosEnRequest($proveedorIds, []);
    }
}
