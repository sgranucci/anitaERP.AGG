@php
    $informe = $informe ?? [];
    $operativo = $informe['operativo'] ?? [];
    $teorico = $informe['teorico'] ?? [];
    $avisos = $informe['avisos'] ?? [];
    $logos = $logos ?? [];
    $colspanBase = 8;
@endphp
<table>
    @if (!empty($logos))
        <tr>
            <td colspan="{{ $colspanBase }}" style="height: 52px;"></td>
        </tr>
    @endif
    <tr>
        <td colspan="{{ $colspanBase }}"><strong style="font-size:16pt;">{{ $titulo }}</strong></td>
    </tr>
    <tr>
        <td colspan="{{ $colspanBase }}">Generado {{ date('d/m/Y H:i') }}</td>
    </tr>
    @if (trim((string) ($subtitulo ?? '')) !== '')
        <tr>
            <td colspan="{{ $colspanBase }}">{{ $subtitulo }}</td>
        </tr>
    @endif
    @if (!empty($avisos['sin_estado_final']) || !empty($avisos['sin_banca']) || !empty($avisos['banca_sin_lineas']))
        <tr>
            <td colspan="{{ $colspanBase }}">
                @if (!empty($avisos['sin_estado_final']))
                    Sin estado final: {{ implode(', ', $avisos['sin_estado_final']) }}.
                @endif
                @if (!empty($avisos['sin_banca']))
                    Sin banca: {{ implode(', ', $avisos['sin_banca']) }}.
                @endif
                @if (!empty($avisos['banca_sin_lineas']))
                    Banca sin composición: {{ implode(', ', $avisos['banca_sin_lineas']) }}.
                @endif
            </td>
        </tr>
    @endif

    <tr>
        <td colspan="{{ $colspanBase }}"><strong>A. Operativo (cargado)</strong></td>
    </tr>
    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
        'tituloSeccion' => 'FILL — Reposición',
        'seccion' => $operativo['fill'] ?? [],
        'modo' => 'excel',
    ])
    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
        'tituloSeccion' => 'CREDIT — Crédito',
        'seccion' => $operativo['credit'] ?? [],
        'modo' => 'excel',
    ])

    <tr>
        <td colspan="{{ $colspanBase }}"><strong>B. Teórico (banca − estado final)</strong></td>
    </tr>
    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
        'tituloSeccion' => 'FILL — A reponer',
        'seccion' => $teorico['fill'] ?? [],
        'modo' => 'excel',
    ])
    @include('caja.tesoreria_crown.mesa.partials.matriz_fill_credit', [
        'tituloSeccion' => 'CREDIT — A retirar',
        'seccion' => $teorico['credit'] ?? [],
        'modo' => 'excel',
    ])
</table>
