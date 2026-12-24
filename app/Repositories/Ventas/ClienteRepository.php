<?php

namespace App\Repositories\Ventas;

use App\Models\Ventas\Cliente;
use App\Models\Contable\Cuentacontable;
use App\Models\Configuracion\Impuesto;
use App\Models\Configuracion\Localidad;
use App\Models\Configuracion\Provincia;
use App\Models\Configuracion\Pais;
use App\Models\Ventas\Zonavta;
use App\Models\Ventas\Subzonavta;
use App\Models\Ventas\Vendedor;
use App\Models\Ventas\Condicionventa;
use App\Models\Ventas\Transporte;
use App\Models\Ventas\Abasto;
use App\Models\Ventas\Coeficiente;
use App\Models\Ventas\Cliente_Articulo_Suspendido;
use App\Models\Ventas\Cliente_Seguimiento;
use App\Models\Ventas\Cliente_Cm05;
use App\Models\Ventas\Distribuidor;
use App\Models\Ventas\Cobrador;
use App\Models\Ventas\TipoempresaCliente;
use App\Models\Stock\Articulo;
use App\Models\Stock\Listaprecio;
use App\Models\Stock\Mventa;
use App\Models\Configuracion\Tipodocumento;
use App\Models\Configuracion\Condicioniva;
use App\Models\Seguridad\Usuario;
use App\Repositories\Ventas\DescuentoventaRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\ApiAnita;
use App\Support\Ventas\ClienteListadoFiltros;
use App\Support\Ventas\ClienteListadoColumnas;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Ventas\ClienteAnitaNumeracionSupport;
use App\Support\Ventas\ClienteNumeradorErpSupport;
use App\Support\Ventas\ClienteAnitaColisionSupport;
use App\Support\Ventas\ClienteCodigoSecuenciaSupport;
use App\Support\Ventas\ClienteCodigoEmpleadoBierzoSupport;
use App\Support\Ventas\ClienteAnitaVillafrancaSupport;
use App\Support\Ventas\ClienteAnitaGeoSupport;
use App\Support\Ventas\ClienteAnitaZonamultSupport;
use App\Support\Ventas\ClienteDocumentoAnitaSupport;
use App\Support\Ventas\ClienteExclusionPercepcionSupport;
use App\Support\Compras\ProveedorExclusionAnitaSupport;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Ventas\NotaCreditoClienteAprobacionSupport;
use App\Support\Configuracion\LocalidadProvinciaSupport;
use App\Support\Ventas\ClienteCuentacontableDefaultSupport;
use App\Support\Ventas\ClienteCoeficienteExtraSupport;
use App\Support\Ventas\ClienteAnitaEsquemaSupport;
use App\Support\Ventas\ClienteDespachoSupport;
use App\Support\Ventas\ClientePoliticaComercialSupport;
use App\Services\Ventas\ClienteAnitaSyncService;
use App\Traits\AnitaBridgeEscritura;
use Carbon\Carbon;
use Auth;
use Illuminate\Support\Facades\DB;

class ClienteRepository implements ClienteRepositoryInterface
{
    use AnitaBridgeEscritura;

