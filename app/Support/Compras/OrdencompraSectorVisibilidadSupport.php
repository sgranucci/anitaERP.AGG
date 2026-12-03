<?php

namespace App\Support\Compras;

use App\Models\Compras\Sector_Legajocompra;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Alcance por sector de legajo de compras (listado de OC y bandeja).
 *
 * - Administrador o listar-todos-sector-legajo-compra: ve todos los sectores.
 * - Con sector_legajocompra_id en el usuario: ese sector.
 * - Con listar-ordencompra-centrocosto: OC cuyo centrocosto_id (origen) está
 *   en el alcance del usuario/rol (mismo criterio que requisiciones).
 * - Sector + permiso CC: unión (sector o CC).
 * - Sin sector ni permiso CC: no ve nada.
 *
 * En la bandeja, usuarios de CUENTAS A PAGAR / PAGOS quedan fijos en esa vista
 * (no pueden cambiar de pestaña a otros sectores).
 */
final class OrdencompraSectorVisibilidadSupport
{
    public const PERMISO_VER_TODOS = 'listar-todos-sector-legajo-compra';

    public const PERMISO_VER_CENTROCOSTO = 'listar-ordencompra-centrocosto';

    /**
     * El permiso vive en un solo menu_id (tabla permiso), pero se ofrece en ambos
     * ítems de menú-rol: Bierzo no usa la bandeja de legajos.
     *
     * @var list<string>
     */
    public const URLS_MENU_PERMISO_VER_TODOS = [
        'compras/legajos',
        'compras/ordencompra',
    ];

    public static function puedeVerTodos(): bool
    {
        return can(self::PERMISO_VER_TODOS, false);
    }

    public static function puedeVerPorCentroCosto(): bool
    {
        return can(self::PERMISO_VER_CENTROCOSTO, false);
    }

    /**
     * true si el permiso CC está activo y hay al menos un CC en el alcance.
     */
    public static function tieneAlcancePorCentroCosto(): bool
    {
        return self::puedeVerPorCentroCosto() && self::centrocostosAlcance() !== [];
    }

    /**
     * Centros de costo de origen que ve el permiso CC
     * (mismo criterio que RequisicionVisibilidadSupport).
     *
     * @return list<int>
     */
    public static function centrocostosAlcance(): array
    {
        return RequisicionVisibilidadSupport::centrocostosAlcance();
    }

    /** Nombre del sector del usuario (mayúsculas), o null. */
    public static function nombreSectorUsuario(): ?string
    {
        $id = self::sectorUsuarioId();
        if ($id === null) {
            return null;
        }

        $nombre = Sector_Legajocompra::query()->whereKey($id)->value('nombre');
        $nombre = strtoupper(trim((string) $nombre));

        return $nombre !== '' ? $nombre : null;
    }

    /**
     * Vista de bandeja forzada por el sector del usuario.
     * null = puede usar cualquier vista (ve todos o sector no CxP/Pagos).
     */
    public static function vistaBandejaForzada(): ?string
    {
        if (self::puedeVerTodos()) {
            return null;
        }

        return match (self::nombreSectorUsuario()) {
            OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_CUENTAS_A_PAGAR => OrdencompraLegajoBandejaFiltros::VISTA_CXP,
            OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_PAGOS => OrdencompraLegajoBandejaFiltros::VISTA_PAGOS,
            default => null,
        };
    }

    /**
     * @return list<string>|null  null = todas las vistas; lista = solo esas pestañas
     */
    public static function vistasBandejaPermitidas(): ?array
    {
        $forzada = self::vistaBandejaForzada();
        if ($forzada === null) {
            return null;
        }

        return [$forzada];
    }

    /**
     * Slugs que el modal menú-rol debe listar aunque el permiso esté colgado de otro menú.
     *
     * @param  list<int>  $menuIds
     * @return list<string>
     */
    public static function slugsExtraParaMenuIds(array $menuIds): array
    {
        if ($menuIds === []) {
            return [];
        }

        $hayUrl = DB::table('menu')
            ->whereIn('id', $menuIds)
            ->whereIn('url', self::URLS_MENU_PERMISO_VER_TODOS)
            ->exists();

        return $hayUrl
            ? [self::PERMISO_VER_TODOS, self::PERMISO_VER_CENTROCOSTO]
            : [];
    }

    public static function sectorUsuarioId(): ?int
    {
        $id = (int) (Auth::user()?->sector_legajocompra_id ?? 0);

        return $id > 0 ? $id : null;
    }

    /** true si el usuario tiene asignado el sector CUENTAS A PAGAR (aunque pueda ver todos). */
    public static function esUsuarioSectorCuentasAPagar(): bool
    {
        return self::nombreSectorUsuario() === OrdencompraEnvioCuentasAPagarGateSupport::SECTOR_CUENTAS_A_PAGAR;
    }

    /**
     * null = sin recorte (ve todos).
     * 0 = sin sector propio (puede seguir viendo por CC si tiene el permiso).
     * >0 = ese sector (unión con CC si tiene el permiso).
     */
    public static function idSectorParaFiltro(?int $sectorUsuarioId = null, ?bool $veTodos = null): ?int
    {
        $veTodos ??= self::puedeVerTodos();
        if ($veTodos) {
            return null;
        }

        $id = $sectorUsuarioId ?? self::sectorUsuarioId();
        $id = (int) ($id ?? 0);

        return $id > 0 ? $id : 0;
    }

