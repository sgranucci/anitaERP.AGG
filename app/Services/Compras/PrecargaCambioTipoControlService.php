<?php

namespace App\Services\Compras;

use App\Models\Compras\Comprobante_Proveedor;
use App\Models\Compras\Ordencompra;
use App\Models\Compras\Precarga_Comprobante_Proveedor;
use App\Models\Seguridad\Usuario;
use App\Models\Stock\Tipoarticulo;
use App\Support\Compras\ComprobanteProveedorEstados;
use App\Support\Compras\PrecargaCambioTipoSupport as Soporte;
use App\Support\Compras\PrecargaComprobanteOrigenEntrada;
use App\Support\Compras\PrecargaProveedor\PrecargaProveedorAbreviaturaTipoSupport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Control de solo lectura: facturas que entraron por IA y quedaron con un tipo de comprobante
 * distinto del que tenía la precarga al crearse. El tipo original sale de audits, porque la
 * precarga puede corregirse antes de generar la factura.
 */
class PrecargaCambioTipoControlService
{
    public const MODULO = 'compras';

    public const CODIGO = 'precarga_cambio_tipo_comprobante';

    private const ORIGENES = [
        PrecargaComprobanteOrigenEntrada::API,
        PrecargaComprobanteOrigenEntrada::PDF_IA,
        PrecargaComprobanteOrigenEntrada::BATCH_IA,
        PrecargaComprobanteOrigenEntrada::MAIL,
    ];

    // Gmail recorta los correos de más de ~100 KB.
    private const MAX_FILAS = 40;

    private const MAX_ARTICULOS_FILA = 4;

    private const TOPE_RANKING = 10;

    /** @var array<int, array{abreviatura: string, nombre: string, familia: ?string}> */
    private array $tipos = [];

    /** @var list<string> */
    private array $letrasExtra = [];

    /** @var array<string, ?string> */
    private array $calculoHoy = [];

