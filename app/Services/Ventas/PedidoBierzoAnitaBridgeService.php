<?php

namespace App\Services\Ventas;

use App\ApiAnita;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\Pedido_Articulo;
use App\Support\Configuracion\EntornoEmpresaSupport;
use App\Support\Stock\RecepcionProveedorAnitaEscrituraSupport;
use App\Support\Ventas\PedidoBierzoAnitaEscrituraSupport;
use App\Support\Ventas\PedidoBierzoAnitaNumeracionSupport;
use App\Support\Ventas\PedidoOrigenSupport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Réplica ERP → Anita de pedidos El Bierzo (pendmae + pendmov).
 * En otro entorno no hace nada.
 *
 * Pedido nacido en el ERP: sincronizar() reescribe cabecera y líneas (alta siempre; al editar
 * solo si config facturacion.ANITA_PEDIDO_SYNC_AL_EDITAR). Lo que planta ya cargó en Anita
 * (kilos/piezas reales por línea, cajas/unidades reales de cabecera) no se pisa con 0 del ERP.
 *
 * Pedido nacido en Anita: nunca se reescribe. Solo se actualizan campos puntuales
 * (reparto, fecha de entrega, cajas reales) con actualizarCamposPedidoAnita().
 */
class PedidoBierzoAnitaBridgeService
{
    public function habilitado(): bool
    {
        return EntornoEmpresaSupport::esElBierzo();
    }

    /**
     * Borra pendmov + pendmae del pedido en Anita (El Bierzo).
     * No toca el numerador. Si no existe en Anita, no falla.
     */
    public function eliminar(?string $codigo): void
    {
        if (! $this->habilitado()) {
            return;
        }

        $clave = PedidoBierzoAnitaNumeracionSupport::parsearCodigo($codigo);
        if ($clave === null) {
            return;
        }

        $this->eliminarLineas($clave);

        if ($this->leerCabecera($clave) === null) {
            Log::info('pedido.anita.eliminado', [
                'codigo' => (string) $codigo,
                'pendmae' => false,
                'motivo' => 'cabecera_inexistente',
            ]);

            return;
        }

        $this->api()->apiCallEscritura([
            'acc' => 'delete',
            'sistema' => 'ventas',
            'tabla' => 'pendmae',
            'whereArmado' => PedidoBierzoAnitaNumeracionSupport::whereCabecera($clave),
            'curl_timeout' => 45,
        ], 'pedido pendmae delete', 'anita_bridge.fallo', true);

        Log::info('pedido.anita.eliminado', [
            'codigo' => (string) $codigo,
            'nro' => $clave['nro'],
            'pendmae' => true,
        ]);
    }

