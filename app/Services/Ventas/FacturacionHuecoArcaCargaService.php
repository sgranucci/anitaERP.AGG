<?php

declare(strict_types=1);

namespace App\Services\Ventas;

use App\Mail\Ventas\FacturacionHuecoArcaMail;
use App\Models\Configuracion\Impuesto;
use App\Models\Configuracion\Moneda;
use App\Models\Ventas\Cliente;
use App\Models\Ventas\FacturacionHuecoArca;
use App\Models\Ventas\LocalVenta;
use App\Models\Ventas\Puntoventa;
use App\Models\Ventas\Tipotransaccion;
use App\Models\Ventas\Venta;
use App\ApiAnita;
use App\Services\Arca\ArcaMtxcaFacturaElectronicaService;
use App\Services\Arca\ArcaWsfeFacturaElectronicaService;
use App\Support\Ventas\ArcaPuntoventaWebserviceSupport;
use App\Support\Ventas\FacturacionHuecoArcaMtxcaSupport;
use App\Support\Ventas\FacturacionHuecoArcaRefacturacionSupport;
use App\Support\Ventas\FacturacionLocal\MotivoDevolucionSupport;
use App\Support\Ventas\FacturanteAsientoMedioSupport;
use App\Support\Ventas\Ferli\NotaCreditoMotivoFabricaSupport;
use App\Support\Ventas\TipotransaccionCodigoAfipSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Busca números que ARCA autorizó y el ERP no tiene, y los graba en el ERP
 * (cabecera, IVA y asiento). No mueve stock ni escribe Anita.
 * Sin ítems del comprobante original, arma un renglón genérico con el neto y el IVA de ARCA.
 * Si el PV es de un local con un solo medio (Mercado Libre → 608) o tiene mapa Facturante,
 * el Debe del asiento va a esa cuenta y no abre cuenta corriente.
 *
 * PV WSMTXCA (arca.huecos_facturacion.mtxca): ARCA devuelve los ítems, la factura se
 * recupera con esos artículos por el circuito de mostrador (stock y Anita).
 * anular_con_nc es independiente: anula con una NC total la factura recuperada
 * (WSFE o MTXCA) y pide CAE en el mismo PV. Solo anula si encuentra la factura que la
 * reemplazó; si no, queda en «revisar» y el mail le pide la decisión al operador.
 */
final class FacturacionHuecoArcaCargaService
{
    private const TOLERANCIA_TOTAL = 0.05;

    /** @var array<string, true> PV+tipo que ARCA rechazó por configuración (no es un hueco). */
    private array $ultimoArcaOmitido = [];

    public function __construct(
        private readonly ArcaWsfeFacturaElectronicaService $arca,
        private readonly FacturacionService $facturacion,
        private readonly ArcaMtxcaFacturaElectronicaService $arcaMtxca,
        private readonly FacturacionHuecoArcaAnulacionService $anulacion,
    ) {
    }

    private static function mtxcaHabilitado(): bool
    {
        return (bool) config('arca.huecos_facturacion.mtxca', false);
    }

    private static function anularConNc(): bool
    {
        return (bool) config('arca.huecos_facturacion.anular_con_nc', false);
    }

    private static function esMtxca(Puntoventa $pv): bool
    {
        return ArcaPuntoventaWebserviceSupport::esMtxca((string) ($pv->webservice ?? ''));
    }

    /** Facturas que se anulan con NC; FCE (201/206) queda para el operador. */
    private static function esFacturaAnulable(int $codigoAfip): bool
    {
        return in_array($codigoAfip, [1, 6, 11, 51], true);
    }

    /**
     * @param  array{
     *   dry_run?: bool,
     *   dias?: int,
     *   sin_mail?: bool,
     *   puntoventa?: ?string,
     *   tipo?: ?int,
     *   numero?: ?int,
     *   nombre?: ?string
     * }  $opciones
     * @return array{
     *   candidatos: int,
     *   resultados: list<array<string, mixed>>,
     *   pendientes: int,
     *   mail: string
     * }
     */
    public function ejecutar(array $opciones = []): array
    {
        $dryRun = (bool) ($opciones['dry_run'] ?? false);
        $sinMail = $dryRun || (bool) ($opciones['sin_mail'] ?? false);
        $diasPedido = $opciones['dias'] ?? null;
        $dias = ($diasPedido === null || $diasPedido === '')
            ? max(1, (int) config('arca.huecos_facturacion.dias', 21))
            : max(1, (int) $diasPedido);
        $max = max(1, (int) config('arca.huecos_facturacion.max_por_corrida', 40));

        $this->ultimoArcaOmitido = [];
        $resultados = [];
        if (self::anularConNc() && (int) ($opciones['numero'] ?? 0) <= 0) {
            foreach ($this->cargadosSinAnular($opciones) as $hueco) {
                $resultados[] = $this->reintentarAnulacion($hueco, $dryRun);
            }
        }
        $max = max(1, $max - count($resultados));

        $candidatos = $this->omitirEmitidosEnAnita($this->candidatos($dias, $opciones), $dryRun, $resultados);
        $pendientes = max(0, count($candidatos) - $max);
        $lote = array_slice($candidatos, 0, $max);

        foreach ($lote as $candidato) {
            $resultados[] = $this->procesar($candidato, $dryRun, $dias);
        }

        $mail = 'no enviado';
        if (! $sinMail) {
            $mail = $this->avisar($resultados);
        }

        return [
            'candidatos' => count($candidatos),
            'resultados' => $resultados,
            'pendientes' => $pendientes,
            'mail' => $mail,
        ];
    }

    /**
     * @param  array{puntoventa?: ?string, tipo?: ?int, numero?: ?int}  $opciones
     * @return list<array{puntoventa: Puntoventa, codigo_afip: int, numero: int}>
     */
    private function candidatos(int $dias, array $opciones): array
    {
        $numero = (int) ($opciones['numero'] ?? 0);
        $tipo = (int) ($opciones['tipo'] ?? 0);
        $pvFiltro = trim((string) ($opciones['puntoventa'] ?? ''));
        $excluidos = $this->idsPuntoVentaExcluidos();
        $desde = Carbon::today()->subDays($dias)->toDateString();
        $punta = max(1, (int) config('arca.huecos_facturacion.punta', 15));
        $nombreReceptor = trim((string) ($opciones['nombre'] ?? ''));

        $webservices = ['wsfev1'];
        if (self::mtxcaHabilitado()) {
            $webservices[] = 'wsmtxca';
        }
        $pvsQuery = Puntoventa::query()
            ->where('modofacturacion', 'C')
            ->whereIn('webservice', $webservices);
        $this->aplicarFiltroOrigenErp($pvsQuery);
        $pvs = $pvsQuery
            ->orderBy('codigo')
            ->get();

        if ($pvFiltro !== '') {
            $codigo = str_pad(ltrim($pvFiltro, '0') === '' ? '0' : (string) (int) $pvFiltro, 5, '0', STR_PAD_LEFT);
            $pvs = $pvs->filter(function (Puntoventa $pv) use ($pvFiltro, $codigo): bool {
                return (string) $pv->codigo === $pvFiltro
                    || (string) $pv->codigo === $codigo
                    || (int) $pv->codigo === (int) $pvFiltro;
            })->values();
        }

        $salida = [];
        foreach ($pvs as $pv) {
            if ($numero > 0) {
                if ($tipo <= 0) {
                    continue;
                }
                $salida[] = [
                    'puntoventa' => $pv,
                    'codigo_afip' => $tipo,
                    'numero' => $numero,
                    'forzado' => true,
                    'nombre_receptor' => $nombreReceptor,
                    'es_local' => in_array((int) $pv->id, $excluidos, true),
                ];
                continue;
            }

            $filas = DB::table('venta')
                ->where('puntoventa_id', $pv->id)
                ->where('fecha', '>=', $desde)
                ->where('codigo_afip', '>', 0)
                ->get(['codigo_afip', 'codigo', 'numerocomprobante']);

            $porTipo = [];
            foreach ($filas as $fila) {
                $codigoAfip = TipotransaccionCodigoAfipSupport::codigoAfipDesdeVentaGrabada(
                    (int) $fila->codigo_afip,
                    (string) $fila->codigo,
                );
                if ($codigoAfip <= 0 || ($tipo > 0 && $codigoAfip !== $tipo)) {
                    continue;
                }
                $porTipo[$codigoAfip][(int) $fila->numerocomprobante] = true;
            }

            $revisados = [];
            foreach ($porTipo as $codigoAfip => $numeros) {
                $minimo = min(array_keys($numeros));
                $maximo = max(array_keys($numeros));
                $hasta = $maximo;
                try {
                    $ultimo = $this->ultimoAutorizadoSiCorresponde($pv, (int) $codigoAfip);
                    if ($ultimo === null) {
                        continue;
                    }
                    $hasta = max($maximo, min($ultimo, $maximo + $punta));
                } catch (Throwable $e) {
                    $this->registrarFalloUltimoArca($pv, (int) $codigoAfip, $e);
                }
                if ($minimo <= 0 || $hasta < $minimo || ($hasta - $minimo) > 5000) {
                    continue;
                }

                $tiene = $numeros;
                $anteriores = DB::table('venta')
                    ->where('puntoventa_id', $pv->id)
                    ->where('codigo_afip', '>', 0)
                    ->whereBetween('numerocomprobante', [$minimo, $hasta])
                    ->get(['codigo_afip', 'codigo', 'numerocomprobante']);
                foreach ($anteriores as $fila) {
                    $tipoFila = TipotransaccionCodigoAfipSupport::codigoAfipDesdeVentaGrabada(
                        (int) $fila->codigo_afip,
                        (string) $fila->codigo,
                    );
                    if ($tipoFila === (int) $codigoAfip) {
                        $tiene[(int) $fila->numerocomprobante] = true;
                    }
                }

                $resueltos = FacturacionHuecoArca::query()
                    ->where('puntoventa_id', $pv->id)
                    ->where('codigo_afip', $codigoAfip)
                    ->whereIn('estado', [
                        FacturacionHuecoArca::CARGADO,
                        FacturacionHuecoArca::ANULADO,
                        FacturacionHuecoArca::REVISAR,
                        FacturacionHuecoArca::INEXISTENTE,
                        FacturacionHuecoArca::OMITIDO,
                    ])
                    ->pluck('numerocomprobante')
                    ->all();
                foreach ($resueltos as $nro) {
                    $tiene[(int) $nro] = true;
                }

                for ($n = $minimo; $n <= $hasta; $n++) {
                    if (! isset($tiene[$n])) {
                        $salida[] = [
                            'puntoventa' => $pv,
                            'codigo_afip' => (int) $codigoAfip,
                            'numero' => $n,
                            'forzado' => false,
                            'en_punta' => $n > $maximo,
                        ];
                    }
                }
                $revisados[(int) $codigoAfip] = true;
            }

            $this->agregarPuntaSerieQuieta($pv, $tipo, $punta, $revisados, $salida);
        }

        usort($salida, static function (array $a, array $b): int {
            $pa = self::prioridadTipo((int) $a['codigo_afip']);
            $pb = self::prioridadTipo((int) $b['codigo_afip']);
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return ((int) $a['numero']) <=> ((int) $b['numero']);
        });

        return $salida;
    }

