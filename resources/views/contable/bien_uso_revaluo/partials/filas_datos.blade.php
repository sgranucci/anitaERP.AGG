{{--
  Filas de datos + fila de totales del revalúo (pantalla, PDF y Excel).
  @var list<array> $columnas  BienUsoRevaluoColumnas::definiciones()
  @var iterable $filas
  @var array<string, float> $totales  totales del filtro completo (no solo la página)
  @var string $modo  pantalla | pdf | excel
--}}
@php
    use App\Support\Contable\BienUsoRevaluoColumnas;
    $esExcel = $modo === 'excel';
    $conLinks = $modo === 'pantalla';
@endphp
@foreach ($filas as $f)
    <tr>
        @foreach ($columnas as $col)
            @php
                $numerica = BienUsoRevaluoColumnas::esNumerica($col['tipo']);
                $texto = $esExcel
                    ? BienUsoRevaluoColumnas::valorExcel($f, $col)
                    : BienUsoRevaluoColumnas::valorPantalla($f, $col);
            @endphp
            @if ($conLinks && $col['key'] === 'codigo_bien')
                <td class="text-nowrap"><a class="text-primary" target="_blank" rel="noopener" href="{{ route('editar_bien_uso', ['id' => $f['bien_uso_id'], 'origen' => 'modal_consulta', 'vista' => 'consulta']) }}">{{ $texto }}</a></td>
            @elseif ($numerica)
                <td style="text-align:right;">{{ $texto }}</td>
            @else
                <td class="{{ $esExcel ? '' : 'text-nowrap' }}">{{ $texto }}</td>
            @endif
        @endforeach
    </tr>
@endforeach
@if (!empty($totales))
    <tr class="fila-total" style="font-weight:bold;background:#D6EAF8;">
        @foreach ($columnas as $idx => $col)
            @php
                $total = (float) ($totales[$col['key']] ?? 0);
                $textoTotal = $esExcel
                    ? number_format($total, 2, '.', '')
                    : number_format($total, 2, ',', '.');
            @endphp
            @if ($idx === 0)
                <td style="font-weight:bold;">Totales</td>
            @elseif ($col['total'])
                <td style="text-align:right;font-weight:bold;">{{ $textoTotal }}</td>
            @else
                <td></td>
            @endif
        @endforeach
    </tr>
@endif
