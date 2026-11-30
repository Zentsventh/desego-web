<?php

namespace Tests\Feature;

use App\Services\Identidad\AutenticacionService;
use App\Services\Identidad\RecuperacionClaveService;
use App\Support\Desego\Domain\Rol;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class IdentidadCrmApiTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_api_v1_login_me_perfil_y_logout_emiten_y_revocan_token(): void
    {
        $this->crearUsuario(Rol::Cliente, 'cliente.api@desego.test', 'Valeria Marinos', 'ClaveSegura#2026');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'cliente.api@desego.test',
            'password' => 'ClaveSegura#2026',
            'canal' => 'app',
        ])->assertOk()
            ->assertHeader('X-Correlation-ID')
            ->assertJsonPath('actor.correo', 'cliente.api@desego.test');

        $token = (string) $login->json('token');
        $this->assertNotEmpty($token);
        $this->assertSame(1, DB::table('sesiones_acceso')->whereNull('revocada_en')->count());

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('actor.nombre', 'Valeria Marinos');

        $this->withToken($token)
            ->patchJson('/api/v1/perfil', [
                'nombre' => 'Valeria Marinos Huaycán',
                'telefono' => '987654321',
                'canal_contacto_preferido' => 'whatsapp',
                'consentimiento_comercial' => true,
            ])
            ->assertOk()
            ->assertJsonPath('actualizado', true)
            ->assertJsonPath('actor.nombre', 'Valeria Marinos Huaycán');

        $this->assertSame(1, DB::table('consentimientos_cliente')->where('concedido', 1)->count());

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk()
            ->assertJsonPath('cerrada', true);

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'no_autenticado');
    }

    public function test_api_v1_bloquea_fuerza_bruta_tras_intentos_fallidos(): void
    {
        $this->crearUsuario(Rol::Cliente, 'bloqueo@desego.test', 'Cliente Bloqueo', 'ClaveSegura#2026');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'bloqueo@desego.test',
                'password' => 'ClaveIncorrecta#000',
            ])->assertUnauthorized();
        }

        $this->assertGreaterThanOrEqual(5, app(AutenticacionService::class)->intentosFallidos('bloqueo@desego.test', '127.0.0.1'));

        $this->postJson('/api/v1/auth/login', [
            'email' => 'bloqueo@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertStatus(429)
            ->assertJsonPath('code', 'limite_excedido');
    }

    public function test_aislamiento_horizontal_impide_consultar_recursos_de_otro_cliente(): void
    {
        $this->sembrarCatalogo();
        $varianteId = (int) DB::table('variantes_producto')->value('id');

        $this->crearUsuario(Rol::Cliente, 'cliente.a@desego.test', 'Cliente A', 'ClaveSegura#2026');
        $this->crearUsuario(Rol::Cliente, 'cliente.b@desego.test', 'Cliente B', 'ClaveSegura#2026');

        $tokenA = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'cliente.a@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->json('token');

        $tokenB = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'cliente.b@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->json('token');

        $pedidoA = $this->withToken($tokenA)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/pedidos', [
                'canal' => 'app',
                'modalidad' => 'recojo',
                'items' => [['variante_id' => $varianteId, 'cantidad' => 1]],
            ])
            ->assertCreated();

        $pedidoId = (string) $pedidoA->json('id');

        $fecha = now('America/Lima')->addDay()->toDateString();
        $reservaA = $this->withToken($tokenA)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/reservas', [
                'fecha' => $fecha,
                'hora' => '13:00',
                'personas' => 2,
                'contacto_nombre' => 'Cliente A',
                'contacto_telefono' => '988111222',
            ])
            ->assertCreated();

        $reservaId = (string) $reservaA->json('id');

        $rPedido = $this->withToken($tokenB)->getJson('/api/v1/pedidos/'.$pedidoId);
        $this->assertContains($rPedido->status(), [403, 404]);

        $rReserva = $this->withToken($tokenB)->getJson('/api/v1/reservas/'.$reservaId);
        $this->assertContains($rReserva->status(), [403, 404]);
    }

    public function test_crm_consentimientos_solicitudes_privacidad_y_recuperacion_clave(): void
    {
        $usuarioClienteId = $this->crearUsuario(Rol::Cliente, 'privacidad@desego.test', 'Cliente Privacidad', 'ClaveSegura#2026');

        $this->post('/ingresar', [
            'email' => 'privacidad@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/cuenta');

        $this->from('/cuenta')->post('/cuenta/consentimientos', [
            'finalidad' => 'promociones_email',
            'concedido' => true,
        ])->assertRedirect('/cuenta')->assertSessionHasNoErrors();

        $this->from('/cuenta')->post('/cuenta/privacidad', [
            'tipo' => 'rectificacion',
        ])->assertRedirect('/cuenta')->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('solicitudes_privacidad')->where('tipo', 'rectificacion')->count());
        $solicitudId = (int) DB::table('solicitudes_privacidad')->value('id');

        $this->post('/admin', [
            'email' => 'admin@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        $this->from('/admin/seccion/clientes')->post('/admin/acciones/clientes', [
            'action' => 'resolve_privacy',
            'id' => $solicitudId,
            'status' => 'atendida',
        ])->assertRedirect();

        $this->assertSame('atendida', DB::table('solicitudes_privacidad')->where('id', $solicitudId)->value('estado'));

        $tokenApi = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'privacidad@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->json('token');

        $tokenReset = app(RecuperacionClaveService::class)->emitirTokenParaUsuario($usuarioClienteId, 'privacidad@desego.test');
        $this->post('/restablecer-contrasena', [
            'token' => $tokenReset,
            'password' => 'NuevaClave#2027',
            'password_confirmation' => 'NuevaClave#2027',
        ])->assertRedirect(route('restaurant.login'));

        $this->withToken($tokenApi)->getJson('/api/v1/me')->assertUnauthorized();
    }
}
