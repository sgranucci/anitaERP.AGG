<?php

namespace App\Support\Contable;

use App\Models\Contable\Centrocosto;
use App\Models\Contable\Centrocosto_Grupo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Maestro de grupos de centros de costo.
 * El código canónico coincide con Anita ccosgrupo / ccosto.ccos_grupo.
 * La asignación vive en centrocosto.centrocosto_grupo_id.
 */
class CentrocostoGrupoSupport
{
    public static function tablaLista(): bool
    {
        return Schema::hasTable('centrocosto_grupo');
    }

    public static function columnaAsignacionLista(): bool
    {
        return Schema::hasTable('centrocosto') && Schema::hasColumn('centrocosto', 'centrocosto_grupo_id');
    }

    public static function estructuraNuevaLista(): bool
    {
        return self::tablaLista() && self::columnaAsignacionLista();
    }

    /**
     * Grupo del maestro para cada centro. Sin asignación: codigo vacío.
     *
     * @return array<int, array{grupo_id: int, codigo: string, nombre: string}>
     */
    public static function mapaGrupoPorCentrocostoId(): array
    {
        $out = [];
        if (! Schema::hasTable('centrocosto')) {
            return $out;
        }

        if (self::estructuraNuevaLista()) {
            $filas = DB::table('centrocosto as c')
                ->leftJoin('centrocosto_grupo as g', 'g.id', '=', 'c.centrocosto_grupo_id')
                ->get([
                    'c.id',
                    'c.centrocosto_grupo_id',
                    'g.codigo as grupo_codigo',
                    'g.nombre as grupo_nombre',
                ]);
            foreach ($filas as $fila) {
                $codigo = self::codigoCanonico((string) ($fila->grupo_codigo ?? ''));
                if ($codigo === '0') {
                    $codigo = '';
                }
                $out[(int) $fila->id] = [
                    'grupo_id' => (int) ($fila->centrocosto_grupo_id ?? 0),
                    'codigo' => $codigo,
                    'nombre' => trim((string) ($fila->grupo_nombre ?? '')),
                ];
            }

            return $out;
        }

        foreach (DB::table('centrocosto')->pluck('id') as $id) {
            $out[(int) $id] = ['grupo_id' => 0, 'codigo' => '', 'nombre' => ''];
        }

        return $out;
    }

