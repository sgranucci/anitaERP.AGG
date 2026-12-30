<?php

namespace App\Support\Mail;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Arma el detalle de un fallo de envío: mensaje, causas y diálogo SMTP.
 * El transcript de Symfony incluye AUTH en base64; acá se tacha antes de guardar.
 */
final class MailSmtpErrorSupport
{
    private const MAX_DETALLE = 20000;

    public static function detalle(Throwable $e): string
    {
        $partes = [];
        $vistos = [];
        $actual = $e;

        while ($actual instanceof Throwable) {
            $id = spl_object_id($actual);
            if (isset($vistos[$id])) {
                break;
            }
            $vistos[$id] = true;

            $mensaje = trim($actual->getMessage());
            if ($mensaje !== '' && ! in_array($mensaje, $partes, true)) {
                $partes[] = $mensaje;
            }

            if ($actual instanceof TransportExceptionInterface) {
                $debug = self::redactar(trim($actual->getDebug()));
                if ($debug !== '') {
                    $partes[] = "SMTP:\n".$debug;
                }
            }

            $actual = $actual->getPrevious();
        }

        $texto = implode("\n", $partes);
        if ($texto === '') {
            $texto = $e::class;
        }

        return mb_substr($texto, 0, self::MAX_DETALLE);
    }

    /**
     * @return array{error: string, exception: string, smtp_debug: string|null}
     */
    public static function contexto(Throwable $e): array
    {
        $debug = null;
        $actual = $e;
        $vistos = [];
        while ($actual instanceof Throwable) {
            $id = spl_object_id($actual);
            if (isset($vistos[$id])) {
                break;
            }
            $vistos[$id] = true;
            if ($actual instanceof TransportExceptionInterface) {
                $limpio = self::redactar(trim($actual->getDebug()));
                if ($limpio !== '') {
                    $debug = $limpio;
                    break;
                }
            }
            $actual = $actual->getPrevious();
        }

        return [
            'error' => self::detalle($e),
            'exception' => $e::class,
            'smtp_debug' => $debug,
        ];
    }

    public static function redactar(string $debug): string
    {
        if ($debug === '') {
            return '';
        }

        $password = self::passwordConfigurado();
        if ($password !== '') {
            $debug = str_replace($password, '***', $debug);
            $debug = str_replace(base64_encode($password), '***', $debug);
        }

        $lineas = preg_split("/\r\n|\n|\r/", $debug) ?: [];
        $ocultarCliente = false;
        $salida = [];

        foreach ($lineas as $linea) {
            if (preg_match('/^(.*? > )AUTH\s+PLAIN(?:\s+\S+)?\s*$/i', $linea, $m)) {
                $salida[] = $m[1].'AUTH PLAIN ***';
                $ocultarCliente = true;

                continue;
            }
            if (preg_match('/^(.*? > )AUTH\b/i', $linea, $m)) {
                $salida[] = $linea;
                $ocultarCliente = true;

                continue;
            }
            if ($ocultarCliente && preg_match('/^(.*? > )(.*)$/', $linea, $m)) {
                $salida[] = $m[1].'***';

                continue;
            }
            if ($ocultarCliente && preg_match('/< (\d{3})\b/', $linea, $m)) {
                $codigo = (int) $m[1];
                if ($codigo !== 334) {
                    $ocultarCliente = false;
                }
            }
            $salida[] = $linea;
        }

        return implode("\n", $salida);
    }

    private static function passwordConfigurado(): string
    {
        try {
            if (! function_exists('config')) {
                return '';
            }

            return (string) config('mail.mailers.smtp.password', '');
        } catch (Throwable) {
            return '';
        }
    }
}
