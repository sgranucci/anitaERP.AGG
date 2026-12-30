<tr>
	<td>
		@php
			$fotoCatalogoUrl0 = \App\Support\Stock\ArticuloCombinacionFotoSupport::urlParaVista($foto[0] ?? null, $sku[0] ?? null, $codigo[0] ?? null);
			$fotoCatalogoUrl1 = \App\Support\Stock\ArticuloCombinacionFotoSupport::urlParaVista($foto[1] ?? null, $sku[1] ?? null, $codigo[1] ?? null);
		@endphp
		@if ($fotoCatalogoUrl0 !== '')
			<img src="{{ $fotoCatalogoUrl0 }}" width="200" height="200" alt="" />
		@endif
	</td>
	<td>
		@if ($fotoCatalogoUrl1 !== '')
			<img src="{{ $fotoCatalogoUrl1 }}" width="200" height="200" alt="" />
		@endif
	</td>
</tr>
<tr>
	<td>
		<small>
			{{$sku[0] ?? ''}}-{{$codigo[0] ?? ''}}
		</small>
		<font size=1>
			{{$nombre[0] ?? ''}}<br>
			@if ($precio1[0] != 0)
				{{ $nombrelista1[0] }} {{ number_format($precio1[0],2) }} 
			@endif
			@if ($precio2[0] != 0)
				{{ $nombrelista2[0] }} {{ number_format($precio2[0],2) }} 
			@endif
			@if ($precio3[0] != 0)
				{{ $nombrelista3[0] }} {{ number_format($precio3[0],2) }} 
			@endif
			@if ($precio4[0] != 0)
				{{ $nombrelista4[0] }} {{ number_format($precio4[0],2) }} 
			@endif
		</font>
	</td>
	<td>
		<small>
			{{$sku[1] ?? ''}}-{{$codigo[1] ?? ''}}
		</small>
		<font size=1>
			{{$nombre[1] ?? ''}}<br>
			@if ($precio1[1] != 0)
				{{ $nombrelista1[1] }} {{ number_format($precio1[1],2) }} 
			@endif
			@if ($precio2[1] != 0)
				{{ $nombrelista2[1] }} {{ number_format($precio2[1],2) }} 
			@endif
			@if ($precio3[1] != 0)
				{{ $nombrelista3[1] }} {{ number_format($precio3[1],2) }} 
			@endif
			@if ($precio4[1] != 0)
				{{ $nombrelista4[1] }} {{ number_format($precio4[1],2) }} 
			@endif
		</font>
	</td>
</tr>