    /**
     * Graba o actualiza el pedido en Anita. Devuelve el código ERP (puede asignar numeración Anita).
     */
    public function sincronizar(int $pedidoId): string
    {
        if (! $this->habilitado()) {
            $codigo = (string) (Pedido::query()->whereKey($pedidoId)->value('codigo') ?? '');

            return $codigo;
        }

        $pedido = $this->cargar($pedidoId);
        $clave = PedidoBierzoAnitaNumeracionSupport::parsearCodigo($pedido->codigo);
        if ($clave === null) {
            $nro = PedidoBierzoAnitaNumeracionSupport::reservarSiguiente();
            $pedido->codigo = PedidoBierzoAnitaNumeracionSupport::formatearCodigo($nro);
            $pedido->save();
            $clave = PedidoBierzoAnitaNumeracionSupport::parsearCodigo($pedido->codigo);
        }
        if ($clave === null) {
            throw new RuntimeException('No se pudo armar la clave Anita del pedido '.$pedidoId.'.');
        }

        $lineas = $this->lineas($pedido);
        $cabeceraNueva = false;
        $realesConservados = 0;

        try {
            $cabeceraAnita = $this->leerCabecera($clave);
            if ($cabeceraAnita !== null) {
                if (PedidoOrigenSupport::esDeAnita($pedido)) {
                    throw new RuntimeException(
                        'El pedido '.$pedido->codigo.' nació en Anita: no se reescribe desde el ERP.'
                    );
                }

                $lineasAnita = $this->leerLineasAnita($clave);
                if ($this->algunaLineaEntregadaOFacturada($lineasAnita)) {
                    $this->actualizarCabecera($pedido, $clave, $lineas, $cabeceraAnita);
                    Log::info('pedido.anita.lineas_conservadas', [
                        'pedido_id' => $pedidoId,
                        'codigo' => $pedido->codigo,
                    ]);
                } else {
                    $piezasReales = [];
                    [$lineas, $piezasReales, $realesConservados] = $this->aplicarRealesAnitaSiErpVacio($lineas, $lineasAnita);
                    $this->actualizarCabecera($pedido, $clave, $lineas, $cabeceraAnita);
                    $this->reescribirLineas($pedido, $clave, $lineas, $piezasReales);
                }
            } else {
                $this->insertarCabecera($pedido, $clave, $lineas);
                $cabeceraNueva = true;
                // En el alta no hay pendmov: no listar (en El Bierzo esa consulta puede colgar).
                $this->insertarLineas($pedido, $clave, $lineas, []);
            }
        } catch (\Throwable $e) {
            if ($cabeceraNueva) {
                $this->revertirAlta($clave);
            }
            throw new RuntimeException(
                'Error al grabar el pedido en Anita: '.$e->getMessage(),
                0,
                $e
            );
        }

        Log::info('pedido.anita.grabado', [
            'pedido_id' => (int) $pedido->id,
            'codigo' => (string) $pedido->codigo,
            'alta' => $cabeceraNueva,
            'lineas' => $lineas->count(),
            'reales_conservados' => $realesConservados,
        ]);

        return (string) $pedido->codigo;
    }

    /**
     * Pedido nacido en Anita: actualiza solo los campos pedidos, sin tocar líneas, pesada ni bonificación.
     * Reparto y fecha van a cabecera y a cada línea (penv_reparto manda en los listados por reparto).
     *
     * @param  array{expreso?: int, fecha_entrega?: int, caja_reales?: int}  $campos  valores Anita (fecha Ymd)
     */
    public function actualizarCamposPedidoAnita(string $codigo, array $campos): void
    {
        if (! $this->habilitado() || $campos === []) {
            return;
        }

        $clave = PedidoBierzoAnitaNumeracionSupport::parsearCodigo($codigo);
        if ($clave === null) {
            throw new RuntimeException('Código de pedido inválido para Anita: '.$codigo.'.');
        }
        if ($this->leerCabecera($clave) === null) {
            throw new RuntimeException('El pedido '.$codigo.' no existe en Anita.');
        }

        $cabecera = [];
        $lineas = [];
        if (array_key_exists('expreso', $campos)) {
            $expreso = RecepcionProveedorAnitaEscrituraSupport::enteroSql(max(0, (int) $campos['expreso']));
            $cabecera['penm_expreso'] = $expreso;
            $lineas['penv_reparto'] = $expreso;
        }
        if (array_key_exists('fecha_entrega', $campos)) {
            $fecha = (int) $campos['fecha_entrega'];
            if ($fecha < 20000101) {
                throw new RuntimeException('Fecha de entrega inválida para Anita.');
            }
            $cabecera['penm_fecha_ent'] = RecepcionProveedorAnitaEscrituraSupport::enteroSql($fecha);
            $lineas['penv_fecha_ent'] = RecepcionProveedorAnitaEscrituraSupport::enteroSql($fecha);
        }
        if (array_key_exists('caja_reales', $campos)) {
            $cabecera['penm_caja_reales'] = RecepcionProveedorAnitaEscrituraSupport::decimalSql(max(0, (int) $campos['caja_reales']));
        }

        if ($cabecera !== []) {
            $this->api()->apiCallEscritura([
                'acc' => 'update',
                'sistema' => 'ventas',
                'tabla' => 'pendmae',
                'valores' => RecepcionProveedorAnitaEscrituraSupport::updateSet($cabecera),
                'whereArmado' => PedidoBierzoAnitaNumeracionSupport::whereCabecera($clave),
                'curl_timeout' => 45,
            ], 'pedido pendmae update campos', 'anita_bridge.fallo', true);
        }
        if ($lineas !== []) {
            $this->api()->apiCallEscritura([
                'acc' => 'update',
                'sistema' => 'ventas',
                'tabla' => 'pendmov',
                'valores' => RecepcionProveedorAnitaEscrituraSupport::updateSet($lineas),
                'whereArmado' => PedidoBierzoAnitaNumeracionSupport::whereLineas($clave),
                'curl_timeout' => 45,
            ], 'pedido pendmov update campos', 'anita_bridge.fallo', true);
        }

        Log::info('pedido.anita.campos_actualizados', [
            'codigo' => $codigo,
            'campos' => $campos,
        ]);
    }

