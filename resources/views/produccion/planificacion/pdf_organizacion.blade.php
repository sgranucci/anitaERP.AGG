<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #333; padding: 2px 3px; text-align: center; }
        table.data td.prod { text-align: left; }
        tr.columnas th { background: #ffffff; color: #17202A; font-weight: bold; }
        thead { display: table-header-group; }
        .venta { color: #c0392b; }
        .stock { color: #1a5276; }
        .seccion td { font-weight: bold; text-align: left; }
        td.pp-unido-inicio { border-bottom-color: #ffffff; }
        td.pp-unido-medio { border-top-color: #ffffff; border-bottom-color: #ffffff; }
        td.pp-unido-fin { border-top-color: #ffffff; }
    </style>
</head>
<body>
@php
    $fmt = function ($n) {
        if ($n === null) {
            return '';
        }

        return rtrim(rtrim(number_format((float) $n, 3, ',', ''), '0'), ',');
    };
    $bloqueActual = null;
    $columnasHoja = 9 + count($fechas);
    $filasCatalogo = $catalogo->values();
    $clavesHoja = $filasCatalogo->map(fn ($fila) => \App\Support\Produccion\PlanProduccionGrupoSupport::claveDeFila($fila->sku, $fila->nombre))->all();
    $spanCarros = \App\Support\Produccion\PlanProduccionGrupoSupport::spans($clavesHoja, 'carros');
    $spanAdel = \App\Support\Produccion\PlanProduccionGrupoSupport::spans($clavesHoja, 'adelantados');
    $spanUnid = \App\Support\Produccion\PlanProduccionGrupoSupport::spans($clavesHoja, 'unidades');
@endphp
<table class="data">
    <thead>
        @include('includes.reportes.pdf_thead_cabecera', [
            'titulo' => 'Planilla de organización de la producción - semanal',
            'subtitulo' => $semana->fecha_desde->format('d/m').' al '.$semana->fecha_hasta->format('d/m'),
            'colspan' => $columnasHoja,
            'logosCabecera' => [],
            'totalFilas' => $catalogo->count(),
        ])
        <tr class="columnas">
            <th rowspan="3">Cod</th>
            <th rowspan="3">Peso unit.</th>
            <th rowspan="3">Productos</th>
            <th rowspan="3">Venta real</th>
            <th rowspan="3">Stock real final</th>
            <th colspan="{{ 3 + count($fechas) + 1 }}">Producción</th>
        </tr>
        <tr class="columnas">
            <th rowspan="2">Carros adelantados</th>
            <th colspan="2">Actual</th>
            @foreach ($fechas as $i => $fecha)
                <th rowspan="2" @if (in_array($fecha, $feriados ?? [], true)) style="background:#fcf3cf;" @endif>{{ \App\Services\Produccion\PlanProduccionService::DIAS_CORTO[$i] }}<br>{{ \Carbon\Carbon::parse($fecha)->format('d/m') }}</th>
            @endforeach
            <th rowspan="2">Total</th>
        </tr>
        <tr class="columnas">
            <th>Unidades</th>
            <th>Carros</th>
        </tr>
    </thead>
    <tbody>
    @foreach ($filasCatalogo as $iFila => $item)
        @if (in_array($item->bloque, ['terceros', 'secos'], true) && $bloqueActual !== $item->bloque)
            @php $bloqueActual = $item->bloque; @endphp
            <tr class="seccion">
                <td colspan="3">{{ $item->bloque === 'terceros' ? 'Producto de Terceros' : 'Secos' }}</td>
                <td>Venta real</td>
                <td>Stock real final</td>
                <td colspan="{{ $columnasHoja - 5 }}"></td>
            </tr>
        @endif
        @php
            $suma = 0;
            $huboDia = false;
            $altoCarros = $spanCarros[$iFila] ?? 1;
            $altoAdel = $spanAdel[$iFila] ?? 1;
            $altoUnid = $spanUnid[$iFila] ?? 1;
            $claseAdel = \App\Support\Produccion\PlanProduccionGrupoSupport::claseCelda($altoAdel, $spanAdel[$iFila + 1] ?? null);
            $claseUnid = \App\Support\Produccion\PlanProduccionGrupoSupport::claseCelda($altoUnid, $spanUnid[$iFila + 1] ?? null);
            $claseCarros = \App\Support\Produccion\PlanProduccionGrupoSupport::claseCelda($altoCarros, $spanCarros[$iFila + 1] ?? null);
            $claveFila = \App\Support\Produccion\PlanProduccionGrupoSupport::claveDeFila($item->sku, $item->nombre);
            $grupoCarros = \App\Support\Produccion\PlanProduccionGrupoSupport::grupoCarrosDe($claveFila);
            $grupoAdel = \App\Support\Produccion\PlanProduccionGrupoSupport::grupoAdelantadosDe($claveFila);
            $grupoUnid = \App\Support\Produccion\PlanProduccionGrupoSupport::grupoUnidadesDe($claveFila);
            $unidFila = $grupoUnid
                ? $service->valorGrupo($mapa, $filasCatalogo, $grupoUnid, 'unidades')
                : $service->valor($mapa, $service->claveCatalogo($item->id, null, 'unidades'));
            $carrosFila = $grupoCarros
                ? $service->valorGrupo($mapa, $filasCatalogo, $grupoCarros, 'carros')
                : $service->valor($mapa, $service->claveCatalogo($item->id, null, 'carros'));
            $adelFila = $grupoAdel
                ? $service->valorGrupo($mapa, $filasCatalogo, $grupoAdel, 'carros_adelantados')
                : $service->valor($mapa, $service->claveCatalogo($item->id, null, 'carros_adelantados'));
            $filasSuma = $altoCarros > 1 ? $altoCarros : 1;
            for ($k = 0; $k < $filasSuma; $k++) {
                $otro = $filasCatalogo[$iFila + $k] ?? null;
                if (! $otro) {
                    break;
                }
                foreach ($fechas as $fechaGrupo) {
                    $vGrupo = $service->valor($mapa, $service->claveCatalogo($otro->id, $fechaGrupo, 'carros_dia'));
                    $suma += (float) ($vGrupo ?? 0);
                    $huboDia = $huboDia || $vGrupo !== null;
                }
            }
        @endphp
        <tr>
            <td>{{ $item->sku ?: 'xxx' }}</td>
            <td>{{ $item->kg_unidad === null ? '' : number_format((float) $item->kg_unidad, 2, ',', '') }}</td>
            <td class="prod">{{ $item->bloque === 'proceso' ? strtoupper($item->nombre) : $item->nombre }}</td>
            <td class="venta">{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, null, 'venta'))) }}</td>
            <td class="stock">{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, null, 'stock'))) }}</td>
            @if ($altoAdel > 0)
                <td class="{{ $claseAdel }}">{{ $fmt($adelFila) }}</td>
            @else
                <td class="{{ $claseAdel }}"></td>
            @endif
            @if ($altoUnid > 0)
                <td class="stock {{ $claseUnid }}">{{ $fmt($unidFila) }}</td>
            @else
                <td class="stock {{ $claseUnid }}"></td>
            @endif
            @if ($altoCarros > 0)
                <td class="stock {{ $claseCarros }}">{{ $fmt($carrosFila) }}</td>
            @else
                <td class="stock {{ $claseCarros }}"></td>
            @endif
            @foreach ($fechas as $fecha)
                <td>{{ $fmt($service->valor($mapa, $service->claveCatalogo($item->id, $fecha, 'carros_dia'))) }}</td>
            @endforeach
            @if ($altoCarros > 0)
                <td class="{{ $claseCarros }}">{{ $huboDia ? $fmt($suma) : '' }}</td>
            @else
                <td class="{{ $claseCarros }}"></td>
            @endif
        </tr>
    @endforeach
    </tbody>
</table>
</body>
</html>
