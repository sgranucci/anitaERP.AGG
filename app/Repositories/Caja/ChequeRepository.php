<?php

namespace App\Repositories\Caja;

use App\Models\Caja\Caja_Movimiento;
use App\Models\Caja\Caja_Movimiento_Cuentacaja;
use App\Models\Caja\Cheque;
use App\Models\Caja\ChequeReemplazoTransferencia;
use App\Models\Caja\Cuentacaja;
use App\Models\Caja\Estadocheque_Banco;
use App\Models\Contable\Cuentacontable;
use App\Models\Configuracion\Empresa;
use App\Support\Caja\ChequeAnitaSyncSupport;
use App\Support\Caja\IngresoEgresoCanjeChequeSupport;
use App\Support\Caja\ChequeConsultaChequeraSupport;
use App\Support\Caja\ChequeListadoColumnas;
use App\Support\Caja\ChequeListadoFiltros;
use App\Support\Caja\ChequePropioAnitaNumeracionSupport;
use App\Support\Caja\ChequePropioCpromaeAnitaMapper;
use App\Support\Caja\ChequePropioImputacionSupport;
use App\Support\Caja\ChequePropioInstrumentoSupport;
use App\Support\Caja\ChequeTerceroCtermaeAnitaMapper;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Database\SqlDialectSupport;
use App\Support\Tesoreria\PosicionBancaria\PosicionBancariaChequeUpsertDesdeChequeSupport;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use App\Repositories\Caja\BancoRepositoryInterface;
use App\Repositories\Caja\CuentacajaRepositoryInterface;
use App\Repositories\Caja\Estadocheque_BancoRepositoryInterface;
use App\Repositories\Caja\ChequeraRepositoryInterface;
use App\Repositories\Compras\ProveedorRepositoryInterface;
use App\Repositories\Configuracion\EmpresaRepositoryInterface;
use App\Repositories\Configuracion\TipodocumentoRepositoryInterface;
use App\Repositories\Ventas\ClienteRepositoryInterface;
use App\ApiAnita;
use DB;
use Carbon\Carbon;
use Exception;
use InvalidArgumentException;

class ChequeRepository implements ChequeRepositoryInterface
{
    protected $model;
    protected $tableAnita = 'cpromae';
    protected $keyField = 'codigo';
    protected $keyFieldAnita = ['cpro_cuenta', 'cpro_nro_cheque', 'cpro_fecha_cheque'];

