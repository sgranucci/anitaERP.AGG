<?php

namespace App\Repositories\Contable;

use App\Models\Contable\Asiento_Movimiento;
use App\Support\Contable\AsientoBalanceSupport;
use App\Support\Numerico\NumeroDecimalLocalSupport;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Auth;
use InvalidArgumentException;

class Asiento_MovimientoRepository implements Asiento_MovimientoRepositoryInterface
{
    protected $model;

    /**
     * Fila de la grilla (índice de `cuentacontable_ids[]`) → id de asiento_movimiento
     * de la última grabación. Lo usa el I/E para atar cada fila a su factura.
     *
     * @var array<int, int>
     */
    private array $filasPorIndice = [];

    /**
     * @return array<int, int>
     */
    public function filasPorIndice(): array
    {
        return $this->filasPorIndice;
    }

    /**
     * PostRepository constructor.
     *
     * @param Post $post
     */
    public function __construct(Asiento_Movimiento $asiento_movimiento)
    {
        $this->model = $asiento_movimiento;
    }

    public function create(array $data, $id)
    {
		return self::guardarAsiento_Movimiento($data, 'create', $id);
    }

	public function createUnique(array $data)
	{
		if (array_key_exists('centrocosto_id', $data)) {
			$data['centrocosto_id'] = $this->normalizarCentrocostoId($data['centrocosto_id']);
		}

		return $this->model->create($data);
	}

    public function update(array $data, $id)
    {
		return self::guardarAsiento_Movimiento($data, 'update', $id);
    }

    public function delete($asiento_id, $codigo)
    {
        $eliminados = 0;
        foreach ($this->model->where('asiento_id', $asiento_id)->get() as $movimiento) {
            $movimiento->delete();
            $eliminados++;
        }

        return $eliminados;
    }

