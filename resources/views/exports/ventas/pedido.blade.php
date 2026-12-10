@php
	// Orden de pedido con el formato del Anita viejo. El formato anterior del ERP quedó en pedido_formato_erp_anterior.blade.php
	use App\Support\Ventas\FacturaPdfPaginacionSupport;
	use App\Support\Ventas\PedidoOrdenImpresaSupport;
	use App\Support\Ventas\VillafrancaFacturacionSupport;

	$montosDivision = VillafrancaFacturacionSupport::montosPedidoDesdeFactura($pedido);
	$o = PedidoOrdenImpresaSupport::armar($pedido);

	$lineasPdf = \App\Support\Ventas\PedidoRemitoPdfLineasSupport::armar($pedido->pedido_articulos, [
		'mostrar_p_bonif' => false,
		'regalo_renglon_propio' => true,
	]);
	$filas = $lineasPdf['filas'];
	$paginasPedido = FacturaPdfPaginacionSupport::paginas($filas, 'pedido');
	$filasPorPagina = FacturaPdfPaginacionSupport::ITEMS_ANTERIOR_PEDIDO;

	$n1 = static fn ($v) => number_format((float) $v, 1, '.', '');
	$n2 = static fn ($v) => number_format((float) $v, 2, '.', '');
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Pedido {{ $o['numero'] }}</title>
	<style type="text/css">
		/* Tipografía grande estilo Anita; cabecera + 16 filas deben entrar en 1 hoja A4. */
		@page { margin: 5mm 8mm 5mm 8mm; }
		html, body { height: auto; margin: 0; padding: 0; }
		body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 10pt; color: #000; }
		.hoja { padding: 0 3mm; page-break-inside: avoid; }
		.salto-pagina { page-break-before: always; }
		table { border-collapse: collapse; }
		table.layout { width: 100%; }
		table.layout td { vertical-align: top; padding: 0; }

		.titulo-doc { font-size: 16pt; font-weight: bold; padding-top: 0; }
		.marca-x {
			display: block; width: 26px; margin: 0 auto; text-align: center;
			font-size: 13pt; font-weight: bold; border: 1px solid #000; border-radius: 6px; padding: 0 0 1px 0;
		}
		.leyenda-no-valido { text-align: center; font-size: 8pt; margin-top: 1px; }
		.caja-numero {
			border: 1px solid #000; border-radius: 8px; font-size: 13pt; font-weight: bold; text-align: center;
			padding: 3px 0; margin-left: 10px;
		}
		.fechas { text-align: right; font-size: 10pt; font-weight: bold; margin-top: 2px; line-height: 1.35; }

		.box { border: 1px solid #000; border-radius: 8px; }
		.box-titulo {
			font-weight: bold; text-align: center; font-size: 9pt; padding: 1px 0;
			border-bottom: 1px solid #000; background-color: #e6e6e6; border-radius: 7px 7px 0 0;
		}
		.box-cuerpo { padding: 3px 5px; }
		.cliente-nombre { font-size: 12pt; font-weight: bold; line-height: 1.1; }
		.chico { font-size: 8.5pt; }
		.valor-grande { font-size: 11pt; font-weight: bold; }
		table.resumen td { padding: 2px 3px; font-size: 8.5pt; }
		table.resumen td.num { text-align: right; font-size: 11pt; font-weight: bold; }
		table.resumen th { font-size: 9pt; text-align: right; padding: 1px 3px; }
		.carga { font-size: 8pt; margin: 2px 0 0 4px; line-height: 1.2; width: 100%; }
		.carga td { padding: 0 5px 0 0; vertical-align: top; }

		table.items {
			width: 100%; table-layout: fixed; margin-top: 4px; border: 1px solid #000;
			page-break-inside: avoid;
		}
		/* Evita que DomPDF repita thead en una 2.ª hoja huérfana. */
		table.items thead { display: table-row-group; }
		table.items thead th {
			background-color: #e6e6e6; font-size: 9pt; font-weight: bold; text-align: center;
			border-left: 1px solid #000; padding: 2px 1px; vertical-align: middle;
		}
		table.items thead th.sin-borde { border-left: none; }
		table.items thead tr.anchos th { height: 0; padding: 0; border: none; font-size: 0; line-height: 0; background: none; }
		table.items thead tr.grupo th { border-bottom: none; font-size: 9pt; padding-bottom: 0; }
		table.items thead tr.cols th { padding-top: 0; }
		table.items tbody td {
			border: 1px solid #000; height: 26px; padding: 0 2px; font-size: 10.5pt; font-weight: bold; vertical-align: middle;
		}
		/* Cantidades mayoristas (4+ dígitos) no entran en columnas angostas a 10.5pt. */
		table.items tbody td.num-pedido {
			font-size: 9pt; text-align: right; white-space: nowrap; overflow: hidden;
			padding-left: 1px; padding-right: 3px;
		}
		table.items tbody td.desc { font-size: 10.5pt; font-weight: bold; }
		table.items tbody td.der { text-align: right; }
		table.items tbody td.cen { text-align: center; }
		.pie-pedido { font-size: 9pt; margin-top: 4px; }
		.continua {
			margin-top: 6px; padding: 5px 8px; text-align: center;
			font-size: 11pt; font-weight: bold; letter-spacing: 0.3px;
			border: 2px solid #000; background-color: #e6e6e6; border-radius: 6px;
		}
		td.division { font-size: 8pt; text-align: right; vertical-align: top; line-height: 1.25; }
	</style>
</head>
<body>
<div style="height: 2mm;"></div>
@foreach ($paginasPedido as $pagIdx => $itemsPagina)
	@php
		$esUltima = $pagIdx === array_key_last($paginasPedido);
		$vacias = max(0, $filasPorPagina - count($itemsPagina));
	@endphp
	<div class="hoja {{ $pagIdx > 0 ? 'salto-pagina' : '' }}">
		<table class="layout">
			<tr>
				<td style="width: 38%;"><div class="titulo-doc">ORDEN DE PEDIDO</div></td>
				<td style="width: 26%;">
					<div style="height: 3px;"></div>
					<span class="marca-x">X</span>
					<div class="leyenda-no-valido">Comprobante no valido como factura</div>
				</td>
				<td style="width: 36%;">
					<div class="caja-numero">{{ $o['numero'] }}</div>
					<div class="fechas">
						FECHA: &nbsp;{{ $o['fecha'] }}<br>
						FECHA DE ENTREGA {{ $o['fecha_entrega'] }}
					</div>
				</td>
			</tr>
		</table>

		<div style="height: 4px;"></div>

		<table class="layout">
			<tr>
				<td style="width: 71%;">
					<div class="box">
						<table class="layout" style="margin: 0;">
							<tr>
								<td style="width: 52%; padding: 3px 0 3px 6px;">
									<div class="cliente-nombre">{{ $o['cliente_nombre'] }}</div>
									<div class="chico" style="margin-top: 2px;">{{ $o['domicilio'] }}</div>
									<div class="chico">{{ $o['localidad_cp'] }}</div>
									<div class="chico" style="margin-top: 1px;">I.V.A.: &nbsp;{{ $o['condicion_iva'] }}</div>
								</td>
								<td style="width: 48%; padding: 3px 4px 3px 6px;">
									<div style="font-size: 10.5pt; font-weight: bold;">N.Cli.: {{ $o['cliente_codigo'] }}</div>
									<div class="chico" style="margin-top: 3px;">Telefono: {{ $o['telefono'] }}</div>
									<div class="chico">{{ $o['tipo_documento'] }}: &nbsp;&nbsp;&nbsp;{{ $o['numero_documento'] }}</div>
								</td>
							</tr>
						</table>
					</div>
				</td>
				<td style="width: 29%; padding-left: 14px;">
					<div class="box">
						<div class="box-titulo">ZONA DE VENTA</div>
						<div class="box-cuerpo valor-grande" style="min-height: 22px;">{{ $o['zona_venta'] }}</div>
					</div>
				</td>
			</tr>
		</table>

		<div style="height: 4px;"></div>

		<table class="layout">
			<tr>
				<td style="width: 49%;">
					<div class="box">
						<div class="box-titulo">
							<table style="width: 100%;">
								<tr>
									<td style="width: 44%;"></td>
									<td style="width: 24%; text-align: right; font-size: 10pt; font-weight: bold;">REAL</td>
									<td style="width: 32%; text-align: right; font-size: 10pt; font-weight: bold; padding-right: 3px;">TEORICO</td>
								</tr>
							</table>
						</div>
						<table class="resumen" style="width: 100%;">
							<tr>
								<td class="chico">Cajas Totales aprox.:</td>
								<td class="num">{{ $o['real_cajas'] > 0 ? $n2($o['real_cajas']) : '' }}</td>
								<td class="num">{{ $n2($o['teorico_cajas']) }}</td>
							</tr>
							<tr>
								<td class="chico">Kg. Totales:</td>
								<td class="num"></td>
								<td class="num">{{ $n2($o['teorico_kilos']) }}</td>
							</tr>
							<tr>
								<td class="chico">Unidades:</td>
								<td class="num"></td>
								<td class="num">{{ $n2($o['teorico_unidades']) }}</td>
							</tr>
							<tr>
								<td class="chico">Peso Promedio de la Caja:</td>
								<td class="num"></td>
								<td class="num">{{ $n2($o['teorico_peso_caja']) }}</td>
							</tr>
						</table>
					</div>
				</td>
				<td style="width: 21%; padding-left: 12px;">
					<div class="box" style="text-align: center;">
						<div class="box-titulo">BONIFICACIONES</div>
						<div style="padding: 2px 4px 3px 4px; font-size: 10.5pt; font-weight: bold; line-height: 1.35;">
							{{ $n2($o['bonif_cajas']) }} cajas<br>
							{{ $n1($o['bonif_kilos']) }} kg<br>
							{{ $n2($o['bonif_piezas']) }} piezas
						</div>
					</div>
				</td>
				<td style="width: 30%; padding-left: 14px;">
					<div class="box">
						<div class="box-titulo">REPARTO</div>
						<div class="box-cuerpo valor-grande" style="min-height: 14px;">{{ $o['reparto'] }}</div>
					</div>
					<table class="carga">
						<tr>
							<td>
								<table>
									<tr><td>Fecha carga:</td><td><strong>{{ $o['fecha_carga'] }}</strong></td></tr>
									<tr><td>Hora carga:</td><td><strong>{{ $o['hora_carga'] }}</strong></td></tr>
									<tr><td>Hora impr.:</td><td><strong>{{ $o['hora_impresion'] }}</strong></td></tr>
									<tr><td>Usu.carga:</td><td><strong>{{ $o['usuario_carga'] }}</strong></td></tr>
								</table>
							</td>
							<td class="division">
								@if ($montosDivision)
									{{ number_format($montosDivision['neto'], 2, ',', '.') }}<br>
									{{ number_format($montosDivision['recargo'], 2, ',', '.') }}<br>
									{{ number_format($montosDivision['total'], 2, ',', '.') }}
								@endif
							</td>
						</tr>
					</table>
				</td>
			</tr>
		</table>

		<table class="items">
			<thead>
				<tr class="anchos">
					<th style="width: 5%;"></th>
					<th style="width: 9%;"></th>
					<th style="width: 10%;"></th>
					<th style="width: 8%;"></th>
					<th style="width: 10%;"></th>
					<th style="width: 30%;"></th>
					<th style="width: 7%;"></th>
					<th style="width: 11%;"></th>
					<th style="width: 10%;"></th>
				</tr>
				<tr class="grupo">
					<th colspan="3" class="sin-borde">PEDIDO</th>
					<th rowspan="2">S/BONIF</th>
					<th rowspan="2">Descuento</th>
					<th rowspan="2">DESCRIPCION</th>
					<th rowspan="2">CAJAS</th>
					<th rowspan="2">PRECIO</th>
					<th rowspan="2">PESADA</th>
				</tr>
				<tr class="cols">
					<th class="sin-borde">Cod</th>
					<th>Unid</th>
					<th>Kg.</th>
				</tr>
			</thead>
			<tbody>
			@foreach ($itemsPagina as $item)
				<tr>
					<td class="cen">{{ $item['sku'] }}</td>
					<td class="num-pedido">{{ $n1($item['pieza']) }}</td>
					<td class="num-pedido">{{ $n1($item['kilo']) }}</td>
					<td class="num-pedido">{{ $n1($item['pieza_sin_bonif'] ?? $item['pieza']) }}</td>
					<td class="cen">{{ $item['descuento'] }}</td>
					<td class="desc">{{ $item['descripcion'] }}</td>
					<td class="num-pedido">{{ $n1($item['caja']) }}</td>
					<td class="num-pedido">{{ $n2($item['precio']) }}</td>
					<td class="cen">{{ $item['pesada'] > 0 ? $n2($item['pesada']) : '' }}</td>
				</tr>
			@endforeach
			@for ($v = 0; $v < $vacias; $v++)
				<tr>
					<td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td><td></td>
				</tr>
			@endfor
			</tbody>
		</table>

		@if (! $esUltima)
			<div class="continua">CONTINÚA EN LA PÁGINA SIGUIENTE</div>
		@elseif (trim((string) ($pedido->leyenda ?? '')) !== '')
			<div class="pie-pedido"><strong>Leyendas:</strong> {{ $pedido->leyenda }}</div>
		@endif
	</div>
@endforeach
</body>
</html>
