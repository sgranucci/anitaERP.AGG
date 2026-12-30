<?php

declare(strict_types=1);

namespace App\Mail\Ventas;

use App\Models\Ventas\FacturacionHuecoArca;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class FacturacionHuecoArcaMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /** @var list<string> Textos de «Acción requerida», uno por clase de comprobante recuperado. */
    public readonly array $accionesRequeridas;

    /** @var list<array{titulo: string, motivo: string, pasos: list<string>, url: string, urgente: bool}> */
    public readonly array $avisosPorComprobante;

    /**
     * @param  array{cargados: list<array<string, mixed>>, errores: list<array<string, mixed>>, omitidos: list<array<string, mixed>>}  $informe
     */
    public function __construct(
        public readonly array $informe,
    ) {
        $this->accionesRequeridas = self::accionesRequeridas($informe['cargados'] ?? []);
        $this->avisosPorComprobante = self::avisosPorComprobante($informe['cargados'] ?? []);
        $this->subject(self::asunto($informe));
    }

    /**
     * @param  array{cargados?: list<array<string, mixed>>, errores?: list<array<string, mixed>>}  $informe
     */
    public static function asunto(array $informe): string
    {
        $cargados = $informe['cargados'] ?? [];
        $errores = count($informe['errores'] ?? []);
        $fecha = now()->format('d/m/Y');
        $revisar = count(array_filter(
            $cargados,
            static fn (array $f): bool => ($f['estado'] ?? '') === FacturacionHuecoArca::REVISAR,
        ));

        return match (true) {
            $revisar === 1 => 'ACCIÓN REQUERIDA: 1 factura de ARCA para revisar — '.$fecha,
            $revisar > 1 => 'ACCIÓN REQUERIDA: '.$revisar.' facturas de ARCA para revisar — '.$fecha,
            $cargados !== [] && $errores === 0 => 'Comprobantes de ARCA recuperados en el ERP — '.$fecha,
            $cargados !== [] => 'Comprobantes de ARCA recuperados, con errores — '.$fecha,
            default => 'No se pudieron cargar comprobantes autorizados en ARCA — '.$fecha,
        };
    }

    /**
     * Pasos por factura: las que decide el operador y las que esperan la NC automática.
     *
     * @param  list<array<string, mixed>>  $cargados
     * @return list<array{titulo: string, motivo: string, pasos: list<string>, url: string, urgente: bool}>
     */
    public static function avisosPorComprobante(array $cargados): array
    {
        $revisar = [];
        $esperar = [];
        foreach ($cargados as $fila) {
            $codigo = (string) ($fila['codigo'] ?? '');
            $identificacion = $codigo.' — '.($fila['cliente'] ?? '').' — $ '
                .number_format((float) ($fila['total'] ?? 0), 2, ',', '.');
            $url = (string) ($fila['url_editar'] ?? '');

            if (($fila['estado'] ?? '') === FacturacionHuecoArca::REVISAR) {
                $parecidas = $fila['parecidas'] ?? [];
                $revisar[] = [
                    'titulo' => 'Acción requerida: '.$identificacion,
                    'motivo' => 'Está autorizada en ARCA y cargada en el ERP. No se anuló porque no se encontró otra factura '
                        .'del mismo cliente por el mismo total: puede ser la única factura de esa venta.',
                    'pasos' => [
                        'Preguntale a quien facturó ese día si la venta se volvió a facturar, aunque sea a nombre de otro cliente. '
                            .($parecidas !== []
                                ? 'Facturas parecidas para mirar: '.implode('; ', $parecidas).'.'
                                : 'No hay facturas parecidas en esos días.'),
                        'Si se volvió a facturar: emití una nota de crédito por el total contra '.$codigo.'.',
                        'Si no se volvió a facturar: no emitas nada. '.$codigo.' es la factura válida; enviásela al cliente.',
                    ],
                    'url' => $url,
                    'urgente' => true,
                ];
            } elseif (! empty($fila['nc_pendiente'])) {
                $esperar[] = [
                    'titulo' => 'No emitas nada: '.$identificacion,
                    'motivo' => 'Está duplicada'
                        .(! empty($fila['reemplazo']) ? ' (la factura válida es '.$fila['reemplazo'].')' : '')
                        .' y falló la nota de crédito automática.',
                    'pasos' => [
                        'El proceso la reintenta en la próxima corrida. Si la emitís a mano, puede quedar anulada dos veces.',
                        'Cuando quede anulada llega otro mail. Si mañana no llegó, avisá a sistemas.',
                    ],
                    'url' => $url,
                    'urgente' => false,
                ];
            }
        }

        return array_merge($revisar, $esperar);
    }

    public function build(): self
    {
        return $this
            ->from(config('mail.from.address'), config('mail.from.name'))
            ->view('mails.ventas.facturacion_hueco_arca');
    }

    /**
     * Clase del comprobante según el código AFIP: factura, nota de crédito, nota de débito u otro.
     * Los códigos 200–249 (FCE/NCE/NDE) usan la misma base que los tipos comunes.
     */
    public static function claseComprobante(int $codigoAfip): string
    {
        $base = $codigoAfip >= 200 && $codigoAfip < 250 ? $codigoAfip - 200 : $codigoAfip;

        return match (true) {
            in_array($base, [1, 6, 11, 51], true) => 'factura',
            in_array($base, [3, 8, 13, 53], true) => 'nc',
            in_array($base, [2, 7, 12, 52], true) => 'nd',
            default => 'otro',
        };
    }

    /**
     * Un texto de acción por cada clase de comprobante presente entre los cargados.
     * Las anuladas no requieren nada; las que hay que revisar tienen su propio aviso.
     *
     * @param  list<array<string, mixed>>  $cargados
     * @return list<string>
     */
    public static function accionesRequeridas(array $cargados): array
    {
        $presentes = [];
        foreach ($cargados as $fila) {
            if (in_array($fila['estado'] ?? '', [FacturacionHuecoArca::ANULADO, FacturacionHuecoArca::REVISAR], true)
                || ! empty($fila['nc_pendiente'])) {
                continue;
            }
            $presentes[self::claseComprobante((int) ($fila['codigo_afip'] ?? 0))] = true;
        }

        $salida = [];
        foreach (['factura', 'nc', 'nd', 'otro'] as $clase) {
            if (isset($presentes[$clase])) {
                $salida[] = self::textoAccion($clase);
            }
        }

        return $salida;
    }

    public static function textoAccion(string $clase): string
    {
        return match ($clase) {
            'factura' => 'si esa misma venta se reemitió con otro número (o el CAE quedó huérfano porque falló el cobro), '
                .'hay que emitir la nota de crédito contra el comprobante recuperado en ARCA y en el ERP, para anularlo. '
                .'No es una nota de débito.',
            'nc' => 'esta es una nota de crédito, así que no se anula con otra nota de crédito. Revisá la factura que indica '
                .'la columna Asociado. Si esa factura ya quedó anulada con otra nota de crédito, esta es duplicada: hay que '
                .'emitir una nota de débito contra ella en ARCA y en el ERP para revertirla. Si no es duplicada, no hay que '
                .'hacer nada: ya quedó registrada en el ERP.',
            'nd' => 'si esta nota de débito es duplicada, hay que emitir una nota de crédito contra ella en ARCA y en el ERP '
                .'para anularla. Si no lo es, no hay que hacer nada.',
            default => 'revisá el comprobante con facturación antes de emitir nada. Si está duplicado, se anula con el '
                .'comprobante opuesto: nota de crédito para facturas y notas de débito, nota de débito para notas de crédito.',
        };
    }
}
