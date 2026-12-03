<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente;
use App\Models\Ventas\Remito;
use App\Support\Stock\ArticuloSumaKilosSupport;

final class RemitoListadoSupport
{
    /**
     * @return array{caja: float, pieza: float, kilo: float}
     */
    public static function totalesRemito($remito): array
    {
        $caja = $pieza = $kilo = 0.0;

        foreach ($remito->remito_articulos ?? [] as $item) {
            if (! ArticuloSumaKilosSupport::articuloSuma($item->articulos ?? null)) {
                continue;
            }
            $caja += (float) ($item->caja ?? 0);
            $pieza += (float) ($item->pieza ?? 0);
            $kilo += (float) ($item->kilo ?? 0);
        }

        return [
            'caja' => $caja,
            'pieza' => $pieza,
            'kilo' => $kilo,
        ];
    }

    public static function formatearTotal(float|int|string|null $valor): string
    {
        return number_format(round((float) $valor, 2), 2, ',', '.');
    }

    /**
     * Badge de política comercial del cliente (null si NORMAL).
     *
     * @return array{etiqueta: string, clase: string, titulo: string}|null
     */
    public static function badgePoliticaCliente($remito): ?array
    {
        $cliente = self::clienteDelRemito($remito);
        if ($cliente === null) {
            return null;
        }

        $payload = ClientePoliticaComercialSupport::payload($cliente);
        $politica = (string) ($payload['politica'] ?? ClientePoliticaComercialSupport::NORMAL);
        if ($politica === ClientePoliticaComercialSupport::NORMAL) {
            return null;
        }

        $etiqueta = (string) ($payload['etiqueta'] ?? $politica);
        $titulo = trim((string) ($payload['banner'] ?? $etiqueta));
        $msgFactura = trim((string) ($payload['mensajes'][ClientePoliticaComercialSupport::OP_FACTURA] ?? ''));
        if ($msgFactura !== '') {
            $titulo = $msgFactura;
        }

        $clase = match ($politica) {
            ClientePoliticaComercialSupport::BLOQUEADO => 'badge-danger',
            ClientePoliticaComercialSupport::MOROSO => 'badge-warning',
            ClientePoliticaComercialSupport::PROFORMA => 'badge-info',
            default => 'badge-secondary',
        };

        return [
            'etiqueta' => $etiqueta,
            'clase' => $clase,
            'titulo' => $titulo !== '' ? $titulo : $etiqueta,
        ];
    }

    /**
     * Venta asociada visible para link de impresión en el index.
     */
    public static function ventaIdVisibleParaIndex($remito): ?int
    {
        if (! can('listar-factura', false)) {
            return null;
        }

        $ventaId = (int) data_get($remito, 'venta_id', 0);
        if ($ventaId <= 0) {
            return null;
        }

        return PedidoFacturaAnitaArchivosSupport::esVentaIdVisible($ventaId) ? $ventaId : null;
    }

    public static function pathRetornoIndex(array $filtrosQuery = []): string
    {
        return ComprobanteImpresionSesionUrlSupport::sanitizarRetornoPath(
            urlAppDesdeRoute('remito', $filtrosQuery)
        );
    }

    public static function usuarioPuedeFacturarRemito(): bool
    {
        return can('crear-factura', false) || can('editar-remitos', false);
    }

    /**
     * Remito sin factura asociada, no anulado/suspendido/facturado, no cliente DESPACHO.
     */
    public static function puedeFacturarDesdeIndex($remito): bool
    {
        return self::diagnosticoFacturarDesdeIndex($remito)['puede'];
    }

    public static function avisoNoFacturableDesdeIndex($remito): ?string
    {
        $diag = self::diagnosticoFacturarDesdeIndex($remito);
        if ($diag['puede']) {
            return null;
        }

        return $diag['aviso'];
    }

    /**
     * @return array{puede: bool, aviso: ?string}
     */
    private static function diagnosticoFacturarDesdeIndex($remito): array
    {
        if (! self::usuarioPuedeFacturarRemito()) {
            return ['puede' => false, 'aviso' => null];
        }

        $clienteId = (int) data_get($remito, 'cliente_id', 0);
        if ($clienteId > 0 && ClienteDespachoSupport::esPedidoDespacho($clienteId)) {
            return ['puede' => false, 'aviso' => 'El cliente DESPACHO no se factura'];
        }

        $proxy = new Remito;
        $proxy->forceFill([
            'venta_id' => data_get($remito, 'venta_id'),
            'estadoremito' => (string) (data_get($remito, 'estadoremito')
                ?: data_get($remito, 'estado')
                ?: ''),
        ]);

        if (! RemitoEstadosSupport::puedeFacturarCabecera($proxy)) {
            return [
                'puede' => false,
                'aviso' => RemitoEstadosSupport::motivoNoFacturable($proxy),
            ];
        }

        return ['puede' => true, 'aviso' => null];
    }

    private static function clienteDelRemito($remito): ?Cliente
    {
        $cliente = $remito->clientes ?? null;
        if ($cliente instanceof Cliente) {
            return $cliente;
        }

        return null;
    }
}
