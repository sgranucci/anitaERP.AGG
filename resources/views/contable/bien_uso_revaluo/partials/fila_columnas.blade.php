{{--
  Fila de nombres de columna del revalúo (pantalla, PDF y Excel).
  @var list<array> $columnas  BienUsoRevaluoColumnas::definiciones()
--}}
<tr class="columnas">
    @foreach ($columnas as $col)
        <th style="{{ \App\Support\Contable\BienUsoRevaluoColumnas::esNumerica($col['tipo']) ? 'text-align:right;' : '' }}">{{ $col['label'] }}</th>
    @endforeach
</tr>
