<?php

namespace App\Services\Stock;

use App\Models\Configuracion\Arbolaprobacion;
use App\Models\Configuracion\Arbolaprobacion_Movimiento;
use App\Models\Configuracion\Arbolaprobacion_Nivel;
use App\Models\Stock\Articulo;
use App\Models\Stock\Usoarticulo;
use App\Repositories\Configuracion\Arbolaprobacion_MovimientoRepositoryInterface;
use App\Repositories\Configuracion\ArbolaprobacionRepositoryInterface;
use App\Repositories\Stock\Articulo_EstadoRepositoryInterface;
use App\Support\Configuracion\ArbolAprobacionEnlaceSupport;
use App\Support\Stock\ArticuloAprobacionAltaSupport;
use Auth;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Árbol de aprobación para alta / cambios críticos de artículos (tipo AR).
 * Opt-in vía config articulo.aprobacion_alta.habilitado.
 */
class ArticuloArbolIntegracionService
{
    public const TIPO_COMPROBANTE = 'AR';

    public function __construct(
        private ArbolaprobacionRepositoryInterface $arbolaprobacionRepository,
        private Arbolaprobacion_MovimientoRepositoryInterface $arbolaprobacionMovimientoRepository,
        private Articulo_EstadoRepositoryInterface $articuloEstadoRepository,
    ) {}

    public function nombreTipoArbol(): string
    {
        $idx = array_search(self::TIPO_COMPROBANTE, array_column(Arbolaprobacion::$enumTipoArbol, 'valor'), true);

        return (string) (Arbolaprobacion::$enumTipoArbol[$idx]['nombre'] ?? 'Artículos');
    }

    public function findPorArticulo(int $articuloId)
    {
        return Arbolaprobacion_Movimiento::query()
            ->where('articulo_id', $articuloId)
            ->orderBy('nivel')
            ->orderBy('id')
            ->with('enviousuarios')
            ->with('destinatariousuarios')
            ->get();
    }

