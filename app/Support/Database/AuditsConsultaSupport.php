<?php

namespace App\Support\Database;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lecturas a `audits` por morph class exacto (usa índice auditable_type + auditable_id).
 *
 * Prohibido en ops/tinker: `WHERE auditable_type LIKE '%CasinoOnline%'` — escanea ~1.4M filas
 * (digest 2026-12-15: varios SELECT >1s). Usar FQCN del modelo.
 */
final class AuditsConsultaSupport
{
    /**
     * @param  class-string<Model>|list<class-string<Model>>  $modelos
     * @return list<string>
     */
    public static function morphTypes(string|array $modelos): array
    {
        $lista = is_array($modelos) ? $modelos : [$modelos];
        $out = [];
        foreach ($lista as $clase) {
            $clase = ltrim((string) $clase, '\\');
            if ($clase === '' || ! class_exists($clase)) {
                continue;
            }
            if (is_subclass_of($clase, Model::class)) {
                /** @var Model $inst */
                $inst = new $clase;
                $out[] = $inst->getMorphClass();
            } else {
                $out[] = $clase;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  class-string<Model>|list<class-string<Model>>  $modelos
     * @return Collection<int, object>
     */
    public static function recientes(
        string|array $modelos,
        ?string $event = null,
        ?string $desdeIso = null,
        int $limit = 50,
    ): Collection {
        $types = self::morphTypes($modelos);
        if ($types === []) {
            return collect();
        }

        $q = DB::table('audits')
            ->select(['id', 'auditable_type', 'auditable_id', 'event', 'user_id', 'created_at', 'old_values', 'new_values'])
            ->whereIn('auditable_type', $types)
            ->orderByDesc('created_at')
            ->limit(max(1, min(500, $limit)));

        if ($event !== null && $event !== '') {
            $q->where('event', $event);
        }
        if ($desdeIso !== null && $desdeIso !== '') {
            $q->where('created_at', '>=', $desdeIso);
        }

        return $q->get();
    }

    /**
     * @param  class-string<Model>  $modelo
     * @param  list<int>  $ids
     * @return Collection<int, object>
     */
    public static function porIds(string $modelo, array $ids, ?string $event = null, int $limit = 100): Collection
    {
        $types = self::morphTypes($modelo);
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0));
        if ($types === [] || $ids === []) {
            return collect();
        }

        $q = DB::table('audits')
            ->select(['id', 'auditable_type', 'auditable_id', 'event', 'user_id', 'created_at', 'old_values', 'new_values'])
            ->where('auditable_type', $types[0])
            ->whereIn('auditable_id', $ids)
            ->orderByDesc('created_at')
            ->limit(max(1, min(500, $limit)));

        if ($event !== null && $event !== '') {
            $q->where('event', $event);
        }

        return $q->get();
    }

    /**
     * Un documento: morph class exacto + id. Evita `auditable_type LIKE '%Venta%'`.
     *
     * @param  class-string<Model>  $modelo
     * @return Collection<int, object>
     */
    public static function porId(string $modelo, int $id, ?string $event = null, int $limit = 50): Collection
    {
        return self::porIds($modelo, [$id], $event, $limit);
    }
}
