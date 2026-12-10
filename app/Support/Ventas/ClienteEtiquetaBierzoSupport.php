<?php

namespace App\Support\Ventas;

use App\Models\Ventas\Cliente;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Etiqueta de cliente El Bierzo (Anita l-eti_eltmanual.c → EPL Zebra).
 *
 * La plantilla vive en modeloetiqueta (coords / layout). Acá se arman los
 * placeholders y las líneas SENASA / Villafranca según el modo elegido.
 */
final class ClienteEtiquetaBierzoSupport
{
    public const PERMISO = 'imprimir-etiqueta-cliente';

    public const MODELO_NOMBRE_GRANDE = 'Cliente El Bierzo Zebra grande';

    public const MODELO_NOMBRE_CHICA = 'Cliente El Bierzo Zebra chica';

    public const VILLA_BIERZO_SOLO = 1;

    public const VILLA_BIERZO_VILLA = 2;

    public const VILLA_SOLO = 3;

    public const MAX_ETIQUETAS = 100;

    /**
     * Clientes Anita con SENASA propio y Villafranca forzado a Bierzo solo.
     * Códigos Anita de 6 dígitos (ERP puede guardar sin ceros a la izquierda).
     *
     * @var array<string, string>
     */
    private const CLIENTES_SENASA_ESPECIAL = [
        '006969' => 'SENASA Nro. 1154 / 108680 / 1',
        '008819' => 'SENASA Nro. 1154 / 108680 / 1',
        '006676' => 'SENASA Nro. 1154 / 108681 / 1',
    ];

    private const SENASA_BIERZO_DEFAULT = 'SENASA Nro. 1154 / 85074 / 1';

    private const SENASA_VILLA = 'SENASA Nro. 1154 / 108679 / 1';

    private const INDUSTRIA = 'INDUSTRIA ARGENTINA';

    /**
     * @return array<int, string>
     */
    public static function opcionesVilla(): array
    {
        return [
            self::VILLA_BIERZO_SOLO => 'Bierzo solo',
            self::VILLA_BIERZO_VILLA => 'Bierzo + Villafranca',
            self::VILLA_SOLO => 'Villafranca solo',
        ];
    }

    public static function codigoAnita6(Cliente|string|int|null $clienteOCodigo): string
    {
        if ($clienteOCodigo instanceof Cliente) {
            $raw = (string) ($clienteOCodigo->codigo ?? '');
        } else {
            $raw = (string) ($clienteOCodigo ?? '');
        }

        $digitos = preg_replace('/\D+/', '', $raw) ?? '';
        if ($digitos === '') {
            return str_pad(substr(trim($raw), -6), 6, '0', STR_PAD_LEFT);
        }

        return str_pad(substr($digitos, -6), 6, '0', STR_PAD_LEFT);
    }

    public static function fuerzaVillaBierzoSolo(Cliente|string|int|null $clienteOCodigo): bool
    {
        return array_key_exists(self::codigoAnita6($clienteOCodigo), self::CLIENTES_SENASA_ESPECIAL);
    }

    public static function normalizarVilla(int $villa, Cliente $cliente): int
    {
        if (self::fuerzaVillaBierzoSolo($cliente)) {
            return self::VILLA_BIERZO_SOLO;
        }

        if (! isset(self::opcionesVilla()[$villa])) {
            return self::VILLA_BIERZO_SOLO;
        }

        return $villa;
    }

    /**
     * Plantilla EPL grande (Anita fl_zebra_grande / -z).
     */
    public static function plantillaEplGrande(): string
    {
        $cr = "\r\n";

        return implode($cr, [
            '',
            'Q800,24',
            'q300',
            'rN',
            'S4',
            'D7',
            'ZT',
            'JF',
            'OD',
            'R0,0',
            'N',
            'A755,19,1,4,2,2,N,"@codigo@"',
            'A710,19,1,4,3,3,N,"@nombre1@"',
            'A645,19,1,4,3,3,N,"@nombre2@"',
            'A570,19,1,4,1,1,N,"@direccion_localidad@"',
            'A540,19,1,4,1,1,N,"@provincia_cp@"',
            '@bloque_senasa@',
            'A790,145,1,4,1,1,N,"@fecha@"',
            'P1',
            '',
        ]);
    }

    /**
     * Plantilla EPL chica (Anita sin -z).
     */
    public static function plantillaEplChica(): string
    {
        $cr = "\r\n";

        return implode($cr, [
            '',
            'Q800,24',
            'q300',
            'rN',
            'S4',
            'D7',
            'ZT',
            'JF',
            'OD',
            'R0,0',
            'N',
            'A555,19,1,4,2,2,N,"@codigo@"',
            'A510,19,1,4,3,3,N,"@nombre1@"',
            'A445,19,1,4,3,3,N,"@nombre2@"',
            'A370,19,1,4,1,1,N,"@direccion@"',
            'A340,19,1,4,2,1,N,"@localidad@"',
            'A280,19,1,4,1,1,N,"@provincia_cp@"',
            'A590,145,1,4,1,1,N,"@fecha@"',
            'P1',
            '',
        ]);
    }

