@if (\App\Support\Configuracion\EntornoEmpresaSupport::esFerli())
    <a href="{{ route('manual_stock_ferli') }}" class="btn btn-outline-info btn-sm" target="_blank" rel="noopener" title="Manual Ferli: módulos, OT, entradas y picking">
        <i class="fa fa-book"></i> Manual Ferli
    </a>
@endif