    /**
     * @param  list<string>  $codigosGrupo
     * @return list<int>
     */
    public static function idsCentrocostoPorCodigosGrupo(array $codigosGrupo): array
    {
        $canonicos = [];
        foreach ($codigosGrupo as $codigo) {
            $canon = self::codigoCanonico((string) $codigo);
            if ($canon !== '' && $canon !== '0') {
                $canonicos[$canon] = $canon;
            }
        }
        if ($canonicos === [] || ! self::estructuraNuevaLista()) {
            return [];
        }

        $idsGrupo = [];
        foreach (Centrocosto_Grupo::query()->get(['id', 'codigo']) as $grupo) {
            if (isset($canonicos[self::codigoCanonico((string) $grupo->codigo)])) {
                $idsGrupo[] = (int) $grupo->id;
            }
        }
        if ($idsGrupo === []) {
            return [];
        }

        return Centrocosto::query()
            ->whereIn('centrocosto_grupo_id', $idsGrupo)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{id: int, codigo: string, nombre: string}|null
     */
    public static function grupoDeCentrocosto(?Centrocosto $centrocosto): ?array
    {
        if ($centrocosto === null) {
            return null;
        }
        $grupoId = (int) ($centrocosto->centrocosto_grupo_id ?? 0);
        if ($grupoId <= 0) {
            return null;
        }
        $grupo = $centrocosto->relationLoaded('grupo')
            ? $centrocosto->grupo
            : self::findPorId($grupoId);
        if ($grupo === null) {
            return null;
        }

        return [
            'id' => (int) $grupo->id,
            'codigo' => self::codigoCanonico((string) $grupo->codigo),
            'nombre' => trim((string) $grupo->nombre),
        ];
    }

    public static function codigoCanonico(?string $codigo): string
    {
        $codigo = trim((string) $codigo);
        if ($codigo === '') {
            return '';
        }

        return MovCcostoListadoFiltros::normalizarGrupo($codigo);
    }

    public static function codigoAnita(?Centrocosto_Grupo $grupo): string
    {
        if ($grupo === null) {
            return '0';
        }
        $codigo = self::codigoCanonico($grupo->codigo);

        return ($codigo === '' || $codigo === '0') ? '0' : $codigo;
    }

    public static function findPorCodigo(?string $codigo): ?Centrocosto_Grupo
    {
        if (! self::tablaLista()) {
            return null;
        }
        $canon = self::codigoCanonico($codigo);
        if ($canon === '' || $canon === '0') {
            return null;
        }

        $exacto = Centrocosto_Grupo::query()->where('codigo', $canon)->first();
        if ($exacto) {
            return $exacto;
        }

        foreach (Centrocosto_Grupo::query()->get(['id', 'codigo', 'nombre']) as $grupo) {
            if (self::codigoCanonico($grupo->codigo) === $canon) {
                return $grupo;
            }
        }

        return null;
    }

    public static function findPorId(int $id): ?Centrocosto_Grupo
    {
        if ($id <= 0 || ! self::tablaLista()) {
            return null;
        }

        return Centrocosto_Grupo::query()->find($id);
    }

    /**
     * @return list<array{id: int, codigo: string, nombre: string, cantidad: int}>
     */
    public static function listarConCantidad(?string $consulta = null): array
    {
        if (! self::tablaLista()) {
            return [];
        }

        $consulta = mb_strtolower(trim((string) $consulta));
        $conteos = [];
        if (self::estructuraNuevaLista()) {
            $conteos = Centrocosto::query()
                ->selectRaw('centrocosto_grupo_id, COUNT(*) as cantidad')
                ->whereNotNull('centrocosto_grupo_id')
                ->groupBy('centrocosto_grupo_id')
                ->pluck('cantidad', 'centrocosto_grupo_id')
                ->all();
        }

        $out = [];
        foreach (Centrocosto_Grupo::query()->orderBy('codigo')->get(['id', 'codigo', 'nombre']) as $grupo) {
            $codigo = self::codigoCanonico($grupo->codigo);
            $nombre = trim((string) $grupo->nombre);
            if ($consulta !== ''
                && ! str_contains(mb_strtolower($codigo), $consulta)
                && ! str_contains(mb_strtolower($nombre), $consulta)) {
                continue;
            }
            $out[] = [
                'id' => (int) $grupo->id,
                'codigo' => $codigo,
                'nombre' => $nombre,
                'cantidad' => (int) ($conteos[$grupo->id] ?? 0),
            ];
        }

        usort($out, static fn (array $a, array $b): int => strnatcasecmp($a['codigo'], $b['codigo']));

        return $out;
    }

    public static function asignarACentrocosto(Centrocosto $centrocosto, ?int $grupoId): void
    {
        $grupo = $grupoId ? self::findPorId($grupoId) : null;
        $payload = [
            'grupo_codigo' => $grupo ? self::codigoCanonico($grupo->codigo) : null,
        ];
        if (self::columnaAsignacionLista()) {
            $payload['centrocosto_grupo_id'] = $grupo?->id;
        }
        $centrocosto->fill($payload);
        $centrocosto->save();
    }

    public static function propagarNombreYCodigo(Centrocosto_Grupo $grupo): void
    {
        if (! Schema::hasTable('centrocosto') || ! Schema::hasColumn('centrocosto', 'grupo_codigo')) {
            return;
        }

        $codigo = self::codigoCanonico($grupo->codigo);
        $query = Centrocosto::query();
        if (self::estructuraNuevaLista()) {
            $query->where('centrocosto_grupo_id', $grupo->id);
        } else {
            return;
        }

        foreach ($query->get() as $cc) {
            $cc->grupo_codigo = $codigo;
            $cc->save();
        }
    }

    /**
     * @return list<array{id: int, codigo: string, nombre: string, grupo_id: int, grupo_codigo: string, grupo_nombre: string}>
     */
    public static function listarCentrosDelGrupo(int $grupoId): array
    {
        if ($grupoId <= 0 || ! self::estructuraNuevaLista()) {
            return [];
        }

        $out = [];
        $centros = Centrocosto::query()
            ->with('grupo')
            ->where('centrocosto_grupo_id', $grupoId)
            ->orderBy('codigo')
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre', 'centrocosto_grupo_id']);
        foreach ($centros as $cc) {
            $out[] = [
                'id' => (int) $cc->id,
                'codigo' => (string) $cc->codigo,
                'nombre' => (string) $cc->nombre,
                'grupo_id' => (int) ($cc->centrocosto_grupo_id ?? 0),
                'grupo_codigo' => (string) ($cc->grupo->codigo ?? ''),
                'grupo_nombre' => (string) ($cc->grupo->nombre ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Asigna al grupo los centros enviados y desasigna los que ya no vienen.
     *
     * @param  list<int|string>  $centrocostoIds
     * @return list<Centrocosto> centros cuyo grupo cambió
     */
    public static function sincronizarCentros(Centrocosto_Grupo $grupo, array $centrocostoIds): array
    {
        if (! self::estructuraNuevaLista()) {
            return [];
        }

        $ids = [];
        foreach ($centrocostoIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        $cambiados = [];
        $actuales = Centrocosto::query()
            ->where('centrocosto_grupo_id', $grupo->id)
            ->get();
        foreach ($actuales as $cc) {
            if (! isset($ids[(int) $cc->id])) {
                self::asignarACentrocosto($cc, null);
                $cambiados[] = $cc->fresh() ?? $cc;
            }
        }

        if ($ids === []) {
            return $cambiados;
        }

        $asignar = Centrocosto::query()->whereIn('id', array_values($ids))->get();
        foreach ($asignar as $cc) {
            if ((int) ($cc->centrocosto_grupo_id ?? 0) !== (int) $grupo->id) {
                self::asignarACentrocosto($cc, (int) $grupo->id);
                $cambiados[] = $cc->fresh() ?? $cc;
            }
        }

        return $cambiados;
    }

    public static function upsertPorCodigo(string $codigo, string $nombre): ?Centrocosto_Grupo
    {
        if (! self::tablaLista()) {
            return null;
        }
        $canon = self::codigoCanonico($codigo);
        if ($canon === '' || $canon === '0') {
            return null;
        }
        $nombre = trim($nombre);
        if ($nombre === '') {
            $nombre = 'Grupo '.$canon;
        }

        $grupo = self::findPorCodigo($canon);
        if ($grupo) {
            if (trim((string) $grupo->nombre) === '' || trim((string) $grupo->nombre) === ('Grupo '.$canon)) {
                $grupo->nombre = mb_substr($nombre, 0, 80);
                $grupo->save();
            }

            return $grupo;
        }

        return Centrocosto_Grupo::query()->create([
            'codigo' => $canon,
            'nombre' => mb_substr($nombre, 0, 80),
        ]);
    }

    public static function cantidadCentros(int $grupoId): int
    {
        if ($grupoId <= 0 || ! Schema::hasTable('centrocosto')) {
            return 0;
        }
        if (self::estructuraNuevaLista()) {
            return (int) Centrocosto::query()->where('centrocosto_grupo_id', $grupoId)->count();
        }

        return 0;
    }
}
