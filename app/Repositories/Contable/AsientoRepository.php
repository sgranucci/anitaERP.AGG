<?php

namespace App\Repositories\Contable;

use App\Models\Contable\Asiento;
use App\Models\Stock\Recepcion_Proveedor;
use App\Models\Ventas\Venta;
use App\Repositories\Contable\Asiento_MovimientoRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Repositories\Contable\TipoasientoRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Support\Contable\AsientoAlcanceCierreSupport;
use App\Support\Ventas\PedidoFacturacionProfiler;
use App\Support\Configuracion\MonedaAnitaCodigoSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Contable\Anita\AsientoAnitaFerliSupport;
use App\Support\Contable\Anita\AsientoAnitaInterformingSupport;
use App\Support\Contable\Anita\AsientoCtamovAltaSupport;
use App\Support\Contable\Anita\AsientoSubdiarioAnitaSyncSupport;
use App\Support\Contable\AsientoAnitaNumeracionLock;
use App\Support\Contable\AsientoAnitaNumeracionSupport;
use App\Support\Contable\AsientoNumeradorErpSupport;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Contable\AsientoCtamovRollbackSupport;
use App\Support\Contable\CuentaCentrocostoHabilitadoSupport;
use App\Support\Contable\AsientoEmpresaCambioSupport;
use App\Support\Contable\MayorPlanoCuenta\MayorPlanoCuentaEmisorSupport;
use App\Support\Contable\PeriodoContableCierreSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use App\Support\Stock\RecepcionProveedorAnitaClaveSupport;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Exception;
use App\ApiAnita;
use Carbon\Carbon;
use Auth;
use DB;

class AsientoRepository implements AsientoRepositoryInterface
{
    protected $model;
    protected $tableAnita = ['ctamov', 'subdiario'];
    protected $keyField = 'numeroasiento';
    protected $keyFieldAnita = ['ctav_empresa', 'ctav_nro_asiento', 'ctav_nro_linea'];

