<?php

namespace App\Services\Caja\Flash;

use App\Models\Caja\Flash\FlashCrown;
use App\Models\Caja\TesoreriaCrownJornada;
use App\Models\Configuracion\Sala;
use App\Support\Caja\Flash\FlashCrownCalculoSupport;
use App\Support\Caja\Flash\FlashCrownFuenteErpSupport;
use App\Support\Caja\Flash\FlashCrownResultadoAnitaSalasSupport;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class FlashCrownService
{
    public function __construct(
        private readonly FlashCrownResultadoAnitaImportService $anitaImport,
    ) {}

    /**
     * Precalienta el listado con fallback Anita, sala por sala.
     * No arma un plan multi-sala: cada Informix puede devolver mucho JSON y juntas
     * explotan el memory_limit del request web.
     *
     * @param  list<int>  $salaIds
     * @return list<string> avisos
     */
    public function asegurarListadoDesdeAnita(array $salaIds, string $fechaYmd): array
    {
        $fecha = Carbon::parse($fechaYmd)->toDateString();
        if (FlashCrownFuenteErpSupport::soloErp($fecha)) {
            return [];
        }
        $avisos = [];

        foreach ($salaIds as $salaId) {
            $salaId = (int) $salaId;
            $existente = FlashCrown::query()
                ->where('sala_id', $salaId)
                ->whereDate('fecha', $fecha)
                ->first();

            $tieneJornada = TesoreriaCrownJornada::query()
                ->where('sala_id', $salaId)
                ->whereDate('fecha', $fecha)
                ->exists();
            if ($tieneJornada) {
                continue;
            }
            if ($existente && ! $existente->necesitaFallbackAnita()) {
                continue;
            }
            if (! $this->debeReintentarFallbackAnita($existente)) {
                continue;
            }

            $codigo = (string) (Sala::query()->whereKey($salaId)->value('codigo') ?? '');
            if ($codigo === '' || FlashCrownResultadoAnitaSalasSupport::porCodigo($codigo) === null) {
                continue;
            }

            try {
                $importado = $this->asegurarDesdeAnita($salaId, $fecha);
                if ($importado === null || ! $importado->esReplicaAnita()) {
                    // Sin réplica usable: el intento ya quedó marcado en asegurarDesdeAnita.
                    continue;
                }
            } catch (Throwable $e) {
                Log::warning('flash_crown.fallback_anita.listado.error', [
                    'fecha' => $fecha,
                    'sala_id' => $salaId,
                    'codigo' => $codigo,
                    'error' => $e->getMessage(),
                ]);
                $avisos[] = $codigo.': '.$e->getMessage();
                $this->marcarIntentoFallbackAnita($salaId, $fecha, ok: false, detalle: $e->getMessage());
            }
        }

        return $avisos;
    }

    /**
     * Saneamiento: días no validados con esHuecoSanearFallbackAnita() → reintento Anita (incl. CIP).
     * No usa el throttle de F5: el job diario debe poder recuperar huecos viejos (ej. CIP
     * calculado sin jornada y congelado por slot_r). No pisa días con mesas/att ya cargados.
     *
     * @param  list<int>|null  $salaIds  null = todas las salas del rango
     * @return array{
     *   desde: string,
     *   hasta: string,
     *   candidatos: int,
     *   actualizados: int,
     *   sin_cambio: int,
     *   errores: list<string>,
     *   filas: list<array{sala_id: int, codigo: string, fecha: string, flash_id: int, accion: string, detalle: string}>
     * }
     */
    public function sanearFallbackAnitaRango(
        string $desdeYmd,
        string $hastaYmd,
        bool $ejecutar = false,
        ?array $salaIds = null,
    ): array {
        $desde = Carbon::parse($desdeYmd)->toDateString();
        $hasta = Carbon::parse($hastaYmd)->toDateString();
        if ($hasta < $desde) {
            throw new \InvalidArgumentException('--hasta debe ser >= --desde.');
        }

        $query = FlashCrown::query()
            ->with('sala:id,codigo,nombre')
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->where(function ($q) {
                $q->where('validado', false)->orWhereNull('validado');
            })
            ->orderBy('fecha')
            ->orderBy('sala_id');

        if ($salaIds !== null) {
            $query->whereIn('sala_id', array_map('intval', $salaIds));
        }

        $resumen = [
            'desde' => $desde,
            'hasta' => $hasta,
            'candidatos' => 0,
            'actualizados' => 0,
            'sin_cambio' => 0,
            'errores' => [],
            'filas' => [],
        ];

        foreach ($query->get() as $flash) {
            if (! $flash->esHuecoSanearFallbackAnita()) {
                continue;
            }

            $codigo = (string) ($flash->sala->codigo ?? '');
            if ($codigo === '' || FlashCrownResultadoAnitaSalasSupport::porCodigo($codigo) === null) {
                continue;
            }

            $fecha = $flash->fecha instanceof Carbon
                ? $flash->fecha->toDateString()
                : Carbon::parse((string) $flash->fecha)->toDateString();
            if (FlashCrownFuenteErpSupport::soloErp($fecha)) {
                continue;
            }

            $resumen['candidatos']++;
            $antesAtt = (int) $flash->att;
            $antesDrop = round((float) $flash->cashdrop, 2);
            $antesWheel = round((float) $flash->wheel_r, 2);

            if (! $ejecutar) {
                $resumen['filas'][] = [
                    'sala_id' => (int) $flash->sala_id,
                    'codigo' => $codigo,
                    'fecha' => $fecha,
                    'flash_id' => (int) $flash->id,
                    'accion' => 'candidato',
                    'detalle' => sprintf(
                        'att=%d drop=%.2f wheel=%.2f slot=%.2f',
                        $antesAtt,
                        $antesDrop,
                        $antesWheel,
                        (float) $flash->slot_r
                    ),
                ];

                continue;
            }

            try {
                $importado = $this->asegurarDesdeAnita((int) $flash->sala_id, $fecha);
                $fresh = $importado?->fresh() ?? $flash->fresh();
                $despuesAtt = (int) ($fresh->att ?? 0);
                $despuesDrop = round((float) ($fresh->cashdrop ?? 0), 2);
                $despuesWheel = round((float) ($fresh->wheel_r ?? 0), 2);
                $cambio = $despuesAtt !== $antesAtt
                    || abs($despuesDrop - $antesDrop) >= 0.02
                    || abs($despuesWheel - $antesWheel) >= 0.02
                    || ($fresh !== null && $fresh->esReplicaAnita() && ! $flash->esReplicaAnita());

                if ($cambio) {
                    $resumen['actualizados']++;
                    $accion = 'actualizado';
                } else {
                    $resumen['sin_cambio']++;
                    $accion = 'sin_cambio';
                }

                $resumen['filas'][] = [
                    'sala_id' => (int) $flash->sala_id,
                    'codigo' => $codigo,
                    'fecha' => $fecha,
                    'flash_id' => (int) $flash->id,
                    'accion' => $accion,
                    'detalle' => sprintf(
                        'att %d→%d drop %.0f→%.0f wheel %.0f→%.0f',
                        $antesAtt,
                        $despuesAtt,
                        $antesDrop,
                        $despuesDrop,
                        $antesWheel,
                        $despuesWheel
                    ),
                ];
            } catch (Throwable $e) {
                $msg = $codigo.' '.$fecha.': '.$e->getMessage();
                $resumen['errores'][] = $msg;
                $resumen['filas'][] = [
                    'sala_id' => (int) $flash->sala_id,
                    'codigo' => $codigo,
                    'fecha' => $fecha,
                    'flash_id' => (int) $flash->id,
                    'accion' => 'error',
                    'detalle' => $e->getMessage(),
                ];
                Log::warning('flash_crown.sanear_fallback_anita.error', [
                    'sala_id' => (int) $flash->sala_id,
                    'fecha' => $fecha,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $resumen;
    }

    /**
     * Listado / consulta: si el flash ya tiene el día, no lo pisa la jornada
     * (abierta o cerrada: mismo criterio). Solo Recalcular / forzar regenera desde tesorería.
     * Sin flash y sin jornada → intenta Anita (resultado + resulol) solo antes
     * del corte ERP. Desde el corte lee jornada y resultado online del ERP.
     * Online (Del Río/Betsur/Apuestas) no se persiste: se lee vivo al consolidar/vista.
     */
    public function obtenerParaConsulta(int $salaId, string $fechaYmd, bool $forzarRecalcTesoreria = false): FlashCrown
    {
        $fecha = Carbon::parse($fechaYmd)->toDateString();
        $existente = FlashCrown::query()
            ->with(['sala', 'empresa'])
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fecha)
            ->first();

        if (FlashCrownFuenteErpSupport::soloErp($fecha)) {
            return $this->obtenerParaConsultaSoloErp($salaId, $fecha, $existente, $forzarRecalcTesoreria);
        }

        // Día ya cargado: conservar mesas/revenue. Win slots sigue la carga ERP
        // de resultado online si el día no está validado ni facturado.
        // Excepción: slot_r solo (GST) con att/soft vacíos → sigue necesitando Anita.
        if ($existente && ! $forzarRecalcTesoreria && $existente->tieneDiaCargado()
            && ! $existente->necesitaFallbackAnita()) {
            return $this->completarSlotsVaciosPersistiendo($existente, $fecha);
        }

        $tieneJornada = TesoreriaCrownJornada::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fecha)
            ->exists();

        if ($tieneJornada || $forzarRecalcTesoreria) {
            return $this->sincronizar($salaId, $fecha, [], persistir: true, forzar: $forzarRecalcTesoreria);
        }

        // Sin tesorería: fallback Anita si no hay flash o falta fuente resultado_anita
        // (p. ej. hueco origen=auto o solo resultado_online). No bloquear reintento.
        if (! $existente || $existente->necesitaFallbackAnita()) {
            if ($this->debeReintentarFallbackAnita($existente)) {
                $importado = $this->asegurarDesdeAnita($salaId, $fecha);
                if ($importado !== null && $importado->esReplicaAnita()) {
                    return $this->completarSlotsVaciosPersistiendo($importado, $fecha);
                }
                if ($importado !== null) {
                    $existente = $importado;
                }
            }
        }

        // Sin Anita usable: conservar lo que haya (aunque sea hueco).
        if ($existente) {
            return $existente;
        }

        // Último recurso: calc vacío (avisos de sin jornada) + marca para no martillar Anita.
        $vacio = $this->sincronizar($salaId, $fecha, [], persistir: true, forzar: false);
        $this->marcarIntentoFallbackAnita(
            $salaId,
            $fecha,
            ok: false,
            detalle: 'sin filas Anita; hueco local',
            flash: $vacio,
        );

        return $vacio->fresh(['sala', 'empresa']) ?? $vacio;
    }

    /**
     * Consulta desde el corte ERP: jornada + resultado online. Sin Anita.
     */
    private function obtenerParaConsultaSoloErp(
        int $salaId,
        string $fecha,
        ?FlashCrown $existente,
        bool $forzarRecalcTesoreria,
    ): FlashCrown {
        if ($existente && $existente->estaValidado() && ! $forzarRecalcTesoreria) {
            return $existente;
        }

        return $this->sincronizar($salaId, $fecha, [], persistir: true, forzar: $forzarRecalcTesoreria);
    }

    /**
     * Calcula desde tesorería y opcionalmente persiste (respeta overrides y no pisa validado salvo forzar).
     *
     * @param  array<string, mixed>  $overrides
     */
    public function sincronizar(
        int $salaId,
        string $fechaYmd,
        array $overrides = [],
        bool $persistir = true,
        bool $forzar = false,
        bool $reemplazarOverrides = false,
    ): FlashCrown {
        $fecha = Carbon::parse($fechaYmd)->toDateString();
        $existente = FlashCrown::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fecha)
            ->first();

        if ($existente && $existente->estaValidado() && ! $forzar) {
            return $existente;
        }

        $tieneJornada = TesoreriaCrownJornada::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fecha)
            ->exists();
        $completarDesdeJornadaErp = $existente
            && ! $forzar
            && FlashCrownFuenteErpSupport::soloErp($fecha)
            && $tieneJornada
            && $existente->juegoMesasVacio();

        // Día ya cargado: no recalcular por jornada (abierta o cerrada) salvo --forzar /
        // Recalcular. Win slots se refresca desde la carga ERP de resultado online.
        // Desde el corte ERP, un día solo con slots se completa cuando aparece la jornada.
        if ($existente && $existente->tieneDiaCargado() && ! $forzar && ! $completarDesdeJornadaErp) {
            return $this->completarSlotsVaciosPersistiendo($existente, $fecha);
        }

        // Sin jornada: no recalcular desde tesorería vacía (borra mesas ya cargadas).
        if ($existente && ! $tieneJornada && ! $forzar) {
            if (FlashCrownFuenteErpSupport::soloErp($fecha)) {
                return $this->completarSlotsVaciosPersistiendo(
                    $existente->loadMissing(['sala', 'empresa']),
                    $fecha,
                );
            }

            return $existente->loadMissing(['sala', 'empresa']);
        }

        $calculado = FlashCrownCalculoSupport::deSalaFecha($salaId, $fecha);
        // Por si forzar=true con vivo incompleto: no borrar lo ya importado.
        if ($existente) {
            foreach ([
                'ayb', 'hotel', 'caja_empleado',
                'coin_in', 'coin_out', 'pago_manual', 'slot_r',
                'soft_count', 'hard_count', 'cant_slots', 'slot_d',
            ] as $campo) {
                if (abs((float) ($calculado[$campo] ?? 0)) < 0.001
                    && abs((float) $existente->{$campo}) >= 0.001) {
                    $calculado[$campo] = round((float) $existente->{$campo}, 2);
                }
            }
            $calculado = $this->conservarJuegoAnitaSiVivoVacio($calculado, $existente);
        }
        $overridesPrevios = is_array($existente?->overrides_json) ? $existente->overrides_json : [];
        $overridesMerged = $reemplazarOverrides
            ? $overrides
            : array_merge($overridesPrevios, $overrides);
        if ($overridesMerged !== []) {
            $calculado = FlashCrownCalculoSupport::aplicarOverrides($calculado, $overridesMerged);
        }

        $payload = $this->payloadDesdeCalculo($calculado, $overridesMerged);

        if (! $persistir) {
            $tmp = new FlashCrown($payload);
            $tmp->id = $existente->id ?? 0;

            return $tmp;
        }

        return DB::transaction(function () use ($existente, $payload, $salaId, $fecha) {
            if ($existente) {
                $payload['actualizousuario_id'] = Auth::id();
                $existente->fill($payload);
                $existente->save();

                return $existente->fresh(['sala', 'empresa']);
            }

            $payload['sala_id'] = $salaId;
            $payload['fecha'] = $fecha;
            $payload['creousuario_id'] = Auth::id();

            return FlashCrown::query()->create($payload)->fresh(['sala', 'empresa']);
        });
    }

    /**
     * @param  array<string, mixed>  $calculado
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function payloadDesdeCalculo(array $calculado, array $overrides = []): array
    {
        $payload = [];
        $onlineGlobal = array_flip(FlashCrown::camposOnlineGlobal());
        foreach (FlashCrown::camposNumericos() as $campo) {
            // Online global se lee siempre en vivo desde tesoreria_crown_casino_online.
            // No persistir al sincronizar (evita pisar octubre / multiplicar por sala).
            // Solo se graba si hay override manual explícito.
            if (isset($onlineGlobal[$campo]) && ! array_key_exists($campo, $overrides)) {
                continue;
            }
            $payload[$campo] = $calculado[$campo] ?? 0;
        }
        $payload['empresa_id'] = (int) ($calculado['empresa_id'] ?? 0);
        $payload['comentario'] = $calculado['comentario'] ?? null;
        $payload['overrides_json'] = $overrides === [] ? null : $overrides;
        $payload['detalle_json'] = [
            'avisos' => $calculado['avisos'] ?? [],
            'detalle' => $calculado['detalle'] ?? [],
            'metricas' => FlashCrownCalculoSupport::metricasDerivadas($calculado),
        ];
        $payload['origen'] = $overrides === []
            ? FlashCrown::ORIGEN_AUTO
            : FlashCrown::ORIGEN_MIXTO;
        $payload['calculado_en'] = now();

        return $payload;
    }

    public function validar(FlashCrown $flash, int $usuarioId): FlashCrown
    {
        $flash->validado = true;
        $flash->validado_en = now();
        $flash->validado_usuario_id = $usuarioId;
        $flash->save();

        return $flash->fresh();
    }

    public function quitarValidacion(FlashCrown $flash): FlashCrown
    {
        $flash->validado = false;
        $flash->validado_en = null;
        $flash->validado_usuario_id = null;
        $flash->save();

        return $flash->fresh();
    }

    /**
     * Consolida varias salas para una fecha (suma). Online = bloque empresa (vivo, una vez).
     *
     * @param  list<FlashCrown>  $filas
     * @return array<string, float|int>
     */
    public function consolidar(array $filas): array
    {
        $tot = [];
        $globales = array_flip(FlashCrown::camposOnlineGlobal());
        foreach (FlashCrown::camposNumericos() as $campo) {
            $tot[$campo] = 0;
        }
        foreach ($filas as $fila) {
            foreach (FlashCrown::camposNumericos() as $campo) {
                $valor = (float) ($fila->{$campo} ?? 0);
                if (isset($globales[$campo])) {
                    // Online no viene de la sala; se aplica al final desde la carga diaria.
                    continue;
                }
                $tot[$campo] = round((float) $tot[$campo] + $valor, 2);
            }
        }
        $tot['att'] = (int) round($tot['att']);
        $tot['cant_mesas'] = (int) round($tot['cant_mesas']);
        $tot['cant_slots'] = (int) round($tot['cant_slots']);
        $tot['cant_rul_el'] = (int) round($tot['cant_rul_el']);

        $fecha = null;
        foreach ($filas as $fila) {
            if ($fila->fecha ?? null) {
                $fecha = $fila->fecha instanceof Carbon
                    ? $fila->fecha->toDateString()
                    : Carbon::parse((string) $fila->fecha)->toDateString();
                break;
            }
        }
        if ($fecha !== null) {
            foreach (FlashCrownCalculoSupport::valoresOnlineGlobal($fecha) as $campo => $valor) {
                $tot[$campo] = $valor;
            }
            // Anita: clientes consolidado = attendance salas + OL + BS + AD.
            $tot['att'] = FlashCrownCalculoSupport::attendanceConsolidado($tot);
        }

        return $tot;
    }

    /**
     * Tras corregir resultado_online (GST): empuja slots al flash del día
     * si no está validado ni facturado. No toca mesas/ayb/hotel Anita.
     *
     * @return array{
     *   flash: ?FlashCrown,
     *   estado: 'actualizado'|'creado'|'sin_cambio'|'bloqueado',
     *   motivo: string
     * }
     */
    public function aplicarResultadoOnlineEnFlashSiCorresponde(int $salaId, string $fechaYmd): array
    {
        $fecha = Carbon::parse($fechaYmd)->toDateString();
        $flash = FlashCrown::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fecha)
            ->first();

        if ($flash === null) {
            $flash = $this->obtenerParaConsulta($salaId, $fecha);

            return [
                'flash' => $flash,
                'estado' => 'creado',
                'motivo' => 'Flash Crown del día armado con esta carga.',
            ];
        }

        if ($flash->estaValidado()) {
            return [
                'flash' => $flash,
                'estado' => 'bloqueado',
                'motivo' => 'Flash Crown no se actualizó: el día está validado.',
            ];
        }
        if (FlashCrownCalculoSupport::slotsFlashBloqueados($flash->toArray())) {
            return [
                'flash' => $flash,
                'estado' => 'bloqueado',
                'motivo' => 'Flash Crown no se actualizó: los slots de ese día ya están facturados.',
            ];
        }

        $antes = $this->snapshotSlotsFlash($flash);
        $flash = $this->completarSlotsVaciosPersistiendo($flash, $fecha);
        $despues = $this->snapshotSlotsFlash($flash);
        if ($this->slotsFlashCambiaron($antes, $despues)) {
            return [
                'flash' => $flash,
                'estado' => 'actualizado',
                'motivo' => 'Flash Crown del día actualizado con esta carga.',
            ];
        }

        return [
            'flash' => $flash,
            'estado' => 'sin_cambio',
            'motivo' => 'Flash Crown del día ya tenía estos valores.',
        ];
    }

    /**
     * @return array{coin_in: float, coin_out: float, pago_manual: float, slot_r: float, cant_slots: int, soft_count: float, slot_d: float}
     */
    private function snapshotSlotsFlash(FlashCrown $flash): array
    {
        return [
            'coin_in' => round((float) $flash->coin_in, 2),
            'coin_out' => round((float) $flash->coin_out, 2),
            'pago_manual' => round((float) $flash->pago_manual, 2),
            'slot_r' => round((float) $flash->slot_r, 2),
            'cant_slots' => (int) $flash->cant_slots,
            'soft_count' => round((float) $flash->soft_count, 2),
            'slot_d' => round((float) $flash->slot_d, 2),
        ];
    }

    /**
     * @param  array{coin_in: float, coin_out: float, pago_manual: float, slot_r: float, cant_slots: int, soft_count: float, slot_d: float}  $antes
     * @param  array{coin_in: float, coin_out: float, pago_manual: float, slot_r: float, cant_slots: int, soft_count: float, slot_d: float}  $despues
     */
    private function slotsFlashCambiaron(array $antes, array $despues): bool
    {
        if ($antes['cant_slots'] !== $despues['cant_slots']) {
            return true;
        }
        foreach (['coin_in', 'coin_out', 'pago_manual', 'slot_r', 'soft_count', 'slot_d'] as $campo) {
            if (abs($antes[$campo] - $despues[$campo]) >= 0.02) {
                return true;
            }
        }

        return false;
    }

    private function completarSlotsVaciosPersistiendo(FlashCrown $flash, string $fechaYmd): FlashCrown
    {
        if (FlashCrownCalculoSupport::slotsFlashBloqueados($flash->toArray())) {
            return $flash->loadMissing(['sala', 'empresa']);
        }

        $antes = $this->snapshotSlotsFlash($flash);
        $base = FlashCrownCalculoSupport::completarSlotsVaciosDesdeResultadoOnline(
            $flash->toArray(),
            (int) $flash->sala_id,
            $fechaYmd,
        );
        $despues = [
            'coin_in' => round((float) ($base['coin_in'] ?? 0), 2),
            'coin_out' => round((float) ($base['coin_out'] ?? 0), 2),
            'pago_manual' => round((float) ($base['pago_manual'] ?? 0), 2),
            'slot_r' => round((float) ($base['slot_r'] ?? 0), 2),
            'cant_slots' => (int) ($base['cant_slots'] ?? $flash->cant_slots),
            'soft_count' => round((float) ($base['soft_count'] ?? $flash->soft_count), 2),
            'slot_d' => round((float) ($base['slot_d'] ?? $flash->slot_d), 2),
        ];
        if (! $this->slotsFlashCambiaron($antes, $despues)) {
            return $flash->loadMissing(['sala', 'empresa']);
        }

        $flash->fill([
            'coin_in' => $despues['coin_in'],
            'coin_out' => $despues['coin_out'],
            'pago_manual' => $despues['pago_manual'],
            'slot_r' => $despues['slot_r'],
            'cant_slots' => $despues['cant_slots'],
            'soft_count' => $despues['soft_count'],
            'slot_d' => $despues['slot_d'],
            'detalle_json' => $base['detalle_json'] ?? $flash->detalle_json,
        ]);
        $flash->save();

        return $flash->fresh(['sala', 'empresa']);
    }

    private function asegurarDesdeAnita(int $salaId, string $fechaYmd): ?FlashCrown
    {
        if (FlashCrownFuenteErpSupport::soloErp($fechaYmd)) {
            return FlashCrown::query()
                ->with(['sala', 'empresa'])
                ->where('sala_id', $salaId)
                ->whereDate('fecha', $fechaYmd)
                ->first();
        }
        $codigo = (string) (Sala::query()->whereKey($salaId)->value('codigo') ?? '');
        if ($codigo === '' || FlashCrownResultadoAnitaSalasSupport::porCodigo($codigo) === null) {
            return null;
        }

        try {
            $plan = $this->anitaImport->plan($fechaYmd, $fechaYmd, [$codigo], incluirCip: true);
            $erroresSala = [];
            foreach ($plan['salas'] ?? [] as $bloque) {
                if (! empty($bloque['error'])) {
                    $erroresSala[] = (string) $bloque['error'];
                }
            }
            $movimientos = (int) ($plan['crear'] ?? 0) + (int) ($plan['actualizar'] ?? 0);
            $tuvoFilasAnita = false;
            foreach ($plan['salas'] ?? [] as $bloque) {
                if (! empty($bloque['filas'])) {
                    $tuvoFilasAnita = true;
                    break;
                }
            }
            if ($movimientos > 0) {
                $this->anitaImport->aplicar($plan);
            } elseif ($erroresSala !== []) {
                $this->marcarIntentoFallbackAnita(
                    $salaId,
                    $fechaYmd,
                    ok: false,
                    detalle: implode(' | ', $erroresSala)
                );
            } elseif (! $tuvoFilasAnita) {
                $this->marcarIntentoFallbackAnita(
                    $salaId,
                    $fechaYmd,
                    ok: false,
                    detalle: 'Anita sin filas resultado/resulol para la fecha'
                );
            }
            // Omit-only con filas Anita: no marcar "sin filas" (evita throttle falso).
        } catch (Throwable $e) {
            Log::warning('flash_crown.fallback_anita.error', [
                'sala_id' => $salaId,
                'fecha' => $fechaYmd,
                'codigo' => $codigo,
                'error' => $e->getMessage(),
            ]);
            $this->marcarIntentoFallbackAnita($salaId, $fechaYmd, ok: false, detalle: $e->getMessage());

            return FlashCrown::query()
                ->with(['sala', 'empresa'])
                ->where('sala_id', $salaId)
                ->whereDate('fecha', $fechaYmd)
                ->first();
        }

        $flash = FlashCrown::query()
            ->with(['sala', 'empresa'])
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fechaYmd)
            ->first();

        if ($flash !== null && $flash->esReplicaAnita()) {
            $this->marcarIntentoFallbackAnita($salaId, $fechaYmd, ok: true, detalle: 'ok', flash: $flash);
        }

        return $flash;
    }

    /**
     * Evita martillar Informix en cada F5 si Anita aún no tiene el día.
     * Si el flash sigue incompleto (att/soft en 0), reintenta aunque el último
     * intento se haya marcado ok (pull parcial / omit previo).
     */
    private function debeReintentarFallbackAnita(?FlashCrown $existente): bool
    {
        if ($existente === null) {
            return true;
        }
        $detalle = is_array($existente->detalle_json) ? $existente->detalle_json : [];
        $intento = is_array($detalle['anita_fallback'] ?? null) ? $detalle['anita_fallback'] : null;
        if ($intento === null || empty($intento['en'])) {
            return true;
        }
        $incompleto = $existente->necesitaFallbackAnita();
        if (! empty($intento['ok']) && ! $incompleto) {
            return false;
        }
        try {
            $esperaMin = (! empty($intento['ok']) && $incompleto) ? 5 : 30;

            return Carbon::parse((string) $intento['en'])->lte(now()->subMinutes($esperaMin));
        } catch (Throwable) {
            return true;
        }
    }

    private function marcarIntentoFallbackAnita(
        int $salaId,
        string $fechaYmd,
        bool $ok,
        string $detalle,
        ?FlashCrown $flash = null,
    ): void {
        $flash ??= FlashCrown::query()
            ->where('sala_id', $salaId)
            ->whereDate('fecha', $fechaYmd)
            ->first();
        if ($flash === null) {
            return;
        }
        $json = is_array($flash->detalle_json) ? $flash->detalle_json : [];
        $json['anita_fallback'] = [
            'ok' => $ok,
            'en' => now()->toDateTimeString(),
            'detalle' => mb_substr($detalle, 0, 500),
        ];
        $flash->detalle_json = $json;
        $flash->save();
    }

    /**
     * @param  array<string, mixed>  $calc
     * @return array<string, mixed>
     */
    private function conservarJuegoAnitaSiVivoVacio(array $calc, FlashCrown $stored): array
    {
        $storedArr = $stored->toArray();
        $mesaCalc = (float) FlashCrownCalculoSupport::metricasDerivadas($calc)['win_mesas'];
        $mesaStored = (float) FlashCrownCalculoSupport::metricasDerivadas($storedArr)['win_mesas'];
        $slotCalc = (float) ($calc['slot_r'] ?? 0);
        $slotStored = (float) ($stored->slot_r ?? 0);
        $vivoIncompleto = FlashCrownCalculoSupport::vivoJornadaIncompletoRespectoFlash($calc, $storedArr);

        // Réplica Anita o jornada a medias: no pisar juego/clientes/caja emp. del flash.
        if (! $stored->esReplicaAnita() && ! $vivoIncompleto) {
            return $calc;
        }

        if ((abs($mesaStored) >= 0.02 && abs($mesaCalc - $mesaStored) >= 0.02) || $vivoIncompleto) {
            foreach (FlashCrownCalculoSupport::camposJuegoConservarDesdeFlash() as $campo) {
                $calc[$campo] = $stored->{$campo};
            }
        }

        if (abs($slotStored) >= 0.02 && abs($slotCalc) < 0.02) {
            foreach (['slot_d', 'soft_count', 'cant_slots', 'coin_in', 'coin_out', 'pago_manual', 'slot_r'] as $campo) {
                $calc[$campo] = $stored->{$campo};
            }
        }

        return $calc;
    }
}