    /** @return array<string, mixed> */
    public function informe(string $desde, string $hasta, ?int $empresaId = null): array
    {
        $this->cargarMaestros();

        $inicioMes = CarbonImmutable::parse($hasta)->startOfMonth()->toDateString();
        $inicioConsulta = min($desde, $inicioMes);
        $fin = CarbonImmutable::parse($hasta)->addDay()->toDateString();

        $cargadas = $this->consulta($empresaId)
            ->where('created_at', '>=', $inicioConsulta)
            ->where('created_at', '<', $fin)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        // Facturas anteriores al período cuyo tipo se editó dentro del período.
        $anteriores = $this->consulta($empresaId)
            ->where('created_at', '<', $desde)
            ->where('updated_at', '>=', $desde)
            ->orderBy('id')
            ->get();

        $todas = $cargadas->concat($anteriores);
        $auditsPrecarga = $this->audits(
            (new Precarga_Comprobante_Proveedor)->getMorphClass(),
            $todas->pluck('precarga_comprobante_proveedor_id')->all()
        );
        $auditsComprobante = $this->audits((new Comprobante_Proveedor)->getMorphClass(), $todas->pluck('id')->all());

        $recorrido = static fn (Comprobante_Proveedor $cp): array => Soporte::recorrido(
            $auditsPrecarga[(int) $cp->precarga_comprobante_proveedor_id] ?? [],
            (int) $cp->precarga_comprobante_proveedores->tipotransaccion_compra_id,
            $auditsComprobante[(int) $cp->id] ?? [],
            (int) $cp->tipotransaccion_compra_id,
            $cp->creousuario_id ? (int) $cp->creousuario_id : null,
        );

        $total = 0;
        $totalMes = 0;
        $sinAuditoria = 0;
        $cambios = [];
        $cambiosMes = [];

        foreach ($cargadas as $cp) {
            $dia = $cp->created_at->toDateString();
            $r = $recorrido($cp);
            $cambio = $r['original'] !== (int) $cp->tipotransaccion_compra_id;
            $item = ['cp' => $cp, 'r' => $r, 'anterior' => false];

            if ($dia >= $desde) {
                $total++;
                $sinAuditoria += $r['sin_auditoria'] ? 1 : 0;
                if ($cambio) {
                    $cambios[] = $item;
                }
            }
            if ($dia >= $inicioMes) {
                $totalMes++;
                if ($cambio) {
                    $cambiosMes[] = $item;
                }
            }
        }

        $cantidad = count($cambios);
        $editadas = 0;
        foreach ($anteriores as $cp) {
            $r = $recorrido($cp);
            $dia = substr((string) $r['ultima_edicion'], 0, 10);
            if ($dia !== '' && $dia >= $desde && $dia <= $hasta && $r['original'] !== (int) $cp->tipotransaccion_compra_id) {
                $cambios[] = ['cp' => $cp, 'r' => $r, 'anterior' => true];
                $editadas++;
            }
        }

        $ocs = $this->ordenesCompra(array_merge($cambios, $cambiosMes));
        $filas = $this->filas($cambios, $ocs);
        $filasMes = $this->filas($cambiosMes, $ocs);

        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'periodo' => Soporte::periodoLegible($desde, $hasta),
            'periodo_mes' => Soporte::periodoLegible($inicioMes, $hasta),
            'varios_dias' => $desde !== $hasta,
            'total' => $total,
            'cantidad' => $cantidad,
            'porcentaje' => Soporte::porcentaje($cantidad, $total),
            'editadas' => $editadas,
            'hay_cambios' => $filas !== [],
            'total_mes' => $totalMes,
            'cantidad_mes' => count($cambiosMes),
            'porcentaje_mes' => Soporte::porcentaje(count($cambiosMes), $totalMes),
            'sin_auditoria' => $sinAuditoria,
            'categorias' => $this->porCategoria($filas, $filasMes),
            'filas' => array_slice($filas, 0, self::MAX_FILAS),
            'filas_omitidas' => max(0, count($filas) - self::MAX_FILAS),
            'articulos_mes' => $this->rankingArticulos($filasMes),
            'proveedores_mes' => $this->rankingProveedores($filasMes),
        ];
    }

    private function consulta(?int $empresaId): Builder
    {
        return Comprobante_Proveedor::query()
            ->select([
                'id', 'empresa_id', 'proveedor_id', 'proveedor_nombre_eventual', 'tipotransaccion_compra_id',
                'ordencompra_id', 'precarga_comprobante_proveedor_id', 'letra', 'sucursal',
                'numerocomprobante', 'creousuario_id', 'created_at',
            ])
            ->with('precarga_comprobante_proveedores:id,tipotransaccion_compra_id,numeroordencompra')
            ->whereHas('precarga_comprobante_proveedores', static fn (Builder $q) => $q->whereIn('origen_entrada', self::ORIGENES))
            ->whereNotIn('estado', [ComprobanteProveedorEstados::ANULADO, ComprobanteProveedorEstados::PRECARGA])
            ->when($empresaId, static fn (Builder $q) => $q->where('empresa_id', $empresaId));
    }

    private function cargarMaestros(): void
    {
        $this->tipos = [];
        $this->calculoHoy = [];
        foreach (DB::table('tipotransaccion_compra')->get(['id', 'abreviatura', 'nombre', 'codigoafip']) as $t) {
            $abrev = strtoupper(trim((string) $t->abreviatura));
            $this->tipos[(int) $t->id] = [
                'abreviatura' => $abrev,
                'nombre' => trim((string) $t->nombre),
                'familia' => Soporte::familia($abrev, $t->codigoafip !== null ? (string) $t->codigoafip : null),
            ];
        }

        $this->letrasExtra = Tipoarticulo::query()
            ->whereNotNull('letra_comprobante_compra')
            ->pluck('letra_comprobante_compra')
            ->map(static fn ($l) => strtoupper(trim((string) $l)))
            ->filter(static fn (string $l) => preg_match('/^[A-Z]$/', $l) === 1)
            ->unique()->values()->all();
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int, list<array{event: string, old: ?int, new: ?int, user_id: ?int, fecha: string}>>
     */
    private function audits(string $modelo, array $ids): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $ids))), 500) as $lote) {
            $filas = DB::table((string) config('audit.drivers.database.table', 'audits'))
                ->where('auditable_type', $modelo)
                ->whereIn('auditable_id', $lote)
                ->whereIn('event', ['created', 'updated'])
                ->where('new_values', 'like', '%tipotransaccion_compra_id%')
                ->orderBy('id')
                ->get(['auditable_id', 'event', 'old_values', 'new_values', 'user_id', 'created_at']);

            foreach ($filas as $f) {
                $old = json_decode((string) $f->old_values, true)['tipotransaccion_compra_id'] ?? null;
                $new = json_decode((string) $f->new_values, true)['tipotransaccion_compra_id'] ?? null;
                $out[(int) $f->auditable_id][] = [
                    'event' => (string) $f->event,
                    'old' => $old ? (int) $old : null,
                    'new' => $new ? (int) $new : null,
                    'user_id' => $f->user_id ? (int) $f->user_id : null,
                    'fecha' => (string) $f->created_at,
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<array{cp: Comprobante_Proveedor, r: array<string, mixed>, anterior: bool}>  $cambios
     * @return Collection<int, Ordencompra>
     */
    private function ordenesCompra(array $cambios): Collection
    {
        $ids = [];
        foreach ($cambios as $c) {
            if ($c['cp']->ordencompra_id) {
                $ids[(int) $c['cp']->ordencompra_id] = true;
            }
        }
        if ($ids === []) {
            return collect();
        }

        return Ordencompra::query()
            ->with([
                'centrocostos:id,codigo,tipoiva',
                'ordencompra_articulos.centrocostos_destino:id,codigo,tipoiva',
                'ordencompra_articulos.articulos.tipoarticulos:id,nombre,abreviatura,letra_comprobante_compra,comprobante_compra_iva_indirecto',
                'ordencompra_articulos.articulos.categorias:id,nombre,codigo',
            ])
            ->whereIn('id', array_keys($ids))
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  list<array{cp: Comprobante_Proveedor, r: array<string, mixed>, anterior: bool}>  $cambios
     * @param  Collection<int, Ordencompra>  $ocs
     * @return list<array<string, mixed>>
     */
    private function filas(array $cambios, Collection $ocs): array
    {
        if ($cambios === []) {
            return [];
        }

        $cps = collect(array_column($cambios, 'cp'));
        $empresas = DB::table('empresa')->whereIn('id', $cps->pluck('empresa_id')->filter()->unique())->pluck('nombre', 'id');
        $proveedores = DB::table('proveedor')->whereIn('id', $cps->pluck('proveedor_id')->filter()->unique())->pluck('nombre', 'id');
        $usuarioIds = array_filter(array_column(array_column($cambios, 'r'), 'usuario_id'));
        $usuarios = Usuario::query()->whereIn('id', array_unique($usuarioIds))->pluck('nombre', 'id');

        $filas = [];
        foreach ($cambios as ['cp' => $cp, 'r' => $r, 'anterior' => $anterior]) {
            $de = $this->tipo($r['original']);
            $a = $this->tipo((int) $cp->tipotransaccion_compra_id);
            $clase = Soporte::clasificar($de['abreviatura'], $de['familia'], $a['abreviatura'], $a['familia'], $this->letrasExtra);

            $oc = $ocs->get((int) $cp->ordencompra_id);
            $articulos = $oc ? $this->articulos($oc) : [];
            $hoy = $this->evaluarHoy($oc, $clase['categoria'], $a);
            $fecha = $anterior ? (string) $r['ultima_edicion'] : $cp->created_at->toDateString();

            $filas[] = [
                'fecha' => Soporte::fechaLegible($fecha),
                'anterior' => $anterior,
                'empresa' => (string) ($empresas[$cp->empresa_id] ?? ''),
                'proveedor' => trim((string) ($proveedores[$cp->proveedor_id] ?? $cp->proveedor_nombre_eventual ?? '')),
                'oc' => trim((string) ($oc->numeroordencompra ?? $cp->precarga_comprobante_proveedores->numeroordencompra ?? '')),
                'oc_url' => $oc ? urlAppAbsoluta('compras/ordencompra/'.$oc->id.'/editar') : null,
                'factura' => sprintf('%s %05d-%08d', trim((string) $cp->letra), (int) $cp->sucursal, (int) $cp->numerocomprobante),
                'factura_url' => urlAppAbsoluta('compras/comprobante-proveedor/'.$cp->id.'/editar'),
                'tipo_precarga' => $de['abreviatura'],
                'tipo_precarga_nombre' => $de['nombre'],
                'tipo_final' => $a['abreviatura'],
                'tipo_final_nombre' => $a['nombre'],
                'categoria' => $clase['categoria'],
                'detalle' => $clase['detalle'],
                'usuario' => (string) ($usuarios[$r['usuario_id']] ?? 'Proceso del sistema'),
                'momento' => implode(' / ', $r['momentos']),
                'articulos' => array_slice($articulos, 0, self::MAX_ARTICULOS_FILA),
                'articulos_omitidos' => max(0, count($articulos) - self::MAX_ARTICULOS_FILA),
                'articulos_todos' => $articulos,
                'hoy' => $hoy['texto'],
                'hoy_acierta' => $hoy['acierta'],
            ];
        }

        return $filas;
    }

    /** @return list<array{id: int, sku: string, descripcion: string, tipo: string, url: string}> */
    private function articulos(Ordencompra $oc): array
    {
        $out = [];
        foreach ($oc->ordencompra_articulos as $linea) {
            $art = $linea->articulos;
            if (! $art || isset($out[$art->id])) {
                continue;
            }
            $out[$art->id] = [
                'id' => (int) $art->id,
                'sku' => trim((string) $art->sku),
                'descripcion' => trim((string) $art->descripcion),
                'tipo' => trim((string) ($art->tipoarticulos->nombre ?? 'Sin tipo')),
                'url' => urlAppAbsoluta('stock/articulo/'.$art->id.'/editar'),
            ];
        }

        return array_values($out);
    }

    /**
     * @param  array{abreviatura: string, nombre: string, familia: ?string}  $final
     * @return array{texto: string, acierta: ?bool}
     */
    private function evaluarHoy(?Ordencompra $oc, string $categoria, array $final): array
    {
        if ($categoria === Soporte::FAMILIA) {
            return ['texto' => 'La familia la lee la IA del PDF', 'acierta' => null];
        }
        if (! $oc || ! in_array($final['familia'], ['FC', 'ND', 'NC'], true)) {
            return ['texto' => '—', 'acierta' => null];
        }

        $clave = $oc->id.'|'.$final['familia'];
        if (! array_key_exists($clave, $this->calculoHoy)) {
            try {
                $this->calculoHoy[$clave] = PrecargaProveedorAbreviaturaTipoSupport::abreviaturaDesdeOrdencompra($oc, $final['familia']);
            } catch (Throwable) {
                $this->calculoHoy[$clave] = null;
            }
        }
        $hoy = strtoupper((string) $this->calculoHoy[$clave]);
        if ($hoy === '') {
            return ['texto' => '—', 'acierta' => null];
        }

        $acierta = $hoy === $final['abreviatura'];

        return ['texto' => $hoy.($acierta ? ' (ya corregido)' : ' (sigue distinto)'), 'acierta' => $acierta];
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @param  list<array<string, mixed>>  $filasMes
     * @return list<array{etiqueta: string, cantidad: int, cantidad_mes: int}>
     */
    private function porCategoria(array $filas, array $filasMes): array
    {
        $dia = array_count_values(array_column($filas, 'categoria'));
        $mes = array_count_values(array_column($filasMes, 'categoria'));
        $out = [];
        foreach (Soporte::categorias() as $cat) {
            if ($cat === Soporte::OTRO && empty($dia[$cat]) && empty($mes[$cat])) {
                continue;
            }
            $out[] = [
                'etiqueta' => Soporte::etiquetaCategoria($cat),
                'cantidad' => $dia[$cat] ?? 0,
                'cantidad_mes' => $mes[$cat] ?? 0,
            ];
        }

        return $out;
    }

    /**
     * Solo cambios de clase: son los que dependen del tipo de artículo.
     *
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function rankingArticulos(array $filas): array
    {
        $grupos = [];
        foreach ($filas as $f) {
            if ($f['categoria'] !== Soporte::CLASE) {
                continue;
            }
            foreach ($f['articulos_todos'] as $art) {
                $g = $grupos[$art['id']] ?? $art + ['cantidad' => 0, 'pendientes' => 0, 'cambios' => []];
                $g['cantidad']++;
                $g['pendientes'] += $f['hoy_acierta'] === false ? 1 : 0;
                $g['cambios'][$f['tipo_precarga'].' → '.$f['tipo_final']] = true;
                $grupos[$art['id']] = $g;
            }
        }

        // Primero los que siguen pendientes: son los que hay que revisar.
        uasort($grupos, static fn (array $x, array $y): int => [$y['pendientes'] > 0, $y['cantidad']] <=> [$x['pendientes'] > 0, $x['cantidad']]);

        return $this->cerrarRanking(array_slice($grupos, 0, self::TOPE_RANKING, true), false);
    }

    /**
     * @param  list<array<string, mixed>>  $filas
     * @return list<array<string, mixed>>
     */
    private function rankingProveedores(array $filas): array
    {
        $grupos = [];
        foreach ($filas as $f) {
            $g = $grupos[$f['proveedor']] ?? ['proveedor' => $f['proveedor'], 'cantidad' => 0, 'cambios' => []];
            $g['cantidad']++;
            $g['cambios'][$f['tipo_precarga'].' → '.$f['tipo_final']] = true;
            $grupos[$f['proveedor']] = $g;
        }

        return $this->cerrarRanking($grupos);
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $grupos
     * @return list<array<string, mixed>>
     */
    private function cerrarRanking(array $grupos, bool $ordenar = true): array
    {
        return array_map(static function (array $g): array {
            $g['cambios'] = implode(', ', array_keys($g['cambios']));

            return $g;
        }, $ordenar ? Soporte::ranking($grupos, self::TOPE_RANKING) : array_values($grupos));
    }

    /** @return array{abreviatura: string, nombre: string, familia: ?string} */
    private function tipo(int $id): array
    {
        return $this->tipos[$id] ?? ['abreviatura' => '#'.$id, 'nombre' => '', 'familia' => null];
    }
}
