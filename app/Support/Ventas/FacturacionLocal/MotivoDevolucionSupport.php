<?php

namespace App\Support\Ventas\FacturacionLocal;

use App\Models\Ventas\CambioDevolucionMarketplace;
use App\Models\Ventas\MotivoDevolucion;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class MotivoDevolucionSupport
{
    /**
     * @return list<array{id:int,codigo:string,nombre:string,vuelve_stock:bool}>
     */
    public static function paraPos(): array
    {
        if (! Schema::hasTable('motivo_devolucion')) {
            return [];
        }

        return MotivoDevolucion::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre', 'vuelve_stock'])
            ->map(static function (MotivoDevolucion $motivo) {
                return [
                    'id' => (int) $motivo->id,
                    'codigo' => (string) $motivo->codigo,
                    'nombre' => (string) $motivo->nombre,
                    'vuelve_stock' => (bool) $motivo->vuelve_stock,
                ];
            })
            ->all();
    }

    /**
     * Motivos para NC de mostrador (flag nc_motivo_devolucion_fabrica).
     *
     * @return list<array{id:int,codigo:string,nombre:string,vuelve_stock:bool,deposito_id:int|null,deposito_codigo:string,deposito_nombre:string}>
     */
    public static function paraFabrica(): array
    {
        if (! Schema::hasTable('motivo_devolucion')) {
            return [];
        }

        $tieneDeposito = Schema::hasColumn('motivo_devolucion', 'deposito_id');
        $cols = ['id', 'codigo', 'nombre', 'vuelve_stock'];
        if ($tieneDeposito) {
            $cols[] = 'deposito_id';
        }
        $q = MotivoDevolucion::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('nombre');
        if (Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
            $q->where('aplica_fabrica', true);
        }
        if ($tieneDeposito) {
            $q->with(['deposito:id,codigo,nombre']);
        }

        return $q->get($cols)
            ->map(static function (MotivoDevolucion $motivo) use ($tieneDeposito) {
                $depId = $tieneDeposito ? (int) ($motivo->deposito_id ?? 0) : 0;

                return [
                    'id' => (int) $motivo->id,
                    'codigo' => (string) $motivo->codigo,
                    'nombre' => (string) $motivo->nombre,
                    'vuelve_stock' => (bool) $motivo->vuelve_stock,
                    'deposito_id' => $depId > 0 ? $depId : null,
                    'deposito_codigo' => $tieneDeposito ? (string) ($motivo->deposito->codigo ?? '') : '',
                    'deposito_nombre' => $tieneDeposito ? (string) ($motivo->deposito->nombre ?? '') : '',
                ];
            })
            ->all();
    }

    public static function exigir(int $id): MotivoDevolucion
    {
        $motivo = $id > 0
            ? MotivoDevolucion::query()->where('activo', true)->find($id)
            : null;
        if (! $motivo) {
            throw new InvalidArgumentException('Elegí un motivo de devolución activo.');
        }

        return $motivo;
    }

    public static function exigirFabrica(int $id): MotivoDevolucion
    {
        $motivo = self::exigir($id);
        if (Schema::hasColumn('motivo_devolucion', 'aplica_fabrica') && ! $motivo->aplica_fabrica) {
            throw new InvalidArgumentException('El motivo de devolución no aplica a NC de mostrador.');
        }

        return $motivo;
    }

    /**
     * Motivo para recuperación automática (hueco ARCA): activo, de fábrica si aplica,
     * preferencia sin vuelta a stock (el proceso ya omite movimiento).
     */
    public static function defaultParaRecuperacionArca(bool $soloFabrica = false): ?MotivoDevolucion
    {
        if (! Schema::hasTable('motivo_devolucion')) {
            return null;
        }

        $base = MotivoDevolucion::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('id');
        if ($soloFabrica && Schema::hasColumn('motivo_devolucion', 'aplica_fabrica')) {
            $base->where('aplica_fabrica', true);
        }

        $sinStock = (clone $base)->where('vuelve_stock', false)->first();
        if ($sinStock !== null) {
            return $sinStock;
        }

        return $base->first();
    }

    /**
     * Depósito de reingreso: el del motivo si está configurado; si no, el del formulario (STOCK).
     */
    public static function depositoReingreso(?MotivoDevolucion $motivo, int $depositoFormulario): int
    {
        if ($motivo !== null) {
            $fijo = (int) ($motivo->deposito_id ?? 0);
            if ($fijo > 0) {
                return $fijo;
            }
        }

        return $depositoFormulario > 0 ? $depositoFormulario : 0;
    }

    public static function fijaDeposito(?MotivoDevolucion $motivo): bool
    {
        return $motivo !== null && (int) ($motivo->deposito_id ?? 0) > 0;
    }

    public static function resolverDeCambio(CambioDevolucionMarketplace $cambio): ?MotivoDevolucion
    {
        if (! Schema::hasTable('motivo_devolucion')) {
            return null;
        }

        $id = (int) ($cambio->motivo_devolucion_id ?? 0);
        if ($id > 0) {
            $porId = MotivoDevolucion::query()->where('activo', true)->find($id);
            if ($porId) {
                return $porId;
            }
        }

        $codigo = trim((string) ($cambio->motivo_codigo ?? ''));
        if ($codigo === '') {
            return null;
        }

        return MotivoDevolucion::query()->where('activo', true)->where('codigo', $codigo)->first();
    }

    /**
     * Marca cada línea de NC con la disposición de stock del motivo.
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return list<array<string, mixed>>
     */
    public static function anotarLineas(array $lineas): array
    {
        $out = [];
        foreach ($lineas as $linea) {
            if (! is_array($linea)) {
                continue;
            }
            $motivo = self::exigir((int) ($linea['motivo_devolucion_id'] ?? 0));
            $linea['motivo_devolucion_id'] = (int) $motivo->id;
            $linea['motivo_codigo'] = (string) $motivo->codigo;
            $linea['motivo_nombre'] = (string) $motivo->nombre;
            $linea['vuelve_stock'] = (bool) $motivo->vuelve_stock;
            $linea['omitir_stock'] = ! $motivo->vuelve_stock;
            $out[] = $linea;
        }

        return $out;
    }
}
