@php
    $pantalla = $pantalla ?? false;
    $colspan = 7;
@endphp
@if (($bloque['tipo'] ?? '') === 'header_empresa')
<tr style="background:#2471A3;color:#fff;">
    <td colspan="{{ $colspan }}">
        <strong>{{ $bloque['nombreempresa'] ?? 'Empresa' }}</strong>
    </td>
</tr>
@else
@php
    $nro = (int) ($bloque['nro_visual'] ?? 0);
    $fisico = (int) ($bloque['numero_fisico'] ?? 0);
    $nroTxt = ! empty($bloque['mostrar_fisico_entre_parentesis'])
        ? $nro.' ('.$fisico.')'
        : (string) $nro;
    $fechaTxt = \Carbon\Carbon::parse((string) ($bloque['fecha'] ?? 'now'))->format('d/m/Y');
    $extra = trim((string) ($bloque['titulo_extra'] ?? ''));
@endphp
<tr style="background:#D6EAF8;">
    <td colspan="{{ $colspan - 1 }}">
        <strong>
            Asiento Nro.: {{ $nroTxt }} — Fecha: {{ $fechaTxt }}
            @if ($extra !== '')
                — {{ $extra }}
            @endif
        </strong>
        @if (! empty($bloque['virtual']))
            <span class="badge badge-info ml-1">Virtual</span>
            <small class="text-muted ml-1">
                ({{ count($bloque['numeros_fisicos'] ?? []) }} físicos:
                {{ implode(', ', array_slice($bloque['numeros_fisicos'] ?? [], 0, 12)) }}{{ count($bloque['numeros_fisicos'] ?? []) > 12 ? '…' : '' }})
            </small>
        @endif
        @if (empty($bloque['balanceado']))
            <span class="badge badge-danger ml-1">No balancea</span>
        @endif
    </td>
    <td class="text-nowrap">
        @if ($pantalla && $puede_ver_asiento && empty($bloque['virtual']) && ! empty($bloque['asiento_id']))
            <a class="btn-accion-tabla tooltipsC text-primary"
               href="{{ route('editar_asiento', ['id' => $bloque['asiento_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}"
               target="_blank" rel="noopener" title="Consultar asiento">
                <i class="fa fa-edit"></i>
            </a>
        @endif
    </td>
</tr>
@foreach ($bloque['lineas'] ?? [] as $linea)
    <tr>
        <td>{{ $linea['codigo_cuenta'] ?? '' }}</td>
        <td>{{ $linea['nombre_cuenta'] ?? '' }}</td>
        <td class="text-right">
            @if ((float) ($linea['debe'] ?? 0) > 0)
                {{ number_format((float) $linea['debe'], 2, ',', '.') }}
            @endif
        </td>
        <td class="text-right">
            @if ((float) ($linea['haber'] ?? 0) > 0)
                {{ number_format((float) $linea['haber'], 2, ',', '.') }}
            @endif
        </td>
        <td>{{ $linea['descripcion'] ?? '' }}</td>
        <td>{{ $linea['comprobante'] ?? '' }}</td>
        <td></td>
    </tr>
@endforeach
<tr style="background:#EAF2F8;font-weight:bold;">
    <td colspan="2">
        Total asiento: {{ $nro }}
        @if (! empty($bloque['abreviatura_moneda']))
            · Moneda: {{ $bloque['abreviatura_moneda'] }}
            · Cotización: {{ number_format((float) ($bloque['cotizacion'] ?? 1), 4, ',', '.') }}
        @endif
    </td>
    <td class="text-right">{{ number_format((float) ($bloque['total_debe'] ?? 0), 2, ',', '.') }}</td>
    <td class="text-right">{{ number_format((float) ($bloque['total_haber'] ?? 0), 2, ',', '.') }}</td>
    <td colspan="3"></td>
</tr>
<tr>
    <td colspan="{{ $colspan }}" style="border:none;height:8px;padding:0;"></td>
</tr>
@endif
