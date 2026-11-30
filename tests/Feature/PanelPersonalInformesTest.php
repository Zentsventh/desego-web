<?php

namespace Tests\Feature;

use App\Services\Admin\RegistroSecciones;
use App\Support\Desego\Domain\Rol;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class PanelPersonalInformesTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_las_21_secciones_del_panel_cargan_para_administrador_y_aplican_rbac_por_rol(): void
    {
        $registro = app(RegistroSecciones::class);
        $secciones = $registro->todas();
        $this->assertCount(21, $secciones);

        $this->post('/admin', [
            'email' => 'admin@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        foreach (array_keys($secciones) as $clave) {
            $ruta = $clave === 'dashboard' ? '/admin' : '/admin/seccion/'.$clave;
            $this->get($ruta)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Restaurant/Admin')
                    ->where('section', $clave));
        }

        $this->post('/salir');

        $this->crearUsuario(Rol::Limpieza, 'limpieza.panel@desego.test', 'Operario Limpieza', 'ClaveSegura#2026');
        $this->post('/admin', [
            'email' => 'limpieza.panel@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        $this->get('/admin')->assertRedirect('/admin/seccion/salon');
        $this->get('/admin/seccion/salon')->assertOk();
        $this->get('/admin/seccion/usuarios')->assertForbidden();
        $this->get('/admin/seccion/configuracion')->assertForbidden();

        $this->post('/salir');

        $this->crearUsuario(Rol::ResponsablePersonal, 'personal.panel@desego.test', 'Responsable Personal', 'ClaveSegura#2026');
        $this->post('/admin', [
            'email' => 'personal.panel@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        $this->get('/admin')->assertRedirect('/admin/seccion/equipo');
        $this->get('/admin/seccion/equipo')->assertOk();
        $this->get('/admin/seccion/usuarios')->assertForbidden();
    }

    public function test_gestion_de_personal_turnos_asistencias_y_ausencias(): void
    {
        $this->crearUsuario(Rol::ResponsablePersonal, 'rrhh@desego.test', 'Jefa de Personal', 'ClaveSegura#2026');
        $mozoUsuarioId = $this->crearUsuario(Rol::Mozo, 'mozo.turno@desego.test', 'Mozo Turno', 'ClaveSegura#2026');
        $empleadoId = (int) DB::table('empleados')->where('usuario_id', $mozoUsuarioId)->value('id');

        $this->post('/admin', [
            'email' => 'rrhh@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        $this->post('/admin/acciones/equipo', [
            'action' => 'turno.guardar',
            'nombre' => 'Turno Almuerzo Marino',
            'hora_inicio' => '11:00',
            'hora_fin' => '17:00',
            'activo' => true,
        ])->assertRedirect();

        $turnoId = (int) DB::table('turnos')->where('nombre', 'Turno Almuerzo Marino')->value('id');
        $this->assertGreaterThan(0, $turnoId);

        $fecha = now('America/Lima')->toDateString();
        $this->post('/admin/acciones/equipo', [
            'action' => 'turno.asignar',
            'empleado_id' => $empleadoId,
            'turno_id' => $turnoId,
            'fecha' => $fecha,
        ])->assertRedirect();

        $asignacionId = (int) DB::table('asignaciones_turno')->where('empleado_id', $empleadoId)->value('id');
        $this->assertGreaterThan(0, $asignacionId);

        $this->post('/admin/acciones/equipo', [
            'action' => 'asistencia.entrada',
            'asignacion_id' => $asignacionId,
            'observacion' => 'Ingreso puntual',
        ])->assertRedirect();

        $this->post('/admin/acciones/equipo', [
            'action' => 'asistencia.salida',
            'asignacion_id' => $asignacionId,
            'observacion' => 'Cierre de turno conforme',
        ])->assertRedirect();

        $this->assertNotNull(DB::table('asistencias')->where('asignacion_id', $asignacionId)->value('salida_en'));

        $desde = now('America/Lima')->addDays(3)->toDateString();
        $hasta = now('America/Lima')->addDays(4)->toDateString();
        $this->post('/admin/acciones/equipo', [
            'action' => 'ausencia.solicitar',
            'empleado_id' => $empleadoId,
            'tipo' => 'permiso',
            'fecha_inicio' => $desde,
            'fecha_fin' => $hasta,
        ])->assertRedirect();

        $solicitudId = (int) DB::table('solicitudes_ausencia')->where('empleado_id', $empleadoId)->value('id');
        $this->post('/admin/acciones/equipo', [
            'action' => 'ausencia.resolver',
            'id' => $solicitudId,
            'estado' => 'aprobada',
        ])->assertRedirect();

        $this->assertSame('aprobada', DB::table('solicitudes_ausencia')->where('id', $solicitudId)->value('estado'));
    }

    public function test_indicadores_exportacion_csv_parametros_auditados_y_respaldo_cifrado(): void
    {
        $this->post('/admin', [
            'email' => 'admin@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        $csv = $this->get('/admin/reportes/exportar?tipo=diario')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertNotEmpty($csv->getContent());

        $auditoriasPrevias = DB::table('auditoria_eventos')->count();
        $this->post('/admin/acciones/configuracion', [
            'action' => 'restaurante.datos',
            'restaurant_name' => 'DESEGO Cevichería Huaycán',
            'restaurant_whatsapp' => '+51 987 654 321',
            'restaurant_address' => 'Huaycán, Ate, Lima',
        ])->assertRedirect();

        $this->assertGreaterThan($auditoriasPrevias, DB::table('auditoria_eventos')->count());

        $tempDir = storage_path('framework/testing/backups_'.bin2hex(random_bytes(4)));
        config(['desego.backup.storage_dir' => $tempDir]);

        $this->artisan('desego:backup')->assertExitCode(0);
        $archivos = glob($tempDir.DIRECTORY_SEPARATOR.'desego_backup_*.enc') ?: [];
        $this->assertCount(1, $archivos);

        $nombreRespaldo = basename($archivos[0]);
        $this->artisan('desego:restore', [
            'archivo' => $nombreRespaldo,
            '--confirm' => 'RESTORE-DESEGO',
        ])->assertExitCode(0);

        foreach (glob($tempDir.DIRECTORY_SEPARATOR.'*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tempDir);
    }
}
