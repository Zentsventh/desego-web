<?php

namespace Database\Seeders;

use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Usuarios de desarrollo y pruebas, uno por rol. No se ejecuta en producción.
 */
class UsuariosDemoSeeder extends Seeder
{
    public const CLAVE_DEMO = 'Desego2026!Demo';

    /**
     * @var array<string, array{0: string, 1: string}>
     */
    private const USUARIOS = [
        'administrador' => ['admin@desego.pe', 'Administrador DESEGO'],
        'mozo' => ['mozo@desego.pe', 'Mozo Demo'],
        'recepcion' => ['recepcion@desego.pe', 'Recepción Demo'],
        'cocina_barra' => ['cocina@desego.pe', 'Cocina y Barra Demo'],
        'caja' => ['caja@desego.pe', 'Caja Demo'],
        'despacho' => ['despacho@desego.pe', 'Despacho Demo'],
        'limpieza' => ['limpieza@desego.pe', 'Limpieza Demo'],
        'agente_atencion' => ['atencion@desego.pe', 'Agente de Atención Demo'],
        'responsable_personal' => ['personal@desego.pe', 'Responsable de Personal Demo'],
        'cliente' => ['cliente@desego.pe', 'Cliente Demo'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $ahora = now()->utc();

        DB::transaction(function () use ($ahora): void {
            foreach (self::USUARIOS as $codigoRol => [$correo, $nombre]) {
                $rolId = DB::table('roles')->where('codigo', $codigoRol)->value('id');
                if ($rolId === null) {
                    continue;
                }

                $usuarioId = DB::table('usuarios')->where('correo', $correo)->value('id');
                if ($usuarioId === null) {
                    $usuarioId = DB::table('usuarios')->insertGetId([
                        'correo' => $correo,
                        'clave_hash' => Hash::make(self::CLAVE_DEMO),
                        'estado' => EstadoUsuario::Activo->value,
                        'creado_en' => $ahora,
                    ]);
                } else {
                    DB::table('usuarios')->where('id', $usuarioId)->update([
                        'clave_hash' => Hash::make(self::CLAVE_DEMO),
                        'estado' => EstadoUsuario::Activo->value,
                    ]);
                }

                DB::table('usuarios_roles')->updateOrInsert(
                    ['usuario_id' => $usuarioId, 'rol_id' => $rolId],
                    ['asignado_en' => $ahora],
                );

                if ($codigoRol === Rol::Cliente->value) {
                    DB::table('clientes')->updateOrInsert(
                        ['usuario_id' => $usuarioId],
                        ['nombre' => $nombre, 'correo' => $correo, 'creado_en' => $ahora, 'estado' => EstadoUsuario::Activo->value],
                    );

                    continue;
                }

                DB::table('empleados')->updateOrInsert(
                    ['usuario_id' => $usuarioId],
                    [
                        'nombre' => $nombre,
                        'cargo' => $codigoRol,
                        'fecha_ingreso' => $ahora->toDateString(),
                        'estado' => EstadoUsuario::Activo->value,
                    ],
                );
            }
        });
    }
}