    public static function aplicarPlantilla(string $plantilla, Cliente $cliente, int $villa): string
    {
        $mapa = self::placeholders($cliente, $villa);
        $out = $plantilla;

        foreach ($mapa as $clave => $valor) {
            $out = Str::replace('@'.$clave.'@', $valor, $out, caseSensitive: false);
        }

        // Líneas vacías dejadas por @bloque_senasa@ ausente.
        $out = preg_replace("/\r\n\r\n+/", "\r\n", (string) $out) ?? $out;

        return $out;
    }

    /**
     * @return array<string, string>
     */
    public static function placeholders(Cliente $cliente, int $villa): array
    {
        $villa = self::normalizarVilla($villa, $cliente);
        [$nombre1, $nombre2] = self::partirNombre((string) ($cliente->nombre ?? ''));

        $direccion = self::truncar((string) ($cliente->domicilio ?? ''), 30);
        $localidad = self::truncar((string) ($cliente->localidades?->nombre ?? ''), 15);
        $provincia = self::truncar((string) ($cliente->provincias?->nombre ?? ''), 15);
        $cp = self::truncar((string) ($cliente->codigopostal ?? ''), 8);

        $direccionLocalidad = rtrim(sprintf('%-30.30s %s', $direccion, $localidad));
        $provinciaCp = sprintf('%15.15sC.P.:%8.8s', $provincia, $cp);

        return [
            'codigo' => self::codigoAnita6($cliente),
            'nombre1' => sprintf('%-15.15s', $nombre1),
            'nombre2' => sprintf('%-15.15s', $nombre2),
            'direccion' => sprintf('%-30.30s', $direccion),
            'localidad' => sprintf('%15.15s', $localidad),
            'direccion_localidad' => $direccionLocalidad,
            'provincia_cp' => $provinciaCp,
            'fecha' => self::fechaEtiqueta(),
            'bloque_senasa' => self::bloqueSenasaEpl($cliente, $villa),
        ];
    }

    /**
     * @return array{0:string,1:string}
     */
    public static function partirNombre(string $nombre): array
    {
        $base = self::truncar(trim($nombre), 30);
        $lin1 = $base;
        $lin2 = '';

        $splitAt = -1;
        $hasta = min(15, max(0, strlen($base) - 1));
        for ($i = $hasta; $i >= 0; $i--) {
            if (($base[$i] ?? '') === ' ') {
                $splitAt = $i;
                break;
            }
        }

        if ($splitAt > 0) {
            $lin1 = substr($base, 0, $splitAt);
            $lin2 = substr($base, $splitAt + 1) ?: '';
        }

        return [$lin1, $lin2];
    }

    public static function fechaEtiqueta(?Carbon $fecha = null): string
    {
        $fecha = ($fecha ?? Carbon::now())->locale('es');
        $dia = $fecha->translatedFormat('l');
        $resto = $fecha->format('d/m/Y');

        return mb_convert_case($dia, MB_CASE_TITLE, 'UTF-8').', '.$resto;
    }

    private static function bloqueSenasaEpl(Cliente $cliente, int $villa): string
    {
        // La plantilla chica no usa este placeholder; en grande sí (Anita -z).
        $cr = "\r\n";
        $lineas = [];

        if ($villa !== self::VILLA_SOLO) {
            $lineas[] = 'A500,19,1,4,1,1,N,"'.self::textoSenasaBierzo($cliente).'"';
        }

        if ($villa === self::VILLA_SOLO || $villa === self::VILLA_BIERZO_VILLA) {
            $lineas[] = 'A470,19,1,4,1,1,N,"'.self::SENASA_VILLA.'"';
            $lineas[] = 'A430,70,1,4,1,1,N,"'.self::INDUSTRIA.'"';
        } else {
            $lineas[] = 'A470,70,1,4,1,1,N,"'.self::INDUSTRIA.'"';
        }

        return implode($cr, $lineas);
    }

    private static function textoSenasaBierzo(Cliente $cliente): string
    {
        $codigo = self::codigoAnita6($cliente);

        return self::CLIENTES_SENASA_ESPECIAL[$codigo] ?? self::SENASA_BIERZO_DEFAULT;
    }

    private static function truncar(string $valor, int $max): string
    {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($valor, 0, $max);
        }

        return substr($valor, 0, $max);
    }
}