    public function find($id)
    {
        if (null == $asiento_movimiento = $this->model->find($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $asiento_movimiento;
    }

	public function leeAsientoMovimiento($asiento_id)
	{
		$asiento_movimiento = $this->model->where('asiento_id', $asiento_id)->get();

		return $asiento_movimiento;
	}
	
    public function findOrFail($id)
    {
        if (null == $asiento_movimiento = $this->model->findOrFail($id)) {
            throw new ModelNotFoundException("Registro no encontrado");
        }

        return $asiento_movimiento;
    }

	/**
	 * Conserva factura y OC originales del renglón al grabar el formulario.
	 *
	 * @param  array<string, mixed>  $data
	 * @return array<string, mixed>
	 */
	private function documentoLineaDesdeRequest(array $data, int $i): array
	{
		if (! Schema::hasColumn('asiento_movimiento', 'anita_nro')) {
			return [];
		}
		if (! array_key_exists('mov_anita_nro', $data)
			&& ! array_key_exists('mov_nro_ordencompra', $data)
			&& ! array_key_exists('comprobante_linea', $data)
			&& ! array_key_exists('ordencompra_linea', $data)) {
			return [];
		}

		$doc = \App\Support\Contable\AsientoLineaDocumentoTextoSupport::desdeRequest($data, $i);

		return [
			'anita_tipo' => $doc['anita_tipo'],
			'anita_letra' => $doc['anita_letra'],
			'anita_sucursal' => $doc['anita_sucursal'],
			'anita_nro' => $doc['anita_nro'],
			'nro_ordencompra' => $doc['nro_ordencompra'],
		];
	}

	/**
	 * Presupuesto carga imputaciones de un solo lado. El resto de los tipos
	 * tiene que cerrar en pesos antes de grabar, venga de la pantalla, de un
	 * Excel o de un proceso.
	 */
	private function exigeBalance(int $asientoId): bool
	{
		if ($asientoId <= 0) {
			return true;
		}

		$nombre = DB::table('asiento as a')
			->join('tipoasiento as t', 't.id', '=', 'a.tipoasiento_id')
			->where('a.id', $asientoId)
			->value('t.nombre');

		return mb_strtolower(trim((string) $nombre)) !== 'presupuesto';
	}

	private function normalizarCentrocostoId($centrocostoId)
	{
		if ($centrocostoId === null || $centrocostoId === '' || $centrocostoId === 0 || $centrocostoId === '0') {
			return null;
		}

		return $centrocostoId;
	}

	private function normalizarChequeId(mixed $chequeId): ?int
	{
		$id = (int) ($chequeId ?? 0);

		return $id > 0 ? $id : null;
	}

	private function guardarAsiento_Movimiento($data, $funcion, $id = null)
	{
		if (is_array($data) && array_key_exists('cuentacontable_ids', $data) && $this->exigeBalance((int) $id)) {
			AsientoBalanceSupport::assertNetoEnPesosDesdePayload($data);
		}

		// En create, si todas las líneas se omiten (monto ~0 / sin cuenta), no se asignaba
		// y el return disparaba "Undefined variable $asiento_movimiento".
		$asiento_movimiento = null;
		$this->filasPorIndice = [];

		// La grilla del I/E manda la referencia de factura de cada fila. Al reescribir por
		// posición, el vínculo anterior de la fila no vale: se limpia y se vuelve a atar.
		$limpiaVinculoFactura = is_array($data) && array_key_exists('comprobante_refs', $data);

		if ($funcion == 'update')
		{
			// Trae todos los id
        	$asiento_movimiento = $this->model->where('asiento_id', $id)->get()->pluck('id')->toArray();
			$q_asiento_movimiento = count($asiento_movimiento);
		}

		// Graba cuentas contables
		if (isset($data))
		{
			$cuentacontable_ids = $data['cuentacontable_ids'] ?? [];
			$centrocosto_ids = $data['centrocosto_ids'] ?? [];
			$centrocosto_ids_previo = $data['centrocosto_id_previo'] ?? [];
			$moneda_ids = $data['moneda_ids'] ?? [];
			$debes = $data['debes'] ?? [];
			$haberes = $data['haberes'] ?? [];
			$cotizaciones = $data['cotizaciones'] ?? [];
			$observaciones = $data['observaciones'] ?? [];
			$chequeIds = $data['cheque_ids'] ?? [];
			$persisteCheque = Schema::hasColumn('asiento_movimiento', 'cheque_id');

			if ($funcion == 'update')
			{
				$_id = $asiento_movimiento;

				// Borra los que sobran
				if ($q_asiento_movimiento > count($cuentacontable_ids))
				{
					for ($d = count($cuentacontable_ids); $d < $q_asiento_movimiento; $d++)
						$this->model->find($_id[$d])->delete();
				}

				// Actualiza los que ya existian
				for ($i = 0; $i < $q_asiento_movimiento && $i < count($cuentacontable_ids); $i++)
				{
					if ($i < count($cuentacontable_ids))
					{
						$monto = 0;
						$debeLin = NumeroDecimalLocalSupport::aFloat($debes[$i] ?? null);
						$haberLin = NumeroDecimalLocalSupport::aFloat($haberes[$i] ?? null);
						if ($debeLin > 0 && $haberLin > 0) {
							throw new InvalidArgumentException(
								AsientoBalanceSupport::mensajeLineasConDebeYHaber([$i], 'asiento')
							);
						}
						if ($debeLin != 0)
							$monto = $debeLin;

						if ($haberLin != 0)
							$monto = -$haberLin;

						$ccId = $centrocosto_ids[$i] ?? $centrocosto_ids_previo[$i] ?? 0;

						$vinculoFactura = $limpiaVinculoFactura
							? [
								'comprobante_proveedor_id' => null,
								'comprobante_proveedor_concepto_id' => null,
								'concepto_ivacompra_id' => null,
							]
							: [];

						$payloadUpdate = [
									"asiento_id" => $id,
									"cuentacontable_id" => $cuentacontable_ids[$i],
									"centrocosto_id" => $this->normalizarCentrocostoId($ccId),
									"moneda_id" => $moneda_ids[$i] ?? null,
									"monto" => $monto,
									"cotizacion" => NumeroDecimalLocalSupport::aFloat($cotizaciones[$i] ?? 0),
									"observacion" => $observaciones[$i] ?? ''
						];
						if ($persisteCheque) {
							$payloadUpdate['cheque_id'] = $this->normalizarChequeId($chequeIds[$i] ?? null);
						}
						$asiento_movimiento = $this->model->findOrFail($_id[$i])->update(array_merge(
									$payloadUpdate,
									$this->documentoLineaDesdeRequest($data, $i),
									$vinculoFactura
						));
						$this->filasPorIndice[$i] = (int) $_id[$i];
					}
				}
				if ($q_asiento_movimiento > count($cuentacontable_ids))
					$i = $d; 
			}
			else
				$i = 0;

			for ($i_movimiento = $i; $i_movimiento < count($cuentacontable_ids); $i_movimiento++)
			{
				//* Valida si se cargo una exclusion
				if ($cuentacontable_ids[$i_movimiento] != '') 
				{
					$monto = 0;
					$debeLin = NumeroDecimalLocalSupport::aFloat($debes[$i_movimiento] ?? null);
					$haberLin = NumeroDecimalLocalSupport::aFloat($haberes[$i_movimiento] ?? null);
					if ($debeLin > 0 && $haberLin > 0) {
						throw new InvalidArgumentException(
							AsientoBalanceSupport::mensajeLineasConDebeYHaber([$i_movimiento], 'asiento')
						);
					}
					if ($debeLin != 0)
						$monto = $debeLin;

					if ($haberLin != 0)
						$monto = -$haberLin;

					if (abs($monto) <= 0.0001 && empty($data['conservar_sin_importe'])) {
						continue;
					}

					$ccId = $centrocosto_ids[$i_movimiento] ?? $centrocosto_ids_previo[$i_movimiento] ?? 0;

					$payloadCreate = [
									"asiento_id" => $id,
									"cuentacontable_id" => $cuentacontable_ids[$i_movimiento],
									"centrocosto_id" => $this->normalizarCentrocostoId($ccId),
									"moneda_id" => $moneda_ids[$i_movimiento] ?? null,
									"monto" => $monto,
									"cotizacion" => NumeroDecimalLocalSupport::aFloat($cotizaciones[$i_movimiento] ?? 0),
									"observacion" => $observaciones[$i_movimiento] ?? ''
					];
					if ($persisteCheque) {
						$payloadCreate['cheque_id'] = $this->normalizarChequeId($chequeIds[$i_movimiento] ?? null);
					}
					$asiento_movimiento = $this->model->create(array_merge(
									$payloadCreate,
									$this->documentoLineaDesdeRequest($data, $i_movimiento)
					));
					$this->filasPorIndice[$i_movimiento] = (int) $asiento_movimiento->id;
				}
			}
		}
		else
		{
			foreach ($this->model->where('asiento_id', $id)->get() as $movimiento) {
				$movimiento->delete();
			}
		}

		return $asiento_movimiento;
	}
}
