<?php

namespace Tests\Concerns;

use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Rol;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\DatosOperativosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PDO;

/**
 * Base de datos MySQL/MariaDB aislada por proceso de pruebas, construida con las migraciones oficiales.
 *
 * Antes de cada prueba se vacían todas las tablas y se siembran roles, permisos y datos operativos
 * (estaciones, mesas, zonas de reparto y parámetros). El catálogo se siembra solo si se invoca
 * {@see self::sembrarCatalogo()}.
 */
trait CreatesRestaurantDatabase
{
    protected static ?PDO $server = null;

    protected static ?string $testDatabase = null;

    protected ?int $administradorId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $config = config('database.connections.mysql');
        if (self::$testDatabase === null) {
            self::$server = new PDO(sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $config['host'], $config['port']), $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            self::$testDatabase = 'desego_test_'.bin2hex(random_bytes(6));
            self::$server->exec('CREATE DATABASE `'.self::$testDatabase.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
        config(['database.default' => 'mysql', 'database.connections.mysql.database' => self::$testDatabase]);
        DB::purge();
        DB::purge('mysql');
        DB::setDefaultConnection('mysql');
        $pdo = DB::connection('mysql')->getPdo();
        if (! DB::getSchemaBuilder()->hasTable('usuarios')) {
            $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        }

        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (array_diff($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), ['migrations']) as $table) {
            $pdo->exec('DELETE FROM `'.$table.'`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->seed(RolesPermisosSeeder::class);
        $this->administradorId = $this->crearUsuario(Rol::Administrador, 'admin@desego.test', 'Administrador de pruebas');
        app(DatosOperativosSeeder::class)->run($this->administradorId);
    }

    protected function tearDown(): void
    {
        $pdo = DB::connection()->getPdo();
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null && preg_match('/^desego_test_[a-f0-9]{12}$/', self::$testDatabase ?? '')) {
            self::$server->exec('DROP DATABASE `'.self::$testDatabase.'`');
        }
        self::$server = null;
        self::$testDatabase = null;
        parent::tearDownAfterClass();
    }

    protected function sembrarCatalogo(): void
    {
        $this->seed(CatalogoSeeder::class);
    }

    /**
     * Crea un usuario con un rol. Los clientes reciben ficha en clientes; el resto de perfiles, ficha en empleados.
     *
     * @return int Identificador del usuario creado.
     */
    protected function crearUsuario(Rol $rol, ?string $correo = null, string $nombre = 'Usuario de pruebas', string $clave = 'ClaveSegura#2026'): int
    {
        $ahora = now()->utc();
        $usuarioId = (int) DB::table('usuarios')->insertGetId([
            'correo' => $correo ?? fake()->unique()->safeEmail(),
            'clave_hash' => Hash::make($clave),
            'estado' => EstadoUsuario::Activo->value,
            'creado_en' => $ahora,
        ]);
        DB::table('usuarios_roles')->insert([
            'usuario_id' => $usuarioId,
            'rol_id' => DB::table('roles')->where('codigo', $rol->value)->value('id'),
            'asignado_en' => $ahora,
        ]);
        if ($rol === Rol::Cliente) {
            DB::table('clientes')->insert([
                'usuario_id' => $usuarioId,
                'nombre' => $nombre,
                'correo' => DB::table('usuarios')->where('id', $usuarioId)->value('correo'),
                'creado_en' => $ahora,
                'estado' => EstadoUsuario::Activo->value,
            ]);
        } else {
            DB::table('empleados')->insert([
                'usuario_id' => $usuarioId,
                'nombre' => $nombre,
                'cargo' => $rol->value,
                'fecha_ingreso' => $ahora->toDateString(),
                'estado' => EstadoUsuario::Activo->value,
            ]);
        }

        return $usuarioId;
    }
}
