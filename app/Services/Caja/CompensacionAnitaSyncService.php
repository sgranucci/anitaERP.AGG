<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\ApiAnita;
use App\Models\Caja\Compensacion;
use App\Models\Ventas\Cliente_Cuentacorriente_Aplicacion;
use App\Models\Compras\Proveedor_Cuentacorriente_Aplicacion;
use App\Services\Compras\ProveedorCuentacorrienteAplicacionAnitaSyncService;
use App\Services\Ventas\ClienteCuentacorrienteAplicacionAnitaSyncService;
use App\Support\Caja\CompensacionAnitaMapper;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportClaveSupport;
use App\Support\Ventas\AnitaImport\ClienteCuentacorrienteAnitaImportFormatoSupport;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Espejo ERP → Anita de una CMP: climov/promov tipo CMP + aplmov/aplmovp.
 * Política D5 (default): el ERP queda posteado; Anita reintenta (cola) si falla.
 * Si `compensacion_config.anita_rollback_duro` está activo, CompensacionService
 * deshace el posteo ERP cuando el sync queda en ERROR.
 */
final class CompensacionAnitaSyncService
{
    public const ESTADO_NA = 'NA';

    public const ESTADO_PENDIENTE = 'PENDIENTE';

    public const ESTADO_OK = 'OK';

    public const ESTADO_ERROR = 'ERROR';

    public function __construct(
        private readonly ClienteCuentacorrienteAplicacionAnitaSyncService $clienteSync,
        private readonly ProveedorCuentacorrienteAplicacionAnitaSyncService $proveedorSync,
    ) {
    }

    /**
     * Tras commit del posteo ERP: intenta Anita; si falla marca PENDIENTE/ERROR.
     */
    public function sincronizarDespuesPosteo(Compensacion $cmp): Compensacion
    {
        $cmp = Compensacion::query()->findOrFail($cmp->id);
        if ($cmp->estado !== Compensacion::ESTADO_POSTEADA) {
            return $cmp;
        }

        return $this->ejecutarSync($cmp);
    }

    /**
     * Antes de borrar aplicaciones ERP: deshace Anita (best effort).
     */
    public function revertirAntesDeDeshacer(Compensacion $cmp): void
    {
        try {
            $this->revertirAnita($cmp);
            $cmp->anita_estado = self::ESTADO_OK;
            $cmp->anita_ultimo_error = null;
            $cmp->save();
        } catch (Throwable $e) {
            Log::warning('compensacion.anita.revertir_fallo', [
                'compensacion_id' => $cmp->id,
                'mensaje' => $e->getMessage(),
            ]);
            $cmp->anita_estado = self::ESTADO_PENDIENTE;
            $cmp->anita_ultimo_error = 'Reverso Anita: '.$e->getMessage();
            $cmp->anita_intentos = (int) $cmp->anita_intentos + 1;
            $cmp->save();
        }
    }

    public function reintentarPendientes(int $limite = 50): int
    {
        $ok = 0;
        $filas = Compensacion::query()
            ->where('estado', Compensacion::ESTADO_POSTEADA)
            ->whereIn('anita_estado', [self::ESTADO_PENDIENTE, self::ESTADO_ERROR])
            ->orderBy('id')
            ->limit(max(1, $limite))
            ->get();

        foreach ($filas as $cmp) {
            $cfg = CompensacionConfigSupport::configParaEmpresa((int) $cmp->empresa_id);
            $max = max(1, (int) $cfg->anita_reintentos_max);
            if ((int) $cmp->anita_intentos >= $max) {
                continue;
            }
            try {
                $this->ejecutarSync($cmp);
                if ($cmp->fresh()->anita_estado === self::ESTADO_OK) {
                    $ok++;
                }
            } catch (Throwable $e) {
                Log::warning('compensacion.anita.reintento_fallo', [
                    'compensacion_id' => $cmp->id,
                    'mensaje' => $e->getMessage(),
                ]);
            }
        }

        return $ok;
    }

    private function ejecutarSync(Compensacion $cmp): Compensacion
    {
        $cmp->anita_intentos = (int) $cmp->anita_intentos + 1;
        $cmp->anita_estado = self::ESTADO_PENDIENTE;
        $cmp->save();

        try {
            $this->sincronizarAnita($cmp);
            $cmp->anita_estado = self::ESTADO_OK;
            $cmp->anita_ultimo_error = null;
            $cmp->save();
        } catch (Throwable $e) {
            $cmp->anita_estado = self::ESTADO_ERROR;
            $cmp->anita_ultimo_error = mb_substr($e->getMessage(), 0, 2000);
            $cmp->save();
            Log::warning('compensacion.anita.sync_fallo', [
                'compensacion_id' => $cmp->id,
                'intentos' => $cmp->anita_intentos,
                'mensaje' => $e->getMessage(),
            ]);
        }

        return $cmp->fresh();
    }

