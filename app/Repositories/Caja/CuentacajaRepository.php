<?php

namespace App\Repositories\Caja;

use App\Models\Caja\Cuentacaja;
use App\Support\Caja\ChequePropioCpromaeAnitaMapper;
use App\Models\Contable\Cuentacontable;
use App\Models\Configuracion\Empresa;
use App\Support\Caja\CuentacajaListadoFiltros;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Contable\Sicore\SicoreEmpresaAnitaSupport;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Repositories\Caja\BancoRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\ApiAnita;
use Auth;
use DB;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Schema;

class CuentacajaRepository implements CuentacajaRepositoryInterface
{
    protected $model;
    protected $tableAnita = 'tesmae';
    protected $keyField = 'codigo';
    protected $keyFieldAnita = 'tesm_cuenta';

	private $bancoRepository;
    private $empresaRepository;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Cuentacaja $cuentacaja,
                                BancoRepositoryInterface $bancorepository,
                                EmpresaRepositoryInterface $empresarepository)
    {
        $this->model = $cuentacaja;
        $this->bancoRepository = $bancorepository;
        $this->empresaRepository = $empresarepository;
    }

    public function all()
    {
        $hay_cuentacaja = Cuentacaja::first();

        if (!$hay_cuentacaja) {
            self::sincronizarConAnita();
        } elseif (self::usaTablaTesmcbu()) {
            self::sincronizarCbuConAnita();
        }

        $query = $this->model->with('empresas')->with('cuentacontables')->with('bancos')->with('usocuentacajas');
        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'empresa_id', true);

        return $query->get();
    }

    /**
     * Cuentas que se pueden elegir. Los ids ya grabados en el documento siguen en la lista.
     *
     * @param  list<int>  $incluirIds
     */
    public function paraSeleccion(array $incluirIds = [])
    {
        $query = $this->model->with('empresas')->with('cuentacontables')->with('bancos')->with('usocuentacajas');
        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'empresa_id', true);

        return $query->paraElegir($incluirIds)->orderBy('nombre')->get();
    }

    public function leeCuentacaja($filtros, $flPaginando = null)
    {
        $hay_cuentacaja = Cuentacaja::first();

        if (! $hay_cuentacaja) {
            self::sincronizarConAnita();
        } elseif (self::usaTablaTesmcbu()) {
            self::sincronizarCbuConAnita();
        }

        if (is_string($filtros)) {
            $texto = trim($filtros);
            $filtros = array_merge(CuentacajaListadoFiltros::filtrosVacios(), [
                'modo' => CuentacajaListadoFiltros::MODO_TODOS,
                'campo' => 'nombre',
                'operador' => 'contiene',
                'valor' => $texto,
                'valor_hasta' => '',
                'busqueda' => $texto,
                'empresa_scope' => 'todas',
            ]);
        } elseif (! is_array($filtros)) {
            $filtros = CuentacajaListadoFiltros::filtrosVacios();
        }

        $query = $this->model->select('cuentacaja.*')
            ->leftJoin('banco', 'banco.id', '=', 'cuentacaja.banco_id')
            ->leftJoin('empresa', 'empresa.id', '=', 'cuentacaja.empresa_id')
            ->leftJoin('cuentacontable', 'cuentacontable.id', '=', 'cuentacaja.cuentacontable_id')
            ->leftJoin('moneda', 'moneda.id', '=', 'cuentacaja.moneda_id')
            ->with(['empresas', 'cuentacontables', 'bancos', 'monedas', 'usocuentacajas']);

        // Seguridad: solo empresas asignadas (+ cuentas sin empresa = multiempresa).
        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'cuentacaja.empresa_id', true);

        // Empresa externa + texto (empresa aún sin texto).
        CuentacajaListadoFiltros::aplicar($query, $filtros);

        $query->orderBy('cuentacaja.nombre');

        if (isset($flPaginando)) {
            if ($flPaginando) {
                return $query->paginate(10);
            }

            return $query->get();
        }

        return $query->get();
    }

    public function create(array $data)
    {
        $usoIds = array_key_exists('usocuentacaja_ids', $data)
            ? array_filter((array) ($data['usocuentacaja_ids'] ?? []))
            : [];
        unset($data['usocuentacaja_ids']);

        $data = $this->aplicarVisibleCierreCaja($this->normalizarDatosCuentacaja($data), true);

        DB::beginTransaction();
        try 
        {
            $cuentacaja = $this->model->create($data);
            $this->sincronizarUsosPreservandoOrden($cuentacaja, $usoIds);

            // Graba anita
		    $anita = self::guardarAnita($data);


            DB::commit();

        } catch (\Exception $e) {

            DB::rollback();

            dd($e->getMessage());

            return ['error' => $e->getMessage()];
        }
        return($cuentacaja);
    }

    public function update(array $data, $id)
    {
        $usoIds = null;
        if (array_key_exists('usocuentacaja_ids', $data)) {
            $usoIds = array_filter((array) ($data['usocuentacaja_ids'] ?? []));
            unset($data['usocuentacaja_ids']);
        }

        $data = $this->aplicarVisibleCierreCaja($this->normalizarDatosCuentacaja($data), false);

        DB::beginTransaction();
        try 
        {
            $cuentacaja = $this->model->findOrFail($id);
            $cuentacaja->update($data);
            if (is_array($usoIds)) {
                $this->sincronizarUsosPreservandoOrden($cuentacaja, $usoIds);
            }

            // Actualiza anita
		    $anita = self::actualizarAnita($data, $data['codigo']);


            DB::commit();

        } catch (\Exception $e) {
            
            DB::rollback();

            dd($e->getMessage());
            return ['error' => $e->getMessage()];
        }
        return($cuentacaja);
    }

    public function delete($id)
    {
        DB::beginTransaction();
        try 
        {
    	    $cuentacaja = $this->model->find($id);
        		
		    // Elimina anita
		    $anita = self::eliminarAnita($cuentacaja->codigo);

            $cuentacaja = $this->model->destroy($id);


            DB::commit();   

        } catch (\Exception $e) {
            
            DB::rollback();

            return ['error' => $e->getMessage()];
        }
		return $cuentacaja;
    }

    public function find($id)
    {
        return $this->model->find($id);
    }

    public function findOrFail($id)
    {
        if (null == $cuentacaja = $this->model->with('usocuentacajas')->findOrFail($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $cuentacaja;
    }

    public function findPorCodigo($codigo)
    {
        $codigo = trim((string) $codigo);
        if ($codigo === '') {
            return null;
        }

        $hit = $this->model->where('codigo', $codigo)->first();
        if ($hit) {
            return $hit;
        }

        // tesmae guarda char(8): 1 → 00000001, 50563/5 → 050563/5.
        $clave = self::claveTesmaeAnita($codigo);
        if ($clave !== $codigo) {
            $hit = $this->model->where('codigo', $clave)->first();
            if ($hit) {
                return $hit;
            }
        }

        if (preg_match('/^\d+$/', $codigo) === 1) {
            $norm = self::normalizarCodigoCuentaAnita($codigo);
            if ($norm !== $codigo && $norm !== $clave) {
                return $this->model->where('codigo', $norm)->first();
            }
        }

        return null;
    }

    public function sincronizarConAnita(?string $codigo = null, bool $sincronizarCbu = true): array
    {
		ini_set('max_execution_time', '300');

        $ret = [
            'en_anita' => 0,
            'importados' => 0,
            'omitidos' => 0,
            'errores' => [],
        ];

        if ($codigo !== null && $codigo !== '') {
            $codigoNorm = self::normalizarCodigoCuentaAnita($codigo);
            $claveAnita = self::claveTesmaeAnita($codigo);
            if ($this->model->where('codigo', $codigoNorm)->orWhere('codigo', $claveAnita)->exists()) {
                $ret['en_anita'] = 1;
                $ret['omitidos'] = 1;

                return $ret;
            }

            $ret['en_anita'] = 1;
            try {
                $estado = $this->traerRegistroDeAnita($claveAnita);
                if ($estado === 'importado') {
                    $ret['importados'] = 1;
                } else {
                    $ret['errores'][] = "Cuenta Anita {$codigoNorm}: {$estado}.";
                }
            } catch (\Throwable $e) {
                $ret['errores'][] = "Cuenta Anita {$codigoNorm}: ".$e->getMessage();
            }

            return $ret;
        }

        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'list', 
						'sistema' => 'che_ban',
						'campos' => "$this->keyFieldAnita as $this->keyField, $this->keyFieldAnita", 
						'tabla' => $this->tableAnita );
        $dataAnita = json_decode($apiAnita->apiCall($data));

        if (! is_array($dataAnita)) {
            $ret['errores'][] = 'Anita no devolvió un listado válido de tesmae.';

            return $ret;
        }

        $ret['en_anita'] = count($dataAnita);

        $presentes = [];
        foreach (Cuentacaja::pluck($this->keyField) as $codigoLocalExistente) {
            $codigoLocalExistente = trim((string) $codigoLocalExistente);
            $presentes[$codigoLocalExistente] = true;
            $presentes[self::claveTesmaeAnita($codigoLocalExistente)] = true;
            $presentes[self::normalizarCodigoCuentaAnita($codigoLocalExistente)] = true;
        }

        foreach ($dataAnita as $value) {
            $tesmCuenta = trim((string) $value->{$this->keyField});
            $codigoLocal = self::normalizarCodigoCuentaAnita($tesmCuenta);
            if (isset($presentes[$tesmCuenta]) || isset($presentes[$codigoLocal])) {
                $ret['omitidos']++;
                continue;
            }

            try {
                $estado = $this->traerRegistroDeAnita((string) $value->{$this->keyFieldAnita});
                if ($estado === 'importado') {
                    $ret['importados']++;
                    $presentes[$codigoLocal] = true;
                    $presentes[trim((string) $value->{$this->keyFieldAnita})] = true;
                } else {
                    $ret['errores'][] = "Cuenta Anita {$codigoLocal}: {$estado}.";
                }
            } catch (\Throwable $e) {
                $ret['errores'][] = "Cuenta Anita {$codigoLocal}: ".$e->getMessage();
            }
        }

        if ($sincronizarCbu && self::usaTablaTesmcbu()) {
            self::sincronizarCbuConAnita();
        }

        return $ret;
    }

    public function sincronizarCbuConAnita(?string $codigo = null): array
    {
        $ret = [
            'en_anita' => 0,
            'actualizados' => 0,
            'sin_cuenta_local' => 0,
            'sin_cambios' => 0,
        ];

        if (! self::usaTablaTesmcbu()) {
            return $ret;
        }

        $apiAnita = new ApiAnita();
        $data = [
            'acc' => 'list',
            'tabla' => 'tesmcbu',
            'sistema' => 'che_ban',
            'campos' => 'tesmc_cuenta, tesmc_nro_cbu',
        ];
        if ($codigo !== null && $codigo !== '') {
            $data['whereArmado'] = " WHERE tesmc_cuenta = '".str_pad(ltrim($codigo, '0'), 8, '0', STR_PAD_LEFT)."' ";
        }
        $dataAnita = json_decode($apiAnita->apiCall($data));

        if (! is_array($dataAnita)) {
            return $ret;
        }

        $ret['en_anita'] = count($dataAnita);

        foreach ($dataAnita as $row) {
            $codigoCuenta = ltrim($row->tesmc_cuenta ?? '', '0');
            if ($codigoCuenta === '') {
                continue;
            }

            $cbu = trim($row->tesmc_nro_cbu ?? '');
            $cuentacaja = $this->model->where('codigo', $codigoCuenta)->first();
            if ($cuentacaja === null) {
                $ret['sin_cuenta_local']++;
                continue;
            }
            if ($cuentacaja->cbu === $cbu) {
                $ret['sin_cambios']++;
                continue;
            }

            $cuentacaja->update(['cbu' => $cbu]);
            $ret['actualizados']++;
        }

        return $ret;
    }

    public function traerRegistroDeAnita($key): string
    {
        $apiAnita = new ApiAnita();
        // Crown /usr2/casino che_ban.tesmae: 12 cols (sin tesm_nro_cbu ni tesm_empresa).
        $camposTesmae = '
                    tesm_cuenta,
                    tesm_codigo_banco,
                    tesm_desc,
                    tesm_tipo_cuenta, 
                    tesm_saldo_aper,  
                    tesm_fecha_aper,  
                    tesm_descubierto, 
                    tesm_nro_boleta,  
                    tesm_cta_contable,
                    tesm_cod_mon,
                    tesm_cta_destino,
                    tesm_fl_boleta_cl';
        if (self::usaTablaTesmcbu()) {
            $camposTesmae .= ',
                    tesm_empresa';
        } elseif (self::tesmaeTieneColumnaCbu()) {
            $camposTesmae .= ',
                    tesm_nro_cbu';
        }
        $data = array( 
            'acc' => 'list', 'tabla' => $this->tableAnita, 
			'sistema' => 'che_ban',
            'campos' => $camposTesmae,
            'whereArmado' => " WHERE ".$this->keyFieldAnita." = '".$key."' " 
        );
        $dataAnita = json_decode($apiAnita->apiCall($data));

        if (! is_array($dataAnita) || count($dataAnita) === 0) {
            return 'no_encontrado';
        }

        $data = $dataAnita[0];

        Self::convierteDatosDeAnita($data, $cuentacontable_id, $banco_id, $empresa_id, $tipoCuenta);

        $numeroCbu = self::leerCbuDesdeAnita($apiAnita, $data->tesm_cuenta, $data);

        $arr_campos = [
            "nombre" => $data->tesm_desc,
            "codigo" => trim((string) $data->tesm_cuenta),
            "tipocuenta" => $tipoCuenta,
            "banco_id" => $banco_id,
            "empresa_id" => $empresa_id,
            "cuentacontable_id" => $cuentacontable_id,
            "moneda_id" => $data->tesm_cod_mon,
            "cbu" => $numeroCbu,
            "visible_cierre_caja" => ! EntornoEmpresaSupport::esFerli(),
            "operativa" => true,
            ];

        $this->model->create($arr_campos);

        return 'importado';
    }

	public function guardarAnita($request) {
        $apiAnita = new ApiAnita();
        
        Self::convierteDatosParaAnita($request, $banco, $tipoCuenta, $fecha, $cuentaContable, $empresa, $moneda);

        $camposTesmae = ' 
                tesm_cuenta,
                tesm_codigo_banco,
                tesm_desc,
                tesm_tipo_cuenta, 
                tesm_saldo_aper,  
                tesm_fecha_aper,  
                tesm_descubierto, 
                tesm_nro_boleta,  
                tesm_cta_contable,
                tesm_cod_mon,
                tesm_cta_destino,
                tesm_fl_boleta_cl';
        $valoresTesmae = " 
				'".str_pad($request['codigo'], 8, "0", STR_PAD_LEFT)."', 
				'".$banco."',
				'".$request['nombre']."',
				'".$tipoCuenta."',
				'".'0'."',
				'".$fecha."',
				'".'0'."',
				'".'0'."',
				'".$cuentaContable."',
                '".$moneda."',
                '0',
                '0'";
        if (self::tesmaeTieneColumnaEmpresa()) {
            $camposTesmae .= ',
                tesm_empresa';
            $valoresTesmae .= ",
				'".$empresa."'";
        }
        $data = array( 'tabla' => $this->tableAnita, 'acc' => 'insert',
			'sistema' => 'che_ban',
            'campos' => $camposTesmae,
            'valores' => $valoresTesmae
        );
        $anita = $apiAnita->apiCallEscritura($data);

        if (self::usaTablaTesmcbu() && trim((string) ($request['cbu'] ?? '')) !== '') {
            self::guardarTesmcbuAnita($apiAnita, $request);
        }

        return (bool) $anita;
	}

	public function actualizarAnita($request, $id) {
        $apiAnita = new ApiAnita();

        Self::convierteDatosParaAnita($request, $banco, $tipoCuenta, $fecha, $cuentaContable, $empresa, $moneda);

        $valoresTesmae = "
                        tesm_cuenta 	                = '".str_pad($request['codigo'], 8, "0", STR_PAD_LEFT)."' ,
                        tesm_codigo_banco               = '".$banco."' ,
                        tesm_desc    	                = '".$request['nombre']."' ,
                        tesm_cta_contable               = '".$cuentaContable."' ,
                        tesm_cod_mon                    = '".$moneda."' ";
        if (self::tesmaeTieneColumnaEmpresa()) {
            $valoresTesmae .= ",
                        tesm_empresa 	                = '".$empresa."' ";
        }
        if (! self::usaTablaTesmcbu() && self::tesmaeTieneColumnaCbu()) {
            $valoresTesmae .= ",
                        tesm_nro_cbu                    = '".($request['cbu'] ?? '')."' ";
        }

		$data = array( 'acc' => 'update', 'tabla' => $this->tableAnita, 
				'sistema' => 'che_ban',
				'valores' => $valoresTesmae,
				'whereArmado' => " WHERE tesm_cuenta = '".str_pad($request['codigo'], 8, "0", STR_PAD_LEFT)."' " );
        $anita = $apiAnita->apiCallEscritura($data);

        if (self::usaTablaTesmcbu() && trim((string) ($request['cbu'] ?? '')) !== '') {
            self::sincronizarTesmcbuAnita($apiAnita, $request);
        }

        return (bool) $anita;
	}

	public function eliminarAnita($id) {
        $apiAnita = new ApiAnita();
        $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita, 
				'sistema' => 'che_ban',
				'whereArmado' => " WHERE tesm_cuenta = '".str_pad($id, 8, "0", STR_PAD_LEFT)."' " );
        $anita = $apiAnita->apiCallEscritura($data);

        if (self::usaTablaTesmcbu()) {
            $data = array( 'acc' => 'delete', 'tabla' => 'tesmcbu',
                    'sistema' => 'che_ban',
                    'whereArmado' => " WHERE tesmc_cuenta = '".str_pad($id, 8, "0", STR_PAD_LEFT)."' " );
            $anita2 = $apiAnita->apiCallEscritura($data);

            return $anita && $anita2;
        }

        return (bool) $anita;
	}

    private function convierteDatosDeAnita($data, &$cuentacontable_id, &$banco_id, &$empresa_id, &$tipocuenta)
    {
        $cuenta = Cuentacontable::select('id', 'codigo')->where('codigo' , $data->tesm_cta_contable)->first();
        if ($cuenta)
            $cuentacontable_id = $cuenta->id;
        else
            $cuentacontable_id = null;
        // Busca el banco (0 / vacío en Anita = sin banco)
        $codigoBancoAnita = trim((string) ($data->tesm_codigo_banco ?? ''));
        if ($codigoBancoAnita === '' || $codigoBancoAnita === '0') {
            $banco_id = null;
        } else {
            $banco = $this->bancoRepository->findPorCodigo($codigoBancoAnita);
            $banco_id = $banco ? $banco->id : null;
        }
        $codigoEmpresaAnita = trim((string) ($data->tesm_empresa ?? ''));
        if ($codigoEmpresaAnita === '' || $codigoEmpresaAnita === '0') {
            $empresa_id = null;
        } else {
            $empresa = Empresa::select('id', 'codigo')->where('codigo', $codigoEmpresaAnita)->first();
            $empresa_id = $empresa ? $empresa->id : null;
        }
        if (substr($data->tesm_desc, 0, 1) == 'R')
            $tipocuenta = 'R';
        else    
            $tipocuenta = 'V';
    }

    private function normalizarDatosCuentacaja(array $data): array
    {
        $cbu = trim((string) ($data['cbu'] ?? ''));

        if (empty($data['banco_id'])) {
            $data['cbu'] = null;
        } elseif ($cbu === '') {
            $data['cbu'] = null;
        } else {
            $data['cbu'] = $cbu;
        }

        if (array_key_exists('descripcion_operaciones', $data)) {
            $desc = trim((string) ($data['descripcion_operaciones'] ?? ''));
            $data['descripcion_operaciones'] = $desc !== '' ? mb_substr($desc, 0, 60) : null;
        }

        if (array_key_exists('orden', $data)) {
            $data['orden'] = max(0, (int) ($data['orden'] ?? 0));
        }

        if (array_key_exists('es_tarjeta', $data)) {
            $data['es_tarjeta'] = filter_var($data['es_tarjeta'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('operativa', $data)) {
            $data['operativa'] = filter_var($data['operativa'], FILTER_VALIDATE_BOOLEAN);
        }

        if (array_key_exists('sin_retenciones', $data)) {
            $data['sin_retenciones'] = filter_var($data['sin_retenciones'], FILTER_VALIDATE_BOOLEAN);
        }

        return $data;
    }

    /**
     * El cierre de caja usa este tilde en todas las instalaciones.
     * Sin valor explícito, en Ferli una cuenta nueva queda fuera; en el resto entra.
     */
    private function aplicarVisibleCierreCaja(array $data, bool $alta): array
    {
        if (array_key_exists('visible_cierre_caja', $data)) {
            $data['visible_cierre_caja'] = filter_var($data['visible_cierre_caja'], FILTER_VALIDATE_BOOLEAN);

            return $data;
        }

        if ($alta) {
            $data['visible_cierre_caja'] = ! EntornoEmpresaSupport::esFerli();
        }

        return $data;
    }

    /**
     * @param  list<int|string>  $usoIds
     */
    private function sincronizarUsosPreservandoOrden(Cuentacaja $cuentacaja, array $usoIds): void
    {
        $usoIds = array_values(array_unique(array_filter(
            array_map('intval', $usoIds),
            static fn (int $id) => $id > 0
        )));

        $actuales = [];
        if (Schema::hasColumn('cuentacaja_usocuentacaja', 'orden')) {
            $cuentacaja->loadMissing('usocuentacajas');
            foreach ($cuentacaja->usocuentacajas as $uso) {
                $actuales[(int) $uso->id] = (int) ($uso->pivot->orden ?? 0);
            }
        }

        $payload = [];
        foreach ($usoIds as $usoId) {
            $payload[$usoId] = ['orden' => (int) ($actuales[$usoId] ?? 0)];
        }

        $cuentacaja->usocuentacajas()->sync($payload);
    }

    private function convierteDatosParaAnita($data, &$banco, &$tipoCuenta, &$fecha, &$cuentaContable, &$empresa, &$moneda)
    {
        $fecha = Carbon::now()->format('Ymd');

        // Sin banco en ERP → '0' en Informix (nunca NULL ni vacío ni espacio)
        $banco = '0';
        if (! empty($data['banco_id'])) {
            $bancoModel = $this->bancoRepository->find($data['banco_id']);
            $codigoBanco = $bancoModel ? trim((string) $bancoModel->codigo) : '';
            $banco = $codigoBanco !== '' ? $codigoBanco : '0';
        }

        // tesm_tipo_cuenta en Anita: B banco, T caja/tesorería (ERP tipocuenta R/V no mapea 1:1)
        $tipoCuenta = ! empty($data['banco_id']) ? 'B' : 'T';

        $cuenta = Cuentacontable::select('id', 'codigo')->where('id', $data['cuentacontable_id'] ?? null)->first();
        $cuentaContable = $cuenta ? (string) $cuenta->codigo : '000000-000';

        // Multiempresa ERP (empresa_id null/vacío) → '0' en Informix (nunca NULL ni vacío)
        $empresa = '0';
        $empresaId = (int) ($data['empresa_id'] ?? 0);
        if ($empresaId > 0) {
            $codigoAnita = SicoreEmpresaAnitaSupport::codigoEmpresaAnita($empresaId);
            if ($codigoAnita > 0) {
                $empresa = (string) $codigoAnita;
            }
        }

        $moneda = trim((string) ($data['moneda_id'] ?? ''));
        if ($moneda === '') {
            $moneda = '0';
        }
    }

    private static function usaTablaTesmcbu(): bool
    {
        return config('app.empresa') === 'AGG';
    }

    /** Crown /usr2/casino che_ban.tesmae no tiene tesm_empresa (12 columnas). */
    private static function tesmaeTieneColumnaEmpresa(): bool
    {
        return ! EntornoEmpresaSupport::esCrown();
    }

    /** Ferli/AGG con CBU en tesmae; Crown no tiene la columna. */
    private static function tesmaeTieneColumnaCbu(): bool
    {
        return ! EntornoEmpresaSupport::esCrown();
    }

    /**
     * Crown usa códigos con barra (ej. 071080/1); no aplicar ltrim de ceros ahí.
     */
    private static function normalizarCodigoCuentaAnita(string $cuenta): string
    {
        $cuenta = trim($cuenta);
        if ($cuenta === '') {
            return '0';
        }
        if (preg_match('/^\d+$/', $cuenta) === 1) {
            $sinCeros = ltrim($cuenta, '0');

            return $sinCeros === '' ? '0' : $sinCeros;
        }

        return $cuenta;
    }

    /** Clave Informix tesm_cuenta (char 8). Conserva barra y guion. */
    private static function claveTesmaeAnita(string $codigo): string
    {
        return ChequePropioCpromaeAnitaMapper::cuentaTesmae($codigo);
    }

    private static function leerCbuDesdeAnita(ApiAnita $apiAnita, string $codigoCuenta, $dataTesmae = null): string
    {
        if (self::usaTablaTesmcbu()) {
            $datac = [
                'acc' => 'list',
                'tabla' => 'tesmcbu',
                'sistema' => 'che_ban',
                'campos' => 'tesmc_cuenta, tesmc_nro_cbu',
                'whereArmado' => " WHERE tesmc_cuenta = '".$codigoCuenta."' ",
            ];
            $dataAnita = json_decode($apiAnita->apiCall($datac));

            if (isset($dataAnita[0])) {
                return trim($dataAnita[0]->tesmc_nro_cbu ?? '');
            }

            return '';
        }

        if (! self::tesmaeTieneColumnaCbu()) {
            return '';
        }

        return trim($dataTesmae->tesm_nro_cbu ?? '');
    }

    private static function guardarTesmcbuAnita(ApiAnita $apiAnita, array $request): void
    {
        $data = [
            'tabla' => 'tesmcbu',
            'acc' => 'insert',
            'sistema' => 'che_ban',
            'campos' => 'tesmc_cuenta, tesmc_nro_cbu',
            'valores' => "
                '".str_pad($request['codigo'], 8, '0', STR_PAD_LEFT)."',
                '".($request['cbu'] ?? '')."' ",
        ];
        $apiAnita->apiCallEscritura($data);
    }

    private static function sincronizarTesmcbuAnita(ApiAnita $apiAnita, array $request): void
    {
        $codigo = str_pad($request['codigo'], 8, '0', STR_PAD_LEFT);
        $cbu = $request['cbu'] ?? '';

        $dataChk = [
            'acc' => 'list',
            'tabla' => 'tesmcbu',
            'sistema' => 'che_ban',
            'campos' => 'tesmc_cuenta',
            'whereArmado' => " WHERE tesmc_cuenta = '".$codigo."' ",
        ];
        $existe = json_decode($apiAnita->apiCall($dataChk));

        if (is_array($existe) && count($existe) > 0) {
            $data = [
                'tabla' => 'tesmcbu',
                'acc' => 'update',
                'sistema' => 'che_ban',
                'valores' => "
                    tesmc_cuenta   = '".$codigo."' ,
                    tesmc_nro_cbu  = '".$cbu."' ",
                'whereArmado' => " WHERE tesmc_cuenta = '".$codigo."' ",
            ];
        } else {
            $data = [
                'tabla' => 'tesmcbu',
                'acc' => 'insert',
                'sistema' => 'che_ban',
                'campos' => 'tesmc_cuenta, tesmc_nro_cbu',
                'valores' => "
                    '".$codigo."',
                    '".$cbu."' ",
            ];
        }

        $apiAnita->apiCallEscritura($data);
    }
}