    private function cargar(int $pedidoId): Pedido
    {
        $pedido = Pedido::query()
            ->with([
                'clientes.vendedores',
                'clientes.zonavtas',
                'condicionesdeventa',
                'vendedores',
                'zonavtas',
                'transportes',
                'pedido_articulos.articulos.categorias',
                'pedido_articulos.articulos.unidadesdemedidas',
                'pedido_articulos.articulos.impuestos',
                'pedido_articulos.monedas',
            ])
            ->find($pedidoId);

        if ($pedido === null) {
            throw new RuntimeException('Pedido '.$pedidoId.' inexistente.');
        }

        return $pedido;
    }

    /**
     * @return Collection<int, Pedido_Articulo>
     */
    private function lineas(Pedido $pedido): Collection
    {
        return $pedido->pedido_articulos
            ->filter(static fn (Pedido_Articulo $linea): bool => (int) ($linea->articulo_id ?? 0) > 0 && $linea->articulos !== null)
            ->sortBy(static fn (Pedido_Articulo $linea): string => sprintf('%08d-%08d', (int) $linea->numeroitem, (int) $linea->id))
            ->values();
    }

    /**
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     */
    private function leerCabecera(array $clave): ?object
    {
        $filas = $this->listar(
            'pendmae',
            'penm_nro, penm_caja_reales, penm_unid_reales',
            PedidoBierzoAnitaNumeracionSupport::whereCabecera($clave),
            'pedido pendmae existe'
        );

        return $filas[0] ?? null;
    }

    /**
     * Una sola lectura de pendmov por grabación (en El Bierzo esa consulta es lenta).
     *
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     * @return list<object>
     */
    private function leerLineasAnita(array $clave): array
    {
        return $this->listar(
            'pendmov',
            'penv_orden, penv_articulo, penv_kilos_reales, penv_piezas_reales, penv_cantentr, penv_cantfact',
            PedidoBierzoAnitaNumeracionSupport::whereLineas($clave),
            'pedido pendmov actual'
        );
    }

    /**
     * @param  list<object>  $lineasAnita
     */
    private function algunaLineaEntregadaOFacturada(array $lineasAnita): bool
    {
        foreach ($lineasAnita as $fila) {
            if ((float) ($fila->penv_cantentr ?? 0) > 0.00001 || (float) ($fila->penv_cantfact ?? 0) > 0.00001) {
                return true;
            }
        }

        return false;
    }

