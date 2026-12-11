<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cuentas a pagar → Reportes:
 * - Mueve «Órdenes de pago en PDF» desde Compras → Reportes.
 * - Copia atajo de «Comprobantes en PDF» (misma URL; no duplica rutas).
 */
return new class extends Migration
{
    private const URL_OP_PDF = 'compras/pagoproveedor-pdf-lote';

    private const URL_COMPROBANTES_PDF = 'compras/comprobantes-pdf-lote';

    private const PADRE_CXP = 'Cuentas a pagar';

    private const REPORTES = 'Reportes';

    public function up(): void
    {
        $reportesCxpId = $this->resolverReportesCxpId();
        if ($reportesCxpId <= 0) {
            return;
        }

        $this->moverOpPdf($reportesCxpId);
        $this->copiarComprobantesPdf($reportesCxpId);

        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        $reportesCxpId = $this->resolverReportesCxpId();
        $reportesComprasId = $this->resolverReportesComprasId();

        if ($reportesCxpId > 0) {
            $atajoComprobantes = (int) (DB::table('menu')
                ->where('menu_id', $reportesCxpId)
                ->where('url', self::URL_COMPROBANTES_PDF)
                ->value('id') ?? 0);
            if ($atajoComprobantes > 0) {
                DB::table('menu_rol')->where('menu_id', $atajoComprobantes)->delete();
                DB::table('menu')->where('id', $atajoComprobantes)->delete();
            }
        }

        if ($reportesComprasId > 0) {
            $opPdfId = (int) (DB::table('menu')->where('url', self::URL_OP_PDF)->value('id') ?? 0);
            if ($opPdfId > 0) {
                $orden = (int) (DB::table('menu')->where('menu_id', $reportesComprasId)->max('orden') ?? 0) + 1;
                DB::table('menu')->where('id', $opPdfId)->update([
                    'menu_id' => $reportesComprasId,
                    'orden' => $orden,
                    'updated_at' => now(),
                ]);
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function moverOpPdf(int $reportesCxpId): void
    {
        $menuId = (int) (DB::table('menu')->where('url', self::URL_OP_PDF)->value('id') ?? 0);
        if ($menuId <= 0) {
            return;
        }

        $orden = $this->siguienteOrden($reportesCxpId, self::URL_OP_PDF);
        DB::table('menu')->where('id', $menuId)->update([
            'menu_id' => $reportesCxpId,
            'orden' => $orden,
            'icono' => 'fa-file-pdf-o',
            'updated_at' => now(),
        ]);

        $this->vincularCadenaPadres($menuId, $this->rolesDelMenu($menuId));
    }

    private function copiarComprobantesPdf(int $reportesCxpId): void
    {
        $canonico = DB::table('menu')
            ->where('url', self::URL_COMPROBANTES_PDF)
            ->where('menu_id', '<>', $reportesCxpId)
            ->orderBy('id')
            ->first();
        if (! $canonico) {
            return;
        }

        $atajoId = (int) (DB::table('menu')
            ->where('url', self::URL_COMPROBANTES_PDF)
            ->where('menu_id', $reportesCxpId)
            ->value('id') ?? 0);

        $orden = $this->siguienteOrden($reportesCxpId, self::URL_COMPROBANTES_PDF);
        $nombre = trim((string) ($canonico->nombre ?? '')) !== ''
            ? (string) $canonico->nombre
            : 'Comprobantes en PDF';
        $icono = trim((string) ($canonico->icono ?? '')) !== ''
            ? (string) $canonico->icono
            : 'fa-file-archive';

        if ($atajoId <= 0) {
            $atajoId = (int) DB::table('menu')->insertGetId([
                'nombre' => $nombre,
                'url' => self::URL_COMPROBANTES_PDF,
                'menu_id' => $reportesCxpId,
                'orden' => $orden,
                'icono' => $icono,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('menu')->where('id', $atajoId)->update([
                'nombre' => $nombre,
                'orden' => $orden,
                'icono' => $icono,
                'updated_at' => now(),
            ]);
        }

        $rolIds = $this->rolesDelMenu((int) $canonico->id);
        $this->asignarMenuRoles($atajoId, $rolIds);
        $this->vincularCadenaPadres($atajoId, $rolIds);

        // El permiso sigue apuntando al menú canónico de Compras → Reportes.
    }

    private function siguienteOrden(int $padreId, string $urlExcluir): int
    {
        $max = (int) (DB::table('menu')
            ->where('menu_id', $padreId)
            ->where('url', '!=', $urlExcluir)
            ->max('orden') ?? 0);

        return $max + 1;
    }

    /**
     * @return list<int>
     */
    private function rolesDelMenu(int $menuId): array
    {
        return DB::table('menu_rol')
            ->where('menu_id', $menuId)
            ->pluck('rol_id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function asignarMenuRoles(int $menuId, array $rolIds): void
    {
        foreach ($rolIds as $rolId) {
            if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
            }
        }
    }

    /**
     * @param  list<int>  $rolIds
     */
    private function vincularCadenaPadres(int $menuId, array $rolIds): void
    {
        $actual = $menuId;
        $vistos = [];
        while ($actual > 0 && ! isset($vistos[$actual])) {
            $vistos[$actual] = true;
            $padre = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            if ($padre <= 0) {
                break;
            }
            $this->asignarMenuRoles($padre, $rolIds);
            $actual = $padre;
        }
    }

    private function resolverReportesCxpId(): int
    {
        $cxpId = (int) (DB::table('menu')
            ->where('nombre', self::PADRE_CXP)
            ->where(function ($q) {
                $q->where('menu_id', 0)->orWhereNull('menu_id');
            })
            ->orderBy('id')
            ->value('id') ?? 0);

        if ($cxpId <= 0) {
            $cxpId = (int) (DB::table('menu')
                ->where('nombre', self::PADRE_CXP)
                ->orderBy('id')
                ->value('id') ?? 0);
        }
        if ($cxpId <= 0) {
            return 0;
        }

        return (int) (DB::table('menu')
            ->where('menu_id', $cxpId)
            ->where('nombre', self::REPORTES)
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);
    }

    private function resolverReportesComprasId(): int
    {
        $moduloComprasId = (int) (DB::table('menu')
            ->where('nombre', 'Módulo de Compras')
            ->where('url', '#')
            ->orderBy('id')
            ->value('id') ?? 0);

        if ($moduloComprasId > 0) {
            $reportesId = (int) (DB::table('menu')
                ->where('menu_id', $moduloComprasId)
                ->where('nombre', self::REPORTES)
                ->where('url', '#')
                ->orderBy('id')
                ->value('id') ?? 0);
            if ($reportesId > 0) {
                return $reportesId;
            }
        }

        return (int) (DB::table('menu')->where('id', 479)->value('id') ?? 0);
    }
};
