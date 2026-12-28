{{-- Impresora de etiquetas de Movimientos Surmar (propia; recepción tiene la suya). Abre en otra solapa: no pierde lo cargado. --}}
<a href="{{ route('configurar_salida', ['programa' => \App\Support\Configuracion\SeteoSalidaProgramaSupport::STOCK_ETIQUETA_SURMAR_MOVIMIENTO, 'vista' => 'consulta']) }}"
   id="ms-surmar-configura-salida" class="btn btn-light btn-sm mr-1" target="_blank"
   title="Elegir la impresora de etiquetas para Movimientos Surmar">
    <i class="fa fa-fw fa-cog"></i> Configura salida: <strong id="ms-surmar-salida-nombre">…</strong>
</a>
