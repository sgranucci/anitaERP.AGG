<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente_Entrega;
use App\Models\Ventas\ComprobanteImpresionCopia;
use App\Models\Ventas\ComprobanteImpresionFormularioLinea;
use App\Models\Ventas\ComprobanteImpresionPrograma;
use App\Models\Ventas\ComprobanteImpresionRegla;
use App\Models\Ventas\Pedido;
use App\Models\Ventas\Remito;
use App\Models\Ventas\Venta;

final class ComprobanteImpresionResolverSupport
{
    /**
     * @return array{programa: ?ComprobanteImpresionPrograma, motivo: string, empresa_id: ?int, transporte_id: ?int, provincia_entrega_id: ?int, vendedor_id: ?int, cliente_id: ?int, origen_documento: ?string}
     */
    public static function contextoDesdeVenta(Venta $venta): array
    {
        $venta->loadMissing(['puntoventas', 'transportes']);
        $empresaId = $venta->puntoventas->empresa_id ?? null;
        $transporteId = $venta->transporte_id ? (int) $venta->transporte_id : null;
        $provinciaId = self::provinciaEntregaId(
            $venta->cliente_entrega_id ? (int) $venta->cliente_entrega_id : null
        );
        $vendedorId = $venta->vendedor_id ? (int) $venta->vendedor_id : null;
        $clienteId = $venta->cliente_id ? (int) $venta->cliente_id : null;

        return self::resolver(
            $empresaId ? (int) $empresaId : null,
            $transporteId,
            $provinciaId,
            $vendedorId,
            ComprobanteImpresionFormulario::FACTURA,
            $clienteId
        );
    }

    /**
     * @return array{programa: ?ComprobanteImpresionPrograma, motivo: string, empresa_id: ?int, transporte_id: ?int, provincia_entrega_id: ?int, vendedor_id: ?int, cliente_id: ?int, origen_documento: ?string}
     */
    public static function contextoDesdePedido(Pedido $pedido): array
    {
        $pedido->loadMissing(['transportes', 'vendedores']);
        $empresaId = $pedido->vendedores->empresa_id ?? null;
        $transporteId = $pedido->transporte_id ? (int) $pedido->transporte_id : null;
        $provinciaId = self::provinciaEntregaId(
            $pedido->cliente_entrega_id ? (int) $pedido->cliente_entrega_id : null
        );
        $vendedorId = $pedido->vendedor_id ? (int) $pedido->vendedor_id : null;
        $clienteId = $pedido->cliente_id ? (int) $pedido->cliente_id : null;

        return self::resolver(
            $empresaId ? (int) $empresaId : null,
            $transporteId,
            $provinciaId,
            $vendedorId,
            ComprobanteImpresionFormulario::PEDIDO,
            $clienteId
        );
    }

    /**
     * @return array{programa: ?ComprobanteImpresionPrograma, motivo: string, empresa_id: ?int, transporte_id: ?int, provincia_entrega_id: ?int, vendedor_id: ?int, cliente_id: ?int, origen_documento: ?string}
     */
    public static function contextoDesdeRemito(Remito $remito): array
    {
        $remito->loadMissing(['transportes', 'puntoventas']);
        $empresaId = $remito->puntoventas->empresa_id ?? null;
        $transporteId = $remito->transporte_id ? (int) $remito->transporte_id : null;
        $provinciaId = self::provinciaEntregaId(
            $remito->cliente_entrega_id ? (int) $remito->cliente_entrega_id : null
        );
        $vendedorId = $remito->vendedor_id ? (int) $remito->vendedor_id : null;
        $clienteId = $remito->cliente_id ? (int) $remito->cliente_id : null;

        return self::resolver(
            $empresaId ? (int) $empresaId : null,
            $transporteId,
            $provinciaId,
            $vendedorId,
            ComprobanteImpresionFormulario::REMITO,
            $clienteId
        );
    }