	private $bancoRepository;
    private $cuentacajaRepository;
    private $proveedorRepository;
    private $empresaRepository;
    private $tipodocumentoRepository;
    private $estadocheque_bancoRepository;
    private $chequeraRepository;
    private $clienteRepository;

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Cheque $cheque,
                                CuentacajaRepositoryInterface $cuentacajarepository,
                                ProveedorRepositoryInterface $proveedorrepository,
                                EmpresaRepositoryInterface $empresarepository,
                                ChequeraRepositoryInterface $chequerarepository,
                                TipodocumentoRepositoryInterface $tipodocumentorepository,
                                BancoRepositoryInterface $bancorepository,
                                Estadocheque_BancoRepositoryInterface $estadocheque_bancorepository,
                                ClienteRepositoryInterface $clienterepository)
    {
        $this->model = $cheque;
        $this->cuentacajaRepository = $cuentacajarepository;
        $this->proveedorRepository = $proveedorrepository;
        $this->empresaRepository = $empresarepository;
        $this->chequeraRepository = $chequerarepository;
        $this->tipodocumentoRepository = $tipodocumentorepository;
        $this->bancoRepository = $bancorepository;
        $this->estadocheque_bancoRepository = $estadocheque_bancorepository;
        $this->clienteRepository = $clienterepository;
    }

    public function all()
    {
        $query = $this->model->with('empresas')
            ->with('cuentacajas')
            ->with('bancos')
            ->with('tipodocumentos')
            ->with('proveedores')
            ->with('clientes')
            ->with('monedas')
            ->with('cajas')
            ->with('chequeras')
            ->orderByDesc('fechapago')
            ->orderByDesc('id');

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query);

        return $query->get();
    }

    /**
     * @param  array<string, mixed>|string|null  $filtros
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Database\Eloquent\Collection<int, Cheque>
     */
    public function leeCheque($filtros, bool $flPaginando = true)
    {
        if (is_string($filtros)) {
            $texto = trim($filtros);
            $filtros = array_merge(ChequeListadoFiltros::filtrosVacios(), [
                'modo' => ChequeListadoFiltros::MODO_TODOS,
                'campo' => 'numerocheque',
                'operador' => 'contiene',
                'valor' => $texto,
                'valor_hasta' => '',
                'busqueda' => $texto,
                'empresa_scope' => 'todas',
            ]);
        } elseif (! is_array($filtros)) {
            $filtros = ChequeListadoFiltros::filtrosVacios();
        }

        $query = $this->queryChequeListado($filtros);

        if ($flPaginando) {
            $perPage = (int) ($filtros['_per_page'] ?? 15);

            return $query->paginate(max(1, min(50, $perPage)));
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function queryChequeListado(array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $query = $this->model->select('cheque.*');
        foreach (ChequeListadoFiltros::tablasJoin($filtros) as $tabla) {
            $query->leftJoin($tabla, $tabla.'.id', '=', 'cheque.'.$tabla.'_id');
        }
        $query->with([
                'empresas',
                'bancos',
                'clientes',
                'monedas',
                'cuentacajas',
                'proveedores',
                'pagoproveedores.proveedores',
            ]);

        $this->empresaRepository->aplicarFiltroEmpresasAsignadas($query, 'cheque.empresa_id');

        ChequeListadoFiltros::aplicarJoinProveedorEndoso($query, $filtros);
        ChequeListadoFiltros::aplicar($query, $filtros);
        ChequeListadoFiltros::aplicarOrden($query, $filtros);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function cortesCheque(array $filtros): array
    {
        $campos = ChequeListadoFiltros::camposOrdenables();
        $agrupar = \App\Support\Listado\ListadoAgrupacionSupport::normalizar($filtros['agrupar'] ?? [], $campos);
        $etiquetas = \App\Support\Listado\ListadoColumnaEtiquetaSupport::etiquetasEfectivas(
            ChequeListadoColumnas::RECURSO,
            ChequeListadoColumnas::catalogoActivo()
        );

        return \App\Support\Listado\ListadoCortesSupport::calcular(
            $this->queryChequeListado($filtros),
            $agrupar,
            $campos,
            'cheque.id',
            static fn (object $row, string $key): string => ChequeListadoColumnas::valorCelda($row, $key),
            static fn (string $key): ?array => ChequeListadoColumnas::sqlAgrupacion($key),
            $etiquetas,
            ChequeListadoColumnas::MEDIDAS
        );
    }

    public function totalesPorMoneda(array $filtros): array
    {
        $query = $this->queryChequeListado($filtros)->reorder()->setEagerLoads([]);
        $query->getQuery()->columns = null;
        $tieneMoneda = false;
        foreach ($query->getQuery()->joins ?? [] as $join) {
            if (($join->table ?? '') === 'moneda') {
                $tieneMoneda = true;
                break;
            }
        }
        if (! $tieneMoneda) {
            $query->leftJoin('moneda', 'moneda.id', '=', 'cheque.moneda_id');
        }

        $filas = $query
            ->select('moneda.abreviatura as moneda_abrev')
            ->selectRaw('COUNT(cheque.id) as cantidad')
            ->selectRaw(SqlDialectSupport::coalesce('SUM(cheque.monto)', '0').' as monto')
            ->groupBy('moneda.abreviatura')
            ->orderBy('moneda.abreviatura')
            ->get();

        $porMoneda = [];
        $cantidad = 0;
        foreach ($filas as $fila) {
            $cant = (int) $fila->cantidad;
            $cantidad += $cant;
            $moneda = trim((string) ($fila->moneda_abrev ?? ''));
            $porMoneda[] = [
                'moneda' => $moneda !== '' ? $moneda : '$',
                'cantidad' => $cant,
                'monto' => round((float) $fila->monto, 2),
            ];
        }

        return [
            'cantidad' => $cantidad,
            'por_moneda' => $porMoneda,
        ];
    }

    public function create(array $data)
    {
        $cheque = $this->model->create($data);

        // Graba anita
        $anita = self::guardarAnita($data);


        return($cheque);
    }

    public function update(array $data, $id)
    {
        $cheque = $this->model->findOrFail($id);

        // Flags de navegación (modo consulta) no deben pisar origen E/R del cheque.
        if (isset($data['origen']) && ! in_array((string) $data['origen'], ['E', 'R'], true)) {
            unset($data['origen']);
        }

        $payload = array_intersect_key($data, array_flip($cheque->getFillable()));

        // Inputs vacíos del form no deben blanquear FKs ya grabadas.
        foreach (['moneda_id', 'cuentacaja_id', 'chequera_id', 'proveedor_id', 'cliente_id', 'empresa_id', 'banco_id'] as $fk) {
            if (array_key_exists($fk, $payload) && ($payload[$fk] === '' || $payload[$fk] === null)) {
                unset($payload[$fk]);
            }
        }

        $cheque->update($payload);
        $cheque = $cheque->fresh(['cuentacajas']);

        // Sync Anita: el form ABM no manda "codigo"; actualizar solo la fecha de cheque.
        $this->actualizarFechaChequeAnita($cheque);

        return true;
    }

    /**
     * Actualiza la fecha de pago/cheque en Anita:
     * cpromae/ctermae + auxpag.axp_fecha_co (+ tesmov.tesv_fecha_dev en CHP).
     * La sábana Anita y otros listados leen axp_fecha_co; sin este sync queda la fecha original.
     */
    private function actualizarFechaChequeAnita(Cheque $cheque): void
    {
        $fechaYmd = ChequePropioCpromaeAnitaMapper::ymd((string) ($cheque->fechapago ?? ''));
        if ($fechaYmd === '0' || $fechaYmd === '') {
            return;
        }

        $origen = (string) ($cheque->origen ?? '');

        try {
            $api = new ApiAnita();
            $filtroOp = $this->whereAuxpagOpSiHay($cheque);

            if ($origen === 'R') {
                $nroInterno = (int) ($cheque->nro_interno_anita ?? 0);
                if ($nroInterno <= 0) {
                    return;
                }

                $api->apiCallEscritura([
                    'acc' => 'update',
                    'tabla' => 'ctermae',
                    'sistema' => 'che_ban',
                    'valores' => "cter_fecha_cheque = '".$fechaYmd."'",
                    'whereArmado' => ' WHERE cter_nro_interno = '.$nroInterno.' ',
                ]);

                $nrosAxp = array_values(array_unique(array_filter([
                    (string) $nroInterno,
                    trim((string) ($cheque->numerocheque ?? '')),
                ], static fn (string $n) => $n !== '' && $n !== '0')));

                foreach ($nrosAxp as $nroAxp) {
                    $api->apiCallEscritura([
                        'acc' => 'update',
                        'tabla' => 'auxpag',
                        'sistema' => 'che_ban',
                        'valores' => "axp_fecha_co = '".$fechaYmd."'",
                        'whereArmado' => " WHERE axp_tipo_ap IN ('CHT','CTC','CTA')"
                            ." AND axp_nro = '".addslashes($nroAxp)."'".$filtroOp,
                    ]);
                }

                return;
            }

            if ($origen === 'E') {
                $cuenta = trim((string) optional($cheque->cuentacajas)->codigo);
                $nroCheque = trim((string) ($cheque->numerocheque ?? ''));
                if ($cuenta === '' || $nroCheque === '') {
                    return;
                }

                $cuentaPad = str_pad($cuenta, 8, '0', STR_PAD_LEFT);
                $nroEsc = addslashes($nroCheque);

                $api->apiCallEscritura([
                    'acc' => 'update',
                    'tabla' => 'cpromae',
                    'sistema' => 'che_ban',
                    'valores' => "cpro_fecha_cheque = '".$fechaYmd."'",
                    'whereArmado' => " WHERE cpro_cuenta = '".$cuentaPad
                        ."' AND cpro_nro_cheque = '".$nroEsc."'",
                ]);

                $api->apiCallEscritura([
                    'acc' => 'update',
                    'tabla' => 'auxpag',
                    'sistema' => 'che_ban',
                    'valores' => "axp_fecha_co = '".$fechaYmd."'",
                    'whereArmado' => " WHERE axp_tipo_ap IN ('CHP','CPC','CPA')"
                        ." AND axp_nro = '".$nroEsc."'"
                        ." AND axp_banco = '".$cuentaPad."'".$filtroOp,
                ]);

                $api->apiCallEscritura([
                    'acc' => 'update',
                    'tabla' => 'tesmov',
                    'sistema' => 'che_ban',
                    'valores' => "tesv_fecha_dev = '".$fechaYmd."'",
                    'whereArmado' => " WHERE tesv_tipo = 'CHP'"
                        ." AND tesv_nro = '".$nroEsc."'"
                        ." AND tesv_cuenta = '".$cuentaPad."'",
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Cheque update: no se pudo actualizar fecha en Anita', [
                'cheque_id' => $cheque->id,
                'origen' => $origen,
                'fechapago' => $cheque->fechapago,
                'error' => $e->getMessage(),
            ]);
            report($e);
        }
    }

    /**
     * Restringe el update de auxpag a la OP del cheque cuando hay vínculo ERP.
     */
    private function whereAuxpagOpSiHay(Cheque $cheque): string
    {
        $cheque->loadMissing(['pagoproveedores', 'caja_movimientos']);

        $nroOp = (int) (
            $cheque->pagoproveedores?->numerotransaccion
            ?? $cheque->caja_movimientos?->numerotransaccion
            ?? 0
        );

        return $nroOp > 0 ? ' AND axp_rec = '.$nroOp : '';
    }

    public function delete($id)
    {
   	    $cheque = $this->model->find($id);
        		
	    // Elimina anita
	    $anita = self::eliminarAnita($cheque->origen, $cheque->cuenta_cajas->codigo, $cheque->codigo);

        $cheque = $this->model->destroy($id);


        return $cheque;
    }

    public function find($id)
    {
        if (null == $cheque = $this->model->with('empresas')
                            ->with('cuentacajas')
                            ->with('bancos')
                            ->with('tipodocumentos')
                            ->with('proveedores')
                            ->with('clientes')
                            ->with('monedas')
                            ->with('cajas')
                            ->with('chequeras')
                            ->with('caja_movimientos')
                            ->find($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $cheque;
    }

    public function findOrFail($id)
    {
        if (null == $cheque = $this->model->with('empresas')
                            ->with('cuentacajas')
                            ->with('bancos')
                            ->with('tipodocumentos')
                            ->with('proveedores')
                            ->with('clientes')
                            ->with('monedas')
                            ->with('cajas')
                            ->with('chequeras')
                            ->with('caja_movimientos')
                            ->findOrFail($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $cheque;
    }

    public function findPorNumeroCheque($codigo)
    {
        return $this->model->where('numerocheque', $codigo)->with('empresas')
                            ->with('cuentacajas')
                            ->with('bancos')
                            ->with('tipodocumentos')
                            ->with('proveedores')
                            ->with('clientes')
                            ->with('monedas')
                            ->with('chequeras')
                            ->with('caja_movimientos')
                            ->with('cajas')->get();
    }

	public function guardarChequeCobranza($data, $funcion, $id = null)
	{
		$cheque = null;

		if ($funcion == 'update') {
			$cheque = $this->model->where('cobranza_id', $id)->get()->pluck('id')->toArray();
			$q_cheque = count($cheque);
		}

		if (! isset($data['cheque_ids'])) {
			if ($funcion === 'update' && $id) {
				$cheque = EloquentAuditDeleteSupport::each(
					$this->model->newQuery()->where('cobranza_id', $id)
				);
			}

			return $cheque;
		}

		$cheque_ids = $data['cheque_ids'];
		$fechapagos = $data['fechapagos'] ?? [];
		$banco_ids = $data['banco_ids'] ?? [];
		$numerocheques = $data['numerocheques'] ?? [];
		$negociables = $data['negociables'] ?? [];
		$cotizacioncheques = $data['cotizacioncheques'] ?? [];
		$sucursalpagos = $data['sucursalpagos'] ?? [];
		$cuentalibradoras = $data['cuentalibradoras'] ?? [];
		$monedacheque_ids = $data['monedacheque_ids'] ?? [];
		$montocheques = $data['montocheques'] ?? [];

		$filasConDatos = [];
		foreach ($cheque_ids as $idx => $_chequeId) {
			$i = (int) $idx;
			if (! $this->filaChequeCobranzaConDatos(
				(string) ($banco_ids[$i] ?? ''),
				(string) ($numerocheques[$i] ?? ''),
				$montocheques[$i] ?? 0
			)) {
				continue;
			}
			$this->assertFilaChequeCobranzaCompleta($i + 1, [
				'fechapago' => (string) ($fechapagos[$i] ?? ''),
				'banco_id' => (string) ($banco_ids[$i] ?? ''),
				'numerocheque' => (string) ($numerocheques[$i] ?? ''),
				'moneda_id' => (string) ($monedacheque_ids[$i] ?? ''),
				'monto' => $montocheques[$i] ?? 0,
			]);
			$filasConDatos[] = $i;
		}

		if ($funcion == 'update') {
			$_id = $cheque;
			$q_filas = count($filasConDatos);

			if ($q_cheque > $q_filas) {
				for ($d = $q_filas; $d < $q_cheque; $d++) {
					$this->model->find($_id[$d])?->delete();
				}
			}

			$i = 0;
			for ($pos = 0; $pos < $q_cheque && $pos < $q_filas; $pos++) {
				$iForm = $filasConDatos[$pos];
				$negociable = ChequePropioInstrumentoSupport::negociable(
					(string) ($negociables[$iForm] ?? ''),
					'N'
				);
				$numero = (string) ($numerocheques[$iForm] ?? '');
				$cheque = $this->model->findOrFail($_id[$pos])->update([
					'cobranza_id' => $id,
					'origen' => 'R',
					'fechaemision' => $data['fecha'],
					'fechapago' => $fechapagos[$iForm],
					'empresa_id' => $data['empresa_id'],
					'caja_id' => $data['caja_id'] ?? null,
					'numerocheque' => $numero,
					'negociable' => $negociable,
					'nro_echeq' => ChequePropioInstrumentoSupport::nroEcheq($negociable, $numero) ?: null,
					'moneda_id' => $monedacheque_ids[$iForm],
					'monto' => $montocheques[$iForm],
					'cotizacion' => $cotizacioncheques[$iForm] ?? 1,
					'cliente_id' => $data['cliente_id'],
					'sucursalpago' => $sucursalpagos[$iForm] ?? '',
					'banco_id' => $banco_ids[$iForm] !== '' ? $banco_ids[$iForm] : null,
					'cuentalibradora' => $cuentalibradoras[$iForm] ?? '',
					'caracter' => 'R',
					'estado' => ' ',
				]);
				$i = $pos + 1;
			}
		} else {
			$i = 0;
		}

		for ($pos = $i; $pos < count($filasConDatos); $pos++) {
			$iForm = $filasConDatos[$pos];
			$negociable = ChequePropioInstrumentoSupport::negociable(
				(string) ($negociables[$iForm] ?? ''),
				'N'
			);
			$numero = (string) ($numerocheques[$iForm] ?? '');
			$cheque = $this->model->create([
				'cobranza_id' => $id,
				'origen' => 'R',
				'fechaemision' => $data['fecha'],
				'fechapago' => $fechapagos[$iForm],
				'empresa_id' => $data['empresa_id'],
				'caja_id' => $data['caja_id'] ?? null,
				'numerocheque' => $numero,
				'negociable' => $negociable,
				'nro_echeq' => ChequePropioInstrumentoSupport::nroEcheq($negociable, $numero) ?: null,
				'moneda_id' => $monedacheque_ids[$iForm],
				'monto' => $montocheques[$iForm],
				'cotizacion' => ($cotizacioncheques[$iForm] ?? '') !== '' ? $cotizacioncheques[$iForm] : 1,
				'cliente_id' => $data['cliente_id'],
				'sucursalpago' => $sucursalpagos[$iForm] ?? '',
				'banco_id' => ($banco_ids[$iForm] ?? '') !== '' ? $banco_ids[$iForm] : null,
				'cuentalibradora' => $cuentalibradoras[$iForm] ?? '',
				'caracter' => 'R',
				'estado' => ' ',
			]);
		}

		if ($id) {
			$this->reservarNrosInternosAnitaCobranza((int) $id);
		}

		return $cheque;
	}

	/**
	 * Una fila CHT “en blanco” (sin banco, sin número y sin monto) se omite.
	 * Si trae algún dato, tiene que estar completa.
	 *
	 * @param  array{fechapago:string,banco_id:string,numerocheque:string,moneda_id:string,monto:mixed}  $fila
	 */
	private function assertFilaChequeCobranzaCompleta(int $nroLinea, array $fila): void
	{
		$faltantes = [];
		if (trim($fila['fechapago']) === '') {
			$faltantes[] = 'fecha de pago';
		}
		if (trim($fila['banco_id']) === '' || (int) $fila['banco_id'] <= 0) {
			$faltantes[] = 'banco';
		}
		if (trim($fila['numerocheque']) === '') {
			$faltantes[] = 'número de cheque';
		}
		if (trim($fila['moneda_id']) === '' || (int) $fila['moneda_id'] <= 0) {
			$faltantes[] = 'moneda';
		}
		if (abs((float) $fila['monto']) < 0.000001) {
			$faltantes[] = 'monto';
		}
		if ($faltantes === []) {
			return;
		}

		throw new Exception(
			'Cheque de tercero incompleto en la línea '.$nroLinea
			.'. Completá: '.implode(', ', $faltantes)
			.'. Si no usás esa línea, dejala vacía (sin banco, número ni monto).'
		);
	}

	private function filaChequeCobranzaConDatos(string $bancoId, string $numero, mixed $monto): bool
	{
		return trim($bancoId) !== ''
			|| trim($numero) !== ''
			|| abs((float) $monto) >= 0.000001;
	}

	/**
	 * Reserva cter_nro_interno en el ERP antes de Anita (sync o cola),
	 * para poder mostrarlos al operador y anotarlos en el papel.
	 */
	public function reservarNrosInternosAnitaCobranza(int $cobranzaId): void
	{
		if ($cobranzaId <= 0) {
			return;
		}

		$pendientes = $this->model->newQuery()
			->where('cobranza_id', $cobranzaId)
			->where('origen', 'R')
			->where(function ($q) {
				$q->whereNull('nro_interno_anita')->orWhere('nro_interno_anita', 0);
			})
			->where('monto', '>', 0)
			->orderBy('id')
			->get();

		if ($pendientes->isEmpty()) {
			return;
		}

		$base = \App\Support\Caja\ChequeTerceroCtermaeInsertAnitaSupport::siguienteNroInterno();
		if ($base === null || $base <= 0) {
			throw new Exception(
				'No se pudo obtener el próximo número interno de cheque Anita (ctermae). Revisá el bridge che_ban.'
			);
		}

		$sec = (int) $base;
		foreach ($pendientes as $fila) {
			$fila->update(['nro_interno_anita' => $sec]);
			$sec++;
		}
	}

	/**
	 * @return list<array{id:int,numerocheque:string,nro_interno:int,banco:string,monto:float,fechapago:string}>
	 */
	public function listarChequesInternosCobranza(int $cobranzaId): array
	{
		if ($cobranzaId <= 0) {
			return [];
		}

		$filas = $this->model->newQuery()
			->with('bancos:id,codigo,nombre')
			->where('cobranza_id', $cobranzaId)
			->where('origen', 'R')
			->where('monto', '>', 0)
			->whereNotNull('nro_interno_anita')
			->where('nro_interno_anita', '>', 0)
			->orderBy('nro_interno_anita')
			->get();

		$out = [];
		foreach ($filas as $fila) {
			$banco = trim((string) ($fila->bancos->codigo ?? ''));
			$nombreBanco = trim((string) ($fila->bancos->nombre ?? ''));
			if ($banco !== '' && $nombreBanco !== '') {
				$banco .= ' — '.$nombreBanco;
			} elseif ($nombreBanco !== '') {
				$banco = $nombreBanco;
			}

			$out[] = [
				'id' => (int) $fila->id,
				'numerocheque' => (string) ($fila->numerocheque ?? ''),
				'nro_interno' => (int) $fila->nro_interno_anita,
				'banco' => $banco,
				'monto' => (float) $fila->monto,
				'fechapago' => (string) ($fila->fechapago ?? ''),
			];
		}

		return $out;
	}

    /**
     * @param  array<string, mixed>  $data
     */
    public function guardarChequeIngresoEgreso(array $data, string $funcion, int $cajaMovimientoId)
    {
        $idsPersistidos = [];

        $fechaOperacion = trim((string) ($data['fecha'] ?? ''));
        $empresaId = (int) ($data['empresa_id'] ?? 0);
        $cajaId = array_key_exists('caja_id', $data) && $data['caja_id'] !== null && $data['caja_id'] !== ''
            ? (int) $data['caja_id']
            : null;

        if ($empresaId <= 0 || $fechaOperacion === '' || ! array_key_exists('caja_id', $data)) {
            $movimiento = Caja_Movimiento::query()->find($cajaMovimientoId, ['id', 'empresa_id', 'caja_id', 'fecha']);
            if ($movimiento !== null) {
                if ($empresaId <= 0) {
                    $empresaId = (int) ($movimiento->empresa_id ?? 0);
                }
                if ($fechaOperacion === '') {
                    $fechaOperacion = substr((string) ($movimiento->fecha ?? ''), 0, 10);
                }
                if (! array_key_exists('caja_id', $data) && $movimiento->caja_id !== null && $movimiento->caja_id !== '') {
                    $cajaId = (int) $movimiento->caja_id;
                }
            }
        }

        if ($fechaOperacion === '') {
            $fechaOperacion = date('Y-m-d');
        }
        if ($empresaId <= 0) {
            throw new Exception('No se pudo resolver la empresa del cheque.');
        }

        $idsPersistidos = array_merge(
            $idsPersistidos,
            $this->persistirFilasEmitidos($data, $funcion, $cajaMovimientoId, $fechaOperacion, $empresaId, $cajaId)
        );
        $idsPersistidos = array_merge(
            $idsPersistidos,
            $this->persistirFilasRecibidos($data, $funcion, $cajaMovimientoId, $fechaOperacion, $empresaId, $cajaId)
        );
        $idsPersistidos = array_merge(
            $idsPersistidos,
            $this->persistirFilasReemplazo($data, $funcion, $cajaMovimientoId, $fechaOperacion, $empresaId, $cajaId)
        );

        if ($funcion === 'update') {
            $aDesvincular = $this->model->query()
                ->where('caja_movimiento_id', $cajaMovimientoId)
                ->whereNull('cobranza_id')
                ->when(count($idsPersistidos) > 0, fn ($q) => $q->whereNotIn('id', $idsPersistidos))
                ->when(count($idsPersistidos) === 0, fn ($q) => $q)
                ->get();

            foreach ($aDesvincular as $chequeQuitar) {
                if (! empty($chequeQuitar->nro_interno_anita)) {
                    // Vuelve a cartera; no borrar el valor de terceros.
                    $chequeQuitar->update([
                        'caja_movimiento_id' => null,
                        'pagoproveedor_id' => null,
                        'caja_id' => null,
                    ]);
                } else {
                    $chequeQuitar->delete();
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function persistirFilasEmitidos(
        array $data,
        string $funcion,
        int $cajaMovimientoId,
        string $fechaOperacion,
        int $empresaId,
        ?int $cajaId
    ): array {
        $ids = [];
        if (! isset($data['numerocheque_emitidos']) || ! is_array($data['numerocheque_emitidos'])) {
            return $ids;
        }

        $chequeIds = $data['cheque_emitido_ids'] ?? [];
        $chequeraIds = $data['chequera_emitido_ids'] ?? [];
        $cuentacajaIds = $data['cuentacaja_emitido_ids'] ?? [];
        $numeros = $data['numerocheque_emitidos'];
        $fechasPago = $data['fechapago_emitidos'] ?? [];
        $monedaIds = $data['moneda_emitido_ids'] ?? [];
        $montos = $data['montocheque_emitidos'] ?? [];
        $cotizaciones = $data['cotizacioncheque_emitidos'] ?? [];
        $caracteres = $data['caracter_emitidos'] ?? [];
        $paraDeps = $data['para_dep_emitidos'] ?? [];
        $negociables = $data['negociable_emitidos'] ?? [];
        $nrosEcheq = $data['nro_echeq_emitidos'] ?? [];
        $fechasEntrega = $data['fecha_entrega_emitidos'] ?? [];
        $anombrede = $data['anombrede_emitidos'] ?? [];
        $proveedorIds = $data['proveedor_emitido_ids'] ?? [];

        foreach ($numeros as $i => $numero) {
            $numero = trim((string) $numero);
            if ($numero === '' || (float) ($montos[$i] ?? 0) <= 0) {
                continue;
            }

            $cuentacajaId = (int) ($cuentacajaIds[$i] ?? 0);
            $cuentacaja = $this->cuentacajaRepository->find($cuentacajaId);
            $bancoId = (int) ($cuentacaja->banco_id ?? 0);
            if ($bancoId <= 0) {
                throw new Exception('La cuenta de caja del cheque emitido no tiene banco asociado.');
            }

            $fechaPago = (string) ($fechasPago[$i] ?? $fechaOperacion);
            $chequeraId = ($chequeraIds[$i] ?? '') !== '' ? (int) $chequeraIds[$i] : null;
            $chequera = $chequeraId ? $this->chequeraRepository->find($chequeraId) : null;
            if ($chequera) {
                ChequeConsultaChequeraSupport::assertNumeroDentroDeChequera($chequera, $numero);
                ChequeConsultaChequeraSupport::assertChequeraAptoParaEmision(
                    $chequera,
                    $fechaOperacion,
                    $fechaPago
                );
            }
            $negociable = ChequePropioInstrumentoSupport::negociable(
                (string) ($negociables[$i] ?? ''),
                (string) ($chequera->tipochequera
                    ?? ChequePropioInstrumentoSupport::negociableDefault())
            );
            $nroCheque = $numero;
            $payload = [
                'origen' => 'E',
                'chequera_id' => $chequeraId,
                'caracter' => ($caracteres[$i] ?? '') !== ''
                    ? (string) $caracteres[$i]
                    : ChequePropioInstrumentoSupport::caracterDefault(),
                'para_dep' => ChequePropioInstrumentoSupport::paraDep(
                    (string) ($paraDeps[$i] ?? ''),
                    ChequePropioInstrumentoSupport::paraDepDefault()
                ),
                'negociable' => $negociable,
                'estado' => ChequePropioImputacionSupport::estadoInicialEmitido($fechaOperacion, $fechaPago),
                'fechaemision' => $fechaOperacion,
                'fechapago' => $fechaPago,
                'fecha_entrega' => (string) ($fechasEntrega[$i] ?? '') ?: null,
                'cuentacaja_id' => $cuentacajaId,
                'empresa_id' => $empresaId,
                'caja_id' => $cajaId,
                'caja_movimiento_id' => $cajaMovimientoId,
                'numerocheque' => $nroCheque,
                'nro_echeq' => ChequePropioInstrumentoSupport::nroEcheq(
                    $negociable,
                    (string) ($nrosEcheq[$i] ?? $nroCheque)
                ) ?: null,
                'moneda_id' => (int) ($monedaIds[$i] ?? 1),
                'cotizacion' => ChequePropioCpromaeAnitaMapper::cotizacion((float) ($cotizaciones[$i] ?? 1)),
                'monto' => (float) ($montos[$i] ?? 0),
                'proveedor_id' => ($proveedorIds[$i] ?? '') !== '' ? (int) $proveedorIds[$i] : null,
                'anombrede' => (string) ($anombrede[$i] ?? ''),
                'banco_id' => $bancoId,
            ];

            $chequeId = (int) ($chequeIds[$i] ?? 0);
            if ($funcion === 'update' && $chequeId > 0) {
                $cheque = $this->model->findOrFail($chequeId);
                $cheque->update($payload);
                $ids[] = $chequeId;
            } else {
                $cheque = $this->model->create($payload);
                $ids[] = (int) $cheque->id;
            }
            // Macro: mantener padrón posición/conciliación al día con la emisión.
            try {
                app(PosicionBancariaChequeUpsertDesdeChequeSupport::class)
                    ->sincronizarSiAplica($cheque->fresh(['cuentacajas', 'proveedores']) ?? $cheque);
            } catch (\Throwable $e) {
                Log::warning('posicion_bancaria_cheque sync desde cheque emitido: '.$e->getMessage(), [
                    'cheque_id' => $cheque->id ?? null,
                ]);
            }
        }

        ChequePropioAnitaNumeracionSupport::actualizarDesdeFilasEmitidas($data);

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function persistirFilasRecibidos(
        array $data,
        string $funcion,
        int $cajaMovimientoId,
        string $fechaOperacion,
        int $empresaId,
        ?int $cajaId
    ): array {
        $ids = [];
        if (! isset($data['numerocheque_recibidos']) || ! is_array($data['numerocheque_recibidos'])) {
            return $ids;
        }

        $chequeIds = $data['cheque_recibido_ids'] ?? [];
        $nrosInternos = $data['nro_interno_anita_recibidos'] ?? [];
        $fechasPago = $data['fechapago_recibidos'] ?? [];
        $bancoIds = $data['banco_recibido_ids'] ?? [];
        $numeros = $data['numerocheque_recibidos'];
        $sucursales = $data['sucursalpago_recibidos'] ?? [];
        $cuentasLib = $data['cuentalibradora_recibidos'] ?? [];
        $monedaIds = $data['monedacheque_recibido_ids'] ?? [];
        $montos = $data['montocheque_recibidos'] ?? [];
        $cotizaciones = $data['cotizacioncheque_recibidos'] ?? [];

        foreach ($numeros as $i => $numero) {
            $numero = trim((string) $numero);
            if ($numero === '' || (float) ($montos[$i] ?? 0) <= 0) {
                continue;
            }

            $nroInterno = (int) ($nrosInternos[$i] ?? 0);
            $chequeId = (int) ($chequeIds[$i] ?? 0);
            if ($chequeId <= 0 && $nroInterno > 0) {
                $porInterno = $this->model->newQuery()
                    ->where('origen', 'R')
                    ->where('nro_interno_anita', $nroInterno)
                    ->first();
                if ($porInterno) {
                    $chequeId = (int) $porInterno->id;
                }
            }

            $payload = [
                'origen' => 'R',
                'caracter' => 'R',
                'estado' => ' ',
                'fechaemision' => $fechaOperacion,
                'fechapago' => (string) ($fechasPago[$i] ?? $fechaOperacion),
                'empresa_id' => $empresaId,
                'caja_id' => $cajaId,
                'caja_movimiento_id' => $cajaMovimientoId,
                'numerocheque' => $numero,
                'nro_interno_anita' => $nroInterno > 0 ? $nroInterno : null,
                'moneda_id' => (int) ($monedaIds[$i] ?? 1),
                'monto' => (float) ($montos[$i] ?? 0),
                'cotizacion' => (float) ($cotizaciones[$i] ?? 1),
                'sucursalpago' => (string) ($sucursales[$i] ?? ''),
                'banco_id' => (int) ($bancoIds[$i] ?? 0),
                'cuentalibradora' => (string) ($cuentasLib[$i] ?? ''),
                'cliente_id' => isset($data['cliente_id']) ? (int) $data['cliente_id'] : null,
                'proveedor_id' => isset($data['proveedor_id']) ? (int) $data['proveedor_id'] : null,
            ];

            if ($payload['banco_id'] <= 0) {
                throw new Exception('Debe indicar banco en cheque recibido / de cartera.');
            }

            if ($chequeId > 0) {
                $existente = $this->model->findOrFail($chequeId);
                if (empty($payload['nro_interno_anita']) && ! empty($existente->nro_interno_anita)) {
                    $payload['nro_interno_anita'] = (int) $existente->nro_interno_anita;
                }
                if (empty($payload['cliente_id']) && ! empty($existente->cliente_id)) {
                    $payload['cliente_id'] = (int) $existente->cliente_id;
                }
                // Conservar fecha emisión original de cartera (ingreso).
                if (! empty($existente->fechaemision)) {
                    $payload['fechaemision'] = $existente->fechaemision instanceof \DateTimeInterface
                        ? $existente->fechaemision->format('Y-m-d')
                        : (string) $existente->fechaemision;
                }
                $existente->update($payload);
                $ids[] = $chequeId;
            } else {
                $cheque = $this->model->create($payload);
                $ids[] = (int) $cheque->id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function persistirFilasReemplazo(
        array $data,
        string $funcion,
        int $cajaMovimientoId,
        string $fechaOperacion,
        int $empresaId,
        ?int $cajaId
    ): array {
        $ids = [];
        $idsTransferencia = [];
        if (! isset($data['cheque_anulado_ids']) || ! is_array($data['cheque_anulado_ids'])) {
            if ($funcion === 'update') {
                $this->sincronizarTransferenciasReemplazo($cajaMovimientoId, []);
            }

            return $ids;
        }

        $anulados = $data['cheque_anulado_ids'];
        $origenReemplazo = $data['origen_reemplazo'] ?? [];
        $numerosReemplazo = $data['numerocheque_reemplazo'] ?? [];
        $montosReemplazo = $data['montocheque_reemplazo'] ?? [];
        $monedaReemplazo = $data['moneda_reemplazo_ids'] ?? [];
        $cotizReemplazo = $data['cotizacioncheque_reemplazo'] ?? [];
        $fechasReemplazo = $data['fechapago_reemplazo'] ?? [];
        $cuentacajaReemplazo = $data['cuentacaja_reemplazo_ids'] ?? [];
        $chequeraReemplazo = $data['chequera_reemplazo_ids'] ?? [];
        $bancoReemplazo = $data['banco_reemplazo_ids'] ?? [];
        $sucursalReemplazo = $data['sucursalpago_reemplazo'] ?? [];
        $cuentalibradoraReemplazo = $data['cuentalibradora_reemplazo'] ?? [];
        $anombredeReemplazo = $data['anombrede_reemplazo'] ?? [];

        foreach ($anulados as $i => $anuladoId) {
            $anuladoId = (int) $anuladoId;
            if ($anuladoId <= 0) {
                continue;
            }

            $anulado = $this->model->find($anuladoId);
            if ($anulado === null) {
                throw new Exception('Cheque a anular no encontrado (id '.$anuladoId.').');
            }

            $montoReemplazo = (float) ($montosReemplazo[$i] ?? $anulado->monto);
            $numeroReemplazo = trim((string) ($numerosReemplazo[$i] ?? ''));
            $tipoReemplazo = strtoupper((string) ($origenReemplazo[$i] ?? 'E'));
            $fechaPago = (string) ($fechasReemplazo[$i] ?? $fechaOperacion);

            if ($tipoReemplazo === 'T') {
                $this->persistirUnaTransferenciaReemplazo(
                    $anulado,
                    $i,
                    $montoReemplazo,
                    $fechaPago,
                    $fechaOperacion,
                    $cajaMovimientoId,
                    $cuentacajaReemplazo,
                    $monedaReemplazo,
                    $cotizReemplazo
                );
                $idsTransferencia[] = $anuladoId;

                continue;
            }

            if ($numeroReemplazo === '' || $montoReemplazo <= 0) {
                throw new Exception(
                    'Complete número e importe del cheque de reemplazo (cheque anulado '.$anulado->numerocheque.').'
                );
            }
            $anombredeNuevo = trim((string) ($anombredeReemplazo[$i] ?? ''));
            if ($anombredeNuevo === '') {
                $anombredeNuevo = (string) ($anulado->anombrede ?? '');
            }

            if ($tipoReemplazo === 'E') {
                $cuentacajaId = (int) ($cuentacajaReemplazo[$i] ?? $anulado->cuentacaja_id ?? 0);
                if ($cuentacajaId <= 0) {
                    throw new Exception(
                        'Indique la cuenta de tesorería del cheque de reemplazo emitido (anulado '.$anulado->numerocheque.').'
                    );
                }
                $cuentacaja = $this->cuentacajaRepository->find($cuentacajaId);
                if ($cuentacaja === null) {
                    throw new Exception('Cuenta de caja del reemplazo no encontrada (id '.$cuentacajaId.').');
                }
                $chequeraId = ($chequeraReemplazo[$i] ?? '') !== '' ? (int) $chequeraReemplazo[$i] : $anulado->chequera_id;
                $chequera = $chequeraId ? $this->chequeraRepository->find($chequeraId) : null;
                if ($chequera) {
                    ChequeConsultaChequeraSupport::assertNumeroDentroDeChequera($chequera, (string) $numeroReemplazo);
                    ChequeConsultaChequeraSupport::assertChequeraAptoParaEmision(
                        $chequera,
                        $fechaOperacion,
                        $fechaPago
                    );
                }
                $negociable = ChequePropioInstrumentoSupport::negociable(
                    (string) ($anulado->negociable ?? ''),
                    (string) ($chequera->tipochequera
                        ?? ChequePropioInstrumentoSupport::negociableDefault())
                );
                $payload = [
                    'origen' => 'E',
                    'chequera_id' => $chequeraId,
                    'caracter' => $anulado->caracter
                        ?: ChequePropioInstrumentoSupport::caracterDefault(),
                    'para_dep' => ChequePropioInstrumentoSupport::paraDep(
                        (string) ($anulado->para_dep ?? ''),
                        ChequePropioInstrumentoSupport::paraDepDefault()
                    ),
                    'negociable' => $negociable,
                    'estado' => ChequePropioImputacionSupport::estadoInicialEmitido($fechaOperacion, $fechaPago),
                    'fechaemision' => $fechaOperacion,
                    'fechapago' => $fechaPago,
                    'fecha_entrega' => $anulado->fecha_entrega,
                    'cuentacaja_id' => $cuentacajaId,
                    'empresa_id' => $empresaId,
                    'caja_id' => $cajaId,
                    'caja_movimiento_id' => $cajaMovimientoId,
                    'cheque_reemplaza_id' => $anuladoId,
                    'numerocheque' => $numeroReemplazo,
                    'nro_echeq' => ChequePropioInstrumentoSupport::nroEcheq($negociable, $numeroReemplazo) ?: null,
                    'moneda_id' => (int) ($monedaReemplazo[$i] ?? $anulado->moneda_id),
                    'monto' => $montoReemplazo,
                    'cotizacion' => ChequePropioCpromaeAnitaMapper::cotizacion((float) ($cotizReemplazo[$i] ?? $anulado->cotizacion)),
                    'proveedor_id' => $anulado->proveedor_id,
                    'anombrede' => $anombredeNuevo,
                    'banco_id' => (int) ($cuentacaja->banco_id ?? $anulado->banco_id),
                ];
            } else {
                $bancoId = (int) ($bancoReemplazo[$i] ?? $anulado->banco_id ?? 0);
                if ($bancoId <= 0) {
                    throw new Exception(
                        'Indique el banco del cheque de reemplazo recibido (anulado '.$anulado->numerocheque.').'
                    );
                }
                $sucursal = trim((string) ($sucursalReemplazo[$i] ?? ''));
                if ($sucursal === '') {
                    $sucursal = (string) ($anulado->sucursalpago ?? '');
                }
                $cuentalibradora = trim((string) ($cuentalibradoraReemplazo[$i] ?? ''));
                if ($cuentalibradora === '') {
                    $cuentalibradora = (string) ($anulado->cuentalibradora ?? '');
                }
                $payload = [
                    'origen' => 'R',
                    'caracter' => 'R',
                    'estado' => ' ',
                    'fechaemision' => $fechaOperacion,
                    'fechapago' => $fechaPago,
                    'empresa_id' => $empresaId,
                    'caja_id' => $cajaId,
                    'caja_movimiento_id' => $cajaMovimientoId,
                    'cheque_reemplaza_id' => $anuladoId,
                    'numerocheque' => $numeroReemplazo,
                    'moneda_id' => (int) ($monedaReemplazo[$i] ?? $anulado->moneda_id),
                    'monto' => $montoReemplazo,
                    'cotizacion' => (float) ($cotizReemplazo[$i] ?? $anulado->cotizacion),
                    'banco_id' => $bancoId,
                    'sucursalpago' => $sucursal,
                    'cuentalibradora' => $cuentalibradora,
                ];
            }

            $anulado->estado = 'A';
            $anulado->save();

            $cheque = $this->model->create($payload);
            $ids[] = (int) $cheque->id;
        }

        $this->actualizarNumeradorAnitaDesdeReemplazos($data);
        $this->sincronizarTransferenciasReemplazo($cajaMovimientoId, $idsTransferencia);

        return $ids;
    }

    /**
     * @param  array<int, mixed>  $cuentacajaReemplazo
     * @param  array<int, mixed>  $monedaReemplazo
     * @param  array<int, mixed>  $cotizReemplazo
     */
    private function persistirUnaTransferenciaReemplazo(
        Cheque $anulado,
        int $i,
        float $montoReemplazo,
        string $fechaPago,
        string $fechaOperacion,
        int $cajaMovimientoId,
        array $cuentacajaReemplazo,
        array $monedaReemplazo,
        array $cotizReemplazo
    ): void {
        if ($montoReemplazo <= 0) {
            throw new Exception(
                'Indique el importe de la transferencia que reemplaza el cheque '.$anulado->numerocheque.'.'
            );
        }
        $cuentacajaId = (int) ($cuentacajaReemplazo[$i] ?? 0);
        if ($cuentacajaId <= 0) {
            throw new Exception(
                'Indique la cuenta de banco de la transferencia que reemplaza el cheque '.$anulado->numerocheque.'.'
            );
        }
        $cuentacaja = $this->cuentacajaRepository->find($cuentacajaId);
        if ($cuentacaja === null) {
            throw new Exception('Cuenta de caja de la transferencia no encontrada (id '.$cuentacajaId.').');
        }

        $anulado->estado = 'A';
        $anulado->save();

        $monedaId = (int) ($monedaReemplazo[$i] ?? $anulado->moneda_id);
        $cotizacion = (float) ($cotizReemplazo[$i] ?? $anulado->cotizacion ?: 1);
        $fecha = $fechaPago !== '' ? $fechaPago : $fechaOperacion;

        ChequeReemplazoTransferencia::query()->updateOrCreate(
            [
                'caja_movimiento_id' => $cajaMovimientoId,
                'cheque_id' => (int) $anulado->id,
            ],
            [
                'cuentacaja_id' => $cuentacajaId,
                'fecha' => $fecha,
                'monto' => $montoReemplazo,
                'moneda_id' => $monedaId > 0 ? $monedaId : 1,
                'cotizacion' => $cotizacion > 0 ? $cotizacion : 1,
            ]
        );

        // Salida (o entrada) real de tesorería. Sin esta línea el saldo de la
        // cuenta de caja no se mueve: el cheque anulado deja de contar y la
        // transferencia no figuraba en el mayor de caja.
        Caja_Movimiento_Cuentacaja::query()->updateOrCreate(
            [
                'caja_movimiento_id' => $cajaMovimientoId,
                'observacion' => IngresoEgresoCanjeChequeSupport::observacionLineaCajaTransferencia(
                    (string) $anulado->numerocheque
                ),
            ],
            [
                'cuentacaja_id' => $cuentacajaId,
                'fecha' => $fecha,
                'monto' => IngresoEgresoCanjeChequeSupport::montoFirmadoLineaCajaTransferencia(
                    (string) $anulado->origen,
                    $montoReemplazo
                ),
                'moneda_id' => $monedaId > 0 ? $monedaId : 1,
                'cotizacion' => $cotizacion > 0 ? $cotizacion : 1,
            ]
        );
    }

    /**
     * @param  list<int>  $chequeIdsConservados
     */
    private function sincronizarTransferenciasReemplazo(int $cajaMovimientoId, array $chequeIdsConservados): void
    {
        $q = ChequeReemplazoTransferencia::query()
            ->where('caja_movimiento_id', $cajaMovimientoId);
        if ($chequeIdsConservados !== []) {
            $q->whereNotIn('cheque_id', $chequeIdsConservados);
        }
        $viejas = $q->get();
        foreach ($viejas as $vieja) {
            $chequeId = (int) $vieja->cheque_id;
            $numero = trim((string) ($vieja->chequeAnulado->numerocheque ?? ''));
            if ($numero === '') {
                $numero = trim((string) (Cheque::query()->whereKey($chequeId)->value('numerocheque') ?? ''));
            }
            $vieja->delete();
            if ($numero !== '') {
                Caja_Movimiento_Cuentacaja::query()
                    ->where('caja_movimiento_id', $cajaMovimientoId)
                    ->where(
                        'observacion',
                        IngresoEgresoCanjeChequeSupport::observacionLineaCajaTransferencia($numero)
                    )
                    ->delete();
            }
            ChequeReemplazoTransferencia::restaurarChequeSiQuedoSinReemplazo($chequeId, $cajaMovimientoId);
        }
    }

    /**
     * Empuja al numerador Anita los Nros. de reemplazo emitidos (mismo criterio que emitidos).
     *
     * @param  array<string, mixed>  $data
     */
    private function actualizarNumeradorAnitaDesdeReemplazos(array $data): void
    {
        $origenes = $data['origen_reemplazo'] ?? [];
        $numeros = $data['numerocheque_reemplazo'] ?? [];
        $montos = $data['montocheque_reemplazo'] ?? [];
        $cuentas = $data['cuentacaja_reemplazo_ids'] ?? [];
        $fechas = $data['fechapago_reemplazo'] ?? [];

        $mapped = [
            'fecha' => $data['fecha'] ?? '',
            'numerocheque_emitidos' => [],
            'montocheque_emitidos' => [],
            'cuentacaja_emitido_ids' => [],
            'fechapago_emitidos' => [],
            'tctes_numero_emitidos' => [],
        ];

        foreach ($numeros as $i => $numero) {
            if (strtoupper((string) ($origenes[$i] ?? 'E')) !== 'E') {
                continue;
            }
            $mapped['numerocheque_emitidos'][] = $numero;
            $mapped['montocheque_emitidos'][] = $montos[$i] ?? 0;
            $mapped['cuentacaja_emitido_ids'][] = $cuentas[$i] ?? 0;
            $mapped['fechapago_emitidos'][] = $fechas[$i] ?? '';
            $mapped['tctes_numero_emitidos'][] = 0;
        }

        if ($mapped['numerocheque_emitidos'] === []) {
            return;
        }

        ChequePropioAnitaNumeracionSupport::actualizarDesdeFilasEmitidas($mapped);
    }

    public function sincronizarConAnita()
    {
        $this->sincronizarCpromaeConAnita();
        $this->sincronizarCtermaeConAnita();
    }

    /**
     * Importa CHP desde Anita cpromae que aún no estén en ERP.
     *
     * @param  list<string>|null  $estados  null = abiertos (espacio/N)
     * @return array{leidos: int, creados: int, existentes: int, omitidos: int}
     */
    public function sincronizarCpromaeConAnita(?int $fechaDesdeYmd = null, ?array $estados = null): array
    {
        ini_set('max_execution_time', '0');
        if ($fechaDesdeYmd === null || $fechaDesdeYmd <= 0) {
            $anios = (int) config('cheque.sync_anios', 5);
            $fechaDesdeYmd = ChequeAnitaSyncSupport::fechaDesdeSyncAnios($anios);
        }
        $estados = $estados ?? [' ', 'N'];
        $fechaDesdeSql = substr((string) $fechaDesdeYmd, 0, 4).'-'
            .substr((string) $fechaDesdeYmd, 4, 2).'-'
            .substr((string) $fechaDesdeYmd, 6, 2);

        $existentes = [];
        foreach ($this->model->newQuery()
            ->select(['cuentacaja_id', 'numerocheque', 'fechapago'])
            ->where('origen', 'E')
            ->whereDate('fechapago', '>=', $fechaDesdeSql)
            ->cursor() as $ch) {
            $existentes[$this->claveCpromaeExistente(
                $ch->cuentacaja_id,
                $ch->numerocheque,
                $ch->fechapago ? (string) $ch->fechapago : null
            )] = true;
        }

        $stats = ['leidos' => 0, 'creados' => 0, 'existentes' => 0, 'omitidos' => 0];
        foreach (ChequeAnitaSyncSupport::listarCpromaePorEstados($fechaDesdeYmd, $estados) as $fila) {
            $stats['leidos']++;
            try {
                $resultado = $this->importarFilaCpromae($fila, $existentes);
                if ($resultado === 'created') {
                    $stats['creados']++;
                } else {
                    $stats['existentes']++;
                }
            } catch (\Throwable $e) {
                $stats['omitidos']++;
                $this->logSyncOmitida('Cheque sync cpromae: fila omitida', [
                    'cuenta' => $fila->cpro_cuenta ?? null,
                    'nro' => $fila->cpro_nro_cheque ?? null,
                    'fecha' => $fila->cpro_fecha_cheque ?? null,
                    'estado' => $fila->cpro_estado ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    /**
     * @param  mixed  $cuentacajaId
     * @param  mixed  $numeroCheque
     */
    private function claveCpromaeExistente($cuentacajaId, $numeroCheque, ?string $fechaPago): string
    {
        $fecha = $fechaPago ? substr($fechaPago, 0, 10) : '';

        return (string) (int) $cuentacajaId.'|'.(string) $numeroCheque.'|'.$fecha;
    }

    public function sincronizarCtermaeConAnita(bool $soloCartera = false): void
    {
        ini_set('max_execution_time', '600');
        $anios = (int) config('cheque.sync_anios', 5);
        $fechaDesde = ChequeAnitaSyncSupport::fechaDesdeSyncAnios($anios);
        $filas = $soloCartera
            ? ChequeAnitaSyncSupport::listarCtermaeEnCartera($fechaDesde)
            : ChequeAnitaSyncSupport::listarCtermaeTodos($fechaDesde);

        foreach ($filas as $fila) {
            try {
                $this->importarFilaCtermae($fila);
            } catch (\Throwable $e) {
                $this->logSyncOmitida('Cheque sync ctermae: fila omitida', [
                    'nro_interno' => $fila->cter_nro_interno ?? null,
                    'nro' => $fila->cter_nro_cheque ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function logSyncOmitida(string $mensaje, array $ctx): void
    {
        try {
            Log::warning($mensaje, $ctx);
        } catch (\Throwable) {
            // storage/logs no escribible por el usuario CLI: no abortar el sync.
        }
    }

    public function traerRegistroDeAnita($key1, $key2, $key3)
    {
        $apiAnita = new ApiAnita();
        $where = ' WHERE '.$this->keyFieldAnita[0]." = '".$key1."' AND ".
                    $this->keyFieldAnita[1]." = '".$key2."' AND ".
                    $this->keyFieldAnita[2]." = '".$key3."' ";
        $camposBase = '
                    cpro_cuenta,
                    cpro_nro_cheque,
                    cpro_fecha_cheque,
                    cpro_fecha_emision,
                    cpro_importe,
                    cpro_proveedor,
                    cpro_entregado_a,
                    cpro_nro_op,
                    cpro_cod_mon,
                    cpro_cotizacion,
                    cpro_estado,
                    cpro_contrapartida,
                    cpro_fecha_anula,
                    cpro_fl_imprimio,
                    cpro_a_nombre_de,
                    cpro_modelo,
                    cpro_para_dep';
        $camposExtendidos = $camposBase.',
                    cpro_fecha_entrega,
                    cpro_empresa,
                    cpro_negociable,
                    cpro_estado_banco,
                    cpro_sucursal_pago,
                    cpro_tipo_distrib,
                    cpro_nro_e_cheq';

        $dataAnita = null;
        $intentos = EntornoEmpresaSupport::esFerli()
            ? [$camposBase]
            : [$camposExtendidos, $camposBase];
        foreach ($intentos as $campos) {
            $dataAnita = json_decode($apiAnita->apiCall([
                'acc' => 'list',
                'tabla' => $this->tableAnita,
                'sistema' => 'che_ban',
                'campos' => $campos,
                'whereArmado' => $where,
            ]));
            if (is_array($dataAnita) && count($dataAnita) > 0) {
                break;
            }
        }

        if (! is_array($dataAnita) || count($dataAnita) === 0) {
            return;
        }

        $this->importarFilaCpromae($dataAnita[0]);
    }

    /**
     * @param  object  $data
     * @param  array<string, true>|null  $existentes  Mapa mutable clave → true (evita N+1 en sync masivo)
     * @return 'created'|'exists'
     */
    private function importarFilaCpromae($data, ?array &$existentes = null): string
    {
        $estado = null;
        $fechaEmision = null;
        $fechaCheque = null;
        $cuentacaja_id = null;
        $empresa_id = null;
        $proveedor_id = null;
        $estadoChequeBanco_id = null;
        $chequera_id = null;
        $para_dep = null;
        $banco_id = null;
        $negociable = 'N';

        $this->convierteDatosDeAnita(
            $data,
            $estado,
            $fechaEmision,
            $fechaCheque,
            $cuentacaja_id,
            $empresa_id,
            $proveedor_id,
            $estadoChequeBanco_id,
            $chequera_id,
            $para_dep,
            $banco_id,
            $negociable
        );

        if ($empresa_id === null || (int) $empresa_id <= 0) {
            throw new Exception(
                'No se pudo resolver empresa_id para cheque Anita '
                .($data->cpro_nro_cheque ?? '').' cuenta '.($data->cpro_cuenta ?? '')
                .' cpro_empresa='.($data->cpro_empresa ?? '')
            );
        }

        $clave = $this->claveCpromaeExistente(
            $cuentacaja_id,
            $data->cpro_nro_cheque ?? null,
            $fechaCheque
        );
        if ($existentes !== null) {
            if (isset($existentes[$clave])) {
                return 'exists';
            }
        } else {
            $yaExiste = $this->model->newQuery()
                ->where('origen', 'E')
                ->where('numerocheque', $data->cpro_nro_cheque ?? null)
                ->where('cuentacaja_id', $cuentacaja_id)
                ->when($fechaCheque, fn ($q) => $q->whereDate('fechapago', $fechaCheque))
                ->exists();
            if ($yaExiste) {
                return 'exists';
            }
        }

        $fechaEntregaYmd = ChequePropioCpromaeAnitaMapper::ymd((string) ($data->cpro_fecha_entrega ?? ''));
        $fechaEntrega = ($fechaEntregaYmd !== '0' && strlen($fechaEntregaYmd) === 8)
            ? substr($fechaEntregaYmd, 0, 4).'-'.substr($fechaEntregaYmd, 4, 2).'-'.substr($fechaEntregaYmd, 6, 2)
            : null;

        $this->model->create([
            'origen' => 'E',
            'chequera_id' => $chequera_id,
            'caracter' => 'O',
            'para_dep' => $para_dep,
            'negociable' => $negociable,
            'estado' => $estado,
            'fechaemision' => $fechaEmision,
            'fechapago' => $fechaCheque,
            'fecha_entrega' => $fechaEntrega,
            'cuentacaja_id' => $cuentacaja_id,
            'empresa_id' => $empresa_id,
            'caja_id' => null,
            'caja_movimiento_id' => null,
            'numerocheque' => $data->cpro_nro_cheque ?? null,
            'nro_echeq' => trim((string) ($data->cpro_nro_e_cheq ?? '')) ?: null,
            'moneda_id' => (int) ($data->cpro_cod_mon ?? 1) ?: 1,
            'monto' => $data->cpro_importe ?? 0,
            'cotizacion' => ChequePropioCpromaeAnitaMapper::cotizacion((float) ($data->cpro_cotizacion ?? 0)),
            'proveedor_id' => $proveedor_id,
            'cliente_id' => null,
            'tipodocumento_id' => null,
            'numerodocumento' => null,
            'entregado' => $data->cpro_entregado_a ?? null,
            'anombrede' => $data->cpro_a_nombre_de ?? null,
            'estadocheque_banco_id' => $estadoChequeBanco_id,
            'sucursalpago' => (($data->cpro_sucursal_pago ?? '') !== '0') ? ($data->cpro_sucursal_pago ?? null) : null,
            'tipodistribucion' => (($data->cpro_tipo_distrib ?? '') !== '0') ? ($data->cpro_tipo_distrib ?? null) : null,
            'banco_id' => $banco_id,
            'cuentalibradora' => null,
        ]);

        if ($existentes !== null) {
            $existentes[$clave] = true;
        }

        return 'created';
    }

    /**
     * Alta o actualización de un CHT con el estado que tiene ahora en Anita.
     *
     * @return array{cheque: Cheque, ya_existia: bool, estado_conservado: bool}
     */
    public function traerCtermaePorNroInterno(int $nroInterno): array
    {
        if ($nroInterno <= 0) {
            throw new InvalidArgumentException('El número interno tiene que ser mayor a cero.');
        }

        $fila = ChequeAnitaSyncSupport::leerCtermaePorNroInterno($nroInterno);
        if ($fila === null) {
            throw new InvalidArgumentException(
                'No hay un cheque de terceros con interno '.$nroInterno.' en Anita.'
            );
        }

        $previo = $this->findPorNroInternoAnita($nroInterno);
        $estadoConservado = $previo !== null && (int) ($previo->venta_nd_id ?? 0) > 0;
        $cheque = $this->importarFilaCtermae($fila);

        return [
            'cheque' => $cheque,
            'ya_existia' => $previo !== null,
            'estado_conservado' => $estadoConservado,
        ];
    }

    /**
     * @param  object  $data
     */
    private function importarFilaCtermae($data): Cheque
    {
        $nroInterno = (int) preg_replace('/\D/', '', (string) ($data->cter_nro_interno ?? '0'));
        if ($nroInterno <= 0) {
            throw new Exception('cter_nro_interno inválido');
        }

        $codigoCliente = ltrim((string) ($data->cter_cliente ?? ''), '0');
        $cliente = $codigoCliente !== '' ? $this->clienteRepository->findPorCodigo($codigoCliente) : null;

        $codigoProveedor = ltrim((string) ($data->cter_proveedor ?? ''), '0');
        $proveedor = $codigoProveedor !== '' ? $this->proveedorRepository->findPorCodigo($codigoProveedor) : null;

        $codigoBanco = ltrim((string) ($data->cter_cod_banco ?? ''), '0');
        $banco = $codigoBanco !== '' ? $this->bancoRepository->findPorCodigo($codigoBanco) : null;

        $empresaId = ChequeAnitaSyncSupport::resolverEmpresaId(
            $data->cter_empresa ?? null,
            null,
            fn ($codigo) => $this->empresaRepository->findPorCodigo($codigo),
            fn ($id) => $this->empresaRepository->find($id)
        );

        if ($empresaId === null || $empresaId <= 0) {
            throw new Exception(
                'No se pudo resolver empresa_id para CHT nro_interno='.$nroInterno
                .' cter_empresa='.($data->cter_empresa ?? '')
            );
        }

        $attrs = ChequeTerceroCtermaeAnitaMapper::aAtributosErp($data, [
            'empresa_id' => $empresaId,
            'cliente_id' => $cliente?->id,
            'proveedor_id' => $proveedor?->id,
            'banco_id' => $banco?->id,
        ]);

        // Depósito Anita → columnas ERP si existen.
        $fechaDep = ChequeTerceroCtermaeAnitaMapper::fechaAYMD($data->cter_fecha_dep ?? null);
        if ($fechaDep) {
            $attrs['fecha_deposito'] = $fechaDep;
        }
        $nroBoleta = trim((string) ($data->cter_nro_boleta ?? ''));
        if ($nroBoleta !== '' && $nroBoleta !== '0') {
            $attrs['nro_boleta_deposito'] = mb_substr($nroBoleta, 0, 40);
        }

        $existente = $this->model->newQuery()->where('nro_interno_anita', $nroInterno)->first();
        if ($existente) {
            // No pisar vínculos operativos ni ND ya emitida.
            unset($attrs['cobranza_id'], $attrs['pagoproveedor_id'], $attrs['venta_nd_id'], $attrs['fecha_rechazo'], $attrs['motivo_rechazo']);
            if ((int) ($existente->venta_nd_id ?? 0) > 0) {
                unset($attrs['estado']);
            }
            $existente->fill($attrs);
            $existente->save();

            return $existente;
        }

        return $this->model->create($attrs);
    }

    public function findPorNroInternoAnita(int $nroInterno): ?Cheque
    {
        if ($nroInterno <= 0) {
            return null;
        }

        return $this->model->newQuery()->where('nro_interno_anita', $nroInterno)->first();
    }

    public function vincularNroInternoAnita(int $chequeId, int $nroInterno): void
    {
        if ($chequeId <= 0 || $nroInterno <= 0) {
            return;
        }

        $this->model->newQuery()->whereKey($chequeId)->update([
            'nro_interno_anita' => $nroInterno,
        ]);
    }

	public function guardarAnita($request) {
        $apiAnita = new ApiAnita();
        
        // Verifica si fue emitido o recibido
        if ($request['origen'] == '1')
        {

        }
        else
        {
            Self::convierteDatosParaAnita($request, $codigo, $fechaCheque, $fechaEmision, $proveedor, $modelo, 
                                            $caracter, $empresa, $negociable, $estadoBanco, $numeroEcheq,
                                            $estado);

            $data = array( 'tabla' => $this->tableAnita, 'acc' => 'insert',
                'sistema' => 'che_ban',
                'campos' => ' 
                        cpro_cuenta,
                        cpro_nro_cheque,
                        cpro_fecha_cheque,
                        cpro_fecha_emision,
                        cpro_importe,
                        cpro_proveedor,
                        cpro_entregado_a,
                        cpro_nro_op,
                        cpro_cod_mon,
                        cpro_cotizacion,
                        cpro_estado,
                        cpro_contrapartida,
                        cpro_fecha_anula,
                        cpro_fl_imprimio,
                        cpro_a_nombre_de,
                        cpro_modelo,
                        cpro_para_dep',
                        //,
                        //cpro_fecha_entrega,
                        //cpro_empresa,
                        //cpro_negociable,
                        //cpro_estado_banco,
                        //cpro_sucursal_pago,
                        //cpro_tipo_distrib,
                        //cpro_nro_e_cheq
                    //',
                'valores' => " 
                    '".str_pad($codigo, 8, "0", STR_PAD_LEFT)."', 
                    '".$request['numerocheque']."',
                    '".$fechaCheque."',
                    '".$fechaEmision."',
                    '".$request['monto']."',
                    '".str_pad($proveedor, 6, "0", STR_PAD_LEFT)."',
                    '".$request['entregado']."',
                    '0',
                    '".$request['moneda_id']."',
                    '".$request['cotizacion']."',
                    '".$estado."',
                    ' ',
                    '0',
                    ' ',
                    '".$request['anombrede']."',
                    '".$modelo."', 
                    '".$caracter."'"
                    //,
                    //'0',
                    //'".$empresa."',
                    //'".$negociable."',
                    //'".$estadoBanco."',
                    //'".$request['sucursalpago']."',
                    //'".$request['tipodistribucion']."',
                    //.".$numeroEcheq."'"
            );
        }
        $anita = $apiAnita->apiCallEscritura($data);

        return $anita;
	}

	public function actualizarAnita($request, $id) {
        $apiAnita = new ApiAnita();

        // Verifica si fue emitido o recibido
        if ($request['origen'] == '1')
        {

        }
        else
        {        
            Self::convierteDatosParaAnita($request, $codigo, $fechaCheque, $fechaEmision, $proveedor, $modelo, 
                                            $caracter, $empresa, $negociable, $estadoBanco, $numeroEcheq,
                                            $estado);

            $data = array( 'acc' => 'update', 'tabla' => $this->tableAnita, 
                    'sistema' => 'che_ban',
                    'valores' => " 
                            cpro_fecha_cheque               = '".$fechaCheque."',
                            cpro_fecha_emision              = '".$fechaEmision."',
                            cpro_importe                    = '".$request['monto']."',
                            cpro_proveedor                  = '".str_pad($proveedor, 6, "0", STR_PAD_LEFT)."',
                            cpro_entregado_a                = '".$request['entregado']."',
                            cpro_cod_mon                    = '".$request['moneda_id']."',
                            cpro_cotizacion                 = '".$request['cotizacion']."',
                            cpro_estado                     = '".$estado."',
                            cpro_fecha_anula                = '".$fechaAnula."',,
                            cpro_a_nombre_de                = '".$request['anombrede']."',
                            cpro_modelo                     = '".$modelo."',
                            cpro_para_dep                   = '".$caracter."' "
                            //,
                            //cpro_empresa                    = '".$empresa."',
                            //cpro_negociable                 = '".$negociable."',
                            //cpro_estado_banco               = '".$estadoBanco."',
                            //cpro_sucursal_pago              = '".$request['sucursalpago']."',
                            //cpro_tipo_distrib               = '".$request['tipodistribucion']."',
                            //cpro_nro_e_cheq                 = '".$numeroEcheq."' "
                    ,
                    'whereArmado' => " WHERE cpro_cuenta = '".str_pad($codigo, 8, "0", STR_PAD_LEFT)."' AND
                                        cpro_nro_cheque = '".$request['numerocheque']."'");
        }
        $anita = $apiAnita->apiCallEscritura($data);

        return $anita;
	}

	public function eliminarAnita($origen, $cuenta, $numeroCheque) {
        $apiAnita = new ApiAnita();

        if ($origen == '1')
        {

        }
        else
        {
            $data = array( 'acc' => 'delete', 'tabla' => $this->tableAnita, 
                    'sistema' => 'che_ban',
                    'whereArmado' => " WHERE cpro_cuenta = '".str_pad($cuenta, 8, "0", STR_PAD_LEFT)."' AND
                                        cpro_nro_cheque = '".$numeroCheque."'");
        }
        $anita = $apiAnita->apiCallEscritura($data);
        
        return $anita;
	}

    private function convierteDatosDeAnita(
        $data,
        &$estado,
        &$fechaEmision,
        &$fechaCheque,
        &$cuentacaja_id,
        &$empresa_id,
        &$proveedor_id,
        &$estadoChequeBanco_id,
        &$chequera_id,
        &$para_dep = null,
        &$banco_id = null,
        &$negociable = null
    ) {
        $fechaEmision = $this->fechaAnitaAYMD($data->cpro_fecha_emision ?? null);
        $fechaCheque = $this->fechaAnitaAYMD($data->cpro_fecha_cheque ?? null);

        $estadoAnita = (string) ($data->cpro_estado ?? ' ');
        $estado = $estadoAnita !== '' ? $estadoAnita : ' ';

        $para_dep = ChequePropioInstrumentoSupport::paraDep(
            (string) ($data->cpro_para_dep ?? ''),
            ChequePropioInstrumentoSupport::paraDepDefault()
        );

        $negociableIn = strtoupper(trim((string) ($data->cpro_negociable ?? '')));
        $negociable = in_array($negociableIn, ['E', 'N'], true) ? $negociableIn : 'N';

        $codigoCuenta = trim((string) ($data->cpro_cuenta ?? ''));
        $cuentacaja = $codigoCuenta !== ''
            ? $this->cuentacajaRepository->findPorCodigo($codigoCuenta)
            : null;
        $cuentacaja_id = $cuentacaja ? $cuentacaja->id : null;
        $banco_id = $cuentacaja && ! empty($cuentacaja->banco_id) ? (int) $cuentacaja->banco_id : null;

        $codigoModelo = ltrim((string) ($data->cpro_modelo ?? ''), '0');
        $chequera = $codigoModelo !== ''
            ? $this->chequeraRepository->findPorCodigo($codigoModelo)
            : null;
        // Crown: cpro_modelo suele venir 0 → ubicar chequera por cuenta + nro en rango.
        if (! $chequera && $cuentacaja_id && ! empty($data->cpro_nro_cheque)) {
            $chequera = $this->chequeraRepository->findPorCuentaYNumero(
                (int) $cuentacaja_id,
                (int) preg_replace('/\D/', '', (string) $data->cpro_nro_cheque)
            );
        }
        $chequera_id = $chequera ? $chequera->id : null;

        $empresa_id = $this->resolverEmpresaIdDesdeAnita(
            $data->cpro_empresa ?? null,
            $cuentacaja
        );

        $codigoProveedor = ltrim((string) ($data->cpro_proveedor ?? ''), '0');
        $proveedor = $codigoProveedor !== ''
            ? $this->proveedorRepository->findPorCodigo($codigoProveedor)
            : null;
        $proveedor_id = $proveedor ? $proveedor->id : null;

        $codigoEstadoBanco = trim((string) ($data->cpro_estado_banco ?? ''));
        $estadocheque_banco = ($codigoEstadoBanco !== '' && $codigoEstadoBanco !== '0')
            ? Estadocheque_Banco::query()->where('codigoexterno', $codigoEstadoBanco)->first()
            : null;
        $estadoChequeBanco_id = $estadocheque_banco ? $estadocheque_banco->id : null;
    }

    /**
     * @param  mixed  $codigoEmpresaAnita
     * @param  mixed  $cuentacaja
     */
    private function resolverEmpresaIdDesdeAnita($codigoEmpresaAnita, $cuentacaja): ?int
    {
        return ChequeAnitaSyncSupport::resolverEmpresaId(
            $codigoEmpresaAnita,
            $cuentacaja,
            fn ($codigo) => $this->empresaRepository->findPorCodigo($codigo),
            fn ($id) => $this->empresaRepository->find($id)
        );
    }

    private function fechaAnitaAYMD($valor): ?string
    {
        $ymd = ChequePropioCpromaeAnitaMapper::ymd((string) ($valor ?? ''));
        if ($ymd === '0' || strlen($ymd) !== 8) {
            return null;
        }

        return substr($ymd, 0, 4).'-'.substr($ymd, 4, 2).'-'.substr($ymd, 6, 2);
    }

    private function convierteDatosParaAnita($data, &$codigo, &$fechaCheque, &$fechaEmision, &$proveedor, &$modelo, 
                                        &$caracter, &$empresa, &$negociable, &$estadoBanco, &$numeroEcheq,
                                        &$estado)
    {
        $cuentacaja = $this->cuentacajaRepository->find($data['cuentacaja_id']);
        if ($cuentacaja)
            $codigo = $cuentacaja->codigo;
        else
            $codigo = null;

        $fechaEmision = date('Ymd', $data['fechaemision']);
        $fechaCheque = date('Ymd', $data['fechacheque']);

        $proveedor = $this->proveedorRepository->find($data['proveedor_id']);
        if ($proveedor)
            $proveedor = $proveedor->codigo;
        else
            $proveedor = null;

        $caracter = ($data['caracter'] == 'N' ? 'S' : 'N');

        $empresa = $this->empresaRepository->find($data['empresa_id']);
        if ($empresa)
            $empresa = $empresa->codigo;
        else
            $empresa = null;

        $chequera = $this->chequeraRepository->find($data['chequera_id']);
        if ($chequera)
        {
            $modelo = $chequera->codigo;
            $tipoChequera = $chequera->tipochequera;
        }
        else
        {
            $modelo = null;
            $tipoChequera = null;
        }
        if ($tipoChequera == 'E')
            $caracter = 'E';
        else
            $caracter = ($data['caracter'] == 'N' ? 'S' : 'N');

        switch($tipoChequera)
        {
        case 'F': // Fisica
            $negociable = 'N';
            break;
        case 'E': // Electronica
            $negociable = 'E';
            break;
        }

        $estadocheque_banco = $this->estadocheque_bancoRepository->find($data['estadocheque_banco_id']);

        if ($estadocheque_banco)
            $estadoBanco = $estadocheque_banco->codigoexterno;
        else
            $estadoBanco = null;

        $numeroEcheq = '';
        if ($negociable == 'E')
            $numeroEcheq = $data['numerocheque'];

        switch($data['estado'])
        {
        case 'DIFERIDO':
            $estado = ' ';
            break;
        case 'DEBITADO':
            $estado = '*';
            break;
        case 'CIERRE':
            $estado = 'C';
            break;
        case 'ANULADO':
            $estado = 'A';
            break;
        case 'RECHAZADO':
            $estado = 'R';
            break;
        case 'NO_PRESENTADO':
            $estado = 'N';
            break;
        }
    }
}