    /**
     * Si el ERP manda pesada 0 y Anita ya pesó ese SKU, reutilizar kilos y piezas reales de Anita.
     *
     * @param  Collection<int, Pedido_Articulo>  $lineas
     * @param  list<object>  $lineasAnita
     * @return array{0: Collection<int, Pedido_Articulo>, 1: array<int, float>, 2: int} líneas, piezas reales por id de línea, cantidad conservada
     */
    private function aplicarRealesAnitaSiErpVacio(Collection $lineas, array $lineasAnita): array
    {
        $porSku = [];
        foreach ($lineasAnita as $fila) {
            $sku = $this->skuNormalizado((string) ($fila->penv_articulo ?? ''));
            $kilos = (float) ($fila->penv_kilos_reales ?? 0);
            if ($sku === '' || $kilos <= 0.00001) {
                continue;
            }
            $porSku[$sku][] = ['kilos' => $kilos, 'piezas' => (float) ($fila->penv_piezas_reales ?? 0)];
        }
        if ($porSku === []) {
            return [$lineas, [], 0];
        }

        $piezasReales = [];
        $conservadas = 0;
        foreach ($lineas as $linea) {
            if ((float) ($linea->pesada ?? 0) > 0.00001) {
                continue;
            }
            $sku = $this->skuNormalizado((string) (optional($linea->articulos)->sku ?? ''));
            if ($sku === '' || empty($porSku[$sku])) {
                continue;
            }
            $real = array_shift($porSku[$sku]);
            $linea->pesada = $real['kilos'];
            $piezasReales[(int) $linea->id] = $real['piezas'];
            $conservadas++;
        }

        return [$lineas, $piezasReales, $conservadas];
    }

    private function skuNormalizado(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return '';
        }