    /**
     * Si la serie no tuvo comprobantes en la ventana, igual se compara el último
     * número del ERP contra el último autorizado en ARCA. Así entra una NC que
     * ARCA emitió después del último comprobante local, aunque ese último sea viejo.
     *
     * @param  array<int, true>  $revisados
     * @param  list<array<string, mixed>>  $salida
     */
    private function agregarPuntaSerieQuieta(Puntoventa $pv, int $tipoFiltro, int $punta, array $revisados, array &$salida): void
    {
        $filas = DB::table('venta')
            ->where('puntoventa_id', $pv->id)
            ->where('codigo_afip', '>', 0)
            ->groupBy('codigo_afip', DB::raw("SUBSTRING_INDEX(codigo, '-', 1)"))
            ->selectRaw("codigo_afip, SUBSTRING_INDEX(codigo, '-', 1) as prefijo, MAX(numerocomprobante) as maximo")
            ->get();

        $maxPorTipo = [];
        foreach ($filas as $fila) {
            $codigoAfip = TipotransaccionCodigoAfipSupport::codigoAfipDesdeVentaGrabada(
                (int) $fila->codigo_afip,
                (string) $fila->prefijo.'-00000-00000000',
            );
            if ($codigoAfip <= 0 || ($tipoFiltro > 0 && $codigoAfip !== $tipoFiltro)) {
                continue;
            }
            $maxPorTipo[$codigoAfip] = max($maxPorTipo[$codigoAfip] ?? 0, (int) $fila->maximo);
        }

        $ya = [];
        foreach ($salida as $candidato) {
            if ((int) $candidato['puntoventa']->id === (int) $pv->id) {
                $ya[(int) $candidato['codigo_afip'].'|'.(int) $candidato['numero']] = true;
            }
        }

        foreach ($maxPorTipo as $codigoAfip => $maximo) {
            if ($maximo <= 0 || isset($revisados[$codigoAfip])) {
                continue;
            }
            try {
                $ultimo = $this->ultimoAutorizadoSiCorresponde($pv, (int) $codigoAfip);
            } catch (Throwable $e) {
                $this->registrarFalloUltimoArca($pv, (int) $codigoAfip, $e);
                continue;
            }
            if ($ultimo === null) {
                continue;
            }
            $hasta = min((int) $ultimo, $maximo + $punta);
            if ($hasta <= $maximo) {
                continue;
            }

            $resueltos = FacturacionHuecoArca::query()
                ->where('puntoventa_id', $pv->id)
                ->where('codigo_afip', $codigoAfip)
                ->whereBetween('numerocomprobante', [$maximo + 1, $hasta])
                ->whereIn('estado', [
                    FacturacionHuecoArca::CARGADO,
                    FacturacionHuecoArca::ANULADO,
                    FacturacionHuecoArca::REVISAR,
                    FacturacionHuecoArca::INEXISTENTE,
                    FacturacionHuecoArca::OMITIDO,
                ])
                ->pluck('numerocomprobante')
                ->all();
            $saltear = [];
            foreach ($resueltos as $nro) {
                $saltear[(int) $nro] = true;
            }

            for ($n = $maximo + 1; $n <= $hasta; $n++) {
                if (isset($ya[$codigoAfip.'|'.$n]) || isset($saltear[$n])) {
                    continue;
                }
                $salida[] = [
                    'puntoventa' => $pv,
                    'codigo_afip' => (int) $codigoAfip,
                    'numero' => $n,
                    'forzado' => false,
                    'en_punta' => true,
                ];
            }
        }
    }

    private static function prioridadTipo(int $codigoAfip): int
    {
        $base = $codigoAfip >= 200 && $codigoAfip < 250 ? $codigoAfip - 200 : $codigoAfip;

        // Facturas primero: en El Bierzo las NC del PV 10 son NCP de Anita y, si van
        // adelante, el cupo diario no llega a una FAC autorizada que el ERP no grabó.
        return match (true) {
            in_array($base, [1, 6, 11, 51], true) => 0,
            in_array($base, [2, 7, 12, 52], true) => 1,
            default => 2,
        };
    }

    /**
     * @param  array{puntoventa: Puntoventa, codigo_afip: int, numero: int}  $candidato
     * @return array<string, mixed>
     */
    private function procesar(array $candidato, bool $dryRun, int $dias): array
    {
        /** @var Puntoventa $pv */
        $pv = $candidato['puntoventa'];
        $codigoAfip = (int) $candidato['codigo_afip'];
        $numero = (int) $candidato['numero'];
        $base = $this->filaBase($pv, $codigoAfip, $numero);

        if (! $pv->esOrigenEmisionErp()) {
            return $base + [
                'estado' => 'omitido',
                'detalle' => 'El punto de venta tiene origen externo: no entra al control de huecos.',
            ];
        }

        $ya = $this->ventaYaGrabada($pv, $codigoAfip, $numero);
        if ($ya !== null) {
            return $base + [
                'estado' => 'ya_existe',
                'detalle' => 'Ya está en el ERP: '.$ya->codigo,
                'venta_id' => (int) $ya->id,
            ];
        }

        // Anita también emite en este PV (p. ej. NCP de descuentos): se omite antes de
        // consultar ARCA, así una caída de ARCA no lo informa como error.
        if (self::esMtxca($pv)) {
            try {
                $tipoAnita = $this->tipoEnAnita($pv, $codigoAfip, $numero);
            } catch (Throwable $e) {
                return $this->cerrar($base, FacturacionHuecoArca::ERROR, $e->getMessage(), $dryRun, true);
            }
            if ($tipoAnita !== null) {
                return $this->cerrar($base, FacturacionHuecoArca::OMITIDO, 'Emitido desde Anita como '.$tipoAnita.'.', $dryRun, false);
            }
        }

        try {
            $consulta = $this->consultar($pv, $codigoAfip, $numero);
        } catch (Throwable $e) {
            return $this->cerrar($base, FacturacionHuecoArca::ERROR, $e->getMessage(), $dryRun, true);
        }

        if ($consulta['estado'] !== 'autorizado') {
            $estadoConsulta = (string) $consulta['estado'];
            $detalleConsulta = (string) ($consulta['detalle'] ?? '');
            $notificarConsulta = $estadoConsulta === FacturacionHuecoArca::ERROR
                || ($estadoConsulta === FacturacionHuecoArca::OMITIDO && str_contains($detalleConsulta, 'a mano'));
            $extra = isset($consulta['arca']) && is_array($consulta['arca'])
                ? $this->datosArca($consulta['arca'])
                : [];

            return $this->cerrar($base + $extra, $estadoConsulta, $detalleConsulta, $dryRun, $notificarConsulta);
        }

        $arca = $consulta['arca'];
        $fecha = (string) $arca['fecha'];
        $corte = Carbon::today()->subDays($dias)->toDateString();
        if ($fecha !== '' && $fecha < $corte && empty($candidato['forzado']) && empty($candidato['en_punta'])) {
            return $this->cerrar($base, FacturacionHuecoArca::OMITIDO, 'Fecha ARCA '.$fecha.' anterior a la ventana.', $dryRun, false);
        }

        if (self::esMtxca($pv)) {
            return $this->procesarMtxca($pv, $codigoAfip, $numero, $arca, $base, $dryRun);
        }

        try {
            $armado = $this->armar($pv, $codigoAfip, $numero, $arca, $candidato);
        } catch (Throwable $e) {
            $esTributo = str_contains($e->getMessage(), 'percepciones');
            return $this->cerrar(
                $base + $this->datosArca($arca),
                $esTributo ? FacturacionHuecoArca::OMITIDO : FacturacionHuecoArca::ERROR,
                $e->getMessage(),
                $dryRun,
                true,
            );
        }

        if ($dryRun) {
            try {
                $calculo = $this->facturacion->calculaFacturaGeneral($armado['payload']);
            } catch (Throwable $e) {
                return $base + $this->datosArca($arca) + [
                    'estado' => 'preview_error',
                    'detalle' => $e->getMessage(),
                    'notificar' => false,
                ];
            }
            if (! is_array($calculo) || isset($calculo['error'])) {
                return $base + $this->datosArca($arca) + [
                    'estado' => 'preview_error',
                    'detalle' => (string) ($calculo['error'] ?? 'No se pudo calcular el comprobante.'),
                    'notificar' => false,
                ];
            }
            $total = round(abs((float) ($calculo['totalcomprobante'] ?? 0)), 2);
            $diff = abs($total - (float) $arca['imp_total']);
            $conNc = self::anularConNc() && self::esFacturaAnulable($codigoAfip);

            return $base + $this->datosArca($arca) + [
                'estado' => $diff <= self::TOLERANCIA_TOTAL ? 'preview' : 'preview_error',
                'detalle' => $diff <= self::TOLERANCIA_TOTAL
                    ? 'Se cargaría '.$armado['cliente'].' por '.$total
                        .($conNc ? $this->previewAnulacion($armado['payload'], $codigoAfip, $numero, $fecha, $total) : '').'.'
                    : 'El total calculado '.$total.' no cierra con ARCA '.$arca['imp_total'],
                'total' => $total,
                'cliente' => $armado['cliente'],
                'notificar' => false,
            ];
        }

        try {
            $cargado = DB::transaction(function () use ($armado, $arca): array {
                $resultado = $this->facturacion->generaComprobanteGeneral($armado['payload']);
                if (! is_array($resultado) || ! empty($resultado['error'])) {
                    throw new \RuntimeException((string) ($resultado['mensaje'] ?? $resultado['error'] ?? 'Error al grabar la venta.'));
                }
                $ventaId = (int) ($resultado['venta_id'] ?? 0);
                $venta = Venta::query()->find($ventaId);
                if ($venta === null) {
                    throw new \RuntimeException('La grabación no devolvió la venta.');
                }
                $diff = abs(round(abs((float) $venta->total), 2) - (float) $arca['imp_total']);
                if ($diff > self::TOLERANCIA_TOTAL) {
                    throw new \RuntimeException(sprintf(
                        'Total ERP %.2f no cierra con ARCA %.2f.',
                        abs((float) $venta->total),
                        (float) $arca['imp_total'],
                    ));
                }
                $pendiente = $resultado['cae_pendiente'] ?? null;
                if (! is_array($pendiente)) {
                    throw new \RuntimeException('Faltó el CAE pendiente para aplicar el de ARCA.');
                }
                $this->facturacion->completarSolicitudCaePendiente(
                    $pendiente,
                    false,
                    [
                        'cae' => (string) $arca['cae'],
                        'fechavencimientocae' => (string) $arca['vto'],
                    ],
                    true,
                );
                $venta->refresh();

                return [
                    'venta_id' => (int) $venta->id,
                    'codigo' => (string) $venta->codigo,
                    'total' => round((float) $venta->total, 2),
                    'cae' => (string) $venta->cae,
                ];
            });
        } catch (Throwable $e) {
            Log::error('facturacion.hueco_arca.carga', [
                'puntoventa' => $pv->codigo,
                'codigo_afip' => $codigoAfip,
                'numero' => $numero,
                'error' => $e->getMessage(),
            ]);

            return $this->cerrar($base + $this->datosArca($arca), FacturacionHuecoArca::ERROR, $e->getMessage(), false, true);
        }

        Log::info('facturacion.hueco_arca.cargado', $cargado + [
            'puntoventa' => $pv->codigo,
            'numero' => $numero,
        ]);

        $fila = $base + $this->datosArca($arca) + $cargado + [
            'cliente' => $armado['cliente'],
            'fecha' => $fecha,
            'asociado' => (string) ($arca['asociado'] ?? ''),
            'url_pdf' => urlAppAbsoluta('ventas/listaunafacturapdf/'.$cargado['venta_id']),
            'url_editar' => urlAppAbsoluta('ventas/factura/'.$cargado['venta_id'].'/editar'),
        ];

        $resultadoCarga = $this->cerrar($fila, FacturacionHuecoArca::CARGADO, 'Cargado '.$cargado['codigo'], false, true);

        if (! self::anularConNc() || ! self::esFacturaAnulable($codigoAfip)) {
            return $resultadoCarga;
        }

        $venta = Venta::query()->find($cargado['venta_id']);
        if ($venta === null) {
            return $resultadoCarga;
        }

        return $this->anular($venta, $fila);
    }

