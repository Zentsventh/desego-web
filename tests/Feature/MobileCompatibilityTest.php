<?php

namespace Tests\Feature;

use App\Support\Desego\Domain\Rol;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class MobileCompatibilityTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_la_sesion_invitada_y_la_sincronizacion_entregan_catalogo_y_token(): void
    {
        $this->sembrarCatalogo();

        $this->getJson('/api/mobile/session')->assertOk()
            ->assertJsonPath('authenticated', false)
            ->assertJsonPath('user', null)
            ->assertJsonStructure(['csrfToken']);
        $this->getJson('/api/mobile/sync')->assertOk()
            ->assertJsonPath('authenticated', false)
            ->assertJsonPath('account', null)
            ->assertJsonStructure(['catalog' => ['products'], 'csrfToken']);
        $this->getJson('/api/mobile/account')->assertUnauthorized();
    }

    public function test_el_cliente_puede_iniciar_sesion_sincronizar_y_cerrar_sesion(): void
    {
        $this->crearUsuario(Rol::Cliente, 'movil@desego.test', 'Cliente movil');
        $this->sembrarCatalogo();

        $this->postJson('/api/mobile/login', ['email' => 'movil@desego.test', 'password' => 'ClaveSegura#2026'])
            ->assertOk()->assertJsonPath('user.email', 'movil@desego.test')
            ->assertJsonPath('user.role_code', 'customer')->assertJsonStructure(['csrfToken']);
        $this->getJson('/api/mobile/session')->assertJsonPath('authenticated', true);
        $this->getJson('/api/mobile/sync')->assertOk()
            ->assertJsonPath('user.email', 'movil@desego.test')
            ->assertJsonStructure(['catalog' => ['products'], 'account']);
        $this->getJson('/api/mobile/account')->assertOk();
        $this->postJson('/api/mobile/logout')->assertOk()->assertJsonPath('authenticated', false);
        $this->getJson('/api/mobile/account')->assertUnauthorized();
    }

    public function test_el_login_movil_rechaza_personal_y_credenciales_invalidas(): void
    {
        $this->postJson('/api/mobile/login', ['email' => 'admin@desego.test', 'password' => 'ClaveSegura#2026'])
            ->assertUnprocessable();
        $this->postJson('/api/mobile/login', ['email' => 'admin@desego.test', 'password' => 'incorrecta'])
            ->assertUnprocessable();
        $this->getJson('/api/mobile/session')->assertJsonPath('authenticated', false);
    }

    public function test_el_registro_movil_crea_la_cuenta_y_la_sesion(): void
    {
        $this->postJson('/api/mobile/register', [
            'name' => 'Cliente nuevo', 'email' => 'nuevo@desego.test',
            'phone' => '987654321', 'password' => 'ClaveSegura#2026',
            'password_confirmation' => 'ClaveSegura#2026',
        ])->assertCreated()->assertJsonPath('user.email', 'nuevo@desego.test');

        $this->assertDatabaseHas('usuarios', ['correo' => 'nuevo@desego.test']);
        $this->getJson('/api/mobile/session')->assertJsonPath('authenticated', true);
    }

    public function test_las_direcciones_moviles_exigen_sesion_y_pertenecen_al_cliente(): void
    {
        $this->postJson('/api/mobile/addresses', [])->assertUnauthorized();
        $this->crearUsuario(Rol::Cliente, 'primero@desego.test', 'Primer cliente');
        $this->crearUsuario(Rol::Cliente, 'segundo@desego.test', 'Segundo cliente');
        $this->postJson('/api/mobile/login', ['email' => 'primero@desego.test', 'password' => 'ClaveSegura#2026'])->assertOk();
        $direccion = $this->postJson('/api/mobile/addresses', [
            'district' => 'Ate', 'address_line' => 'Calle de prueba 123', 'label' => 'Casa',
        ])->assertOk()->json('id');
        $this->postJson('/api/mobile/logout')->assertOk();
        $this->postJson('/api/mobile/login', ['email' => 'segundo@desego.test', 'password' => 'ClaveSegura#2026'])->assertOk();
        $this->deleteJson('/api/mobile/addresses/'.$direccion)->assertNotFound();
        $this->assertDatabaseHas('direcciones_cliente', ['id' => $direccion, 'activa' => 1]);
    }
}
