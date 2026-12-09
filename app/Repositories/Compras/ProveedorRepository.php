<?php

namespace App\Repositories\Compras;

use App\Models\Compras\Proveedor;
use App\Models\Compras\Proveedor_Exclusion;
use App\Models\Compras\Proveedor_Formapago;
use App\Models\Compras\Proveedor_Servicio;
use App\Models\Configuracion\Sala;
use App\Models\Configuracion\Condicioniva;
use App\Models\Configuracion\Empresa;
use App\Models\Configuracion\Impuesto;
use App\Models\Configuracion\Pais;
use App\Repositories\Compras\Proveedor_ExclusionRepositoryInterface;
use App\Repositories\Compras\Proveedor_ArchivoRepositoryInterface;
use App\Repositories\Compras\Proveedor_FormapagoRepositoryInterface;
use App\Repositories\Ventas\FormapagoRepositoryInterface;
use App\Repositories\Caja\ConceptogastoRepositoryInterface;
use App\Repositories\Caja\TipocuentacajaRepositoryInterface;
use App\Repositories\Caja\BancoRepositoryInterface;
use App\Repositories\Caja\MediopagoRepositoryInterface;
use App\Repositories\Configuracion\CondicionIIBBRepositoryInterface;
use App\Repositories\Configuracion\MonedaRepositoryInterface;
use App\Repositories\Configuracion\LocalidadRepositoryInterface;
use App\Repositories\Contable\CuentacontableRepositoryInterface;
use App\Repositories\Contable\CentrocostoRepositoryInterface;
use App\Support\Compras\ProveedorAnitaEsquemaSupport;
use App\Support\Compras\ProveedorAnitaGeoSupport;
use App\Support\Compras\ProveedorPropagoAnitaSupport;
use App\Support\Compras\ProveedorSalaAnitaSupport;
use App\Support\Compras\ProveedorExclusionAnitaSupport;
use App\Support\Compras\ProveedorRetencionIibbAnitaSupport;
use App\Support\Configuracion\CondicionivaLetraComprasSupport;
use App\Support\Configuracion\LocalidadProvinciaSupport;
use App\Support\Compras\ProveedorListadoCuentasSupport;
use App\Support\Compras\ProveedorListadoFiltros;
use App\Support\Compras\ProveedorListadoColumnas;
use App\Support\Listado\ListadoAgrupacionSupport;
use App\Support\Listado\ListadoColumnaEtiquetaSupport;
use App\Support\Listado\ListadoCortesSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use App\Models\Seguridad\Usuario;
use App\Traits\AnitaBridgeEscritura;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Schema;
use App\ApiAnita;
use Carbon\Carbon;
use Auth;

class ProveedorRepository implements ProveedorRepositoryInterface
{
    use AnitaBridgeEscritura;

    protected $model;
    protected $tableAnita = ['promae', 'proley', 'proexcl', 'propago', 'servicios'];
    protected $keyField = 'codigo';
    protected $keyFieldAnita = 'prom_proveedor';
    /** @var string|null Path Anita override (ej. /usr2/surmar); null = ANITA_BDD_PATH default */
    private ?string $anitaPathSistema = null;