        return RecepcionProveedorAnitaEscrituraSupport::skuAnita13($sku);
    }

    /**
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     * @param  Collection<int, Pedido_Articulo>  $lineas
     */
    private function insertarCabecera(Pedido $pedido, array $clave, Collection $lineas): void
    {
        $insert = PedidoBierzoAnitaEscrituraSupport::cabeceraInsert($pedido, $clave, $lineas, true);
        $this->api()->apiCallEscritura([
            'acc' => 'insert',
            'sistema' => 'ventas',
            'tabla' => 'pendmae',
            'campos' => $insert['campos'],
            'valores' => $insert['valores'],
            'curl_timeout' => 45,
        ], 'pedido pendmae insert');
    }

    /**
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     * @param  Collection<int, Pedido_Articulo>  $lineas
     */
    private function actualizarCabecera(Pedido $pedido, array $clave, Collection $lineas, object $cabeceraAnita): void
    {
        $this->api()->apiCallEscritura([
            'acc' => 'update',
            'sistema' => 'ventas',
            'tabla' => 'pendmae',
            'valores' => PedidoBierzoAnitaEscrituraSupport::cabeceraUpdateSet($pedido, $clave, $lineas, [
                'caja_reales' => (float) ($cabeceraAnita->penm_caja_reales ?? 0),
                'unid_reales' => (float) ($cabeceraAnita->penm_unid_reales ?? 0),
            ]),
            'whereArmado' => PedidoBierzoAnitaNumeracionSupport::whereCabecera($clave),
            'curl_timeout' => 45,
        ], 'pedido pendmae update', 'anita_bridge.fallo', true);
    }

    /**
     * Borra y vuelve a insertar las líneas. Si se corta a mitad, reintenta una vez completo
     * para no dejar el pedido con renglones de menos en Anita.
     *
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     * @param  Collection<int, Pedido_Articulo>  $lineas
     * @param  array<int, float>  $piezasReales
     */
    private function reescribirLineas(Pedido $pedido, array $clave, Collection $lineas, array $piezasReales): void
    {
        try {
            $this->eliminarLineas($clave);
            $this->insertarLineas($pedido, $clave, $lineas, $piezasReales);
        } catch (\Throwable $primero) {
            Log::warning('pedido.anita.lineas_reintento', [
                'codigo' => (string) $pedido->codigo,
                'error' => $primero->getMessage(),
            ]);
            try {
                $this->eliminarLineas($clave);
                $this->insertarLineas($pedido, $clave, $lineas, $piezasReales);
            } catch (\Throwable $segundo) {
                Log::error('pedido.anita.lineas_incompletas', [
                    'codigo' => (string) $pedido->codigo,
                    'error' => $segundo->getMessage(),
                ]);
                throw new RuntimeException(
                    'Anita puede haber quedado con renglones incompletos del pedido '.$pedido->codigo
                    .'. Vuelva a guardar el pedido. Detalle: '.$segundo->getMessage(),
                    0,
                    $segundo
                );
            }
        }
    }

    /**
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     */
    private function eliminarLineas(array $clave): void
    {
        $this->api()->apiCallEscritura([
            'acc' => 'delete',
            'sistema' => 'ventas',
            'tabla' => 'pendmov',
            'whereArmado' => PedidoBierzoAnitaNumeracionSupport::whereLineas($clave),
            'curl_timeout' => 45,
        ], 'pedido pendmov delete');
    }

    /**
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     * @param  Collection<int, Pedido_Articulo>  $lineas
     * @param  array<int, float>  $piezasReales  id de línea => piezas reales conservadas de Anita
     */
    private function insertarLineas(Pedido $pedido, array $clave, Collection $lineas, array $piezasReales): void
    {
        $cliente6 = PedidoBierzoAnitaEscrituraSupport::cliente6($pedido);
        $vendedor = max(0, (int) (optional($pedido->vendedores)->codigo ?? optional(optional($pedido->clientes)->vendedores)->codigo));
        $zona = max(0, (int) (optional($pedido->zonavtas)->codigo ?? optional(optional($pedido->clientes)->zonavtas)->codigo));
        $reparto = max(0, (int) (optional($pedido->transportes)->codigo));
        $fecha = (int) ($pedido->fecha?->format('Ymd') ?: date('Ymd'));
        $fechaEntrega = (int) (($pedido->fechaentrega ?: $pedido->fecha)?->format('Ymd') ?: $fecha);

        $orden = 0;
        foreach ($lineas as $linea) {
            $insert = PedidoBierzoAnitaEscrituraSupport::lineaInsert(
                $linea,
                $clave,
                $orden,
                $cliente6,
                $vendedor,
                $zona,
                $reparto,
                $fecha,
                $fechaEntrega,
                $piezasReales[(int) $linea->id] ?? null,
            );
            $this->api()->apiCallEscritura([
                'acc' => 'insert',
                'sistema' => 'ventas',
                'tabla' => 'pendmov',
                'campos' => $insert['campos'],
                'valores' => $insert['valores'],
                'curl_timeout' => 45,
            ], 'pedido pendmov insert');
            $orden++;
        }
    }

    /**
     * @param  array{tipo: string, letra: string, sucursal: int, nro: int}  $clave
     */
    private function revertirAlta(array $clave): void
    {
        try {
            $this->eliminarLineas($clave);
            $this->api()->apiCallEscritura([
                'acc' => 'delete',
                'sistema' => 'ventas',
                'tabla' => 'pendmae',
                'whereArmado' => PedidoBierzoAnitaNumeracionSupport::whereCabecera($clave),
                'curl_timeout' => 45,
            ], 'pedido pendmae revertir alta');
        } catch (\Throwable $e) {
            Log::warning('pedido.anita.revertir_alta', [
                'nro' => $clave['nro'] ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<object>
     */
    private function listar(string $tabla, string $campos, string $where, string $contexto): array
    {
        $raw = $this->api()->apiCallEscritura([
            'acc' => 'list',
            'sistema' => 'ventas',
            'tabla' => $tabla,
            'campos' => $campos,
            'whereArmado' => $where,
            // Lecturas de sync: no usar ANITA_BRIDGE_TIMEOUT (300s) ni reintentar
            // hasta agotar el banner de grabación.
            'curl_timeout' => 20,
        ], $contexto);
        $parsed = ApiAnita::parsearRespuestaLista($raw);
        if (($parsed['error_lectura'] ?? null) !== null) {
            throw new RuntimeException($parsed['error_lectura']);
        }

        return $parsed['filas'] ?? [];
    }

    private function api(): ApiAnita
    {
        return new ApiAnita();
    }
}
