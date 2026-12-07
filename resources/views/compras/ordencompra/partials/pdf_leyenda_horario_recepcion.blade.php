@php
    $mostrarHorarioRecepcionOc = \App\Support\Configuracion\EntornoEmpresaSupport::esElBierzo();
@endphp
@if ($mostrarHorarioRecepcionOc)
    <table class="cabecera pdf-pie" style="margin-top: 8px;">
        <colgroup>
            <col style="width:18%;">
            <col style="width:82%;">
        </colgroup>
        <tbody>
            <tr>
                <td class="lbl">Leyenda</td>
                <td>Horario de recepción: 6 a 13</td>
            </tr>
        </tbody>
    </table>
@endif
