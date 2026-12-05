<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Models\Caja\CompensacionAcuerdo;
use App\Models\Caja\CompensacionAcuerdoArchivo;
use App\Models\Caja\CompensacionVinculo;
use App\Support\Caja\CompensacionCuitVinculoSupport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class CompensacionVinculoService
{
    /**
     * @param  array{empresa_id:int,cliente_id:int,proveedor_id:int,activo?:bool,observaciones?:?string}  $data
     */
    public function crearVinculo(array $data): CompensacionVinculo
    {
        $empresaId = (int) $data['empresa_id'];
        $clienteId = (int) $data['cliente_id'];
        $proveedorId = (int) $data['proveedor_id'];
        if ($empresaId <= 0 || $clienteId <= 0 || $proveedorId <= 0) {
            throw new RuntimeException('Empresa, cliente y proveedor son obligatorios.');
        }

        $existente = CompensacionVinculo::query()
            ->where('empresa_id', $empresaId)
            ->where('cliente_id', $clienteId)
            ->where('proveedor_id', $proveedorId)
            ->first();
        if ($existente) {
            throw new RuntimeException('Ya existe ese vínculo en la empresa.');
        }

        return CompensacionVinculo::query()->create([
            'empresa_id' => $empresaId,
            'cliente_id' => $clienteId,
            'proveedor_id' => $proveedorId,
            'activo' => (bool) ($data['activo'] ?? true),
            'observaciones' => $data['observaciones'] ?? null,
        ]);
    }

    /**
     * @param  array{activo?:bool,observaciones?:?string}  $data
     */
    public function actualizarVinculo(CompensacionVinculo $vinculo, array $data): CompensacionVinculo
    {
        $vinculo->fill([
            'activo' => array_key_exists('activo', $data) ? (bool) $data['activo'] : $vinculo->activo,
            'observaciones' => array_key_exists('observaciones', $data) ? $data['observaciones'] : $vinculo->observaciones,
        ]);
        $vinculo->save();

        return $vinculo;
    }

    /**
     * @param  array{vigente_desde:string,vigente_hasta?:?string,observaciones?:?string,permite_no_vencidas?:?bool}  $data
     * @param  list<UploadedFile>  $archivos
     */
    public function crearAcuerdoBorrador(CompensacionVinculo $vinculo, array $data, array $archivos = []): CompensacionAcuerdo
    {
        return DB::transaction(function () use ($vinculo, $data, $archivos) {
            $acuerdo = CompensacionAcuerdo::query()->create([
                'vinculo_id' => $vinculo->id,
                'empresa_id' => $vinculo->empresa_id,
                'estado' => CompensacionAcuerdo::ESTADO_BORRADOR,
                'vigente_desde' => $data['vigente_desde'],
                'vigente_hasta' => $data['vigente_hasta'] ?? null,
                'permite_no_vencidas' => $data['permite_no_vencidas'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
                'usuario_alta_id' => Auth::id(),
            ]);
            $this->guardarArchivos($acuerdo, $archivos);

            return $acuerdo->fresh(['archivos']);
        });
    }

    /**
     * Activa el acuerdo: exige al menos un PDF/archivo adjunto.
     */
    public function activarAcuerdo(CompensacionAcuerdo $acuerdo): CompensacionAcuerdo
    {
        if ($acuerdo->estado === CompensacionAcuerdo::ESTADO_ACTIVO) {
            return $acuerdo;
        }
        if ($acuerdo->archivos()->count() < 1) {
            throw new RuntimeException('Para activar el acuerdo hay que adjuntar el PDF del acuerdo.');
        }

        $acuerdo->estado = CompensacionAcuerdo::ESTADO_ACTIVO;
        $acuerdo->usuario_activa_id = Auth::id();
        $acuerdo->activado_en = now();
        $acuerdo->save();

        return $acuerdo;
    }

    public function suspenderAcuerdo(CompensacionAcuerdo $acuerdo): CompensacionAcuerdo
    {
        $acuerdo->estado = CompensacionAcuerdo::ESTADO_SUSPENDIDO;
        $acuerdo->save();

        return $acuerdo;
    }

    /**
     * @param  list<UploadedFile>  $archivos
     */
    public function guardarArchivos(CompensacionAcuerdo $acuerdo, array $archivos): void
    {
        foreach ($archivos as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName()) ?: 'archivo';
            $file->storeAs('public/archivos/compensacion_acuerdo/'.$acuerdo->id, $safe);
            CompensacionAcuerdoArchivo::query()->create([
                'acuerdo_id' => $acuerdo->id,
                'nombrearchivo' => $safe,
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ]);
        }
    }

    /**
     * @param  list<string>  $nombresConservar
     */
    public function sincronizarArchivosConservados(CompensacionAcuerdo $acuerdo, array $nombresConservar): void
    {
        $acuerdo->archivos()->get()->each(function (CompensacionAcuerdoArchivo $arch) use ($nombresConservar) {
            if (in_array($arch->nombrearchivo, $nombresConservar, true)) {
                return;
            }
            Storage::delete($arch->storagePath());
            $arch->delete();
        });
    }

    public function cuitCoincideWarning(int $clienteId, int $proveedorId): ?string
    {
        $c = CompensacionCuitVinculoSupport::cuitCliente($clienteId);
        $p = CompensacionCuitVinculoSupport::cuitProveedor($proveedorId);
        if ($c === '' || $p === '') {
            return 'Cliente o proveedor sin CUIT; el vínculo se permite con confirmación.';
        }
        if ($c !== $p) {
            return 'Los CUIT no coinciden (cliente '.$c.' / proveedor '.$p.'). Se permite con confirmación.';
        }

        return null;
    }
}
