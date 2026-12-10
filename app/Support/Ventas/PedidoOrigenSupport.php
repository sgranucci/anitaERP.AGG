<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Pedido;
use App\Support\Configuracion\EntornoEmpresaSupport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sistema donde nació un pedido El Bierzo: ERP (ABM) o ANITA (import del sistema viejo).
 *
 * Un pedido del viejo se modifica en el viejo. En el ERP solo se cambian reparto,
 * fecha de entrega y cajas reales, y se empujan a Anita campo a campo.
 *
 * Fuente: pedido.origen; si está vacío, la primera auditoría de alta (URL del ABM
 * = ERP; import, consola o sin auditoría = ANITA).
 */
final class PedidoOrigenSupport
{
    public const ERP = 'ERP';

    public const ANITA = 'ANITA';

    /** @var array<int, string> */
    private static array $cache = [];

    public static function esDeAnita(Pedido|int $pedido): bool
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return false;
        }

        return self::origen($pedido) === self::ANITA;
    }

    /**
     * Fila del index (objeto/array con origen o id) sin N+1 de auditoría.
     */
    public static function esDeAnitaEnListado(mixed $pedido): bool
    {
        if (! EntornoEmpresaSupport::esElBierzo()) {
            return false;
        }

        $origen = '';
        if (is_array($pedido)) {
            $origen = (string) ($pedido['origen'] ?? '');
        } elseif (is_object($pedido)) {
            $origen = (string) ($pedido->origen ?? '');
        }
        $origen = strtoupper(trim($origen));
        if ($origen === self::ANITA || $origen === self::ERP) {
            return $origen === self::ANITA;
        }

        $id = 0;
        if (is_array($pedido)) {
            $id = (int) ($pedido['id'] ?? 0);
        } elseif (is_object($pedido)) {
            $id = (int) ($pedido->id ?? 0);
        }

        return $id > 0 && self::esDeAnita($id);
    }

    public static function origen(Pedido|int $pedido): string
    {
        $id = $pedido instanceof Pedido ? (int) $pedido->id : (int) $pedido;
        if ($id <= 0) {
            return self::ERP;
        }

        if ($pedido instanceof Pedido && self::tieneColumna()) {
            $valor = strtoupper(trim((string) ($pedido->origen ?? '')));
            if ($valor === self::ERP || $valor === self::ANITA) {
                return self::$cache[$id] = $valor;
            }
        }

        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }

        $mapa = self::origenes([$id]);

        return $mapa[$id] ?? self::ANITA;
    }

    /**
     * @param  list<int>  $pedidoIds
     * @return array<int, true> pedido_id => true (solo los nacidos en el ERP)
     */
    public static function idsNacidosEnErp(array $pedidoIds): array
    {
        $out = [];
        foreach (self::origenes($pedidoIds) as $id => $origen) {
            if ($origen === self::ERP) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $pedidoIds
     * @return array<int, string> pedido_id => ERP|ANITA
     */
    public static function origenes(array $pedidoIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $pedidoIds), static fn (int $x) => $x > 0)));
        if ($ids === []) {
            return [];
        }

        $out = [];
        $sinColumna = $ids;
        if (self::tieneColumna()) {
            $sinColumna = [];
            $filas = DB::table('pedido')->whereIn('id', $ids)->pluck('origen', 'id');
            foreach ($ids as $id) {
                $valor = strtoupper(trim((string) ($filas[$id] ?? '')));
                if ($valor === self::ERP || $valor === self::ANITA) {
                    $out[$id] = $valor;
                } else {
                    $sinColumna[] = $id;
                }
            }
        }

        if ($sinColumna !== []) {
            foreach (self::origenDesdeAuditoria($sinColumna) as $id => $origen) {
                $out[$id] = $origen;
            }
        }

        foreach ($out as $id => $origen) {
            self::$cache[$id] = $origen;
        }

        return $out;
    }

    /**
     * Las corridas por consola no se auditan: un pedido sin alta auditada vino del import.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function origenDesdeAuditoria(array $ids): array
    {
        $primeraUrl = [];
        $rows = DB::table('audits')
            ->where('auditable_type', Pedido::class)
            ->whereIn('auditable_id', $ids)
            ->where('event', 'created')
            ->orderBy('id')
            ->get(['auditable_id', 'url']);
        foreach ($rows as $row) {
            $id = (int) $row->auditable_id;
            if (! isset($primeraUrl[$id])) {
                $primeraUrl[$id] = (string) ($row->url ?? '');
            }
        }

        $out = [];
        foreach ($ids as $id) {
            $url = $primeraUrl[$id] ?? '';
            $out[$id] = ($url !== '' && ! str_contains($url, 'importar') && str_contains($url, '/ventas/pedido'))
                ? self::ERP
                : self::ANITA;
        }

        return $out;
    }

    private static function tieneColumna(): bool
    {
        static $tiene = null;

        return $tiene ??= Schema::hasColumn('pedido', 'origen');
    }
}