    protected $model;
    protected $tableAnita = ['climae', 'cliley', 'clicomi', 'movscli', 'stksuspcli'];
    protected $keyField = 'codigo';
    protected $keyFieldAnita = 'clim_cliente';
	private $vendedorRepository;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Cliente $cliente,
								VendedorRepositoryInterface $vendedorRepository
								)
    {
        $this->model = $cliente;
		$this->vendedorRepository = $vendedorRepository;
    }

    public function create(array $data, ?bool $syncAnita = null)
    {
		$secuencia = (string) ($data['secuencia_codigo'] ?? '');
		unset($data['secuencia_codigo']);

		if (ClienteAnitaNumeracionSupport::codigoAutomatico()
			|| config('app.empresa') !== 'INTERFORMING'
		) {
			if (ClienteCodigoSecuenciaSupport::esPedidoGastronomia($secuencia)) {
				$data['codigo'] = ClienteCodigoSecuenciaSupport::proximoGastronomia(true);
			} elseif (ClienteCodigoEmpleadoBierzoSupport::esPedidoEmpleado($secuencia)) {
				$data['codigo'] = ClienteCodigoEmpleadoBierzoSupport::reservarSiguiente();
			} else {
				$codigo = '';
				self::ultimoCodigo($codigo);
				$data['codigo'] = $codigo;
			}
		}
		$data['estado'] = '0';

		if (EntornoEmpresaSupport::esElBierzo()) {
			$data['emitenotadecredito'] = 'NO EMITE';
			$data['agregabonificacion'] = Cliente::$enumAgregaBonificacion['S'];
			$data['coeficiente_id'] = $data['coeficiente_id'] ?? null;
			$data['coeficienteextra'] = ClienteCoeficienteExtraSupport::valorParaGrabar(
				isset($data['coeficienteextra']) ? (float) $data['coeficienteextra'] : null
			);
			$data['porcentajelogistica'] = $data['porcentajelogistica'] ?? 0;
			$data['emitecertificado'] = Cliente::normalizarEmiteCertificado($data['emitecertificado'] ?? 'S');
		}

		$cuentaIdAlta = ClienteCuentacontableDefaultSupport::idParaGrabadoAbm(
			null,
			$data['cuentacontable_id'] ?? null
		);
		if ($cuentaIdAlta !== null) {
			$data['cuentacontable_id'] = $cuentaIdAlta;
		}

		if ($data['retieneiva'] == null)
			$data['retieneiva'] = 'N';

		if ($data['condicioniibb_id'] == null)
			$data['condicioniibb_id'] = '4';

		$data = LocalidadProvinciaSupport::aplicar($data);

        $cliente = $this->model->create($data);

		return $cliente;
    }

	public function registrarNumeradorAnitaTrasAlta(string $codigo): void
	{
		if (! ClienteAnitaNumeracionSupport::estaHabilitada()) {
			return;
		}

		if (ClienteCodigoEmpleadoBierzoSupport::esCodigoDeSerie($codigo)) {
			return;
		}

		$numero = (int) ltrim(trim($codigo), '0');

		ClienteAnitaNumeracionSupport::registrarCodigoAsignadoEnNumerador($numero);
	}

    public function update(array $data, $id, ?bool $syncAnita = null)
    {
        if (($data['estado'] ?? '') === Cliente::ESTADO_REGULARIZADO) {
            $this->assertEstadoRegularizadoPermitido($data);
            $data['tiposuspension_id'] = null;
        }

		$data = LocalidadProvinciaSupport::aplicar($data);

		if (EntornoEmpresaSupport::esElBierzo()) {
			$data['agregabonificacion'] = Cliente::$enumAgregaBonificacion['S'];
			if (array_key_exists('emitecertificado', $data)) {
				$data['emitecertificado'] = Cliente::normalizarEmiteCertificado($data['emitecertificado']);
			}
			$data['coeficienteextra'] = ClienteCoeficienteExtraSupport::valorParaGrabar(
				isset($data['coeficienteextra']) ? (float) $data['coeficienteextra'] : null
			);
		}

		if (auth()->check() && ! ClienteCuentacontableDefaultSupport::puedeModificarEnAbm()) {
			$cuentaId = ClienteCuentacontableDefaultSupport::idParaGrabadoAbm((int) $id, null);
			if ($cuentaId !== null) {
				$data['cuentacontable_id'] = $cuentaId;
			} else {
				unset($data['cuentacontable_id']);
			}
		} elseif (array_key_exists('cuentacontable_id', $data)) {
			$cuentaId = ClienteCuentacontableDefaultSupport::idParaGrabadoAbm(
				(int) $id,
				$data['cuentacontable_id']
			);
			if ($cuentaId !== null) {
				$data['cuentacontable_id'] = $cuentaId;
			}
		}

		$secuencia = (string) ($data['secuencia_codigo'] ?? '');
		unset($data['secuencia_codigo']);

		$clienteModelo = $this->model->findOrFail($id);
		if (ClienteAnitaNumeracionSupport::codigoAutomatico()
			|| config('app.empresa') !== 'INTERFORMING'
		) {
			if (ClienteCodigoSecuenciaSupport::debeReasignarAGastronomia($clienteModelo->codigo, $secuencia)) {
				$data['codigo'] = ClienteCodigoSecuenciaSupport::proximoGastronomia(true);
			} else {
				unset($data['codigo']);
			}
		}

        $cliente = $clienteModelo->update($data);

		// Anita: sincronizarAnitaDespuesDeGrabado() tras tablas asociadas (evita doble sync stksuspcli).

		return $cliente;

        //return $this->model->where('id', $id)
         //   ->update($data);
    }

    /**
     * Alterna Emite NC en ERP y sincroniza Anita (Bierzo).
     * Si Anita tiene el registro bloqueado, el ERP queda grabado y se avisa sin 500.
     *
     * @return array{emitenotadecredito: string, aviso: ?string}
     */
    public function updateEmiteNc($id): array
    {
        $cliente = $this->model->findOrFail($id);

		if (NotaCreditoClienteAprobacionSupport::clienteAutoriza($cliente->emitenotadecredito)) {
            $emite = ['emitenotadecredito' => NotaCreditoClienteAprobacionSupport::NO_EMITE];
		} else {
			$emite = ['emitenotadecredito' => NotaCreditoClienteAprobacionSupport::EMITE];
		}

		$this->model->find($id)->update($emite);

        $aviso = null;
		if (EntornoEmpresaSupport::esElBierzo()) {
            try {
                $this->actualizarEmiteNcConReintentos($emite, (string) $cliente->codigo);
            } catch (\Throwable $e) {
                \Log::warning('cliente.emite_nc.anita_fallo', [
                    'cliente_id' => (int) $id,
                    'codigo' => (string) $cliente->codigo,
                    'valor' => $emite['emitenotadecredito'],
                    'mensaje' => $e->getMessage(),
                ]);
                $aviso = 'Se guardó en el ERP, pero Anita no pudo actualizarse ahora'
                    .' (registro bloqueado u ocupado). Reintentá Emite NC en unos segundos.';
            }
		}

		return [
            'emitenotadecredito' => $emite['emitenotadecredito'],
            'aviso' => $aviso,
        ];
    }

    /**
     * El Bierzo: tras emitir NC, deja al cliente en «No Emite Nota de Credito» (ERP + Anita).
     * No corta la emisión si Anita está bloqueada: el ERP queda grabado y se loguea.
     */
    public function marcarNoEmiteNcTrasNotaCredito(int $id): void
    {
        if (! NotaCreditoClienteAprobacionSupport::exigeAprobacionDelCliente() || $id <= 0) {
            return;
        }

        $cliente = $this->model->find($id);
        if (! $cliente) {
            return;
        }

        if (! NotaCreditoClienteAprobacionSupport::clienteAutoriza($cliente->emitenotadecredito)) {
            return;
        }

        $emite = ['emitenotadecredito' => NotaCreditoClienteAprobacionSupport::NO_EMITE];
        $this->model->find($id)->update($emite);

        try {
            $this->actualizarEmiteNcConReintentos($emite, (string) $cliente->codigo);
        } catch (\Throwable $e) {
            \Log::warning('cliente.emite_nc.revocar_tras_nc.anita_fallo', [
                'cliente_id' => (int) $id,
                'codigo' => (string) $cliente->codigo,
                'mensaje' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Anita Informix a veces responde 263 (record locked). Reintenta antes de fallar.
     */
    private function actualizarEmiteNcConReintentos(array $emite, string $codigo, int $intentos = 3): void
    {
        $ultimo = null;
        for ($i = 0; $i < $intentos; $i++) {
            try {
                $this->actualizarEmiteNc($emite, $codigo);

                return;
            } catch (\Throwable $e) {
                $ultimo = $e;
                $msg = $e->getMessage();
                $esLock = stripos($msg, 'Could not lock') !== false
                    || stripos($msg, '263:') !== false
                    || stripos($msg, 'record is locked') !== false;
                if (! $esLock) {
                    throw $e;
                }
                usleep(350000 * ($i + 1));
            }
        }

        throw $ultimo ?? new \RuntimeException('No se pudo actualizar Emite NC en Anita.');
    }

    public function delete($id)
    {
    	$cliente = Cliente::find($id);

		if ($cliente && config('app.anita_sync_cliente_write', false)) {
			self::eliminarAnita($cliente->codigo);
		}

        $cliente = $this->model->destroy($id);

		return $cliente;
    }

    public function find($id)
    {
		// Filtra vendedores
		$vendedores = $this->vendedorRepository->leeVendedoresAsociados();

        $cliente = $this->model->with("cliente_entregas.zonavtas")->with("cliente_seguimientos")
										->with("cliente_cm05s.provincias")
										->with("cliente_exclusion_percepcions.provincias")
										->with("cliente_avisos")
										->with("cliente_articulo_suspendidos")->with("cliente_archivos")
										->with("provincias")->with("localidades")->with("paises")
										->with("tipossuspensioncliente")->with('zonavtas')
										->with("abastos")->with("coeficientes")
										->with("vendedores")->with("cobradores")->with("distribuidores")->with("cuentascontables")
										->where('id', $id);

		if (count($vendedores) > 0)
			$cliente = $cliente->whereIn('vendedor_id', $vendedores);

		$cliente = $cliente->first();

		if (null == $cliente)										
            throw new ModelNotFoundException("Registro no encontrado");

        return $cliente;
    }

	public function motivoNoEncontradoPorCodigo($codigo): string
	{
		$codigo = trim((string) $codigo);
		$cliente = $this->model->with('vendedores:id,nombre')
			->where('codigo', $codigo)
			->first(['id', 'codigo', 'vendedor_id']);

		if ($cliente === null) {
			return 'No existe el cliente con código '.$codigo.'.';
		}

		$vendedores = $this->vendedorRepository->leeVendedoresAsociados();
		if (count($vendedores) > 0 && ! in_array((int) $cliente->vendedor_id, array_map('intval', $vendedores), true)) {
			$nombreVendedor = $cliente->vendedores->nombre ?? ('id '.$cliente->vendedor_id);

			return 'El cliente '.$codigo.' es del vendedor '.$nombreVendedor.', que no está asociado a su usuario.';
		}

		return 'No se encontró el cliente con código '.$codigo.'.';
	}

	public function findPorCodigo($codigo)
    {
		// Filtra vendedores
		$vendedores = $this->vendedorRepository->leeVendedoresAsociados();

		$cliente = $this->model->with("cliente_entregas.zonavtas")->with("cliente_seguimientos")
										->with("cliente_cm05s.provincias")
										->with("cliente_exclusion_percepcions.provincias")
										->with("cliente_avisos")
										->with("cliente_articulo_suspendidos")->with("cliente_archivos")
										->with("provincias")->with("localidades")->with("paises")
										->with("tipossuspensioncliente")->with('zonavtas')
										->with("abastos")->with("coeficientes")
										->with("vendedores")->with("cobradores")->with("distribuidores")->with("cuentascontables")
										->where('codigo', $codigo);

		if (count($vendedores) > 0)
			$cliente = $cliente->whereIn('vendedor_id', $vendedores);

		$cliente = $cliente->first();

		if (null == $cliente)										
            throw new ModelNotFoundException("Registro no encontrado");

        return $cliente;
    }

	public function findPorNumeroDocumento($numerodocumento)
    {
		$cliente = $this->model->with("cliente_entregas.zonavtas")->with("cliente_seguimientos")
										->with("cliente_cm05s.provincias")
										->with("cliente_exclusion_percepcions.provincias")
										->with("cliente_avisos")
										->with("cliente_articulo_suspendidos")->with("cliente_archivos")
										->with("provincias")->with("localidades")->with("paises")
										->with("tipossuspensioncliente")->with('zonavtas')
										->with("abastos")->with("coeficientes")
										->with("vendedores")->with("cobradores")->with("distribuidores")->with("cuentascontables")
										->where('numerodocumento', $numerodocumento);

		$cliente = $cliente->first();

        return $cliente;
    }

    public function findOrFail($id)
    {
        if (null == $cliente = $this->model->with("cliente_entregas.zonavtas")->with("cliente_seguimientos")
											->with("cliente_cm05s.provincias")
										->with("cliente_exclusion_percepcions.provincias")
										->with("cliente_avisos")
											->with("cliente_articulo_suspendidos")->with("cliente_archivos")
											->with("provincias")->with("provinciasIibb")->with("localidades")->with("paises")
											->with("tipossuspensioncliente")->with('zonavtas')
											->with("abastos")->with("coeficientes")
										->with("vendedores")->with("cobradores")->with("distribuidores")->with("listaprecios")->with("cuentascontables")
											->findOrFail($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }
        return $cliente;
    }

	public function actualizaPadronMipymePorCuit($cuit, $modo)
	{
		$this->model->whereRaw("REPLACE(REPLACE(numerodocumento, '-', ''), '.', '') = ?", [$cuit])
					->update(['modofacturacion' => $modo]);
	}

	public function actualizaPadronMipyme($modo)
	{
		$this->model->query()->update(['modofacturacion' => $modo]);
	}

	public function actualizaPadronMipymeDesdePadron(string $modo): int
	{
		$actualizados = 0;
		$tabla = $this->model->getTable();

		DB::table('padron_mipyme')
			->select('id', 'cuit')
			->orderBy('id')
			->chunkById(1000, function ($filas) use ($modo, $tabla, &$actualizados) {
				$cuits = [];
				foreach ($filas as $fila) {
					$cuit = preg_replace('/\D+/', '', (string) ($fila->cuit ?? '')) ?? '';
					if ($cuit !== '') {
						$cuits[$cuit] = true;
					}
				}
				$cuits = array_keys($cuits);
				if ($cuits === []) {
					return;
				}

				$placeholders = implode(',', array_fill(0, count($cuits), '?'));
				$actualizados += $this->model
					->whereRaw(
						"REPLACE(REPLACE(REPLACE({$tabla}.numerodocumento, '-', ''), '.', ''), ' ', '') IN ({$placeholders})",
						$cuits
					)
					->update(['modofacturacion' => $modo]);
			});

		return $actualizados;
	}

	/**
	 * Código ERP unificado para comparar con Anita (solo numéricos; alfanuméricos sin cambio).
	 */
	private function normalizarCodigoCliente(?string $codigo): string
	{
		$codigo = trim((string) $codigo);
		if ($codigo === '') {
			return '';
		}
		if (ctype_digit($codigo)) {
			$sinCeros = ltrim($codigo, '0');

			return $sinCeros !== '' ? $sinCeros : '0';
		}

		return $codigo;
	}

	/**
	 * Variantes de código que pueden coexistir en BD (3016 vs 003016).
	 *
	 * @return list<string>
	 */
	private function variantesCodigoCliente(string $codigo): array
	{
		$codigo = trim($codigo);
		if ($codigo === '') {
			return [];
		}
		if (! ctype_digit($codigo)) {
			return [$codigo];
		}
		$norm = $this->normalizarCodigoCliente($codigo);

		return array_values(array_unique([$codigo, $norm, str_pad($norm, 6, '0', STR_PAD_LEFT)]));
	}

	private function queryClientePorCodigo(string $codigo)
	{
		$variantes = $this->variantesCodigoCliente($codigo);
		if ($variantes === []) {
			return $this->model->newQuery()->whereRaw('1 = 0');
		}

		return $this->model->newQuery()->whereIn('codigo', $variantes);
	}

	public function existeClientePorCodigo(string $codigo): bool
	{
		return $this->queryClientePorCodigo($codigo)->exists();
	}

    public function sincronizarConAnita()
    {
        app(ClienteAnitaSyncService::class)->sincronizarConAnita();
    }

    /**
     * Actualiza cliente.distribuidor_id en el ERP leyendo clim_distribuidor desde Anita (solo lectura bridge).
     *
     * @return array{en_anita:int, actualizados:int, omitidos:int, sin_cliente:int, errores:list<string>}
     */
    public function actualizarDistribuidorIdDesdeAnita(): array
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        if (config('app.empresa') !== 'EL BIERZO') {
            throw new \RuntimeException('La sincronización de distribuidor en clientes solo aplica a EL BIERZO.');
        }

        $ret = ['en_anita' => 0, 'actualizados' => 0, 'omitidos' => 0, 'sin_cliente' => 0, 'errores' => []];

        $api = new ApiAnita();
        $payload = [
            'acc' => 'list',
            'tabla' => $this->tableAnita[0],
            'campos' => 'clim_cliente, clim_distribuidor',
            'sistema' => 'ventas',
        ];
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall($payload));
        if ($parsed['error_lectura'] !== null) {
            throw new \RuntimeException($parsed['error_lectura']);
        }

        foreach ($parsed['filas'] as $row) {
            $ret['en_anita']++;
            $codigo = trim((string) ($row->clim_cliente ?? ''));
            if ($codigo === '') {
                $ret['omitidos']++;

                continue;
            }

            try {
                $cliente = $this->queryClientePorCodigo($codigo)->first();
                if ($cliente === null) {
                    $ret['sin_cliente']++;

                    continue;
                }

                $distribuidorId = Distribuidor::resolverIdPorCodigoAnita($row->clim_distribuidor ?? null);
                $actual = $cliente->distribuidor_id !== null ? (int) $cliente->distribuidor_id : null;

                if ($actual === $distribuidorId) {
                    $ret['omitidos']++;

                    continue;
                }

                $cliente->distribuidor_id = $distribuidorId;
                $cliente->save();
                $ret['actualizados']++;
            } catch (\Throwable $e) {
                $ret['errores'][] = "Cliente Anita clim_cliente={$codigo}: ".$e->getMessage();
            }
        }

        return $ret;
    }

    public function actualizarCobradorIdDesdeAnita(): array
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $ret = ['en_anita' => 0, 'actualizados' => 0, 'omitidos' => 0, 'sin_cliente' => 0, 'errores' => []];

        $api = new ApiAnita();
        $payload = [
            'acc' => 'list',
            'tabla' => $this->tableAnita[0],
            'campos' => 'clim_cliente, clim_cobrador',
            'sistema' => 'ventas',
        ];
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall($payload));
        if ($parsed['error_lectura'] !== null) {
            throw new \RuntimeException($parsed['error_lectura']);
        }

        foreach ($parsed['filas'] as $row) {
            $ret['en_anita']++;
            $codigo = trim((string) ($row->clim_cliente ?? ''));
            if ($codigo === '') {
                $ret['omitidos']++;

                continue;
            }

            try {
                $cliente = $this->queryClientePorCodigo($codigo)->first();
                if ($cliente === null) {
                    $ret['sin_cliente']++;

                    continue;
                }

                $cobradorId = Cobrador::resolverIdPorCodigoAnita($row->clim_cobrador ?? null);
                $actual = $cliente->cobrador_id !== null ? (int) $cliente->cobrador_id : null;

                if ($actual === $cobradorId) {
                    $ret['omitidos']++;

                    continue;
                }

                $cliente->cobrador_id = $cobradorId;
                $cliente->save();
                $ret['actualizados']++;
            } catch (\Throwable $e) {
                $ret['errores'][] = "Cliente Anita clim_cliente={$codigo}: ".$e->getMessage();
            }
        }

        return $ret;
    }

    /**
     * Alinea cliente.coeficiente_id con clim_coef de Anita (Anita manda). No escribe en Informix.
     *
     * @return array{
     *   en_anita:int,
     *   actualizados:int,
     *   omitidos:int,
     *   sin_cliente:int,
     *   sin_mapeo:int,
     *   errores:list<string>,
     *   ejemplos:list<array{codigo:string, clim_coef:string, coeficiente_id_erp:?int, coeficiente_id_anita:?int}>
     * }
     */
    /**
     * Alinea cliente.estado con clim_estado_cli (Anita → ERP). Dry-run si $persistir = false.
     *
     * @return array{en_anita:int, actualizados:int, omitidos:int, sin_cliente:int, errores:list<string>, ejemplos:list<array<string, mixed>>, por_cambio:array<string, int>}
     */
    public function actualizarEstadoDesdeAnita(bool $persistir = false): array
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $ret = [
            'en_anita' => 0,
            'actualizados' => 0,
            'omitidos' => 0,
            'sin_cliente' => 0,
            'errores' => [],
            'ejemplos' => [],
            'por_cambio' => [],
        ];

        $api = new ApiAnita();
        $payload = [
            'acc' => 'list',
            'tabla' => $this->tableAnita[0],
            'campos' => $this->keyFieldAnita.', clim_nombre, clim_estado_cli',
            'sistema' => 'ventas',
        ];
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall($payload));
        if ($parsed['error_lectura'] !== null) {
            throw new \RuntimeException($parsed['error_lectura']);
        }

        /** @var array<string, Cliente> $porCodigo */
        $porCodigo = [];
        foreach ($this->model->newQuery()->get(['id', 'codigo', 'nombre', 'estado', 'tiposuspension_id']) as $cliente) {
            foreach ($this->variantesCodigoCliente((string) $cliente->codigo) as $variante) {
                $porCodigo[$variante] = $cliente;
            }
            $norm = $this->normalizarCodigoCliente((string) $cliente->codigo);
            if ($norm !== '') {
                $porCodigo[$norm] = $cliente;
            }
        }

        $etiquetas = Cliente::$enumEstado;
        $yaProcesados = [];

        foreach ($parsed['filas'] as $row) {
            $ret['en_anita']++;
            $codigo = trim((string) ($row->{$this->keyFieldAnita} ?? ''));
            if ($codigo === '') {
                $ret['omitidos']++;

                continue;
            }

            try {
                $cliente = null;
                foreach ($this->variantesCodigoCliente($codigo) as $variante) {
                    if (isset($porCodigo[$variante])) {
                        $cliente = $porCodigo[$variante];
                        break;
                    }
                }
                if ($cliente === null) {
                    $ret['sin_cliente']++;

                    continue;
                }

                $clienteId = (int) $cliente->id;
                if (isset($yaProcesados[$clienteId])) {
                    $ret['omitidos']++;

                    continue;
                }
                $yaProcesados[$clienteId] = true;

                $estadoAnita = $this->mapEstadoClienteDesdeAnita($row->clim_estado_cli ?? null);
                $estadoErp = (string) ($cliente->estado ?? Cliente::ESTADO_ACTIVO);
                if ($estadoErp === $estadoAnita) {
                    $ret['omitidos']++;

                    continue;
                }

                $claveCambio = $estadoErp.'→'.$estadoAnita;
                $ret['por_cambio'][$claveCambio] = (int) ($ret['por_cambio'][$claveCambio] ?? 0) + 1;

                if (count($ret['ejemplos']) < 40) {
                    $ret['ejemplos'][] = [
                        'codigo' => (string) $cliente->codigo,
                        'nombre' => mb_substr(trim((string) ($cliente->nombre ?? $row->clim_nombre ?? '')), 0, 40),
                        'estado_erp' => $estadoErp,
                        'etiqueta_erp' => $etiquetas[$estadoErp] ?? $estadoErp,
                        'estado_anita' => $estadoAnita,
                        'etiqueta_anita' => $etiquetas[$estadoAnita] ?? $estadoAnita,
                        'anita_raw' => (string) ($row->clim_estado_cli ?? ''),
                    ];
                }

                if ($persistir) {
                    $cliente->estado = $estadoAnita;
                    if ($estadoAnita === Cliente::ESTADO_REGULARIZADO) {
                        $cliente->tiposuspension_id = null;
                    }
                    $cliente->save();
                }
                $ret['actualizados']++;
            } catch (\Throwable $e) {
                $ret['errores'][] = "Cliente Anita {$this->keyFieldAnita}={$codigo}: ".$e->getMessage();
            }
        }

        return $ret;
    }

    public function actualizarCoeficienteIdDesdeAnita(bool $persistir = false): array
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $ret = [
            'en_anita' => 0,
            'actualizados' => 0,
            'omitidos' => 0,
            'sin_cliente' => 0,
            'sin_mapeo' => 0,
            'errores' => [],
            'ejemplos' => [],
        ];

        $api = new ApiAnita();
        $payload = [
            'acc' => 'list',
            'tabla' => $this->tableAnita[0],
            'campos' => $this->keyFieldAnita.', clim_coef',
            'sistema' => 'ventas',
        ];
        $parsed = ApiAnita::parsearRespuestaLista($api->apiCall($payload));
        if ($parsed['error_lectura'] !== null) {
            throw new \RuntimeException($parsed['error_lectura']);
        }

        foreach ($parsed['filas'] as $row) {
            $ret['en_anita']++;
            $codigo = trim((string) ($row->{$this->keyFieldAnita} ?? ''));
            if ($codigo === '') {
                $ret['omitidos']++;

                continue;
            }

            try {
                $cliente = $this->queryClientePorCodigo($codigo)->first();
                if ($cliente === null) {
                    $ret['sin_cliente']++;

                    continue;
                }

                $climCoef = $row->clim_coef ?? null;
                $coeficienteIdAnita = $this->resolverCoeficienteIdDesdeClimCoef($climCoef);
                $rawCoef = trim((string) ($climCoef ?? ''));
                if ($rawCoef !== '' && $rawCoef !== '0' && $coeficienteIdAnita === null) {
                    $ret['sin_mapeo']++;
                    $ret['errores'][] = "Cliente {$codigo}: clim_coef={$rawCoef} no tiene coeficiente.codigo en el ERP.";

                    continue;
                }

                $actual = $cliente->coeficiente_id !== null ? (int) $cliente->coeficiente_id : null;
                if ($actual === $coeficienteIdAnita) {
                    $ret['omitidos']++;

                    continue;
                }

                if (count($ret['ejemplos']) < 25) {
                    $ret['ejemplos'][] = [
                        'codigo' => $codigo,
                        'clim_coef' => $rawCoef,
                        'coeficiente_id_erp' => $actual,
                        'coeficiente_id_anita' => $coeficienteIdAnita,
                    ];
                }

                if ($persistir) {
                    $cliente->coeficiente_id = $coeficienteIdAnita;
                    $cliente->save();
                }
                $ret['actualizados']++;
            } catch (\Throwable $e) {
                $ret['errores'][] = "Cliente Anita {$this->keyFieldAnita}={$codigo}: ".$e->getMessage();
            }
        }

        return $ret;
    }

    /**
     * @return 'importado'|'actualizado'|'omitido'
     */
    public function traerRegistroDeAnita($key, $fl_crea_registro = null)
    {
        $apiAnita = new ApiAnita();
        $clienteRecienCreado = false;
        $estado = 'omitido';
        $keyAnita = $this->codigoParaConsultaAnita((string) $key);
        $data = array( 
            'acc' => 'list', 'tabla' => $this->tableAnita[0], 
			'sistema' => 'ventas',
            'campos' => '
					clim_cliente,
					clim_nombre,
					clim_contacto,
					clim_direccion,
					clim_localidad,
					clim_cod_postal,
					clim_provincia,
					clim_telefono,
					clim_cuit,
					clim_cond_iva,
					clim_porc_excen,
					clim_letra,
					clim_cond_venta,
					clim_cta_contable,
					clim_credito,
					clim_dias_atraso,
					clim_zonavta,
					clim_subzona,
					clim_zonamult,
					clim_vendedor,
					clim_cobrador,
					clim_expreso,
					clim_tipo_empresa,
					clim_dir_cobranza,
					clim_hs_cobranza,
					clim_lugar_entrega,
					clim_retiene_iva,
					clim_lista_precio,
					clim_descuento,
					clim_nro_interno,
					clim_fecha_interes,
					clim_proveedor,
					clim_minimo_fact,
					clim_estado_cli,
					clim_dias_cobranza,
					clim_dias_atencion,
					clim_hs_atencion,
					clim_pais,
					clim_perc_ing_br,'.
					(config('app.empresa') == 'EL BIERZO' ? 'clim_nro_ing_bruto,' : 'clim_nro_ing_br,').
					'clim_dir_postal,
					clim_loc_postal,
					clim_cp_postal,
					clim_fantasia,
					clim_fecha_alta,
					clim_ley_liberado,
					clim_regimen,
					clim_leyenda_fact,
					clim_prov_postal,
					clim_lugar_de_pago,
					clim_excl_perc_iva,
					clim_fe_excl_piva,
					clim_dto_integrado,
					clim_fecha_boletin,
					clim_e_mail,
					clim_fax'.(config('app.empresa') == 'EL BIERZO'?
					',
					clim_abasto,
					clim_distribuidor,
					clim_coef,
					clim_logistica,
					clim_emite_cert,
					clim_emite_nc,
					clim_coef_extra,
					clim_referencia,
					clim_cod_localidad,
					clim_cod_provincia,
					clim_agrega_bonif,
					clim_e_mail2,
					clim_dfexcl_piva,
					clim_hfexcl_piva' : '').
					(config('app.empresa') == 'INTERFORMING' ?
					',
					clim_url,
					clim_hs_atencion2' : '')
			,
            'whereArmado' => " WHERE ".$this->keyFieldAnita." = '".$keyAnita."' " 
        );
        $dataAnita = json_decode($apiAnita->apiCall($data));

        if (! is_array($dataAnita) || count($dataAnita) === 0) {
            return 'omitido';
        }

		$data = array( 
            'acc' => 'list', 'tabla' => $this->tableAnita[1], 
			'sistema' => 'ventas',
            'campos' => '
			clil_cliente,
    		clil_leyenda
			',
            'whereArmado' => " WHERE clil_cliente = '".$keyAnita."' " 
        );
        $dataleyAnita = json_decode($apiAnita->apiCall($data));

		if (config("app.empresa") == "EL BIERZO")
		{
			$data = array( 
				'acc' => 'list', 'tabla' => $this->tableAnita[3], 
				'sistema' => 'ventas',
				'campos' => '
				movsc_cliente,
				movsc_orden,
				movsc_fecha,
				movsc_estado,
				movsc_observacion,
				movsc_fec_ult_tra,
				movsc_usuario,
				movsc_hora_ult_tra
				',
				'whereArmado' => " WHERE movsc_cliente = '".$keyAnita."' " 
			);
			$dataseguimientoAnita = json_decode($apiAnita->apiCall($data));

			$data = array( 
				'acc' => 'list', 'tabla' => $this->tableAnita[4], 
				'sistema' => 'ventas',
				'campos' => '
				stksc_cliente,
				stksc_articulo
				',
				'whereArmado' => " WHERE stksc_cliente = '".$keyAnita."' " 
			);
			$dataarticulo_suspendidoAnita = json_decode($apiAnita->apiCall($data));
		}

		$usuario_id = $this->usuarioIdParaSincronizacion();

        if (is_array($dataAnita) && count($dataAnita) > 0) {
            $data = $dataAnita[0];

			$geoAnita = ClienteAnitaGeoSupport::resolverDesdeFilaAnita($data);
			$localidad_id = $geoAnita['localidad_id'];
			$provincia_id = $geoAnita['provincia_id'];

			$provincia_iibb_id = ClienteAnitaZonamultSupport::provinciaIdDesdeCodigoZonamult(
				(int) ($data->clim_zonamult ?? 0)
			);

        	$pais = Pais::select('id', 'nombre')->where('codigo' , $data->clim_pais)->first();
			if ($pais)
				$pais_id = $pais->id;
			else
				$pais_id = 1;
	
        	$cuenta = Cuentacontable::select('id', 'codigo')->where('codigo' , $data->clim_cta_contable)->first();
			if ($cuenta)
				$cuentacontable_id = $cuenta->id;
			else
				$cuentacontable_id = NULL;
	
        	$zonavta = Zonavta::select('id')->where('codigo' , $data->clim_zonavta)->first();
			if ($zonavta)
				$zonavta_id = $zonavta->id;
			else
				$zonavta_id = NULL;
	
        	$subzonavta = Subzonavta::select('id')->where('id' , $data->clim_subzona)->first();
			if ($subzonavta)
				$subzonavta_id = $subzonavta->id;
			else
				$subzonavta_id = NULL;
	
        	$vendedor = Vendedor::select('id')->where('codigo' , $data->clim_vendedor)->first();
			if ($vendedor)
				$vendedor_id = $vendedor->id;
			else
				$vendedor_id = NULL;

			$cobrador_id = Cobrador::resolverIdPorCodigoAnita($data->clim_cobrador ?? null);
	
        	$codigoCondicionVenta = trim((string) ($data->clim_cond_venta ?? ''));
        	$condicionventa = $codigoCondicionVenta !== ''
				? Condicionventa::select('id')->where('codigo', $codigoCondicionVenta)->first()
				: null;
			if (! $condicionventa && $codigoCondicionVenta !== '' && ctype_digit($codigoCondicionVenta)) {
				$condicionventa = Condicionventa::select('id')->where('id', (int) $codigoCondicionVenta)->first();
			}
			if ($condicionventa) {
				$condicionventa_id = $condicionventa->id;
			} else {
				$condicionventa_id = NULL;
			}
	
        	$listaprecio = Listaprecio::select('id')->where('codigo' , $data->clim_lista_precio)->first();
			if ($listaprecio)
				$listaprecio_id = $listaprecio->id;
			else
				$listaprecio_id = NULL;

       		$transporte_id = $this->resolverTransporteIdDesdeClimExpreso($data->clim_expreso ?? null);

			if (config('app.empresa') == 'EL BIERZO')
			{
				$abasto = Abasto::select('id')->where('codigo' , $data->clim_abasto)->first();
				if ($abasto)
					$abasto_id = $abasto->id;
				else
					$abasto_id = NULL;
					
				$coeficiente_id = $this->resolverCoeficienteIdDesdeClimCoef($data->clim_coef ?? null);
								
				$distribuidor_id = Distribuidor::resolverIdPorCodigoAnita($data->clim_distribuidor ?? null);
			}

			$condicioniva_id = 1;
			switch($data->clim_cond_iva)
			{
			case '0':
				$condicioniva_id = 1;
				break;
			case '3':
				$condicioniva_id = 3;
				break;
			case '4':
				if ($data->clim_letra == 'E')
					$condicioniva_id = 5;
				else
					$condicioniva_id = 2;
				break;
			case '5':
				$condicioniva_id = 4;
				break;
			case '6':
				$condicioniva_id = 6;
				break;
			case '8':
				$condicioniva_id = 7;
				break;
			}
			$condicioniibb_id = 1;
			switch($data->clim_perc_ing_br)
			{
			case '1': // Anita PERC_EXENTO → ibrxp_porc_exento (No inscripto)
				$condicioniibb_id = 3;
				break;
			case '2':
			case '4':
			case '5':
			case 'C':
			case 'A':
				$condicioniibb_id = 1;
				break;
			case '3':
			case '6':
				$condicioniibb_id = 2;
				break;
			case 'N':
			case 'E':
				$condicioniibb_id = 4;
				break;
			case '7':
				if (config('app.empresa') === 'INTERFORMING') {
					$condicioniibb_id = 1;
				}
				break;
			}

			$tipoempresa_cliente_id = null;
			$codigoTipoEmp = trim((string) ($data->clim_tipo_empresa ?? ''));
			if ($codigoTipoEmp !== '' && $codigoTipoEmp !== '0') {
				$tipoemp = TipoempresaCliente::select('id')
					->where('codigo', $codigoTipoEmp)
					->orWhere('codigo', ltrim($codigoTipoEmp, '0'))
					->first();
				if ($tipoemp) {
					$tipoempresa_cliente_id = $tipoemp->id;
				}
			}

			// Lee las leyendas
			$leyenda = "";
			foreach (is_array($dataleyAnita) ? $dataleyAnita : [] as $ley) {
				$leyenda .= $ley->clil_leyenda;
			}
			$leyenda = trim($leyenda);

			if (config('app.empresa') == 'EL BIERZO')
			{
				$emiteCertificado = Cliente::normalizarEmiteCertificado($data->clim_emite_cert ?? 'N');

				if ($data->clim_emite_nc == 'S')
					$emiteNotaDeCredito = "Emite Nota de Credito";
				else	
					$emiteNotaDeCredito = "No Emite Nota de Credito";

				$agregaBonificacion = 'Agrega Bonificacion';

				if ($data->clim_regimen == '1')
					$modoFacturacion = 'C';
				else
					$modoFacturacion = 'N';
			}
			else
				$modoFacturacion = 'N';

			if (config('app.empresa') == 'EL BIERZO')
				$email = trim(rtrim((string) ($data->clim_e_mail ?? ''), ' ').rtrim((string) ($data->clim_e_mail2 ?? ''), ' '));
			else
				$email = trim(rtrim((string) ($data->clim_e_mail ?? ''), ' '));

			if (config('app.empresa') == 'INTERFORMING')
				$horarioAtencion = trim((string) ($data->clim_hs_atencion ?? '').' '.(string) ($data->clim_hs_atencion2 ?? ''));
			else
				$horarioAtencion = trim((string) ($data->clim_hs_atencion ?? ''));

			$codigoCliente = $this->normalizarCodigoCliente($data->clim_cliente);
			$documentoAnita = ClienteDocumentoAnitaSupport::desdeClimCuit($data->clim_cuit ?? null);

			if (config("app.empresa") == 'EL BIERZO')
			{
				$arr_campos = [
					"nombre" => $data->clim_nombre,
					"codigo" => $codigoCliente,
					"contacto" => $data->clim_contacto,
					"fantasia" => $data->clim_fantasia,
					"email" => $email,
					"telefono" => $data->clim_telefono.' '.$data->clim_fax,
					"urlweb" => (config('app.empresa') == 'INTERFORMING' ? $data->clim_url : ' '),
					"domicilio" => $data->clim_direccion,
					"localidad_id" => $localidad_id,
					"provincia_id" => $provincia_id,
					"provincia_iibb_id" => $provincia_iibb_id,
					"pais_id" => $pais_id,
					"codigopostal" => $data->clim_cod_postal,
					"zonavta_id" => $zonavta_id,
					"subzonavta_id" => $subzonavta_id,
					"vendedor_id" => $vendedor_id,
					"cobrador_id" => $cobrador_id,
					"transporte_id" => $transporte_id,
					"numerodocumento" => $documentoAnita['numerodocumento'],
					"condicioniva_id" => $condicioniva_id,
					"retieneiva" => $data->clim_retiene_iva,
					"nroiibb" => $data->clim_nro_ing_bruto,
					"condicioniibb_id" => $condicioniibb_id,
					"tipoempresa_cliente_id" => $tipoempresa_cliente_id,
					"condicionventa_id" => $condicionventa_id,
					"listaprecio_id" => $listaprecio_id,
					"descuento" => $data->clim_descuento,
					"cuentacontable_id" => $cuentacontable_id,
					"vaweb" => 'N',
					"estado" => $this->mapEstadoClienteDesdeAnita($data->clim_estado_cli ?? null),
					"leyenda" => $leyenda,
					"modofacturacion" => $modoFacturacion,
					"usuario_id" => $usuario_id,
					'abasto_id' => $abasto_id, 
					'coeficiente_id' => $coeficiente_id, 
					'porcentajelogistica' => $data->clim_logistica, 
					'emitecertificado' => $emiteCertificado, 
					'emitenotadecredito' => $emiteNotaDeCredito,
					'coeficienteextra' => $data->clim_coef_extra,
					'agregabonificacion' => $agregaBonificacion,
					'desdefecha_exclusionpercepcioniva' => $data->clim_dfexcl_piva,
					'hastafecha_exclusionpercepcioniva' => $data->clim_hfexcl_piva,
					'distribuidor_id' => $distribuidor_id,
					'descuentoventa_id' => null,
					'tipodocumento_id' => $documentoAnita['tipodocumento_id'],
					'lugarentrega' => $data->clim_lugar_entrega,
					'horarioatencion' => $horarioAtencion
					];
			}
			else
			{
				$arr_campos = [
					"nombre" => $data->clim_nombre,
					"codigo" => $codigoCliente,
					"contacto" => $data->clim_contacto,
					"fantasia" => $data->clim_fantasia,
					"email" => $email,
					"telefono" => $data->clim_telefono.' '.$data->clim_fax,
					"urlweb" => (config('app.empresa') == 'INTERFORMING' ? $data->clim_url : ' '),
					"domicilio" => $data->clim_direccion,
					"localidad_id" => $localidad_id,
					"provincia_id" => $provincia_id,
					"provincia_iibb_id" => $provincia_iibb_id,
					"pais_id" => $pais_id,
					"codigopostal" => $data->clim_cod_postal,
					"zonavta_id" => $zonavta_id,
					"subzonavta_id" => $subzonavta_id,
					"vendedor_id" => $vendedor_id,
					"cobrador_id" => $cobrador_id,
					"transporte_id" => $transporte_id,
					"numerodocumento" => $documentoAnita['numerodocumento'],
					"condicioniva_id" => $condicioniva_id,
					"retieneiva" => $data->clim_retiene_iva,
					"nroiibb" => $data->clim_nro_ing_br,
					"condicioniibb_id" => $condicioniibb_id,
					"tipoempresa_cliente_id" => $tipoempresa_cliente_id,
					"condicionventa_id" => $condicionventa_id,
					"listaprecio_id" => $listaprecio_id,
					"descuento" => $data->clim_descuento,
					"cuentacontable_id" => $cuentacontable_id,
					"vaweb" => 'N',
					"estado" => $this->mapEstadoClienteDesdeAnita($data->clim_estado_cli ?? null),
					"leyenda" => $leyenda,
					"modofacturacion" => $modoFacturacion,
					"usuario_id" => $usuario_id,
					'tipodocumento_id' => $documentoAnita['tipodocumento_id'],
					'horarioatencion' => $horarioAtencion
					];
			}

			$arr_campos = $this->normalizarCamposClienteSync($arr_campos);
			if (($arr_campos['estado'] ?? '') === Cliente::ESTADO_REGULARIZADO) {
				$arr_campos['tiposuspension_id'] = null;
			}
			foreach (['desdefecha_exclusionpercepcioniva', 'hastafecha_exclusionpercepcioniva'] as $campoFecha) {
				if (array_key_exists($campoFecha, $arr_campos) && $this->fechaSyncCliente($arr_campos[$campoFecha]) === '') {
					$arr_campos[$campoFecha] = null;
				}
			}
		
			$clienteExistente = $this->queryClientePorCodigo((string) $data->clim_cliente)->first();
			$estado = 'omitido';

			if ($clienteExistente !== null) {
				unset($arr_campos['usuario_id']);
				// Sin cambios de cabecera igual sigue: el seguimiento de Anita se sincroniza aparte.
				if ($this->hayCambiosCliente($clienteExistente, $arr_campos)) {
					$clienteExistente->update($arr_campos);
					$estado = 'actualizado';
				}
				$cliente = $clienteExistente->fresh();
			} elseif ($fl_crea_registro !== false) {
            	$cliente = Cliente::create($arr_campos);
				$clienteRecienCreado = true;
				$estado = 'importado';
			} else {
				return 'omitido';
			}
        } else {
			return 'omitido';
		}

		if (isset($cliente) && $cliente instanceof Cliente) {
			// Incremental: corre también sobre clientes ya existentes, no solo en el alta.
			if (isset($dataseguimientoAnita) && is_array($dataseguimientoAnita)) {
				$this->sincronizarSeguimientoDesdeAnita($cliente, $dataseguimientoAnita, $usuario_id);
			}

			if (isset($dataarticulo_suspendidoAnita) && is_array($dataarticulo_suspendidoAnita)) {
				$this->sincronizarArticuloSuspendidoDesdeAnita($cliente, $dataarticulo_suspendidoAnita, $usuario_id);
			}

			if ($clienteRecienCreado && config('app.empresa') === 'INTERFORMING') {
				$this->importarCm05DesdeAnita($apiAnita, trim((string) $data->clim_cuit), $cliente->id);
			}
		}

		return $estado ?? 'omitido';
    }

	/**
	 * Deja en el ERP una fila por cada renglón de `movscli`, sin duplicar ni pisar
	 * el seguimiento cargado a mano (esas filas no matchean ninguna de Anita y se conservan).
	 *
	 * @param  list<object>  $filasAnita
	 * @return array{creados: int, duplicados_borrados: int}
	 */
	public function sincronizarSeguimientoDesdeAnita(Cliente $cliente, array $filasAnita, $usuarioId, bool $simular = false): array
	{
		$ret = ['creados' => 0, 'actualizados' => 0, 'duplicados_borrados' => 0];

		$todas = Cliente_Seguimiento::query()
			->where('cliente_id', $cliente->id)
			->orderBy('id')
			->get();

		$porOrden = $todas->whereNotNull('anita_orden')->groupBy(fn (Cliente_Seguimiento $f) => (int) $f->anita_orden);
		$porTexto = $todas->groupBy(fn (Cliente_Seguimiento $f) => $this->claveSeguimiento($f->fecha, $f->observacion));

		foreach ($filasAnita as $filaAnita) {
			$fecha = $this->fechaSeguimientoDesdeAnita($filaAnita->movsc_fecha ?? null);
			if ($fecha === null) {
				continue;
			}

			$observacion = trim((string) ($filaAnita->movsc_observacion ?? ''));
			$orden = (int) ($filaAnita->movsc_orden ?? 0);
			$clave = $this->claveSeguimiento($fecha, $observacion);

			// 1) Por clave natural de Anita: permite ver ediciones de la nota
			$coincidencias = $orden > 0 ? $porOrden->get($orden) : null;

			// 2) Sin orden grabado todavía: cae al texto (filas de imports anteriores)
			if ($coincidencias === null || $coincidencias->isEmpty()) {
				$coincidencias = $porTexto->get($clave);
			}

			if ($coincidencias === null || $coincidencias->isEmpty()) {
				$ret['creados']++;
				if (! $simular) {
					Cliente_Seguimiento::create([
						'cliente_id' => $cliente->id,
						'anita_orden' => $orden > 0 ? $orden : null,
						'fecha' => $fecha,
						'observacion' => $observacion,
						'leyenda' => '',
						'creousuario_id' => $usuarioId,
					]);
				}

				continue;
			}

			$conservada = $coincidencias->first();
			$cambio = (string) $conservada->fecha !== $fecha
				|| trim((string) $conservada->observacion) !== $observacion
				|| ($orden > 0 && (int) $conservada->anita_orden !== $orden);

			if ($cambio) {
				$ret['actualizados']++;
				if (! $simular) {
					$conservada->update([
						'anita_orden' => $orden > 0 ? $orden : $conservada->anita_orden,
						'fecha' => $fecha,
						'observacion' => $observacion,
					]);
				}
			}

			// Conserva la primera y borra las copias que dejaron los imports repetidos
			$sobrantes = $coincidencias->slice(1);
			$ret['duplicados_borrados'] += $sobrantes->count();
			if (! $simular) {
				$sobrantes->each(fn (Cliente_Seguimiento $fila) => $fila->delete());
			}

			$restante = $coincidencias->take(1);
			$porTexto->put($clave, $restante);
			if ($orden > 0) {
				$porOrden->put($orden, $restante);
			}
		}

		return $ret;
	}

	/**
	 * Réplica anitaERP → Anita: el ERP es el maestro, `movscli` queda como copia de resguardo.
	 * Reescribe el seguimiento completo del cliente y numera `movsc_orden` desde 1.
	 */
	private function sincronizarMovscliAnita(ApiAnita $apiAnita, string $codigoCliente): void
	{
		if (config('app.empresa') !== 'EL BIERZO') {
			return;
		}

		$clienteId = $this->queryClientePorCodigo($codigoCliente)->value('id');
		if ($clienteId === null) {
			return;
		}

		$filas = Cliente_Seguimiento::query()
			->where('cliente_id', $clienteId)
			->orderBy('fecha')
			->orderBy('id')
			->get();

		// Sin seguimiento en el ERP no se borra el de Anita: es la copia de resguardo y el
		// cliente puede tener notas cargadas en Anita que el ERP todavía no importó.
		if ($filas->isEmpty()) {
			return;
		}

		$codigoPadded = str_pad(ltrim($codigoCliente, '0') ?: '0', 6, '0', STR_PAD_LEFT);

		$this->apiCallAnitaEscritura($apiAnita, [
			'acc' => 'delete',
			'tabla' => $this->tableAnita[3],
			'sistema' => 'ventas',
			'whereArmado' => " WHERE movsc_cliente = '".$codigoPadded."' ",
		], 'movscli delete');

		$usuario = substr((string) (Auth::user()->usuario ?? Auth::user()->nombre ?? 'anitaERP'), 0, 20);
		$hoy = Carbon::now();
		$orden = 0;

		foreach ($filas as $fila) {
			$orden++;
			$fecha = $this->fechaSeguimientoDesdeAnita($fila->fecha);
			if ($fecha === null) {
				continue;
			}

			$this->apiCallAnitaEscritura($apiAnita, [
				'tabla' => $this->tableAnita[3],
				'acc' => 'insert',
				'sistema' => 'ventas',
				'campos' => '
							movsc_cliente,
							movsc_orden,
							movsc_fecha,
							movsc_estado,
							movsc_fec_ult_tra,
							movsc_usuario,
							movsc_hora_ult_tra,
							movsc_observacion
									',
				'valores' => "
							'".$codigoPadded."',
							'".$orden."',
							'".str_replace('-', '', $fecha)."',
							'0',
							'".$hoy->format('Ymd')."',
							'".$this->escaparTextoAnita($usuario)."',
							'".$hoy->format('H:i')."',
							'".$this->escaparTextoAnita((string) $fila->observacion)."' ",
			], 'movscli insert');

			if ((int) $fila->anita_orden !== $orden) {
				$fila->update(['anita_orden' => $orden]);
			}
		}
	}

	/**
	 * El bridge parte el CSV por `|`; la comilla simple corta el INSERT.
	 */
	private function escaparTextoAnita(string $texto): string
	{
		return str_replace(["'", '|'], ['', ' '], trim($texto));
	}

	/**
	 * @param  list<object>  $filasAnita
	 * @return array{creados: int, duplicados_borrados: int, sin_articulo: int}
	 */
	public function sincronizarArticuloSuspendidoDesdeAnita(Cliente $cliente, array $filasAnita, $usuarioId, bool $simular = false): array
	{
		$ret = ['creados' => 0, 'duplicados_borrados' => 0, 'sin_articulo' => 0];

		$existentes = Cliente_Articulo_Suspendido::query()
			->where('cliente_id', $cliente->id)
			->orderBy('id')
			->get()
			->groupBy(fn (Cliente_Articulo_Suspendido $fila) => (int) $fila->articulo_id);

		foreach ($filasAnita as $filaAnita) {
			$sku = ltrim(trim((string) ($filaAnita->stksc_articulo ?? '')), '0');
			if ($sku === '') {
				continue;
			}

			$articulo = Articulo::select('sku', 'id')->where('sku', $sku)->first();
			if (! $articulo) {
				$ret['sin_articulo']++;

				continue;
			}

			$coincidencias = $existentes->get((int) $articulo->id);

			if ($coincidencias === null || $coincidencias->isEmpty()) {
				$ret['creados']++;
				if (! $simular) {
					Cliente_Articulo_Suspendido::create([
						'cliente_id' => $cliente->id,
						'articulo_id' => $articulo->id,
						'creousuario_id' => $usuarioId,
					]);
				}

				continue;
			}

			$sobrantes = $coincidencias->slice(1);
			$ret['duplicados_borrados'] += $sobrantes->count();
			if (! $simular) {
				$sobrantes->each(fn (Cliente_Articulo_Suspendido $fila) => $fila->delete());
			}
			$existentes->put((int) $articulo->id, $coincidencias->take(1));
		}

		return $ret;
	}

	private function claveSeguimiento($fecha, $observacion): string
	{
		return $this->fechaSeguimientoDesdeAnita($fecha).'|'.trim((string) $observacion);
	}

	/**
	 * Anita entrega `movsc_fecha` como YYYYMMDD; la columna del ERP es `date`.
	 */
	private function fechaSeguimientoDesdeAnita($valor): ?string
	{
		$valor = trim((string) ($valor instanceof \DateTimeInterface ? $valor->format('Y-m-d') : $valor));
		if ($valor === '' || $valor === '0') {
			return null;
		}

		if (preg_match('/^\d{8}$/', $valor) === 1) {
			$valor = substr($valor, 0, 4).'-'.substr($valor, 4, 2).'-'.substr($valor, 6, 2);
		}

		try {
			return Carbon::parse($valor)->format('Y-m-d');
		} catch (\Throwable) {
			return null;
		}
	}

	/**
	 * @param  array<string, mixed>  $datos
	 */
	private function hayCambiosCliente(Cliente $existente, array $datos): bool
	{
		$floats = ['descuento', 'porcentajelogistica', 'coeficienteextra'];
		$enteros = [
			'localidad_id', 'provincia_id', 'provincia_iibb_id', 'pais_id', 'zonavta_id', 'subzonavta_id',
			'vendedor_id', 'cobrador_id', 'transporte_id', 'condicioniva_id', 'condicioniibb_id',
			'tipoempresa_cliente_id', 'condicionventa_id', 'listaprecio_id', 'cuentacontable_id',
			'abasto_id', 'coeficiente_id', 'distribuidor_id', 'descuentoventa_id', 'tipodocumento_id',
		];

		$fechas = ['desdefecha_exclusionpercepcioniva', 'hastafecha_exclusionpercepcioniva'];
		$flags = ['estado', 'retieneiva', 'modofacturacion', 'vaweb'];

		foreach ($datos as $campo => $nuevo) {
			$actual = $existente->{$campo};

			if (in_array($campo, $fechas, true)) {
				if ($this->fechaSyncCliente($actual) !== $this->fechaSyncCliente($nuevo)) {
					return true;
				}

				continue;
			}

			if (in_array($campo, $flags, true)) {
				if (trim((string) ($actual ?? '')) !== trim((string) ($nuevo ?? ''))) {
					return true;
				}

				continue;
			}

			if (in_array($campo, $floats, true)) {
				if (round((float) $actual, 4) !== round((float) $nuevo, 4)) {
					return true;
				}

				continue;
			}

			if (in_array($campo, $enteros, true)) {
				if ((int) ($actual ?? 0) !== (int) ($nuevo ?? 0)) {
					return true;
				}

				continue;
			}

			if ($this->textoSyncCliente($actual) !== $this->textoSyncCliente($nuevo)) {
				return true;
			}
		}

		return false;
	}

	private function fechaSyncCliente(mixed $valor): string
	{
		$texto = $this->textoSyncCliente($valor);
		if ($texto === '' || $texto === '0' || $texto === '0000-00-00' || $texto === '00000000') {
			return '';
		}

		return $texto;
	}

	private function textoSyncCliente(mixed $valor): string
	{
		return trim((string) ($valor ?? ''));
	}

	/**
	 * Fechas IVA para Anita: solapa cliente_exclusion_percepcion; fallback columnas legacy.
	 *
	 * @return array{0: string, 1: string}
	 */
	private function fechasExclusionPivaPersistidasParaAnita(array $request): array
	{
		$cliente = null;
		if (! empty($request['id'])) {
			$cliente = $this->model->find((int) $request['id']);
		}
		if ($cliente === null) {
			$codigo = trim((string) ($request['codigo'] ?? ''));
			if ($codigo !== '') {
				$cliente = $this->queryClientePorCodigo($codigo)->first();
			}
		}

		$clienteId = $cliente !== null ? (int) $cliente->id : 0;
		[$desdeSolapa, $hastaSolapa] = ClienteExclusionPercepcionSupport::fechasIvaParaCabeceraAnita(
			$clienteId > 0 ? $clienteId : null
		);
		if ($desdeSolapa !== null || $hastaSolapa !== null) {
			return [
				$this->fechaExclusionPivaParaAnita($desdeSolapa),
				$this->fechaExclusionPivaParaAnita($hastaSolapa),
			];
		}

		return [
			$this->fechaExclusionPivaParaAnita($cliente->desdefecha_exclusionpercepcioniva ?? null),
			$this->fechaExclusionPivaParaAnita($cliente->hastafecha_exclusionpercepcioniva ?? null),
		];
	}

	private function fechaExclusionPivaParaAnita(mixed $valor): string
	{
		if ($valor instanceof \DateTimeInterface) {
			return $valor->format('Ymd');
		}

		$texto = $this->fechaSyncCliente($valor);
		if ($texto === '') {
			return '00000000';
		}

		try {
			return Carbon::parse($texto)->format('Ymd');
		} catch (\Throwable $e) {
			return '00000000';
		}
	}

	/**
	 * Código Informix para WHERE (clim_cliente suele estar con 6 dígitos: 010348).
	 */
	private function codigoParaConsultaAnita(string $codigo): string
	{
		$codigo = trim($codigo);
		if ($codigo === '') {
			return $codigo;
		}
		if (ctype_digit($codigo)) {
			$norm = ltrim($codigo, '0');

			return str_pad($norm !== '' ? $norm : '0', 6, '0', STR_PAD_LEFT);
		}

		return $codigo;
	}

	/**
	 * Anita clim_estado_cli: 0 = Activo, 1 = Suspendido, R = Regularizado (ARCA con facturación permitida).
	 */
	private function mapEstadoClienteDesdeAnita(mixed $climEstado): string
	{
		$estado = strtoupper(trim((string) ($climEstado ?? '')));
		if ($estado === '1') {
			return '1';
		}
		if ($estado === 'R') {
			return 'R';
		}

		return '0';
	}

	private function mapEstadoClienteHaciaAnita(mixed $estadoErp): string
	{
		return $this->mapEstadoClienteDesdeAnita($estadoErp);
	}

	/**
	 * @param  array<string, mixed>  $datos
	 * @return array<string, mixed>
	 */
	private function normalizarCamposClienteSync(array $datos): array
	{
		$texto = [
			'nombre', 'codigo', 'contacto', 'fantasia', 'email', 'telefono', 'urlweb', 'domicilio',
			'codigopostal', 'numerodocumento', 'nroiibb', 'leyenda',
			'emitecertificado', 'emitenotadecredito', 'agregabonificacion',
			'lugarentrega', 'horarioatencion',
			'desdefecha_exclusionpercepcioniva', 'hastafecha_exclusionpercepcioniva',
		];

		foreach ($texto as $campo) {
			if (array_key_exists($campo, $datos)) {
				if (in_array($campo, ['desdefecha_exclusionpercepcioniva', 'hastafecha_exclusionpercepcioniva'], true)) {
					$datos[$campo] = $this->fechaSyncCliente($datos[$campo]);
				} else {
					$datos[$campo] = $this->textoSyncCliente($datos[$campo]);
				}
			}
		}

		if (array_key_exists('email', $datos) && config('app.empresa') == 'EL BIERZO') {
			$datos['email'] = trim((string) $datos['email']);
		}

		if (array_key_exists('telefono', $datos)) {
			$datos['telefono'] = trim(preg_replace('/\s+/', ' ', (string) $datos['telefono']));
		}

		return $datos;
	}

	private function assertEstadoRegularizadoPermitido(array $data): void
	{
		$bajaId = (int) config('arca.padron_validacion_cliente.condicioniva_baja_impuestos_id', 7);
		$condicionivaId = (int) ($data['condicioniva_id'] ?? 0);
		if ($bajaId > 0 && $condicionivaId === $bajaId) {
			throw new \InvalidArgumentException(
				'No se puede regularizar un cliente con condición IVA Baja de impuestos.'
			);
		}
	}

	/**
	 * clim_coef (Anita) → coeficiente.id (ERP). Tolera ceros a la izquierda.
	 */
	private function resolverCoeficienteIdDesdeClimCoef(mixed $climCoef): ?int
	{
		$raw = trim((string) ($climCoef ?? ''));
		if ($raw === '' || $raw === '0') {
			return null;
		}

		$sinCeros = ltrim($raw, '0');
		$variantes = array_values(array_unique(array_filter([
			$raw,
			$sinCeros === '' ? '0' : $sinCeros,
			$sinCeros === '' ? $raw : str_pad($sinCeros, strlen($raw), '0', STR_PAD_LEFT),
		], static fn ($v) => $v !== '')));

		$id = Coeficiente::query()->whereIn('codigo', $variantes)->value('id');

		return $id !== null ? (int) $id : null;
	}

	/**
	 * @param  array<string, mixed>  $request
	 */
	private function coeficienteExtraHaciaAnita(array $request): string
	{
		if (ClienteCoeficienteExtraSupport::aplica()) {
			return (string) ClienteCoeficienteExtraSupport::valorParaGrabar(
				isset($request['coeficienteextra']) ? (float) $request['coeficienteextra'] : null
			);
		}

		$valor = $request['coeficienteextra'] ?? $request['coeficienteextra'] ?? 0;

		return (string) $valor;
	}

	/**
	 * @return list<int|string>
	 */
	private function resolverArticuloSuspendidoIdsDesdeRequest(array $request): array
	{
		if (! empty($request['articulo_suspendido_ids']) && is_array($request['articulo_suspendido_ids'])) {
			return array_values(array_filter(
				$request['articulo_suspendido_ids'],
				static fn ($id) => $id !== '' && $id !== null
			));
		}

		if (! empty($request['articulo_ids']) && is_array($request['articulo_ids'])) {
			return array_values(array_filter(
				$request['articulo_ids'],
				static fn ($id) => $id !== '' && $id !== null
			));
		}

		return [];
	}

	private function sincronizarStksuspcliAnita(ApiAnita $apiAnita, string $codigoCliente, array $articuloIds): void
	{
		if (config('app.empresa') !== 'EL BIERZO') {
			return;
		}

		$codigoPadded = str_pad(ltrim($codigoCliente, '0') ?: '0', 6, '0', STR_PAD_LEFT);

		$data = [
			'acc' => 'delete',
			'tabla' => $this->tableAnita[4],
			'sistema' => 'ventas',
			'whereArmado' => " WHERE stksc_cliente = '".$codigoPadded."' ",
		];
		$this->apiCallAnitaEscritura($apiAnita, $data, 'stksuspcli delete');

		$articuloIds = array_values(array_unique(array_map('intval', $articuloIds)));
		$articuloIds = array_values(array_filter($articuloIds, static fn (int $id) => $id > 0));
		if ($articuloIds === []) {
			return;
		}

		$skusInsertados = [];
		foreach ($articuloIds as $articuloId) {
			$articulo = Articulo::find($articuloId);
			if (! $articulo) {
				continue;
			}

			$skuPadded = str_pad((string) $articulo->sku, 13, '0', STR_PAD_LEFT);
			if (isset($skusInsertados[$skuPadded])) {
				continue;
			}
			$skusInsertados[$skuPadded] = true;

			$data = [
				'tabla' => $this->tableAnita[4],
				'acc' => 'insert',
				'sistema' => 'ventas',
				'campos' => '
							stksc_cliente,
							stksc_articulo
									',
				'valores' => "
							'".$codigoPadded."',
							'".$skuPadded."' ",
			];

			$this->apiCallAnitaEscritura($apiAnita, $data, 'stksuspcli insert');
		}
	}

	/**
	 * Escapa comillas simples para literales SQL Informix ('' dentro de '...').
	 */
	private function sqlLit($value): string
	{
		return str_replace("'", "''", (string) ($value ?? ''));
	}

	/**
	 * Líneas de leyenda para cliley. Vacío / solo whitespace → sin filas
	 * (explode("\n",'') devolvía [""] e insertaba clil_linea=0 → duplicate al regrabar).
	 *
	 * @return list<string>
	 */
	private function lineasLeyendaParaAnita(mixed $leyenda): array
	{
		$texto = str_replace(["\r\n", "\r"], "\n", (string) ($leyenda ?? ''));
		if (trim($texto) === '') {
			return [];
		}

		$lineas = explode("\n", $texto);
		while ($lineas !== [] && trim((string) end($lineas)) === '') {
			array_pop($lineas);
		}

		return array_values($lineas);
	}

	/**
	 * Reemplaza cliley del cliente en Anita (delete + insert).
	 */
	private function sincronizarClileyAnita(ApiAnita $apiAnita, string $codigoCliente, mixed $leyenda): void
	{
		if (! ClienteAnitaEsquemaSupport::escribeCliley()) {
			return;
		}

		$codigoNorm = ltrim(trim($codigoCliente), '0');
		$codigoPad = str_pad($codigoNorm !== '' ? $codigoNorm : '0', 6, '0', STR_PAD_LEFT);

		$this->apiCallAnitaEscritura($apiAnita, [
			'acc' => 'delete',
			'tabla' => $this->tableAnita[1],
			'sistema' => 'ventas',
			'whereArmado' => " WHERE clil_cliente = '".$codigoPad."' ",
		], 'cliley delete');

		foreach ($this->lineasLeyendaParaAnita($leyenda) as $i => $ley) {
			$payload = [
				'tabla' => $this->tableAnita[1],
				'acc' => 'insert',
				'sistema' => 'ventas',
				'campos' => 'clil_cliente, clil_linea, clil_leyenda',
				'valores' => " '".$codigoPad."', '".$i."', '".$this->sqlLit($ley)."' ",
			];

			try {
				$this->apiCallAnitaEscritura($apiAnita, $payload, 'cliley insert');
			} catch (\RuntimeException $e) {
				if (! str_contains(mb_strtolower($e->getMessage()), 'duplicate')) {
					throw $e;
				}

				$this->apiCallAnitaEscritura($apiAnita, [
					'acc' => 'delete',
					'tabla' => $this->tableAnita[1],
					'sistema' => 'ventas',
					'whereArmado' => " WHERE clil_cliente = '".$codigoPad."' AND clil_linea = '".$i."' ",
				], 'cliley delete retry');
				$this->apiCallAnitaEscritura($apiAnita, $payload, 'cliley insert retry');
			}
		}
	}

	/**
	 * clim_direccion en Informix: solo letras, números y espacios (legacy Anita).
	 */
	private function domicilioParaAnita(?string $domicilio): string
	{
		return preg_replace('([^A-Za-z0-9 ])', '', (string) ($domicilio ?? ''));
	}

	/**
	 * Si hay localidad, fuerza provincia_id/desc_provincia de esa localidad
	 * (evita Capital Federal + localidad de otra provincia).
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function alinearProvinciaConLocalidad(array $data): array
	{
		return LocalidadProvinciaSupport::alinearProvinciaConLocalidad($data);
	}

	/**
	 * Resuelve desc_localidad / desc_provincia desde los IDs del ERP (fuente de verdad para Anita).
	 *
	 * @param  array<string, mixed>  $request
	 * @return array<string, mixed>
	 */
	private function prepararDatosAnitaCliente(array $request, ?Cliente $cliente = null): array
	{
		$prepared = $this->alinearProvinciaConLocalidad($request);

		if (! empty($prepared['localidad_id'])) {
			$nombreLocalidad = Localidad::query()
				->whereKey((int) $prepared['localidad_id'])
				->value('nombre');
			if ($nombreLocalidad !== null && trim($nombreLocalidad) !== '') {
				$prepared['desc_localidad'] = trim($nombreLocalidad);
			}
		}

		if (! empty($prepared['provincia_id'])) {
			$nombreProvincia = Provincia::query()
				->whereKey((int) $prepared['provincia_id'])
				->value('nombre');
			if ($nombreProvincia !== null && trim($nombreProvincia) !== '') {
				$prepared['desc_provincia'] = trim($nombreProvincia);
			}
		}

		if ($cliente !== null) {
			$cliente->loadMissing(['localidades', 'provincias']);
			if (empty($prepared['desc_localidad'])) {
				$prepared['desc_localidad'] = trim((string) ($cliente->localidades?->nombre ?? ''));
			}
			if (empty($prepared['desc_provincia'])) {
				$prepared['desc_provincia'] = trim((string) ($cliente->provincias?->nombre ?? ''));
			}
		}

		$prepared['desc_localidad'] = trim((string) ($prepared['desc_localidad'] ?? ''));
		$prepared['desc_provincia'] = trim((string) ($prepared['desc_provincia'] ?? ''));

		return $prepared;
	}

	/**
	 * Arma el payload HTTP (acc insert) para climae sin ejecutar el bridge.
	 */
	public function payloadInsertClimae(array $request, string $destinoAnita = 'bierzo'): array
	{
		$request = $this->prepararDatosAnitaCliente($request);
		$esVillafranca = $destinoAnita === 'villafranca';

		$this->setCamposAnita($request, $cuentacontable, $condicioniva, $condicioniibb, $codigotransporte,
			$codigolocalidad, $codigoprovincia, $codigopais, $codigozonavta, $codigovendedor, $codigocobrador,
			$codigolistaprecio, $codigoabasto, $codigocoeficiente, $codigodistribuidor,
			$emitecertificado, $emitenotadecredito, $agregabonificacion, $regimen, $codigotipoempresa);

		$codigozonamult = ClienteAnitaZonamultSupport::codigoDesdeProvinciaIibbId(
			isset($request['provincia_iibb_id']) && (int) $request['provincia_iibb_id'] > 0
				? (int) $request['provincia_iibb_id']
				: (isset($request['provincia_id']) ? (int) $request['provincia_id'] : null)
		);

		$fecha = Carbon::now()->format('Ymd');

		if (config('app.empresa') == 'EL BIERZO') {
			[$dfexcl_piva, $hfexcl_piva] = $this->fechasExclusionPivaPersistidasParaAnita($request);
		}

		$nombre = preg_replace('([^A-Za-z0-9 ])', '', $request['nombre'] ?? '');
		$contacto = preg_replace('([^A-Za-z0-9 ])', '', $request['contacto'] ?? '');
		$domicilio = $this->domicilioParaAnita($request['domicilio'] ?? '');

		$tipodocumento = ! empty($request['tipodocumento_id'])
			? Tipodocumento::find($request['tipodocumento_id'])
			: null;

		$documento = $this->sqlLit($request['numerodocumento'] ?? '');
		if ($tipodocumento && $tipodocumento->codigoexterno != '80') {
			$documento = $this->sqlLit($tipodocumento->abreviatura.' '.($request['numerodocumento'] ?? ''));
		}

		$campo_ing_bruto = ClienteAnitaEsquemaSupport::campoNroIngBr();

		$horarioAtencion = $this->sqlLit($request['horarioatencion'] ?? '');
		$urlweb = $this->sqlLit($request['urlweb'] ?? '');
		$cuentacontableSql = $this->sqlLit($cuentacontable ?? '');

		return [
			'tabla' => $this->tableAnita[0],
			'acc' => 'insert',
			'sistema' => 'ventas',
			'campos' => '
					clim_cliente, clim_nombre, clim_contacto, clim_direccion, clim_localidad, clim_cod_postal, clim_provincia, clim_telefono,
					clim_cuit, clim_cond_iva, clim_porc_excen, clim_letra, clim_cond_venta, clim_cta_contable, clim_credito, clim_dias_atraso,
					clim_zonavta, clim_subzona, clim_zonamult, clim_vendedor, clim_cobrador, clim_expreso, clim_tipo_empresa, clim_dir_cobranza,
					clim_hs_cobranza, clim_lugar_entrega, clim_retiene_iva, clim_lista_precio, clim_descuento, clim_nro_interno, clim_fecha_interes,
					clim_proveedor, clim_minimo_fact, clim_estado_cli, clim_dias_cobranza, clim_dias_atencion, clim_hs_atencion,clim_pais,
					clim_perc_ing_br, '.$campo_ing_bruto.', clim_dir_postal, clim_loc_postal, clim_cp_postal, clim_fantasia, clim_fecha_alta,
					clim_ley_liberado, clim_regimen, clim_leyenda_fact, clim_prov_postal, clim_lugar_de_pago, clim_excl_perc_iva, clim_fe_excl_piva,
					clim_dto_integrado, clim_fecha_boletin, clim_e_mail, clim_fax'.(ClienteAnitaEsquemaSupport::escribeCamposBierzo() ?
					($esVillafranca
						? ',clim_abasto, clim_distribuidor, clim_coef, clim_logistica, clim_emite_cert, clim_emite_nc, clim_coef_extra'
						: ',clim_abasto, clim_distribuidor, clim_coef, clim_logistica, clim_emite_cert, clim_emite_nc, clim_coef_extra,clim_referencia,
					clim_cod_localidad, clim_cod_provincia, clim_agrega_bonif, clim_e_mail2, clim_dfexcl_piva, clim_hfexcl_piva') : '').
					(ClienteAnitaEsquemaSupport::escribeCamposInterforming() ? ', clim_url, clim_hs_atencion2' : ''),
			'valores' => "
				'".str_pad($request['codigo'], 6, '0', STR_PAD_LEFT)."',
				'".$this->sqlLit($nombre)."',
				'".$this->sqlLit($contacto)."',
				'".$this->sqlLit($domicilio)."',
				'".$this->sqlLit($request['desc_localidad'] ?? '')."',
				'".$this->sqlLit($request['codigopostal'] ?? '')."',
				'".$this->sqlLit($request['desc_provincia'] ?? '')."',
				'".$this->sqlLit($request['telefono'] ?? '')."',
				'".$documento."',
				'".$condicioniva."',
				'0',
				'".$this->sqlLit($request['letra'] ?? '')."',
				'".$this->codigoCondicionVentaAnita($request['condicionventa_id'] ?? 0)."',
				'".$cuentacontableSql."',
				'0',
				'0',
				'".$codigozonavta."',
				'".(($request['subzonavta_id'] ?? 0) > 0 ? $request['subzonavta_id'] : 0)."',
				'".$codigozonamult."',
				'".$codigovendedor."',
				'".$codigocobrador."',
				'".$codigotransporte."',
				'".$codigotipoempresa."',
				' ',
				' ',
				'".$this->sqlLit($request['lugarentrega'] ?? '')."',
				'".$this->sqlLit($request['retieneiva'] ?? 'N')."',
				'".$codigolistaprecio."',
				'".(($request['descuento'] ?? 0) > 0 ? $request['descuento'] : 0)."',
				'0',
				'0',
				' ',
				'0',
				'".$this->mapEstadoClienteHaciaAnita($request['estado'] ?? '0')."',
				' ',
				' ',
				' ',
				'".$codigopais."',
				'".$condicioniibb."',
				'".$this->sqlLit($request['nroiibb'] ?? '')."',
				'".$this->sqlLit($domicilio)."',
				'".$this->sqlLit($request['desc_localidad'] ?? '')."',
				'".$this->sqlLit($request['codigopostal'] ?? '')."',
				'".$this->sqlLit($request['fantasia'] ?? '')."',
				'".$fecha."',
				' ',
				'".$regimen."',
				'0',
				'".$this->sqlLit($request['desc_provincia'] ?? '')."',
				' ',
				'0',
				'0',
				' ',
				'0',
				'".substr($this->sqlLit($request['email'] ?? ''), 0, 40)."',
				'FAX'".
				(ClienteAnitaEsquemaSupport::escribeCamposBierzo() ? ",
				'".$codigoabasto."',
				'".$codigodistribuidor."',
				'".$codigocoeficiente."',
				'".($request['porcentajelogistica'] ?? 0)."',
				'".$emitecertificado."',
				'".$emitenotadecredito."',
				'".$this->coeficienteExtraHaciaAnita($request)."'".
				($esVillafranca ? ' ' : ",
				'0',
				'".$codigolocalidad."',
				'".$codigoprovincia."',
				'".$agregabonificacion."',
				'".substr($this->sqlLit($request['email'] ?? ''), 40, 40)."',
				'".$dfexcl_piva."',
				'".$hfexcl_piva."' ") : '').
				(ClienteAnitaEsquemaSupport::escribeCamposInterforming() ? ",
				'".$urlweb."',
				'".$horarioAtencion."' " : ''),
		];
	}

	/**
	 * SQL INSERT climae que enviaría el bridge (misma lógica que guardarAnita).
	 */
	public function previewInsertClimaeSqlPorCodigo(string $codigo): string
	{
		$codigoNorm = ltrim($codigo, '0');
		$cliente = $this->model->where('codigo', $codigoNorm)->first();
		if ($cliente === null) {
			throw new ModelNotFoundException('Cliente ERP no encontrado con código '.$codigo);
		}

		$payload = $this->payloadInsertClimae($this->datosRequestDesdeCliente($cliente));
		$apiAnita = new ApiAnita();

		return trim(preg_replace('/\s\s+/', ' ', $apiAnita->armarSql($payload)));
	}

	protected function anitaBridgeLogEvento(): string
	{
		return 'cliente.anita_bridge.fallo';
	}

	/**
	 * Arma el array de request que esperan guardarAnita/actualizarAnita a partir del modelo ERP.
	 */
	private function datosRequestDesdeCliente(Cliente $cliente): array
	{
		$cliente->loadMissing(['localidades', 'provincias', 'cliente_articulo_suspendidos', 'cliente_cm05s']);

		$condicioniva = $cliente->condicioniva_id
			? Condicioniva::find($cliente->condicioniva_id)
			: null;

		$defaults = [
			'codigo' => $cliente->codigo,
			'nombre' => $cliente->nombre ?? '',
			'contacto' => $cliente->contacto ?? '',
			'domicilio' => $cliente->domicilio ?? '',
			'desc_localidad' => $cliente->localidades->nombre ?? '',
			'desc_provincia' => $cliente->provincias->nombre ?? '',
			'codigopostal' => $cliente->codigopostal ?? '',
			'telefono' => $cliente->telefono ?? '',
			'letra' => $condicioniva?->letra ?? '',
			'numerodocumento' => $cliente->numerodocumento ?? '',
			'tipodocumento_id' => $cliente->tipodocumento_id,
			'condicionventa_id' => $cliente->condicionventa_id ?? 0,
			'subzonavta_id' => $cliente->subzonavta_id ?? 0,
			'vendedor_id' => $cliente->vendedor_id ?? 0,
			'cobrador_id' => $cliente->cobrador_id ?? 0,
			'lugarentrega' => $cliente->lugarentrega ?? '',
			'retieneiva' => $cliente->retieneiva ?? 'N',
			'descuento' => $cliente->descuento ?? 0,
			'estado' => $cliente->estado ?? '0',
			'nroiibb' => $cliente->nroiibb ?? '',
			'fantasia' => $cliente->fantasia ?? '',
			'email' => $cliente->email ?? '',
			'leyenda' => $cliente->leyenda ?? '',
			'horarioatencion' => $cliente->horarioatencion ?? '',
			'urlweb' => $cliente->urlweb ?? '',
			'condicioniva_id' => $cliente->condicioniva_id ?? 1,
			'condicioniibb_id' => $cliente->condicioniibb_id ?? 4,
			'tipoempresa_cliente_id' => $cliente->tipoempresa_cliente_id,
			'cuentacontable_id' => $cliente->cuentacontable_id,
			'transporte_id' => $cliente->transporte_id ?? 0,
			'localidad_id' => $cliente->localidad_id ?? 0,
			'provincia_id' => $cliente->provincia_id ?? 0,
			'provincia_iibb_id' => $cliente->provincia_iibb_id ?? 0,
			'pais_id' => $cliente->pais_id ?? 1,
			'zonavta_id' => $cliente->zonavta_id ?? 0,
			'listaprecio_id' => $cliente->listaprecio_id ?? 0,
			'porcentajelogistica' => $cliente->porcentajelogistica ?? 0,
			'coeficienteextra' => $cliente->coeficienteextra ?? 0,
			'emitecertificado' => Cliente::normalizarEmiteCertificado($cliente->emitecertificado ?? 'N'),
			'emitenotadecredito' => $cliente->emitenotadecredito ?? 'No Emite Nota de Credito',
			'agregabonificacion' => EntornoEmpresaSupport::esElBierzo()
				? Cliente::$enumAgregaBonificacion['S']
				: ($cliente->agregabonificacion ?? 'No Agrega Bonificacion'),
			'modofacturacion' => $cliente->modofacturacion ?? 'N',
			'abasto_id' => $cliente->abasto_id ?? 0,
			'coeficiente_id' => $cliente->coeficiente_id ?? 0,
			'distribuidor_id' => $cliente->distribuidor_id ?? null,
			'desdefecha_exclusionpercepcioniva' => $cliente->desdefecha_exclusionpercepcioniva,
			'hastafecha_exclusionpercepcioniva' => $cliente->hastafecha_exclusionpercepcioniva,
			'articulo_suspendido_ids' => $cliente->cliente_articulo_suspendidos
				->pluck('articulo_id')
				->filter()
				->values()
				->all(),
			'tiene_cm05' => $cliente->cliente_cm05s->isNotEmpty(),
		];

		return array_merge($cliente->toArray(), $defaults);
	}

	/**
	 * Replica en Informix un cliente ya existente en el ERP (insert si no está en climae, update si existe).
	 */
	public function replicarClienteEnAnitaPorCodigo(string $codigo): string
	{
		$codigoNorm = ltrim($codigo, '0') ?: '0';
		$cliente = $this->model->whereIn('codigo', $this->variantesCodigoCliente($codigoNorm))->first();
		if ($cliente === null) {
			throw new ModelNotFoundException('Cliente ERP no encontrado con código '.$codigo);
		}

		$apiAnita = new ApiAnita();
		$consulta = [
			'acc' => 'list',
			'tabla' => $this->tableAnita[0],
			'sistema' => 'ventas',
			'campos' => $this->keyFieldAnita,
			'whereArmado' => " WHERE ".$this->keyFieldAnita." = '".str_pad($codigoNorm, 6, '0', STR_PAD_LEFT)."' ",
		];
		$existeEnAnita = ApiAnita::decodificarListaFilas((string) $apiAnita->apiCall($consulta)) !== [];

		$datos = $this->datosRequestDesdeCliente($cliente);

		if ($existeEnAnita) {
			self::actualizarAnita($datos, $codigoNorm);
			$this->sincronizarCm05Anita($apiAnita, $datos, $codigoNorm);

			return 'actualizado';
		}

		self::guardarAnita($datos);
		$this->sincronizarCm05Anita($apiAnita, $datos, $codigoNorm);

		return 'insertado';
	}

	/**
	 * Actualiza climae en Anita después de grabar tablas asociadas (CM05, entregas, etc.).
	 */
	public function sincronizarAnitaDespuesDeGrabado(int $clienteId): void
	{
		if (! config('app.anita_sync_cliente_write', false)) {
			return;
		}

		$cliente = $this->model->findOrFail($clienteId);
		$datos = $this->datosRequestDesdeCliente($cliente);
		$codigoNorm = ltrim((string) $datos['codigo'], '0') ?: '0';

		if ($this->existeClimaeAnita($codigoNorm)) {
			self::actualizarAnita($datos, $codigoNorm);
		} else {
			self::guardarAnita($datos);
		}
	}

	private function existeClimaeAnita(string $codigoCliente): bool
	{
		$codigoNorm = ltrim($codigoCliente, '0') ?: '0';
		$apiAnita = new ApiAnita();
		$raw = $apiAnita->apiCall([
			'acc' => 'list',
			'tabla' => $this->tableAnita[0],
			'sistema' => 'ventas',
			'campos' => $this->keyFieldAnita,
			'whereArmado' => " WHERE ".$this->keyFieldAnita." = '".str_pad($codigoNorm, 6, '0', STR_PAD_LEFT)."' ",
			'limit' => 'FIRST 1',
		]);

		return ApiAnita::primeraFilaLista((string) $raw) !== null;
	}

	private function guardarAnita($request) {
        $apiAnita = new ApiAnita();
		$data = $this->payloadInsertClimae($request);
        $this->apiCallAnitaEscritura($apiAnita, $data, 'climae insert');

		$this->sincronizarClileyAnita($apiAnita, (string) ($request['codigo'] ?? ''), $request['leyenda'] ?? '');

		// stksuspcli: sincronizarAnitaDespuesDeGrabado() tras cliente_articulo_suspendido

		$this->sincronizarMovscliAnita($apiAnita, (string) ($request['codigo'] ?? ''));

		// Graba comisiones
		if ($request['vendedor_id'] > 0 && config('app.empresa') == 'Calzados Ferli')
		{
			$mventa = Mventa::all();
			foreach ($mventa as $marca)
			{
        		$data = array( 'tabla' => $this->tableAnita[2], 'acc' => 'insert',
							'sistema' => 'ventas',
            				'campos' => '
								clico_cliente,
								clico_marca,
								clico_vendedor
										',
            				'valores' => " 
								'".str_pad($request['codigo'], 6, "0", STR_PAD_LEFT)."', 
								'".$marca->id."', 
								'".$request['vendedor_id']."' "
						);

        		$this->apiCallAnitaEscritura($apiAnita, $data, 'clicomi insert');
			}
		}

		$this->sincronizarCm05Anita($apiAnita, $request, $request['codigo']);
		$this->sincronizarClimaeVillafranca($request, (string) $request['codigo']);
	}

	/**
	 * UPDATE climae Anita (Bierzo o Villafranca según $destinoAnita).
	 */
	private function payloadUpdateClimae(array $request, string $id, string $destinoAnita = 'bierzo'): array
	{
		$request = $this->prepararDatosAnitaCliente($request);
		$esVillafranca = $destinoAnita === 'villafranca';
		$fecha = Carbon::now()->format('Ymd');

		if (config('app.empresa') == 'EL BIERZO') {
			[$dfexcl_piva, $hfexcl_piva] = $this->fechasExclusionPivaPersistidasParaAnita($request);
		}

		$this->setCamposAnita($request, $cuentacontable, $condicioniva, $condicioniibb, $codigotransporte,
			$codigolocalidad, $codigoprovincia, $codigopais, $codigozonavta, $codigovendedor, $codigocobrador,
			$codigolistaprecio, $codigoabasto, $codigocoeficiente, $codigodistribuidor,
			$emitecertificado, $emitenotadecredito, $agregabonificacion, $regimen, $codigotipoempresa);

		$codigozonamult = ClienteAnitaZonamultSupport::codigoDesdeProvinciaIibbId(
			isset($request['provincia_iibb_id']) && (int) $request['provincia_iibb_id'] > 0
				? (int) $request['provincia_iibb_id']
				: (isset($request['provincia_id']) ? (int) $request['provincia_id'] : null)
		);

		$nombre = preg_replace('([^A-Za-z0-9 ])', '', $request['nombre']);
		$contacto = preg_replace('([^A-Za-z0-9 ])', '', $request['contacto']);
		$domicilio = $this->domicilioParaAnita($request['domicilio'] ?? '');

		$tipodocumento = Tipodocumento::find($request['tipodocumento_id']);
		$documento = $request['numerodocumento'];
		if ($tipodocumento && $tipodocumento->codigoexterno != '80') {
			$documento = $tipodocumento->abreviatura.' '.$request['numerodocumento'];
		}

		$campo_ing_bruto = ClienteAnitaEsquemaSupport::campoNroIngBr();
		$horarioAtencion = $request['horarioatencion'] ?? '';

		return [
			'acc' => 'update',
			'tabla' => $this->tableAnita[0],
			'sistema' => 'ventas',
			'valores' => "
                clim_cliente 	                = '".str_pad($request['codigo'], 6, '0', STR_PAD_LEFT)."',
                clim_nombre 	                = '".$nombre."',
                clim_contacto 	                = '".$contacto."',
                clim_direccion 	                = '".$this->sqlLit($domicilio)."',
                clim_localidad 	                = '".$this->sqlLit($request['desc_localidad'] ?? '')."',
                clim_cod_postal 	            = '".$this->sqlLit($request['codigopostal'] ?? '')."',
                clim_provincia 	                = '".$this->sqlLit($request['desc_provincia'] ?? '')."',
                clim_telefono 	                = '".$request['telefono']."',
                clim_cuit 	                    = '".$documento."',
                clim_cond_iva 	                = '".$condicioniva."',
                clim_letra 	                    = '".$request['letra']."',
                clim_cond_venta 	            = '".$this->codigoCondicionVentaAnita($request['condicionventa_id'] ?? 0)."',
                clim_cta_contable 	            = '".$cuentacontable."',
                clim_zonavta 	                = '".$codigozonavta."',
                clim_subzona 	                = '".($request['subzonavta_id'] > 0 ? $request['subzonavta_id'] : 0)."',
                clim_zonamult 	                = '".$codigozonamult."',
                clim_vendedor 	                = '".$codigovendedor."',
                clim_cobrador 	                = '".$codigocobrador."',
                clim_expreso 	                = '".$codigotransporte."',
                clim_tipo_empresa               = '".$codigotipoempresa."',
				clim_lugar_entrega              = '".$request['lugarentrega']."',
                clim_retiene_iva 	            = '".$request['retieneiva']."',
                clim_lista_precio 	            = '".$codigolistaprecio."',
                clim_descuento 	                = '".($request['descuento'] > 0 ? $request['descuento'] : 0)."',
                clim_estado_cli 	            = '".$this->mapEstadoClienteHaciaAnita($request['estado'] ?? '0')."',
                clim_pais 	                    = '".$codigopais."',
                clim_perc_ing_br 	            = '".$condicioniibb."',
                ".$campo_ing_bruto."            = '".$request['nroiibb']."',
                clim_dir_postal 	            = '".$this->sqlLit($domicilio)."',
                clim_loc_postal 	            = '".$this->sqlLit($request['desc_localidad'] ?? '')."',
                clim_cp_postal 	                = '".$this->sqlLit($request['codigopostal'] ?? '')."',
                clim_prov_postal 	            = '".$this->sqlLit($request['desc_provincia'] ?? '')."',
                clim_fantasia 	                = '".$request['fantasia']."',
                clim_fecha_alta 	            = '".$fecha."',
                clim_e_mail 	                = '".substr($request['email'], 0, 40)."'".
				(ClienteAnitaEsquemaSupport::escribeCamposBierzo() ? ",
				clim_abasto                     = '".$codigoabasto."',
				clim_distribuidor               = '".$codigodistribuidor."',
				clim_coef                       = '".$codigocoeficiente."',
				clim_logistica                  = '".$request['porcentajelogistica']."',
				clim_emite_cert                 = '".$emitecertificado."',
				clim_emite_nc                   = '".$emitenotadecredito."',
				clim_coef_extra                 = '".$this->coeficienteExtraHaciaAnita($request)."'".
				($esVillafranca ? ' ' : ",
				clim_referencia                 = '0',
				clim_cod_localidad              = '".$codigolocalidad."',
				clim_cod_provincia              = '".$codigoprovincia."',
				clim_agrega_bonif               = '".$agregabonificacion."',
				clim_e_mail2                    = '".substr($request['email'], 40, 40)."',
				clim_dfexcl_piva                = '".$dfexcl_piva."',
				clim_hfexcl_piva                = '".$hfexcl_piva."' ") : '').
				(ClienteAnitaEsquemaSupport::escribeCamposInterforming() ? ",
				clim_url                        = '".$request['urlweb']."',
				clim_hs_atencion2               = '".$horarioAtencion."' " : ''),
			'whereArmado' => " WHERE clim_cliente = '".str_pad($id, 6, '0', STR_PAD_LEFT)."' ",
		];
	}

	private function existeClimaeAnitaPath(string $codigoCliente, string $pathSistema): bool
	{
		$apiAnita = new ApiAnita();
		$raw = $apiAnita->apiCall([
			'acc' => 'list',
			'sistema' => 'ventas',
			'tabla' => $this->tableAnita[0],
			'campos' => $this->keyFieldAnita,
			'whereArmado' => " WHERE ".$this->keyFieldAnita." = '".str_pad($codigoCliente, 6, '0', STR_PAD_LEFT)."' ",
			'limit' => 'FIRST 1',
			'path_sistema' => $pathSistema,
		]);

		return ApiAnita::primeraFilaLista($raw) !== null;
	}

	/**
	 * EL BIERZO: replica climae en Villafranca si clim_coef > 0 (insert o upsert).
	 */
	private function sincronizarClimaeVillafranca(array $request, string $codigoCliente): void
	{
		$codigoCoeficiente = ClienteAnitaVillafrancaSupport::codigoCoeficienteDesdeId(
			isset($request['coeficiente_id']) ? (int) $request['coeficiente_id'] : null
		);
		if (! ClienteAnitaVillafrancaSupport::debeSincronizar($codigoCoeficiente)) {
			return;
		}

		$path = ClienteAnitaVillafrancaSupport::pathSistema();
		$apiAnita = new ApiAnita();
		$codigoNorm = ltrim($codigoCliente, '0') ?: '0';

		if ($this->existeClimaeAnitaPath($codigoNorm, $path)) {
			$data = $this->payloadUpdateClimae($request, $codigoNorm, 'villafranca');
			$contexto = 'climae update villafranca';
		} else {
			$data = $this->payloadInsertClimae($request, 'villafranca');
			$contexto = 'climae insert villafranca';
		}

		$data['path_sistema'] = $path;
		$this->apiCallAnitaEscritura($apiAnita, $data, $contexto);
	}

	private function actualizarAnita($request, $id) {
        $apiAnita = new ApiAnita();
		$request = $this->prepararDatosAnitaCliente($request);

		$data = $this->payloadUpdateClimae($request, $id, 'bierzo');
        $this->apiCallAnitaEscritura($apiAnita, $data, 'climae update');

		$this->sincronizarClileyAnita($apiAnita, (string) $id, $request['leyenda'] ?? '');

		$this->sincronizarStksuspcliAnita(
			$apiAnita,
			(string) $id,
			$this->resolverArticuloSuspendidoIdsDesdeRequest($request)
		);

		$this->sincronizarMovscliAnita($apiAnita, (string) $id);

		// Borra comisiones
		if ($request['vendedor_id'] > 0 && config('app.empresa') == 'Calzados Ferli')
		{
			$data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[2], 
					'sistema' => 'ventas',
					'whereArmado' => " WHERE clico_cliente = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );
			$this->apiCallAnitaEscritura($apiAnita, $data, 'clicomi delete');

			// Graba comisiones
			$mventa = Mventa::all();
			foreach ($mventa as $marca)
			{
        		$data = array( 'tabla' => $this->tableAnita[2], 'acc' => 'insert',
							'sistema' => 'ventas',
            				'campos' => '
								clico_cliente,
								clico_marca,
								clico_vendedor
										',
            				'valores' => " 
								'".str_pad($id, 6, "0", STR_PAD_LEFT)."', 
								'".$marca->id."', 
								'".$request['vendedor_id']."' "
						);

        		$this->apiCallAnitaEscritura($apiAnita, $data, 'clicomi insert');
			}
		}

		$this->sincronizarCm05Anita($apiAnita, $request, $id);
		$this->sincronizarClimaeVillafranca($request, (string) $id);
	}

	private function eliminarAnita($id) {
        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[0], 
				'sistema' => 'ventas',
				'whereArmado' => " WHERE clim_cliente = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );
        $this->apiCallAnitaEscritura($apiAnita, $data, 'climae delete');

		$this->sincronizarClileyAnita($apiAnita, (string) $id, '');

		if (config("app.empresa") == "EL BIERZO")
		{
			// Borra articulos suspendidos
			$data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[4], 
					'sistema' => 'ventas',
					'whereArmado' => " WHERE stksc_cliente = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );
			$this->apiCallAnitaEscritura($apiAnita, $data, 'stksuspcli delete');

			// Borra seguimiento de clientes
			$data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[3], 
					'sistema' => 'ventas',
					'whereArmado' => " WHERE movsc_cliente = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );
			$this->apiCallAnitaEscritura($apiAnita, $data, 'movscli delete');
		}
	}

	private function actualizarEmiteNc($emite, $id) 
	{
        $apiAnita = new ApiAnita();

		if ($emite['emitenotadecredito'] == 'Emite Nota de Credito')
			$emitenotadecredito = 'S';
		else
			$emitenotadecredito = 'N';
				
		$data = array( 'acc' => 'update', 'tabla' => $this->tableAnita[0], 
				'sistema' => 'ventas',
				'valores' => " 
				clim_emite_nc = '".$emitenotadecredito."' ",
				'whereArmado' => " WHERE clim_cliente = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );

		return $this->apiCallAnitaEscritura($apiAnita, $data, 'climae emite_nc');
	}

	/**
	 * Siguiente código de cliente para el alta.
	 * Bierzo/Interforming: numerador CLI Anita.
	 * Crown: numerador del ERP (sistema_numerador), desde el último código creado.
	 * AGG: serie ERP###.
	 * Ferli y demás: max(ERP, climae) + primer libre (no alcanza con Anita solo:
	 * si anita_sync_cliente_write está apagado el max de climae no avanza y se repetía el código).
	 */
	private function ultimoCodigo(&$codigo) {
		if (ClienteNumeradorErpSupport::habilitada()) {
			$codigo = ClienteNumeradorErpSupport::reservarSiguiente();

			return;
		}

		if (ClienteAnitaNumeracionSupport::estaHabilitada()) {
			$numero = ClienteAnitaNumeracionSupport::asignarCodigoClienteLibre();
			$codigo = ClienteAnitaNumeracionSupport::formatearCodigoErp($numero);

			return;
		}

		if (config('app.empresa') == 'AGG') {
			$apiAnita = new ApiAnita();
			$data = [
				'acc' => 'list',
				'tabla' => $this->tableAnita[0],
				'sistema' => 'ventas',
				'campos' => " max(clim_cliente) as $this->keyFieldAnita ",
				'whereArmado' => " WHERE clim_cliente[1,3] = 'ERP' ",
			];
			$dataAnita = json_decode($apiAnita->apiCall($data));
			$rawAnita = '';
			if (is_array($dataAnita) && isset($dataAnita[0]->{$this->keyFieldAnita})) {
				$rawAnita = (string) $dataAnita[0]->{$this->keyFieldAnita};
			}
			$numeroAnita = $rawAnita !== ''
				? (int) filter_var($rawAnita, FILTER_SANITIZE_NUMBER_INT)
				: 0;
			$codigo = ClienteCodigoSecuenciaSupport::proximoCodigoAdministracion($numeroAnita);

			return;
		}

		$maxAnita = ClienteAnitaColisionSupport::maxCodigoClimae();
		$maxErp = ClienteAnitaColisionSupport::maxCodigoClienteErp();
		$desde = max($maxAnita, $maxErp) + 1;
		$numero = ClienteAnitaColisionSupport::primerCodigoDisponible($desde);
		$codigo = ClienteAnitaNumeracionSupport::formatearCodigoErp($numero);
	}

	private function setCamposAnita($request, &$cuentacontable, &$condicioniva, &$condicioniibb, &$codigotransporte,
									&$codigolocalidad, &$codigoprovincia, &$codigopais, &$codigozonavta, &$codigovendedor,
									&$codigocobrador,
									&$codigolistaprecio, &$codigoabasto, &$codigocoeficiente, &$codigodistribuidor,
									&$emitecertificado, &$emitenotadecredito, &$agregabonificacion, &$regimen,
									&$codigotipoempresa)
	{
		$regimen = '0';
		$codigodistribuidor = 0;
		$codigocobrador = 0;

       	$cuenta = Cuentacontable::select('id', 'codigo')->where('id' , $request['cuentacontable_id'])->first();
		if ($cuenta)
			$cuentacontable = $cuenta->codigo;
		else
			$cuentacontable = NULL;

		$codigotransporte = $this->codigoTransporteAnitaDesdeTransporteId($request['transporte_id'] ?? null);

		$condicioniva_id = 1;
		switch($request['condicioniva_id'])
		{
		case '1':
			$condicioniva = '0';
			break;
		case '3':
			$condicioniva = '3';
			break;
		case '2':
		case '5':
			$condicioniva = '4';
			break;
		case '4':
			$condicioniva = '5';
			break;
		}
		$condicioniibb = $this->codigoPercIngBrAnita($request);

		if (config("app.empresa") == "EL BIERZO")
		{
			$emitecertificado = Cliente::normalizarEmiteCertificado($request['emitecertificado'] ?? 'S');

			if (($request['emitenotadecredito'] ?? 'No Emite Nota de Credito') === 'Emite Nota de Credito')
				$emitenotadecredito = 'S';
			else
				$emitenotadecredito = 'N';

			$agregabonificacion = 'S';

			if (($request['modofacturacion'] ?? 'N') === 'N')
				$regimen = '0';
			else
				$regimen = '1';
		}
		$localidad = Localidad::select('id', 'codigo')->where('id', $request['localidad_id'] ?? 0)->first();
		$codigolocalidad = $localidad
			? ProveedorExclusionAnitaSupport::codigoEnteroAnita($localidad->codigo)
			: 0;

		$provincia = Provincia::select('id', 'codigo')->where('id' , $request['provincia_id'])->first();
		if ($provincia)
			$codigoprovincia = $provincia->codigo;
		else
			$codigoprovincia = 0;

		$pais = Pais::select('id', 'codigo')->where('id', $request['pais_id'])->first();
		if ($pais && ($codigo = $pais->codigoAnita()) !== null) {
			$codigopais = $codigo;
		} else {
			$codigopais = 1;
		}

		$zonavta = Zonavta::select('id', 'codigo')->where('id' , $request['zonavta_id'])->first();
		if ($zonavta)
			$codigozonavta = $zonavta->codigo;
		else
			$codigozonavta = 0;

		$vendedor = Vendedor::select('id', 'codigo')->where('id' , $request['vendedor_id'])->first();
		if ($vendedor)
			$codigovendedor = $vendedor->codigo;
		else
			$codigovendedor = 0;

		$codigocobrador = Cobrador::codigoAnitaDesdeId(
			isset($request['cobrador_id']) ? (int) $request['cobrador_id'] : null
		);
	
		$listaprecio = Listaprecio::select('id', 'codigo')->where('id' , $request['listaprecio_id'])->first();
		if ($listaprecio)
			$codigolistaprecio = $listaprecio->codigo;
		else
			$codigolistaprecio = 0;

		if (config("app.empresa") == "EL BIERZO")
		{
			$abastoId = $request['abasto_id'] ?? null;
			$abasto = $abastoId
				? Abasto::select('id', 'codigo')->whereKey($abastoId)->first()
				: null;
			if ($abasto)
				$codigoabasto = $abasto->codigo;
			else
				$codigoabasto = 0;

			$coeficienteId = $request['coeficiente_id'] ?? null;
			$coeficiente = $coeficienteId
				? Coeficiente::select('id', 'codigo')->whereKey($coeficienteId)->first()
				: null;
			if ($coeficiente)
				$codigocoeficiente = $coeficiente->codigo;
			else
				$codigocoeficiente = 0;

			$codigodistribuidor = Distribuidor::codigoAnitaDesdeId(
				isset($request['distribuidor_id']) && $request['distribuidor_id'] !== ''
					? (int) $request['distribuidor_id']
					: null
			);
		}

		$tipoemp = TipoempresaCliente::select('id', 'codigo')->where('id', $request['tipoempresa_cliente_id'] ?? 0)->first();
		if ($tipoemp) {
			$codigotipoempresa = $tipoemp->codigo;
		} else {
			$codigotipoempresa = 0;
		}
	}

	/**
	 * clim_expreso en Informix (legacy): código del transporte/reparto (tabla expreso / transporte.codigo ERP).
	 */
	private function codigoTransporteAnitaDesdeTransporteId($transporteId): string
	{
		$id = (int) ($transporteId ?? 0);
		if ($id <= 0) {
			return '0';
		}

		$codigo = Transporte::query()->whereKey($id)->value('codigo');
		$codigo = trim((string) ($codigo ?? ''));

		return $codigo !== '' ? $codigo : '0';
	}

	/**
	 * Resuelve transporte_id ERP desde clim_expreso importado de Anita.
	 */
	private function resolverTransporteIdDesdeClimExpreso($codigoAnita): ?int
	{
		$codigoAnita = trim((string) ($codigoAnita ?? ''));
		if ($codigoAnita === '' || $codigoAnita === '0') {
			return null;
		}

		$variantes = array_values(array_unique([
			$codigoAnita,
			ltrim($codigoAnita, '0'),
		]));

		$id = Transporte::query()->whereIn('codigo', $variantes)->value('id');

		return $id ? (int) $id : null;
	}

	/**
	 * Código condmae (Informix / clim_cond_venta) desde condicionventa.codigo del ERP.
	 */
	private function codigoCondicionVentaAnita($condicionventaId): string
	{
		if ((int) $condicionventaId <= 0) {
			return '0';
		}

		$condicion = Condicionventa::find($condicionventaId);
		if ($condicion) {
			$codigo = trim((string) ($condicion->codigo ?? ''));
			if ($codigo !== '') {
				return $codigo;
			}
		}

		return '0';
	}

	/**
	 * clim_perc_ing_br: en INTERFORMING con jurisdicciones CM05 graba 7 (CM05); el resto mantiene convenio/local/etc.
	 */
	private function codigoPercIngBrAnita(array $request): string
	{
		if (config('app.empresa') === 'INTERFORMING' && ! empty($request['tiene_cm05'])) {
			return '7';
		}

		$condicioniibb = '2';
		switch ($request['condicioniibb_id'] ?? null) {
			case 3:
				$condicioniibb = '1';
				break;
			case 1:
				$condicioniibb = '2';
				break;
			case 2:
				$condicioniibb = '3';
				break;
			case 4:
				$condicioniibb = 'N';
				break;
		}

		return $condicioniibb;
	}

	/**
	 * CUIT en formato Anita (clim_cuit / clii_cuit), hasta 13 caracteres.
	 */
	private function cuitAnitaDesdeRequest(array $request): string
	{
		$tipodocumento = ! empty($request['tipodocumento_id'])
			? Tipodocumento::find($request['tipodocumento_id'])
			: null;

		$documento = trim((string) ($request['numerodocumento'] ?? ''));
		if ($tipodocumento && $tipodocumento->codigoexterno != '80') {
			$documento = trim($tipodocumento->abreviatura.' '.$documento);
		}

		return substr($documento, 0, 13);
	}

	private function cuitAnitaDesdeCliente(Cliente $cliente): string
	{
		return $this->cuitAnitaDesdeRequest([
			'numerodocumento' => $cliente->numerodocumento,
			'tipodocumento_id' => $cliente->tipodocumento_id,
		]);
	}

	private function fechaAnitaInformix($fecha): string
	{
		if ($fecha === null || $fecha === '') {
			return '00000000';
		}

		return Carbon::parse($fecha)->format('Ymd');
	}

	/**
	 * ERP tipopercepcion → cliibr.clii_codigo_perc (1=percibe, 2=no percibe, 3=agente).
	 */
	private function codigoPercCliibrAnita(string $tipopercepcion): string
	{
		return match ($tipopercepcion) {
			'N' => '2',
			default => '1',
		};
	}

	/**
	 * cliibr.clii_codigo_perc → ERP tipopercepcion.
	 */
	private function tipopercepcionDesdeCliibr(string $codigoPerc, $coeficiente): string
	{
		if ($codigoPerc === '2') {
			return 'N';
		}

		if ($codigoPerc === '1' && (float) $coeficiente > 0) {
			return 'C';
		}

		return 'P';
	}

	/**
	 * Replica jurisdicciones CM05 del ERP a Informix (cliibr), solo INTERFORMING.
	 */
	private function sincronizarCm05Anita(ApiAnita $apiAnita, array $request, $codigoCliente): void
	{
		if (! ClienteAnitaEsquemaSupport::escribeCliibr()) {
			return;
		}

		$tabla = (string) config('cliente_anita.cm05_tabla', 'cliibr');
		if ($tabla === '') {
			return;
		}

		$cliente = $this->model->where('codigo', ltrim((string) $codigoCliente, '0'))->first();
		if ($cliente === null) {
			return;
		}

		$cuit = $this->cuitAnitaDesdeCliente($cliente);
		if ($cuit === '') {
			return;
		}

		$cuitSql = $this->sqlLit($cuit);
		$cm05s = $cliente->cliente_cm05s()->with('provincias')->get();

		$data = [
			'acc' => 'delete',
			'tabla' => $tabla,
			'sistema' => 'ventas',
			'whereArmado' => " WHERE clii_cuit = '".$cuitSql."' ",
		];
		$this->apiCallAnitaEscritura($apiAnita, $data, 'cliibr delete');

		foreach ($cm05s as $cm05) {
			$zonamult = (int) ($cm05->provincias?->codigo ?? 0);
			if ($zonamult <= 0) {
				continue;
			}

			$codigoPerc = $this->codigoPercCliibrAnita((string) $cm05->tipopercepcion);
			$coeficiente = $cm05->coeficiente ?? 0;
			$certificado = in_array($cm05->certificadonoretencion, ['S', 'N'], true)
				? $cm05->certificadonoretencion
				: 'N';

			$data = [
				'tabla' => $tabla,
				'acc' => 'insert',
				'sistema' => 'ventas',
				'campos' => 'clii_cuit, clii_zonamult, clii_codigo_perc, clii_vigencia, clii_coeficiente, clii_cert_no_ret, clii_dfecha_no_ret, clii_hfecha_no_ret',
				'valores' => " '".$cuitSql."', '".$zonamult."', '".$codigoPerc."', '".$this->fechaAnitaInformix($cm05->fechavigencia)."', '".$coeficiente."', '".$certificado."', '".$this->fechaAnitaInformix($cm05->desdefechanoretencion)."', '".$this->fechaAnitaInformix($cm05->hastafechanoretencion)."' ",
			];
			$this->apiCallAnitaEscritura($apiAnita, $data, 'cliibr insert');
		}
	}

	/**
	 * Importa cliibr (Anita) → cliente_cm05 (ERP), solo INTERFORMING.
	 */
	private function importarCm05DesdeAnita(ApiAnita $apiAnita, string $cuitAnita, int $clienteId): void
	{
		if (config('app.empresa') !== 'INTERFORMING' || trim($cuitAnita) === '') {
			return;
		}

		$tabla = (string) config('cliente_anita.cm05_tabla', 'cliibr');
		$cuitSql = $this->sqlLit(trim($cuitAnita));

		$data = [
			'acc' => 'list',
			'sistema' => 'ventas',
			'tabla' => $tabla,
			'campos' => 'clii_cuit, clii_zonamult, clii_codigo_perc, clii_vigencia, clii_coeficiente, clii_cert_no_ret, clii_dfecha_no_ret, clii_hfecha_no_ret',
			'whereArmado' => " WHERE clii_cuit = '".$cuitSql."' ",
		];
		$filas = json_decode($apiAnita->apiCall($data));
		if (! is_array($filas) || count($filas) === 0) {
			return;
		}

		Cliente_Cm05::where('cliente_id', $clienteId)->delete();

		$usuarioId = $this->usuarioIdParaSincronizacion();

		foreach ($filas as $fila) {
			$provincia = Provincia::select('id')->where('codigo', $fila->clii_zonamult)->first();
			if (! $provincia) {
				continue;
			}

			$coeficiente = (float) ($fila->clii_coeficiente ?? 0);
			$codigoPerc = trim((string) ($fila->clii_codigo_perc ?? '1'));

			Cliente_Cm05::create([
				'cliente_id' => $clienteId,
				'provincia_id' => $provincia->id,
				'tipopercepcion' => $this->tipopercepcionDesdeCliibr($codigoPerc, $coeficiente),
				'coeficiente' => $coeficiente > 0 ? $coeficiente : null,
				'fechavigencia' => $this->fechaErpDesdeAnita($fila->clii_vigencia ?? null),
				'certificadonoretencion' => in_array(trim((string) ($fila->clii_cert_no_ret ?? 'N')), ['S', 'N'], true)
					? trim((string) $fila->clii_cert_no_ret)
					: 'N',
				'desdefechanoretencion' => $this->fechaErpDesdeAnita($fila->clii_dfecha_no_ret ?? null),
				'hastafechanoretencion' => $this->fechaErpDesdeAnita($fila->clii_hfecha_no_ret ?? null),
				'creousuario_id' => $usuarioId,
			]);
		}
	}

	private function fechaErpDesdeAnita($fechaAnita): ?string
	{
		$fecha = (int) $fechaAnita;
		if ($fecha <= 0) {
			return null;
		}

		return Carbon::createFromFormat('Ymd', (string) $fecha)->format('Y-m-d');
	}

	/**
	 * @param  array<string, mixed>|string|null  $filtros  Criterios del listado o texto legacy (modo todos).
	 */
	public function leeCliente($filtros, $flPaginando = null)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->normalizarFiltrosCliente($filtros);
        $cliente = $this->queryClienteListado($filtros);
        ClienteListadoFiltros::aplicarOrden($cliente, $filtros);

        if (isset($flPaginando)) {
            if ($flPaginando) {
                $perPage = (int) ($filtros['_per_page'] ?? 10);
                $perPage = max(1, min(50, $perPage));
                $cliente = $cliente->paginate($perPage);
            } else {
                $cliente = $cliente->get();
            }
        } else {
            $cliente = $cliente->get();
        }

        return $cliente;
    }

    /**
     * Pack C: cortes / conteos por agrupación sobre el universo filtrado.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesCliente(array $filtros): array
    {
        $filtros = $this->normalizarFiltrosCliente($filtros);
        $campos = ClienteListadoFiltros::camposOrdenables();
        $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        if ($agrupar === []) {
            return ListadoCortesSupport::calcular(
                $this->queryClienteListado($filtros),
                [],
                $campos,
                'cliente.id',
                static fn (object $row, string $key): string => ClienteListadoColumnas::valorCelda($row, $key)
            );
        }

        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ClienteListadoColumnas::RECURSO,
            ClienteListadoColumnas::catalogoActivo()
        );

        return ListadoCortesSupport::calcular(
            $this->queryClienteListado($filtros),
            $agrupar,
            $campos,
            'cliente.id',
            static fn (object $row, string $key): string => ClienteListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => ClienteListadoColumnas::sqlAgrupacion($key),
            $etiquetas
        );
    }

    /**
     * @param  mixed  $filtros
     * @return array<string, mixed>
     */
    private function normalizarFiltrosCliente($filtros): array
    {
        if (is_string($filtros)) {
            $texto = trim($filtros);

            return array_merge(ClienteListadoFiltros::filtrosVacios(), [
                'modo' => ClienteListadoFiltros::MODO_TODOS,
                'campo' => 'nombre',
                'operador' => 'contiene',
                'valor' => $texto,
                'valor_hasta' => '',
                'busqueda' => $texto,
            ]);
        }
        if (! is_array($filtros)) {
            return ClienteListadoFiltros::filtrosVacios();
        }

        return $filtros;
    }

    /**
     * Query base del listado (filtros aplicados, sin ORDER ni paginación).
     *
     * @param  array<string, mixed>  $filtros
     * @return \Illuminate\Database\Eloquent\Builder<\App\Models\Ventas\Cliente>
     */
    private function queryClienteListado(array $filtros)
    {
        $cliente = $this->model->select(
                                        'cliente.id as id',
                                        'cliente.nombre as nombre',
                                        'cliente.fantasia as fantasia',
                                        'cliente.contacto as contacto',
                                        'cliente.email as email',
                                        'cliente.telefono as telefono',
                                        'cliente.urlweb as urlweb',
                                        'cliente.numerodocumento as numerodocumento',
                                        'cliente.domicilio as domicilio',
                                        'cliente.codigo as codigo',
                                        'cliente.codigopostal as codigopostal',
                                        'cliente.nroiibb as nroiibb',
                                        'cliente.descuento as descuento',
                                        'cliente.leyenda as leyenda',
                                        'cliente.tipoalta as tipoalta',
                                        'cliente.estado as estado',
                                        'cliente.facturas_apocrifas as facturas_apocrifas',
                                        'cliente.facturas_apocrifas_consulta_at as facturas_apocrifas_consulta_at',
                                        'cliente.created_at as fecha_alta',
                                        'cliente.updated_at as fecha_modificacion',
                                        'transporte.codigo as ctransporte',
                                        'transporte.nombre as nombretransporte',
                                        'vendedor.codigo as cvendedor',
                                        'vendedor.nombre as nombrevendedor',
                                        'localidad.nombre as nombrelocalidad',
                                        'provincia.nombre as nombreprovincia',
                                        'pais.nombre as nombrepais',
                                        'condicioniva.nombre as nombrecondicioniva',
                                        'tipoempresa_cliente.nombre as nombretipoempresa',
                                        'zonavta.nombre as nombrezonavta',
                                        'subzonavta.nombre as nombresubzonavta',
                                        'cobrador.nombre as nombrecobrador',
                                        'condicionventa.nombre as nombrecondicionventa',
                                        'listaprecio.nombre as nombrelistaprecio',
                                        'descuentoventa.nombre as nombredescuentoventa',
                                        'tiposuspensioncliente.nombre as nombretiposuspension'
                                )
                                ->leftJoin('localidad', 'localidad.id', '=', 'cliente.localidad_id')
                                ->leftJoin('provincia', 'provincia.id', '=', 'cliente.provincia_id')
                                ->leftJoin('pais', 'pais.id', '=', 'cliente.pais_id')
                                ->leftJoin('transporte', 'transporte.id', '=', 'cliente.transporte_id')
                                ->leftJoin('vendedor', 'vendedor.id', '=', 'cliente.vendedor_id')
                                ->leftJoin('condicioniva', 'condicioniva.id', '=', 'cliente.condicioniva_id')
                                ->leftJoin('tipoempresa_cliente', 'tipoempresa_cliente.id', '=', 'cliente.tipoempresa_cliente_id')
                                ->leftJoin('zonavta', 'zonavta.id', '=', 'cliente.zonavta_id')
                                ->leftJoin('subzonavta', 'subzonavta.id', '=', 'cliente.subzonavta_id')
                                ->leftJoin('cobrador', 'cobrador.id', '=', 'cliente.cobrador_id')
                                ->leftJoin('condicionventa', 'condicionventa.id', '=', 'cliente.condicionventa_id')
                                ->leftJoin('listaprecio', 'listaprecio.id', '=', 'cliente.listaprecio_id')
                                ->leftJoin('descuentoventa', 'descuentoventa.id', '=', 'cliente.descuentoventa_id')
                                ->leftJoin('tiposuspensioncliente', 'tiposuspensioncliente.id', '=', 'cliente.tiposuspension_id');

        $vendedores = $this->vendedorRepository->leeVendedoresAsociados();

        if (count($vendedores) > 0) {
            $cliente = $cliente->whereIn('cliente.vendedor_id', $vendedores);
        }

        ClienteListadoFiltros::aplicar($cliente, $filtros);

        return $cliente;
    }

	public function consultaCliente($consulta, bool $omitirClienteDespacho = false, string $contexto = 'consultar', string $modalidad = 'generica')
    {
		$columns = ['cliente.id', 'cliente.nombre', 'cliente.codigo', 'cliente.domicilio', 'cliente.numerodocumento', 'provincia.nombre', 'localidad.nombre'];
        $columnsOut = ['id', 'nombre', 'codigo', 'domicilio', 'numerodocumento', 'provincia', 'localidad'];
		$colspan = count($columnsOut) + 1;
		$contexto = ClientePoliticaComercialSupport::normalizarOperacion($contexto);
		$modalidad = $this->normalizarModalidadConsultaCliente($modalidad);

		$consulta = is_string($consulta) ? trim($consulta) : '';
		$minLen = preg_match('/^\d+$/', $consulta) ? 1 : 2;

		if (mb_strlen($consulta) < $minLen) {
			$hint = 'Ingrese al menos '.$minLen
				.($minLen === 1 ? ' dígito' : ' caracteres')
				.' para buscar.';

			return json_encode([
				'data' => '<tr><td colspan="'.$colspan.'" class="text-muted">'.$hint.'</td></tr>',
			], JSON_UNESCAPED_UNICODE);
		}

		$consulta = strtoupper($consulta);

		$count = count($columns);
		$data = $this->model->select('cliente.id as id',
									'cliente.nombre as nombre',
                                    'cliente.codigo as codigo',
									'cliente.domicilio as domicilio',
									'cliente.numerodocumento as numerodocumento',
									'cliente.estado as estado',
									'cliente.tiposuspension_id as tiposuspension_id',
									'cliente.leyenda as leyenda',
									'provincia.nombre as provincia',
									'localidad.nombre as localidad')
							->leftjoin('provincia', 'provincia.id', '=', 'cliente.provincia_id')
							->leftjoin('localidad', 'localidad.id', '=', 'cliente.localidad_id')
							->whereNull('cliente.deleted_at')
							->where('cliente.nombre', '!=', ' ');

		// La consulta muestra también a los suspendidos. Elegir se corta según la
		// política de esta pantalla (pedido, factura, boleta). Consultar y cobranza eligen a todos.

		if ($omitirClienteDespacho && ClienteDespachoSupport::circuitoHabilitado()) {
			$despachoId = ClienteDespachoSupport::id();
			if ($despachoId > 0) {
				$data = $data->where('cliente.id', '!=', $despachoId);
			}
		}

		// Filtra vendedores
		$vendedores = $this->vendedorRepository->leeVendedoresAsociados();

		if (count($vendedores) > 0)
			$data = $data->where('vendedor_id', $vendedores);

		if ($modalidad === 'nombre_empieza') {
			$data = $data->where('cliente.nombre', 'LIKE', $consulta.'%');
		} else {
			$data = $data->where(function ($query) use ($count, $consulta, $columns) {
                        			for ($i = 0; $i < $count; $i++) {
                            			$query->orWhere($columns[$i], 'LIKE', '%'.$consulta.'%');
                            		}

									$soloDigitos = preg_replace('/\D+/', '', $consulta);
									if ($soloDigitos !== '') {
										$query->orWhereRaw(
											"REPLACE(REPLACE(REPLACE(cliente.numerodocumento, '-', ''), '.', ''), ' ', '') LIKE ?",
											['%'.$soloDigitos.'%']
										);
									}
                            });
		}

		$data = $data->orderBy('cliente.nombre', 'asc')
							->limit(250)
                            ->get();

        $output = [];
		$output['data'] = '';
        $flSinDatos = true;
        $count = count($columns);
        $puedeAbrirAbm = function_exists('can') && (
            can('editar-clientes', false)
            || can('listar-clientes', false)
            || can('actualizar-clientes', false)
        );
		if (count($data) > 0)
		{
			foreach ($data as $row)
			{
                $flSinDatos = false;
                $politica = ClientePoliticaComercialSupport::payload($row);
                $puedeElegir = in_array($contexto, [
                    ClientePoliticaComercialSupport::OP_CONSULTAR,
                    ClientePoliticaComercialSupport::OP_COBRANZA,
                ], true) || (bool) ($politica['permite'][$contexto] ?? false);
                $mensajeNoElegir = trim((string) ($politica['mensajes'][$contexto] ?? ''));
                $output['data'] .= '<tr data-politica="'.e($politica['politica']).'" data-permite="'.($puedeElegir ? '1' : '0').'">';
                for ($i = 0; $i < $count; $i++) {
                    $valor = e((string) ($row->{$columnsOut[$i]} ?? ''));
                    if ($columnsOut[$i] === 'nombre' && $politica['politica'] !== ClientePoliticaComercialSupport::NORMAL) {
                        $claseBadge = $politica['politica'] === ClientePoliticaComercialSupport::MOROSO
                            ? 'warning'
                            : ($politica['politica'] === ClientePoliticaComercialSupport::PROFORMA ? 'success' : 'danger');
                        $valor .= ' <span class="badge badge-'.$claseBadge.'">'.e($politica['etiqueta']).'</span>';
                    }
                    $output['data'] .= '<td class="'.$columnsOut[$i].'">'.$valor.'</td>';
                }
                $output['data'] .= '<td class="text-nowrap">';
                if ($puedeElegir) {
                    $output['data'] .= '<a class="btn btn-warning btn-sm eligeconsultacliente" href="javascript:void(0)">Elegir</a>';
                } else {
                    $title = $mensajeNoElegir !== ''
                        ? $mensajeNoElegir
                        : 'Este cliente no se puede elegir en esta operación.';
                    $output['data'] .= '<button type="button" class="btn btn-secondary btn-sm" disabled title="'.e($title).'">Elegir</button>';
                }
                if ($puedeAbrirAbm) {
                    $url = route('editar_cliente', [
                        'id' => (int) $row->id,
                        'origen' => 'modal_consulta',
                        'vista' => 'consulta',
                    ]);
                    $output['data'] .= ' <a class="btn btn-info btn-sm" href="'.e($url).'" target="_blank" rel="noopener">Consultar</a>';
                }
                $output['data'] .= '</td>';
                $output['data'] .= '</tr>';
			}
		}

        if ($flSinDatos)
		{
			$output['data'] .= '<tr><td colspan="'.$colspan.'">Sin resultados</td></tr>';
		}

		return json_encode($output, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Usuario para altas desde sync Anita (consola sin sesión o HTTP sin auth).
     */
    private function usuarioIdParaSincronizacion(): int
    {
        $id = Auth::id();
        if ($id) {
            return (int) $id;
        }

        return (int) (Usuario::query()->orderBy('id')->value('id') ?? 1);
    }

	/**
	 * Modal de consulta: genérica (LIKE %x% en varios campos) o nombre empieza con.
	 */
	private function normalizarModalidadConsultaCliente(string $modalidad): string
	{
		$modalidad = strtolower(trim($modalidad));

		return $modalidad === 'nombre_empieza' ? 'nombre_empieza' : 'generica';
	}

}
