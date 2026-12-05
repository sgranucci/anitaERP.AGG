<?php

declare(strict_types=1);

namespace App\Services\Caja;

use App\Models\Caja\Compensacion;
use App\Models\Configuracion\Arbolaprobacion;
use App\Models\Configuracion\Arbolaprobacion_Movimiento;
use App\Repositories\Configuracion\Arbolaprobacion_MovimientoRepositoryInterface;
use App\Support\Caja\CompensacionConfigSupport;
use App\Support\Configuracion\ArbolAprobacionEnlaceSupport;
use App\Support\Database\EloquentAuditDeleteSupport;
use App\Support\Seguridad\UsuarioOperativoSupport;
use Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Árbol CP: firmantes desde compensacion_firmante (config módulo), no ABM global de niveles.
 * Contenedor: Arbolaprobacion shell por empresa (igual que SP).
 */
final class CompensacionArbolIntegracionService
{
    public const TIPO_COMPROBANTE = 'CP';

    public function __construct(
        private readonly Arbolaprobacion_MovimientoRepositoryInterface $arbolaprobacionMovimientoRepository,
    ) {
    }

    public function nombreTipoArbol(): string
    {
        $idx = array_search(self::TIPO_COMPROBANTE, array_column(Arbolaprobacion::$enumTipoArbol, 'valor'), true);
        if ($idx === false) {
            return 'Compensación cliente-proveedor';
        }

        return (string) Arbolaprobacion::$enumTipoArbol[$idx]['nombre'];
    }

    public function findPorCompensacion(int $compensacionId)
    {
        return Arbolaprobacion_Movimiento::query()
            ->where('compensacion_id', $compensacionId)
            ->orderBy('nivel')
            ->orderBy('id')
            ->with(['enviousuarios', 'destinatariousuarios'])
            ->get();
    }

    public function dispararAlEnviarAprobacion(int $compensacionId): int
    {
        EloquentAuditDeleteSupport::each(
            Arbolaprobacion_Movimiento::query()->where('compensacion_id', $compensacionId)
        );

        return app(\App\Services\Configuracion\ArbolaprobacionService::class)
            ->procesaArbolaprobacion(self::TIPO_COMPROBANTE, $compensacionId, 'insert');
    }

