<?php

declare(strict_types=1);

namespace App\Support\Ventas;

use App\Models\Ventas\Descuentoventa;
use App\Models\Ventas\Venta;
use App\Models\Ventas\Venta_Emision;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Stock\ArticuloSeleccionOperativaSupport;
use Carbon\Carbon;

/**
 * «Copiar artículos de otro comprobante» en la facturación de mostrador.
 * Lista comprobantes de venta (de cualquier cliente) y devuelve los renglones de uno para armar la vista previa.
 */
final class FacturaCopiarItemsSupport
{
    private const LIMITE = 40;

    public function __construct(
        private readonly EmpresaRepositoryInterface $empresaRepository,
    ) {}

    /**
     * @return list<array{id:int,codigo:string,fecha:string,cliente:string,total:float,renglones:int}>
     */
    public function listar(string $consulta, int $clienteId, int $empresaId): array
    {
        // Se listan también las notas de crédito (operación 'C'): sus renglones sirven de plantilla
        // y los importes se copian en valor absoluto.
        $query = Venta::query()
            ->with(['tipotransacciones:id,abreviatura,operacion', 'puntoventas:id,codigo,empresa_id'])
            ->whereExists(static function ($q) {
                $q->selectRaw('1')
                    ->from('venta_emision as ve')
                    ->whereColumn('ve.venta_id', 'venta.id')
                    ->whereNotNull('ve.articulo_id');
            })
            ->withCount(['venta_emisiones as renglones_con_articulo' => static function ($q) {
                $q->whereNotNull('articulo_id');
            }])
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->limit(self::LIMITE);

        $this->aplicarFiltroEmpresa($query, $empresaId);

        if ($clienteId > 0) {
            $query->where('cliente_id', $clienteId);
        }

        $consulta = trim($consulta);
        if ($consulta !== '') {
            $query->where(static function ($q) use ($consulta) {
                $q->where('codigo', 'like', '%'.$consulta.'%')
                    ->orWhere('nombre', 'like', '%'.$consulta.'%')
                    ->orWhere('id', 'like', '%'.$consulta.'%');
                if (ctype_digit($consulta)) {
                    $q->orWhere('numerocomprobante', (int) $consulta);
                }
            });
        }

        $out = [];
        foreach ($query->get() as $venta) {
            $out[] = [
                'id' => (int) $venta->id,
                'codigo' => trim((string) $venta->codigo),
                'fecha' => $this->fecha($venta->fecha),
                'cliente' => trim((string) $venta->nombre),
                'total' => abs((float) ($venta->total ?? 0)),
                'renglones' => (int) ($venta->renglones_con_articulo ?? 0),
            ];
        }

        return $out;
    }

    /**
     * @return array{comprobante:array{id:int,codigo:string,fecha:string,cliente:string,total:float},renglones:list<array<string,mixed>>}|null
     */
    public function renglones(int $ventaId, int $empresaId): ?array
    {
        $query = Venta::query()
            ->with([
                'venta_emisiones' => static fn ($q) => $q->orderBy('numeroitem')->orderBy('id'),
                'venta_emisiones.articulos.unidadesdemedidas',
            ])
            ->whereKey($ventaId);
        $this->aplicarFiltroEmpresa($query, $empresaId);
        $venta = $query->first();
        if (! $venta) {
            return null;
        }

        $descuentos = Descuentoventa::query()->get(['id', 'porcentajedescuento', 'estado']);

        $renglones = [];
        foreach ($venta->venta_emisiones as $em) {
            $renglones[] = $this->renglon($em, $descuentos);
        }

        return [
            'comprobante' => [
                'id' => (int) $venta->id,
                'codigo' => trim((string) $venta->codigo),
                'fecha' => $this->fecha($venta->fecha),
                'cliente' => trim((string) $venta->nombre),
                'total' => abs((float) ($venta->total ?? 0)),
            ],
            'renglones' => $renglones,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Descuentoventa>  $descuentos
     * @return array<string,mixed>
     */
    private function renglon(Venta_Emision $em, $descuentos): array
    {
        $articulo = $em->articulos;
        $detalle = trim((string) ($em->detalle ?? ''));

        $copiable = true;
        $motivo = '';
        if ($articulo === null) {
            $copiable = false;
            $motivo = 'Renglón sin artículo (concepto): no se copia.';
        } elseif (! ArticuloSeleccionOperativaSupport::esSeleccionable($articulo)) {
            $copiable = false;
            $motivo = 'Artículo inactivo.';
        } elseif ((string) $articulo->nofactura === '1') {
            $copiable = false;
            $motivo = 'Artículo no facturable.';
        }

        $descuentoPct = abs((float) ($em->descuento ?? 0));
        $descuentoventaId = null;
        if ($descuentoPct > 0.0001) {
            foreach ($descuentos as $dto) {
                if (strtoupper(trim((string) $dto->estado)) === 'ACTIVO'
                    && abs((float) $dto->porcentajedescuento - $descuentoPct) < 0.006) {
                    $descuentoventaId = (int) $dto->id;
                    break;
                }
            }
        }

        $um = $articulo?->unidadesdemedidas;

        return [
            'emision_id' => (int) $em->id,
            'copiable' => $copiable,
            'motivo' => $motivo,
            'articulo_id' => (int) ($em->articulo_id ?? 0),
            'sku' => trim((string) ($articulo->sku ?? '')),
            'descripcion' => trim((string) ($articulo->descripcion ?? '')) !== '' ? trim((string) $articulo->descripcion) : $detalle,
            'unidadmedida_id' => (int) ($articulo->unidadmedida_id ?? 0),
            'unidadmedida' => trim((string) ($um->abreviatura ?? '')),
            'categoria_id' => (int) ($articulo->categoria_id ?? 0),
            'subcategoria_id' => (int) ($articulo->subcategoria_id ?? 0),
            'cantidad' => abs((float) ($em->cantidad ?? 0)),
            'caja' => abs((float) ($em->caja ?? 0)),
            'pieza' => abs((float) ($em->pieza ?? 0)),
            'precio' => abs((float) ($em->precio ?? 0)),
            'incluyeimpuesto' => (string) ($em->incluyeimpuesto ?? ''),
            'moneda_id' => (int) ($em->moneda_id ?? 0),
            'descuento' => $descuentoPct,
            'descuentoventa_id' => $descuentoventaId,
        ];
    }

    private function fecha(mixed $valor): string
    {
        if ($valor instanceof \DateTimeInterface) {
            return $valor->format('d/m/Y');
        }
        $raw = trim((string) $valor);
        if ($raw === '') {
            return '';
        }
        try {
            return Carbon::parse($raw)->format('d/m/Y');
        } catch (\Throwable $e) {
            return $raw;
        }
    }

    private function aplicarFiltroEmpresa($query, int $empresaId): void
    {
        if ($empresaId > 0 && $this->empresaRepository->empresaIdPermitida($empresaId)) {
            $query->whereHas('puntoventas', static fn ($q) => $q->where('empresa_id', $empresaId));

            return;
        }
        $asignadas = $this->empresaRepository->traeEmpresasAsignadas();
        if (is_array($asignadas) && count($asignadas) > 0) {
            $query->whereHas('puntoventas', static fn ($q) => $q->whereIn('empresa_id', $asignadas));
        }
    }
}
