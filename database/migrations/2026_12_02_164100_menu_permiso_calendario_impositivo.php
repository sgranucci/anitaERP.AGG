<?php

use App\Support\SuitecrmPermiso;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menú, permisos, perfiles iniciales y parámetros SP del Calendario impositivo.
 */
return new class extends Migration
{
    private const MENU_PADRE_URL = 'contable/calendario-impositivo';

    private const MENU_PADRE_NOMBRE = 'Calendario impositivo';

    /** @var list<array{nombre: string, url: string, icono: string}> */
    private const MENUS_HIJOS = [
        ['nombre' => 'Mis tareas', 'url' => 'contable/calendario-impositivo/mis-tareas', 'icono' => 'fa-calendar-check'],
        ['nombre' => 'Cargar calendario', 'url' => 'contable/calendario-impositivo/cargar', 'icono' => 'fa-upload'],
        ['nombre' => 'Tablero KPI', 'url' => 'contable/calendario-impositivo/tablero', 'icono' => 'fa-chart-bar'],
    ];

    /** @var list<array{nombre: string, slug: string}> */
    private const PERMISOS = [
        ['nombre' => 'Listar calendario impositivo (mis tareas)', 'slug' => 'listar-calendario-impositivo'],
        ['nombre' => 'Cerrar tarea calendario impositivo', 'slug' => 'cerrar-calendario-impositivo-tarea'],
        ['nombre' => 'Cargar calendario impositivo', 'slug' => 'cargar-calendario-impositivo'],
        ['nombre' => 'Administrar calendario impositivo', 'slug' => 'administrar-calendario-impositivo'],
        ['nombre' => 'Ver tablero KPI calendario impositivo', 'slug' => 'ver-tablero-calendario-impositivo'],
    ];

    /** @var list<string> */
    private const ROLES_FULL = ['administrador', 'Enc-contaduría', 'Enc-impuestos'];

    /** @var list<string> */
    private const ROLES_TAREAS = ['Op-impuestos'];

    /** @var list<string> */
    private const ROLES_TABLERO = ['Enc-admin'];

    public function up(): void
    {
        $anclaId = (int) (DB::table('menu')->where('url', '#config-modulo-contable')->value('id') ?? 0);
        if ($anclaId <= 0) {
            $anclaId = (int) (DB::table('menu')->where('nombre', 'like', 'Presentaciones a organismos%')->value('id') ?? 0);
        }
        if ($anclaId <= 0) {
            return;
        }

        $padreId = $this->upsertMenu($anclaId, self::MENU_PADRE_NOMBRE, self::MENU_PADRE_URL, 'fa-calendar-alt');
        $hijos = [];
        foreach (self::MENUS_HIJOS as $hijo) {
            $hijos[$hijo['url']] = $this->upsertMenu($padreId, $hijo['nombre'], $hijo['url'], $hijo['icono']);
        }

        $permisoIds = [];
        foreach (self::PERMISOS as $perm) {
            $permisoIds[$perm['slug']] = $this->upsertPermiso($perm['nombre'], $perm['slug'], $padreId);
        }

        $rolesFull = $this->rolIds(self::ROLES_FULL);
        $rolesTareas = $this->rolIds(array_merge(self::ROLES_FULL, self::ROLES_TAREAS));
        $rolesTablero = $this->rolIds(array_merge(self::ROLES_FULL, self::ROLES_TABLERO));
        $rolesCarga = $rolesFull; // Enc + admin; responsable Op se habilita por perfil en runtime + permiso asignado abajo

        // Op-impuestos: listar + cerrar
        $this->asignarPermisos($rolesTareas, [
            $permisoIds['listar-calendario-impositivo'],
            $permisoIds['cerrar-calendario-impositivo-tarea'],
        ]);
        // Enc/admin: todos
        $this->asignarPermisos($rolesFull, array_values($permisoIds));
        // Enc-admin: solo tablero
        $this->asignarPermisos($this->rolIds(self::ROLES_TABLERO), [
            $permisoIds['ver-tablero-calendario-impositivo'],
        ]);

        // Menús
        $this->asignarMenu($rolesTareas, [$padreId, $hijos['contable/calendario-impositivo/mis-tareas']]);
        $this->asignarMenu($rolesCarga, [$padreId, $hijos['contable/calendario-impositivo/cargar']]);
        $this->asignarMenu($rolesTablero, [$padreId, $hijos['contable/calendario-impositivo/tablero']]);
        // Enc/admin ven los tres
        $this->asignarMenu($rolesFull, array_merge([$padreId], array_values($hijos)));

        $this->vincularCadenaPadres($padreId, array_values(array_unique(array_merge($rolesTareas, $rolesTablero, $rolesFull))));

        // Op responsable (gsurace): permisos de carga/admin/tablero sin promover a Enc
        $gsuraceId = (int) (DB::table('usuario')->where('usuario', 'gsurace')->value('id') ?? 0);
        $opImpuestosId = (int) (DB::table('rol')->where('nombre', 'Op-impuestos')->value('id') ?? 0);
        if ($gsuraceId > 0 && $opImpuestosId > 0) {
            foreach ([
                'cargar-calendario-impositivo',
                'administrar-calendario-impositivo',
                'ver-tablero-calendario-impositivo',
            ] as $slug) {
                $pid = $permisoIds[$slug] ?? 0;
                if ($pid > 0 && ! DB::table('permiso_rol')->where('permiso_id', $pid)->where('rol_id', $opImpuestosId)->exists()) {
                    // No otorgamos a todo Op-impuestos; el controller valida perfil responsable.
                }
            }
            // Menú carga + tablero visibles para Op-impuestos (controller filtra no-responsables)
            $this->asignarMenu([$opImpuestosId], [
                $hijos['contable/calendario-impositivo/cargar'],
                $hijos['contable/calendario-impositivo/tablero'],
            ]);
            foreach ([
                'cargar-calendario-impositivo',
                'administrar-calendario-impositivo',
                'ver-tablero-calendario-impositivo',
            ] as $slug) {
                $pid = $permisoIds[$slug];
                if (! DB::table('permiso_rol')->where('permiso_id', $pid)->where('rol_id', $opImpuestosId)->exists()) {
                    DB::table('permiso_rol')->insert(['permiso_id' => $pid, 'rol_id' => $opImpuestosId]);
                }
            }
        }

        $this->seedDatosIniciales();
        SuitecrmPermiso::flushCachePermisos();
    }

    public function down(): void
    {
        foreach (self::PERMISOS as $perm) {
            $permisoId = (int) (DB::table('permiso')->where('slug', $perm['slug'])->value('id') ?? 0);
            if ($permisoId > 0) {
                DB::table('permiso_rol')->where('permiso_id', $permisoId)->delete();
                DB::table('permiso')->where('id', $permisoId)->delete();
            }
        }

        $urls = array_merge([self::MENU_PADRE_URL], array_column(self::MENUS_HIJOS, 'url'));
        foreach ($urls as $url) {
            $menuId = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
            if ($menuId > 0) {
                DB::table('menu_rol')->where('menu_id', $menuId)->delete();
                DB::table('menu')->where('id', $menuId)->delete();
            }
        }

        SuitecrmPermiso::flushCachePermisos();
    }

    private function seedDatosIniciales(): void
    {
        $ids = [];
        foreach (['mgonzalez', 'agodino', 'gsurace', 'gdominick'] as $login) {
            $ids[$login] = (int) (DB::table('usuario')->where('usuario', $login)->value('id') ?? 0);
        }

        $now = now();
        $configs = [
            'medir_desde' => '2026-12-01',
            'horas_dia' => '8',
        ];
        foreach ($configs as $clave => $valor) {
            if (! DB::table('calendario_impositivo_config')->where('clave', $clave)->exists()) {
                DB::table('calendario_impositivo_config')->insert([
                    'clave' => $clave,
                    'valor' => $valor,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $colabs = [
            ['hoja_nombre' => 'Marisol', 'usuario' => 'mgonzalez'],
            ['hoja_nombre' => 'Antonella', 'usuario' => 'agodino'],
        ];
        foreach ($colabs as $c) {
            $uid = $ids[$c['usuario']] ?? 0;
            if ($uid <= 0) {
                continue;
            }
            if (! DB::table('calendario_impositivo_colaboradora')->where('hoja_nombre', $c['hoja_nombre'])->exists()) {
                DB::table('calendario_impositivo_colaboradora')->insert([
                    'hoja_nombre' => $c['hoja_nombre'],
                    'usuario_id' => $uid,
                    'activo' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        $perfiles = [
            ['usuario' => 'mgonzalez', 'perfil' => 'colaboradora'],
            ['usuario' => 'agodino', 'perfil' => 'colaboradora'],
            ['usuario' => 'gsurace', 'perfil' => 'responsable'],
            ['usuario' => 'gdominick', 'perfil' => 'gerencia'],
        ];
        foreach ($perfiles as $p) {
            $uid = $ids[$p['usuario']] ?? 0;
            if ($uid <= 0) {
                continue;
            }
            if (! DB::table('calendario_impositivo_perfil')->where('usuario_id', $uid)->where('perfil', $p['perfil'])->exists()) {
                DB::table('calendario_impositivo_perfil')->insert([
                    'usuario_id' => $uid,
                    'perfil' => $p['perfil'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (DB::table('calendario_impositivo_sp_parametro')->count() > 0) {
            return;
        }

        // En entornos sin esos logins (ej. Ferli) el id queda 0: FK exige null, no 0.
        $antonella = (($ids['agodino'] ?? 0) > 0) ? (int) $ids['agodino'] : null;
        $marisol = (($ids['mgonzalez'] ?? 0) > 0) ? (int) $ids['mgonzalez'] : null;

        $params = [
            // Excepciones (no cuentan en SP día del vto) — con responsable o sin
            ['CANON SEMANAL', true, $marisol, 10],
            ['CANNON QUINCENAL', true, $marisol, 20],
            ['CANON QUINCENAL', true, $marisol, 25],
            ['SHOWS MDA', true, $marisol, 30],
            ['CONVENIO MULTILATERAL', true, $antonella, 40],
            ['ARBA - PLAN DE PAGO', true, $marisol, 50],
            ['ARBA-PLAN IIBB', true, $antonella, 60],
            ['VIALIDAD', true, null, 70],
            // Sin responsable (no cuentan en KPI)
            ['PLANES DE PAGO', false, null, 80],
            ['Licencia CFA', false, null, 90],
            ['AYSA LUDOPATIA', false, null, 100],
            ['ABL LUDOPATIA', false, null, 110],
            ['CASCBA', false, null, 120],
            // Antonella
            ['SICORE', false, $antonella, 200],
            ['IMPUESTO ESPECIFICO', false, $antonella, 210],
            // Marisol (catch-all al final)
            ['RETENCIONES SUSS', false, $marisol, 300],
            ['RETENCIONES IIBB', false, $marisol, 310],
            ['PERCEPCIONES IIBB', false, $marisol, 320],
            ['INMOBILIARIO', false, $marisol, 330],
            ['PATENTES', false, $marisol, 340],
            ['SEGURIDAD E HIGIENE', false, $marisol, 350],
            ['TASA DE SERVICIOS GENERALES', false, $marisol, 360],
            ['RULETAS', false, $marisol, 370],
            ['MOTORES', false, $marisol, 380],
            ['ENTIDAD', false, $marisol, 390],
            ['DONACION', false, $marisol, 400],
            ['CANON', false, $marisol, 410],
        ];

        foreach ($params as [$patron, $exc, $uid, $orden]) {
            $usuarioId = ($uid !== null && (int) $uid > 0) ? (int) $uid : null;
            DB::table('calendario_impositivo_sp_parametro')->insert([
                'concepto_patron' => $patron,
                'es_excepcion' => $exc ? 1 : 0,
                'usuario_id' => $usuarioId,
                'orden' => $orden,
                'activo' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Feriados dic-2026 de la maqueta
        foreach (['2026-12-07', '2026-12-08', '2026-12-24', '2026-12-25', '2026-12-31'] as $f) {
            if (! DB::table('calendario_impositivo_dia_no_laborable')->where('fecha', $f)->whereNull('usuario_id')->exists()) {
                DB::table('calendario_impositivo_dia_no_laborable')->insert([
                    'fecha' => $f,
                    'tipo' => in_array($f, ['2026-12-24', '2026-12-31'], true) ? 'empresa_cerrada' : 'feriado',
                    'usuario_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function upsertMenu(int $padreId, string $nombre, string $url, string $icono): int
    {
        $orden = (int) (DB::table('menu')->where('menu_id', $padreId)->max('orden') ?? 0) + 1;
        $menuId = (int) (DB::table('menu')->where('url', $url)->value('id') ?? 0);
        if ($menuId === 0) {
            return (int) DB::table('menu')->insertGetId([
                'menu_id' => $padreId,
                'nombre' => $nombre,
                'url' => $url,
                'orden' => $orden,
                'icono' => $icono,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('menu')->where('id', $menuId)->update([
            'menu_id' => $padreId,
            'nombre' => $nombre,
            'icono' => $icono,
            'updated_at' => now(),
        ]);

        return $menuId;
    }

    private function upsertPermiso(string $nombre, string $slug, int $menuId): int
    {
        $permisoId = (int) (DB::table('permiso')->where('slug', $slug)->value('id') ?? 0);
        if ($permisoId === 0) {
            return (int) DB::table('permiso')->insertGetId([
                'nombre' => $nombre,
                'slug' => $slug,
                'menu_id' => $menuId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('permiso')->where('id', $permisoId)->update([
            'nombre' => $nombre,
            'menu_id' => $menuId,
            'updated_at' => now(),
        ]);

        return $permisoId;
    }

    /** @param list<string> $nombres @return list<int> */
    private function rolIds(array $nombres): array
    {
        return DB::table('rol')
            ->whereIn('nombre', $nombres)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @param list<int> $rolIds @param list<int> $permisoIds */
    private function asignarPermisos(array $rolIds, array $permisoIds): void
    {
        foreach ($rolIds as $rolId) {
            if ($rolId <= 0) {
                continue;
            }
            foreach ($permisoIds as $permisoId) {
                if ($permisoId <= 0) {
                    continue;
                }
                if (! DB::table('permiso_rol')->where('permiso_id', $permisoId)->where('rol_id', $rolId)->exists()) {
                    DB::table('permiso_rol')->insert(['permiso_id' => $permisoId, 'rol_id' => $rolId]);
                }
            }
        }
    }

    /** @param list<int> $rolIds @param list<int> $menuIds */
    private function asignarMenu(array $rolIds, array $menuIds): void
    {
        foreach ($rolIds as $rolId) {
            if ($rolId <= 0) {
                continue;
            }
            foreach ($menuIds as $menuId) {
                if ($menuId <= 0) {
                    continue;
                }
                if (! DB::table('menu_rol')->where('menu_id', $menuId)->where('rol_id', $rolId)->exists()) {
                    DB::table('menu_rol')->insert(['menu_id' => $menuId, 'rol_id' => $rolId]);
                }
            }
        }
    }

    /** @param list<int> $rolIds */
    private function vincularCadenaPadres(int $menuId, array $rolIds): void
    {
        $actual = $menuId;
        $vistos = [];
        while ($actual > 0 && ! isset($vistos[$actual])) {
            $vistos[$actual] = true;
            $padre = (int) (DB::table('menu')->where('id', $actual)->value('menu_id') ?? 0);
            if ($padre <= 0) {
                break;
            }
            foreach ($rolIds as $rolId) {
                if ($rolId <= 0) {
                    continue;
                }
                if (! DB::table('menu_rol')->where('menu_id', $padre)->where('rol_id', $rolId)->exists()) {
                    DB::table('menu_rol')->insert(['menu_id' => $padre, 'rol_id' => $rolId]);
                }
            }
            $actual = $padre;
        }
    }
};