    private function sincronizarAnita(Compensacion $cmp): void
    {
        $cmp->loadMissing([
            'cliente',
            'proveedor',
            'moneda',
            'empresa',
            'lineasCliente',
            'lineasProveedor',
        ]);

        $fecha = $cmp->fecha?->format('Y-m-d') ?? now()->toDateString();
        $fechaYmd = (string) ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($fecha);
        if ($fechaYmd === '' || $fechaYmd === '0') {
            throw new RuntimeException('CMP sin fecha válida para Anita.');
        }

        $importe = abs((float) $cmp->importe_compensado);
        $ladoCli = CompensacionAnitaMapper::ladoCliente($cmp);
        $ladoProv = CompensacionAnitaMapper::ladoProveedor($cmp);

        $this->asegurarClimovCmp($ladoCli, $importe, $fechaYmd);
        $this->asegurarPromovCmp($ladoProv, $importe, $fechaYmd);

        $idsCli = $cmp->lineasCliente
            ->pluck('cliente_cuentacorriente_aplicacion_id')
            ->filter(fn ($id) => (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        if ($idsCli !== []) {
            $this->clienteSync->syncPorIdsAplicacion($idsCli);
        }

        $idsProv = $cmp->lineasProveedor
            ->pluck('proveedor_cuentacorriente_aplicacion_id')
            ->filter(fn ($id) => (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
        if ($idsProv !== []) {
            $this->proveedorSync->syncPorIdsAplicacion($idsProv);
        }
    }

    private function revertirAnita(Compensacion $cmp): void
    {
        $cmp->loadMissing(['lineasCliente', 'lineasProveedor', 'cliente', 'proveedor', 'moneda', 'empresa']);
        $fecha = $cmp->fecha?->format('Y-m-d') ?? now()->toDateString();
        $fechaYmd = (string) ClienteCuentacorrienteAnitaImportClaveSupport::fechaAnitaDesdeIso($fecha);

        foreach ($cmp->lineasCliente as $linea) {
            $aplId = (int) ($linea->cliente_cuentacorriente_aplicacion_id ?? 0);
            if ($aplId <= 0) {
                continue;
            }
            $apl = Cliente_Cuentacorriente_Aplicacion::query()->find($aplId);
            if ($apl === null) {
                continue;
            }
            try {
                $snap = $this->clienteSync->snapshotDesdeAplicacion($apl);
                $this->clienteSync->revertir($snap);
            } catch (Throwable $e) {
                Log::warning('compensacion.anita.revertir_aplmov', [
                    'apl_id' => $aplId,
                    'mensaje' => $e->getMessage(),
                ]);
            }
        }

        foreach ($cmp->lineasProveedor as $linea) {
            $aplId = (int) ($linea->proveedor_cuentacorriente_aplicacion_id ?? 0);
            if ($aplId <= 0) {
                continue;
            }
            $apl = Proveedor_Cuentacorriente_Aplicacion::query()->find($aplId);
            if ($apl === null) {
                continue;
            }
            try {
                $snap = $this->proveedorSync->snapshotDesdeAplicacion($apl);
                $this->proveedorSync->revertir($snap);
            } catch (Throwable $e) {
                Log::warning('compensacion.anita.revertir_aplmovp', [
                    'apl_id' => $aplId,
                    'mensaje' => $e->getMessage(),
                ]);
            }
        }

        $ladoCli = CompensacionAnitaMapper::ladoCliente($cmp);
        $ladoProv = CompensacionAnitaMapper::ladoProveedor($cmp);
        $this->borrarClimovCmp($ladoCli);
        $this->borrarPromovCmp($ladoProv);
        unset($fechaYmd);
    }

    /**
     * @param  array{tipo:string,letra:string,sucursal:int,numero:int,empresa:int,cliente:string,cod_mon:string,cotizacion:float}  $lado
     */
    private function asegurarClimovCmp(array $lado, float $monto, string $fechaYmd): void
    {
        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        if ($this->existeClimov($lado, $perfil['climov_tiene_empresa'])) {
            return;
        }
        $payload = CompensacionAnitaMapper::payloadClimovCabecera($lado, $monto, $fechaYmd);
        (new ApiAnita)->apiCallEscritura([
            'acc' => 'insert',
            'tabla' => $perfil['tabla_climov'],
            'sistema' => $perfil['sistema'],
            'campos' => $payload['campos'],
            'valores' => $payload['valores'],
        ], 'climov CMP '.$lado['numero']);
    }

    /**
     * @param  array{proveedor:string,tipo:string,letra:string,sucursal:int,numero:int,nro_interno:int,nro_cuota:int,empresa:int,cod_mon:string,cotizacion:float}  $lado
     */
    private function asegurarPromovCmp(array $lado, float $monto, string $fechaYmd): void
    {
        $tabla = (string) config('proveedor_cuentacorriente_anita.tabla_promov', 'promov');
        $sistema = (string) config('comprobante_proveedor.anita_sistema_compras', 'compras');
        if ($this->existePromov($lado, $tabla, $sistema)) {
            return;
        }
        $payload = CompensacionAnitaMapper::payloadPromovCabecera($lado, $monto, $fechaYmd);
        (new ApiAnita)->apiCallEscritura([
            'acc' => 'insert',
            'tabla' => $tabla,
            'sistema' => $sistema,
            'campos' => $payload['campos'],
            'valores' => $payload['valores'],
        ], 'promov CMP '.$lado['numero']);
    }

    /**
     * @param  array{tipo:string,letra:string,sucursal:int,numero:int,empresa?:int}  $lado
     */
    private function existeClimov(array $lado, bool $conEmpresa): bool
    {
        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        $parsed = ApiAnita::parsearRespuestaLista((new ApiAnita)->apiCall([
            'acc' => 'list',
            'sistema' => $perfil['sistema'],
            'tabla' => $perfil['tabla_climov'],
            'campos' => 'cliv_nro',
            'whereArmado' => CompensacionAnitaMapper::whereClimov($lado, $conEmpresa),
        ]));
        if ($parsed['error_lectura'] !== null) {
            throw new RuntimeException('Anita climov CMP: '.$parsed['error_lectura']);
        }

        return $parsed['filas'] !== [];
    }

    /**
     * @param  array{proveedor:string,tipo:string,letra:string,sucursal:int,numero:int}  $lado
     */
    private function existePromov(array $lado, string $tabla, ?string $sistema = null): bool
    {
        $sistema = $sistema ?? (string) config('comprobante_proveedor.anita_sistema_compras', 'compras');
        $parsed = ApiAnita::parsearRespuestaLista((new ApiAnita)->apiCall([
            'acc' => 'list',
            'sistema' => $sistema,
            'tabla' => $tabla,
            'campos' => 'prov_nro',
            'whereArmado' => CompensacionAnitaMapper::wherePromov($lado),
        ]));
        if ($parsed['error_lectura'] !== null) {
            throw new RuntimeException('Anita promov CMP: '.$parsed['error_lectura']);
        }

        return $parsed['filas'] !== [];
    }

    /**
     * @param  array{tipo:string,letra:string,sucursal:int,numero:int,empresa?:int}  $lado
     */
    private function borrarClimovCmp(array $lado): void
    {
        $perfil = ClienteCuentacorrienteAnitaImportFormatoSupport::perfil();
        if (! $this->existeClimov($lado, $perfil['climov_tiene_empresa'])) {
            return;
        }
        (new ApiAnita)->apiCallEscritura([
            'acc' => 'delete',
            'tabla' => $perfil['tabla_climov'],
            'sistema' => $perfil['sistema'],
            'whereArmado' => CompensacionAnitaMapper::whereClimov($lado, $perfil['climov_tiene_empresa']),
        ], 'climov delete CMP '.$lado['numero']);
    }

    /**
     * @param  array{proveedor:string,tipo:string,letra:string,sucursal:int,numero:int}  $lado
     */
    private function borrarPromovCmp(array $lado): void
    {
        $tabla = (string) config('proveedor_cuentacorriente_anita.tabla_promov', 'promov');
        $sistema = (string) config('comprobante_proveedor.anita_sistema_compras', 'compras');
        if (! $this->existePromov($lado, $tabla, $sistema)) {
            return;
        }
        (new ApiAnita)->apiCallEscritura([
            'acc' => 'delete',
            'tabla' => $tabla,
            'sistema' => $sistema,
            'whereArmado' => CompensacionAnitaMapper::wherePromov($lado),
        ], 'promov delete CMP '.$lado['numero']);
    }
}