    /**
     * @return array{programa: ?ComprobanteImpresionPrograma, motivo: string, empresa_id: ?int, transporte_id: ?int, provincia_entrega_id: ?int, vendedor_id: ?int, cliente_id: ?int, origen_documento: ?string}
     */
    public static function resolver(
        ?int $empresaId,
        ?int $transporteId,
        ?int $provinciaEntregaId,
        ?int $vendedorId = null,
        ?string $origenDocumento = null,
        ?int $clienteId = null
    ): array {
        $origenDocumento = self::normalizarOrigenDocumento($origenDocumento);

        $reglas = ComprobanteImpresionRegla::query()
            ->with('programa.formularios.copias.salida')
            ->orderByDesc('prioridad')
            ->get()
            ->filter(fn (ComprobanteImpresionRegla $r) => self::programaAplicaAEmpresa($r->programa, $empresaId))
            ->filter(fn (ComprobanteImpresionRegla $r) => self::programaAplicaAOrigen($r->programa, $origenDocumento))
            ->values();

        $candidatos = self::candidatosResolucion(
            $reglas,
            $clienteId,
            $vendedorId,
            $provinciaEntregaId,
            $transporteId,
            $empresaId
        );

        foreach ($candidatos as [$clave, $valor]) {
            if ($clave !== ComprobanteImpresionReglaClave::DEFAULT && ($valor === null || $valor <= 0)) {
                continue;
            }
            $regla = $reglas
                ->filter(function (ComprobanteImpresionRegla $r) use ($clave, $valor) {
                    if ($r->clave !== $clave) {
                        return false;
                    }
                    if ($clave === ComprobanteImpresionReglaClave::DEFAULT) {
                        return true;
                    }

                    return (int) $r->valor_id === (int) $valor;
                })
                ->sortByDesc(fn (ComprobanteImpresionRegla $r) => $r->programa && $r->programa->empresa_id ? 1 : 0)
                ->first();
            if ($regla && $regla->programa) {
                return [
                    'programa' => $regla->programa,
                    'motivo' => ComprobanteImpresionReglaClave::etiquetas()[$clave].($valor ? ' #'.$valor : ''),
                    'empresa_id' => $empresaId,
                    'transporte_id' => $transporteId,
                    'provincia_entrega_id' => $provinciaEntregaId,
                    'vendedor_id' => $vendedorId,
                    'cliente_id' => $clienteId,
                    'origen_documento' => $origenDocumento,
                ];
            }
        }

        $fallback = ComprobanteImpresionPrograma::query()
            ->with('formularios.copias.salida')
            ->where('codigo', 'DEFAULT')
            ->get()
            ->filter(fn (ComprobanteImpresionPrograma $p) => self::programaAplicaAEmpresa($p, $empresaId))
            ->sortByDesc(fn (ComprobanteImpresionPrograma $p) => $p->empresa_id ? 1 : 0)
            ->first();

        $motivo = $fallback ? 'Programa DEFAULT (sin regla)' : 'Sin programa configurado';
        if ($fallback === null) {
            // La empresa del comprobante no tiene programa. El DEFAULT de la
            // instalación cubre ese caso: si no, la sesión queda sin copias
            // y Ejecutar / PDF salen inhabilitados.
            $fallback = ComprobanteImpresionPrograma::query()
                ->with('formularios.copias.salida')
                ->where('codigo', 'DEFAULT')
                ->get()
                ->sortBy(fn (ComprobanteImpresionPrograma $p) => $p->empresa_id ? 1 : 0)
                ->first();
            if ($fallback) {
                $motivo = 'Programa DEFAULT (la empresa del comprobante no tiene programa propio)';
            }
        }

        return [
            'programa' => $fallback,
            'motivo' => $motivo,
            'empresa_id' => $empresaId,
            'transporte_id' => $transporteId,
            'provincia_entrega_id' => $provinciaEntregaId,
            'vendedor_id' => $vendedorId,
            'cliente_id' => $clienteId,
            'origen_documento' => $origenDocumento,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function pack(
        ComprobanteImpresionPrograma $programa,
        array $documentosDisponibles,
        string $modo = 'OPERATIVO',
        ?string $soloFormulario = null,
        bool $soloOriginal = false
    ): array {
        $lineas = [];
        foreach ($programa->formularios as $form) {
            if ($soloFormulario !== null && $form->formulario !== $soloFormulario) {
                continue;
            }
            if (empty($documentosDisponibles[$form->formulario])) {
                continue;
            }
            foreach ($form->copias as $copia) {
                if ($soloOriginal && ! self::esOriginal($copia)) {
                    continue;
                }
                if ($modo === 'CONSULTA' && $form->formulario === ComprobanteImpresionFormulario::FACTURA && ! self::esOriginal($copia)) {
                    continue;
                }
                $lineas[] = self::lineaPack($form, $copia, $documentosDisponibles[$form->formulario]);
            }
        }

        return $lineas;
    }

    /**
     * Si el programa de las reglas no trae Envío, suma las copias de Envío
     * de otro programa de la misma empresa. En la sesión se eligen con Incluir,
     * igual que Factura y Remito. Sin ninguna línea Envío cargada, no inventa copias.
     *
     * @param  list<array<string, mixed>>  $pack
     * @param  array<string, array{id: int, codigo: string, fecha: string}>  $documentosDisponibles
     * @return list<array<string, mixed>>
     */
    public static function anexarEnvioAlPack(
        array $pack,
        ?int $empresaId,
        array $documentosDisponibles,
        ?string $soloFormulario,
        bool $soloOriginal
    ): array {
        if ($soloFormulario !== null && $soloFormulario !== ComprobanteImpresionFormulario::ENVIO) {
            return $pack;
        }
        $documento = $documentosDisponibles[ComprobanteImpresionFormulario::ENVIO] ?? null;
        if (! is_array($documento) || (int) ($documento['id'] ?? 0) <= 0) {
            return $pack;
        }
        foreach ($pack as $linea) {
            if (($linea['formulario'] ?? '') === ComprobanteImpresionFormulario::ENVIO) {
                return $pack;
            }
        }

        $formEnvio = self::formularioEnvioCanonico($empresaId);
        if (! $formEnvio) {
            return $pack;
        }

        foreach ($formEnvio->copias as $copia) {
            if ($soloOriginal && ! self::esOriginal($copia)) {
                continue;
            }
            $pack[] = self::lineaPack($formEnvio, $copia, $documento);
        }

        return $pack;
    }

    /**
     * Programas de cliente/factura a veces no declaran Remito ni Pedido.
     * Al imprimir remito/pedido (o pack remito sin FAC) el pack quedaba vacío
     * y la sesión no imprimía ni descargaba. Completa con las copias del DEFAULT.
     *
     * No usar al facturar con programa solo-FACTURA (ej. INC SA / CINAMIG): ahí el
     * programa manda y no hay que anexar remito/pedido del DEFAULT.
     *
     * @param  list<array<string, mixed>>  $pack
     * @param  array<string, array{id: int, codigo: string, fecha: string}>  $documentosDisponibles
     * @return list<array<string, mixed>>
     */
    public static function anexarFormulariosFaltantesDesdeDefault(
        array $pack,
        ?int $empresaId,
        array $documentosDisponibles,
        ?string $soloFormulario,
        bool $soloOriginal,
        bool $completarDesdeDefault = true
    ): array {
        if (! $completarDesdeDefault) {
            return $pack;
        }

        $formulariosEnPack = [];
        foreach ($pack as $linea) {
            $form = (string) ($linea['formulario'] ?? '');
            if ($form !== '') {
                $formulariosEnPack[$form] = true;
            }
        }

        $default = self::programaDefaultCanonico($empresaId);
        if (! $default) {
            return $pack;
        }

        foreach ($default->formularios as $form) {
            $codigoForm = (string) ($form->formulario ?? '');
            if ($codigoForm === '' || $codigoForm === ComprobanteImpresionFormulario::ENVIO) {
                continue;
            }
            if ($soloFormulario !== null && $codigoForm !== $soloFormulario) {
                continue;
            }
            if (isset($formulariosEnPack[$codigoForm])) {
                continue;
            }
            $documento = $documentosDisponibles[$codigoForm] ?? null;
            if (! is_array($documento) || (int) ($documento['id'] ?? 0) <= 0) {
                continue;
            }
            if ($form->copias->isEmpty()) {
                continue;
            }
            foreach ($form->copias as $copia) {
                if ($soloOriginal && ! self::esOriginal($copia)) {
                    continue;
                }
                $pack[] = self::lineaPack($form, $copia, $documento);
            }
            $formulariosEnPack[$codigoForm] = true;
        }

        return $pack;
    }

    /**
     * Programa DEFAULT de la empresa (o el genérico de instalación).
     */
    public static function programaDefaultCanonico(?int $empresaId): ?ComprobanteImpresionPrograma
    {
        return ComprobanteImpresionPrograma::query()
            ->with('formularios.copias.salida')
            ->where('codigo', 'DEFAULT')
            ->get()
            ->filter(fn (ComprobanteImpresionPrograma $p) => self::programaAplicaAEmpresa($p, $empresaId))
            ->sortByDesc(fn (ComprobanteImpresionPrograma $p) => $p->empresa_id ? 1 : 0)
            ->first()
            ?: ComprobanteImpresionPrograma::query()
                ->with('formularios.copias.salida')
                ->where('codigo', 'DEFAULT')
                ->get()
                ->sortBy(fn (ComprobanteImpresionPrograma $p) => $p->empresa_id ? 1 : 0)
                ->first();
    }

    /**
     * Línea Envío que se presta a los programas que no la tienen.
     * Prioriza el marcado como plan con envíos; si ninguno lo está, el que tenga el comprobante cargado.
     */
    public static function formularioEnvioCanonico(?int $empresaId): ?ComprobanteImpresionFormularioLinea
    {
        $programa = ComprobanteImpresionPrograma::query()
            ->with('formularios.copias.salida')
            ->get()
            ->filter(fn (ComprobanteImpresionPrograma $p) => self::programaAplicaAEmpresa($p, $empresaId))
            ->filter(function (ComprobanteImpresionPrograma $p) {
                return $p->formularios->contains(function ($form) {
                    return ($form->formulario ?? '') === ComprobanteImpresionFormulario::ENVIO
                        && $form->copias->isNotEmpty();
                });
            })
            ->sortByDesc(fn (ComprobanteImpresionPrograma $p) => ($p->plan_con_envios ? 2 : 0) + ($p->empresa_id ? 1 : 0))
            ->first();

        if (! $programa) {
            return null;
        }

        return $programa->formularios->first(function ($form) {
            return ($form->formulario ?? '') === ComprobanteImpresionFormulario::ENVIO
                && $form->copias->isNotEmpty();
        });
    }

    /**
     * @param  array{id: int, codigo: string, fecha: string, nombre?: string, cuit?: string}  $documento
     * @return array<string, mixed>
     */
    private static function lineaPack(
        ComprobanteImpresionFormularioLinea $form,
        ComprobanteImpresionCopia $copia,
        array $documento
    ): array {
        $comando = $copia->salida->comando ?? '';
        $esMail = (bool) ($copia->salida?->envio_mail ?? false);
        $esArchivo = ! $esMail && ComprobanteImpresionNasPathSupport::esSalidaArchivo($comando);
        $destino = $esArchivo
            ? ComprobanteImpresionNasPathSupport::destino(
                $form->formulario,
                $documento['fecha'],
                $documento['codigo'],
                $documento['nombre'] ?? null,
                $documento['cuit'] ?? null,
            )
            : null;
        $medio = $esMail ? 'MAIL' : ($esArchivo ? 'ARCHIVO' : 'IMPRESORA');

        return [
            'formulario' => $form->formulario,
            'formulario_etiqueta' => ComprobanteImpresionFormulario::etiquetas()[$form->formulario] ?? $form->formulario,
            'copia_id' => $copia->id,
            'copia_codigo' => $copia->codigo,
            'leyenda' => $copia->leyenda,
            'destinatario' => $copia->destinatario,
            'salida_id' => $copia->salida_id,
            'salida_nombre' => $copia->salida->nombre ?? 'Heredar usuario',
            'incluir_en_pdf_sesion' => $esMail || $esArchivo ? false : (bool) $copia->incluir_en_pdf_sesion,
            'medio' => $medio,
            'es_mail' => $esMail,
            'es_nas' => $esArchivo,
            'destino_path' => $destino,
            'documento_id' => $documento['id'],
            'documento_codigo' => $documento['codigo'],
            'documento_fecha' => $documento['fecha'],
            'documento_cuit' => $documento['cuit'] ?? null,
            'documento_nombre' => $documento['nombre'] ?? null,
            'venta_id_directa' => (int) ($documento['venta_id_directa'] ?? 0) ?: null,
        ];
    }

    private static function esOriginal(ComprobanteImpresionCopia $copia): bool
    {
        $codigo = strtoupper((string) $copia->codigo);
        $leyenda = strtoupper((string) $copia->leyenda);

        return $codigo === 'ORI' || $codigo === 'ORIGINAL' || $leyenda === 'ORIGINAL';
    }

    private static function programaAplicaAEmpresa(?ComprobanteImpresionPrograma $programa, ?int $empresaId): bool
    {
        if (! $programa) {
            return false;
        }
        $progEmp = $programa->empresa_id ? (int) $programa->empresa_id : null;
        if ($progEmp === null) {
            return true;
        }
        if ($empresaId === null || $empresaId <= 0) {
            return false;
        }

        return $progEmp === (int) $empresaId;
    }

    /**
     * El cliente sigue primero. Si el transporte tiene un programa marcado
     * para prevalecer, ese transporte se resuelve antes que el vendedor.
     * El resto de los transportes conserva el orden de siempre.
     *
     * @param  \Illuminate\Support\Collection<int, ComprobanteImpresionRegla>  $reglas
     * @return list<array{0: string, 1: ?int}>
     */
    private static function candidatosResolucion(
        $reglas,
        ?int $clienteId,
        ?int $vendedorId,
        ?int $provinciaEntregaId,
        ?int $transporteId,
        ?int $empresaId
    ): array {
        $transportePrevalece = (int) $transporteId > 0 && $reglas->contains(
            function (ComprobanteImpresionRegla $regla) use ($transporteId) {
                if ($regla->clave !== ComprobanteImpresionReglaClave::TRANSPORTE) {
                    return false;
                }
                if ((int) $regla->valor_id !== (int) $transporteId) {
                    return false;
                }

                return ! empty($regla->programa?->prevalece_sobre_vendedor);
            }
        );

        $candidatos = [
            [ComprobanteImpresionReglaClave::CLIENTE, $clienteId],
        ];
        if ($transportePrevalece) {
            $candidatos[] = [ComprobanteImpresionReglaClave::TRANSPORTE, $transporteId];
        }
        $candidatos[] = [ComprobanteImpresionReglaClave::VENDEDOR, $vendedorId];
        $candidatos[] = [ComprobanteImpresionReglaClave::PROVINCIA_ENTREGA, $provinciaEntregaId];
        if (! $transportePrevalece) {
            $candidatos[] = [ComprobanteImpresionReglaClave::TRANSPORTE, $transporteId];
        }
        $candidatos[] = [ComprobanteImpresionReglaClave::EMPRESA, $empresaId];
        $candidatos[] = [ComprobanteImpresionReglaClave::DEFAULT, null];

        return $candidatos;
    }

    /**
     * null en origen_aplicable = cualquier origen de sesión.
     * REMITO = solo cuando el contexto se armó desde remito.
     */
    private static function programaAplicaAOrigen(?ComprobanteImpresionPrograma $programa, ?string $origenDocumento): bool
    {
        if (! $programa) {
            return false;
        }

        $aplicable = self::normalizarOrigenDocumento($programa->origen_aplicable ?? null);
        if ($aplicable === null) {
            return true;
        }

        return $aplicable === $origenDocumento;
    }

    private static function normalizarOrigenDocumento(mixed $origen): ?string
    {
        $valor = strtoupper(trim((string) ($origen ?? '')));
        if ($valor === '') {
            return null;
        }

        $permitidos = [
            ComprobanteImpresionFormulario::FACTURA,
            ComprobanteImpresionFormulario::REMITO,
            ComprobanteImpresionFormulario::PEDIDO,
        ];

        return in_array($valor, $permitidos, true) ? $valor : null;
    }

    /**
     * Pedido, mostrador y picking: abrir la sesión al facturar.
     * El programa lo hace para todos. Si está apagado, lo decide el tilde
     * del usuario que factura, y el papel sale por la impresora de ese usuario.
     */
    public static function dispararProcesoImpresionAlFacturar(?int $ventaId, ?int $remitoId, ?int $pedidoId): bool
    {
        $programa = self::programaDesdeDocumentos((int) $ventaId, (int) $remitoId, (int) $pedidoId);
        if (! $programa) {
            return false;
        }
        if ($programa->permite_disparo_al_grabar) {
            return true;
        }

        return ComprobanteImpresionSalidaUsuarioSupport::usuarioActualDisparaAlGrabar();
    }

    /**
     * Si el programa pide mandar a impresora al facturar (vs. quedarse en la sesión).
     */
    public static function enviarAutomaticoAlFacturar(?int $ventaId, ?int $remitoId, ?int $pedidoId): bool
    {
        $programa = self::programaDesdeDocumentos((int) $ventaId, (int) $remitoId, (int) $pedidoId);
        if (! $programa) {
            return true;
        }

        return (bool) $programa->enviar_automatico_al_facturar;
    }

    public static function programaDesdeDocumentos(int $ventaId, int $remitoId, int $pedidoId): ?ComprobanteImpresionPrograma
    {
        if ($ventaId > 0) {
            $venta = Venta::query()->with(['puntoventas', 'transportes'])->find($ventaId);
            if ($venta) {
                return self::contextoDesdeVenta($venta)['programa'] ?? null;
            }
        }
        if ($remitoId > 0) {
            $remito = Remito::query()->find($remitoId);
            if ($remito) {
                return self::contextoDesdeRemito($remito)['programa'] ?? null;
            }
        }
        if ($pedidoId > 0) {
            $pedido = Pedido::query()->find($pedidoId);
            if ($pedido) {
                return self::contextoDesdePedido($pedido)['programa'] ?? null;
            }
        }

        return null;
    }

    private static function provinciaEntregaId(?int $clienteEntregaId): ?int
    {
        if ($clienteEntregaId === null || $clienteEntregaId <= 0) {
            return null;
        }
        $id = Cliente_Entrega::query()->whereKey($clienteEntregaId)->value('provincia_id');

        return $id ? (int) $id : null;
    }
}