    /**
     * Recorrido del circuito vigente del artículo para la ficha: árbol usado, cada nivel con sus
     * firmantes y en qué paso está el artículo. Solo lectura.
     *
     * @return array{
     *     habilitado: bool,
     *     estado: string,
     *     arbol: ?array{id: int, nombre: string},
     *     niveles: list<array<string, mixed>>,
     *     resumen: string,
     *     alerta: ?string
     * }
     */
    public function resumenCircuito(int $articuloId): array
    {
        $articulo = Articulo::query()->find($articuloId);
        $resumen = [
            'habilitado' => ArticuloAprobacionAltaSupport::habilitado(),
            'estado' => strtoupper(trim((string) ($articulo->estado ?? ''))),
            'arbol' => null,
            'niveles' => [],
            'resumen' => '',
            'alerta' => null,
        ];
        if (! $articulo) {
            return $resumen;
        }

        // Ciclo vigente: se descartan los movimientos «Sin efecto» de circuitos anteriores.
        $vigentes = $this->findPorArticulo($articuloId)
            ->filter(fn (Arbolaprobacion_Movimiento $m) => $m->estado !== $this->nombreEstadoMovimiento('X'))
            ->values();

        if ($vigentes->isEmpty()) {
            $resumen['resumen'] = 'Sin circuito de aprobación registrado para este artículo.';
            if ($resumen['estado'] === ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE) {
                $resumen['alerta'] = 'Está pendiente pero no tiene ningún movimiento de aprobación: '
                    .'revisar que el árbol de artículos tenga firmantes para su uso y su empresa.';
            }

            return $resumen;
        }

        $arbolId = (int) $vigentes->last()->arbolaprobacion_id;
        $arbol = Arbolaprobacion::query()->find($arbolId);
        $resumen['arbol'] = [
            'id' => $arbolId,
            'nombre' => (string) ($arbol->nombre ?? ('Árbol #'.$arbolId)),
        ];

        $movsArbol = $vigentes->where('arbolaprobacion_id', $arbolId)->values();
        $configuracion = Arbolaprobacion_Nivel::query()
            ->where('arbolaprobacion_id', $arbolId)
            ->with(['usuarios:id,nombre,usuario,suspendido', 'usuarios_orig:id,nombre'])
            ->orderBy('nivel')
            ->orderBy('id')
            ->get();

        $numerosNivel = $configuracion->pluck('nivel')
            ->merge($movsArbol->pluck('nivel'))
            ->map(fn ($n) => (int) $n)
            ->unique()
            ->sort()
            ->values();

        $niveles = [];
        $aquiYaMarcado = false;
        foreach ($numerosNivel as $numero) {
            $movsNivel = $movsArbol->where('nivel', $numero);
            $nivel = $this->armarNivelCircuito($numero, $configuracion->where('nivel', $numero), $movsNivel);

            // El paso «aquí» es el primero que no está aprobado: ahí espera el artículo.
            $nivel['aqui'] = false;
            if (! $aquiYaMarcado && $nivel['estado'] !== 'Aprobado') {
                $nivel['aqui'] = true;
                $aquiYaMarcado = true;
            }
            $niveles[] = $nivel;
        }
        $resumen['niveles'] = $niveles;

        $resumen['resumen'] = $this->textoPosicionCircuito($niveles);

        return $resumen;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Arbolaprobacion_Nivel>  $firmantesConfig
     * @param  \Illuminate\Support\Collection<int, Arbolaprobacion_Movimiento>  $movsNivel
     * @return array<string, mixed>
     */
    private function armarNivelCircuito(int $numero, $firmantesConfig, $movsNivel): array
    {
        $firmantes = $firmantesConfig
            ->filter(fn (Arbolaprobacion_Nivel $f) => (int) ($f->usuario_id ?? 0) > 0)
            ->unique('usuario_id')
            ->map(fn (Arbolaprobacion_Nivel $f) => [
                'nombre' => (string) ($f->usuarios->nombre ?? $f->usuarios->usuario ?? ('Usuario #'.$f->usuario_id)),
                'suspendido' => (bool) ($f->usuarios?->estaSuspendido() ?? false),
                'suplente_de' => $f->usuarios_orig?->nombre,
            ])
            ->values()
            ->all();

        $nivel = [
            'nivel' => $numero,
            'estado' => 'Sin movimiento',
            'quien' => null,
            'fecha' => null,
            'observacion' => null,
            'firmantes' => $firmantes,
        ];

        $rechazo = $movsNivel->first(fn ($m) => $m->estado === $this->nombreEstadoMovimiento('R'));
        if ($rechazo) {
            $nivel['estado'] = 'Rechazado';
            $nivel['quien'] = $this->nombreDestinatario($rechazo);
            $nivel['fecha'] = $this->fechaTexto($rechazo->fechaproceso);
            $nivel['observacion'] = $rechazo->observacion ?: null;

            return $nivel;
        }

        $pendientes = $movsNivel->filter(fn ($m) => $m->estado === $this->nombreEstadoMovimiento('P'));
        if ($pendientes->isNotEmpty()) {
            $nivel['estado'] = 'Pendiente';
            $nivel['quien'] = $pendientes
                ->map(fn ($m) => $this->nombreDestinatario($m))
                ->unique()
                ->implode(', ');
            $nivel['fecha'] = $this->fechaTexto($pendientes->min('fechaenvio'));

            return $nivel;
        }

        $aprobados = $movsNivel->filter(fn ($m) => $m->estado === $this->nombreEstadoMovimiento('A'));
        if ($aprobados->isNotEmpty()) {
            $ultimo = $aprobados->sortByDesc('fechaproceso')->first();
            $nivel['estado'] = 'Aprobado';
            $nivel['quien'] = $ultimo->destinatariousuario_id
                ? $this->nombreDestinatario($ultimo)
                : 'Automático (sin firmante)';
            $nivel['fecha'] = $this->fechaTexto($ultimo->fechaproceso);
        }

        return $nivel;
    }

    /**
     * @param  list<array<string, mixed>>  $niveles
     */
    private function textoPosicionCircuito(array $niveles): string
    {
        if ($niveles === []) {
            return 'El árbol no tiene niveles configurados.';
        }

        foreach ($niveles as $nivel) {
            if ($nivel['estado'] === 'Rechazado') {
                return 'Rechazado en el nivel '.$nivel['nivel'].' por '.($nivel['quien'] ?? '—')
                    .'. Compras debe corregir el artículo y reabrir el circuito.';
            }
            if ($nivel['estado'] === 'Pendiente') {
                return 'Está en el nivel '.$nivel['nivel'].', pendiente de '.($nivel['quien'] ?? '—').'.';
            }
        }

        $todosAprobados = collect($niveles)->every(fn (array $n) => $n['estado'] === 'Aprobado');

        return $todosAprobados
            ? 'Circuito completo: todos los niveles aprobados.'
            : 'Esperando el nivel '.collect($niveles)->first(fn (array $n) => $n['estado'] !== 'Aprobado')['nivel'].'.';
    }

    private function nombreEstadoMovimiento(string $valor): string
    {
        $idx = array_search($valor, array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'), true);

        return (string) (Arbolaprobacion_Movimiento::$enumEstado[$idx]['nombre'] ?? '');
    }

    private function nombreDestinatario(Arbolaprobacion_Movimiento $mov): string
    {
        $u = $mov->destinatariousuarios;

        return (string) ($u->nombre ?? $u->usuario ?? ('Usuario #'.(int) $mov->destinatariousuario_id));
    }

    private function fechaTexto(mixed $fecha): ?string
    {
        return $fecha ? Carbon::parse($fecha)->format('d/m/Y H:i') : null;
    }

    /**
     * Alta: si el circuito está off, no hace nada (queda ACTIVO como hoy).
     * Si está on: deja PENDIENTE y dispara árbol / auto-aprueba según uso.
     */
    public function dispararAlGuardar(int $articuloId): int
    {
        if (! ArticuloAprobacionAltaSupport::habilitado()) {
            return 0;
        }

        $articulo = Articulo::query()->with('usoarticulos')->find($articuloId);
        if (! $articulo) {
            return 0;
        }

        $this->marcarEstado(
            $articuloId,
            ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE,
            'Alta pendiente de aprobación'
        );

        return $this->iniciarCircuito($articuloId, 'insert');
    }

    /**
     * Tras editar, vuelve a abrir el circuito en dos casos:
     * - cambiaron las cuentas contables (artículo ACTIVO, PENDIENTE o RECHAZADO);
     * - cambió el uso y el artículo sigue PENDIENTE: el uso define el árbol, así que el
     *   circuito que ya estaba en curso queda sin efecto y se rearma con el árbol nuevo.
     * La descripción y el resto de la ficha no lo disparan.
     *
     * @param  array<string, mixed>  $antes  snapshot previo (cuentas_fp, uso)
     * @param  array<string, mixed>  $despues
     */
    public function evaluarTrasActualizar(int $articuloId, array $antes, array $despues): int
    {
        if (! ArticuloAprobacionAltaSupport::habilitado()) {
            return 0;
        }

        $articulo = Articulo::query()->find($articuloId);
        if (! $articulo) {
            return 0;
        }

        $cuentasCambio = (string) ($antes['cuentas_fp'] ?? '') !== (string) ($despues['cuentas_fp'] ?? '');
        $usoCambio = array_key_exists('uso', $antes)
            && array_key_exists('uso', $despues)
            && (int) $antes['uso'] !== (int) $despues['uso'];
        if (! $cuentasCambio && ! $usoCambio) {
            return 0;
        }

        $estado = strtoupper(trim((string) ($articulo->estado ?? '')));
        $enCircuito = in_array($estado, [
            ArticuloAprobacionAltaSupport::ESTADO_ACTIVO,
            ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE,
            ArticuloAprobacionAltaSupport::ESTADO_RECHAZADO,
        ], true);

        $reabreCuentas = $cuentasCambio && $enCircuito;
        $reabreUso = $usoCambio && $estado === ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE;
        if (! $reabreCuentas && ! $reabreUso) {
            return 0;
        }

        $motivos = array_filter([
            $reabreCuentas ? 'cuentas contables' : null,
            $reabreUso ? 'uso' : null,
        ]);
        $observacion = 'Cambio de '.implode(' y ', $motivos).': reabre circuito de aprobación';
        $this->anularPendientes($articuloId, $observacion);

        if ($estado !== ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE) {
            $this->marcarEstado(
                $articuloId,
                ArticuloAprobacionAltaSupport::ESTADO_PENDIENTE,
                $observacion
            );
        }

        return $this->iniciarCircuito($articuloId, 'reevaluar');
    }

    public function fingerprintCuentas(int $articuloId): string
    {
        if (! Schema::hasTable('articulo_cuentacontable')) {
            return '';
        }

        $rows = \DB::table('articulo_cuentacontable')
            ->where('articulo_id', $articuloId)
            ->orderBy('empresa_id')
            ->orderBy('tipoimputacion')
            ->orderBy('cuentacontable_id')
            ->get(['empresa_id', 'tipoimputacion', 'cuentacontable_id']);

        $parts = [];
        foreach ($rows as $r) {
            $parts[] = (int) $r->empresa_id.'|'.$r->tipoimputacion.'|'.(int) $r->cuentacontable_id;
        }

        return implode(';', $parts);
    }

    public function iniciarCircuito(int $articuloId, string $operacion): int
    {
        $articulo = Articulo::query()->with('usoarticulos')->find($articuloId);
        if (! $articulo) {
            return 0;
        }

        $modo = $this->modoDesdeUso($articulo);
        if ($modo === ArticuloAprobacionAltaSupport::MODO_AUTO) {
            $this->finalizaTrasArbolCompleto($articuloId, Auth::id());

            return -1;
        }

        return app(\App\Services\Configuracion\ArbolaprobacionService::class)
            ->procesaArbolaprobacion(self::TIPO_COMPROBANTE, $articuloId, $operacion);
    }

    public function procesaArbol(
        int $comprobanteId,
        string $operacion,
        callable $leeAprobacionComprobante,
        callable $buscaProximoNivel,
        callable $enviaCorreo,
    ): int {
        $articulo = Articulo::query()->with(['usoarticulos', 'articulo_cuentacontables'])->find($comprobanteId);
        if (! $articulo) {
            return 0;
        }

        $arbol = $this->resolverArbol($articulo);
        if (! $arbol) {
            Log::warning('articulo_arbol_sin_config', [
                'articulo_id' => $comprobanteId,
                'usoarticulo_id' => (int) ($articulo->usoarticulo_id ?? 0),
            ]);

            return 0;
        }

        $tipoarbol = $this->nombreTipoArbol();
        $monto = 0.0;
        $monedaId = 0;
        $centrocostoId = 0;
        $ref = (string) ($articulo->sku ?? $articulo->id);
        $fecha = Carbon::now()->toDateString();

        while (true) {
            $estadoAprobacionActual = $leeAprobacionComprobante($tipoarbol, $comprobanteId);
            $proximoNivel = $buscaProximoNivel(
                $arbol,
                $centrocostoId,
                $estadoAprobacionActual['nivelactual'],
                $fecha,
                $monto,
                $monedaId
            );

            if ($proximoNivel['proximonivel'] === -1) {
                $this->finalizaTrasArbolCompleto($comprobanteId, Auth::id());

                return -1;
            }

            if ($proximoNivel['proximonivel'] <= 0) {
                return 0;
            }

            if (empty($proximoNivel['proximousuario'])) {
                $this->grabaMovimientoAutomatico($arbol->id, $comprobanteId, (int) $proximoNivel['proximonivel']);

                continue;
            }

            $ip = config('arbolaprobacion.ip_link');
            $hashVisualizar = ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(
                Hash::make('VIS'.$comprobanteId.$fecha.$ref)
            );
            $linkBandeja = function_exists('urlAppAbsoluta')
                ? urlAppAbsoluta('mis-aprobaciones')
                : url('mis-aprobaciones');
            $linkVisualizar = $linkBandeja;

            $nombrePendiente = Arbolaprobacion_Movimiento::$enumEstado[
                array_search('P', array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
            ]['nombre'];
            $uids = $proximoNivel['proximousuarios'] ?? [];
            if (! is_array($uids) || count($uids) === 0) {
                $uids = [$proximoNivel['proximousuario']];
            }
            $uids = array_values(array_unique(array_filter($uids)));

            $ya = Arbolaprobacion_Movimiento::query()
                ->where('articulo_id', $comprobanteId)
                ->where('nivel', $proximoNivel['proximonivel'])
                ->where('estado', $nombrePendiente)
                ->pluck('destinatariousuario_id')
                ->map(fn ($x) => (int) $x)
                ->all();

            foreach ($uids as $uid) {
                $uid = (int) $uid;
                if ($uid <= 0 || in_array($uid, $ya, true)) {
                    continue;
                }

                $hashAprobacion = ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make(
                    self::TIPO_COMPROBANTE.'A'.$comprobanteId.$fecha.$ref.'N'.$estadoAprobacionActual['nivelactual'].'U'.$uid
                ));
                $hashRechazo = ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make(
                    self::TIPO_COMPROBANTE.'R'.$comprobanteId.$fecha.$ref.'N'.$estadoAprobacionActual['nivelactual'].'U'.$uid
                ));
                $linkAprobacion = ArbolAprobacionEnlaceSupport::enlaceAprobar(
                    $ip,
                    self::TIPO_COMPROBANTE,
                    (int) $comprobanteId,
                    $hashAprobacion
                );
                $linkRechazo = ArbolAprobacionEnlaceSupport::enlaceRechazo(
                    $ip,
                    self::TIPO_COMPROBANTE,
                    (int) $comprobanteId,
                    $hashRechazo
                );

                $enviaCorreo($uid, $tipoarbol, $articulo, $linkAprobacion, $linkRechazo, $linkVisualizar, [
                    'link_bandeja' => $linkBandeja,
                    'sku' => $ref,
                ]);

                $this->arbolaprobacionMovimientoRepository->create([
                    'arbolaprobacion_id' => $arbol->id,
                    'fechaenvio' => Carbon::now(),
                    'enviousuario_id' => Auth::id(),
                    'requisicion_id' => null,
                    'ordencompra_id' => null,
                    'solicitudpago_id' => null,
                    'ordenventa_id' => null,
                    'pedido_id' => null,
                    'propuesta_pago_id' => null,
                    'articulo_id' => $comprobanteId,
                    'hashaprobacion' => $hashAprobacion,
                    'hashrechazo' => $hashRechazo,
                    'hashvisualizar' => $hashVisualizar,
                    'nivel' => $proximoNivel['proximonivel'],
                    'destinatariousuario_id' => $uid,
                    'fechaproceso' => null,
                    'estado' => $nombrePendiente,
                    'observacion' => '',
                ]);
            }

            return (int) $proximoNivel['proximonivel'];
        }
    }

    public function finalizaTrasArbolCompleto(int $articuloId, $usuarioId): void
    {
        $this->marcarEstado(
            $articuloId,
            ArticuloAprobacionAltaSupport::ESTADO_ACTIVO,
            'Artículo aprobado — circuito de aprobación completo',
            $usuarioId
        );
    }

    public function rechazaPorRechazo(int $articuloId, $usuarioId, string $observacion): void
    {
        $this->anularPendientes($articuloId, 'Rechazo: '.$observacion);
        $this->marcarEstado(
            $articuloId,
            ArticuloAprobacionAltaSupport::ESTADO_RECHAZADO,
            'Rechazado en árbol — Compras debe corregir y reabrir: '.$observacion,
            $usuarioId
        );
    }

    private function modoDesdeUso(Articulo $articulo): string
    {
        $uso = $articulo->usoarticulos;
        if (! $uso instanceof Usoarticulo) {
            $uso = Usoarticulo::query()->find((int) ($articulo->usoarticulo_id ?? 0));
        }
        $modo = strtolower(trim((string) ($uso->aprobacion_modo ?? ArticuloAprobacionAltaSupport::MODO_DEFAULT)));

        if (! in_array($modo, [
            ArticuloAprobacionAltaSupport::MODO_AUTO,
            ArticuloAprobacionAltaSupport::MODO_ARBOL,
            ArticuloAprobacionAltaSupport::MODO_DEFAULT,
        ], true)) {
            return ArticuloAprobacionAltaSupport::MODO_DEFAULT;
        }

        return $modo;
    }

    private function resolverArbol(Articulo $articulo): ?Arbolaprobacion
    {
        $uso = $articulo->usoarticulos;
        if (! $uso instanceof Usoarticulo) {
            $uso = Usoarticulo::query()->find((int) ($articulo->usoarticulo_id ?? 0));
        }

        $modo = $this->modoDesdeUso($articulo);
        if ($modo === ArticuloAprobacionAltaSupport::MODO_ARBOL) {
            $id = (int) ($uso->arbolaprobacion_id ?? 0);
            if ($id > 0) {
                $arbol = $this->arbolaprobacionRepository->find($id);
                if ($arbol && $this->arbolActivo($arbol)) {
                    return $arbol;
                }
            }
        }

        $tipoarbol = $this->nombreTipoArbol();
        $empresaId = (int) ($articulo->empresa_id ?? 0);
        $coleccion = $empresaId > 0
            ? $this->arbolaprobacionRepository->findPorTipoArbolYEmpresa($tipoarbol, $empresaId)
            : null;

        // Sin empresa en el artículo: mismos firmantes en las tres operativas; se usa la 1.
        if (! $coleccion || ! $coleccion->count()) {
            $coleccion = $this->arbolaprobacionRepository->findPorTipoArbol($tipoarbol);
            if ($coleccion && $coleccion->count()) {
                $deOperativa = $coleccion->filter(fn ($a) => (int) ($a->empresa_id ?? 0) === 1);
                if ($deOperativa->count()) {
                    $coleccion = $deOperativa->values();
                }
            }
        }

        if (! $coleccion || ! $coleccion->count()) {
            return null;
        }

        if ($this->usoEsGastronomia($uso)) {
            $gastro = $coleccion->first(fn ($a) => stripos((string) ($a->nombre ?? ''), 'gastron') !== false);
            if ($gastro) {
                return $gastro;
            }
        }

        $contabilidad = $coleccion->first(function ($a) {
            $nombre = (string) ($a->nombre ?? '');

            return stripos($nombre, 'contadur') !== false
                || stripos($nombre, 'default') !== false;
        });

        return $contabilidad ?: $coleccion->first();
    }

    private function usoEsGastronomia(?Usoarticulo $uso): bool
    {
        $nombre = mb_strtoupper(trim((string) ($uso->nombre ?? '')));

        return $nombre === 'GASTRONOMIA' || $nombre === 'GASTRONOMÍA';
    }

    private function arbolActivo(Arbolaprobacion $arbol): bool
    {
        return strtoupper(trim((string) ($arbol->estado ?? ''))) === 'ACTIVO';
    }

    private function marcarEstado(int $articuloId, string $estado, string $observacion, $usuarioId = null): void
    {
        Articulo::query()->whereKey($articuloId)->update(['estado' => $estado]);

        $uid = (int) ($usuarioId ?: Auth::id() ?: 0);
        $data = [
            'estadofechas' => [Carbon::now()],
            'estados' => [$estado],
            'estadoobservaciones' => [mb_substr($observacion, 0, 250)],
            'estadousuarios' => [$uid > 0 ? $uid : null],
        ];
        $this->articuloEstadoRepository->create($data, $articuloId);
    }

    private function anularPendientes(int $articuloId, string $observacion): void
    {
        $nombrePendiente = Arbolaprobacion_Movimiento::$enumEstado[
            array_search('P', array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
        ]['nombre'];
        $nombreSinEfecto = Arbolaprobacion_Movimiento::$enumEstado[
            array_search('X', array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
        ]['nombre'];

        Arbolaprobacion_Movimiento::query()
            ->where('articulo_id', $articuloId)
            ->where('estado', $nombrePendiente)
            ->update([
                'estado' => $nombreSinEfecto,
                'fechaproceso' => Carbon::now(),
                'observacion' => mb_substr($observacion, 0, 250),
            ]);
    }

    private function grabaMovimientoAutomatico(int $arbolId, int $comprobanteId, int $nivel): void
    {
        $token = self::TIPO_COMPROBANTE.'AUTO'.$comprobanteId.'N'.$nivel.str_replace([' ', ':'], '', microtime(false));
        $nombreAprobado = Arbolaprobacion_Movimiento::$enumEstado[
            array_search('A', array_column(Arbolaprobacion_Movimiento::$enumEstado, 'valor'))
        ]['nombre'];

        $this->arbolaprobacionMovimientoRepository->create([
            'arbolaprobacion_id' => $arbolId,
            'fechaenvio' => Carbon::now(),
            'enviousuario_id' => Auth::id(),
            'requisicion_id' => null,
            'ordencompra_id' => null,
            'solicitudpago_id' => null,
            'ordenventa_id' => null,
            'pedido_id' => null,
            'propuesta_pago_id' => null,
            'articulo_id' => $comprobanteId,
            'hashaprobacion' => ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make($token.'A')),
            'hashrechazo' => ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make($token.'R')),
            'hashvisualizar' => ArbolAprobacionEnlaceSupport::prepararHashAlmacenado(Hash::make($token.'V')),
            'nivel' => $nivel,
            'destinatariousuario_id' => null,
            'fechaproceso' => Carbon::now(),
            'estado' => $nombreAprobado,
            'observacion' => 'Nivel sin usuario (automático)',
        ]);
    }
}