    /**
     * @return int nivel creado, -1 si árbol completo (posteó), 0 si no pudo
     */
    public function procesaArbol(
        int $comprobanteId,
        string $operacion,
        callable $leeAprobacionComprobante,
        callable $buscaProximoNivel,
        callable $enviaCorreo,
    ): int {
        unset($buscaProximoNivel, $operacion);

        $cmp = Compensacion::query()
            ->with([
                'cliente:id,codigo,nombre',
                'proveedor:id,codigo,nombre',
                'moneda:id,abreviatura',
                'empresa:id,nombre',
            ])
            ->find($comprobanteId);
        if ($cmp === null) {
            return 0;
        }
        if (! in_array($cmp->estado, [Compensacion::ESTADO_A_APROBAR, Compensacion::ESTADO_BORRADOR], true)) {
            return $cmp->estado === Compensacion::ESTADO_POSTEADA ? -1 : 0;
        }

        $firmantes = CompensacionConfigSupport::firmantesActivos((int) $cmp->empresa_id);
        $niveles = $this->nivelesDesdeFirmantes($firmantes);
        if ($niveles === []) {
            return 0;
        }

        $tipoarbol = $this->nombreTipoArbol();
        $arbolShell = $this->asegurarArbolShell((int) $cmp->empresa_id);
        $fecha = $cmp->fecha?->format('Y-m-d') ?? now()->toDateString();

        while (true) {
            $cmp->refresh();
            if ($cmp->estado === Compensacion::ESTADO_POSTEADA) {
                return -1;
            }
            if (! in_array($cmp->estado, [Compensacion::ESTADO_A_APROBAR, Compensacion::ESTADO_BORRADOR], true)) {
                return 0;
            }

            $estadoAprobacionActual = $leeAprobacionComprobante($tipoarbol, $comprobanteId);
            $nivelActual = (int) ($estadoAprobacionActual['nivelactual'] ?? 0);
            $proximo = $this->proximoNivel($niveles, $nivelActual);

            if ($proximo === null) {
                $this->finalizaTrasArbolCompleto($comprobanteId);

                return -1;
            }

            $nivel = (int) $proximo['nivel'];
            $uids = $proximo['usuario_ids'];
            if ($uids === []) {
                $this->grabaMovimientoAutomatico((int) $arbolShell->id, $comprobanteId, $nivel);

                continue;
            }

            $nombrePendiente = Arbolaprobacion_Movimiento::$enumEstado[
                array_search('P', array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
            ]['nombre'];

            $ya = Arbolaprobacion_Movimiento::query()
                ->where('compensacion_id', $comprobanteId)
                ->where('nivel', $nivel)
                ->where('estado', $nombrePendiente)
                ->pluck('destinatariousuario_id')
                ->map(fn ($x) => (int) $x)
                ->all();

            $ip = (string) config('arbolaprobacion.ip_link');
            $ref = $cmp->numeroFormateado();
            $hashVisualizar = ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(
                Hash::make('VIS'.$comprobanteId.$fecha.$ref)
            );
            $linkVisualizar = ArbolAprobacionEnlaceSupport::enlaceVisualizar(
                $ip,
                'caja/compensacion/'.$comprobanteId,
                (int) $comprobanteId,
                $hashVisualizar
            );

            $creados = 0;
            foreach ($uids as $uid) {
                if ($uid <= 0 || in_array($uid, $ya, true)) {
                    continue;
                }
                $hashAprobacion = ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make(
                    self::TIPO_COMPROBANTE.'A'.$comprobanteId.$fecha.$ref.'N'.$nivelActual.'U'.$uid
                ));
                $hashRechazo = ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make(
                    self::TIPO_COMPROBANTE.'R'.$comprobanteId.$fecha.$ref.'N'.$nivelActual.'U'.$uid
                ));
                $linkAprobacion = ArbolAprobacionEnlaceSupport::enlaceAprobar(
                    $ip, self::TIPO_COMPROBANTE, (int) $comprobanteId, $hashAprobacion
                );
                $linkRechazo = ArbolAprobacionEnlaceSupport::enlaceRechazo(
                    $ip, self::TIPO_COMPROBANTE, (int) $comprobanteId, $hashRechazo
                );

                $this->arbolaprobacionMovimientoRepository->create([
                    'arbolaprobacion_id' => $arbolShell->id,
                    'fechaenvio' => Carbon::now(),
                    'enviousuario_id' => Auth::id(),
                    'compensacion_id' => $comprobanteId,
                    'hashaprobacion' => $hashAprobacion,
                    'hashrechazo' => $hashRechazo,
                    'hashvisualizar' => $hashVisualizar,
                    'nivel' => $nivel,
                    'destinatariousuario_id' => $uid,
                    'estado' => $nombrePendiente,
                    'observacion' => $ref.' compensación cliente-proveedor',
                ]);

                try {
                    $enviaCorreo(
                        $uid,
                        $tipoarbol,
                        (object) [
                            'id' => $comprobanteId,
                            'fecha' => $fecha,
                            'codigo' => $ref,
                        ],
                        $linkAprobacion,
                        $linkRechazo,
                        $linkVisualizar,
                        [
                            'codigo' => $ref,
                            'fecha' => $fecha,
                            'monto_items' => (float) $cmp->importe_compensado,
                            'moneda_abrev_items' => $cmp->moneda->abreviatura ?? '',
                            'cliente' => trim(($cmp->cliente->codigo ?? '').' — '.($cmp->cliente->nombre ?? ''), ' —'),
                            'proveedor' => trim(($cmp->proveedor->codigo ?? '').' — '.($cmp->proveedor->nombre ?? ''), ' —'),
                            'empresa' => $cmp->empresa->nombre ?? '',
                            'modo_asiento' => (string) ($cmp->modo_asiento ?? ''),
                        ]
                    );
                } catch (\Throwable) {
                    // Mail no bloquea.
                }
                $creados++;
            }

            return $creados > 0 || $ya !== [] ? $nivel : 0;
        }
    }

    public function finalizaTrasArbolCompleto(int $compensacionId): void
    {
        $cmp = Compensacion::query()->find($compensacionId);
        if ($cmp === null) {
            return;
        }
        if ($cmp->estado === Compensacion::ESTADO_POSTEADA) {
            return;
        }
        app(CompensacionService::class)->aprobarYPostear($cmp);
    }

    public function asegurarEstadoTrasProcesarArbol(int $compensacionId): void
    {
        $cmp = Compensacion::query()->find($compensacionId);
        if ($cmp === null || $cmp->estado === Compensacion::ESTADO_POSTEADA) {
            return;
        }

        $nombrePendiente = Arbolaprobacion_Movimiento::$enumEstado[
            array_search('P', array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
        ]['nombre'];
        $tienePendientes = Arbolaprobacion_Movimiento::query()
            ->where('compensacion_id', $compensacionId)
            ->where('estado', $nombrePendiente)
            ->exists();
        if (! $tienePendientes) {
            $this->finalizaTrasArbolCompleto($compensacionId);
        }
    }

    public function rechazaPorRechazo(int $compensacionId, $usuarioId, string $observacion = ''): void
    {
        $cmp = Compensacion::query()->find($compensacionId);
        if ($cmp === null) {
            return;
        }
        if ($cmp->estado === Compensacion::ESTADO_POSTEADA) {
            throw new RuntimeException('No se puede rechazar una compensación ya posteada.');
        }
        $cmp->estado = Compensacion::ESTADO_BORRADOR;
        $obs = trim((string) $cmp->observaciones);
        $extra = 'Rechazada en árbol'.($observacion !== '' ? ': '.$observacion : '');
        $cmp->observaciones = $obs !== '' ? $obs."\n".$extra : $extra;
        $cmp->save();
        unset($usuarioId);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Caja\CompensacionFirmante>  $firmantes
     * @return list<array{nivel:int,usuario_ids:list<int>}>
     */
    private function nivelesDesdeFirmantes($firmantes): array
    {
        $porOrden = [];
        foreach ($firmantes as $f) {
            $uid = (int) $f->usuario_id;
            if ($uid <= 0) {
                continue;
            }
            if (! UsuarioOperativoSupport::esOperativo(
                UsuarioOperativoSupport::query()->whereKey($uid)->first()
            )) {
                continue;
            }
            $orden = max(1, (int) ($f->orden ?? 1));
            $porOrden[$orden][] = $uid;
        }
        ksort($porOrden);
        $out = [];
        $nivel = 1;
        foreach ($porOrden as $uids) {
            $out[] = [
                'nivel' => $nivel,
                'usuario_ids' => array_values(array_unique($uids)),
            ];
            $nivel++;
        }

        return $out;
    }

    /**
     * @param  list<array{nivel:int,usuario_ids:list<int>}>  $niveles
     * @return array{nivel:int,usuario_ids:list<int>}|null
     */
    private function proximoNivel(array $niveles, int $nivelActual): ?array
    {
        foreach ($niveles as $n) {
            if ((int) $n['nivel'] > $nivelActual) {
                return $n;
            }
        }

        return null;
    }

    private function grabaMovimientoAutomatico(int $arbolId, int $compensacionId, int $nivel): void
    {
        $nombreAprobado = Arbolaprobacion_Movimiento::$enumEstado[
            array_search('A', array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
        ]['nombre'];
        $token = self::TIPO_COMPROBANTE.'AUTO'.$compensacionId.'N'.$nivel.microtime(true);
        $this->arbolaprobacionMovimientoRepository->create([
            'arbolaprobacion_id' => $arbolId,
            'fechaenvio' => Carbon::now(),
            'enviousuario_id' => Auth::id(),
            'compensacion_id' => $compensacionId,
            'hashaprobacion' => ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make($token.'A')),
            'hashrechazo' => ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make($token.'R')),
            'hashvisualizar' => ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make($token.'V')),
            'nivel' => $nivel,
            'destinatariousuario_id' => Auth::id(),
            'fechaproceso' => Carbon::now(),
            'estado' => $nombreAprobado,
            'observacion' => 'Nivel sin firmantes (automático)',
        ]);
    }

    private function asegurarArbolShell(int $empresaId): Arbolaprobacion
    {
        $tipo = $this->nombreTipoArbol();
        $q = Arbolaprobacion::query()
            ->where('tipoarbol', $tipo)
            ->where('estado', 'Activo')
            ->orderBy('id');

        $arbol = $empresaId > 0
            ? ((clone $q)->where('empresa_id', $empresaId)->first()
                ?? (clone $q)->whereNull('empresa_id')->first())
            : $q->first();

        if ($arbol) {
            return $arbol;
        }

        return Arbolaprobacion::query()->create([
            'nombre' => 'CP — compensación (contenedor firmantes config)',
            'tipoarbol' => $tipo,
            'empresa_id' => $empresaId > 0 ? $empresaId : null,
            'recordatorio' => 'N',
            'diasinrespuesta' => 2,
            'diavencimientorecordatorio' => 15,
            'estado' => 'Activo',
        ]);
    }
}