	private $tipoempresaRepository;
    private $retenciongananciaRepository;
    private $retencionsussRepository;
    private $retencionivaRepository;
    private $condicionpagoRepository;
    private $condicioncompraRepository;
    private $condicionentregaRepository;
    private $condicionIIBBRepository;
	private $centrocostoRepository;
	private $conceptogastoRepository;
	private $proveedor_formapagoRepository;
	private $proveedor_exclusionRepository;
	private $formapagoRepository;
	private $tipocuentacajaRepository;
	private $bancoRepository;
	private $mediopagoRepository;
	private $cuentacontableRepository;
	private $monedaRepository;
	private $localidadRepository;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Proveedor $proveedor,
								TipoempresaRepositoryInterface $tipoempresarepository,
								RetenciongananciaRepositoryInterface $retenciongananciarepository,
								RetencionivaRepositoryInterface $retencionivarepository,
								RetencionsussRepositoryInterface $retencionsussrepository,
								CondicionpagoRepositoryInterface $condicionpagorepository,
								CondicioncompraRepositoryInterface $condicioncomprarepository,
								CondicionentregaRepositoryInterface $condicionentregarepository,
								CondicionIIBBRepositoryInterface $condicionIIBBrepository,
								CentrocostoRepositoryInterface $centrocostorepository,
								ConceptogastoRepositoryInterface $conceptogastorepository,
								Proveedor_FormaPagoRepositoryInterface $proveedor_formapagorepository,
								Proveedor_ExclusionRepositoryInterface $proveedor_exclusionrepository,
								FormapagoRepositoryInterface $formapagorepository,
								TipocuentacajaRepositoryInterface $tipocuentacajarepository,
								BancoRepositoryInterface $bancorepository,
								MediopagoRepositoryInterface $mediopagorepository,
								CuentacontableRepositoryInterface $cuentacontablerepository,
								MonedaRepositoryInterface $monedarepository,
								LocalidadRepositoryInterface $localidadrepository
								)
    {
        $this->model = $proveedor;
		$this->tipoempresaRepository = $tipoempresarepository;
        $this->retenciongananciaRepository = $retenciongananciarepository;
        $this->retencionivaRepository = $retencionivarepository;
        $this->retencionsussRepository = $retencionsussrepository;
        $this->condicionpagoRepository = $condicionpagorepository;
        $this->condicioncompraRepository = $condicioncomprarepository;
        $this->condicionentregaRepository = $condicionentregarepository;
        $this->condicionIIBBRepository = $condicionIIBBrepository;
		$this->centrocostoRepository = $centrocostorepository;
		$this->conceptogastoRepository = $conceptogastorepository;
		$this->proveedor_formapagoRepository = $proveedor_formapagorepository;
		$this->proveedor_exclusionRepository= $proveedor_exclusionrepository;
		$this->formapagoRepository = $formapagorepository;
		$this->bancoRepository = $bancorepository;
		$this->mediopagoRepository = $mediopagorepository;
		$this->tipocuentacajaRepository = $tipocuentacajarepository;
		$this->cuentacontableRepository = $cuentacontablerepository;
		$this->monedaRepository = $monedarepository;
		$this->localidadRepository = $localidadrepository;
    }

    public function create(array $data)
    {
		$data = \App\Support\Compras\ProveedorImpuestosRetencionRules::normalizar($data);
		$data = $this->normalizarEmpresaId($data);

		$data['codigo'] = $this->resolverCodigoAlta($data);

		if (substr(config("proveedor.tipoalta"),0,1) == 'P')
			$data['estado'] = 'Alta Pendiente';
		else
			$data['estado'] = 'Activo';

		if ($data['retieneiva'] == null)
			$data['retieneiva'] = 'N';

		if ($data['retieneganancia'] == null)
			$data['retieneganancia'] = 'N';

		if ($data['retienesuss'] == null)
			$data['retienesuss'] = 'N';

		$data = LocalidadProvinciaSupport::aplicar($data);
		$data = $this->aplicarCuentaMeDesdeOrigenSiCorresponde($data);
		$data = $this->normalizarAceptaCheques($data);
		$data = $this->normalizarRetencionFacturaALeyenda($data);

        $proveedor = $this->model->create($data);

		self::guardarAnita($data);

		return $proveedor;
    }

    public function update(array $data, $id)
    {
		$data = \App\Support\Compras\ProveedorImpuestosRetencionRules::normalizar($data);
		$data = $this->normalizarEmpresaId($data);
		$data = LocalidadProvinciaSupport::aplicar($data);
		$data = $this->aplicarCuentaMeDesdeOrigenSiCorresponde($data);
		$data = $this->normalizarAceptaCheques($data);
		$data = $this->normalizarRetencionFacturaALeyenda($data);

        $proveedorActual = $this->model->findOrFail($id);
		if (! isset($data['estado']) || $data['estado'] === '' || $data['estado'] === null) {
			$data['estado'] = $proveedorActual->estado ?: 'Activo';
		}
		if (\App\Models\Compras\Proveedor::esRegularizado((string) ($data['estado'] ?? ''))) {
			$this->assertEstadoRegularizadoPermitido($data);
			$data['estado'] = \App\Models\Compras\Proveedor::ESTADO_REGULARIZADO;
			$data['tiposuspension_id'] = null;
		}
        $proveedor = $proveedorActual->update($data);
		//
		// Actualiza anita (si falta promae, inserta — evita UPDATE 0 filas silencioso)
		self::actualizarAnita($data, $data['codigo']);

		return $proveedor;
    }

	/**
	 * Reenvía el proveedor ERP → Anita (promae + dependientes).
	 * Útil cuando el alta ERP quedó sin fila en Informix.
	 *
	 * @return 'insertado'|'actualizado'
	 */
	public function sincronizarAnitaDesdeErp(int $proveedorId): string
	{
		$proveedor = $this->findOrFail($proveedorId);
		$datos = $this->datosRequestDesdeProveedor($proveedor);
		$codigoAnita = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) $datos['codigo']);
		$apiAnita = new ApiAnita();

		if ($this->consultarPromaeAnitaConReintento($apiAnita, $codigoAnita) === null) {
			$this->guardarAnita($datos, true);

			return 'insertado';
		}

		$this->actualizarAnita($datos, $datos['codigo']);

		return 'actualizado';
	}

    public function delete($id)
    {
    	$proveedor = Proveedor::find($id);

		// Elimina anita
		if ($proveedor)
			self::eliminarAnita($proveedor->codigo);

        $proveedor = $this->model->destroy($id);

		return $proveedor;
    }

    public function find($id)
    {
        // proveedor_cm05 solo existe en Crown (migración gated); en Ferli/AGG no hay tabla.
        return $this->model->with("proveedor_exclusiones")
									->with("proveedor_archivos")
									->with("proveedor_documentos_fiscales")
									->with("proveedor_formapagos")
									->with("proveedor_integrantes")
									->with("proveedor_servicios")
									->with("proveedor_salas.salas")
									->when(Schema::hasTable('proveedor_cm05'), fn ($q) => $q->with('proveedor_cm05s.provincias'))
									->with("tipossuspensionproveedores")
									->with("tipoempresas")
									->with("condicionIIBBs")
									->with("condicionivas")
									->with("condicionpagos")
									->with("cuentascontables")
									->with("cuentascontablesme")
									->with("cuentascontablescompra")
									->with("retencionganancias")
									->with("retencionivas")
									->with("retencionsusss")
									->with("conceptogastos")
									->with("centrocostocompras")
									->find($id);
    }

    public function findPorDocumento($numerodocumento)
    {
        return $this->model->with("proveedor_exclusiones")
									->with("proveedor_archivos")
									->with("proveedor_documentos_fiscales")
									->with("proveedor_formapagos")
									->with("proveedor_integrantes")
									->with("proveedor_servicios")
									->with("tipossuspensionproveedores")
									->with("tipoempresas")
									->with("condicionIIBBs")
									->with("condicionivas")
									->with("condicionpagos")
									->with("cuentascontables")
									->with("cuentascontablesme")
									->with("cuentascontablescompra")
									->with("retencionganancias")
									->with("retencionivas")
									->with("retencionsusss")
									->with("conceptogastos")
									->with("centrocostocompras")
									->where('nroinscripcion', $numerodocumento)->get();
    }

    public function findPorCodigo($codigo, ?int $empresaId = null)
    {
        $query = $this->model->with("proveedor_exclusiones")
									->with("proveedor_archivos")
									->with("proveedor_documentos_fiscales")
									->with("proveedor_formapagos")
									->with("proveedor_integrantes")
									->with("proveedor_servicios")
									->with("tipossuspensionproveedores")
									->with("tipoempresas")
									->with("condicionIIBBs")
									->with("condicionivas")
									->with("condicionpagos")
									->with("cuentascontables")
									->with("cuentascontablesme")
									->with("cuentascontablescompra")
									->with("retencionganancias")
									->with("retencionivas")
									->with("retencionsusss")
									->with("conceptogastos")
									->with("centrocostocompras")
									->where('codigo',$codigo);

        if (config('proveedor.filtro_empresa') && $empresaId !== null && $empresaId > 0) {
            $query->paraEmpresa($empresaId);
        }

        return $query->first();
    }

    public function findOrFail($id)
    {
        if (null == $proveedor = $this->model->with("proveedor_exclusiones")
											->with("proveedor_archivos")
											->with("proveedor_documentos_fiscales")
											->with("proveedor_formapagos")
									->with("proveedor_integrantes")
											->with("proveedor_servicios")
											->with("proveedor_salas.salas")
											->when(Schema::hasTable('proveedor_cm05'), fn ($q) => $q->with('proveedor_cm05s.provincias'))
											->with("tipossuspensionproveedores")
											->with("tipoempresas")
											->with("condicionIIBBs")
											->with("condicionivas")
											->with("condicionpagos")
											->with("cuentascontables")
											->with("cuentascontablesme")
											->with("cuentascontablescompra")
											->with("retencionganancias")
											->with("retencionivas")
											->with("retencionsusss")
											->with("conceptogastos")
											->with("centrocostocompras")
											->findOrFail($id))
			{
            throw new ModelNotFoundException("Registro no encontrado");
        }
        return $proveedor;
    }

    private function withAnitaPath(array $data): array
    {
        $path = trim((string) ($this->anitaPathSistema ?? ''));
        if ($path !== '') {
            $data['path_sistema'] = rtrim($path, '/');
        }

        return $data;
    }

    private function usarAnitaPath(?string $pathSistema): void
    {
        $path = trim((string) ($pathSistema ?? ''));
        $this->anitaPathSistema = $path !== '' ? rtrim($path, '/') : null;
    }

    public function existeProveedorPorCodigo(string $codigo, ?int $empresaId = null): bool
    {
        $codigo = ProveedorExclusionAnitaSupport::codigoErpDesdeAnita($codigo);

        $query = $this->model->where('codigo', $codigo);
        if (config('proveedor.filtro_empresa') && $empresaId !== null && $empresaId > 0) {
            $query->where('empresa_id', $empresaId);
        }

        return $query->exists();
    }

    public function previewSincronizacionDesdeAnita(
        string $codigoAnita,
        ?string $pathSistema = null,
        ?int $empresaId = null,
    ): ?array {
        $prevPath = $this->anitaPathSistema;
        $this->usarAnitaPath($pathSistema);

        try {
            $key = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge($codigoAnita);
            $codigoErp = ProveedorExclusionAnitaSupport::codigoErpDesdeAnita($key);
            $apiAnita = new ApiAnita();

            $promae = $this->consultarPromaeAnita($apiAnita, $key);
            if ($promae === null) {
                return null;
            }

            $filasProexcl = $this->consultarProexclAnita($apiAnita, $key);
            $lineasExclusion = ProveedorExclusionAnitaSupport::lineasErpDesdeAnita($filasProexcl, $promae);
            $filasPropago = $this->consultarPropagoAnita($apiAnita, $key);
            $existe = $this->existeProveedorPorCodigo($codigoErp, $empresaId);

            return [
                'codigo' => $codigoErp,
                'codigo_anita' => $key,
                'nombre_anita' => trim((string) ($promae->prom_nombre ?? '')),
                'accion' => $existe ? 'actualizar' : 'insertar',
                'exclusiones_anita' => count($lineasExclusion),
                'formapagos_anita' => count($filasPropago),
                'proexcl_filas' => count($filasProexcl),
                'proexcl_tipo_invalido' => count($filasProexcl) - count(array_filter($filasProexcl, function ($fila) use ($promae) {
                    $tipo = ProveedorExclusionAnitaSupport::tipoRetencionAnitaErpCodigo((string) ($fila->proex_tipo_ret ?? ''));

                    return $tipo !== null
                        || ProveedorExclusionAnitaSupport::inferirTipoRetencionDesdePromaePorFechas($fila, $promae) !== null
                        || ProveedorExclusionAnitaSupport::inferirTipoRetencionDesdeComentario((string) ($fila->proex_comentario ?? '')) !== null;
                })),
            ];
        } finally {
            $this->anitaPathSistema = $prevPath;
        }
    }

    /**
     * @return array{
     *     insertados: int,
     *     actualizados: int,
     *     omitidos: int,
     *     errores: int,
     *     solo_en_erp: list<string>,
     *     dry_run: bool
     * }
     */
    public function resincronizarDesdeAnita(
        bool $dryRun = false,
        ?int $empresaId = null,
        ?string $pathSistema = null,
    ): array {
        ini_set('max_execution_time', '0');
        ini_set('memory_limit', '512M');

        $prevPath = $this->anitaPathSistema;
        $this->usarAnitaPath($pathSistema);

        $stats = [
            'insertados' => 0,
            'actualizados' => 0,
            'omitidos' => 0,
            'errores' => 0,
            'solo_en_erp' => [],
            'dry_run' => $dryRun,
        ];

        try {
            $apiAnita = new ApiAnita();
            $data = $this->withAnitaPath([
                'acc' => 'list',
                'sistema' => 'compras',
                'campos' => "{$this->keyFieldAnita} as {$this->keyField}, {$this->keyFieldAnita}",
                'tabla' => $this->tableAnita[0],
            ]);
            $dataAnita = json_decode($apiAnita->apiCall($data));
            if (! is_array($dataAnita)) {
                return $stats;
            }

            $codigosAnita = [];
            foreach ($dataAnita as $value) {
                $codigoAnita = (string) ($value->{$this->keyFieldAnita} ?? '');
                if ($codigoAnita === '') {
                    continue;
                }
                $codigosAnita[] = ProveedorExclusionAnitaSupport::codigoErpDesdeAnita($codigoAnita);

                if ($dryRun) {
                    $preview = $this->previewSincronizacionDesdeAnita($codigoAnita, $pathSistema, $empresaId);
                    if ($preview === null) {
                        $stats['omitidos']++;

                        continue;
                    }
                    if ($preview['accion'] === 'insertar') {
                        $stats['insertados']++;
                    } else {
                        $stats['actualizados']++;
                    }

                    continue;
                }

                try {
                    $resultado = $this->traerRegistroDeAnita($codigoAnita, null, $empresaId, $pathSistema);
                    if ($resultado === 'insertado') {
                        $stats['insertados']++;
                    } elseif ($resultado === 'actualizado') {
                        $stats['actualizados']++;
                    } else {
                        $stats['omitidos']++;
                    }
                } catch (\Throwable) {
                    $stats['errores']++;
                }
            }

            $codigosAnitaFlip = array_flip($codigosAnita);
            $soloErpQuery = $this->model->newQuery()->whereNull('deleted_at');
            if (config('proveedor.filtro_empresa') && $empresaId !== null && $empresaId > 0) {
                $soloErpQuery->where('empresa_id', $empresaId);
            }
            $soloErpQuery
                ->orderBy('codigo')
                ->pluck('codigo')
                ->each(function ($codigoErp) use (&$stats, $codigosAnitaFlip) {
                    $codigo = ProveedorExclusionAnitaSupport::codigoErpDesdeAnita((string) $codigoErp);
                    if (! isset($codigosAnitaFlip[$codigo])) {
                        $stats['solo_en_erp'][] = $codigo;
                    }
                });

            return $stats;
        } finally {
            $this->anitaPathSistema = $prevPath;
        }
    }

    public function sincronizarConAnita(?int $empresaId = null, ?string $pathSistema = null)
    {
        $this->resincronizarDesdeAnita(false, $empresaId, $pathSistema);
    }

    /**
     * @return 'insertado'|'actualizado'|null
     */
    /**
     * Campos promae legibles en Anita (AGG / Surmar / Interforming).
     */
    private function camposPromaeLecturaAnita(): string
    {
        return ProveedorAnitaEsquemaSupport::camposPromaeLectura();
    }

    private function normalizarFilaPromaeAnita(object $data): object
    {
        $defaults = [
            'prom_cod_ret_suss' => 0,
            'prom_cta_cont_me' => 0,
            'prom_cta_default' => 0,
            'prom_cc_default' => 0,
            'prom_concepto' => 0,
            'prom_descuento' => 0,
            'prom_fecha_exclib' => 0,
            'prom_excl_retib' => 0,
            'prom_fe_ini_excl' => 0,
            'prom_fe_ini_exclrg' => 0,
            'prom_fe_ini_exclib' => 0,
            'prom_ag_perc_ib' => 'N',
            'prom_ag_perc_iva' => 'N',
        ];
        foreach ($defaults as $campo => $valor) {
            if (! isset($data->{$campo})) {
                $data->{$campo} = $valor;
            }
        }

        return $data;
    }

    public function traerRegistroDeAnita(
        string $codigoAnita,
        ?bool $fl_crea_registro = null,
        ?int $empresaId = null,
        ?string $pathSistema = null,
    ): ?string {
        $prevPath = $this->anitaPathSistema;
        $this->usarAnitaPath($pathSistema);

        try {
        $key = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge($codigoAnita);
        $apiAnita = new ApiAnita();
        $data = $this->withAnitaPath([ 
            'acc' => 'list', 'tabla' => $this->tableAnita[0], 
			'sistema' => 'compras',
            'campos' => $this->camposPromaeLecturaAnita(),
            'whereArmado' => " WHERE ".$this->keyFieldAnita." = '".$key."' " 
        ]);
        $dataAnita = json_decode($apiAnita->apiCall($data));

		$data = $this->withAnitaPath([ 
            'acc' => 'list', 'tabla' => $this->tableAnita[1], 
			'sistema' => 'compras',
            'campos' => '
			prol_proveedor,
    		prol_leyenda
			',
            'whereArmado' => " WHERE prol_proveedor = '".$key."' " 
        ]);
        $dataleyAnita = json_decode($apiAnita->apiCall($data));

		// Surmar/Interforming: promadic no alineado o vacío; solo leer en esquema AGG.
		$dataAdicionalAnita = [];
		if (ProveedorAnitaEsquemaSupport::leeTablasHijasAgg()) {
			$data = $this->withAnitaPath([
				'acc' => 'list', 'tabla' => 'promadic',
				'sistema' => 'compras',
				'campos' => '
				proad_proveedor,
				proad_e_mail_oc,
				proad_semaforo
				',
				'whereArmado' => " WHERE proad_proveedor = '".$key."' ",
			]);
			$dataAdicionalAnita = json_decode($apiAnita->apiCall($data));
		}

		$usuario_id = Auth::id() ?? (int) (Usuario::query()->orderBy('id')->value('id') ?? 1);

        if (! is_array($dataAnita) || ! isset($dataAnita[0])) {
            return null;
        }

        if (! is_array($dataleyAnita)) {
            $dataleyAnita = [];
        }
        if (! is_array($dataAdicionalAnita)) {
            $dataAdicionalAnita = [];
        }
		// Descartar adicionales de otro proveedor (bridge Surmar).
		if (isset($dataAdicionalAnita[0])
			&& ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) ($dataAdicionalAnita[0]->proad_proveedor ?? '')) !== $key) {
			$dataAdicionalAnita = [];
		}

        if (isset($dataAnita)) {
            $data = $this->normalizarFilaPromaeAnita($dataAnita[0]);
            $codigoErp = ProveedorExclusionAnitaSupport::codigoErpDesdeAnita((string) $data->prom_proveedor);
            if ($fl_crea_registro === null) {
                $fl_crea_registro = ! $this->existeProveedorPorCodigo($codigoErp, $empresaId);
            }
            $resultado = null;

			// Siempre resolver por prom_provincia (texto) + localidad; no solo Ferli.
			// Fuera de Ferli el lookup por nombre/código ignoraba la provincia Anita
			// (ej. 7146: prom_provincia=BUENOS AIRES, localidad vacía → provincia_id null).
			$geoAnita = ProveedorAnitaGeoSupport::resolverDesdeFilaAnita($data);
			$localidad_id = $geoAnita['localidad_id'];
			$provincia_id = $geoAnita['provincia_id'];
	
        	$pais = Pais::select('id', 'nombre')->where('id' , $data->prom_pais)->first();
			if ($pais)
				$pais_id = $pais->id;
			else
				$pais_id = 1;
	
			$tipoempresa = $this->tipoempresaRepository->findPorCodigo($data->prom_tipo_empresa);
			if ($tipoempresa)
				$tipoempresa_id = $tipoempresa->id;
			else
				$tipoempresa_id = null;
						
			$cuenta = $this->cuentacontableRepository->findPorCodigo(1, $data->prom_cta_contable);
			if ($cuenta)
				$cuentacontable_id = $cuenta->id;
			else
				$cuentacontable_id = NULL;

			// Crown no tiene prom_cta_cont_me: ME = misma cuenta de origen (MN).
			$cuentacontableme_id = null;
			if (! ProveedorAnitaEsquemaSupport::esCrown()
				&& (int) ($data->prom_cta_cont_me ?? 0) > 0) {
				$cuenta = $this->cuentacontableRepository->findPorCodigo(1, $data->prom_cta_cont_me);
				if ($cuenta) {
					$cuentacontableme_id = $cuenta->id;
				}
			}

			$cuentacontablecompra_id = null;
			$centrocostocompra_id = null;
			if (! ProveedorAnitaEsquemaSupport::esCrown()) {
				$cuenta = $this->cuentacontableRepository->findPorCodigo(1, $data->prom_cta_default);
				if ($cuenta) {
					$cuentacontablecompra_id = $cuenta->id;
				}
				$centrocosto = $this->centrocostoRepository->findPorCodigo($data->prom_cc_default);
				if ($centrocosto) {
					$centrocostocompra_id = $centrocosto->id;
				}
			}

			// proveedor.cuentacontable_id es NOT NULL: fallback a la cuenta hallada o primera disponible.
			if (empty($cuentacontable_id)) {
				$cuentacontable_id = $cuentacontableme_id
					?: $cuentacontablecompra_id
					?: (int) (\App\Models\Contable\Cuentacontable::query()->orderBy('id')->value('id') ?? 0);
				if ($cuentacontable_id <= 0) {
					$cuentacontable_id = null;
				}
			}
			// Cuenta ME vacía → copia la de moneda de origen (MN).
			if (empty($cuentacontableme_id)) {
				$cuentacontableme_id = $cuentacontable_id;
			}
				
			$condicioniva_id = 1;
			switch($data->prom_cond_iva)
			{
			case '1': // Inscripto
				$condicioniva_id = 1;
				break;
			case '2': // No inscripto
				$condicioniva_id = 7;
				break;
			case '3': // Exento
				$condicioniva_id = 2;
				break;
			case '4': // Monotributo
				$condicioniva_id = 4;
				break;
			}

			$condicionganancia = 'I';
			switch($data->prom_cond_gan)
			{
			case '1':
				$condicionganancia = 'I';
				break;
			case '2':
				$condicionganancia = 'N';
				break;
			case '3':
				$condicionganancia = 'C';
				break;	
			}
        	
			$retencioniva = $this->retencionivaRepository->findPorCodigo($data->prom_cod_retiva);
			if ($retencioniva)
				$retencioniva_id = $retencioniva->id;
			else
				$retencioniva_id = null;

			$retencionganancia = $this->retenciongananciaRepository->findPorCodigo($data->prom_cod_retgan);
			if ($retencionganancia)
				$retencionganancia_id = $retencionganancia->id;
			else
				$retencionganancia_id = null;
	
			$retencionsuss = $this->retencionsussRepository->findPorCodigo($data->prom_cod_ret_suss);
			if ($retencionsuss)
				$retencionsuss_id = $retencionsuss->id;
			else
				$retencionsuss_id = null;
	
			$condicioniibb_id = ProveedorRetencionIibbAnitaSupport::condicionIibbIdDesdePromRetIbr(
				$data->prom_ret_ibr ?? null
			);

			$condpago = $this->condicionpagoRepository->findPorCodigo($data->prom_cond_pago);
			if ($condpago)
				$condicionpago_id = $condpago->id;
			else
				$condicionpago_id = null;

			$condentrega = $this->condicionentregaRepository->findPorCodigo($data->prom_cond_entrega);
			if ($condentrega)
				$condicionentrega_id = $condentrega->id;
			else
				$condicionentrega_id = null;
			
			$condcompra = $this->condicioncompraRepository->findPorCodigo($data->prom_cond_compra);
			if ($condcompra)
				$condicioncompra_id = $condcompra->id;
			else
				$condicioncompra_id = null;

			// Crown / esquemas sin prom_concepto: dejar vacío (no inventar id 66 de AGG).
			$conceptogasto_id = null;
			if (! ProveedorAnitaEsquemaSupport::esCrown()
				&& (int) ($data->prom_concepto ?? 0) > 0) {
				$concepto = $this->conceptogastoRepository->findPorId((int) $data->prom_concepto);
				$conceptogasto_id = $concepto ? $concepto->id : null;
			} elseif (! ProveedorAnitaEsquemaSupport::esCrown()
				&& (int) ($data->prom_concepto ?? 0) === 0
				&& ProveedorAnitaEsquemaSupport::esEsquemaAgg()) {
				$concepto = $this->conceptogastoRepository->findPorId(66);
				$conceptogasto_id = $concepto ? $concepto->id : null;
			}
			
			$estado = 'Activo';
			switch($data->prom_estado_pro)
			{
				case '0':
					$estado = 'Activo';
					break;
				case '1':
					$estado = 'Suspendido';
					break;
				case '2':
					$estado = 'Alta Pendiente';
					break;
				case '3':
					$estado = 'Regularizado';
					break;
			}

			$semaforo = null;
			if (isset($dataAdicionalAnita[0]->proad_semaforo))
			switch($dataAdicionalAnita[0]->proad_semaforo)
			{
				case 'V':
					$semaforo = 'Verde';
					break;
				case 'A':
					$semaforo = 'Amarillo';
					break;
				case 'R':
					$semaforo = 'Rojo';
					break;
			}

			$emailOc = null;
			if (isset($dataAdicionalAnita[0]->proad_e_mail_oc))
				$emailOc = $dataAdicionalAnita[0]->proad_e_mail_oc;

			$regimenFacturacion = 'RG 3419';
			switch($data->prom_regimen)
			{
			case '1':
				$regimenFacturacion = 'FCE';
				break;
			}

			$tipoServicio_id = 1;
			switch($data->prom_prov_vario)
			{
				case 'S':
					$tipoServicio_id = 2; // Servicios
					break;
				case 'V':
					$tipoServicio_id = 3; // Eventual
			}
			if (! \App\Models\Compras\Tiposervicio_Proveedor::query()->whereKey($tipoServicio_id)->exists()) {
				$tipoServicio_id = (int) (\App\Models\Compras\Tiposervicio_Proveedor::query()->orderBy('id')->value('id') ?? 0);
				if ($tipoServicio_id <= 0) {
					$tipoServicio_id = null;
				}
			}

			// Lee las leyendas
			$leyenda = "";
			foreach ($dataleyAnita as $ley)
				$leyenda .= $ley->prol_leyenda;

			$arr_campos = [
				"nombre" => $data->prom_nombre,
				"codigo" => $codigoErp,
            	"contacto" => $data->prom_contacto,
            	"fantasia" => $data->prom_fantasia,
				"email" => $data->prom_e_mail,
				"telefono" => $data->prom_telefono.' '.$data->prom_fax,
				"urlweb" => ' ',
				"domicilio" => $data->prom_direccion,
				"localidad_id" => $localidad_id,
				"provincia_id" => $provincia_id,
				"pais_id" => $pais_id,
				"codigopostal" => $data->prom_cod_postal,
				"tipoempresa_id" => $tipoempresa_id,
				"nroinscripcion" => $data->prom_cuit,
				"condicioniva_id" => $condicioniva_id,
				"agentepercepcioniva" => $data->prom_ag_perc_iva,
				"retieneiva" => $data->prom_retiene_iva,
				"retencioniva_id" => $retencioniva_id,
				"retieneganancia" => ($data->prom_agente_ret == 'N' ? 'S' : 'N'),
				"condicionganancia" => $condicionganancia,
				"retencionganancia_id" => $retencionganancia_id,
				"retienesuss" => $data->prom_ret_suss,
				"retencionsuss_id" => $retencionsuss_id,
				"condicionIIBB_id" => $condicioniibb_id,
				"agentepercepcionIIBB" => $data->prom_ag_perc_ib,
				"nroIIBB" => $data->prom_nro_ret_ibr,
				"condicionpago_id" => $condicionpago_id,
				"condicionentrega_id" => $condicionentrega_id,
				"dias_atraso" => (int) ($data->prom_dias_atraso ?? 0),
				"condicioncompra_id" => $condicioncompra_id,
				"cuentacontable_id" => $cuentacontable_id,
				"cuentacontableme_id" => $cuentacontableme_id,
				"cuentacontablecompra_id" => $cuentacontablecompra_id,
				"centrocostocompra_id" => $centrocostocompra_id,
				"conceptogasto_id" => $conceptogasto_id,
				"estado" => $estado,
				"leyenda" => $leyenda,
				"semaforo" => $semaforo,
				"emailoc" => $emailOc,
				"regimenfacturacion" => $regimenFacturacion,
				"tiposervicio_proveedor_id" => $tipoServicio_id,
				"tipoalta" => substr((string) config('proveedor.tipoalta'), 0, 1) ?: 'D',
				"usuario_id" => $usuario_id,
            	];

			if (config('proveedor.filtro_empresa') && $empresaId !== null && $empresaId > 0) {
				$arr_campos['empresa_id'] = $empresaId;
			}
	
			if ($fl_crea_registro) {
            	$proveedor = $this->model->create($arr_campos);
                $resultado = 'insertado';
            } else {
                $proveedorQuery = $this->model->where('codigo', $codigoErp);
                if (config('proveedor.filtro_empresa') && $empresaId !== null && $empresaId > 0) {
                    $proveedorQuery->where('empresa_id', $empresaId);
                }
                $proveedor = $proveedorQuery->first();
                if ($proveedor === null) {
                    $proveedor = $this->model->create($arr_campos);
                    $resultado = 'insertado';
                } else {
					// En update no pisar empresa_id salvo que se pida explícitamente.
					if (! array_key_exists('empresa_id', $arr_campos)) {
						unset($arr_campos['empresa_id']);
					}
                    $proveedor->update($arr_campos);
                    $proveedor = $proveedor->fresh();
                    $resultado = 'actualizado';
                }
            }

            $filasProexcl = $this->consultarProexclAnita($apiAnita, $key);
            $this->reemplazarExclusionesDesdeAnita($proveedor, $filasProexcl, $data);

            $filasPropago = $this->consultarPropagoAnita($apiAnita, $key);
            $this->reemplazarFormapagosDesdeAnita($proveedor, $filasPropago);

            if (ProveedorAnitaEsquemaSupport::leeTablasHijasAgg()) {
                $filasServicios = $this->consultarServiciosAnita($apiAnita, $key);
                $this->reemplazarServiciosDesdeAnita($proveedor, $filasServicios);
            }

            if (ProveedorAnitaEsquemaSupport::leeProcasino()) {
                $filasProcasino = $this->consultarProcasinoAnita($apiAnita, $key);
                $this->reemplazarSalasDesdeAnita($proveedor, $filasProcasino);
            }

            return $resultado;
        }

        return null;
        } finally {
            $this->anitaPathSistema = $prevPath;
        }
    }

    private function consultarPromaeAnita(ApiAnita $apiAnita, string $key): ?object
    {
        $data = $this->withAnitaPath([
            'acc' => 'list',
            'tabla' => $this->tableAnita[0],
            'sistema' => 'compras',
            'campos' => ProveedorAnitaEsquemaSupport::camposPromaeExclusionPreview(),
            'whereArmado' => " WHERE {$this->keyFieldAnita} = '{$key}' ",
        ]);
        $filas = ApiAnita::decodificarListaFilas($apiAnita->apiCall($data));
        $fila = $filas[0] ?? null;

        return $fila ? $this->normalizarFilaPromaeAnita($fila) : null;
    }

    /**
     * @return list<object>
     */
    private function consultarProexclAnita(ApiAnita $apiAnita, string $key): array
    {
        if (! ProveedorAnitaEsquemaSupport::leeTablasHijasAgg()) {
            return [];
        }

        $data = $this->withAnitaPath([
            'acc' => 'list',
            'tabla' => $this->tableAnita[2],
            'sistema' => 'compras',
            'campos' => '
					proex_proveedor,
					proex_nro_linea,
					proex_tipo_ret,
					proex_desde_fecha,
					proex_hasta_fecha,
					proex_porc_excl,
					proex_comentario
				',
            'whereArmado' => " WHERE proex_proveedor = '{$key}' ",
        ]);

        return ApiAnita::decodificarListaFilas($apiAnita->apiCall($data));
    }

    /**
     * @return list<object>
     */
    private function consultarPropagoAnita(ApiAnita $apiAnita, string $key): array
    {
        if (! ProveedorAnitaEsquemaSupport::leePropago()) {
            return [];
        }

        $campos = '
					prop_proveedor,
					prop_nombre,
					prop_forma_pago,
					prop_cbu,
					prop_tipo_cta,
					prop_cod_mon,
					prop_nro_cuenta,
					prop_cuit,
					prop_cod_banco,
					prop_tipo_comp,
					prop_e_mail_conf
				';
        if (ProveedorAnitaEsquemaSupport::propagoTieneOffset()) {
            $campos .= ",\n\t\t\t\t\tprop_offset";
        }

        $data = $this->withAnitaPath([
            'acc' => 'list',
            'tabla' => $this->tableAnita[3],
            'sistema' => 'compras',
            'campos' => $campos,
            'whereArmado' => " WHERE prop_proveedor = '{$key}' ",
        ]);

        return ApiAnita::decodificarListaFilas($apiAnita->apiCall($data));
    }

    /**
     * @return list<object>
     */
    private function consultarProcasinoAnita(ApiAnita $apiAnita, string $key): array
    {
        if (! ProveedorAnitaEsquemaSupport::leeProcasino()) {
            return [];
        }

        $data = $this->withAnitaPath([
            'acc' => 'list',
            'tabla' => 'procasino',
            'sistema' => 'compras',
            'campos' => 'proca_proveedor,proca_casino',
            'whereArmado' => " WHERE proca_proveedor = '{$key}' ",
        ]);

        return ApiAnita::decodificarListaFilas($apiAnita->apiCall($data));
    }

    /**
     * @param  list<object>  $filasProcasino
     */
    private function reemplazarSalasDesdeAnita(Proveedor $proveedor, array $filasProcasino): void
    {
        $salaIds = ProveedorSalaAnitaSupport::salaIdsDesdeFilasProcasino($filasProcasino);
        app(Proveedor_SalaRepositoryInterface::class)->reemplazar((int) $proveedor->id, $salaIds);
    }

    private function reemplazarExclusionesDesdeAnita(Proveedor $proveedor, array $filasProexcl, object $promae): void
    {
        Proveedor_Exclusion::query()->where('proveedor_id', $proveedor->id)->delete();

        $lineas = ProveedorExclusionAnitaSupport::lineasErpDesdeAnita($filasProexcl, $promae);
        foreach ($lineas as $linea) {
            Proveedor_Exclusion::query()->create([
                'proveedor_id' => $proveedor->id,
                'comentario' => $linea['comentario'],
                'tiporetencion' => $linea['tiporetencion'],
                'desdefecha' => $linea['desdefecha'],
                'hastafecha' => $linea['hastafecha'],
                'porcentajeexclusion' => $linea['porcentajeexclusion'],
            ]);
        }
    }

    private function reemplazarFormapagosDesdeAnita(Proveedor $proveedor, array $filasPropago): void
    {
        Proveedor_Formapago::query()->where('proveedor_id', $proveedor->id)->delete();

        $monedaFallbackId = (int) (\App\Models\Configuracion\Moneda::query()->orderBy('id')->value('id') ?? 0);

        foreach ($filasPropago as $formapago) {
            $formapagoId = ProveedorPropagoAnitaSupport::formapagoIdDesdeAnita(
                (string) ($formapago->prop_forma_pago ?? '')
            );
            if ($formapagoId === null) {
                continue;
            }

            $tipocuentacajaId = ProveedorPropagoAnitaSupport::tipocuentacajaIdDesdeAnita(
                (string) ($formapago->prop_tipo_cta ?? '')
            );

            $banco = $this->bancoRepository->findPorCodigo($formapago->prop_cod_banco);
            $banco_id = $banco ? $banco->id : null;

            $mediopago = $this->mediopagoRepository->findPorCodigo($formapago->prop_tipo_comp);
            $mediopago_id = $mediopago ? $mediopago->id : null;

            $moneda = $this->monedaRepository->findPorCodigo($formapago->prop_cod_mon);
            $moneda_id = $moneda ? $moneda->id : ($monedaFallbackId > 0 ? $monedaFallbackId : null);
            if ($moneda_id === null) {
                continue;
            }

            Proveedor_Formapago::query()->create([
                'proveedor_id' => $proveedor->id,
                'nombre' => $formapago->prop_nombre ?? '',
                'formapago_id' => $formapagoId,
                'cbu' => (string) ($formapago->prop_cbu ?? ''),
                'tipocuentacaja_id' => $tipocuentacajaId,
                'moneda_id' => $moneda_id,
                'numerocuenta' => (string) ($formapago->prop_nro_cuenta ?? ''),
                'nroinscripcion' => (string) ($formapago->prop_cuit ?? ''),
                'banco_id' => $banco_id,
                'mediopago_id' => $mediopago_id,
                'email' => (string) ($formapago->prop_e_mail_conf ?? ''),
            ]);
        }
    }

    /**
     * @return list<object>
     */
    private function consultarServiciosAnita(ApiAnita $apiAnita, string $key): array
    {
        $data = $this->withAnitaPath([
            'acc' => 'list',
            'tabla' => $this->tableAnita[4],
            'sistema' => 'compras',
            // Descripción al final por si el bridge parte mal campos con | (regla Anita).
            'campos' => '
					serv_empresa,
					serv_proveedor,
					serv_cliente,
					serv_detalle
				',
            'whereArmado' => " WHERE serv_proveedor = '{$key}' ",
        ]);

        return ApiAnita::decodificarListaFilas($apiAnita->apiCall($data));
    }

    private function reemplazarServiciosDesdeAnita(Proveedor $proveedor, array $filasServicios): void
    {
        Proveedor_Servicio::query()->where('proveedor_id', $proveedor->id)->delete();

        $vistos = [];
        foreach ($filasServicios as $fila) {
            $cliente = trim((string) ($fila->serv_cliente ?? ''));
            if ($cliente === '') {
                continue;
            }

            $empresaId = $this->empresaIdDesdeCodigoAnita($fila->serv_empresa ?? null);
            if ($proveedor->empresa_id && $empresaId && (int) $proveedor->empresa_id !== (int) $empresaId) {
                continue;
            }

            $clave = ($empresaId ?? 0).'|'.mb_strtolower($cliente);
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;

            Proveedor_Servicio::query()->create([
                'proveedor_id' => $proveedor->id,
                'empresa_id' => $empresaId ?? $proveedor->empresa_id,
                'cliente' => mb_substr($cliente, 0, 255),
                'detalle' => mb_substr(trim((string) ($fila->serv_detalle ?? '')), 0, 255) ?: null,
            ]);
        }
    }

    private function empresaIdDesdeCodigoAnita($codigoAnitaEmpresa): ?int
    {
        $codigo = trim((string) $codigoAnitaEmpresa);
        if ($codigo === '' || $codigo === '0') {
            return null;
        }

        $id = Empresa::query()->where('codigo', $codigo)->value('id');
        if ($id) {
            return (int) $id;
        }

        if (ctype_digit($codigo)) {
            $id = Empresa::query()->whereKey((int) $codigo)->value('id');

            return $id ? (int) $id : null;
        }

        return null;
    }

	protected function anitaBridgeLogEvento(): string
	{
		return 'proveedor.anita_bridge.fallo';
	}

	/**
	 * Arma el array de request que esperan guardarAnita/actualizarAnita a partir del modelo ERP.
	 *
	 * @return array<string, mixed>
	 */
	private function datosRequestDesdeProveedor(Proveedor $proveedor): array
	{
		$proveedor->loadMissing([
			'proveedor_exclusiones',
			'proveedor_formapagos',
			'proveedor_servicios',
			'proveedor_salas',
			'condicionivas',
		]);

		$condicioniva = $proveedor->condicioniva_id
			? Condicioniva::query()->find($proveedor->condicioniva_id)
			: null;

		$datos = $proveedor->getAttributes();
		$datos['desc_localidad'] = (string) ($proveedor->desc_localidad ?? '');
		$datos['desc_provincia'] = (string) ($proveedor->desc_provincia ?? '');
		$datos['letra'] = CondicionivaLetraComprasSupport::letra($condicioniva);
		$datos['contacto'] = (string) ($proveedor->contacto ?? '');
		$datos['email'] = (string) ($proveedor->email ?? '');
		$datos['fantasia'] = (string) ($proveedor->fantasia ?? '');
		$datos['telefono'] = (string) ($proveedor->telefono ?? '');
		$datos['domicilio'] = (string) ($proveedor->domicilio ?? '');
		$datos['codigopostal'] = (string) ($proveedor->codigopostal ?? '');
		$datos['nroIIBB'] = (string) ($proveedor->nroIIBB ?? '');
		$datos['leyenda'] = (string) ($proveedor->leyenda ?? '');

		$datos['desdefechas'] = [];
		$datos['hastafechas'] = [];
		$datos['tiporetenciones'] = [];
		$datos['porcentajeexclusiones'] = [];
		$datos['comentarios'] = [];
		foreach ($proveedor->proveedor_exclusiones as $ex) {
			$datos['desdefechas'][] = $ex->desdefecha;
			$datos['hastafechas'][] = $ex->hastafecha;
			$datos['tiporetenciones'][] = $ex->tiporetencion;
			$datos['porcentajeexclusiones'][] = $ex->porcentajeexclusion;
			$datos['comentarios'][] = $ex->comentario;
		}

		$datos['nombres'] = [];
		$datos['formapago_ids'] = [];
		$datos['cbus'] = [];
		$datos['tipocuentacaja_ids'] = [];
		$datos['moneda_ids'] = [];
		$datos['numerocuentas'] = [];
		$datos['nroinscripciones'] = [];
		$datos['banco_ids'] = [];
		$datos['mediopago_ids'] = [];
		$datos['emails'] = [];
		foreach ($proveedor->proveedor_formapagos as $fp) {
			$datos['nombres'][] = $fp->nombre;
			$datos['formapago_ids'][] = $fp->formapago_id;
			$datos['cbus'][] = $fp->cbu;
			$datos['tipocuentacaja_ids'][] = $fp->tipocuentacaja_id;
			$datos['moneda_ids'][] = $fp->moneda_id;
			$datos['numerocuentas'][] = $fp->numerocuenta;
			$datos['nroinscripciones'][] = $fp->nroinscripcion;
			$datos['banco_ids'][] = $fp->banco_id;
			$datos['mediopago_ids'][] = $fp->mediopago_id;
			$datos['emails'][] = $fp->email;
		}

		$datos['servicios_clientes'] = [];
		$datos['servicios_detalles'] = [];
		$datos['servicios_empresa_ids'] = [];
		foreach ($proveedor->proveedor_servicios as $serv) {
			$datos['servicios_clientes'][] = $serv->cliente ?? $serv->nombre ?? '';
			$datos['servicios_detalles'][] = $serv->detalle ?? '';
			$datos['servicios_empresa_ids'][] = $serv->empresa_id ?? null;
		}

		$datos['sala_ids'] = $proveedor->proveedor_salas
			->pluck('sala_id')
			->map(static fn ($id) => (int) $id)
			->filter(static fn (int $id) => $id > 0)
			->values()
			->all();
		$datos['salas_presentes'] = 1;

		return $datos;
	}

	/**
	 * Código Anita de prom_estado_pro. Si el combo no viaja (select disabled), conserva el del ERP.
	 */
	private function codigoEstadoAnita(array $request): string
	{
		$estado = $request['estado'] ?? '';
		if ($estado === '' || $estado === null) {
			$codigo = $request['codigo'] ?? null;
			if ($codigo !== null && $codigo !== '') {
				$estado = (string) (Proveedor::query()->where('codigo', $codigo)->value('estado') ?? '');
			}
		}

		return match ((string) $estado) {
			'Suspendido' => '1',
			'Alta Pendiente' => '2',
			'Regularizado' => '3',
			default => '0',
		};
	}

	/**
	 * No se regulariza con condición IVA Baja de impuestos (mismo criterio que clientes).
	 */
	private function assertEstadoRegularizadoPermitido(array $data): void
	{
		$bajaId = (int) config('arca.padron_validacion_proveedor.condicioniva_baja_impuestos_id', 7);
		$condicionivaId = (int) ($data['condicioniva_id'] ?? 0);
		if ($bajaId > 0 && $condicionivaId === $bajaId) {
			throw new \InvalidArgumentException(
				'No se puede regularizar un proveedor con condición IVA Baja de impuestos.'
			);
		}
	}

	/**
	 * Arma el SQL de promae. En Ferli solo deja las 50 columnas que existen en Anita.
	 *
	 * @param  array<string, string>  $asignaciones  campo => literal SQL ya entrecomillado
	 * @return array{campos: string, valores: string, update: string}
	 */
	private function payloadPromaeAnita(array $asignaciones): array
	{
		$permitidas = ProveedorAnitaEsquemaSupport::columnasPromaePermitidasEnEscritura();
		$permitidasFlip = $permitidas === null ? null : array_flip($permitidas);
		$campos = [];
		$valores = [];
		$updates = [];

		foreach ($asignaciones as $campo => $literal) {
			if ($permitidasFlip !== null && ! isset($permitidasFlip[$campo])) {
				continue;
			}
			$campos[] = $campo;
			$valores[] = $literal;
			$updates[] = $campo.' = '.$literal;
		}

		return [
			'campos' => implode(",\n", $campos),
			'valores' => implode(",\n", $valores),
			'update' => implode(",\n", $updates),
		];
	}

	private function guardarAnita($request, bool $omitirChequeoExistencia = false) {
        $apiAnita = new ApiAnita();
		$codigoAnita = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) $request['codigo']);

		// Reintento / huérfano Anita: actualizar cabecera en lugar de insertar de nuevo.
		if (! $omitirChequeoExistencia
			&& $this->consultarPromaeAnitaConReintento($apiAnita, $codigoAnita) !== null) {
			$this->actualizarAnita($request, $request['codigo']);

			return;
		}

		$cuentacontable = $condicioniva = $retieneganancia = $condicionganancia = '';
		$retieneiva = $retienesuss = $retieneiibb = $exclusionretiva = '';
		$fechaexclusionretiva = $exclusionretgan = $fechaexclusionretgan = '';
		$exclusionretib = $fechaexclusionretib = '';
		$tipoempresa = $tipoempresaalfa = '';
		$cuentacontableme = $cuentacontablecompra = $centrocostocompra = $conceptogasto = '';
		$fechainicioexclusionretiva = $fechainicioexclusionretgan = '';
		$fechainicioexclusionretib  = '';
		$retencioniva = $retencionganancia = $retencionsuss = 0;
		$condicionpago = $condicioncompra = $condicionentrega = 0;
		$tiposervicio = $regimenfacturacion = '';
		$this->setCamposAnita($request, $cuentacontable, $condicioniva, $retieneganancia, $condicionganancia,
							$retieneiva, $retienesuss, $retieneiibb, 
							$exclusionretiva, $fechaexclusionretiva, 
							$exclusionretgan, $fechaexclusionretgan,
							$exclusionretib, $fechaexclusionretib, 
							$tipoempresa, $tipoempresaalfa,
							$cuentacontableme, $cuentacontablecompra, $centrocostocompra, $conceptogasto,
							$fechainicioexclusionretiva, $fechainicioexclusionretgan,
							$fechainicioexclusionretib,
							$retencioniva, $retencionganancia, $retencionsuss,
							$condicionpago, $condicioncompra, $condicionentrega, $tiposervicio, $regimenfacturacion);

        $fecha = Carbon::now();
		$fecha = $fecha->format('Ymd');

		$nombre = preg_replace('([^A-Za-z0-9 ])', '', $request['nombre']);
		$contacto = preg_replace('([^A-Za-z0-9 ])', '', $request['contacto']);
		$domicilio = preg_replace('([^A-Za-z0-9 ])', '', $request['domicilio']);

		$localidad_id = $request['localidad_id'] ?? null;
		$localidad = ($localidad_id !== null && $localidad_id !== '' && $localidad_id !== '0')
			? $this->localidadRepository->findPorId($localidad_id)
			: null;

		$codigolocalidad = $localidad
			? ProveedorAnitaGeoSupport::codigoParaAnita($localidad->id, $localidad->codigo)
			: 0;

		$estado = $this->codigoEstadoAnita($request);

        $payload = $this->payloadPromaeAnita([
				'prom_proveedor' => "'".$codigoAnita."'",
				'prom_nombre' => "'".$nombre."'",
				'prom_contacto' => "'".$contacto."'",
				'prom_direccion' => "'".$domicilio."'",
				'prom_localidad' => "'".$request['desc_localidad']."'",
				'prom_cod_postal' => "'".$request['codigopostal']."'",
				'prom_provincia' => "'".$request['desc_provincia']."'",
				'prom_telefono' => "'".$request['telefono']."'",
				'prom_cuit' => "'".$request['nroinscripcion']."'",
				'prom_cond_iva' => "'".$condicioniva."'",
				'prom_letra' => "'".$request['letra']."'",
				'prom_cond_pago' => "'".$condicionpago."'",
				'prom_cta_contable' => "'".$cuentacontable."'",
				'prom_credito' => "'0'",
				'prom_dias_atraso' => "'".(int) ($request['dias_atraso'] ?? 0)."'",
				'prom_nro_interno' => "'0'",
				'prom_agente_ret' => "'".$retieneganancia."'",
				'prom_cond_gan' => "'".$condicionganancia."'",
				'prom_incl_impuesto' => "'N'",
				'prom_cond_compra' => "'".$condicioncompra."'",
				'prom_cond_entrega' => "'".$condicionentrega."'",
				'prom_tipo_empresa' => "'".$tipoempresa."'",
				'prom_prov_vario' => "'".$tiposervicio."'",
				'prom_retiene_iva' => "'".$retieneiva."'",
				'prom_cod_retgan' => "'".$retencionganancia."'",
				'prom_cod_retiva' => "'".$retencioniva."'",
				'prom_a_nombre_de' => "'".$nombre."'",
				'prom_ret_suss' => "'".$retienesuss."'",
				'prom_ret_ibr' => "'".$retieneiibb."'",
				'prom_nro_ret_ibr' => "'".$request['nroIIBB']."'",
				'prom_nro_reemp_ib' => "' '",
				'prom_excl_retiva' => "'".$exclusionretiva."'",
				'prom_pais' => "'".($request['pais_id']>0?$request['pais_id']:0)."'",
				'prom_fecha_alta' => "'".$fecha."'",
				'prom_estado_pro' => "'".$estado."'",
				'prom_fantasia' => "'".$request['fantasia']."'",
				'prom_regimen' => "'".$regimenfacturacion."'",
				'prom_fecha_excl' => "'".$fechaexclusionretiva."'",
				'prom_excl_retgan' => "'".$exclusionretgan."'",
				'prom_fecha_exclrg' => "'".$fechaexclusionretgan."'",
				'prom_cod_localidad' => "'".$codigolocalidad."'",
				'prom_tipo_emp_alfa' => "'".$tipoempresaalfa."'",
				'prom_e_mail' => "'".$request['email']."'",
				'prom_fax' => "'0'",
				'prom_fecha_boletin' => "'0'",
				'prom_cod_ret_suss' => "'".$request['retencionsuss_id']."'",
				'prom_cta_cont_me' => "'".$cuentacontableme."'",
				'prom_cta_default' => "'".$cuentacontablecompra."'",
				'prom_cc_default' => "'".$centrocostocompra."'",
				'prom_concepto' => "'".$conceptogasto."'",
				'prom_descuento' => "'0'",
				'prom_fecha_exclib' => "'".$fechaexclusionretib."'",
				'prom_excl_retib' => "'".$exclusionretib."'",
				'prom_fe_ini_excl' => "'".$fechainicioexclusionretiva."'",
				'prom_fe_ini_exclrg' => "'".$fechainicioexclusionretgan."'",
				'prom_fe_ini_exclib' => "'".$fechainicioexclusionretib."'",
				'prom_ag_perc_ib' => "'".$request['agentepercepcionIIBB']."'",
				'prom_ag_perc_iva' => "'".$request['agentepercepcioniva']."'",
        ]);
        $data = array( 'tabla' => $this->tableAnita[0], 'acc' => 'insert',
			'sistema' => 'compras',
            'campos' => $payload['campos'],
            'valores' => $payload['valores'],
        );
        try {
			$this->apiCallAnitaEscritura($apiAnita, $data, 'promae insert');
		} catch (\RuntimeException $e) {
			// Carrera / lectura Anita flaky: si la clave ya existe, completar como actualización.
			if (stripos($e->getMessage(), 'duplicate') === false) {
				throw $e;
			}
			if ($omitirChequeoExistencia) {
				throw $e;
			}
			$this->actualizarAnita($request, $request['codigo']);

			return;
		}

		if ($this->consultarPromaeAnitaConReintento($apiAnita, $codigoAnita) === null) {
			throw new \RuntimeException(
				'Anita no confirmó el alta de promae '.$codigoAnita.' (bridge OK sin fila).'
			);
		}

		$this->reemplazarDependientesAnita($request, $apiAnita, $codigoAnita);
	}

	private function limpiarTablasDependientesAnita(ApiAnita $apiAnita, string $codigoAnita): void
	{
		$tablas = [
			[$this->tableAnita[1], 'prol_proveedor', 'proley delete previo alta', true],
			['promadic', 'proad_proveedor', 'promadic delete previo alta', ProveedorAnitaEsquemaSupport::escribeTablasHijasAgg()],
			[$this->tableAnita[2], 'proex_proveedor', 'proexcl delete previo alta', ProveedorAnitaEsquemaSupport::escribeTablasHijasAgg()],
			// Crown: la clave de propago es solo el proveedor. No se borra antes; se actualiza.
			[$this->tableAnita[3], 'prop_proveedor', 'propago delete previo alta', ProveedorAnitaEsquemaSupport::escribePropago() && ! ProveedorAnitaEsquemaSupport::esCrown()],
			[$this->tableAnita[4], 'serv_proveedor', 'servicios delete previo alta', ProveedorAnitaEsquemaSupport::escribeTablasHijasAgg()],
			['procasino', 'proca_proveedor', 'procasino delete previo alta', ProveedorAnitaEsquemaSupport::escribeProcasino()],
		];

		foreach ($tablas as [$tabla, $campo, $contexto, $habilitado]) {
			if (! $habilitado) {
				continue;
			}
			$this->borrarDependienteAnitaVerificado($apiAnita, $tabla, $campo, $codigoAnita, $contexto);
		}
	}

	/**
	 * Borra filas de una tabla dependiente y confirma que quedaron en cero.
	 * El bridge Anita a veces responde OK sin borrar; sin esta verificación el
	 * insert posterior choca con clave duplicada (proley/propago).
	 */
	private function borrarDependienteAnitaVerificado(
		ApiAnita $apiAnita,
		string $tabla,
		string $campo,
		string $codigoAnita,
		string $contexto
	): void {
		for ($intento = 1; $intento <= 4; $intento++) {
			$this->apiCallAnitaEscritura($apiAnita, [
				'acc' => 'delete',
				'tabla' => $tabla,
				'sistema' => 'compras',
				'whereArmado' => " WHERE {$campo} = '{$codigoAnita}' ",
			], $contexto);

			$restantes = ApiAnita::decodificarListaFilas($apiAnita->apiCall([
				'acc' => 'list',
				'tabla' => $tabla,
				'sistema' => 'compras',
				'campos' => $campo,
				'whereArmado' => " WHERE {$campo} = '{$codigoAnita}' ",
			]));

			if ($restantes === []) {
				return;
			}

			usleep(150000);
		}

		throw new \RuntimeException(
			"No se pudieron limpiar filas previas en Anita ({$tabla} {$campo}={$codigoAnita})."
		);
	}

	private function reemplazarDependientesAnita(array $request, ApiAnita $apiAnita, string $codigoAnita): void
	{
		$this->limpiarTablasDependientesAnita($apiAnita, $codigoAnita);

		$leyenda = explode("\n", (string) ($request['leyenda'] ?? ''));
		$linea = 0;
		foreach ($leyenda as $ley) {
			$textoLeyenda = ProveedorExclusionAnitaSupport::escaparSqlAnita(preg_replace("/\r/", '', $ley));
			$data = [
				'tabla' => $this->tableAnita[1],
				'acc' => 'insert',
				'sistema' => 'compras',
				'campos' => '
								prol_proveedor,
								prol_linea,
								prol_leyenda
										',
				'valores' => "
								'".$codigoAnita."',
								'".$linea++."',
								'".$textoLeyenda."' ",
			];
			$this->apiCallAnitaEscritura($apiAnita, $data, 'proley insert');
		}

		if (ProveedorAnitaEsquemaSupport::escribeTablasHijasAgg()) {
			$data = [
				'tabla' => 'promadic',
				'acc' => 'insert',
				'sistema' => 'compras',
				'campos' => '
					proad_proveedor,
					proad_e_mail_oc,
					proad_semaforo
							',
				'valores' => "
					'".$codigoAnita."',
					'".ProveedorExclusionAnitaSupport::escaparSqlAnita((string) ($request['emailoc'] ?? ''))."',
					'".substr((string) ($request['semaforo'] ?? ' '), 0, 1)."' ",
			];
			$this->apiCallAnitaEscritura($apiAnita, $data, 'promadic insert');

			self::grabaExclusion($request, $apiAnita);
			self::grabaServicios($request, $apiAnita);
		}

		if (ProveedorAnitaEsquemaSupport::escribePropago()) {
			self::grabaFormaDePago($request, $apiAnita);
		}

		if (ProveedorAnitaEsquemaSupport::escribeProcasino()) {
			$this->grabaProcasino($request, $apiAnita, $codigoAnita);
		}
	}

	private function actualizarAnita($request, $id) {
        $apiAnita = new ApiAnita();
		$codigoAnita = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) $id);

		// ERP con alta sin promae: el UPDATE del bridge no falla (0 filas) y Anita queda vacío.
		if ($this->consultarPromaeAnitaConReintento($apiAnita, $codigoAnita) === null) {
			$this->guardarAnita($request, true);

			return;
		}

        $fecha = Carbon::now();
		$fecha = $fecha->format('Ymd');

		$cuentacontable = $condicioniva = $retieneganancia = $condicionganancia = '';
		$retieneiva = $retienesuss = $retieneiibb = $exclusionretiva = '';
		$fechaexclusionretiva = $exclusionretgan = $fechaexclusionretgan = '';
		$exclusionretib = $fechaexclusionretib = '';
		$tipoempresa = $tipoempresaalfa = '';
		$cuentacontableme = $cuentacontablecompra = $centrocostocompra = $conceptogasto = '';
		$fechainicioexclusionretiva = $fechainicioexclusionretgan = '';
		$fechainicioexclusionretib  = '';		
		$retencioniva = $retencionganancia = $retencionsuss = 0;
		$condicionpago = $condicioncompra = $condicionentrega = 0;
		$tiposervicio = $regimenfacturacion = '';
		$this->setCamposAnita($request, $cuentacontable, $condicioniva, $retieneganancia, $condicionganancia,
							$retieneiva, $retienesuss, $retieneiibb, 
							$exclusionretiva, $fechaexclusionretiva, 
							$exclusionretgan, $fechaexclusionretgan,
							$exclusionretib, $fechaexclusionretib, 
							$tipoempresa, $tipoempresaalfa,
							$cuentacontableme, $cuentacontablecompra, $centrocostocompra, $conceptogasto,
							$fechainicioexclusionretiva, $fechainicioexclusionretgan,
							$fechainicioexclusionretib,
							$retencioniva, $retencionganancia, $retencionsuss,
							$condicionpago, $condicioncompra, $condicionentrega, $tiposervicio, $regimenfacturacion);
		
		if (array_key_exists('localidad_id', $request))
			$localidad_id = $request['localidad_id'];
		else
			$localidad_id = 0;

		$localidad = ($localidad_id !== null && $localidad_id !== '' && $localidad_id !== '0')
			? $this->localidadRepository->findPorId($localidad_id)
			: null;

		$codigolocalidad = $localidad
			? ProveedorAnitaGeoSupport::codigoParaAnita($localidad->id, $localidad->codigo)
			: 0;

		$nombre = preg_replace('([^A-Za-z0-9 ])', '', $request['nombre']);
		$contacto = preg_replace('([^A-Za-z0-9 ])', '', $request['contacto']);
		$domicilio = preg_replace('([^A-Za-z0-9 ])', '', $request['domicilio']);

		$estado = $this->codigoEstadoAnita($request);

		$payload = $this->payloadPromaeAnita([
					'prom_proveedor' => "'".str_pad($request['codigo'], 6, '0', STR_PAD_LEFT)."'",
					'prom_nombre' => "'".$nombre."'",
					'prom_contacto' => "'".$contacto."'",
					'prom_direccion' => "'".$domicilio."'",
					'prom_localidad' => "'".$request['desc_localidad']."'",
					'prom_cod_postal' => "'".$request['codigopostal']."'",
					'prom_provincia' => "'".$request['desc_provincia']."'",
					'prom_telefono' => "'".$request['telefono']."'",
					'prom_cuit' => "'".$request['nroinscripcion']."'",
					'prom_cond_iva' => "'".$condicioniva."'",
					'prom_letra' => "'".$request['letra']."'",
					'prom_cond_pago' => "'".$condicionpago."'",
					'prom_cta_contable' => "'".$cuentacontable."'",
					'prom_agente_ret' => "'".$retieneganancia."'",
					'prom_cond_gan' => "'".$condicionganancia."'",
					'prom_cond_compra' => "'".$condicioncompra."'",
					'prom_cond_entrega' => "'".$condicionentrega."'",
					'prom_tipo_empresa' => "'".$tipoempresa."'",
					'prom_retiene_iva' => "'".$retieneiva."'",
					'prom_cod_retgan' => "'".$retencionganancia."'",
					'prom_cod_retiva' => "'".$retencioniva."'",
					'prom_ret_suss' => "'".$retienesuss."'",
					'prom_ret_ibr' => "'".$retieneiibb."'",
					'prom_nro_ret_ibr' => "'".$request['nroIIBB']."'",
					'prom_excl_retiva' => "'".$exclusionretiva."'",
					'prom_pais' => "'".($request['pais_id']>0?$request['pais_id']:0)."'",
					'prom_estado_pro' => "'".$estado."'",
					'prom_fantasia' => "'".$request['fantasia']."'",
					'prom_fecha_excl' => "'".$fechaexclusionretiva."'",
					'prom_excl_retgan' => "'".$exclusionretgan."'",
					'prom_fecha_exclrg' => "'".$fechaexclusionretgan."'",
					'prom_cod_localidad' => "'".$codigolocalidad."'",
					'prom_tipo_emp_alfa' => "'".$tipoempresaalfa."'",
					'prom_e_mail' => "'".$request['email']."'",
					'prom_cod_ret_suss' => "'".$retencionsuss."'",
					'prom_cta_cont_me' => "'".$cuentacontableme."'",
					'prom_cta_default' => "'".$cuentacontablecompra."'",
					'prom_cc_default' => "'".$centrocostocompra."'",
					'prom_concepto' => "'".$conceptogasto."'",
					'prom_fecha_exclib' => "'".$fechaexclusionretib."'",
					'prom_excl_retib' => "'".$exclusionretib."'",
					'prom_fe_ini_excl' => "'".$fechainicioexclusionretiva."'",
					'prom_fe_ini_exclrg' => "'".$fechainicioexclusionretgan."'",
					'prom_fe_ini_exclib' => "'".$fechainicioexclusionretib."'",
					'prom_ag_perc_ib' => "'".$request['agentepercepcionIIBB']."'",
					'prom_ag_perc_iva' => "'".$request['agentepercepcioniva']."'",
					'prom_prov_vario' => "'".$tiposervicio."'",
					'prom_regimen' => "'".$regimenfacturacion."'",
		]);
		$data = array( 'acc' => 'update', 'tabla' => $this->tableAnita[0], 
				'sistema' => 'compras',
				'valores' => $payload['update'],
				'whereArmado' => " WHERE prom_proveedor = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );

        $this->apiCallAnitaEscritura($apiAnita, $data, 'promae update');

		$codigoAnita = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) $id);
		$this->reemplazarDependientesAnita($request, $apiAnita, $codigoAnita);
	}

	private function grabaExclusion($request, ?ApiAnita $apiAnita = null)
	{
		$lineas = ProveedorExclusionAnitaSupport::lineasDesdeRequest($request);
		if ($lineas === []) {
			return;
		}

		$apiAnita = $apiAnita ?? new ApiAnita();

		foreach ($lineas as $iExclusion => $linea) {
			$data = [
				'tabla' => $this->tableAnita[2],
				'acc' => 'insert',
				'sistema' => 'compras',
				'campos' => '
							proex_proveedor,
							proex_nro_linea,
							proex_tipo_ret,
							proex_desde_fecha,
							proex_hasta_fecha,
							proex_porc_excl,
							proex_comentario
							',
				'valores' => "
								'".str_pad($request['codigo'], 6, '0', STR_PAD_LEFT)."',
								'".$iExclusion."',
								'".$linea['tipo_anita']."',
								'".ProveedorExclusionAnitaSupport::fechaAnitaInformix($linea['desde'])."',
								'".ProveedorExclusionAnitaSupport::fechaAnitaInformix($linea['hasta'])."',
								'".$linea['porcentaje']."',
								'".ProveedorExclusionAnitaSupport::escaparSqlAnita($linea['comentario'])."' ",
			];
			$this->apiCallAnitaEscritura($apiAnita, $data, 'proexcl insert');
		}
	}

	private function grabaFormaDePago($request, ?ApiAnita $apiAnita = null)
	{
		if (! isset($request['nombres'])) {
			return;
		}

		$apiAnita = $apiAnita ?? new ApiAnita();

		$nombres = (array) ($request['nombres'] ?? []);
		$formapago_ids = (array) ($request['formapago_ids'] ?? []);
		$cbus = (array) ($request['cbus'] ?? []);
		$tipocuentacaja_ids = (array) ($request['tipocuentacaja_ids'] ?? []);
		$monedas_ids = (array) ($request['moneda_ids'] ?? []);
		$numerocuentas = (array) ($request['numerocuentas'] ?? []);
		$nroinscripciones = (array) ($request['nroinscripciones'] ?? []);
		$banco_ids = (array) ($request['banco_ids'] ?? []);
		$mediopago_ids = (array) ($request['mediopago_ids'] ?? []);
		$emails = (array) ($request['emails'] ?? []);

		$qFormaPago = max(
			count($nombres),
			count($formapago_ids),
			count($tipocuentacaja_ids),
			count($monedas_ids)
		);

		$offsetAnita = 0;
		$filaCrown = null;
		$codigoAnitaCrown = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) ($request['codigo'] ?? ''));
		for ($i_formapago = 0; $i_formapago < $qFormaPago; $i_formapago++) {
			$nombre = trim((string) ($nombres[$i_formapago] ?? ''));
			$formapagoId = (int) ($formapago_ids[$i_formapago] ?? 0);
			$tipocuentacajaId = (int) ($tipocuentacaja_ids[$i_formapago] ?? 0);
			$monedaId = (int) ($monedas_ids[$i_formapago] ?? 0);

			// Renglón vacío o incompleto: no insertar en Anita. El tipo de cuenta (TC) es
			// opcional (solo relevante en transferencias), por eso no se exige aquí.
			if ($nombre === '' || $formapagoId <= 0 || $monedaId <= 0) {
				continue;
			}

			$formapago = $this->formapagoRepository->find($formapagoId);
			$formaPago = $formapago ? $formapago->abreviatura : '';

			$tipoCuenta = '';
			if ($tipocuentacajaId > 0) {
				if (ProveedorAnitaEsquemaSupport::esCrown()) {
					$tipoCuenta = ProveedorPropagoAnitaSupport::propTipoCtaAnitaDesdeTipocuentacajaId($tipocuentacajaId);
				} else {
					$tipocuentacaja = $this->tipocuentacajaRepository->find($tipocuentacajaId);
					$tipoCuenta = $tipocuentacaja ? $tipocuentacaja->id : $tipocuentacajaId;
				}
			}

			$bancoId = (int) ($banco_ids[$i_formapago] ?? 0);
			$banco = $bancoId > 0 ? $this->bancoRepository->find($bancoId) : null;
			$codigoBanco = $banco ? $banco->codigo : '';

			$mediopagoId = (int) ($mediopago_ids[$i_formapago] ?? 0);
			$mediopago = $mediopagoId > 0 ? $this->mediopagoRepository->find($mediopagoId) : null;
			$tipoComprobante = $mediopago ? $mediopago->codigo : '';

			$nombreEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita($nombre);
			$cbuEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita((string) ($cbus[$i_formapago] ?? ''));
			$nroCuentaEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita((string) ($numerocuentas[$i_formapago] ?? ''));
			$cuitEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita((string) ($nroinscripciones[$i_formapago] ?? ''));
			$emailEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita((string) ($emails[$i_formapago] ?? ''));
			$formaPagoEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita((string) $formaPago);

			$asignaciones = $this->asignacionesPropagoAnita(
				ProveedorAnitaEsquemaSupport::esCrown()
					? $codigoAnitaCrown
					: str_pad((string) $request['codigo'], 6, '0', STR_PAD_LEFT),
				$nombreEsc,
				$formaPagoEsc,
				$cbuEsc,
				(string) $tipoCuenta,
				(string) $monedaId,
				$nroCuentaEsc,
				$cuitEsc,
				(string) $codigoBanco,
				(string) $tipoComprobante,
				$emailEsc
			);

			// Crown: índice único prop_clave1 = prop_proveedor. Una fila; si ya está, se actualiza.
			if (ProveedorAnitaEsquemaSupport::esCrown()) {
				$tieneCbu = trim((string) ($cbus[$i_formapago] ?? '')) !== '';
				if ($filaCrown === null || ($tieneCbu && ! $filaCrown['tiene_cbu'])) {
					$filaCrown = [
						'tiene_cbu' => $tieneCbu,
						'asignaciones' => $asignaciones,
					];
				}
				continue;
			}

			if (ProveedorAnitaEsquemaSupport::propagoTieneOffset()) {
				$asignaciones['prop_offset'] = "'".$offsetAnita."'";
			}

			$this->apiCallAnitaEscritura($apiAnita, [
				'tabla' => $this->tableAnita[3],
				'acc' => 'insert',
				'sistema' => 'compras',
				'campos' => implode(",\n", array_keys($asignaciones)),
				'valores' => implode(",\n", array_values($asignaciones)),
			], 'propago insert');
			$offsetAnita++;
		}

		if (ProveedorAnitaEsquemaSupport::esCrown()) {
			$this->persistirPropagoCrown($apiAnita, $codigoAnitaCrown, $filaCrown['asignaciones'] ?? null);
		}
	}

	/**
	 * Literales SQL de una fila propago (valores ya escapados).
	 *
	 * @return array<string, string>
	 */
	private function asignacionesPropagoAnita(
		string $codigoAnita,
		string $nombreEsc,
		string $formaPagoEsc,
		string $cbuEsc,
		string $tipoCuenta,
		string $monedaId,
		string $nroCuentaEsc,
		string $cuitEsc,
		string $codigoBanco,
		string $tipoComprobante,
		string $emailEsc
	): array {
		return [
			'prop_proveedor' => "'".$codigoAnita."'",
			'prop_nombre' => "'".$nombreEsc."'",
			'prop_forma_pago' => "'".$formaPagoEsc."'",
			'prop_cbu' => "'".$cbuEsc."'",
			'prop_tipo_cta' => "'".$tipoCuenta."'",
			'prop_cod_mon' => "'".$monedaId."'",
			'prop_nro_cuenta' => "'".$nroCuentaEsc."'",
			'prop_cuit' => "'".$cuitEsc."'",
			'prop_cod_banco' => "'".$codigoBanco."'",
			'prop_tipo_comp' => "'".$tipoComprobante."'",
			'prop_e_mail_conf' => "'".$emailEsc."'",
		];
	}

	/**
	 * Crown guarda una sola forma de pago por proveedor. Actualiza la fila; si no existe, la inserta.
	 *
	 * @param  array<string, string>|null  $asignaciones
	 */
	private function persistirPropagoCrown(ApiAnita $apiAnita, string $codigoAnita, ?array $asignaciones): void
	{
		if ($asignaciones === null) {
			$this->borrarDependienteAnitaVerificado(
				$apiAnita,
				$this->tableAnita[3],
				'prop_proveedor',
				$codigoAnita,
				'propago delete'
			);

			return;
		}

		$updates = [];
		foreach ($asignaciones as $campo => $literal) {
			if ($campo === 'prop_proveedor') {
				continue;
			}
			$updates[] = $campo.' = '.$literal;
		}
		$update = [
			'tabla' => $this->tableAnita[3],
			'acc' => 'update',
			'sistema' => 'compras',
			'valores' => implode(",\n", $updates),
			'whereArmado' => " WHERE prop_proveedor = '".$codigoAnita."' ",
		];

		$raw = $this->apiCallAnitaEscritura($apiAnita, $update, 'propago update');
		$filas = ApiAnita::extraerFilasAfectadas($raw);
		if ($filas !== null && $filas >= 1) {
			return;
		}

		try {
			$this->apiCallAnitaEscritura($apiAnita, [
				'tabla' => $this->tableAnita[3],
				'acc' => 'insert',
				'sistema' => 'compras',
				'campos' => implode(",\n", array_keys($asignaciones)),
				'valores' => implode(",\n", array_values($asignaciones)),
			], 'propago insert');
		} catch (\RuntimeException $e) {
			if (stripos($e->getMessage(), 'duplicate') === false) {
				throw $e;
			}
			$this->apiCallAnitaEscritura($apiAnita, $update, 'propago update');
		}
	}

	/**
	 * @param  array<string, mixed>  $request
	 */
	private function grabaProcasino(array $request, ApiAnita $apiAnita, string $codigoAnita): void
	{
		$salaIds = $request['sala_ids'] ?? [];
		if (! is_array($salaIds)) {
			$salaIds = $salaIds !== null && $salaIds !== '' ? [$salaIds] : [];
		}

		foreach ($salaIds as $salaId) {
			$salaId = (int) $salaId;
			if ($salaId <= 0) {
				continue;
			}
			$sala = Sala::query()->find($salaId);
			if ($sala === null) {
				continue;
			}
			$casino = ProveedorSalaAnitaSupport::casinoAnitaDesdeSala($sala);
			if ($casino === null) {
				continue;
			}

			$data = [
				'tabla' => 'procasino',
				'acc' => 'insert',
				'sistema' => 'compras',
				'campos' => 'proca_proveedor,proca_casino',
				'valores' => "'".$codigoAnita."','".$casino."'",
			];
			$this->apiCallAnitaEscritura($apiAnita, $data, 'procasino insert');
		}
	}

	private function grabaServicios($request, ?ApiAnita $apiAnita = null)
	{
		$apiAnita = $apiAnita ?? new ApiAnita();
		$codigoAnita = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) ($request['codigo'] ?? ''));

		$clientes = (array) ($request['servicios_clientes'] ?? []);
		$detalles = (array) ($request['servicios_detalles'] ?? []);
		$empresaIds = (array) ($request['servicios_empresa_ids'] ?? []);

		$max = max(count($clientes), count($detalles), count($empresaIds));
		$empresaDefault = (int) ($request['empresa_id'] ?? 0);

		for ($i = 0; $i < $max; $i++) {
			$cliente = trim((string) ($clientes[$i] ?? ''));
			$detalle = trim((string) ($detalles[$i] ?? ''));
			if ($cliente === '') {
				continue;
			}

			$empresaId = (int) ($empresaIds[$i] ?? 0);
			if ($empresaId <= 0) {
				$empresaId = $empresaDefault;
			}
			$empresaAnita = $empresaId > 0
				? SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId)
				: 1;

			$clienteEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita(mb_substr($cliente, 0, 30));
			$detalleEsc = ProveedorExclusionAnitaSupport::escaparSqlAnita(mb_substr($detalle, 0, 40));

			$data = [
				'tabla' => $this->tableAnita[4],
				'acc' => 'insert',
				'sistema' => 'compras',
				'campos' => '
						serv_empresa,
						serv_proveedor,
						serv_cliente,
						serv_mail_resp,
						serv_mail_aux,
						serv_detalle
					',
				'valores' => "
						'".$empresaAnita."',
						'".$codigoAnita."',
						'".$clienteEsc."',
						'',
						'',
						'".$detalleEsc."' ",
			];
			$this->apiCallAnitaEscritura($apiAnita, $data, 'servicios insert');
		}
	}

	private function eliminarAnita($id) {
        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[0], 
				'sistema' => 'compras',
				'whereArmado' => " WHERE prom_proveedor = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );
        $this->apiCallAnitaEscritura($apiAnita, $data, 'promae delete');

		// Borra leyenda
        $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[1], 
				'sistema' => 'compras',
				'whereArmado' => " WHERE prol_proveedor = '".str_pad($id, 6, "0", STR_PAD_LEFT)."' " );
        $this->apiCallAnitaEscritura($apiAnita, $data, 'proley delete');

		$codigoAnita = str_pad((string) $id, 6, '0', STR_PAD_LEFT);

		if (ProveedorAnitaEsquemaSupport::escribeTablasHijasAgg()) {
			$data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[2],
				'sistema' => 'compras',
				'whereArmado' => " WHERE proex_proveedor = '".$codigoAnita."' " );
			$this->apiCallAnitaEscritura($apiAnita, $data, 'proexcl delete');

			$data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[4],
				'sistema' => 'compras',
				'whereArmado' => " WHERE serv_proveedor = '".$codigoAnita."' " );
			$this->apiCallAnitaEscritura($apiAnita, $data, 'servicios delete');
		}

		if (ProveedorAnitaEsquemaSupport::escribePropago()) {
			$data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita[3],
				'sistema' => 'compras',
				'whereArmado' => " WHERE prop_proveedor = '".$codigoAnita."' " );
			$this->apiCallAnitaEscritura($apiAnita, $data, 'propago delete');
		}

		if (ProveedorAnitaEsquemaSupport::escribeProcasino()) {
			$data = array( 'acc' => 'delete', 'tabla' => 'procasino',
				'sistema' => 'compras',
				'whereArmado' => " WHERE proca_proveedor = '".$codigoAnita."' " );
			$this->apiCallAnitaEscritura($apiAnita, $data, 'procasino delete');
		}
	}

	// Devuelve ultimo codigo de proveedors + 1 para agregar nuevos en Anita

	private function ultimoCodigo(&$codigo) {
		$codigo = $this->leerProximoCodigoDesdeMaxAnita();
	}

	private function leerProximoCodigoDesdeMaxAnita(): int
	{
		$apiAnita = new ApiAnita();
		$ultimoError = null;

		for ($intento = 1; $intento <= 3; $intento++) {
			$raw = (string) $apiAnita->apiCall([
				'acc' => 'list',
				'tabla' => $this->tableAnita[0],
				'sistema' => 'compras',
				'campos' => " max({$this->keyFieldAnita}) as {$this->keyFieldAnita} ",
			]);
			$ultimoError = ApiAnita::extraerMensajeError($raw === '' ? null : $raw);
			$filas = ApiAnita::decodificarListaFilas($raw);
			if ($ultimoError === null && $filas !== [] && isset($filas[0]->{$this->keyFieldAnita})) {
				$max = (int) ltrim((string) $filas[0]->{$this->keyFieldAnita}, '0');

				return max(1, $max + 1);
			}
			usleep(150000);
		}

		throw new \RuntimeException(
			'No se pudo leer el último código de proveedor en Anita'
			.($ultimoError ? ': '.$ultimoError : '.')
		);
	}

	private function resolverCodigoAlta(array $data): string
	{
		$cuit = trim((string) ($data['nroinscripcion'] ?? ''));
		if ($cuit !== '') {
			$codigoHuerfano = $this->reutilizarCodigoHuerfanoAnitaPorCuit($cuit);
			if ($codigoHuerfano !== null) {
				return $codigoHuerfano;
			}
		}

		return $this->proximoCodigoDisponible();
	}

	/**
	 * Si Anita quedó con promae del mismo CUIT sin fila ERP (alta fallida), reutiliza ese código
	 * para completar el alta sin generar otra clave nueva.
	 */
	private function reutilizarCodigoHuerfanoAnitaPorCuit(string $cuit): ?string
	{
		$apiAnita = new ApiAnita();
		$cuitEsc = str_replace("'", "''", $cuit);
		$filas = [];

		for ($intento = 1; $intento <= 3; $intento++) {
			$raw = (string) $apiAnita->apiCall([
				'acc' => 'list',
				'tabla' => $this->tableAnita[0],
				'sistema' => 'compras',
				'campos' => 'prom_proveedor,prom_cuit',
				'whereArmado' => " WHERE prom_cuit = '{$cuitEsc}' ",
			]);
			if (ApiAnita::extraerMensajeError($raw === '' ? null : $raw) !== null) {
				usleep(150000);
				continue;
			}
			$filas = ApiAnita::decodificarListaFilas($raw);
			if ($filas !== []) {
				break;
			}
			usleep(150000);
		}

		$mejor = null;
		$mejorNum = -1;
		foreach ($filas as $fila) {
			$codigoAnita = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge((string) ($fila->prom_proveedor ?? ''));
			$codigoErp = ProveedorExclusionAnitaSupport::codigoErpDesdeAnita($codigoAnita);
			if ($this->model->where('codigo', $codigoErp)->exists()) {
				continue;
			}
			$num = (int) $codigoErp;
			if ($num > $mejorNum) {
				$mejorNum = $num;
				$mejor = $codigoErp;
			}
		}

		return $mejor;
	}

	private function proximoCodigoDisponible(): string
	{
		$apiAnita = new ApiAnita();
		$candidato = $this->leerProximoCodigoDesdeMaxAnita();
		$intentos = 0;

		while ($intentos < 100) {
			$codigoErp = (string) $candidato;
			$codigoAnita = ProveedorExclusionAnitaSupport::codigoAnitaParaBridge($codigoErp);

			$existeErp = $this->model->where('codigo', $codigoErp)->exists();
			$existeAnita = $this->consultarPromaeAnitaConReintento($apiAnita, $codigoAnita);
			if (! $existeErp && $existeAnita === null) {
				return $codigoErp;
			}

			$candidato++;
			$intentos++;
		}

		throw new \RuntimeException('No se pudo reservar un código libre de proveedor en ERP/Anita.');
	}

	private function consultarPromaeAnitaConReintento(ApiAnita $apiAnita, string $key): ?object
	{
		for ($intento = 1; $intento <= 3; $intento++) {
			$fila = $this->consultarPromaeAnita($apiAnita, $key);
			if ($fila !== null) {
				return $fila;
			}
			// Confirmación: una lectura vacía puede ser flaky del bridge; reintenta antes de asumir libre.
			usleep(100000);
		}

		return null;
	}

	private function setCamposAnita($data, &$cuentacontable, 
									&$condicioniva, &$retieneganancia, 
									&$condicionganancia, &$retieneiva, &$retienesuss, &$retieneiibb, 
									&$exclusionretiva, &$fechaexclusionretiva, 
									&$exclusionretgan, &$fechaexclusionretgan, 
									&$exclusionretib, &$fechaexclusionretib,
									&$tipoempresa, &$tipoempresaalfa,
									&$cuentacontableme, &$cuentacontablecompra, &$centrocostocompra, 
									&$conceptogasto, &$fechainicioexclusionretiva, &$fechainicioexclusionretgan,
									&$fechainicioexclusionretib,
									&$retencioniva, &$retencionganancia, &$retencionsuss,
									&$condicionpago, &$condicioncompra, &$condicionentrega, &$tiposervicio, &$regimenfacturacion) 
	{
		$cuenta = $this->cuentacontableRepository->find($data['cuentacontable_id']);
		if ($cuenta)
			$cuentacontable = $cuenta->codigo;
		else
			$cuentacontable = 0;
		
		$condicioniva = 1;
		switch($data['condicioniva_id'])
		{
		case '1': // Inscripto
			$condicioniva = 1;
			break;
		case '7': // No inscripto
			$condicioniva = 2;
			break;
		case '2': // Exento
			$condicioniva = 3;
			break;
		case '4': // Monotributo A Clientes
		case '8': // Monotributo C Proveedores → Anita prom_cond_iva = 4
			$condicioniva = 4;
			break;
		}
					
		$retieneganancia = ($data['retieneganancia'] == 'S' ? 'N' : 'S');

		switch($data['condicionganancia'])
		{
		case 'I':
			$condicionganancia = '1';
			break;
		case 'N':
			$condicionganancia = '2';
			break;
		case 'C':
			$condicionganancia = '3';
			break;
		}

		$retieneiva = $data['retieneiva'];
		$retienesuss = $data['retienesuss'];

		$camposExclusionPromae = ProveedorExclusionAnitaSupport::camposPromaeDesdeLineas(
			ProveedorExclusionAnitaSupport::lineasDesdeRequest($data)
		);
		$exclusionretiva = $camposExclusionPromae['exclusionretiva'];
		$fechaexclusionretiva = $camposExclusionPromae['fechaexclusionretiva'];
		$fechainicioexclusionretiva = $camposExclusionPromae['fechainicioexclusionretiva'];
		$exclusionretgan = $camposExclusionPromae['exclusionretgan'];
		$fechaexclusionretgan = $camposExclusionPromae['fechaexclusionretgan'];
		$fechainicioexclusionretgan = $camposExclusionPromae['fechainicioexclusionretgan'];
		$exclusionretib = $camposExclusionPromae['exclusionretib'];
		$fechaexclusionretib = $camposExclusionPromae['fechaexclusionretib'];
		$fechainicioexclusionretib = $camposExclusionPromae['fechainicioexclusionretib'];

		$retieneiibb = ProveedorRetencionIibbAnitaSupport::promRetIbrDesdeCondicionIibbId(
			$data['condicionIIBB_id'] ?? null
		);

		$tipoemp = $this->tipoempresaRepository->find($data['tipoempresa_id']);
		if ($tipoemp)
		{
			$tipoempresa = $tipoemp->codigo;
			$tipoempresaalfa = $tipoemp->nombre;
		}
		else
		{
			$tipoempresa = 0;
			$tipoempresaalfa = '';
		}

		$cuenta = $this->cuentacontableRepository->findPorId($data['cuentacontableme_id']);
		if ($cuenta)
			$cuentacontableme = $cuenta->codigo;
		else
			$cuentacontableme = 0;
			
		$cuenta = $this->cuentacontableRepository->findPorId($data['cuentacontablecompra_id']);
		if ($cuenta)
			$cuentacontablecompra = $cuenta->codigo;
		else
			$cuentacontablecompra = 0;
		
		$centrocosto = $this->centrocostoRepository->findPorId($data['centrocostocompra_id']);
		if ($centrocosto)
			$centrocostocompra = $centrocosto->codigo;
		else
			$centrocostocompra = 0;

		// Sin clasificar (66) o vacío → 0. Nunca mandar '' a prom_concepto (numérico en Anita).
		$conceptoId = $data['conceptogasto_id'] ?? null;
		$conceptogasto = ((int) $conceptoId === 66)
			? 0
			: ProveedorExclusionAnitaSupport::codigoEnteroAnita($conceptoId);

		$retiva = $this->retencionivaRepository->findPorId($data['retencioniva_id']);
		if ($retiva)
			$retencioniva = $retiva->codigo;
		else
			$retencioniva = 0;

		$retganancia = $this->retenciongananciaRepository->findPorId($data['retencionganancia_id']);
		if ($retganancia)
			$retencionganancia = $retganancia->codigo;
		else
			$retencionganancia = 0;

		$retsuss = $this->retencionsussRepository->findPorId($data['retencionsuss_id']);
		if ($retsuss)
			$retencionsuss  = $retsuss->codigo;
		else
			$retencionsuss  = 0;

		$condpago = $this->condicionpagoRepository->findPorId($data['condicionpago_id']);
		if ($condpago)
			$condicionpago = $condpago->codigo;
		else
			$condicionpago = 0;

		$condentrega = $this->condicionentregaRepository->findPorId($data['condicionentrega_id']);
		if ($condentrega)
			$condicionentrega  = $condentrega->codigo;
		else
			$condicionentrega  = 0;
		
		$condcompra = $this->condicioncompraRepository->findPorId($data['condicioncompra_id']);
		if ($condcompra)
			$condicioncompra  = $condcompra->codigo;
		else
			$condicioncompra  = 0;

		$regimenfacturacion = '0';
		switch($data['regimenfacturacion'])
		{
			case 'RG 3419':
				$regimenfacturacion = '0';
				break;
			case 'FCE':
				$regimenfacturacion = '1';
				break;
		}

		$tiposervicio = 'P';
		switch($data['tiposervicio_proveedor_id'])
		{
			case 1:
				$tiposervicio = 'P';
				break;
			case 2:
				$tiposervicio = 'S';
				break;
		}		
	}

	/**
	 * Con flag off ignora empresa_id del request; con flag on acepta null (= todas).
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	/**
	 * Crown / sync: si falta cuenta ME, copia la de moneda de origen (MN).
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function aplicarCuentaMeDesdeOrigenSiCorresponde(array $data): array
	{
		$mn = (int) ($data['cuentacontable_id'] ?? 0);
		$me = (int) ($data['cuentacontableme_id'] ?? 0);
		if ($mn > 0 && $me <= 0) {
			$data['cuentacontableme_id'] = $mn;
		}

		return $data;
	}

	/**
	 * Checkboxes de CHT: hidden 0 + checkbox 1. Si no vienen (API vieja), default true.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function normalizarAceptaCheques(array $data): array
	{
		$data['acepta_cheque_fisico'] = array_key_exists('acepta_cheque_fisico', $data)
			? filter_var($data['acepta_cheque_fisico'], FILTER_VALIDATE_BOOLEAN)
			: true;
		$data['acepta_echeq'] = array_key_exists('acepta_echeq', $data)
			? filter_var($data['acepta_echeq'], FILTER_VALIDATE_BOOLEAN)
			: true;

		return $data;
	}

	/**
	 * Checkbox tipificación Factura A con leyenda (hidden 0 + checkbox 1).
	 * Si está tipificado, fija el régimen maestro código 12.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function normalizarRetencionFacturaALeyenda(array $data): array
	{
		$tipificado = array_key_exists('retencion_factura_a_leyenda', $data)
			? filter_var($data['retencion_factura_a_leyenda'], FILTER_VALIDATE_BOOLEAN)
			: false;
		$data['retencion_factura_a_leyenda'] = $tipificado;

		if (! $tipificado) {
			return $data;
		}

		$propuesta = \App\Support\Compras\ProveedorActividadRetencionGananciasSupport::proponerFacturaALeyenda();
		if (! empty($propuesta['retencionganancia_id'])) {
			$data['retencionganancia_id'] = (int) $propuesta['retencionganancia_id'];
			$data['retieneganancia'] = (string) ($propuesta['retiene'] ?? 'S');
			$data['condicionganancia'] = (string) ($propuesta['condicion_ganancia'] ?? 'I');
		}

		return $data;
	}

	private function normalizarEmpresaId(array $data): array
	{
		if (! config('proveedor.filtro_empresa')) {
			unset($data['empresa_id']);

			return $data;
		}

		if (! array_key_exists('empresa_id', $data) || $data['empresa_id'] === '' || $data['empresa_id'] === null) {
			$data['empresa_id'] = null;
		} else {
			$data['empresa_id'] = (int) $data['empresa_id'];
			if ($data['empresa_id'] <= 0) {
				$data['empresa_id'] = null;
			}
		}

		return $data;
	}

	public function leeProveedor($filtros, $flPaginando = null)
    {
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', '0');

        $filtros = $this->normalizarFiltrosProveedor($filtros);
        $proveedor = $this->queryProveedorListado($filtros);
        ProveedorListadoFiltros::aplicarOrden($proveedor, $filtros);

		if (isset($flPaginando)) {
            if ($flPaginando) {
                $perPage = (int) ($filtros['_per_page'] ?? 10);
                $perPage = max(1, min(50, $perPage));
                $proveedor = $proveedor->paginate($perPage);
            } else {
                $proveedor = $proveedor->get();
            }
        } else {
            $proveedor = $proveedor->get();
        }

        return $proveedor;
    }

    /**
     * Pack C: cortes / conteos por agrupación sobre el universo filtrado.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesProveedor(array $filtros): array
    {
        $filtros = $this->normalizarFiltrosProveedor($filtros);
        $campos = ProveedorListadoFiltros::camposOrdenables();
        $agrupar = ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        $etiquetas = ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ProveedorListadoColumnas::RECURSO,
            ProveedorListadoColumnas::catalogoActivo()
        );

        return ListadoCortesSupport::calcular(
            $this->queryProveedorListado($filtros),
            $agrupar,
            $campos,
            'proveedor.id',
            static fn (object $row, string $key): string => ProveedorListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => ProveedorListadoColumnas::sqlAgrupacion($key),
            $etiquetas
        );
    }

    /**
     * @param  mixed  $filtros
     * @return array<string, mixed>
     */
    private function normalizarFiltrosProveedor($filtros): array
    {
        if (is_string($filtros)) {
            $texto = trim($filtros);

            return array_merge(ProveedorListadoFiltros::filtrosVacios(), [
                'modo' => ProveedorListadoFiltros::MODO_TODOS,
                'campo' => 'nombre',
                'operador' => 'contiene',
                'valor' => $texto,
                'valor_hasta' => '',
                'busqueda' => $texto,
                'empresa_scope' => 'todas',
            ]);
        }
        if (! is_array($filtros)) {
            return ProveedorListadoFiltros::filtrosVacios();
        }

        return $filtros;
    }

    /**
     * Query base del listado (filtros aplicados, sin ORDER ni paginación).
     *
     * @param  array<string, mixed>  $filtros
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function queryProveedorListado(array $filtros)
    {
        $proveedor = $this->model->select(
                                        'proveedor.id as id',
                                        'proveedor.nombre as nombre',
										'proveedor.fantasia as fantasia',
										'proveedor.nroinscripcion as numerodocumento',
                                        'proveedor.domicilio as domicilio',
										'proveedor.codigo as codigo',
                                        'proveedor.empresa_id as empresa_id',
                                        'proveedor.contacto as contacto',
                                        'proveedor.email as email',
                                        'proveedor.emailoc as emailoc',
                                        'proveedor.telefono as telefono',
                                        'proveedor.urlweb as urlweb',
                                        'proveedor.codigopostal as codigopostal',
                                        'proveedor.nroIIBB as nroIIBB',
                                        'proveedor.regimenfacturacion as regimenfacturacion',
                                        'proveedor.leyenda as leyenda',
                                        'proveedor.tipoalta as tipoalta',
                                        'proveedor.semaforo as semaforo',
                                        'empresa.nombre as nombreempresa',
                                        'localidad.nombre as nombrelocalidad',
										'provincia.nombre as nombreprovincia',
                                        'pais.nombre as nombrepais',
                                        'tipoempresa.nombre as nombretipoempresa',
                                        'condicioniva.nombre as nombrecondicioniva',
                                        'condicionpago.nombre as nombrecondicionpago',
                                        'condicionentrega.nombre as nombrecondicionentrega',
                                        'condicioncompra.nombre as nombrecondicioncompra',
                                        'tiposervicio_proveedor.nombre as nombretiposervicio',
                                        'tiposuspensionproveedor.nombre as nombretiposuspension',
										'proveedor.estado as estado',
                                        'proveedor.facturas_apocrifas as facturas_apocrifas',
                                        'proveedor.facturas_apocrifas_consulta_at as facturas_apocrifas_consulta_at',
                                        'proveedor.created_at as fecha_alta',
                                        'proveedor.updated_at as fecha_modificacion')
                                ->leftjoin('localidad', 'localidad.id', 'proveedor.localidad_id')
								->leftjoin('provincia', 'provincia.id', 'proveedor.provincia_id')
                                ->leftJoin('pais', 'pais.id', '=', 'proveedor.pais_id')
                                ->leftJoin('empresa', 'empresa.id', '=', 'proveedor.empresa_id')
                                ->leftJoin('tipoempresa', 'tipoempresa.id', '=', 'proveedor.tipoempresa_id')
                                ->leftJoin('condicioniva', 'condicioniva.id', '=', 'proveedor.condicioniva_id')
                                ->leftJoin('condicionpago', 'condicionpago.id', '=', 'proveedor.condicionpago_id')
                                ->leftJoin('condicionentrega', 'condicionentrega.id', '=', 'proveedor.condicionentrega_id')
                                ->leftJoin('condicioncompra', 'condicioncompra.id', '=', 'proveedor.condicioncompra_id')
                                ->leftJoin('tiposervicio_proveedor', 'tiposervicio_proveedor.id', '=', 'proveedor.tiposervicio_proveedor_id')
                                ->leftJoin('tiposuspensionproveedor', 'tiposuspensionproveedor.id', '=', 'proveedor.tiposuspension_id');

        ProveedorListadoCuentasSupport::aplicar($proveedor);
        ProveedorListadoFiltros::aplicar($proveedor, $filtros);

        return $proveedor;
    }

}
