<?php

namespace Tests\Feature;

use App\Support\Desego\Domain\Rol;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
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

    public function test_sincronizacion_bidireccional_entre_app_movil_y_cuenta_web_en_todas_las_secciones(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->sembrarCatalogo();
        $this->crearUsuario(Rol::Cliente, 'sync@desego.test', 'Cliente Omnicanal');

        $this->postJson('/api/mobile/login', [
            'email' => 'sync@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertOk();

        $syncInicial = $this->getJson('/api/mobile/sync')->assertOk();
        $productoId = (int) $syncInicial->json('catalog.products.0.id');
        $this->assertGreaterThan(0, $productoId);

        // 1. Favoritos: marcar en App -> aparece en sync móvil, /cuenta web y catálogo /carta
        $this->putJson('/api/mobile/favorites/'.$productoId, ['favorited' => true])
            ->assertOk()
            ->assertJsonPath('favorited', true);

        $this->assertContains($productoId, $this->getJson('/api/mobile/sync')->json('catalog.favorite_ids'));
        $this->assertSame($productoId, (int) $this->getJson('/api/mobile/account')->json('favorites.0.id'));

        $this->get('/carta')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Restaurant/Store')
                ->where('catalog.favorite_ids.0', $productoId));

        $this->get('/cuenta')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Restaurant/Account')
                ->where('account.favorites.0.id', $productoId));

        // 2. Perfil completo (DNI, fecha nacimiento, canal preferido) + verificación de correo + Ley 29733
        $this->postJson('/api/mobile/profile', [
            'name' => 'Valeria Marina Paredes',
            'phone' => '987111222',
            'document_type' => 'DNI',
            'document_number' => '45678912',
            'birth_date' => '1995-06-15',
            'canal_contacto_preferido' => 'whatsapp',
        ])->assertOk();

        $envioVerif = $this->postJson('/api/mobile/verify/send', ['channel' => 'email'])->assertOk();
        $codigoDev = (string) $envioVerif->json('dev_code');
        $this->assertNotEmpty($codigoDev);
        $this->postJson('/api/mobile/verify/confirm', ['channel' => 'email', 'code' => $codigoDev])->assertOk();

        $this->postJson('/api/mobile/consents', [
            'finalidad' => 'comunicaciones_comerciales',
            'concedido' => true,
        ])->assertOk();
        $this->postJson('/api/mobile/privacy', ['tipo' => 'acceso'])->assertOk();

        // 3. Direcciones (con booleano is_default) y métodos de pago (Plin y Tarjeta)
        $dirId = (int) $this->postJson('/api/mobile/addresses', [
            'label' => 'Oficina',
            'district' => 'Ate',
            'address_line' => 'Av. Nicolás Ayllón 4520',
            'reference' => 'Frente al parque',
            'is_default' => 1,
        ])->assertOk()->json('id');

        $pmPlinId = (string) $this->postJson('/api/mobile/payment-methods', [
            'type' => 'plin',
            'phone' => '987111222',
            'holder_name' => 'Valeria Paredes',
            'is_default' => true,
        ])->assertOk()->json('id');

        $this->postJson('/api/mobile/payment-methods', [
            'type' => 'card',
            'brand' => 'Visa',
            'last4' => '4242',
            'holder_name' => 'Valeria Paredes',
            'expiry' => '12/28',
            'is_default' => false,
        ])->assertOk();

        // 4. Checkout móvil, edición de pedido pendiente y flujo de reseña + Club DeSego
        $checkout = $this->postJson('/api/mobile/checkout', [
            'customer_name' => 'Valeria Marina Paredes',
            'email' => 'sync@desego.test',
            'phone' => '987111222',
            'consent' => true,
            'order_type' => 'Delivery',
            'payment_preference' => 'Yape/Plin',
            'saved_address_id' => $dirId,
            'address_line' => 'Av. Nicolás Ayllón 4520',
            'district' => 'Ate',
            'notes' => 'Poco ají por favor',
            'checkout_key' => 'mob-test-key-001',
            'items' => [
                ['product_id' => $productoId, 'quantity' => 2],
            ],
        ])->assertOk();

        $pedidoId = (int) $checkout->json('order_id');
        $this->assertGreaterThan(0, $pedidoId);

        $this->postJson('/api/mobile/orders/'.$pedidoId.'/modify', [
            'notes' => 'Ají aparte en envase pequeño',
            'recipient_phone' => '999888777',
            'address_line' => 'Av. Nicolás Ayllón 4580',
            'district' => 'Ate',
        ])->assertOk();

        // Simular entrega y pago aprobado de S/ 500 para probar Club DeSego y Reseñas
        $cuentaId = (int) DB::table('pedidos')->where('id', $pedidoId)->value('cuenta_id');
        $this->assertGreaterThan(0, $cuentaId);
        DB::table('pedidos')->where('id', $pedidoId)->update(['estado' => 'entregado']);
        DB::table('pagos')->insert([
            'cuenta_id' => $cuentaId,
            'pedido_id' => $pedidoId,
            'medio' => 'billetera',
            'monto' => 500.00,
            'moneda' => 'PEN',
            'estado' => 'aprobado',
            'clave_idempotencia' => 'MOBILE-COMPAT-TEST-PAYMENT-001',
            'verificado_en' => now()->utc(),
            'creado_en' => now()->utc(),
        ]);

        $cuentaConPuntos = $this->getJson('/api/mobile/account')->assertOk();
        $this->assertGreaterThanOrEqual(50, (int) $cuentaConPuntos->json('loyalty.points_balance'));

        $rewardId = (int) $cuentaConPuntos->json('rewards.0.id');
        $this->postJson('/api/mobile/loyalty/redeem', ['reward_id' => $rewardId])
            ->assertOk()
            ->assertJsonStructure(['redemption_code', 'points_balance']);

        $this->postJson('/api/mobile/reviews', [
            'order_id' => $pedidoId,
            'product_id' => $productoId,
            'rating' => 5,
            'comment' => 'Excelente frescura y entrega puntual.',
        ])->assertOk();

        // 5. Soporte omnicanal (crea ticket en conversaciones y permite respuesta)
        $ticket = $this->postJson('/api/mobile/support', [
            'subject' => 'Consulta sobre boleta electrónica',
            'category' => 'billing',
            'priority' => 'normal',
            'message' => 'Hola, quisiera recibir mi comprobante al correo.',
        ])->assertSuccessful();
        $ticketId = (int) $ticket->json('id');

        $this->postJson('/api/mobile/support/'.$ticketId.'/reply', [
            'message' => 'Adjunto mi número de orden para referencia.',
        ])->assertOk();

        // 6. Reservas desde móvil (crear y cancelar)
        $fechaFutura = now('America/Lima')->addDays(3)->format('Y-m-d');
        $reserva = $this->postJson('/api/mobile/reservations', [
            'customer_name' => 'Valeria Marina Paredes',
            'phone' => '987111222',
            'email' => 'sync@desego.test',
            'date' => $fechaFutura,
            'time' => '13:00',
            'people' => 2,
        ])->assertSuccessful();
        $reservaId = (int) $reserva->json('id');

        $this->postJson('/api/mobile/reservations/'.$reservaId.'/cancel')->assertOk();

        // 7. Verificar que TODO lo operado en el App se refleja íntegramente en la vista Web /cuenta
        $this->get('/cuenta')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Restaurant/Account')
                ->where('account.customer.full_name', 'Valeria Marina Paredes')
                ->where('account.customer.document_number', '45678912')
                ->where('account.customer.birth_date', '1995-06-15')
                ->where('account.customer.canal_contacto_preferido', 'whatsapp')
                ->where('account.addresses.0.is_default', true)
                ->where('account.payment_methods.0.id', $pmPlinId)
                ->where('account.orders.0.notes', 'Ají aparte en envase pequeño')
                ->has('account.loyalty.redemptions', 1)
                ->has('account.reviews', 1)
                ->has('account.tickets', 1)
                ->has('account.solicitudes_privacidad', 1));
    }
}