    public static function etiquetaAlcance(): ?string
    {
        if (self::puedeVerTodos()) {
            return null;
        }

        $tieneSector = self::sectorUsuarioId() !== null;
        $tieneCc = self::tieneAlcancePorCentroCosto();

        if ($tieneSector && $tieneCc) {
            return 'Filtrado por su sector de legajo de compras o por su centro de costo de origen.';
        }

        if ($tieneSector) {
            return 'Filtrado por su sector de legajo de compras asignado.';
        }

        if ($tieneCc) {
            return 'Filtrado por su centro de costo de origen.';
        }

        return 'No tiene sector de legajo de compras asignado. No se muestran registros.';
    }

    public static function sinSectorAsignado(): bool
    {
        return ! self::puedeVerTodos()
            && self::sectorUsuarioId() === null
            && ! self::tieneAlcancePorCentroCosto();
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     */
    public static function aplicarFiltro(EloquentBuilder|QueryBuilder $query, string $columna = 'ordencompra.sector_legajocompra_id'): void
    {
        self::aplicarFiltroConId($query, $columna, self::idSectorParaFiltro());
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     */
    public static function aplicarFiltroConId(
        EloquentBuilder|QueryBuilder $query,
        string $columna,
        ?int $sectorFiltroId
    ): void {
        if ($sectorFiltroId === null) {
            return;
        }

        $centrocostos = self::tieneAlcancePorCentroCosto()
            ? self::centrocostosAlcance()
            : [];
        $columnaCc = self::columnaCentroCostoDesdeSector($columna);

        if ($sectorFiltroId > 0 && $centrocostos !== []) {
            $query->where(function ($q) use ($columna, $sectorFiltroId, $columnaCc, $centrocostos) {
                $q->where($columna, $sectorFiltroId)
                    ->orWhereIn($columnaCc, $centrocostos);
            });

            return;
        }

        if ($sectorFiltroId > 0) {
            $query->where($columna, $sectorFiltroId);

            return;
        }

        if ($centrocostos !== []) {
            $query->whereIn($columnaCc, $centrocostos);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    private static function columnaCentroCostoDesdeSector(string $columnaSector): string
    {
        $pos = strrpos($columnaSector, '.');
        if ($pos === false) {
            return 'centrocosto_id';
        }

        return substr($columnaSector, 0, $pos + 1).'centrocosto_id';
    }

    /**
     * Consulta acotada de factura/OPP (p. ej. Legales con listar-ordencompra-centrocosto).
     * No aplica a CxP/Pagos/Impuestos: ellos listan sin este permiso de CC.
     */
    public static function debeRestringirDocumentosPorAlcanceOc(): bool
    {
        return ! self::puedeVerTodos() && self::tieneAlcancePorCentroCosto();
    }

    public static function ocEstaEnAlcance(?int $ordencompraId): bool
    {
        if (! self::debeRestringirDocumentosPorAlcanceOc()) {
            return true;
        }

        $id = (int) ($ordencompraId ?? 0);
        if ($id <= 0) {
            return false;
        }

        $query = DB::table('ordencompra')->where('ordencompra.id', $id);
        self::aplicarFiltro($query, 'ordencompra.sector_legajocompra_id');

        return $query->exists();
    }

    public static function comprobanteEstaEnAlcance(int $comprobanteId): bool
    {
        if (! self::debeRestringirDocumentosPorAlcanceOc()) {
            return true;
        }

        if ($comprobanteId <= 0) {
            return false;
        }

        $query = DB::table('comprobante_proveedor')
            ->leftJoin('ordencompra', 'ordencompra.id', '=', 'comprobante_proveedor.ordencompra_id')
            ->where('comprobante_proveedor.id', $comprobanteId);
        self::aplicarFiltro($query, 'ordencompra.sector_legajocompra_id');

        return $query->exists();
    }

    public static function pagoEstaEnAlcance(int $pagoproveedorId): bool
    {
        if (! self::debeRestringirDocumentosPorAlcanceOc()) {
            return true;
        }

        if ($pagoproveedorId <= 0) {
            return false;
        }

        $query = DB::table('pagoproveedor as pp')->where('pp.id', $pagoproveedorId);
        self::aplicarFiltroListadoPagoViaOc($query, 'pp.id');

        return $query->exists();
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query  listado con join a ordencompra
     */
    public static function aplicarFiltroListadoViaOrdencompraJoin(
        EloquentBuilder|QueryBuilder $query,
        string $aliasOrdencompra = 'ordencompra'
    ): void {
        if (! self::debeRestringirDocumentosPorAlcanceOc()) {
            return;
        }

        self::aplicarFiltro($query, $aliasOrdencompra.'.sector_legajocompra_id');
    }

    /**
     * OPP vinculadas a facturas cuya OC está en el alcance (sector y/o CC).
     *
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     */
    public static function aplicarFiltroListadoPagoViaOc(
        EloquentBuilder|QueryBuilder $query,
        string $pagoIdColumna = 'pp.id'
    ): void {
        if (! self::debeRestringirDocumentosPorAlcanceOc()) {
            return;
        }

        $query->whereExists(function ($sub) use ($pagoIdColumna) {
            $sub->selectRaw('1')
                ->from('pagoproveedor_comprobante as ppc_alc')
                ->join(
                    'proveedor_cuentacorriente as deuda_alc',
                    'deuda_alc.id',
                    '=',
                    'ppc_alc.proveedor_cuentacorriente_id'
                )
                ->join(
                    'comprobante_proveedor as cp_alc',
                    'cp_alc.id',
                    '=',
                    'deuda_alc.comprobante_proveedor_id'
                )
                ->join('ordencompra as oc_alc', 'oc_alc.id', '=', 'cp_alc.ordencompra_id')
                ->whereColumn('ppc_alc.pagoproveedor_id', $pagoIdColumna);
            self::aplicarFiltro($sub, 'oc_alc.sector_legajocompra_id');
        });
    }
}
