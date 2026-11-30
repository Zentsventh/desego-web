<?php

namespace Database\Seeders;

use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $correo = mb_strtolower(trim((string) config('desego.seeding.admin_email')));
        $clave = (string) config('desego.seeding.admin_password');
        $usuarioId = DB::table('usuarios')->where('correo', $correo)->value('id');
        $esProduccion = app()->environment('production');

        if ($clave === '' && ! $esProduccion) {
            $clave = UsuariosDemoSeeder::CLAVE_DEMO;
        }
        if (! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Configura un DESEGO_ADMIN_EMAIL válido.');
        }
        if ($usuarioId === null && mb_strlen($clave) < 12) {
            throw new RuntimeException('Configura DESEGO_ADMIN_PASSWORD con al menos 12 caracteres.');
        }

        DB::transaction(function () use ($correo, $clave, $usuarioId): void {
            $this->call(RolesPermisosSeeder::class);
            if ($usuarioId === null) {
                $usuarioId = DB::table('usuarios')->insertGetId([
                    'correo' => $correo,
                    'clave_hash' => Hash::make($clave),
                    'estado' => EstadoUsuario::Activo->value,
                    'creado_en' => now()->utc(),
                ]);
                DB::table('usuarios_roles')->insert([
                    'usuario_id' => $usuarioId,
                    'rol_id' => DB::table('roles')->where('codigo', Rol::Administrador->value)->value('id'),
                    'asignado_en' => now()->utc(),
                ]);
                DB::table('empleados')->insert([
                    'usuario_id' => $usuarioId,
                    'nombre' => 'Administrador DESEGO',
                    'cargo' => Rol::Administrador->value,
                    'fecha_ingreso' => now()->utc()->toDateString(),
                    'estado' => EstadoUsuario::Activo->value,
                ]);
            }
            app(DatosOperativosSeeder::class)->run((int) $usuarioId);
            $this->call(CatalogoSeeder::class);
            $this->call(UsuariosDemoSeeder::class);
            if (! app()->environment('production')) {
                $this->call(Noviembre2026Seeder::class);
            }
        });
    }
}
