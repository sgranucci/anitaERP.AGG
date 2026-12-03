@php
    $colspan = 5
        + (\Illuminate\Support\Facades\Schema::hasColumn('motivo_devolucion', 'aplica_fabrica') ? 1 : 0)
        + (\Illuminate\Support\Facades\Schema::hasColumn('motivo_devolucion', 'deposito_id') ? 1 : 0);
@endphp
<table>
    @if (!empty($reservarFilaLogoExcel))
        <tbody>
            <tr>
                <td colspan="{{ $colspan }}" style="height: 52px;">&#160;</td>
            </tr>
        </tbody>
    @endif
    <tbody>
        <tr>
            <td colspan="{{ $colspan }}"><strong>Motivos de devolución</strong></td>
        </tr>
        <tr>
            <td colspan="{{ $colspan }}">Generado {{ date('d/m/Y H:i') }}</td>
        </tr>
        <tr>
            <td colspan="{{ $colspan }}">{{ $subtitulo ?? '' }}</td>
        </tr>
    </tbody>
    @include('ventas.facturacion_local.motivo_devolucion.partials.tabla_datos', [
        'presentacion' => 'excel',
        'datas' => $datas,
    ])
</table>
