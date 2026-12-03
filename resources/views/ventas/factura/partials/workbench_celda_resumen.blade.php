@php
    use App\Support\Listado\ListadoGrillaConfigSupport as LwGrilla;
    use App\Support\Ventas\FacturaListadoColumnas;
    $metaCelda = ($catalogoColumnas ?? FacturaListadoColumnas::catalogoActivo())[$key] ?? [];
    $cfg = ($layoutPantallaPorKey ?? [])[$key] ?? (($layoutPorKey ?? [])[$key] ?? []);
    $alineaCfg = $cfg['alinea'] ?? ($metaCelda['alinea'] ?? null);
    $clase = $alineaCfg
        ? LwGrilla::claseAlineacion($alineaCfg)
        : (($metaCelda['type'] ?? '') === 'decimal' ? 'text-right' : '');
    $mostrarEtiqueta = ! empty($mostrarEtiquetaResumen);
    $texto = FacturaListadoColumnas::valorCeldaResumen(
        $key,
        $totalesResumen ?? null,
        $etiquetaResumen ?? null,
        $mostrarEtiqueta
    );
@endphp
<td class="{{ trim($clase.' lw-col') }}" data-col-key="{{ $key }}">{{ $texto }}</td>
