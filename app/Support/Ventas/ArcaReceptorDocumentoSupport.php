<?php

namespace App\Support\Ventas;

use App\Support\Ventas\FacturacionLocal\FacturacionLocalReceptorSupport;

/**
 * Documento del receptor hacia ARCA (WSFE/MTXCA): valida tipo/número antes de pedir CAE
 * y traduce el rechazo 10015 de padrones a un texto de ficha de cliente.
 */
final class ArcaReceptorDocumentoSupport
{
    public const DOC_CUIT = 80;

    public const DOC_CUIL = 86;

    public const DOC_DNI = 96;

    public const DOC_SIN_IDENTIFICAR = 99;

    public const PREFIJO_OPERADOR = 'No se emitió la factura.';

    /**
     * @return string|null mensaje para el operador; null si el par tipo/número puede ir a ARCA
     */
    public static function errorSiInvalido(int $tipoDoc, mixed $numero, ?string $nombreCliente = null): ?string
    {
        $digitos = self::soloDigitos($numero);
        $quien = self::etiquetaCliente($nombreCliente);

        if (in_array($tipoDoc, [self::DOC_CUIT, self::DOC_CUIL], true)) {
            $etiqueta = $tipoDoc === self::DOC_CUIL ? 'CUIL' : 'CUIT';

            if ($digitos === '' || $digitos === '0') {
                return self::PREFIJO_OPERADOR.' El cliente'.$quien.' no tiene '.$etiqueta.' cargado. '
                    .'Complete el '.$etiqueta.' de 11 dígitos en la ficha del cliente.';
            }

            if (strlen($digitos) >= 7 && strlen($digitos) <= 8) {
                return self::PREFIJO_OPERADOR.' El cliente'.$quien.' está cargado con tipo '.$etiqueta
                    .' y número '.$digitos.'. Ese número tiene '.strlen($digitos).' dígitos: es un DNI, no un '.$etiqueta.'. '
                    .'ARCA exige un '.$etiqueta.' de 11 dígitos inscripto en padrones. '
                    .'Abra la ficha del cliente y cargue el '.$etiqueta.' completo, o cambie el tipo de documento a DNI si corresponde.';
            }

            if (strlen($digitos) !== 11) {
                return self::PREFIJO_OPERADOR.' El cliente'.$quien.' está cargado con tipo '.$etiqueta
                    .' y número '.$digitos.'. Un '.$etiqueta.' tiene 11 dígitos. '
                    .'Corrija el documento en la ficha del cliente.';
            }

            if (! FacturacionLocalReceptorSupport::cuitModulo11Valido($digitos)) {
                return self::PREFIJO_OPERADOR.' El '.$etiqueta.' '.$digitos.' del cliente'.$quien
                    .' no es válido (dígito verificador). Corrija el documento en la ficha del cliente.';
            }

            return null;
        }

        if ($tipoDoc === self::DOC_DNI) {
            if ($digitos === '' || $digitos === '0') {
                return self::PREFIJO_OPERADOR.' El cliente'.$quien.' no tiene DNI cargado. '
                    .'Complete el DNI en la ficha del cliente.';
            }
            if (strlen($digitos) === 11) {
                return self::PREFIJO_OPERADOR.' El cliente'.$quien.' está cargado con tipo DNI y número '.$digitos
                    .'. Ese número tiene 11 dígitos: parece un CUIT. '
                    .'Cambie el tipo de documento a CUIT, o cargue el DNI de 7 u 8 dígitos.';
            }
            if (strlen($digitos) < 7 || strlen($digitos) > 8) {
                return self::PREFIJO_OPERADOR.' El DNI '.$digitos.' del cliente'.$quien
                    .' no es válido. El DNI tiene 7 u 8 dígitos.';
            }
        }

        return null;
    }

    /**
     * Traduce el rechazo ARCA de padrón / documento. Null si el mensaje no es de este caso.
     */
    public static function traducirRechazoArca(string $mensaje): ?string
    {
        $texto = trim($mensaje);
        if ($texto === '') {
            return null;
        }

        if (str_starts_with($texto, self::PREFIJO_OPERADOR)) {
            return $texto;
        }

        if (preg_match('/No pudo asignar CAE\.\s*(.+)$/s', $texto, $sinPrefijo) === 1) {
            $texto = trim($sinPrefijo[1]);
            if (str_starts_with($texto, self::PREFIJO_OPERADOR)) {
                return $texto;
            }
        }

        if (! self::esRechazoPadronOCuitPais($texto)) {
            return null;
        }

        $tipoDoc = null;
        $docNro = null;
        if (preg_match('/DocTipo:\s*(\d+)\s*,\s*DocNro\s+(\d+)/i', $texto, $m) === 1) {
            $tipoDoc = (int) $m[1];
            $docNro = $m[2];
        }

        if ($tipoDoc !== null && $docNro !== null) {
            $local = self::errorSiInvalido($tipoDoc, $docNro);
            if ($local !== null) {
                return $local;
            }

            $etiqueta = match ($tipoDoc) {
                self::DOC_CUIT => 'CUIT',
                self::DOC_CUIL => 'CUIL',
                self::DOC_DNI => 'DNI',
                default => 'documento',
            };

            return self::PREFIJO_OPERADOR.' ARCA no encontró el '.$etiqueta.' '.$docNro
                .' en padrones (tipo '.$tipoDoc.'). '
                .'Verifique el documento en la ficha del cliente: tiene que ser un CUIT de 11 dígitos activo, o un DNI si la factura es B.';
        }

        return self::PREFIJO_OPERADOR.' ARCA no encontró el documento del receptor en padrones. '
            .'Revise tipo y número de documento en la ficha del cliente (CUIT de 11 dígitos o DNI).';
    }

    /**
     * Mensaje ya listo para el operador, o el original si no hay traducción.
     */
    public static function mensajeParaOperador(string $mensaje): string
    {
        return self::traducirRechazoArca($mensaje) ?? $mensaje;
    }

    public static function esMensajeOperador(string $mensaje): bool
    {
        return str_starts_with(trim($mensaje), self::PREFIJO_OPERADOR);
    }

    private static function esRechazoPadronOCuitPais(string $mensaje): bool
    {
        $m = mb_strtolower($mensaje);

        return str_contains($m, 'padrones de afip')
            || str_contains($m, 'padron de afip')
            || str_contains($m, 'padrón de afip')
            || str_contains($m, 'no corresponde a una cuit pais')
            || str_contains($m, 'no corresponde a una cuit país')
            || (str_contains($m, '10015') && str_contains($m, 'doctipo') && str_contains($m, 'docnro'));
    }

    private static function soloDigitos(mixed $numero): string
    {
        return preg_replace('/\D+/', '', (string) $numero) ?? '';
    }

    private static function etiquetaCliente(?string $nombreCliente): string
    {
        $nombre = trim((string) $nombreCliente);

        return $nombre !== '' ? ' '.$nombre : '';
    }
}