    /**
     * @return array{estado: string, detalle?: string, arca?: array<string, mixed>}
     */
    private function consultar(Puntoventa $pv, int $codigoAfip, int $numero): array
    {
        if (self::esMtxca($pv)) {
            return $this->consultarMtxca($pv, $codigoAfip, $numero);
        }

        $result = $this->arca->feCompConsultar((int) $pv->empresa_id, (int) $pv->codigo, $codigoAfip, $numero);
        $errores = $this->erroresArca($result);
        $rg = $result->ResultGet ?? null;
        if ($rg === null) {
            $texto = $errores === [] ? 'ARCA no devolvió el comprobante.' : implode(' | ', $errores);
            $inexistente = $errores === [] || $this->esInexistente($texto);

            return [
                'estado' => $inexistente ? FacturacionHuecoArca::INEXISTENTE : FacturacionHuecoArca::ERROR,
                'detalle' => $texto,
            ];
        }

        $resultado = strtoupper(trim((string) ($rg->Resultado ?? '')));
        if (! in_array($resultado, ['A', 'P'], true)) {
            return [
                'estado' => FacturacionHuecoArca::OMITIDO,
                'detalle' => 'Resultado ARCA '.$resultado,
            ];
        }

        $cae = trim((string) ($rg->CodAutorizacion ?? ''));
        $vto = trim((string) ($rg->FchVto ?? ''));
        if ($cae === '' || $vto === '') {
            return [
                'estado' => FacturacionHuecoArca::ERROR,
                'detalle' => 'ARCA no informó CAE o vencimiento.',
            ];
        }

        $tributo = round((float) ($rg->ImpTrib ?? 0), 2);
        if ($tributo > self::TOLERANCIA_TOTAL) {
            return [
                'estado' => FacturacionHuecoArca::OMITIDO,
                'detalle' => 'Tiene percepciones o tributos por '.number_format($tributo, 2, ',', '.').'. Hay que cargarlo a mano.',
                'arca' => $this->arcaDesdeResultado($rg, $cae, $vto),
            ];
        }

        return [
            'estado' => 'autorizado',
            'arca' => $this->arcaDesdeResultado($rg, $cae, $vto),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function arcaDesdeResultado(object $rg, string $cae, string $vto): array
    {
        return [
            'cae' => $cae,
            'vto' => $vto,
            'fecha' => $this->fechaArca((string) ($rg->CbteFch ?? '')),
            'imp_total' => round((float) ($rg->ImpTotal ?? 0), 2),
            'imp_neto' => round((float) ($rg->ImpNeto ?? 0), 2),
            'imp_iva' => round((float) ($rg->ImpIVA ?? 0), 2),
            'imp_op_ex' => round((float) ($rg->ImpOpEx ?? 0), 2),
            'imp_tot_conc' => round((float) ($rg->ImpTotConc ?? 0), 2),
            'doc_tipo' => (int) ($rg->DocTipo ?? 99),
            'doc_nro' => preg_replace('/\D+/', '', (string) ($rg->DocNro ?? '')) ?: '0',
            'mon_id' => strtoupper(trim((string) ($rg->MonId ?? 'PES'))),
            'mon_cotiz' => (float) ($rg->MonCotiz ?? 1),
            'alicuotas' => $this->alicuotas($rg),
            'asociado' => $this->textoAsociado($rg),
        ];
    }

    /**
     * @param  array<string, mixed>  $arca
     * @return array{payload: array<string, mixed>, cliente: string}
     */
    private function armar(Puntoventa $pv, int $codigoAfip, int $numero, array $arca, array $candidato = []): array
    {
        $receptor = null;
        try {
            $cliente = $this->resolverCliente((int) $arca['doc_tipo'], (string) $arca['doc_nro']);
        } catch (\RuntimeException $e) {
            $docNro = (string) $arca['doc_nro'];
            $mensaje = $e->getMessage();
            $sinFicha = str_contains($mensaje, 'Ningún cliente')
                || str_contains($mensaje, 'consumidor final')
                || str_contains($mensaje, 'clientes con el documento');
            if (! $sinFicha) {
                throw $e;
            }
            $cliente = Cliente::query()->where('codigo', '0')->orderBy('id')->first();
            if ($cliente === null) {
                throw $e;
            }
            $nombre = trim((string) ($candidato['nombre_receptor'] ?? ''));
            if ($nombre === '' && $docNro !== '' && $docNro !== '0') {
                $nombre = 'DNI '.$docNro;
            }
            if ($nombre === '') {
                $nombre = (string) $cliente->nombre;
            }
            $receptor = [
                'nombre' => $nombre,
                'numerodocumento' => ($docNro !== '' && $docNro !== '0') ? $docNro : '0',
            ];
        }
        $tipo = $this->resolverTipo($pv, $codigoAfip);
        $moneda = $this->resolverMoneda((string) $arca['mon_id']);
        $lineas = $this->lineas($arca);
        $fecha = (string) $arca['fecha'] !== '' ? (string) $arca['fecha'] : Carbon::today()->toDateString();
        $leyenda = 'Autorizado en ARCA y recuperado porque no había quedado en el ERP. No mueve stock.';
        if ((string) $arca['asociado'] !== '') {
            $leyenda .= ' '.$arca['asociado'];
        }
        $leyenda = mb_substr($leyenda, 0, 240);

        $n = count($lineas);
        $totalAbs = round(abs((float) ($arca['imp_total'] ?? 0)), 2);
        $mediosAsiento = $this->mediosParaAsiento($pv, $totalAbs);
        $opcionesEmision = [
            'omitir_movimiento_stock' => true,
            'omitir_solicitud_arca_cae' => true,
            'omitir_sincronizacion_anita' => true,
            'omitir_stkmov_anita' => true,
            'omitir_numera_anita_fin' => true,
            'fechajornada' => $fecha,
            'origen_hueco_arca' => true,
        ];
        // Contado de local/marketplace: Debe en el medio (L-MERCADOLIBRE, etc.), no en deudores,
        // y sin abrir cuenta corriente del consumidor final.
        if ($mediosAsiento !== []) {
            $opcionesEmision['asiento_medios_pago'] = $mediosAsiento;
            $opcionesEmision['omitir_cuenta_corriente'] = true;
        }
        // Ferli exige motivo en NC de mostrador; la recuperación no tiene uno del operador.
        if ($tipo->esNotaCredito() && NotaCreditoMotivoFabricaSupport::habilitado()) {
            $motivo = MotivoDevolucionSupport::defaultParaRecuperacionArca(soloFabrica: true);
            if ($motivo === null) {
                throw new \RuntimeException(
                    'No hay un motivo de devolución activo de fábrica para recuperar la NC de ARCA.'
                );
            }
            $opcionesEmision['motivo_devolucion_id'] = (int) $motivo->id;
        }

        $payload = [
            '_sin_guardar_preferencia' => true,
            'tipotransaccion_id' => (int) $tipo->id,
            'puntoventa_id' => (int) $pv->id,
            'fechafactura' => $fecha,
            'leyendafactura' => $leyenda,
            'cliente_id' => (int) $cliente->id,
            'moneda_id' => (int) $moneda['id'],
            'cotizacion' => $moneda['cotizacion'] > 0 ? $moneda['cotizacion'] : (float) ($arca['mon_cotiz'] ?: 1),
            'descuentopie' => 0,
            'descuentolinea' => 0,
            'descuentoimportepie' => 0,
            'articulo_ids' => array_fill(0, $n, 0),
            'cantidades' => array_fill(0, $n, 1),
            'precios' => array_column($lineas, 'base'),
            'descripcionarticulos' => array_column($lineas, 'detalle'),
            'impuesto_ids' => array_column($lineas, 'impuesto_id'),
            'incluyeimpuestos' => array_fill(0, $n, 'N'),
            'omitir_percepciones' => true,
            'numerocomprobante_forzado' => $numero,
            'letra_forzada' => $this->letraDesdeCodigoAfip($codigoAfip),
            'opciones_emision' => $opcionesEmision,
        ];
        if ($receptor !== null) {
            $payload['venta_receptor'] = $receptor;
        }
        if ((int) ($pv->actividad_arca_id ?? 0) > 0) {
            $payload['actividad_arca_id'] = (int) $pv->actividad_arca_id;
        }
        if ((int) $moneda['id'] === 1) {
            $payload['cotizacion'] = 1;
        }

        return [
            'payload' => $payload,
            'cliente' => (string) ($receptor['nombre'] ?? $cliente->nombre),
        ];
    }

    /**
     * @return array{estado: string, detalle?: string, arca?: array<string, mixed>}
     */
    private function consultarMtxca(Puntoventa $pv, int $codigoAfip, int $numero): array
    {
        $leido = FacturacionHuecoArcaMtxcaSupport::leerRespuesta(
            $this->arcaMtxca->consultarComprobante((int) $pv->empresa_id, (int) $pv->codigo, $codigoAfip, $numero)
        );
        if ($leido['comprobante'] === null) {
            return [
                'estado' => $leido['inexistente'] ? FacturacionHuecoArca::INEXISTENTE : FacturacionHuecoArca::ERROR,
                'detalle' => $leido['errores'] === [] ? 'ARCA no devolvió el comprobante.' : implode(' | ', $leido['errores']),
            ];
        }

        $arca = FacturacionHuecoArcaMtxcaSupport::arcaDesdeComprobante($leido['comprobante']);
        if ($arca['cae'] === '' || $arca['vto'] === '') {
            return [
                'estado' => FacturacionHuecoArca::ERROR,
                'detalle' => 'ARCA no informó CAE o vencimiento.',
            ];
        }

        return [
            'estado' => 'autorizado',
            'arca' => $arca,
        ];
    }

    /**
     * Factura MTXCA autorizada en ARCA y ausente en el ERP: se graba con los ítems de ARCA
     * (stock, percepciones y Anita del circuito de mostrador) y se anula con NC.
     *
     * @param  array<string, mixed>  $arca
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function procesarMtxca(Puntoventa $pv, int $codigoAfip, int $numero, array $arca, array $base, bool $dryRun): array
    {
        $datos = $base + $this->datosArca($arca) + ['modo' => 'mtxca'];

        if (! self::esFacturaAnulable($codigoAfip)) {
            return $this->cerrar(
                $datos,
                FacturacionHuecoArca::OMITIDO,
                TipotransaccionCodigoAfipSupport::etiqueta($codigoAfip).' autorizado en ARCA, sin registrar en el ERP ni en Anita. Hay que cargarlo a mano.',
                $dryRun,
                true,
            );
        }

        try {
            $armado = $this->armarMtxca($pv, $codigoAfip, $numero, $arca);
            $calculo = $this->facturacion->calculaFacturaGeneral($armado['payload']);
        } catch (Throwable $e) {
            return $this->cerrar($datos, FacturacionHuecoArca::ERROR, $e->getMessage(), $dryRun, true);
        }
        if (! is_array($calculo) || isset($calculo['error'])) {
            return $this->cerrar(
                $datos,
                FacturacionHuecoArca::ERROR,
                (string) ($calculo['error'] ?? 'No se pudo calcular el comprobante.'),
                $dryRun,
                true,
            );
        }
        $total = round(abs((float) ($calculo['totalcomprobante'] ?? 0)), 2);
        $datos['cliente'] = $armado['cliente'];
        if (abs($total - (float) $arca['imp_total']) > self::TOLERANCIA_TOTAL) {
            return $this->cerrar(
                $datos,
                FacturacionHuecoArca::ERROR,
                sprintf('El total calculado %.2f no cierra con ARCA %.2f.', $total, (float) $arca['imp_total']),
                $dryRun,
                true,
            );
        }

        if ($dryRun) {
            $accion = 'Se cargaría '.$armado['cliente'].' por '.number_format($total, 2, ',', '.');
            if (self::anularConNc()) {
                $accion .= $this->previewAnulacion($armado['payload'], $codigoAfip, $numero, (string) $arca['fecha'], $total);
            }

            return $datos + [
                'estado' => 'preview',
                'detalle' => $accion.'.',
                'total' => $total,
                'notificar' => false,
            ];
        }

        try {
            $resultado = $this->facturacion->generaComprobanteGeneral($armado['payload']);
            if (! is_array($resultado) || ! empty($resultado['error'])) {
                throw new \RuntimeException((string) ($resultado['mensaje'] ?? $resultado['error'] ?? 'Error al grabar la venta.'));
            }
            $venta = Venta::query()->find((int) ($resultado['venta_id'] ?? 0));
            if ($venta === null) {
                throw new \RuntimeException('La grabación no devolvió la venta.');
            }
        } catch (Throwable $e) {
            Log::error('facturacion.hueco_arca.carga', [
                'puntoventa' => $pv->codigo,
                'codigo_afip' => $codigoAfip,
                'numero' => $numero,
                'error' => $e->getMessage(),
            ]);

            return $this->cerrar($datos, FacturacionHuecoArca::ERROR, $e->getMessage(), false, true);
        }

        $fila = $datos + $this->datosVenta($venta) + ['asociado' => (string) ($arca['asociado'] ?? '')];
        try {
            $pendiente = $resultado['cae_pendiente'] ?? null;
            if (! is_array($pendiente)) {
                throw new \RuntimeException('Faltó el CAE pendiente para aplicar el de ARCA.');
            }
            $this->facturacion->completarSolicitudCaePendiente(
                $pendiente,
                false,
                [
                    'cae' => (string) $arca['cae'],
                    'fechavencimientocae' => (string) $arca['vto'],
                ],
                false,
            );
            $venta->refresh();
            $diff = abs(round(abs((float) $venta->total), 2) - (float) $arca['imp_total']);
            if ($diff > self::TOLERANCIA_TOTAL) {
                throw new \RuntimeException(sprintf(
                    'Total ERP %.2f no cierra con ARCA %.2f.',
                    abs((float) $venta->total),
                    (float) $arca['imp_total'],
                ));
            }
        } catch (Throwable $e) {
            Log::error('facturacion.hueco_arca.cae', ['venta_id' => $venta->id, 'error' => $e->getMessage()]);

            return $this->cerrar($fila, FacturacionHuecoArca::ERROR, 'Se grabó '.$venta->codigo.', revisarlo: '.$e->getMessage(), false, true);
        }

        Log::info('facturacion.hueco_arca.cargado', [
            'venta_id' => (int) $venta->id,
            'codigo' => (string) $venta->codigo,
            'cae' => (string) $venta->cae,
        ]);

        if (! self::anularConNc()) {
            return $this->cerrar($fila, FacturacionHuecoArca::CARGADO, 'Cargado '.$venta->codigo, false, true);
        }
        $this->cerrar($fila, FacturacionHuecoArca::CARGADO, 'Cargado '.$venta->codigo, false, false);

        return $this->anular($venta, $fila);
    }

    /**
     * @param  array<string, mixed>  $arca
     * @return array{payload: array<string, mixed>, cliente: string}
     */
    private function armarMtxca(Puntoventa $pv, int $codigoAfip, int $numero, array $arca): array
    {
        try {
            $cliente = $this->resolverCliente((int) $arca['doc_tipo'], (string) $arca['doc_nro']);
        } catch (\RuntimeException $e) {
            $cliente = str_contains($e->getMessage(), 'clientes con el documento')
                ? $this->clienteDeLaRefacturacion($pv, $arca)
                : null;
            if ($cliente === null) {
                throw $e;
            }
        }
        $tipo = $this->resolverTipo($pv, $codigoAfip);
        $moneda = $this->resolverMoneda((string) $arca['mon_id']);
        $letra = $this->letraDesdeCodigoAfip($codigoAfip);
        $lineas = FacturacionHuecoArcaMtxcaSupport::lineas($arca, $letra !== 'A');
        $fecha = (string) $arca['fecha'] !== '' ? (string) $arca['fecha'] : Carbon::today()->toDateString();
        $leyenda = 'Autorizado en ARCA y recuperado porque no había quedado en el ERP.';
        if ((string) $arca['asociado'] !== '') {
            $leyenda .= ' '.$arca['asociado'];
        }
        $n = count($lineas);

        $payload = [
            '_sin_guardar_preferencia' => true,
            'sircip_circuito' => true,
            'tipotransaccion_id' => (int) $tipo->id,
            'puntoventa_id' => (int) $pv->id,
            'fechafactura' => $fecha,
            'leyendafactura' => mb_substr($leyenda, 0, 240),
            'cliente_id' => (int) $cliente->id,
            'moneda_id' => (int) $moneda['id'],
            'cotizacion' => (int) $moneda['id'] === 1
                ? 1
                : ($moneda['cotizacion'] > 0 ? $moneda['cotizacion'] : (float) ($arca['mon_cotiz'] ?: 1)),
            'descuentopie' => 0,
            'descuentolinea' => 0,
            'descuentoimportepie' => 0,
            'articulo_ids' => array_column($lineas, 'articulo_id'),
            'concepto_venta_ids' => array_column($lineas, 'concepto_venta_id'),
            'cantidades' => array_column($lineas, 'cantidad'),
            'precios' => array_column($lineas, 'precio'),
            'descuentos' => array_fill(0, $n, 0),
            'descripcionarticulos' => array_column($lineas, 'detalle'),
            'impuesto_ids' => array_column($lineas, 'impuesto_id'),
            'incluyeimpuestos' => array_fill(0, $n, '2'),
            'numerocomprobante_forzado' => $numero,
            'letra_forzada' => $letra,
            'omitir_envio_mail_automatico' => true,
            'opciones_emision' => [
                'omitir_solicitud_arca_cae' => true,
                'fechajornada' => $fecha,
                'origen_hueco_arca' => true,
            ],
        ];
        $listaNeta = DB::table('listaprecio')->whereIn('incluyeimpuesto', ['2', 'N'])->orderBy('id')->value('id');
        if ($listaNeta !== null) {
            $payload['listaprecio_id'] = (int) $listaNeta;
        }
        if ((int) ($pv->actividad_arca_id ?? 0) > 0) {
            $payload['actividad_arca_id'] = (int) $pv->actividad_arca_id;
        }

        return [
            'payload' => $payload,
            'cliente' => (string) $cliente->nombre,
        ];
    }

    /**
     * Documento compartido por varios clientes: el de la venta que se volvió a facturar
     * (mismo PV, fecha y total), si es uno solo.
     *
     * @param  array<string, mixed>  $arca
     */
    private function clienteDeLaRefacturacion(Puntoventa $pv, array $arca): ?Cliente
    {
        $docNro = (string) $arca['doc_nro'];
        $formas = [$docNro];
        if (strlen($docNro) === 11) {
            $formas[] = substr($docNro, 0, 2).'-'.substr($docNro, 2, 8).'-'.substr($docNro, 10, 1);
        }
        $ids = Cliente::query()->whereIn('numerodocumento', $formas)->pluck('id')->all();
        $total = (float) $arca['imp_total'];
        $deVentas = Venta::query()
            ->where('puntoventa_id', $pv->id)
            ->whereIn('cliente_id', $ids)
            ->whereDate('fecha', (string) $arca['fecha'])
            ->whereBetween(DB::raw('ABS(total)'), [$total - self::TOLERANCIA_TOTAL, $total + self::TOLERANCIA_TOTAL])
            ->distinct()
            ->pluck('cliente_id')
            ->all();

        return count($deVentas) === 1 ? Cliente::query()->find((int) $deVentas[0]) : null;
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    private function anular(Venta $factura, array $fila): array
    {
        $codigoAfip = (int) $fila['codigo_afip'];
        $existente = $this->notaCreditoDeAnulacion($factura);
        $reemplazo = $this->refacturacionDe($factura, $codigoAfip);
        if ($reemplazo !== null) {
            $fila['reemplazo'] = (string) $reemplazo->codigo;
            $fila['url_reemplazo'] = urlAppAbsoluta('ventas/factura/'.$reemplazo->id.'/editar');
        }
        if ($existente !== null) {
            return $this->cerrar(
                $fila + $this->datosNotaCredito($existente),
                FacturacionHuecoArca::ANULADO,
                'Cargado '.$factura->codigo.' y anulado con '.$existente->codigo.'.',
                false,
                true,
            );
        }

        if ($reemplazo === null) {
            $fila['parecidas'] = FacturacionHuecoArcaRefacturacionSupport::parecidas(
                (int) $factura->cliente_id,
                (int) $factura->moneda_id,
                (int) $factura->puntoventa_id,
                $codigoAfip,
                (int) $factura->numerocomprobante,
                (string) $factura->fecha,
                (float) $factura->total,
            );
            Log::warning('facturacion.hueco_arca.revisar', [
                'venta_id' => (int) $factura->id,
                'codigo' => (string) $factura->codigo,
                'parecidas' => $fila['parecidas'],
            ]);

            return $this->cerrar(
                $fila,
                FacturacionHuecoArca::REVISAR,
                'Cargado '.$factura->codigo.' sin anular: no se encontró otra factura del mismo cliente por el mismo total. Hay que revisarlo a mano.',
                false,
                true,
            );
        }

        try {
            $nc = $this->anulacion->emitir($factura);
        } catch (Throwable $e) {
            Log::error('facturacion.hueco_arca.anulacion', ['venta_id' => $factura->id, 'error' => $e->getMessage()]);

            return $this->cerrar(
                $fila + ['nc_pendiente' => true],
                FacturacionHuecoArca::CARGADO,
                'Cargado '.$factura->codigo.'. Falló la NC que lo anula (se reintenta en la próxima corrida): '.$e->getMessage(),
                false,
                true,
            );
        }

        $notaCredito = Venta::query()->find($nc['venta_id']);
        Log::info('facturacion.hueco_arca.anulado', ['venta_id' => $factura->id] + $nc);

        return $this->cerrar(
            $fila + ($notaCredito !== null ? $this->datosNotaCredito($notaCredito) : []),
            FacturacionHuecoArca::ANULADO,
            'Cargado '.$factura->codigo.' y anulado con '.$nc['codigo'].($nc['cae'] !== '' ? ' (CAE '.$nc['cae'].')' : '').'.',
            false,
            true,
        );
    }

    /**
     * Facturas (WSFE o MTXCA) recuperadas en una corrida anterior cuya NC no salió, y las
     * que quedaron para revisar sin que el mail llegara a salir. Las ya avisadas no se tocan.
     *
     * @param  array{puntoventa?: ?string, tipo?: ?int}  $opciones
     * @return list<FacturacionHuecoArca>
     */
    private function cargadosSinAnular(array $opciones): array
    {
        $webservices = self::mtxcaHabilitado() ? ['wsfev1', 'wsmtxca'] : ['wsfev1'];
        $pvQuery = Puntoventa::query()
            ->where('modofacturacion', 'C')
            ->whereIn('webservice', $webservices);
        $this->aplicarFiltroOrigenErp($pvQuery);

        $pvFiltro = trim((string) ($opciones['puntoventa'] ?? ''));
        if ($pvFiltro !== '') {
            $pvQuery->where('codigo', str_pad($pvFiltro, 5, '0', STR_PAD_LEFT));
        }

        $pvIds = $pvQuery->pluck('id');
        if ($pvIds->isEmpty()) {
            return [];
        }

        $tipo = (int) ($opciones['tipo'] ?? 0);

        return FacturacionHuecoArca::query()
            ->where(function ($q): void {
                $q->where('estado', FacturacionHuecoArca::CARGADO)
                    ->orWhere(function ($q2): void {
                        $q2->where('estado', FacturacionHuecoArca::REVISAR)->whereNull('avisado_at');
                    });
            })
            ->whereIn('puntoventa_id', $pvIds)
            ->whereNotNull('venta_id')
            ->whereIn('codigo_afip', $tipo > 0 ? [$tipo] : [1, 6, 11, 51])
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function reintentarAnulacion(FacturacionHuecoArca $hueco, bool $dryRun): array
    {
        $pv = Puntoventa::query()->find($hueco->puntoventa_id);
        if ($pv !== null && ! $pv->esOrigenEmisionErp()) {
            return [
                'puntoventa_id' => (int) $hueco->puntoventa_id,
                'puntoventa' => (string) $pv->codigo,
                'empresa_id' => (int) $hueco->empresa_id,
                'tipo' => TipotransaccionCodigoAfipSupport::etiqueta((int) $hueco->codigo_afip),
                'codigo_afip' => (int) $hueco->codigo_afip,
                'numero' => (int) $hueco->numerocomprobante,
                'notificar' => false,
                'estado' => 'omitido',
                'detalle' => 'El punto de venta tiene origen externo: no entra al control de huecos.',
            ];
        }
        $codigoAfip = (int) $hueco->codigo_afip;
        $base = [
            'puntoventa_id' => (int) $hueco->puntoventa_id,
            'puntoventa' => (string) ($pv->codigo ?? ''),
            'empresa_id' => (int) $hueco->empresa_id,
            'tipo' => TipotransaccionCodigoAfipSupport::etiqueta($codigoAfip),
            'codigo_afip' => $codigoAfip,
            'numero' => (int) $hueco->numerocomprobante,
            'notificar' => false,
            'cae' => $hueco->cae,
            'imp_total' => $hueco->importe,
            'fecha' => $hueco->fecha_comprobante?->toDateString() ?? '',
            'modo' => ($pv !== null && self::esMtxca($pv)) ? 'mtxca' : 'resumen',
        ];

        $factura = Venta::query()->find((int) $hueco->venta_id);
        if ($factura === null) {
            return $this->cerrar($base, FacturacionHuecoArca::ERROR, 'La venta recuperada ya no está en el ERP.', $dryRun, true);
        }
        $fila = $base + $this->datosVenta($factura);

        if ($dryRun) {
            try {
                $existente = $this->notaCreditoDeAnulacion($factura);
                $reemplazo = $existente === null ? $this->refacturacionDe($factura, $codigoAfip) : null;
                if ($existente === null && $reemplazo === null) {
                    return $fila + [
                        'estado' => 'preview',
                        'detalle' => 'No se anularía '.$factura->codigo.': no se encontró la factura que la reemplaza. Quedaría para revisar.',
                        'notificar' => false,
                    ];
                }
                $detalle = $existente !== null
                    ? 'Ya tiene la NC '.$existente->codigo.'; se marcaría anulado.'
                    : 'Reemplazada por '.$reemplazo->codigo.'. Se anularía '.$factura->codigo.' con NC por '.number_format($this->anulacion->previsualizar($factura), 2, ',', '.').'.';
            } catch (Throwable $e) {
                return $fila + ['estado' => 'preview_error', 'detalle' => $e->getMessage(), 'notificar' => false];
            }

            return $fila + ['estado' => 'preview', 'detalle' => $detalle, 'notificar' => false];
        }

        return $this->anular($factura, $fila);
    }

    private function refacturacionDe(Venta $factura, int $codigoAfip): ?Venta
    {
        return FacturacionHuecoArcaRefacturacionSupport::buscar(
            (int) $factura->cliente_id,
            (int) $factura->moneda_id,
            (int) $factura->puntoventa_id,
            $codigoAfip,
            (int) $factura->numerocomprobante,
            (string) $factura->fecha,
            (float) $factura->total,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function previewAnulacion(array $payload, int $codigoAfip, int $numero, string $fecha, float $total): string
    {
        $reemplazo = FacturacionHuecoArcaRefacturacionSupport::buscar(
            (int) $payload['cliente_id'],
            (int) $payload['moneda_id'],
            (int) $payload['puntoventa_id'],
            $codigoAfip,
            $numero,
            $fecha !== '' ? $fecha : Carbon::today()->toDateString(),
            $total,
        );

        return $reemplazo !== null
            ? ' y se anularía con NC (reemplazada por '.$reemplazo->codigo.')'
            : ' sin anular: no se encontró la factura que la reemplaza, quedaría para revisar';
    }

    private function notaCreditoDeAnulacion(Venta $factura): ?Venta
    {
        $totalFactura = round(abs((float) $factura->total), 2);
        $candidatas = Venta::query()
            ->where('venta_origen_id', $factura->id)
            ->orderBy('id')
            ->get();
        foreach ($candidatas as $nc) {
            $tipo = Tipotransaccion::query()->find($nc->tipotransaccion_id);
            if ($tipo !== null && $tipo->esNotaCredito()
                && abs(round(abs((float) $nc->total), 2) - $totalFactura) <= self::TOLERANCIA_TOTAL) {
                return $nc;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function filaBase(Puntoventa $pv, int $codigoAfip, int $numero): array
    {
        return [
            'puntoventa_id' => (int) $pv->id,
            'puntoventa' => (string) $pv->codigo,
            'empresa_id' => (int) $pv->empresa_id,
            'tipo' => TipotransaccionCodigoAfipSupport::etiqueta($codigoAfip),
            'codigo_afip' => $codigoAfip,
            'numero' => $numero,
            'notificar' => false,
        ];
    }

    /**
     * Saca de la lista los números MTXCA que ya emitió Anita, con una lectura por serie,
     * para que no ocupen el cupo de la corrida ni consulten ARCA.
     * Si la lectura falla, la serie sigue igual y procesar() la verifica de a uno.
     *
     * @param  list<array<string, mixed>>  $candidatos
     * @param  list<array<string, mixed>>  $resultados
     * @return list<array<string, mixed>>
     */
    private function omitirEmitidosEnAnita(array $candidatos, bool $dryRun, array &$resultados): array
    {
        $series = [];
        foreach ($candidatos as $candidato) {
            $pv = $candidato['puntoventa'];
            if (! self::esMtxca($pv) || ! $pv->esOrigenEmisionErp()) {
                continue;
            }
            $series[(int) $pv->id.'|'.(int) $candidato['codigo_afip']][] = (int) $candidato['numero'];
        }

        $emitidos = [];
        foreach ($candidatos as $candidato) {
            $pv = $candidato['puntoventa'];
            $codigoAfip = (int) $candidato['codigo_afip'];
            $serie = (int) $pv->id.'|'.$codigoAfip;
            if (! isset($series[$serie]) || isset($emitidos[$serie])) {
                continue;
            }
            $emitidos[$serie] = [];
            $letra = $this->letraDesdeCodigoAfip($codigoAfip);
            if ($letra === '') {
                continue;
            }
            try {
                $respuesta = (new ApiAnita())->apiCall([
                    'acc' => 'list',
                    'tabla' => 'venta',
                    'campos' => 'ven_tipo,ven_nro',
                    'whereArmado' => " WHERE ven_letra = '".$letra."' AND ven_sucursal = "
                        .(int) $pv->codigo.' AND ven_nro BETWEEN '.min($series[$serie]).' AND '.max($series[$serie]).' ',
                ]);
                $lectura = ApiAnita::parsearRespuestaLista(is_string($respuesta) ? $respuesta : null);
            } catch (Throwable $e) {
                continue;
            }
            if ($lectura['error_lectura'] !== null) {
                continue;
            }
            foreach ($lectura['filas'] as $fila) {
                $venTipo = trim((string) ($fila->ven_tipo ?? ''));
                if (TipotransaccionCodigoAfipSupport::codigoAfipDesdeAnitaTipoLetra($venTipo, $letra) === $codigoAfip) {
                    $emitidos[$serie][(int) ($fila->ven_nro ?? 0)] ??= $venTipo;
                }
            }
        }

        $restantes = [];
        foreach ($candidatos as $candidato) {
            $pv = $candidato['puntoventa'];
            $codigoAfip = (int) $candidato['codigo_afip'];
            $numero = (int) $candidato['numero'];
            $tipoAnita = $emitidos[(int) $pv->id.'|'.$codigoAfip][$numero] ?? null;
            if ($tipoAnita === null || $this->ventaYaGrabada($pv, $codigoAfip, $numero) !== null) {
                $restantes[] = $candidato;
                continue;
            }
            $resultados[] = $this->cerrar(
                $this->filaBase($pv, $codigoAfip, $numero),
                FacturacionHuecoArca::OMITIDO,
                'Emitido desde Anita como '.$tipoAnita.'.',
                $dryRun,
                false,
            );
        }

        return $restantes;
    }

    /**
     * ven_tipo del comprobante en Anita con el mismo tipo ARCA, letra, sucursal y número; null si no está.
     */
    private function tipoEnAnita(Puntoventa $pv, int $codigoAfip, int $numero): ?string
    {
        $letra = $this->letraDesdeCodigoAfip($codigoAfip);
        if ($letra === '') {
            return null;
        }
        $respuesta = (new ApiAnita())->apiCall([
            'acc' => 'list',
            'tabla' => 'venta',
            'campos' => 'ven_tipo,ven_letra',
            'whereArmado' => " WHERE ven_letra = '".$letra."' AND ven_sucursal = "
                .(int) $pv->codigo.' AND ven_nro = '.$numero.' ',
        ]);
        $lectura = ApiAnita::parsearRespuestaLista(is_string($respuesta) ? $respuesta : null);
        if ($lectura['error_lectura'] !== null) {
            throw new \RuntimeException('No se pudo verificar en Anita: '.$lectura['error_lectura']);
        }
        foreach ($lectura['filas'] as $fila) {
            $venTipo = trim((string) ($fila->ven_tipo ?? ''));
            if (TipotransaccionCodigoAfipSupport::codigoAfipDesdeAnitaTipoLetra($venTipo, $letra) === $codigoAfip) {
                return $venTipo;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function datosVenta(Venta $venta): array
    {
        return [
            'venta_id' => (int) $venta->id,
            'codigo' => (string) $venta->codigo,
            'total' => round((float) $venta->total, 2),
            'cliente' => (string) $venta->nombre,
            'url_pdf' => urlAppAbsoluta('ventas/listaunafacturapdf/'.$venta->id),
            'url_editar' => urlAppAbsoluta('ventas/factura/'.$venta->id.'/editar'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function datosNotaCredito(Venta $nc): array
    {
        return [
            'nota_credito' => (string) $nc->codigo,
            'nota_credito_cae' => (string) ($nc->cae ?? ''),
            'url_nc_pdf' => urlAppAbsoluta('ventas/listaunafacturapdf/'.$nc->id),
        ];
    }

    /**
     * Contrapartida del asiento recuperado: medio único del local (ej. 608 Mercado Libre).
     * Si el local tiene varios medios (mostrador), no inventamos uno. Fallback: mapa Facturante por PV.
     *
     * @return list<array{cuentacaja_id:int,monto:float,cotizacion:float}>
     */
    private function mediosParaAsiento(Puntoventa $pv, float $totalAbs): array
    {
        $totalAbs = round(abs($totalAbs), 2);
        if ($totalAbs < 0.009) {
            return [];
        }

        $local = LocalVenta::query()
            ->where('puntoventa_id', (int) $pv->id)
            ->where('activo', true)
            ->orderBy('id')
            ->first();
        if ($local !== null) {
            $cuentas = $local->cuentacajas()
                ->whereNotNull('cuentacaja.cuentacontable_id')
                ->where('cuentacaja.cuentacontable_id', '>', 0)
                ->get(['cuentacaja.id', 'cuentacaja.cuentacontable_id']);
            if ($cuentas->count() === 1) {
                return [[
                    'cuentacaja_id' => (int) $cuentas->first()->id,
                    'monto' => $totalAbs,
                    'cotizacion' => 1.0,
                ]];
            }
        }

        return FacturanteAsientoMedioSupport::lineasDesdePrefijo((int) $pv->codigo, $totalAbs);
    }

    /**
     * @param  array<string, mixed>  $arca
     * @return list<array{base: float, impuesto_id: int, detalle: string}>
     */
    private function lineas(array $arca): array
    {
        $lineas = [];
        foreach ($arca['alicuotas'] as $alicuota) {
            $base = round((float) $alicuota['base'], 2);
            if ($base <= 0) {
                continue;
            }
            $impuesto = Impuesto::query()->where('codigoarca', (string) $alicuota['id'])->orderBy('id')->first();
            if ($impuesto === null) {
                throw new \RuntimeException('No hay impuesto para la alícuota ARCA '.$alicuota['id'].'.');
            }
            $lineas[] = [
                'base' => $base,
                'impuesto_id' => (int) $impuesto->id,
                'detalle' => 'Recuperado de ARCA — '.$impuesto->nombre,
            ];
        }

        $exento = Impuesto::query()->where('codigoarca', '3')->orderBy('id')->first();
        $extra = round((float) $arca['imp_op_ex'] + (float) $arca['imp_tot_conc'], 2);
        if ($extra > self::TOLERANCIA_TOTAL) {
            if ($exento === null) {
                throw new \RuntimeException('ARCA trae exento o no gravado y no hay impuesto exento.');
            }
            $lineas[] = [
                'base' => $extra,
                'impuesto_id' => (int) $exento->id,
                'detalle' => 'Recuperado de ARCA — exento / no gravado',
            ];
        }

        if ($lineas === []) {
            $lineas = array_merge($lineas, $this->lineasGenericas($arca));
        }

        return $lineas;
    }

    /**
     * Sin el detalle del comprobante original: un renglón que cierra con el total de ARCA.
     *
     * @param  array<string, mixed>  $arca
     * @return list<array{base: float, impuesto_id: int, detalle: string}>
     */
    private function lineasGenericas(array $arca): array
    {
        $neto = round((float) ($arca['imp_neto'] ?? 0), 2);
        $iva = round((float) ($arca['imp_iva'] ?? 0), 2);
        $total = round((float) ($arca['imp_total'] ?? 0), 2);
        if ($neto > self::TOLERANCIA_TOTAL && $iva > self::TOLERANCIA_TOTAL) {
            $tasa = round($iva / $neto * 100, 2);
            $codigoArca = match (true) {
                abs($tasa - 10.5) < 0.2 => '4',
                abs($tasa - 27) < 0.2 => '6',
                abs($tasa - 21) < 0.2 => '5',
                default => '5',
            };
            $impuesto = Impuesto::query()->where('codigoarca', $codigoArca)->orderBy('id')->first();
            if ($impuesto === null) {
                throw new \RuntimeException('No hay impuesto para armar el renglón genérico.');
            }

            return [[
                'base' => $neto,
                'impuesto_id' => (int) $impuesto->id,
                'detalle' => 'Recuperado de ARCA — genérico',
            ]];
        }
        if ($total <= self::TOLERANCIA_TOTAL) {
            throw new \RuntimeException('ARCA no trajo alícuotas ni total para armar el comprobante.');
        }
        $exento = Impuesto::query()->where('codigoarca', '3')->orderBy('id')->first();
        if ($exento === null) {
            throw new \RuntimeException('ARCA no trajo IVA y no hay impuesto exento para el renglón genérico.');
        }

        return [[
            'base' => $total,
            'impuesto_id' => (int) $exento->id,
            'detalle' => 'Recuperado de ARCA — genérico',
        ]];
    }

    private function resolverCliente(int $docTipo, string $docNro): Cliente
    {
        if ($docTipo === 99 || $docNro === '' || $docNro === '0') {
            throw new \RuntimeException('ARCA lo emitió a consumidor final. No se puede asignar el cliente.');
        }

        $formas = [$docNro];
        if (strlen($docNro) === 11) {
            $formas[] = substr($docNro, 0, 2).'-'.substr($docNro, 2, 8).'-'.substr($docNro, 10, 1);
        }

        $clientes = Cliente::query()->whereIn('numerodocumento', $formas)->get();
        if ($clientes->count() === 1) {
            return $clientes->first();
        }
        if ($clientes->isEmpty()) {
            throw new \RuntimeException('Ningún cliente tiene el documento '.$docNro.'.');
        }

        throw new \RuntimeException('Hay '.$clientes->count().' clientes con el documento '.$docNro.'.');
    }

    private function resolverTipo(Puntoventa $pv, int $codigoAfip): Tipotransaccion
    {
        $usado = (int) DB::table('venta')
            ->where('puntoventa_id', $pv->id)
            ->where('codigo_afip', $codigoAfip)
            ->selectRaw('tipotransaccion_id, COUNT(*) as c')
            ->groupBy('tipotransaccion_id')
            ->orderByDesc('c')
            ->value('tipotransaccion_id');
        if ($usado > 0) {
            $tipo = Tipotransaccion::query()->find($usado);
            if ($tipo !== null) {
                return $tipo;
            }
        }

        $letra = $this->letraDesdeCodigoAfip($codigoAfip);
        $bases = $letra === '' ? [] : TipotransaccionCodigoAfipSupport::codigosBaseAlmacenadosPosibles($codigoAfip, $letra);
        $codigos = [];
        foreach ($bases as $base) {
            $codigos[] = (string) $base;
            $codigos[] = str_pad((string) $base, 3, '0', STR_PAD_LEFT);
        }
        $tipos = Tipotransaccion::query()
            ->where('estado', 'A')
            ->whereIn('codigo', array_values(array_unique($codigos)))
            ->get();
        $preferidas = ['FAC', 'NCD', 'NDB', 'FCE', 'NCE', 'DCE'];
        $elegido = null;
        foreach ($tipos as $tipo) {
            if ($letra !== '' && TipotransaccionCodigoAfipSupport::codigoAfipParaEmision($tipo->codigo, $letra) !== $codigoAfip) {
                continue;
            }
            if (in_array(strtoupper((string) $tipo->abreviatura), $preferidas, true)) {
                return $tipo;
            }
            $elegido ??= $tipo;
        }
        if ($elegido !== null) {
            return $elegido;
        }

        throw new \RuntimeException('No hay tipo de comprobante para el código ARCA '.$codigoAfip.'.');
    }

    /**
     * @return array{id: int, cotizacion: float}
     */
    private function resolverMoneda(string $monId): array
    {
        if (in_array($monId, ['', 'PES', 'ARS', '$'], true)) {
            return ['id' => 1, 'cotizacion' => 1.0];
        }
        $moneda = Moneda::query()->where('abreviatura', $monId)->first();
        if ($moneda === null) {
            throw new \RuntimeException('Moneda ARCA '.$monId.' sin equivalente en el ERP.');
        }

        return ['id' => (int) $moneda->id, 'cotizacion' => 0.0];
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    private function cerrar(array $fila, string $estado, string $detalle, bool $dryRun, bool $notificar): array
    {
        $detalle = mb_substr(trim($detalle), 0, 500);
        $fila['estado'] = $estado;
        $fila['detalle'] = $detalle;
        $fila['notificar'] = false;

        if ($dryRun) {
            $fila['estado'] = 'preview_'.$estado;
            $fila['notificar'] = false;

            return $fila;
        }

        $previo = FacturacionHuecoArca::query()
            ->where('puntoventa_id', $fila['puntoventa_id'])
            ->where('codigo_afip', $fila['codigo_afip'])
            ->where('numerocomprobante', $fila['numero'])
            ->first();

        $repite = $previo !== null
            && $previo->estado === $estado
            && (string) $previo->detalle === $detalle
            && $previo->avisado_at !== null;

        $fila['notificar'] = $notificar && ! $repite && in_array($estado, [
            FacturacionHuecoArca::CARGADO,
            FacturacionHuecoArca::ANULADO,
            FacturacionHuecoArca::REVISAR,
            FacturacionHuecoArca::ERROR,
            FacturacionHuecoArca::OMITIDO,
        ], true);
        if ($estado === FacturacionHuecoArca::OMITIDO && ! str_contains($detalle, 'a mano')) {
            $fila['notificar'] = false;
        }

        FacturacionHuecoArca::query()->updateOrCreate(
            [
                'puntoventa_id' => $fila['puntoventa_id'],
                'codigo_afip' => $fila['codigo_afip'],
                'numerocomprobante' => $fila['numero'],
            ],
            [
                'empresa_id' => $fila['empresa_id'],
                'estado' => $estado,
                'venta_id' => $fila['venta_id'] ?? null,
                'cae' => $fila['cae'] ?? null,
                'importe' => $fila['imp_total'] ?? ($fila['total'] ?? null),
                'fecha_comprobante' => ($fila['fecha'] ?? '') !== '' ? $fila['fecha'] : null,
                'detalle' => $detalle,
            ],
        );

        return $fila;
    }

    /**
     * @param  list<array<string, mixed>>  $resultados
     */
    private function avisar(array $resultados): string
    {
        $avisar = array_values(array_filter($resultados, fn (array $f): bool => ! empty($f['notificar'])));
        if ($avisar === []) {
            return 'sin novedades';
        }

        $informe = ['cargados' => [], 'errores' => [], 'omitidos' => []];
        foreach ($avisar as $fila) {
            $estado = (string) ($fila['estado'] ?? '');
            if (in_array($estado, [FacturacionHuecoArca::CARGADO, FacturacionHuecoArca::ANULADO, FacturacionHuecoArca::REVISAR], true)) {
                $informe['cargados'][] = $fila;
            } elseif ($estado === FacturacionHuecoArca::OMITIDO) {
                $informe['omitidos'][] = $fila;
            } else {
                $informe['errores'][] = $fila;
            }
        }

        $destinos = $this->mails();
        $copias = $this->mailsCc();
        if ($destinos === []) {
            Log::warning('facturacion.hueco_arca.sin_mails', ['cantidad' => count($avisar)]);

            return 'sin destinatarios';
        }

        try {
            $mailable = new FacturacionHuecoArcaMail($informe);
            $pendiente = Mail::to($destinos);
            if ($copias !== []) {
                $pendiente->cc($copias);
            }
            $pendiente->send($mailable);
        } catch (Throwable $e) {
            if (! str_contains($e->getMessage(), 'tempnam')) {
                Log::error('facturacion.hueco_arca.mail', ['error' => $e->getMessage()]);

                return 'falló el mail: '.$e->getMessage();
            }
            try {
                $this->avisarHtmlPlano($destinos, $informe, $copias);
            } catch (Throwable $e2) {
                Log::error('facturacion.hueco_arca.mail', ['error' => $e2->getMessage()]);

                return 'falló el mail: '.$e2->getMessage();
            }
        }

        $claves = [];
        foreach ($avisar as $fila) {
            $claves[] = [(int) $fila['puntoventa_id'], (int) $fila['codigo_afip'], (int) $fila['numero']];
        }
        FacturacionHuecoArca::query()
            ->where(function ($q) use ($claves): void {
                foreach ($claves as [$pv, $tipo, $nro]) {
                    $q->orWhere(function ($q2) use ($pv, $tipo, $nro): void {
                        $q2->where('puntoventa_id', $pv)
                            ->where('codigo_afip', $tipo)
                            ->where('numerocomprobante', $nro);
                    });
                }
            })
            ->update(['avisado_at' => now()]);

        $detalle = 'enviado a '.implode(', ', $destinos);
        if ($copias !== []) {
            $detalle .= ' (cc '.implode(', ', $copias).')';
        }

        return $detalle;
    }

    /**
     * @param  list<string>  $destinos
     * @param  list<string>  $copias
     * @param  array{cargados: list<array<string, mixed>>, errores: list<array<string, mixed>>, omitidos: list<array<string, mixed>>}  $informe
     */
    private function avisarHtmlPlano(array $destinos, array $informe, array $copias = []): void
    {
        $asunto = FacturacionHuecoArcaMail::asunto($informe);

        $html = '<p>El proceso diario encontró comprobantes autorizados en ARCA que no estaban en el ERP.</p>';
        foreach (FacturacionHuecoArcaMail::avisosPorComprobante($informe['cargados'] ?? []) as $aviso) {
            $html .= '<p><strong>'.e($aviso['titulo']).'</strong><br>'.e($aviso['motivo']).'</p><ol>';
            foreach ($aviso['pasos'] as $paso) {
                $html .= '<li>'.e($paso).'</li>';
            }
            $html .= '</ol>';
        }
        foreach (FacturacionHuecoArcaMail::accionesRequeridas($informe['cargados'] ?? []) as $accion) {
            $html .= '<p><strong>Acción requerida:</strong> '.e($accion).'</p>';
        }
        foreach (['cargados' => 'Cargados', 'omitidos' => 'Sin carga automática', 'errores' => 'No se pudieron cargar'] as $clave => $titulo) {
            $filas = $informe[$clave] ?? [];
            if ($filas === []) {
                continue;
            }
            $html .= '<h3>'.e($titulo).'</h3><ul>';
            foreach ($filas as $fila) {
                $codigo = (string) ($fila['codigo'] ?? (($fila['puntoventa'] ?? '').' '.($fila['tipo'] ?? '').' '.($fila['numero'] ?? '')));
                $linea = $codigo.' — '.($fila['detalle'] ?? '').' — '.($fila['cliente'] ?? '');
                if (! empty($fila['asociado'])) {
                    $linea .= ' — '.$fila['asociado'];
                }
                $html .= '<li>'.e($linea);
                if (! empty($fila['url_editar'])) {
                    $html .= ' <a href="'.e((string) $fila['url_editar']).'">Abrir</a>';
                }
                $html .= '</li>';
            }
            $html .= '</ul>';
        }

        Mail::html($html, function ($message) use ($destinos, $copias, $asunto): void {
            $message->to($destinos)->subject($asunto);
            if ($copias !== []) {
                $message->cc($copias);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function mails(): array
    {
        return $this->parseMails((string) config('arca.huecos_facturacion.mails', ''));
    }

    /**
     * @return list<string>
     */
    private function mailsCc(): array
    {
        $cc = $this->parseMails((string) config('arca.huecos_facturacion.mails_cc', ''));
        $to = $this->mails();
        if ($to === []) {
            return $cc;
        }

        return array_values(array_filter(
            $cc,
            static fn (string $mail): bool => ! in_array($mail, $to, true)
        ));
    }

    /**
     * @return list<string>
     */
    private function parseMails(string $raw): array
    {
        $partes = preg_split('/[,\s;]+/', $raw) ?: [];
        $out = [];
        foreach ($partes as $parte) {
            $mail = strtolower(trim((string) $parte));
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                $out[] = $mail;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  array<string, mixed>  $arca
     * @return array<string, mixed>
     */
    private function datosArca(array $arca): array
    {
        return [
            'cae' => $arca['cae'] ?? null,
            'fecha' => $arca['fecha'] ?? '',
            'imp_total' => $arca['imp_total'] ?? null,
        ];
    }

    /**
     * @return list<array{id: int, base: float, importe: float}>
     */
    private function alicuotas(object $rg): array
    {
        $iva = $rg->Iva ?? null;
        if ($iva === null) {
            return [];
        }
        $raw = is_object($iva) ? ($iva->AlicIva ?? $iva) : $iva;
        if (is_object($raw)) {
            $raw = [$raw];
        }
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (! is_object($item) || ! isset($item->Id)) {
                continue;
            }
            $out[] = [
                'id' => (int) $item->Id,
                'base' => (float) ($item->BaseImp ?? 0),
                'importe' => (float) ($item->Importe ?? 0),
            ];
        }

        return $out;
    }

    private function textoAsociado(object $rg): string
    {
        $nodo = $rg->CbtesAsoc->CbteAsoc ?? $rg->CbtesAsoc ?? null;
        if ($nodo === null) {
            return '';
        }
        if (is_object($nodo)) {
            $nodo = [$nodo];
        }
        if (! is_array($nodo)) {
            return '';
        }
        $partes = [];
        foreach ($nodo as $asoc) {
            if (! is_object($asoc)) {
                continue;
            }
            $tipo = (int) ($asoc->Tipo ?? 0);
            $pto = (int) ($asoc->PtoVta ?? 0);
            $nro = (int) ($asoc->Nro ?? 0);
            if ($tipo <= 0 || $nro <= 0) {
                continue;
            }
            $partes[] = 'Asociado en ARCA a tipo '.$tipo.' PV '.$pto.' nro '.$nro.'.';
        }

        return implode(' ', $partes);
    }

    /**
     * @return list<string>
     */
    private function erroresArca(object $result): array
    {
        $errors = $result->Errors->Err ?? $result->Errors ?? null;
        if ($errors === null) {
            return [];
        }
        if (is_object($errors)) {
            $errors = [$errors];
        }
        if (! is_array($errors)) {
            return [];
        }
        $out = [];
        foreach ($errors as $error) {
            if (! is_object($error)) {
                continue;
            }
            $out[] = trim((string) ($error->Code ?? '').' '.(string) ($error->Msg ?? ''));
        }

        return array_values(array_filter($out, fn (string $t): bool => $t !== ''));
    }

    private function esInexistente(string $texto): bool
    {
        $t = mb_strtolower($texto);

        return str_contains($t, '602')
            || str_contains($t, '601')
            || str_contains($t, 'inexist')
            || str_contains($t, 'no existe')
            || str_contains($t, 'sin resultados');
    }

    private function fechaArca(string $raw): string
    {
        $raw = preg_replace('/\D+/', '', $raw) ?? '';
        if (strlen($raw) !== 8) {
            return '';
        }
        $dt = \DateTime::createFromFormat('Ymd', $raw);

        return $dt ? $dt->format('Y-m-d') : '';
    }

    private function letraDesdeCodigoAfip(int $codigo): string
    {
        $n = $codigo >= 200 && $codigo < 250 ? $codigo - 200 : $codigo;

        return match (true) {
            in_array($n, [1, 2, 3, 4], true) => 'A',
            in_array($n, [6, 7, 8, 9], true) => 'B',
            in_array($n, [11, 12, 13], true) => 'C',
            in_array($n, [51, 52, 53], true) => 'M',
            default => '',
        };
    }

    private function ventaYaGrabada(Puntoventa $pv, int $codigoAfip, int $numero): ?Venta
    {
        $filas = Venta::query()
            ->where('puntoventa_id', $pv->id)
            ->where('numerocomprobante', $numero)
            ->get(['id', 'codigo', 'codigo_afip']);
        foreach ($filas as $fila) {
            $tipo = TipotransaccionCodigoAfipSupport::codigoAfipDesdeVentaGrabada(
                (int) $fila->codigo_afip,
                (string) $fila->codigo,
            );
            if ($tipo === $codigoAfip) {
                return $fila;
            }
        }

        return null;
    }

    /**
     * Huecos solo recorre PV emitidos por anitaERP. Sin la columna, el barrido sigue igual que antes.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\Ventas\Puntoventa>  $query
     */
    private function aplicarFiltroOrigenErp($query): void
    {
        if (! Schema::hasColumn('puntoventa', 'origen_emision')) {
            return;
        }

        $query->where(function ($q) {
            $q->where('origen_emision', Puntoventa::ORIGEN_EMISION_ERP)
                ->orWhereNull('origen_emision')
                ->orWhere('origen_emision', '');
        });
    }

    /**
     * @return list<int>
     */
    private function idsPuntoVentaExcluidos(): array
    {
        $ids = [];
        $tablas = [
            'configuracion_puntoventa_gastronomia' => ['puntoventa_cae_id', 'puntoventa_caea_id'],
            'configuracion_puntoventa_estacionamiento' => ['puntoventa_cae_id', 'puntoventa_caea_id'],
            'local_venta' => ['puntoventa_id'],
        ];
        foreach ($tablas as $tabla => $columnas) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            foreach ($columnas as $columna) {
                if (! Schema::hasColumn($tabla, $columna)) {
                    continue;
                }
                foreach (DB::table($tabla)->pluck($columna) as $id) {
                    if ((int) $id > 0) {
                        $ids[] = (int) $id;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Último autorizado en ARCA. null = este PV/tipo no aplica (11001/11002) y ya se avisó una vez.
     */
    private function ultimoAutorizadoSiCorresponde(Puntoventa $pv, int $codigoAfip): ?int
    {
        $clavePv = 'pv:'.(string) $pv->codigo;
        $claveTipo = $clavePv.'|'.$codigoAfip;
        if (isset($this->ultimoArcaOmitido[$clavePv]) || isset($this->ultimoArcaOmitido[$claveTipo])) {
            return null;
        }

        try {
            if (self::esMtxca($pv)) {
                return $this->arcaMtxca->consultarUltimoComprobanteAutorizado((int) $pv->empresa_id, (int) $pv->codigo, $codigoAfip);
            }

            return $this->arca->feCompUltimoAutorizado((int) $pv->empresa_id, (int) $pv->codigo, $codigoAfip);
        } catch (Throwable $e) {
            if (! $this->esRechazoConfiguracionArca($e->getMessage())) {
                throw $e;
            }
            $this->ultimoArcaOmitido[$claveTipo] = true;
            if (str_contains($e->getMessage(), '[11002]')) {
                $this->ultimoArcaOmitido[$clavePv] = true;
            }
            Log::info('facturacion.hueco_arca.ultimo_omitido', [
                'puntoventa' => $pv->codigo,
                'codigo_afip' => $codigoAfip,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function registrarFalloUltimoArca(Puntoventa $pv, int $codigoAfip, Throwable $e): void
    {
        Log::warning('facturacion.hueco_arca.ultimo', [
            'puntoventa' => $pv->codigo,
            'codigo_afip' => $codigoAfip,
            'error' => $e->getMessage(),
        ]);
    }

    private function esRechazoConfiguracionArca(string $mensaje): bool
    {
        return str_contains($mensaje, '[11001]') || str_contains($mensaje, '[11002]');
    }
}