	private $centrocostoRepository;
	private $asiento_movimientoRepository;
	private $monedaRepository;
	private $empresaRepository;
	private $cuentacontableRepository;
	private $tipoasientoRepository;
	private $flGrabaAsiento, $numeroAsientoActual;
	private $path_sistema;
	/** @var array{empresa_id:int, numeroasiento:string}|null */
	private $ctamovEmpresaOrigenPendiente;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Asiento $asiento,
								CentrocostoRepositoryInterface $centrocostorepository,
								Asiento_MovimientoRepositoryInterface $asiento_movimientorepository,
								MonedaRepositoryInterface $monedarepository,
								EmpresaRepositoryInterface $empresarepository,
								TipoasientoRepositoryInterface $tipoasientorepository,
								CuentacontableRepositoryInterface $cuentacontablerepository
								)
    {
        $this->model = $asiento;
		$this->centrocostoRepository = $centrocostorepository;
		$this->asiento_movimientoRepository= $asiento_movimientorepository;
		$this->monedaRepository = $monedarepository;
		$this->empresaRepository = $empresarepository;
		$this->tipoasientoRepository = $tipoasientorepository;
		$this->cuentacontableRepository = $cuentacontablerepository;
		$this->path_sistema = null;
		$this->ctamovEmpresaOrigenPendiente = null;
    }

    /**
     * Siempre pisa el path. Si el caller no lo manda, vuelve a Anita default (Bierzo).
     * Un path Villafranca residual del asiento anterior no debe filtrar al siguiente.
     *
     * @param  array<string, mixed>  $data
     */
    private function asignarPathSistema(array $data): void
    {
        $path = $data['path_sistema'] ?? null;
        $this->path_sistema = (is_string($path) && trim($path) !== '')
            ? rtrim($path, '/')
            : null;
    }

    public function create(array $data)
    {
		$this->assertPeriodoContablePermitido($data);

		// Cuenta que maneja centro de costo: no se graba la línea sin centro (todo el sistema).
		if (! filter_var($data['omitir_validacion_centrocosto'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
			CuentaCentrocostoHabilitadoSupport::assertPayload($data, 'No se puede grabar el asiento.');
		}

		//$data['numeroasiento'] = self::ultimoAsiento($data['empresa_id']);
		$this->asignarPathSistema($data);
		
		// Si es tipo PRE el numero de asiento es periodo y mes
		$tipoasiento = $this->tipoasientoRepository->find($data['tipoasiento_id']);

		$codigoTipoAsiento = '';
		if ($tipoasiento)
			$codigoTipoAsiento = $tipoasiento->abreviatura;

		if ($codigoTipoAsiento == 'PRE')
			$data['numeroasiento'] = substr($data['fecha'],0,4).substr($data['fecha'],5,2).$data['numerolinea'];
		else
			$data['numeroasiento'] = self::ultimoAsientoAnita($data['empresa_id']);

		$data['usuario_id'] = Auth()->id();

		if (! isset($data['estado_aprobacion'])) {
			$data['estado_aprobacion'] = Asiento::ESTADO_APROBACION_CONFIRMADO;
		}

		$data = $this->completarClaveComprobanteSiFalta($data);
		$data = $this->proyectarMetadatosDocumentoAnita($data);

		$asiento = $this->model->create($data);

		// omitir_anita: el caller sincroniza ctamov después (ej. recepción COM) para evitar doble escritura.
		$omitirAnita = filter_var($data['omitir_anita'] ?? false, FILTER_VALIDATE_BOOLEAN);

		// Graba anita solo si el asiento queda confirmado (no pendiente de aprobación)
		if (
			! $omitirAnita
			&& ($data['estado_aprobacion'] ?? Asiento::ESTADO_APROBACION_CONFIRMADO) === Asiento::ESTADO_APROBACION_CONFIRMADO
		) {
			// Pasar id: si Informix 239 fuerza renumerar, ERP debe actualizar el mismo número.
			$data['id'] = (int) $asiento->id;
			// Registrar ANTES de ctamov: si guardarAnita inserta líneas y luego tira,
			// el afterRollBack de MySQL igual borra el huérfano en Informix.
			AsientoCtamovRollbackSupport::registrarSiHayTransaccion(
				(int) ($data['empresa_id'] ?? 0),
				(string) ($data['numeroasiento'] ?? ''),
			);
			PedidoFacturacionProfiler::etapa('asiento_ctamov_anita_inicio');
			self::guardarAnita($data);
			PedidoFacturacionProfiler::etapa('asiento_ctamov_anita_fin');
			// Refrescar: guardarAnita puede haber renumerado el asiento tras colisión 239.
			$asiento->refresh();
		}

		return $asiento;
    }

    /**
     * @return array<string, mixed>
     */
    public function armarPayloadAnitaDesdeModelo(Asiento $asiento): array
    {
        $asiento->loadMissing(['asiento_movimientos.monedas']);

        $cuentacontableIds = [];
        $centrocostoIds = [];
        $monedaIds = [];
        $debes = [];
        $haberes = [];
        $cotizaciones = [];
        $observaciones = [];

        foreach ($asiento->asiento_movimientos as $mov) {
            $monto = (float) ($mov->monto ?? 0);
            $cuentacontableIds[] = $mov->cuentacontable_id;
            $centrocostoIds[] = $mov->centrocosto_id;
            $monedaIds[] = optional($mov->monedas)->codigo ?? (string) ($mov->moneda_id ?? '1');
            $debes[] = $monto > 0 ? $monto : '';
            $haberes[] = $monto < 0 ? abs($monto) : '';
            $cotizaciones[] = $mov->cotizacion ?? 0;
            $observaciones[] = $mov->observacion ?? '';
        }

        return array_merge($asiento->toArray(), [
            'cuentacontable_ids' => $cuentacontableIds,
            'centrocosto_ids' => $centrocostoIds,
            'moneda_ids' => $monedaIds,
            'debes' => $debes,
            'haberes' => $haberes,
            'cotizaciones' => $cotizaciones,
            'observaciones' => $observaciones,
        ]);
    }

    /**
     * Si el payload no trae tipo/letra/sucursal/nro, los completa desde la venta o la COM.
     * Sin esto la cobranza mostrador (y otros asientos con venta_id) graban ctamov con clave
     * en blanco y el mayor / auditoría diaria los marcan a reparar.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function completarClaveComprobanteSiFalta(array $data): array
    {
        if (trim((string) ($data['tipo'] ?? '')) !== '' && (int) ($data['nro'] ?? 0) > 0) {
            return $data;
        }

        if (! empty($data['recepcionproveedor_id'])) {
            $recepcion = Recepcion_Proveedor::query()->find((int) $data['recepcionproveedor_id']);
            if ($recepcion) {
                $clave = RecepcionProveedorAnitaClaveSupport::resolver($recepcion);
                $data['tipo'] = $clave['tipo'];
                $data['letra'] = $clave['letra'];
                $data['sucursal'] = $clave['sucursal'];
                $data['nro'] = $clave['nro'];
                if (! isset($data['sistema_ctav']) || $data['sistema_ctav'] === '') {
                    $data['sistema_ctav'] = 'C';
                }

                return $data;
            }
        }

        $ventaId = (int) ($data['venta_id'] ?? 0);
        if ($ventaId <= 0) {
            return $data;
        }

        $venta = Venta::query()
            ->with([
                'puntoventas:id,codigo',
                'condicionivas:id,letra',
                'tipotransacciones:id,codigo',
            ])
            ->find($ventaId);
        if ($venta === null) {
            return $data;
        }

        $clave = $this->claveComprobanteDesdeVenta($venta);
        if ($clave === null) {
            return $data;
        }

        $data['tipo'] = $clave['tipo'];
        $data['letra'] = $clave['letra'];
        $data['sucursal'] = $clave['sucursal'];
        $data['nro'] = $clave['nro'];

        return $data;
    }

    /**
     * @return array{tipo:string,letra:string,sucursal:int,nro:int}|null
     */
    private function claveComprobanteDesdeVenta(Venta $venta): ?array
    {
        $codigo = trim((string) ($venta->codigo ?? ''));
        if (preg_match('/^(\S+)\s+([A-Za-z])-(\d+)-(\d+)$/', $codigo, $m)) {
            $nro = (int) $m[4];
            if ($nro <= 0) {
                return null;
            }

            return [
                'tipo' => strtoupper($m[1]),
                'letra' => strtoupper($m[2]),
                'sucursal' => (int) $m[3],
                'nro' => $nro,
            ];
        }

        $tipo = strtoupper(substr($codigo !== '' ? $codigo : (string) ($venta->tipotransacciones->codigo ?? 'FAC'), 0, 3));
        $letra = strtoupper(trim((string) ($venta->condicionivas->letra ?? '')));
        if ($letra === '') {
            $letra = 'B';
        }
        $sucursal = (int) ($venta->puntoventas->codigo ?? 0);
        $nro = (int) ($venta->numerocomprobante ?? 0);
        if ($tipo === '' || $nro <= 0) {
            return null;
        }

        return [
            'tipo' => $tipo,
            'letra' => $letra,
            'sucursal' => $sucursal,
            'nro' => $nro,
        ];
    }

    /**
     * La clave fiscal (tipo, letra, sucursal, nro) viaja al sync de Anita pero no se
     * guardaba en asiento.anita_*. Sin eso el mayor muestra «CP #id» en vez de la factura.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function proyectarMetadatosDocumentoAnita(array $data): array
    {
        if ((int) ($data['anita_nro'] ?? 0) > 0) {
            return $data;
        }

        $nro = (int) ($data['nro'] ?? 0);
        if ($nro <= 0) {
            return $data;
        }

        $tipo = strtoupper(substr(trim((string) ($data['tipo'] ?? '')), 0, 10));
        $letra = substr(trim((string) ($data['letra'] ?? '')), 0, 3);
        $data['anita_tipo'] = $tipo !== '' ? $tipo : null;
        $data['anita_letra'] = $letra !== '' ? $letra : null;
        $data['anita_sucursal'] = (int) ($data['sucursal'] ?? 0);
        $data['anita_nro'] = $nro;

        $sistema = substr(trim((string) ($data['sistema_ctav'] ?? '')), 0, 5);
        if ($sistema !== '' && trim((string) ($data['anita_sistema'] ?? '')) === '') {
            $data['anita_sistema'] = $sistema;
        }

        return $data;
    }

    public function update(array $data, $id)
    {
		$data['usuario_id'] = Auth::user()->id;

		$asientoExistente = $this->model->find($id);
		$cambiaEmpresa = $asientoExistente
			&& array_key_exists('empresa_id', $data)
			&& (int) $data['empresa_id'] !== (int) $asientoExistente->empresa_id;

		if ($cambiaEmpresa && ! AsientoEmpresaCambioSupport::permitido()) {
			throw new \InvalidArgumentException(AsientoEmpresaCambioSupport::MENSAJE_SIN_PERMISO);
		}

		if ($cambiaEmpresa) {
			$this->ctamovEmpresaOrigenPendiente = [
				'empresa_id' => (int) $asientoExistente->empresa_id,
				'numeroasiento' => (string) $asientoExistente->numeroasiento,
			];
			$data['numeroasiento'] = $this->numeroAsientoParaEmpresaDestino($data, $asientoExistente);
		}
		if ($asientoExistente) {
			$dataParaValidar = array_merge($asientoExistente->toArray(), $data);
			// Corregir un asiento ya grabado depende del cierre de Contable,
			// no del subsistema que lo originó (compras, ventas, stock, etc.).
			$this->assertPeriodoContablePermitido($dataParaValidar, true);
			// Si el update no trae clave ni venta_id, conservar los del asiento (cobranza/FAC).
			if (empty($data['venta_id']) && ! empty($asientoExistente->venta_id)) {
				$data['venta_id'] = (int) $asientoExistente->venta_id;
			}
			if (empty($data['recepcionproveedor_id']) && ! empty($asientoExistente->recepcionproveedor_id)) {
				$data['recepcionproveedor_id'] = (int) $asientoExistente->recepcionproveedor_id;
			}
		}

		$data = $this->completarClaveComprobanteSiFalta($data);
		$data = $this->proyectarMetadatosDocumentoAnita($data);

		$asiento = $this->model->findOrFail($id)->update($data);

		// omitir_anita: el caller sincroniza ctamov después de grabar movimientos
		// (evita reescribir Anita con el request antes de persistir líneas en ERP).
		$omitirAnita = filter_var($data['omitir_anita'] ?? false, FILTER_VALIDATE_BOOLEAN);
		if (! $omitirAnita) {
			$this->limpiarCtamovEmpresaOrigen((int) ($data['empresa_id'] ?? 0));
			self::actualizarAnita($data);
		}

		return $asiento;
    }

	/**
	 * El numerador de Anita es por empresa: al mover el asiento hay que pedir número
	 * nuevo en la destino, donde el de origen puede estar ocupado por otro asiento.
	 * PRE se numera por período (AAAAMM + línea) y no depende de la empresa.
	 *
	 * @param  array<string, mixed>  $data
	 */
	private function numeroAsientoParaEmpresaDestino(array $data, Asiento $asientoExistente): string
	{
		$tipoasientoId = $data['tipoasiento_id'] ?? $asientoExistente->tipoasiento_id;
		$tipoasiento = $tipoasientoId ? $this->tipoasientoRepository->find($tipoasientoId) : null;

		if ($tipoasiento && $tipoasiento->abreviatura == 'PRE') {
			return (string) $asientoExistente->numeroasiento;
		}

		return (string) $this->ultimoAsientoAnita($data['empresa_id']);
	}

	/**
	 * Borra en Anita el ctamov que quedó en la empresa de origen tras mover el asiento.
	 * Sin esto el comprobante queda duplicado en las dos contabilidades.
	 *
	 * Si el sync que sigue es sobre la misma empresa de origen (restauración tras
	 * rollback del update), se descarta el pendiente sin borrar nada.
	 */
	private function limpiarCtamovEmpresaOrigen(?int $empresaDestinoId = null): void
	{
		$pendiente = $this->ctamovEmpresaOrigenPendiente;
		$this->ctamovEmpresaOrigenPendiente = null;

		if ($pendiente === null || trim($pendiente['numeroasiento']) === '') {
			return;
		}

		if ($empresaDestinoId !== null && $empresaDestinoId === $pendiente['empresa_id']) {
			return;
		}

		$empresa = $this->empresaRepository->findPorId($pendiente['empresa_id']);
		$codigoEmpresa = $empresa ? $empresa->codigo : $pendiente['empresa_id'];

		$this->eliminarAnita($codigoEmpresa, $pendiente['numeroasiento']);

		Log::warning('asiento_ctamov.empresa_cambiada', [
			'empresa_origen' => $pendiente['empresa_id'],
			'numeroasiento_origen' => $pendiente['numeroasiento'],
			'usuario_id' => Auth::id(),
		]);
	}

    /**
     * Reemplaza ctamov en Anita para un asiento ya existente en el ERP.
     *
     * @param  array<string, mixed>  $data
     */
    public function sincronizarCtamovAnita(array $data): void
    {
        if (empty($data['numeroasiento'])) {
            throw new \InvalidArgumentException('Falta numeroasiento para sincronizar ctamov en Anita.');
        }

        // Solo el espejo importado (anita_origen=subdiario/subhist, sin copia_de) empuja al
        // subdiario al editar la contabilidad. Todo lo demás nacido en ERP —alta ABM, copia,
        // transferencia FAC/PXSOL/ARCA, aunque en octubre hubiera FAC paralela en subd—
        // va a ctamov. No desviar por “existen líneas subd” (nov/2026: 0 FAC transferencia
        // en subd; oct paralelo no justifica reescribir subd en cada save).
        $origenAnita = strtolower(trim((string) ($data['anita_origen'] ?? '')));
        if (AsientoCtamovAltaSupport::debeSincronizarSubdiarioNativo($data)) {
            app(AsientoSubdiarioAnitaSyncSupport::class)->sincronizar($data, $origenAnita);

            return;
        }

        if (AsientoCtamovAltaSupport::esAltaOCopiaErp($data) && in_array($origenAnita, ['subdiario', 'subhist'], true)) {
            Log::info('asiento_ctamov.alta_o_copia_con_origen_nativo', [
                'empresa_id' => (int) ($data['empresa_id'] ?? 0),
                'numeroasiento' => (string) ($data['numeroasiento'] ?? ''),
                'anita_origen' => $origenAnita,
                'copia_de_numeroasiento' => $data['copia_de_numeroasiento'] ?? null,
                'forzar_ctamov' => (bool) ($data['forzar_ctamov'] ?? false),
            ]);
        }

        $this->asignarPathSistema($data);

        // El alta de un circuito (factura, cobranza, etc.) trae alcance explícito y sigue
        // el cierre de ese subsistema. Reescribir un asiento ya existente, sin ese alcance,
        // solo mira el cierre de Contable.
        $this->assertPeriodoContablePermitido(
            $data,
            ! AsientoAlcanceCierreSupport::tieneAlcanceExplicito($data)
        );
        AsientoBalanceSupport::assertBalanceadoDesdePayload($data, 'asiento (Anita ctamov)');
        AsientoCtamovRollbackSupport::registrarSiHayTransaccion(
            (int) ($data['empresa_id'] ?? 0),
            (string) ($data['numeroasiento'] ?? ''),
        );
        $this->limpiarCtamovEmpresaOrigen((int) ($data['empresa_id'] ?? 0));
        $this->actualizarAnita($data);
    }

    public function eliminarCtamovAnitaPorNumero(int $empresaId, string $numeroAsiento): void
    {
        $numeroAsiento = trim($numeroAsiento);
        if ($empresaId <= 0 || $numeroAsiento === '') {
            return;
        }

        $empresa = $this->empresaRepository->findPorId($empresaId);
        $codigoEmpresa = $empresa ? $empresa->codigo : $empresaId;

        $this->eliminarAnita($codigoEmpresa, $numeroAsiento);
    }

    public function eliminarCtamovAnitaPorComprobante(
        int $empresaId,
        string $tipo,
        string $letra,
        int $sucursal,
        int $nro,
        string $fecha = '',
    ): void {
        if ($empresaId <= 0 || $nro <= 0) {
            return;
        }

        $tipo = trim($tipo);
        $letra = trim($letra);
        if ($tipo === '') {
            return;
        }

        $fecha = trim($fecha);
        $fechaAnita = 0;
        if ($fecha !== '') {
            $fechaAnita = $this->fechaCtamovAnita($fecha);
            if ($fechaAnita <= 0) {
                Log::warning('asiento_ctamov.borrado_comprobante_sin_fecha_iva', [
                    'empresa_id' => $empresaId,
                    'tipo' => $tipo,
                    'letra' => $letra,
                    'sucursal' => $sucursal,
                    'nro' => $nro,
                    'fecha' => $fecha,
                ]);

                return;
            }
        }

        $empresa = $this->empresaRepository->findPorId($empresaId);
        $codigoEmpresa = $empresa ? $empresa->codigo : $empresaId;

        $where = " WHERE ctav_empresa = '".str_replace("'", "''", (string) $codigoEmpresa)."'"
            ." AND ctav_tipo = '".str_replace("'", "''", $tipo)."'"
            ." AND ctav_letra = '".str_replace("'", "''", $letra)."'"
            .' AND ctav_sucursal = '.(int) $sucursal
            .' AND ctav_nro = '.(int) $nro;
        if ($fechaAnita > 0) {
            $where .= ' AND ctav_fecha = '.$fechaAnita;
        }

        $apiAnita = new ApiAnita();
        $data = [
            'acc' => 'delete',
            'tabla' => $this->tableAnita[0],
            'sistema' => 'contab',
            'whereArmado' => $where,
        ];
        if (isset($this->path_sistema)) {
            $data['path_sistema'] = $this->path_sistema;
        }
        $apiAnita->apiCallEscritura($data);
    }

    /**
     * ctav_fecha de Anita: entero Ymd. Acepta Y-m-d o Ymd.
     */
    private function fechaCtamovAnita(string $fecha): int
    {
        $fecha = trim($fecha);
        if ($fecha === '') {
            return 0;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $fecha) === 1) {
            return (int) str_replace('-', '', substr($fecha, 0, 10));
        }

        $digitos = preg_replace('/\D+/', '', $fecha) ?? '';
        if (strlen($digitos) !== 8) {
            return 0;
        }

        return (int) $digitos;
    }

    public function delete($id)
    {
    	$asiento = Asiento::find($id);

		if ($asiento) {
			$this->assertPeriodoContablePermitido($asiento->toArray(), true);
		}

		// Elimina anita
		if ($asiento)
		{
			$empresa = $this->empresaRepository->findPorId($asiento->empresa_id);
			if ($empresa)
				$codigoEmpresa = $empresa->codigo;
			else
				$codigoEmpresa = 1;
						
			$anita = self::eliminarAnita($codigoEmpresa, $asiento->numeroasiento);


        	$asiento = $this->model->destroy($id);
		}

		return $asiento;
    }

    public function find($id)
    {
        if (null == $asiento = $this->model->with("asiento_movimientos")
									->with("asiento_archivos")
									->with("tipoasientos")
									->with("empresas")
									->with("usuarios")
									->with(['ordencompras.proveedores:id,nombre'])
									->with(['comprobante_proveedores.proveedores:id,nombre', 'comprobante_proveedores.tipotransaccion_compras:id,abreviatura', 'comprobante_proveedores.ordencompras:id,numeroordencompra'])
									->with(['ventas.clientes:id,nombre', 'ventas.tipotransacciones:id,abreviatura', 'ventas.puntoventas:id,codigo'])
									->find($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $asiento;
    }

    public function findOrFail($id)
    {
        if (null == $asiento = $this->model->with("asiento_movimientos")
											->with("asiento_archivos")
											->with("tipoasientos")
											->with("empresas")
											->with("usuarios")
											->findOrFail($id))
			{
            throw new ModelNotFoundException("Registro no encontrado");
        }
        return $asiento;
    }

	public function leeAsientoPorClave($id, $clave)
	{
		return $this->model->where($clave, $id)
							->with("asiento_movimientos")
							->with("asiento_archivos")
							->with("tipoasientos")
							->with("empresas")
							->with("usuarios")
							->get();
	}

    public function sincronizarConAnita(){
		ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');
		
        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'list', 
						'sistema' => 'contab',
						'campos' => $this->keyFieldAnita[0].",".$this->keyFieldAnita[1].",".$this->keyFieldAnita[2], 
						'tabla' => $this->tableAnita[0] );
        $dataAnita = json_decode($apiAnita->apiCall($data));

		$this->flGrabaAsiento = true;
		$this->numeroAsientoActual = 0;
        foreach ($dataAnita as $value) {
            $this->traerRegistroDeAnita($value->{$this->keyFieldAnita[0]},
										$value->{$this->keyFieldAnita[1]}, 
										$value->{$this->keyFieldAnita[2]});
        }

		$dataAnita = DB::table('anitasubdiario')
		->select('subd_nro_operacion',
				 'subd_fecha',
				 'subd_cod_mon')
		->orderBy('subd_nro_operacion')
		->get();

		$this->flGrabaAsiento = true;
		foreach($dataAnita as $value)
        	$this->traerRegistroDeAnitaSubdiario($value->subd_nro_operacion, $value->subd_fecha, $value->subd_cod_mon);
    }

    private function traerRegistroDeAnita($empresa, $asiento, $linea){
        $apiAnita = new ApiAnita();
        $data = array( 
            'acc' => 'list', 'tabla' => $this->tableAnita[0], 
			'sistema' => 'contab',
            'campos' => '
					ctav_empresa,
					ctav_nro_asiento,
					ctav_nro_linea,
					ctav_d_h,
					ctav_cuenta,
					ctav_fecha,
					ctav_tipo,
					ctav_letra,
					ctav_sucursal ,
					ctav_nro,
					ctav_importe,
					ctav_cotizacion,
					ctav_cod_mon,
					ctav_sistema,
					ctav_balancea,
					ctav_tipo_asiento,
					ctav_asi_mon_ref,
					ctav_ccosto,
					ctav_usuario_umod,
					ctav_fecha_umod,
					ctav_hora_umod,
					ctav_o_compra,
					ctav_desc_mov 
			',
            'whereArmado' => " WHERE ".$this->keyFieldAnita[0]." = '".$empresa."' AND ".
									   $this->keyFieldAnita[1]." = '".$asiento."' AND ".
									   $this->keyFieldAnita[2]." = '".$linea."' "
        );
        $dataAnita = json_decode($apiAnita->apiCall($data));

		$usuario_id = Auth::user()->id;

        if (isset($dataAnita)) {
            $data = $dataAnita[0];

			if ($data->ctav_nro_asiento != $this->numeroAsientoActual)
			{
				$this->numeroAsientoActual = $data->ctav_nro_asiento;
				$this->flGrabaAsiento = true;
			}

			$empresa = $this->empresaRepository->findPorCodigo($data->ctav_empresa);
			if ($empresa)
				$empresa_id = $empresa->id;
			else
				$empresa_id = 1;
						
			$cuenta = $this->cuentacontableRepository->findPorCodigo($data->ctav_empresa, $data->ctav_cuenta);
			if ($cuenta)
				$cuentacontable_id = $cuenta->id;
			else
				$cuentacontable_id = NULL;

			$centrocosto = $this->centrocostoRepository->findPorCodigo($data->ctav_ccosto);
			if ($centrocosto)
				$centrocosto_id = $centrocosto->id;
			else
				$centrocosto_id = 1;

			$moneda = $this->monedaRepository->findPorCodigo($data->ctav_cod_mon);
			if ($moneda)
				$moneda_id = $moneda->id;
			else
				$moneda_id = NULL;
	
			if ($this->flGrabaAsiento)
			{
				$observacion = $data->ctav_sistema.' '.$data->ctav_tipo.' '.$data->ctav_letra.' '.
								$data->ctav_sucursal.' '.$data->ctav_nro;

				if ($data->ctav_tipo_asiento === '   ')
					$tipoasiento_id = 1;
				else
				{
					$tipoasiento = $this->tipoasientoRepository->findPorAbreviatura($data->ctav_tipo_asiento);
					if ($tipoasiento)
						$tipoasiento_id = $tipoasiento->id;
					else
						$tipoasiento_id = 1;
		
				}
				$arr_campos = [
					'empresa_id' => $empresa_id,
					'tipoasiento_id' => $tipoasiento_id,
					'numeroasiento' => $data->ctav_nro_asiento,
					'fecha' => $data->ctav_fecha,
					'venta_id' => null,
					'movimientostock_id' => null,
					'compra_id' => null,
					'caja_movimiento_id' => null,
					'ordencompra_id' => $data->ctav_o_compra,
					'recepcionproveedor_id' => null,
					'observacion' => $observacion,
					'usuario_id' => $usuario_id,
					];
		
				$asiento = $this->model->create($arr_campos);

				$this->flGrabaAsiento = false;
			}

			// Graba tabla de movimientos de asientos
			if ($cuentacontable_id != NULL)
			{
				$arr_asimov = [
					'asiento_id' => $asiento->id,
					'cuentacontable_id' => $cuentacontable_id, 
					'centrocosto_id' => $centrocosto_id, 
					'monto' => ($data->ctav_d_h == 'D' ? $data->ctav_importe : -$data->ctav_importe), 
					'moneda_id' => $moneda_id,
					'cotizacion' => $data->ctav_cotizacion, 
					'observacion' => $data->ctav_desc_mov
				];
				$this->asiento_movimientoRepository->createUnique($arr_asimov);
			}
        }
    }

	private function traerRegistroDeAnitaSubdiario($numeroOperacion, $fecha, $cod_mon) {
		$dataAnita = DB::table('anitasubdiario')
		->select(
				'subd_sistema',
				'subd_fecha',
				'subd_tipo',
				'subd_letra',
				'subd_sucursal',
				'subd_nro',
				'subd_emisor',
				'subd_tipo_mov',
				'subd_cuenta',
				'subd_contrapartida',
				'subd_nro_operacion',
				'subd_ref_tipo',
				'subd_ref_letra',
				'subd_ref_sucursal',
				'subd_ref_nro',
				'subd_ref_sistema',
				'subd_importe',
				'subd_cod_mon',
				'subd_cotizacion',
				'subd_desc_mov',
				'subd_nro_asiento',
				'subd_procesado',
				'subd_ccosto_cta',
				'subd_ccosto_con',
				'subd_nro_interno',
				'subd_empresa',
				'subd_usuario',
				'subd_fecha_ult_act',
				'subd_hora_ult_act')
		->where('subd_nro_operacion', $numeroOperacion)
		->where('subd_fecha', $fecha)
		->where('subd_cod_mon', $cod_mon)
		->get();

		$usuario_id = Auth::user()->id;
		$this->numeroAsientoActual = 0;

		foreach ($dataAnita as $data) {
			if ($data->subd_nro_operacion != $this->numeroAsientoActual)
			{
				$this->numeroAsientoActual = $data->subd_nro_operacion;
				$this->flGrabaAsiento = true;
			}

			$empresa = $this->empresaRepository->findPorCodigo($data->subd_empresa);
			if ($empresa)
				$empresa_id = $empresa->id;
			else
				$empresa_id = 1;
						
			$cuenta = $this->cuentacontableRepository->findPorCodigo($data->subd_empresa, $data->subd_cuenta);
			if ($cuenta)
				$cuentacontable_id = $cuenta->id;
			else
				$cuentacontable_id = NULL;

			$centrocosto = $this->centrocostoRepository->findPorCodigo($data->subd_ccosto_cta);
			if ($centrocosto)
				$centrocosto_id = $centrocosto->id;
			else
				$centrocosto_id = 1;

			$moneda = $this->monedaRepository->findPorCodigo($data->subd_cod_mon);
			if ($moneda)
				$moneda_id = $moneda->id;
			else
				$moneda_id = NULL;
	
			if ($this->flGrabaAsiento)
			{
				$observacion = $data->subd_sistema.' '.$data->subd_tipo.' '.$data->subd_letra.' '.
								$data->subd_sucursal.' '.$data->subd_nro;

				switch($data->subd_sistema)
				{
					case 'V':
						$tipoasiento_id = 7;
						break;
					case 'C':
						$tipoasiento_id = 8;
						break;
					case 'T':
						$tipoasiento_id = 9;
						break;
					case 'S':
						$tipoasiento_id = 10;
						break;
				}
				$arr_campos = [
					'empresa_id' => $empresa_id,
					'tipoasiento_id' => $tipoasiento_id,
					'numeroasiento' => $data->subd_nro_operacion,
					'fecha' => $data->subd_fecha,
					'venta_id' => null,
					'movimientostock_id' => null,
					'compra_id' => null,
					'caja_movimiento_id' => null,
					'ordencompra_id' => null,
					'recepcionproveedor_id' => null,
					'observacion' => $observacion,
					'usuario_id' => $usuario_id,
					];
		
				$asiento = $this->model->create($arr_campos);

				$this->flGrabaAsiento = false;
			}

			// Graba tabla de movimientos de asientos
			if ($cuentacontable_id != NULL)
			{
				$arr_asimov = [
					'asiento_id' => $asiento->id,
					'cuentacontable_id' => $cuentacontable_id, 
					'centrocosto_id' => $centrocosto_id, 
					'monto' => ($data->subd_tipo_mov == 'D' ? $data->subd_importe : -$data->subd_importe), 
					'moneda_id' => $moneda_id,
					'cotizacion' => $data->subd_cotizacion, 
					'observacion' => $data->subd_desc_mov
				];
				$this->asiento_movimientoRepository->createUnique($arr_asimov);
			}

			// Genera contrapartida
			$cuenta = $this->cuentacontableRepository->findPorCodigo($data->subd_empresa, $data->subd_contrapartida);
			if ($cuenta)
				$cuentacontable_id = $cuenta->id;
			else
				$cuentacontable_id = NULL;
	
			$centrocosto = $this->centrocostoRepository->findPorCodigo($data->subd_ccosto_con);
			if ($centrocosto)
				$centrocosto_id = $centrocosto->id;
			else
				$centrocosto_id = 1;

			// Graba tabla de movimientos de asientos
			if ($cuentacontable_id != NULL)
			{
				$arr_asimov = [
					'asiento_id' => $asiento->id,
					'cuentacontable_id' => $cuentacontable_id, 
					'centrocosto_id' => $centrocosto_id, 
					// Si va al debe la contrapartida va al haber
					'monto' => ($data->subd_tipo_mov == 'D' ? -$data->subd_importe : $data->subd_importe), 
					'moneda_id' => $moneda_id,
					'cotizacion' => $data->subd_cotizacion, 
					'observacion' => $data->subd_desc_mov
				];
				$this->asiento_movimientoRepository->createUnique($arr_asimov);
			}
        }
    }

	private function guardarAnita($request, int $intento = 1) 
	{
		// Graba asiento
		$this->assertPayloadCtamovGrabable($request);

		$maxIntentos = max(1, 1 + (int) config('contable.asiento_ctamov_reintentos_si_vacio', 1));
		$apiAnita = new ApiAnita();

		$centrocostos = $request['centrocosto_ids'] ?? [];
		$centrocostosPrev = $request['centrocosto_id_previo'] ?? [];
		$debes = NumeroDecimalLocalSupport::listaAFloat($request['debes'] ?? []);
		$haberes = NumeroDecimalLocalSupport::listaAFloat($request['haberes'] ?? []);
		$cuentacontables = $request['cuentacontable_ids'] ?? [];
		$observaciones = $request['observaciones'] ?? [];
		$moneda_ids = $request['moneda_ids'] ?? [];
		$cotizaciones = NumeroDecimalLocalSupport::listaAFloat($request['cotizaciones'] ?? []);

		$fecha = Carbon::createFromFormat( 'Y-m-d', $request['fecha'])->format('Ymd');

		$empresa = $this->empresaRepository->findPorId($request['empresa_id']);

		if ($empresa)
			$codigoEmpresa = $empresa->codigo;
		else
			$codigoEmpresa = 1;

		$tipoasiento = $this->tipoasientoRepository->find($request['tipoasiento_id']);
		if ($tipoasiento)
			$codigoTipoAsiento = $tipoasiento->abreviatura;
		else
			$codigoTipoAsiento = 1;

		if (isset($request['sistema_ctav']) && $request['sistema_ctav'] !== '') {
			$sistema = $request['sistema_ctav'];
		} elseif ($codigoTipoAsiento == 'VTA') {
			$sistema = 'V';
		} else {
			$sistema = 'B';
		}

		$numeroOrdenCompra = (int) ($request['ctav_o_compra'] ?? 0);

		// Tipo/letra/sucursal/nro: del payload, o de venta/COM si faltan (cobranza mostrador, sync COM).
		$request = $this->completarClaveComprobanteSiFalta($request);
		if (isset($request['sistema_ctav']) && $request['sistema_ctav'] !== '') {
			$sistema = $request['sistema_ctav'];
		}
		if (trim((string) ($request['tipo'] ?? '')) !== '') {
			$tipo = $request['tipo'];
			$letra = $request['letra'] ?? ' ';
			$sucursal = (int) ($request['sucursal'] ?? 0);
			$nro = (int) ($request['nro'] ?? 0);
		} else {
			$tipo = $letra = ' ';
			$sucursal = $nro = 0;
		}

		if (($cuentacontables[0] ?? null) != null)
			$qMovimiento = count($cuentacontables);
		else
			$qMovimiento = 0;

		if ($qMovimiento <= 0) {
			throw new \RuntimeException(
				'No se puede sincronizar ctamov: el asiento no tiene cuentas contables válidas.'
			);
		}

		$lineasInsertadas = 0;
		$insertsSinConfirmacion = 0;
		$debeEsperado = 0.0;
		$haberEsperado = 0.0;

		try {
			for ($i_movimiento=0; $i_movimiento < $qMovimiento; $i_movimiento++) 
			{
				$observacion = $this->descripcionCtamovConEmisor(
					(string) ($observaciones[$i_movimiento] ?? ''),
					$request['anita_emisor'] ?? null,
				);

				$d_h = null;
				$monto = 0.0;
				$debeLin = $debes[$i_movimiento] ?? 0.0;
				$haberLin = $haberes[$i_movimiento] ?? 0.0;

				// Defensa: Debe+Haber juntos (OPP 46358) — assertBalanceado ya lo corta;
				// no combinar abs(debe+haber) ni pisar el Debe con el Haber.
				if ($debeLin > 0 && $haberLin > 0) {
					throw new \InvalidArgumentException(
						AsientoBalanceSupport::mensajeLineasConDebeYHaber([$i_movimiento], 'asiento (Anita ctamov)')
					);
				}

				if ($debeLin > 0)
				{
					$d_h = 'D';
					$monto = $debeLin;
				}

				if ($haberLin != 0)
				{
					$d_h = 'H';
					$monto = abs($haberLin);
				}

				// Línea sin importe: no grabar ctamov (evita ctav_d_h indefinido; no altera líneas con debe/haber válidos).
				if ($d_h === null) {
					continue;
				}

				$cuenta = $this->cuentacontableRepository->findPorId($cuentacontables[$i_movimiento] ?? null);
				if ($cuenta)
					$cuentacontable = $cuenta->codigo;
				else
					throw new \RuntimeException(
						'No se puede sincronizar ctamov: cuenta contable inexistente en la línea '.($i_movimiento + 1).'.'
					);

				// Select CC vacío no viaja en el POST: usar hidden centrocosto_id_previo.
				$centrocostoIdLin = $centrocostos[$i_movimiento] ?? $centrocostosPrev[$i_movimiento] ?? 0;

				$codigoCentroCosto = 0;
				if ($centrocostoIdLin)
				{
					$centrocosto = $this->centrocostoRepository->findPorId($centrocostoIdLin);
					if ($centrocosto)
						$codigoCentroCosto = $centrocosto->codigo;
					else
						$codigoCentroCosto = 0;
				}

				// I/E, OP y cobranzas mandan el id (1/2); el resync desde modelo manda el código (PES/DOL).
				$monedaRaw = $moneda_ids[$i_movimiento] ?? null;
				$moneda = is_numeric($monedaRaw)
					? $this->monedaRepository->findPorId((int) $monedaRaw)
					: $this->monedaRepository->findPorCodigo($monedaRaw);
				if ($moneda) {
					// Ferli: ctav_cod_mon es numérico (1 pesos, 2 dólares). PES/DOL queda truncado y el mayor lee pesos.
					$codigoMoneda = AsientoAnitaFerliSupport::aplica()
						? MonedaAnitaCodigoSupport::desdeMoneda($moneda)
						: $moneda->codigo;
				} else {
					$codigoMoneda = '1';
				}

				$esquemaCtamovReducido = strtoupper(config('app.empresa')) == 'EL BIERZO'
					|| AsientoAnitaFerliSupport::usaEsquemaCtamovReducido()
					|| AsientoAnitaInterformingSupport::usaEsquemaCtamovReducido();

				$docLinea = \App\Support\Contable\AsientoLineaDocumentoTextoSupport::desdeRequest($request, $i_movimiento);
				$nroLineaAnita = (int) ($docLinea['anita_nro'] ?? 0);
				$ocLineaAnita = (int) ($docLinea['nro_ordencompra'] ?? 0);
				if ($nroLineaAnita > 0) {
					$tipoIns = $docLinea['anita_tipo'] ?: $tipo;
					$letraIns = $docLinea['anita_letra'] ?: $letra;
					$sucursalIns = (int) ($docLinea['anita_sucursal'] ?? 0);
					$nroIns = $nroLineaAnita;
				} else {
					$tipoIns = $tipo;
					$letraIns = $letra;
					$sucursalIns = $sucursal;
					$nroIns = $nro;
				}
				$ocIns = $ocLineaAnita > 0 ? $ocLineaAnita : $numeroOrdenCompra;

				$colaCamposCtamov = '';
				$colaValoresCtamov = '';
				if (! $esquemaCtamovReducido) {
					$colaCamposCtamov = ',
							ctav_usuario_umod,
							ctav_fecha_umod,
							ctav_hora_umod';
					$colaValoresCtamov = ",
						'".' '."',
						'".'0'."',
						'".' '."'";
					if (! EntornoEmpresaSupport::esCrown()) {
						$colaCamposCtamov .= ',
							ctav_o_compra ';
						$colaValoresCtamov .= ',
						'.$ocIns.' ';
					}
				}

				$data = array( 'tabla' => $this->tableAnita[0], 
						'acc' => 'insert',
						'sistema' => 'contab',
						'campos' => '
							ctav_empresa,
							ctav_nro_asiento,
							ctav_nro_linea,
							ctav_d_h,
							ctav_cuenta,
							ctav_fecha,
							ctav_tipo,
							ctav_letra,
							ctav_sucursal ,
							ctav_nro,
							ctav_importe,
							ctav_desc_mov,
							ctav_cotizacion,
							ctav_cod_mon,
							ctav_sistema,
							ctav_balancea,
							ctav_tipo_asiento,
							ctav_asi_mon_ref,
							ctav_ccosto'.$colaCamposCtamov.'
						',
						'valores' => " 
						'".$codigoEmpresa."', 
						'".$request['numeroasiento']."',
						'".$i_movimiento."',
						'".$d_h."',
						'".$cuentacontable."',
						'".$fecha."',
						'".$tipoIns."',
						'".$letraIns."',
						'".$sucursalIns."',
						'".$nroIns."',
						'".abs($monto)."',
						'".$observacion."',
						'".($cotizaciones[$i_movimiento] ?? 0)."',
						'".$codigoMoneda."',
						'".$sistema."',
						'".'S'."',
						'".$codigoTipoAsiento."',
						'".'-1'."',
						'".$codigoCentroCosto."'".$colaValoresCtamov
      			);
				if (isset($this->path_sistema))
					$data['path_sistema'] = $this->path_sistema;
				// apiCall (no apiCallEscritura): bajo carga el bridge a veces responde
				// "N row(s) unloaded" en un INSERT real; lo validamos leyendo la línea.
				$respuestaInsert = (string) $apiAnita->apiCall($data);
				$errInsert = ApiAnita::extraerMensajeError($respuestaInsert === '' ? null : $respuestaInsert);
				if ($errInsert !== null) {
					Log::warning('anita_bridge.fallo', [
						'contexto' => 'asiento_ctamov_insert',
						'tabla' => $this->tableAnita[0],
						'acc' => 'insert',
						'mensaje' => $errInsert,
					]);
					throw new \RuntimeException(
						'Error al grabar en Anita (asiento_ctamov_insert): '.$errInsert
					);
				}

				$confirmado = ApiAnita::respuestaBridgeEscrituraExitosa($respuestaInsert);
				$unload = ApiAnita::mensajeRespuestaUnloadEnEscritura($respuestaInsert);
				if (! $confirmado || $unload !== null) {
					$insertsSinConfirmacion++;
					Log::warning('asiento_ctamov.insert_sin_confirmacion_filas', [
						'empresa' => $codigoEmpresa,
						'numeroasiento' => $request['numeroasiento'] ?? null,
						'nro_linea' => $i_movimiento,
						'intento' => $intento,
						'respuesta' => mb_substr(trim($respuestaInsert), 0, 200),
						'unload' => $unload !== null,
					]);
					// Si el bridge mintió y la línea no quedó, abortar el lote para reintentar limpio.
					if (! $this->ctamovTieneLinea(
						$codigoEmpresa,
						(int) $request['numeroasiento'],
						(int) $i_movimiento
					)) {
						throw new \RuntimeException(
							'Error al grabar en Anita (asiento_ctamov_insert): bridge sin confirmación'
							.' y la línea '.$i_movimiento.' no quedó en ctamov'
							.($unload !== null ? ' ('.$unload.')' : '')
							.'.'
						);
					}
				}
				$lineasInsertadas++;
				if ($d_h === 'D') {
					$debeEsperado += abs((float) $monto);
				} else {
					$haberEsperado += abs((float) $monto);
				}
			}

			if ($lineasInsertadas <= 0) {
				throw new \RuntimeException(
					'No se puede sincronizar ctamov: no se insertó ninguna línea.'
				);
			}

			// El bridge puede responder sin error y no persistir nada. Leer de vuelta
			// evita confirmar el asiento ERP con ctamov vacío (incidente TM#467).
			$dataVerificacion = [
				'acc' => 'list',
				'tabla' => $this->tableAnita[0],
				'sistema' => 'contab',
				'campos' => 'ctav_nro_linea,ctav_d_h,ctav_importe,ctav_desc_mov',
				'whereArmado' => AsientoAnitaNumeracionSupport::whereAsientoEmpresa(
					$codigoEmpresa,
					(string) $request['numeroasiento'],
				),
				'orderBy' => 'ctav_nro_linea',
			];
			if (isset($this->path_sistema)) {
				$dataVerificacion['path_sistema'] = $this->path_sistema;
			}
			$respuestaVerificacion = $apiAnita->apiCall($dataVerificacion);
			$verificacion = ApiAnita::parsearRespuestaLista((string) $respuestaVerificacion);
			if ($verificacion['error_lectura'] !== null) {
				throw new \RuntimeException(
					'No se pudo verificar ctamov después de grabar: '.$verificacion['error_lectura']
				);
			}

			$filasVerificadas = $verificacion['filas'];
			$debeVerificado = 0.0;
			$haberVerificado = 0.0;
			foreach ($filasVerificadas as $fila) {
				$importe = abs((float) ($fila->ctav_importe ?? 0));
				if (strtoupper(trim((string) ($fila->ctav_d_h ?? ''))) === 'D') {
					$debeVerificado += $importe;
				} else {
					$haberVerificado += $importe;
				}
			}

			$verificacionOk = count($filasVerificadas) === $lineasInsertadas
				&& abs($debeVerificado - $debeEsperado) < 0.01
				&& abs($haberVerificado - $haberEsperado) < 0.01;

			if (! $verificacionOk) {
				$detalle = sprintf(
					'esperado %d líneas D %.2f H %.2f; leído %d líneas D %.2f H %.2f',
					$lineasInsertadas,
					$debeEsperado,
					$haberEsperado,
					count($filasVerificadas),
					$debeVerificado,
					$haberVerificado
				);

				// Bridge “OK” vacío / Anita ocupado: borrar restos y reintentar una vez.
				if ($intento < $maxIntentos) {
					Log::warning('asiento_ctamov.verificacion_fallida_reintento', [
						'empresa' => $codigoEmpresa,
						'numeroasiento' => $request['numeroasiento'] ?? null,
						'intento' => $intento,
						'max_intentos' => $maxIntentos,
						'inserts_sin_confirmacion' => $insertsSinConfirmacion,
						'detalle' => $detalle,
					]);
					$this->eliminarAnitaYVerificarVacio($codigoEmpresa, (string) $request['numeroasiento']);

					return $this->guardarAnita($request, $intento + 1);
				}

				$msg = 'Verificación ctamov fallida: '.$detalle.'.';
				if (count($filasVerificadas) === 0) {
					$msg .= ' El bridge no persistió las líneas (Anita ocupado o respuesta vacía). Reintente en unos segundos.';
				}

				throw new \RuntimeException($msg);
			}

			// Tras UNIQUE 239 + renumeración puede quedar un asiento huérfano con la misma
			// clave FAC/… (incidente 9/12/2026: 2125617 duplicaba 8715). Limpiar otros nros.
			$this->eliminarCtamovHuerfanosMismaClave($codigoEmpresa, $request);
		} catch (\Throwable $e) {
			$mensaje = $e->getMessage();
			$esUnique239 = stripos($mensaje, '239:') !== false
				|| stripos($mensaje, 'duplicate value') !== false;
			$esUnloadBridge = stripos($mensaje, 'unload') !== false
				|| stripos($mensaje, 'bridge sin confirmación') !== false;

			// Sin TX Informix: si falló a mitad, borrar lo ya insertado para no dejar ctamov desbalanceado.
			if ($lineasInsertadas > 0 || $esUnique239) {
				try {
					$this->eliminarAnitaYVerificarVacio($codigoEmpresa, (string) $request['numeroasiento']);
				} catch (\Throwable $cleanupEx) {
					Log::warning('asiento_ctamov.cleanup_parcial_fallo', [
						'empresa' => $codigoEmpresa,
						'numeroasiento' => $request['numeroasiento'] ?? null,
						'lineas_insertadas' => $lineasInsertadas,
						'error_original' => $mensaje,
						'error_cleanup' => $cleanupEx->getMessage(),
					]);
				}
			}

			// UNIQUE / unload: reintentar una vez (opcionalmente con número libre nuevo).
			if ($intento < $maxIntentos && ($esUnique239 || $esUnloadBridge)) {
				Log::warning('asiento_ctamov.reintento_tras_unique_o_unload', [
					'empresa' => $codigoEmpresa,
					'numeroasiento' => $request['numeroasiento'] ?? null,
					'intento' => $intento,
					'unique_239' => $esUnique239,
					'unload' => $esUnloadBridge,
					'error' => mb_substr($mensaje, 0, 240),
				]);

				if ($esUnique239 && ! empty($request['empresa_id'])) {
					$request = $this->renumerarRequestTrasColisionCtamov($request, $codigoEmpresa);
				}

				// Backoff creciente: el bridge Informix bajo carga suele devolver UNLOAD en INSERT.
				usleep(min(2_000_000, 400_000 * $intento));

				return $this->guardarAnita($request, $intento + 1);
			}

			throw $e;
		}

		return 'Success';
	}

	/**
	 * ctav_desc_mov tiene 30 caracteres y no hay campo emisor en ctamov.
	 * El código del proveedor va primero para que el mayor (Anita y ERP) lo vea.
	 *
	 * Solo A-Z, 0-9 y espacio: evita que comillas, pipes u otros caracteres
	 * rompan el VALUES del bridge y disparen "1213 Character to numeric conversion".
	 */
	private function descripcionCtamovConEmisor(string $observacion, mixed $emisor): string
	{
		$texto = $this->sanitizarDescripcionCtamov($observacion);
		$codigo = MayorPlanoCuentaEmisorSupport::normalizarCodigo((string) $emisor);
		$codigo = $this->sanitizarDescripcionCtamov($codigo);
		if ($codigo !== '' && ! preg_match('/^'.preg_quote($codigo, '/').'\b/', $texto)) {
			$texto = trim($codigo.' '.$texto);
		}

		return mb_substr($texto, 0, 30);
	}

	/**
	 * Texto seguro para ctav_desc_mov en INSERT Informix vía bridge (valores entre comillas).
	 * Permite . % - (paridad p-vtabingo: «Dev. pozo acum.», «Canon … 4%»).
	 */
	private function sanitizarDescripcionCtamov(string $texto): string
	{
		// Quitar comillas, pipes, acentos y saltos; conservar letra/dígito/espacio/.%- .
		$limpio = preg_replace('/[^A-Za-z0-9 .%\\-]+/u', '', $texto) ?? '';
		$limpio = trim((string) preg_replace('/\s+/u', ' ', $limpio));

		// Por si quedó alguna comilla: duplicar estilo SQL (Informix).
		return str_replace("'", "''", $limpio);
	}

	private function assertPayloadCtamovGrabable(array $request): void
	{
		if (! isset($request['cuentacontable_ids'])
			|| ! is_array($request['cuentacontable_ids'])
			|| $request['cuentacontable_ids'] === []) {
			throw new \RuntimeException(
				'No se puede sincronizar ctamov: el asiento no tiene líneas contables.'
			);
		}

		$debes = $request['debes'] ?? [];
		$haberes = $request['haberes'] ?? [];
		$lineasConImporte = 0;

		foreach ($request['cuentacontable_ids'] as $i => $cuentaId) {
			if ((int) $cuentaId <= 0) {
				throw new \RuntimeException(
					'No se puede sincronizar ctamov: cuenta contable inválida en la línea '.($i + 1).'.'
				);
			}
			if (! $this->cuentacontableRepository->findPorId((int) $cuentaId)) {
				throw new \RuntimeException(
					'No se puede sincronizar ctamov: cuenta contable inexistente en la línea '.($i + 1).'.'
				);
			}

			if (NumeroDecimalLocalSupport::aFloat($debes[$i] ?? 0) > 0
				|| NumeroDecimalLocalSupport::aFloat($haberes[$i] ?? 0) > 0) {
				$lineasConImporte++;
			}
		}

		if ($lineasConImporte <= 0) {
			throw new \RuntimeException(
				'No se puede sincronizar ctamov: ninguna línea tiene importe.'
			);
		}

		AsientoBalanceSupport::assertBalanceadoDesdePayload(
			$request,
			'asiento (Anita ctamov)'
		);
	}

	private function actualizarAnita($request) 
	{
		// Validar antes del delete: un payload vacío nunca debe borrar el ctamov vigente.
		$this->assertPayloadCtamovGrabable(is_array($request) ? $request : (array) $request);

		$empresa = $this->empresaRepository->findPorId($request['empresa_id']);
		if ($empresa)
			$codigoEmpresa = $empresa->codigo;
		else
			$codigoEmpresa = 1;

		// Borra asiento
		$apiAnita = new ApiAnita();
        $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[0], 
				'sistema' => 'contab',
				'whereArmado' => AsientoAnitaNumeracionSupport::whereAsientoEmpresa(
					$codigoEmpresa,
					(string) $request['numeroasiento'],
				));
		if (isset($this->path_sistema))
			$data['path_sistema'] = $this->path_sistema;										
        $apiAnita->apiCallEscritura($data, 'asiento_ctamov_delete');

		try {
			Self::guardarAnita($request);
		} catch (\Throwable $e) {
			// Si el reinsert falló a mitad, guardarAnita ya intentó limpiar; reforzar delete.
			try {
				$this->eliminarAnita($codigoEmpresa, (string) $request['numeroasiento']);
			} catch (\Throwable $cleanupEx) {
				Log::warning('asiento_ctamov.reinsert_cleanup_fallo', [
					'empresa' => $codigoEmpresa,
					'numeroasiento' => $request['numeroasiento'] ?? null,
					'error_original' => $e->getMessage(),
					'error_cleanup' => $cleanupEx->getMessage(),
				]);
			}
			throw $e;
		}

		return 'Success';
	}

	private function eliminarAnita($empresa, $codigo) 
	{
		// Sin número no hay nada que ubicar en ctamov.
		if (trim((string) $codigo) === '') {
			return;
		}

        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[0], 
				'sistema' => 'contab',
				'whereArmado' => AsientoAnitaNumeracionSupport::whereAsientoEmpresa($empresa, (string) $codigo));
		if (isset($this->path_sistema))
			$data['path_sistema'] = $this->path_sistema;
		// No usar apiCallEscritura: bajo carga el bridge responde "unloaded" y tumbaría la limpieza.
		$raw = (string) $apiAnita->apiCall($data);
		$err = ApiAnita::extraerMensajeError($raw === '' ? null : $raw);
		if ($err !== null && ApiAnita::mensajeRespuestaUnloadEnEscritura($raw) === null) {
			Log::warning('anita_bridge.fallo', [
				'contexto' => 'ctamov delete',
				'tabla' => $this->tableAnita[0],
				'acc' => 'delete',
				'mensaje' => $err,
			]);
			throw new \RuntimeException('Error al grabar en Anita (ctamov delete): '.$err);
		}
	}

	/**
	 * true si existe la línea ctamov empresa+nro+nro_linea.
	 */
	private function ctamovTieneLinea(int|string $codigoEmpresa, int $nroAsiento, int $nroLinea): bool
	{
		$apiAnita = new ApiAnita();
		$data = [
			'acc' => 'list',
			'tabla' => $this->tableAnita[0],
			'sistema' => 'contab',
			'campos' => 'ctav_nro_linea',
			'whereArmado' => AsientoAnitaNumeracionSupport::whereAsientoEmpresa($codigoEmpresa, $nroAsiento)
				.' AND ctav_nro_linea = '.(int) $nroLinea,
		];
		if (isset($this->path_sistema)) {
			$data['path_sistema'] = $this->path_sistema;
		}
		$parsed = ApiAnita::parsearRespuestaLista((string) $apiAnita->apiCall($data));
		if ($parsed['error_lectura'] !== null) {
			return false;
		}

		return count($parsed['filas']) > 0;
	}

	/**
	 * Borra asientos ctamov de la misma clave de comprobante que no sean el nro vigente
	 * y que ya no existan en el ERP. Evita duplicar deudores tras colisión UNIQUE +
	 * renumeración (FAC 8715 / 2125617). No borra otro asiento vivo de la misma venta
	 * (factura y cobranza mostrador comparten la clave FAC).
	 *
	 * @param  array<string, mixed>  $request
	 */
	private function eliminarCtamovHuerfanosMismaClave(int|string $codigoEmpresa, array $request): void
	{
		$tipo = trim((string) ($request['tipo'] ?? ''));
		$letra = trim((string) ($request['letra'] ?? ''));
		$sucursal = (int) ($request['sucursal'] ?? 0);
		$nro = (int) ($request['nro'] ?? 0);
		$conservar = trim((string) ($request['numeroasiento'] ?? ''));
		if ($tipo === '' || $nro <= 0 || $conservar === '' || ! ctype_digit($conservar)) {
			return;
		}

		// La fecha va siempre. En factura de proveedor, porque el número lo pone el emisor
		// y puede repetirse. En el resto, porque sin fecha Informix recorre toda la empresa
		// (~3,4 s contra ~30 ms). El huérfano que buscamos sale de renumerar en este mismo
		// guardado, así que comparte la fecha. Un número que sigue vivo en el ERP no se borra:
		// otra factura de proveedor puede tener la misma numeración.
		$fechaAnita = $this->fechaCtamovAnita((string) ($request['fecha'] ?? ''));
		if ($fechaAnita <= 0) {
			return;
		}

		$where = " WHERE ctav_empresa = '".str_replace("'", "''", (string) $codigoEmpresa)."'"
			." AND ctav_tipo = '".str_replace("'", "''", $tipo)."'"
			." AND ctav_letra = '".str_replace("'", "''", $letra)."'"
			.' AND ctav_sucursal = '.(int) $sucursal
			.' AND ctav_nro = '.(int) $nro
			.' AND ctav_fecha = '.$fechaAnita;

		$apiAnita = new ApiAnita();
		$data = [
			'acc' => 'list',
			'tabla' => $this->tableAnita[0],
			'sistema' => 'contab',
			// descripción al final: no corre campos contables si el texto trae |
			'campos' => 'ctav_nro_asiento,ctav_nro_linea,ctav_cuenta,ctav_d_h,ctav_importe,ctav_desc_mov',
			'whereArmado' => $where,
		];
		if (isset($this->path_sistema)) {
			$data['path_sistema'] = $this->path_sistema;
		}
		$parsed = ApiAnita::parsearRespuestaLista((string) $apiAnita->apiCall($data));
		if ($parsed['error_lectura'] !== null) {
			Log::warning('asiento_ctamov.huerfanos_lectura_fallo', [
				'empresa' => $codigoEmpresa,
				'tipo' => $tipo,
				'letra' => $letra,
				'sucursal' => $sucursal,
				'nro' => $nro,
				'conservar' => $conservar,
				'error' => $parsed['error_lectura'],
			]);

			return;
		}

		$otros = [];
		$conservarNorm = (string) (int) $conservar;
		foreach ($parsed['filas'] as $fila) {
			$nroAsiento = trim((string) ($fila->ctav_nro_asiento ?? ''));
			if ($nroAsiento === '' || ! ctype_digit($nroAsiento)) {
				continue;
			}
			if ((string) (int) $nroAsiento === $conservarNorm) {
				continue;
			}
			$otros[(string) (int) $nroAsiento] = true;
		}
		if ($otros === []) {
			return;
		}

		foreach (array_keys($otros) as $nroHuerfano) {
			if ($this->numeroAsientoViveEnErp($request, (string) $nroHuerfano)) {
				Log::info('asiento_ctamov.misma_clave_otro_asiento_erp', [
					'empresa' => $codigoEmpresa,
					'tipo' => $tipo,
					'letra' => $letra,
					'sucursal' => $sucursal,
					'nro' => $nro,
					'conservar' => $conservar,
					'otro' => $nroHuerfano,
				]);

				continue;
			}

			try {
				$this->eliminarAnitaYVerificarVacio($codigoEmpresa, (string) $nroHuerfano);
				Log::warning('asiento_ctamov.huerfano_misma_clave_borrado', [
					'empresa' => $codigoEmpresa,
					'tipo' => $tipo,
					'letra' => $letra,
					'sucursal' => $sucursal,
					'nro' => $nro,
					'conservar' => $conservar,
					'borrado' => $nroHuerfano,
				]);
			} catch (\Throwable $e) {
				Log::warning('asiento_ctamov.huerfano_misma_clave_borrado_fallo', [
					'empresa' => $codigoEmpresa,
					'conservar' => $conservar,
					'borrado' => $nroHuerfano,
					'error' => $e->getMessage(),
				]);
			}
		}
	}

	/**
	 * El número sigue siendo un asiento ERP de esa empresa: no es huérfano de renumeración.
	 *
	 * @param  array<string, mixed>  $request
	 */
	private function numeroAsientoViveEnErp(array $request, string $numeroAsiento): bool
	{
		$numeroAsiento = trim($numeroAsiento);
		if ($numeroAsiento === '' || ! ctype_digit($numeroAsiento)) {
			return false;
		}

		$query = Asiento::query()->where('numeroasiento', $numeroAsiento);
		$empresaId = (int) ($request['empresa_id'] ?? 0);
		if ($empresaId > 0) {
			$query->where('empresa_id', $empresaId);
		}

		return $query->exists();
	}

	/**
	 * Borra ctamov y confirma que no queden líneas (evita 239 al reinsertar).
	 */
	private function eliminarAnitaYVerificarVacio(int|string $codigoEmpresa, string $numeroAsiento): void
	{
		$numeroAsiento = trim($numeroAsiento);
		if ($numeroAsiento === '') {
			return;
		}

		for ($i = 0; $i < 3; $i++) {
			$this->eliminarAnita($codigoEmpresa, $numeroAsiento);
			usleep(150000);
			// Siempre empresa+nro: tras DELETE hay que confirmar vacío de ESA empresa
			// (Interforming multi / AGG pueden compartir el mismo nro entre empresas).
			if (! $this->ctamovTieneLineas($codigoEmpresa, (int) $numeroAsiento, true)) {
				return;
			}
			Log::warning('asiento_ctamov.delete_incompleto_reintento', [
				'empresa' => $codigoEmpresa,
				'numeroasiento' => $numeroAsiento,
				'intento_delete' => $i + 1,
			]);
		}

		throw new \RuntimeException(
			'No se pudo limpiar ctamov del asiento '.$numeroAsiento
			.' (empresa '.$codigoEmpresa.') antes de reintentar.'
		);
	}

	/**
	 * Tras Informix 239: reserva un número libre nuevo y actualiza el asiento ERP si hay id.
	 *
	 * @param  array<string, mixed>  $request
	 * @return array<string, mixed>
	 */
	private function renumerarRequestTrasColisionCtamov(array $request, int|string $codigoEmpresa): array
	{
		$empresaId = (int) ($request['empresa_id'] ?? 0);
		$anterior = (string) ($request['numeroasiento'] ?? '');
		if ($empresaId <= 0) {
			return $request;
		}

		$nuevo = AsientoAnitaNumeracionLock::conExclusividad($empresaId, function () use ($empresaId) {
			return $this->reservarNumeroAsientoAnita($empresaId);
		});

		$request['numeroasiento'] = $nuevo;

		$asientoId = (int) ($request['id'] ?? 0);
		$actualizados = 0;
		if ($asientoId > 0) {
			$actualizados = $this->model->whereKey($asientoId)->update(['numeroasiento' => $nuevo]);
		}
		// No fallback por empresa+número: bajo concurrencia puede renumerar otro asiento
		// (ej. transferencia) que reutilizó el mismo candidato.

		AsientoCtamovRollbackSupport::registrarSiHayTransaccion($empresaId, (string) $nuevo);

		Log::warning('asiento_anita.numeracion.renumero_tras_unique', [
			'empresa_id' => $empresaId,
			'codigo_empresa' => $codigoEmpresa,
			'anterior' => $anterior,
			'nuevo' => $nuevo,
			'asiento_id' => $asientoId ?: null,
			'erp_actualizado' => $actualizados > 0,
		]);

		return $request;
	}

	// Devuelve ultimo codigo de asientos + 1 para agregar nuevos en Anita

	private function ultimoAsiento($empresa_id) 
	{
		$asiento = $this->model->select('numeroasiento')->where('empresa_id', $empresa_id)->orderBy('id', 'desc')->first();
		
		$numeroasiento = 0;
        if ($asiento) 
		{
			$numeroasiento = $asiento->numeroasiento;
			$numeroasiento = $numeroasiento + 1;
		}
		else	
			$numeroasiento = 1;

		return $numeroasiento;
	}

	public function reservarNumeroAsientoAnitaParaErp(int $empresaId): int
	{
		return (int) AsientoAnitaNumeracionLock::conExclusividad($empresaId, function () use ($empresaId) {
			return $this->reservarNumeroAsientoAnita($empresaId);
		});
	}

	private function ultimoAsientoAnita($empresa_id) 
	{
		return AsientoAnitaNumeracionLock::conExclusividad((int) $empresa_id, function () use ($empresa_id) {
			return $this->reservarNumeroAsientoAnita((int) $empresa_id);
		});
	}

	/**
	 * Reserva el próximo número en el numerador Anita y garantiza que ctamov
	 * no tenga ya líneas para ese nro (salta ocupados dejados por Anita nativo).
	 */
	private function reservarNumeroAsientoAnita(int $empresa_id)
	{
		$numeroErp = AsientoNumeradorErpSupport::reservarSiHabilitado($empresa_id);
		if ($numeroErp !== null) {
			return $numeroErp;
		}

		$empresa = $this->empresaRepository->find($empresa_id);
		$codigoEmpresa = $empresa ? $empresa->codigo : $empresa_id;

		$candidato = $this->leerSiguienteCandidatoNumeradorAnita($codigoEmpresa);
		$eleccion = AsientoAnitaNumeracionSupport::siguienteLibre(
			$candidato,
			fn (int $nro) => $this->ctamovTieneLineas($codigoEmpresa, $nro),
		);

		$this->persistirNumeradorAnita($codigoEmpresa, $eleccion['numero']);

		if ($eleccion['saltados'] !== []) {
			Log::warning('asiento_anita.numeracion.salto_ocupados', [
				'empresa_id' => $empresa_id,
				'codigo_empresa' => $codigoEmpresa,
				'candidato_inicial' => $candidato,
				'asignado' => $eleccion['numero'],
				'saltados' => $eleccion['saltados'],
			]);
		}

		return $eleccion['numero'];
	}

	/**
	 * Lee numabm / numerador y devuelve el candidato (último + 1) sin persistir.
	 */
	private function leerSiguienteCandidatoNumeradorAnita(int|string $codigoEmpresa): int
	{
		$apiAnita = new ApiAnita();

		if (AsientoAnitaFerliSupport::aplica()) {
			return AsientoAnitaFerliSupport::leerSiguienteCandidato(
				isset($this->path_sistema) ? (string) $this->path_sistema : null
			);
		}

		if (AsientoAnitaInterformingSupport::aplica()) {
			return AsientoAnitaInterformingSupport::leerSiguienteCandidato(
				$codigoEmpresa,
				isset($this->path_sistema) ? (string) $this->path_sistema : null
			);
		}

		if (strtoupper(config('app.empresa')) == 'EL BIERZO') {
			$data = [
				'acc' => 'list',
				'tabla' => 'numerador',
				'sistema' => 'ventas',
				'campos' => 'num_ult_numero',
				'whereArmado' => " WHERE num_clave='501'",
			];
			if (isset($this->path_sistema)) {
				$data['path_sistema'] = $this->path_sistema;
			}

			return (int) ($this->listarNumeradorAnitaConReintento(
				$apiAnita,
				$data,
				'numerador Anita (clave 501)'
			)['filas'][0]->num_ult_numero ?? 0) + 1;
		}

		$data = [
			'acc' => 'list',
			'tabla' => 'numabm',
			'sistema' => 'shared',
			'campos' => 'numa_ult_numero',
			'whereArmado' => " WHERE numa_sistema='contab' and numa_programa='a-ctamov.c' and numa_referencia='"
				.str_replace("'", "''", (string) $codigoEmpresa)."'",
		];
		if (isset($this->path_sistema)) {
			$data['path_sistema'] = $this->path_sistema;
		}

		return (int) ($this->listarNumeradorAnitaConReintento(
			$apiAnita,
			$data,
			'numabm Anita (a-ctamov.c emp '.$codigoEmpresa.')'
		)['filas'][0]->numa_ult_numero ?? 0) + 1;
	}

	/**
	 * Reintenta list del numerador: el bridge viejo a veces no genera el CSV (fopen) o lista vacío.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array{filas: list<object>, error_lectura: ?string}
	 */
	private function listarNumeradorAnitaConReintento(ApiAnita $apiAnita, array $data, string $contexto): array
	{
		$max = max(1, (int) config('contable.asiento_numabm_reintentos', 3));
		$ultimoError = 'sin filas';

		for ($intento = 1; $intento <= $max; $intento++) {
			$parsed = ApiAnita::parsearRespuestaLista((string) $apiAnita->apiCall($data));
			if ($parsed['error_lectura'] === null && $parsed['filas'] !== []) {
				return $parsed;
			}
			$ultimoError = $parsed['error_lectura'] ?? 'sin filas';
			if ($intento < $max) {
				Log::warning('asiento_anita.numeracion.lectura_reintento', [
					'contexto' => $contexto,
					'intento' => $intento,
					'mensaje' => $ultimoError,
				]);
				usleep(200000 * $intento);
			}
		}

		throw new \RuntimeException('No se pudo leer '.$contexto.': '.$ultimoError);
	}

	private function persistirNumeradorAnita(int|string $codigoEmpresa, int $numeroAsignado): void
	{
		$apiAnita = new ApiAnita();

		if (AsientoAnitaFerliSupport::aplica()) {
			AsientoAnitaFerliSupport::persistirNumerador(
				$numeroAsignado,
				isset($this->path_sistema) ? (string) $this->path_sistema : null
			);

			return;
		}

		if (AsientoAnitaInterformingSupport::aplica()) {
			AsientoAnitaInterformingSupport::persistirNumerador(
				$codigoEmpresa,
				$numeroAsignado,
				isset($this->path_sistema) ? (string) $this->path_sistema : null
			);

			return;
		}

		if (strtoupper(config('app.empresa')) == 'EL BIERZO') {
			$data = [
				'acc' => 'update',
				'tabla' => 'numerador',
				'sistema' => 'ventas',
				'valores' => " num_ult_numero = '".$numeroAsignado."' ",
				'whereArmado' => " WHERE num_clave='501'",
			];
		} else {
			$data = [
				'acc' => 'update',
				'tabla' => 'numabm',
				'sistema' => 'shared',
				'valores' => " numa_ult_numero = '".$numeroAsignado."' ",
				'whereArmado' => " WHERE numa_sistema='contab' and numa_programa='a-ctamov.c' and numa_referencia='"
					.str_replace("'", "''", (string) $codigoEmpresa)."'",
			];
		}
		if (isset($this->path_sistema)) {
			$data['path_sistema'] = $this->path_sistema;
		}
		$apiAnita->apiCallEscritura($data, 'asiento_numerador_reservar');
	}

	/**
	 * true si Informix ya tiene al menos una línea ctamov para el nro (y empresa si aplica).
	 *
	 * La lectura es solo por ctav_nro_asiento (~30 ms). Empresa+nro recorre toda la
	 * empresa (~3 s). Si el numerador es por empresa, la empresa se filtra en las filas.
	 *
	 * @param  bool  $forzarFiltroEmpresa  true tras DELETE: vacío solo de esa empresa.
	 */
	private function ctamovTieneLineas(
		int|string $codigoEmpresa,
		int $nroAsiento,
		bool $forzarFiltroEmpresa = false,
	): bool {
		$apiAnita = new ApiAnita();
		$data = [
			'acc' => 'list',
			'tabla' => $this->tableAnita[0],
			'sistema' => 'contab',
			'campos' => 'ctav_empresa,ctav_nro_asiento',
			'whereArmado' => AsientoAnitaNumeracionSupport::whereOcupacionCtamov(
				$codigoEmpresa,
				$nroAsiento,
				$forzarFiltroEmpresa,
			),
		];
		if (isset($this->path_sistema)) {
			$data['path_sistema'] = $this->path_sistema;
		}

		// Reintentar solo si el bridge falla (unload / error_lectura). Lista vacía = libre.
		$max = max(1, (int) config('contable.asiento_numabm_reintentos', 3));
		$ultimoError = null;
		for ($intento = 1; $intento <= $max; $intento++) {
			$raw = (string) $apiAnita->apiCall($data);
			if (ApiAnita::mensajeRespuestaUnloadEnEscritura($raw) !== null) {
				$ultimoError = 'unload en lectura';
				Log::warning('asiento_ctamov.ocupacion_lectura_unload', [
					'empresa' => $codigoEmpresa,
					'numeroasiento' => $nroAsiento,
					'intento' => $intento,
					'forzar_empresa' => $forzarFiltroEmpresa,
				]);
				if ($intento < $max) {
					usleep(200000 * $intento);
				}
				continue;
			}
			$parsed = ApiAnita::parsearRespuestaLista($raw);
			if ($parsed['error_lectura'] !== null) {
				$ultimoError = $parsed['error_lectura'];
				if ($intento < $max) {
					usleep(200000 * $intento);
				}
				continue;
			}

			return AsientoAnitaNumeracionSupport::filasOcupan(
				$parsed['filas'],
				$codigoEmpresa,
				AsientoAnitaNumeracionSupport::filtrarEmpresaEnOcupacion($forzarFiltroEmpresa),
			);
		}

		throw new \RuntimeException(
			'No se pudo verificar ocupación de ctamov asiento '.$nroAsiento.': '
			.($ultimoError ?? 'sin respuesta')
		);
	}

	private function assertPeriodoContablePermitido(array $data, bool $esModificacion = false): void
	{
		if (empty($data['empresa_id']) || empty($data['fecha'])) {
			return;
		}

		$alcance = AsientoAlcanceCierreSupport::alcanceParaValidar($data, $esModificacion);
		$opciones = [];

		if ($alcance === PeriodoContableCierreSupport::ALCANCE_FACTURACION) {
			$opciones['modofacturacion_pv'] = $data['modofacturacion_pv'] ?? null;
			if (! empty($data['fechajornada'])) {
				$opciones['fechajornada'] = (string) $data['fechajornada'];
			} elseif (! empty($data['venta_id'])) {
				$fechajornadaVenta = Venta::query()
					->whereKey((int) $data['venta_id'])
					->value('fechajornada');
				if ($fechajornadaVenta) {
					$opciones['fechajornada'] = (string) $fechajornadaVenta;
				}
			}
		}

		if (! empty($data['omitir_validacion'])) {
			$opciones['omitir_validacion'] = true;
		}

		PeriodoContableCierreSupport::assertOperacionPermitida(
			(int) $data['empresa_id'],
			(string) $data['fecha'],
			$alcance,
			(int) (Auth::id() ?? 0) ?: null,
			$opciones
		);
	}
}
