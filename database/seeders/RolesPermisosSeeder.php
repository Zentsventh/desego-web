<?php

namespace Database\Seeders;

use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesPermisosSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach (Permiso::cases() as $permiso) {
                DB::table('permisos')->insertOrIgnore(['codigo' => $permiso->value, 'descripcion' => $permiso->descripcion()]);
            }

            foreach (Rol::cases() as $rol) {
                DB::table('roles')->insertOrIgnore(['codigo' => $rol->value, 'descripcion' => $rol->name, 'activo' => 1]);
                $rolId = DB::table('roles')->where('codigo', $rol->value)->value('id');
                foreach (Permiso::paraRol($rol) as $permiso) {
                    DB::table('roles_permisos')->insertOrIgnore([
                        'rol_id' => $rolId,
                        'permiso_id' => DB::table('permisos')->where('codigo', $permiso->value)->value('id'),
                    ]);
                }
            }
        });
    }
}
