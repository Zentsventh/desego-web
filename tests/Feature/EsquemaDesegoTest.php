<?php

namespace Tests\Feature;

use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\Rol;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class EsquemaDesegoTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_el_esquema_tiene_las_61_tablas_de_negocio_y_94_claves_foraneas(): void
    {
        $base = DB::getDatabaseName();
        $tablas = DB::table('information_schema.tables')->where('table_schema', $base)->where('table_name', '!=', 'migrations')->count();
        $claves = DB::table('information_schema.table_constraints')->where('constraint_schema', $base)->where('constraint_type', 'FOREIGN KEY')->count();

        $this->assertSame(61, $tablas);
        $this->assertSame(94, $claves);
    }

    public function test_los_roles_y_permisos_sembrados_coinciden_con_la_matriz_del_dominio(): void
    {
        $this->assertSame(count(Rol::cases()), DB::table('roles')->count());
        $this->assertSame(count(Permiso::cases()), DB::table('permisos')->count());

        foreach (Rol::cases() as $rol) {
            $esperados = array_map(static fn (Permiso $permiso): string => $permiso->value, Permiso::paraRol($rol));
            $asignados = DB::table('roles_permisos')
                ->join('roles', 'roles.id', '=', 'roles_permisos.rol_id')
                ->join('permisos', 'permisos.id', '=', 'roles_permisos.permiso_id')
                ->where('roles.codigo', $rol->value)
                ->pluck('permisos.codigo')
                ->all();
            sort($esperados);
            sort($asignados);
            $this->assertSame($esperados, $asignados, "Permisos inesperados para el rol {$rol->value}");
        }
    }

    public function test_el_catalogo_oficial_se_siembra_con_variantes_y_precios_por_canal(): void
    {
        $this->sembrarCatalogo();

        $this->assertSame(55, DB::table('productos')->count());
        $this->assertSame(55, DB::table('variantes_producto')->count());
        $this->assertSame(0, DB::table('variantes_producto')->whereNotExists(function ($consulta): void {
            $consulta->selectRaw('1')->from('precios_variante')->whereColumn('precios_variante.variante_id', 'variantes_producto.id');
        })->count());
    }

    public function test_solo_una_ocupacion_activa_por_mesa(): void
    {
        $sesionId = $this->abrirSesion();
        $mesaId = (int) DB::table('mesas')->value('id');
        $ocupacion = ['sesion_id' => $sesionId, 'mesa_id' => $mesaId, 'validada_por' => $this->administradorId, 'inicio_en' => now()->utc()];
        DB::table('ocupaciones_mesa')->insert($ocupacion);

        $this->expectException(QueryException::class);
        DB::table('ocupaciones_mesa')->insert($ocupacion);
    }

    public function test_la_inicializacion_se_puede_repetir_y_el_administrador_puede_ingresar_al_panel(): void
    {
        config(['desego.seeding.admin_email' => 'inicial@desego.test', 'desego.seeding.admin_password' => 'ClaveInicial#2026']);
        $this->seed(DatabaseSeeder::class);
        $usuario = DB::table('usuarios')->where('correo', 'inicial@desego.test')->first();
        $this->assertNotNull($usuario);
        $this->assertTrue(Hash::check('ClaveInicial#2026', $usuario->clave_hash));
        $qr = DB::table('mesas')->orderBy('id')->pluck('qr_codigo')->all();

        config(['desego.seeding.admin_password' => 'OtraClave#2026']);
        $this->seed(DatabaseSeeder::class);
        $this->assertSame($usuario->clave_hash, DB::table('usuarios')->where('id', $usuario->id)->value('clave_hash'));
        $this->assertSame(55, DB::table('productos')->count());
        $this->assertSame(55, DB::table('variantes_producto')->count());
        $this->assertSame(330, DB::table('precios_variante')->count());
        $this->assertSame($qr, DB::table('mesas')->orderBy('id')->pluck('qr_codigo')->all());

        $this->post('/admin', ['email' => 'inicial@desego.test', 'password' => 'ClaveInicial#2026'])
            ->assertRedirect('/admin')->assertSessionHasNoErrors()->assertSessionHas('usuario_id', $usuario->id);
        $this->get('/admin')->assertOk();
    }

    public function test_la_verificacion_del_esquema_oficial_funciona_con_la_base_migrada(): void
    {
        $this->artisan('desego:verify')->assertExitCode(0);
    }

    public function test_las_transiciones_de_estado_siguen_el_ciclo_de_vida_documentado(): void
    {
        $this->assertTrue(EstadoPedido::Confirmado->puedePasarA(EstadoPedido::EnPreparacion));
        $this->assertFalse(EstadoPedido::Borrador->puedePasarA(EstadoPedido::Entregado));
        $this->assertTrue(EstadoPedido::Entregado->esFinal());
        $this->assertFalse(EstadoReserva::Expirada->puedePasarA(EstadoReserva::Confirmada));
    }

    private function abrirSesion(): int
    {
        return (int) DB::table('sesiones_consumo')->insertGetId([
            'abierta_por' => $this->administradorId,
            'estado' => 'abierta',
            'abierta_en' => now()->utc(),
        ]);
    }
}
