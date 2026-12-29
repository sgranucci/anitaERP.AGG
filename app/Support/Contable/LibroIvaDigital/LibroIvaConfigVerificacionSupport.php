<?php

declare(strict_types=1);

namespace App\Support\Contable\LibroIvaDigital;

use Illuminate\Support\Facades\DB;

/**
 * Exporta, verifica e importa la configuración del Libro IVA Digital de una empresa
 * (libro_iva_config, libro_iva_config_cuenta y libro_iva_config_gasto) como un único arreglo/JSON.
 */
final class LibroIvaConfigVerificacionSupport
{
    public const VERSION = 1;

    public const MODOS = ['no', 'aviso', 'error'];

    public const CLASES = [
        LibroIvaDigitalCreditoComputableSupport::CLASE_DIRECTO,
        LibroIvaDigitalCreditoComputableSupport::CLASE_PRORRATEO,
        LibroIvaDigitalCreditoComputableSupport::CLASE_NO_COMPUTABLE,
    ];

    /**
     * @return array<string, mixed>
     */
    public static function exportar(int $empresaId): array
    {
        $empresa = DB::table('empresa')->where('id', $empresaId)->first(['id', 'nombre', 'nroinscripcion']);
        $config = DB::table('libro_iva_config')->where('empresa_id', $empresaId)->first();

        return [
            'version' => self::VERSION,
            'empresa' => [
                'id' => $empresaId,
                'nombre' => (string) ($empresa->nombre ?? ''),
                'cuit' => (string) ($empresa->nroinscripcion ?? ''),
            ],
            'config' => [
                'activo' => (bool) ($config->activo ?? false),
                'codigo_corto' => (string) ($config->codigo_corto ?? ''),
                'prorrateo_global' => (bool) ($config->prorrateo_global ?? false),
                'parametros' => json_decode((string) ($config->parametros ?? ''), true) ?: [],
            ],
            'reglas_cuenta' => DB::table('libro_iva_config_cuenta')->where('empresa_id', $empresaId)->orderBy('cuenta_codigo')->orderBy('id')->get()
                ->map(static fn (object $r): array => [
                    'cuenta_codigo' => (string) $r->cuenta_codigo,
                    'proveedor_cuit' => $r->proveedor_cuit !== null ? (string) $r->proveedor_cuit : null,
                    'clase' => (string) $r->clase,
                    'porcentaje' => $r->porcentaje !== null ? (float) $r->porcentaje : null,
                    'requiere_proveedor' => (bool) $r->requiere_proveedor,
                    'vigencia_desde' => (string) $r->vigencia_desde,
                    'vigencia_hasta' => $r->vigencia_hasta !== null ? (string) $r->vigencia_hasta : null,
                    'observacion' => $r->observacion !== null ? (string) $r->observacion : null,
                ])->all(),
            'gastos' => DB::table('libro_iva_config_gasto')->where('empresa_id', $empresaId)->orderBy('id')->get()
                ->map(static fn (object $g): array => [
                    'cuentacontable_codigo' => $g->cuentacontable_codigo !== null ? (string) $g->cuentacontable_codigo : null,
                    'conceptogasto_id' => $g->conceptogasto_id !== null ? (int) $g->conceptogasto_id : null,
                    'lleva_iva' => (bool) $g->lleva_iva,
                    'alicuota_esperada' => $g->alicuota_esperada !== null ? (string) $g->alicuota_esperada : null,
                    'importe_minimo' => $g->importe_minimo !== null ? (string) $g->importe_minimo : null,
                    'activo' => (bool) $g->activo,
                ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return list<array{nivel: string, texto: string}>  nivel 'error' (no se puede importar) o 'aviso'
     */
    public static function verificar(int $empresaId, array $datos): array
    {
        $items = [];
        $error = static function (string $texto) use (&$items): void {
            $items[] = ['nivel' => 'error', 'texto' => $texto];
        };
        $aviso = static function (string $texto) use (&$items): void {
            $items[] = ['nivel' => 'aviso', 'texto' => $texto];
        };

        if (! DB::table('empresa')->where('id', $empresaId)->exists()) {
            $error("No existe la empresa {$empresaId}.");

            return $items;
        }
        $config = is_array($datos['config'] ?? null) ? $datos['config'] : [];
        $p = is_array($config['parametros'] ?? null) ? $config['parametros'] : [];
        $reglas = is_array($datos['reglas_cuenta'] ?? null) ? $datos['reglas_cuenta'] : [];
        $gastos = is_array($datos['gastos'] ?? null) ? $datos['gastos'] : [];

        $codigoCorto = trim((string) ($config['codigo_corto'] ?? ''));
        if ($codigoCorto === '' || mb_strlen($codigoCorto) > 10) {
            $error('config.codigo_corto: obligatorio, hasta 10 caracteres (va en el nombre del ZIP).');
        }

        $modo = (string) ($p['validaciones_al_grabar'] ?? 'no');
        if (! in_array($modo, self::MODOS, true)) {
            $error("parametros.validaciones_al_grabar: '{$modo}' no es válido (no, aviso o error).");
        } elseif ($modo === 'error') {
            $aviso('validaciones_al_grabar = error: al activar, los Error bloquean grabar comprobantes y asientos de la empresa.');
        }

        $existentes = DB::table('cuentacontable')->where('empresa_id', $empresaId)->pluck('codigo')
            ->map(static fn ($c): string => LibroIvaValidacionGrabacionSupport::normalizarCodigo((string) $c))
            ->flip()->all();
        foreach (self::cuentasReferenciadas($p, $reglas, $gastos) as $codigo => $donde) {
            $codigo = (string) $codigo;
            if (! isset($existentes[LibroIvaValidacionGrabacionSupport::normalizarCodigo($codigo)])) {
                $error("Cuenta {$codigo} ({$donde}) no existe en el plan de cuentas de la empresa.");
            }
        }

        foreach (self::actividadesReferenciadas($p) as $donde => $codigo) {
            if (! preg_match('/^\d{6}$/', $codigo)) {
                $error("{$donde}: la actividad ARCA debe tener 6 dígitos ('{$codigo}').");
            }
        }

        if (empty($p['cuentas_iva'])) {
            $aviso('parametros.cuentas_iva vacío: V02, V14 y V16 no van a encontrar IVA en los asientos.');
        }
        if (empty($p['prorrateo']['ventas_haber'])) {
            $aviso('parametros.prorrateo.ventas_haber vacío: el % de prorrateo se calcula solo con sala, máquinas y shows.');
        }
        if (! isset($p['cuenta_retenciones_iva'])) {
            $aviso('parametros.cuenta_retenciones_iva no está: se usa 114010-008 por defecto.');
        }
        if (! isset($p['invitaciones'])) {
            $aviso('parametros.invitaciones no está: no se calcula el reintegro de invitaciones (correcto si la empresa no tiene gastronomía).');
        }
        if (! isset($p['topes'])) {
            $aviso('parametros.topes no está: se usan V02 = 1, V02 del asiento = 1 y V09 mínimo = 0.');
        }

        $conCuit = [];
        $requiereProveedor = [];
        foreach ($reglas as $i => $r) {
            $n = $i + 1;
            $clase = (string) ($r['clase'] ?? '');
            if (! in_array($clase, self::CLASES, true)) {
                $error("reglas_cuenta #{$n}: clase '{$clase}' no válida (directo, prorrateo o no_computable).");
            }
            $pct = $r['porcentaje'] ?? null;
            if ($clase === LibroIvaDigitalCreditoComputableSupport::CLASE_DIRECTO && ($pct === null || $pct < 0 || $pct > 100)) {
                $error("reglas_cuenta #{$n}: una regla directa necesita porcentaje entre 0 y 100.");
            }
            $cuit = $r['proveedor_cuit'] ?? null;
            if ($cuit !== null && ! preg_match('/^\d{11}$/', (string) $cuit)) {
                $error("reglas_cuenta #{$n}: proveedor_cuit debe ser de 11 dígitos sin guiones ('{$cuit}').");
            }
            if (! self::esFecha((string) ($r['vigencia_desde'] ?? ''))) {
                $error("reglas_cuenta #{$n}: vigencia_desde debe ser una fecha AAAA-MM-DD.");
            }
            $hasta = $r['vigencia_hasta'] ?? null;
            if ($hasta !== null && ! self::esFecha((string) $hasta)) {
                $error("reglas_cuenta #{$n}: vigencia_hasta debe ser una fecha AAAA-MM-DD o null.");
            }
            $cuenta = LibroIvaValidacionGrabacionSupport::normalizarCodigo((string) ($r['cuenta_codigo'] ?? ''));
            if ($cuit !== null) {
                $conCuit[$cuenta] = true;
            }
            if (! empty($r['requiere_proveedor'])) {
                $requiereProveedor[$cuenta] = (string) ($r['cuenta_codigo'] ?? '');
            }
        }
        foreach ($requiereProveedor as $cuenta => $texto) {
            if (! isset($conCuit[$cuenta])) {
                $aviso("Cuenta {$texto} marcada 'requiere proveedor' sin reglas por CUIT: todo va a la regla general.");
            }
        }

        foreach ($gastos as $i => $g) {
            $n = $i + 1;
            $concepto = $g['conceptogasto_id'] ?? null;
            if (($g['cuentacontable_codigo'] ?? null) === null && $concepto === null) {
                $error("gastos #{$n}: falta cuentacontable_codigo o conceptogasto_id.");
            }
            if ($concepto !== null && ! DB::table('conceptogasto')->where('id', (int) $concepto)->exists()) {
                $error("gastos #{$n}: no existe el concepto de gasto {$concepto} en esta instalación.");
            }
            $alicuota = $g['alicuota_esperada'] ?? null;
            if ($alicuota !== null && ! array_key_exists(self::claveAlicuota((string) $alicuota), LibroIvaConfigGastoSupport::ALICUOTAS)) {
                $error("gastos #{$n}: alicuota_esperada '{$alicuota}' no válida (21, 10.5, 27, 5 o 2.5).");
            }
        }

        return $items;
    }

    /**
     * Reemplaza la configuración de la empresa. Hay que llamarla después de verificar() sin errores.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function importar(int $empresaId, array $datos, bool $activar): void
    {
        $config = $datos['config'];
        $ahora = now();

        DB::transaction(static function () use ($empresaId, $datos, $config, $activar, $ahora): void {
            DB::table('libro_iva_config')->updateOrInsert(['empresa_id' => $empresaId], [
                'activo' => $activar,
                'codigo_corto' => trim((string) $config['codigo_corto']),
                'prorrateo_global' => (bool) ($config['prorrateo_global'] ?? false),
                'parametros' => json_encode($config['parametros'] ?? [], JSON_UNESCAPED_UNICODE),
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);

            DB::table('libro_iva_config_cuenta')->where('empresa_id', $empresaId)->delete();
            foreach ($datos['reglas_cuenta'] ?? [] as $r) {
                DB::table('libro_iva_config_cuenta')->insert([
                    'empresa_id' => $empresaId,
                    'cuenta_codigo' => (string) $r['cuenta_codigo'],
                    'proveedor_cuit' => $r['proveedor_cuit'] ?? null,
                    'clase' => (string) $r['clase'],
                    'porcentaje' => $r['porcentaje'] ?? null,
                    'requiere_proveedor' => (bool) ($r['requiere_proveedor'] ?? false),
                    'vigencia_desde' => (string) $r['vigencia_desde'],
                    'vigencia_hasta' => $r['vigencia_hasta'] ?? null,
                    'observacion' => $r['observacion'] ?? null,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }

            DB::table('libro_iva_config_gasto')->where('empresa_id', $empresaId)->delete();
            foreach ($datos['gastos'] ?? [] as $g) {
                $codigo = $g['cuentacontable_codigo'] ?? null;
                DB::table('libro_iva_config_gasto')->insert([
                    'empresa_id' => $empresaId,
                    'cuentacontable_codigo' => $codigo !== null ? LibroIvaValidacionGrabacionSupport::normalizarCodigo((string) $codigo) : null,
                    'conceptogasto_id' => $g['conceptogasto_id'] ?? null,
                    'lleva_iva' => (bool) ($g['lleva_iva'] ?? true),
                    'alicuota_esperada' => $g['alicuota_esperada'] ?? null,
                    'importe_minimo' => $g['importe_minimo'] ?? null,
                    'activo' => (bool) ($g['activo'] ?? true),
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array<int, array<string, mixed>>  $reglas
     * @param  array<int, array<string, mixed>>  $gastos
     * @return array<array-key, string>  código => dónde se usa (los códigos sin guion quedan como clave int)
     */
    private static function cuentasReferenciadas(array $p, array $reglas, array $gastos): array
    {
        $cuentas = [];
        $agregar = static function (mixed $codigos, string $donde) use (&$cuentas): void {
            foreach ((array) $codigos as $codigo) {
                $codigo = trim((string) $codigo);
                if ($codigo !== '' && ! isset($cuentas[$codigo])) {
                    $cuentas[$codigo] = $donde;
                }
            }
        };
        $agregar($p['cuentas_iva'] ?? [], 'cuentas_iva');
        $agregar($p['cuenta_retenciones_iva'] ?? [], 'cuenta_retenciones_iva');
        foreach ((array) ($p['prorrateo'] ?? []) as $clave => $codigos) {
            $agregar($codigos, "prorrateo.{$clave}");
        }
        $agregar($p['invitaciones']['cuentas_bar'] ?? [], 'invitaciones.cuentas_bar');
        $agregar($p['invitaciones']['cuenta_credito_gastronomia'] ?? [], 'invitaciones.cuenta_credito_gastronomia');
        $agregar($p['invitaciones']['cuenta_alquileres'] ?? [], 'invitaciones.cuenta_alquileres');
        $agregar($p['bienes_de_uso_ventas']['cuenta'] ?? [], 'bienes_de_uso_ventas.cuenta');
        foreach ($reglas as $r) {
            $agregar($r['cuenta_codigo'] ?? [], 'reglas_cuenta');
        }
        foreach ($gastos as $g) {
            $agregar($g['cuentacontable_codigo'] ?? [], 'gastos');
        }

        return $cuentas;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array<string, string>
     */
    private static function actividadesReferenciadas(array $p): array
    {
        $actividades = [
            'debito_otros_conceptos.actividad' => $p['debito_otros_conceptos']['actividad'] ?? null,
            'cigarrillos.actividad' => $p['cigarrillos']['actividad'] ?? null,
            'cigarrillos.actividad_origen' => $p['cigarrillos']['actividad_origen'] ?? null,
            'bienes_de_uso_ventas.actividad_origen' => $p['bienes_de_uso_ventas']['actividad_origen'] ?? null,
            'bienes_de_uso_ventas.actividad_destino' => $p['bienes_de_uso_ventas']['actividad_destino'] ?? null,
            'iva_simple.actividad_estacionamiento' => $p['iva_simple']['actividad_estacionamiento'] ?? null,
        ];

        return array_map('strval', array_filter($actividades, static fn ($v): bool => $v !== null && $v !== ''));
    }

    private static function esFecha(string $fecha): bool
    {
        $d = \DateTime::createFromFormat('Y-m-d', $fecha);

        return $d !== false && $d->format('Y-m-d') === $fecha;
    }

    private static function claveAlicuota(string $alicuota): string
    {
        $valor = (float) $alicuota;

        return rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.');
    }
}
