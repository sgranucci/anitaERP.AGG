<?php

namespace App\Exports\Ventas;

use App\Repositories\Ventas\Cliente_CuentacorrienteRepositoryInterface;
use App\Support\Configuracion\EmpresaLogoArchivo;
use App\Support\Cuentacorriente\CuentacorrienteSaldosPorMoneda;
use App\Support\Ventas\ClienteCuentacorrientePreferenciasUsuario;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ClienteCuentacorrienteListadoExport implements FromView, ShouldAutoSize, WithColumnFormatting, WithColumnWidths, WithEvents, WithStyles, WithTitle
{
    use Exportable;

    private Cliente_CuentacorrienteRepositoryInterface $clienteCuentacorrienteRepository;

    private string $busqueda = '';

    private int $clienteId = 0;

    private string $modoVista = ClienteCuentacorrientePreferenciasUsuario::MODO_CUENTA_CORRIENTE;

    private string $nombreCliente = '';

    /** @var list<array{moneda_id: int, abreviatura: string, saldo_cc: float, deuda: float}> */
    private array $saldosPorMoneda = [];

    private ?int $monedaId = null;

    private ?int $empresaId = null;

    private bool $mostrarColumnaEmpresa = false;

    private string $expresion = CuentacorrienteSaldosPorMoneda::EXPRESION_ORIGEN;

    /** @var array{saldo_cc?: float, deuda?: float, abreviatura?: string} */
    private array $equivalentePesos = [];

    private bool $verChequesCartera = false;

    /** @var \Illuminate\Support\Collection<int, mixed>|\Illuminate\Database\Eloquent\Collection<int, mixed> */
    private $chequesCartera;

    /** @var array{cantidad?: int, por_moneda?: list<array<string, mixed>>, total_pesos?: float} */
    private array $totalesChequesCartera = [];

    private bool $hayFilaLogos = false;

    private int $filasMetaEncabezado = 4;

    private int $filaInicioMeta = 1;

    private int $filaCabecerasExcel = 5;

    private int $filaPrimeraDatosExcel = 6;

    /** @var list<string> */
    private array $rutasLogosExcel = [];

    public function __construct(Cliente_CuentacorrienteRepositoryInterface $clienteCuentacorrienteRepository)
    {
        $this->clienteCuentacorrienteRepository = $clienteCuentacorrienteRepository;
        $this->chequesCartera = collect();
    }

    public function view(): View
    {
        if ($this->modoVista === ClienteCuentacorrientePreferenciasUsuario::MODO_DEUDA) {
            $filas = $this->clienteCuentacorrienteRepository->listarDeudaCliente($this->busqueda, $this->clienteId, false, $this->monedaId, $this->empresaId);
        } else {
            $filas = $this->clienteCuentacorrienteRepository->listarCuentaCorriente($this->busqueda, $this->clienteId, false, $this->monedaId, $this->empresaId);
        }

        self::enriquecerNombreEmpresa($filas);

        $this->rutasLogosExcel = EmpresaLogoArchivo::rutasLogosCabeceraDesdeColeccion($filas);
        $this->hayFilaLogos = count($this->rutasLogosExcel) > 0;
        $offsetLogo = $this->hayFilaLogos ? 1 : 0;
        $this->filaInicioMeta = $offsetLogo + 1;
        $this->filaCabecerasExcel = $offsetLogo + $this->filasMetaEncabezado + 1;
        $this->filaPrimeraDatosExcel = $this->filaCabecerasExcel + 1;

        $modoDeuda = $this->modoVista === ClienteCuentacorrientePreferenciasUsuario::MODO_DEUDA;
        $titulo = $modoDeuda
            ? 'Deuda de clientes (facturas impagas)'
            : 'Cuenta corriente de clientes';
        $subtitulo = 'Cliente: '.$this->nombreCliente;

        return view('exports.ventas.cuentacorrienteindex', [
            'filas' => $filas,
            'modoVista' => $this->modoVista,
            'titulo' => $titulo,
            'subtitulo' => $subtitulo,
            'saldosPorMoneda' => $this->saldosPorMoneda,
            'monedaId' => $this->monedaId,
            'expresion' => $this->expresion,
            'equivalentePesos' => $this->equivalentePesos,
            'mostrarSaldoCorrido' => CuentacorrienteSaldosPorMoneda::mostrarSaldoCorrido($this->monedaId, $this->saldosPorMoneda),
            'totalFilas' => $filas->count(),
            'reservarFilaLogoExcel' => $this->hayFilaLogos,
            'mostrarColumnaEmpresa' => $this->mostrarColumnaEmpresa,
            'verChequesCartera' => $this->verChequesCartera,
            'chequesCartera' => $this->chequesCartera,
            'totalesChequesCartera' => $this->totalesChequesCartera,
        ]);
    }

    public function columnFormats(): array
    {
        $letras = $this->letrasColumnas();
        $formats = [
            $letras['id'] => NumberFormat::FORMAT_TEXT,
        ];
        foreach (['imp1', 'imp2', 'imp3', 'imp4'] as $clave) {
            if (isset($letras[$clave])) {
                $formats[$letras[$clave]] = NumberFormat::FORMAT_NUMBER_00;
            }
        }

        return $formats;
    }

    public function styles(Worksheet $sheet)
    {
        return [
            $this->filaCabecerasExcel => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => '17202A'],
                    'size' => 11,
                    'name' => 'Arial',
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'color' => ['rgb' => '85C1E9'],
                ],
            ],
        ];
    }

    public function columnWidths(): array
    {
        $letras = $this->letrasColumnas();
        $anchos = [
            'id' => 8,
            'empresa' => 18,
            'fecha' => 12,
            'vencimiento' => 12,
            'comprobante' => 36,
            'moneda' => CuentacorrienteSaldosPorMoneda::esExpresionPesos($this->expresion) ? 22 : 8,
            'imp1' => 14,
            'imp2' => 14,
            'imp3' => 14,
            'imp4' => 16,
        ];
        $resultado = [];
        foreach ($letras as $clave => $letra) {
            $resultado[$letra] = $anchos[$clave] ?? 14;
        }

        return $resultado;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                if ($this->hayFilaLogos && count($this->rutasLogosExcel) > 0) {
                    $sheet->getRowDimension(1)->setRowHeight(54);
                    $offsetXp = 6;
                    $saltoXp = 160;
                    foreach ($this->rutasLogosExcel as $idx => $ruta) {
                        if (! is_string($ruta) || ! is_readable($ruta)) {
                            continue;
                        }

                        $drawing = new Drawing;
                        $drawing->setName('Logo');
                        $drawing->setDescription('Logo empresa');
                        $drawing->setPath($ruta);
                        $drawing->setResizeProportional(true);
                        $drawing->setHeight(46);
                        $drawing->setCoordinates('A1');
                        $drawing->setOffsetX($offsetXp + $idx * $saltoXp);
                        $drawing->setOffsetY(4);
                        $drawing->setWorksheet($sheet);
                    }
                }

                $filaTit = $this->filaInicioMeta;
                $filaFinMeta = $this->filaInicioMeta + $this->filasMetaEncabezado - 1;
                for ($fila = $filaTit; $fila <= $filaFinMeta; $fila++) {
                    $sheet->mergeCells('A'.$fila.':'.$this->colUltima().$fila);
                }

                $sheet->getRowDimension($filaTit)->setRowHeight(28);
                $sheet->getStyle('A'.$filaTit.':'.$this->colUltima().$filaTit)->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'size' => 16,
                        'name' => 'Arial',
                        'color' => ['rgb' => '17202A'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                $sheet->getStyle('A'.($filaTit + 1).':'.$this->colUltima().$filaFinMeta)->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'size' => 10,
                        'name' => 'Arial',
                        'color' => ['rgb' => '444444'],
                    ],
                    'alignment' => [
                        'wrapText' => true,
                        'vertical' => Alignment::VERTICAL_TOP,
                    ],
                ]);

                $sheet->freezePane('A'.$this->filaPrimeraDatosExcel);

                $primera = $this->filaPrimeraDatosExcel;
                $letras = $this->letrasColumnas();
                $sheet->getStyle($letras['comprobante'].$primera.':'.$letras['comprobante'].$sheet->getHighestRow())
                    ->getAlignment()
                    ->setWrapText(true)
                    ->setVertical(Alignment::VERTICAL_TOP);

                $sheet->getStyle($letras['imp1'].$primera.':'.$this->colUltima().$sheet->getHighestRow())
                    ->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            },
        ];
    }

    private function colUltima(): string
    {
        $letras = $this->letrasColumnas();

        return (string) end($letras);
    }

    /**
     * @return array<string, string>
     */
    private function letrasColumnas(): array
    {
        $claves = ['id', 'fecha', 'vencimiento', 'comprobante', 'moneda', 'imp1', 'imp2', 'imp3'];
        if ($this->mostrarColumnaEmpresa) {
            array_splice($claves, 1, 0, ['empresa']);
        }
        if ($this->modoVista !== ClienteCuentacorrientePreferenciasUsuario::MODO_DEUDA) {
            $claves[] = 'imp4';
        }

        $mapa = [];
        foreach ($claves as $indice => $clave) {
            $mapa[$clave] = chr(ord('A') + $indice);
        }

        return $mapa;
    }

    public function title(): string
    {
        return $this->modoVista === ClienteCuentacorrientePreferenciasUsuario::MODO_DEUDA
            ? 'Deuda cliente'
            : 'Cuenta corriente';
    }

    public function parametros(
        string $busqueda,
        int $clienteId,
        string $modoVista,
        string $nombreCliente,
        array $saldosPorMoneda = [],
        ?int $monedaId = null,
        string $expresion = CuentacorrienteSaldosPorMoneda::EXPRESION_ORIGEN,
        array $equivalentePesos = [],
        ?int $empresaId = null,
        bool $mostrarColumnaEmpresa = false,
    ): self {
        $this->busqueda = $busqueda;
        $this->clienteId = $clienteId;
        $this->modoVista = ClienteCuentacorrientePreferenciasUsuario::resolverModoVista($modoVista);
        $this->nombreCliente = $nombreCliente;
        $this->saldosPorMoneda = $saldosPorMoneda;
        $this->monedaId = $monedaId;
        $this->empresaId = $empresaId;
        $this->mostrarColumnaEmpresa = $mostrarColumnaEmpresa;
        $this->expresion = CuentacorrienteSaldosPorMoneda::resolverExpresion($expresion);
        $this->equivalentePesos = $equivalentePesos;

        return $this;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, mixed>|\Illuminate\Database\Eloquent\Collection<int, mixed>  $chequesCartera
     * @param  array{cantidad?: int, por_moneda?: list<array<string, mixed>>, total_pesos?: float}  $totalesChequesCartera
     */
    public function conChequesCartera(bool $ver, $chequesCartera, array $totalesChequesCartera = []): self
    {
        $this->verChequesCartera = $ver;
        $this->chequesCartera = $chequesCartera ?? collect();
        $this->totalesChequesCartera = $totalesChequesCartera;

        return $this;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Ventas\Cliente_Cuentacorriente>|\Illuminate\Database\Eloquent\Collection<int, \App\Models\Ventas\Cliente_Cuentacorriente>  $filas
     */
    private static function enriquecerNombreEmpresa($filas): void
    {
        foreach ($filas as $row) {
            $row->nombreempresa = $row->empresas->nombre ?? '';
        }
    }
}
