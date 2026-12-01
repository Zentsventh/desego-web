<?php

namespace Tests\Feature;

use App\Services\Compartido\IdentidadService;
use App\Services\Integraciones\NotificacionColaService;
use App\Services\Pagos\NiubizBillingData;
use App\Services\Pagos\NiubizGateway;
use App\Services\Pedidos\PedidoService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\DatabaseIntegrityAudit;
use App\Support\Desego\Domain\Rol;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Symfony\Component\Mime\Email;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class AuditoriaFuncionalTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_verificacion_telefonica_envia_codigo_y_lo_valida_una_sola_vez(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app['env'] = 'production';
        config(['services.whatsapp.token' => 'token-de-prueba', 'services.whatsapp.verification_endpoint' => 'https://example.test/messages']);
        $codigo = null;
        Http::fake(function ($request) use (&$codigo) {
            preg_match('/\b\d{6}\b/', (string) $request['text']['body'], $coincidencias);
            $codigo = $coincidencias[0] ?? null;

            return Http::response(['messages' => [['id' => 'test']]], 200);
        });

        try {
            $this->postJson('/api/reservas/verificar-cliente', ['phone' => '987123456'])
                ->assertOk()->assertJsonPath('debug_code', null);
            $this->assertNotNull($codigo);
            $this->postJson('/api/reservas/validar-otp', ['phone' => '987123456', 'code' => $codigo])
                ->assertOk()->assertSessionHas('reservas_telefono_verificado.telefono', '51987123456');
            $this->postJson('/api/reservas/validar-otp', ['phone' => '987123456', 'code' => $codigo])->assertUnprocessable();
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_verificacion_telefonica_no_afirma_envio_si_proveedor_no_esta_configurado(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app['env'] = 'production';
        config(['services.whatsapp.token' => null, 'desego.integration_environment.DESEGO_WHATSAPP_TOKEN' => null]);
        try {
            $this->postJson('/api/reservas/verificar-cliente', ['phone' => '987123456'])->assertStatus(503);
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_las_paginas_publicas_utilizan_el_esquema_actual(): void
    {
        $this->sembrarCatalogo();
        foreach (['/', '/carta', '/reservar', '/ubicacion', '/nuestra-esencia'] as $path) {
            $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Restaurant/Store')->has('catalog.products', 55));
        }
    }

    public function test_el_catalogo_publica_disponibilidad_y_precios_reales(): void
    {
        $this->sembrarCatalogo();
        $this->getJson('/api/v1/catalogo/productos')->assertOk()->assertJsonPath('products.0.can_order', true);
        $this->assertSame(330, DB::table('disponibilidades_variante')->count());
    }

    public function test_la_compra_web_guarda_el_pedido_una_sola_vez_y_recalcula_el_precio(): void
    {
        $this->sembrarCatalogo();
        $variantId = DB::table('variantes_producto')->value('id');
        $input = ['order_type' => 'Para llevar', 'customer_name' => 'Cliente de auditoría', 'phone' => '988123456',
            'email' => 'auditoria@example.test', 'consent' => true, 'payment_preference' => 'Pago en efectivo',
            'checkout_key' => (string) Str::uuid(), 'items' => [['product_id' => $variantId, 'quantity' => 2, 'price' => 0.01]]];
        $this->from('/carta')->post('/pedido', $input)->assertRedirect('/carta')->assertSessionHasNoErrors();
        $this->from('/carta')->post('/pedido', $input)->assertRedirect('/carta')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('pedidos')->count());
        $this->assertSame(1, DB::table('detalles_pedido')->count());
        $this->assertSame(1, DB::table('notificaciones')
            ->where('pedido_id', DB::table('pedidos')->value('id'))
            ->where('canal', 'correo')
            ->where('tipo', 'compra_cliente')
            ->count());
        $notificacion = DB::table('notificaciones')
            ->where('pedido_id', DB::table('pedidos')->value('id'))
            ->where('tipo', 'compra_cliente')
            ->first();
        $this->assertSame('auditoria@example.test', $notificacion->destinatario);
        $this->assertSame('pendiente', $notificacion->estado);
        $contenido = Cache::get('desego:notificacion:cuerpo:'.$notificacion->id);
        $this->assertSame(
            'Recibimos tu pedido '.PedidoService::formatearNumero((int) DB::table('pedidos')->value('id')).' · DESEGO',
            $contenido['asunto'],
        );
        $this->assertStringContainsString('El pedido está pendiente de confirmación', $contenido['mensaje']);
        config(['mail.default' => 'array']);
        $procesamiento = app(NotificacionColaService::class)->procesarPendientes(10);
        $this->assertSame(1, $procesamiento['enviadas']);
        $this->assertSame('enviada', DB::table('notificaciones')->where('id', $notificacion->id)->value('estado'));
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $correoEnviado = $transport->messages()->first()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $correoEnviado);
        $this->assertSame('auditoria@example.test', $correoEnviado->getTo()[0]->getAddress());
        $this->assertSame($contenido['asunto'], $correoEnviado->getSubject());
        $this->assertStringContainsString('El pedido está pendiente de confirmación', $correoEnviado->getTextBody());
        $expected = DB::table('precios_variante')->where('variante_id', $variantId)->where('canal', 'web')->value('precio');
        $this->assertSame((string) $expected, DB::table('detalles_pedido')->value('precio_unitario'));
        $this->get('/carta')->assertOk()->assertInertia(fn (Assert $page) => $page->where('lastOrder.status', 'pendiente_confirmacion'));
    }

    public function test_la_cotizacion_web_no_crea_pedidos(): void
    {
        $this->sembrarCatalogo();
        $this->from('/carta')->post('/carrito/cotizar', ['order_type' => 'Para llevar', 'items' => [
            ['product_id' => DB::table('variantes_producto')->value('id'), 'quantity' => 1],
        ]])->assertRedirect('/carta')->assertSessionHasNoErrors()->assertSessionHas('result.type', 'quote');
        $this->assertSame(0, DB::table('pedidos')->count());
    }

    public function test_un_empleado_sin_perfil_de_cliente_puede_seguir_su_compra_web(): void
    {
        $this->sembrarCatalogo();
        $this->post('/admin', ['email' => 'admin@desego.test', 'password' => 'ClaveSegura#2026'])->assertRedirect('/admin');
        $this->from('/carta')->post('/pedido', [
            'order_type' => 'Para llevar',
            'customer_name' => 'Compra del equipo',
            'phone' => '988123456',
            'consent' => true,
            'items' => [['product_id' => DB::table('variantes_producto')->value('id'), 'quantity' => 1]],
        ])->assertRedirect('/carta')->assertSessionHasNoErrors();

        $this->get('/carta')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('lastOrder.id', (int) DB::table('pedidos')->value('id')));
    }

    public function test_la_cuenta_presenta_estados_y_acciones_para_pedidos_y_reservas_reales(): void
    {
        $this->sembrarCatalogo();
        $usuarioId = $this->crearUsuario(Rol::Cliente, 'estados@desego.test');
        $this->post('/ingresar', ['email' => 'estados@desego.test', 'password' => 'ClaveSegura#2026'])->assertRedirect('/cuenta');
        $this->from('/carta')->post('/pedido', [
            'order_type' => 'Para llevar',
            'items' => [['product_id' => DB::table('variantes_producto')->value('id'), 'quantity' => 1]],
        ])->assertRedirect('/carta')->assertSessionHasNoErrors();
        $reserva = app(ReservaService::class)->crearRetencion([
            'customer_name' => 'Cliente con reserva',
            'phone' => '987123456',
            'people' => 2,
            'date' => now('America/Lima')->addDay()->toDateString(),
            'time' => '12:00',
        ], app(IdentidadService::class)->cargarActor($usuarioId));
        DB::table('reservas')->where('id', $reserva['id'])->update(['estado' => 'confirmada']);

        $this->get('/cuenta')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('account.orders.0.status', 'Pendiente')
            ->where('account.orders.0.order_type', 'Para llevar')
            ->where('account.reservations.0.status', 'Confirmada')
            ->where('account.reservations.0.can_cancel', true)
            ->where('account.reservations.0.can_reschedule', true));
        $this->from('/cuenta')->post('/cuenta/pedidos/'.DB::table('pedidos')->value('id').'/cancelar')
            ->assertRedirect('/cuenta')->assertSessionHasNoErrors();
        $this->get('/cuenta')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('account.orders.0.status', 'Cancelado'));
    }

    public function test_el_auditor_acepta_el_esquema_actual_y_detecta_checks_debilitados(): void
    {
        $audit = app(DatabaseIntegrityAudit::class);
        $this->assertTrue($audit->inspect(DB::connection()->getPdo())['healthy']);
        DB::statement('ALTER TABLE productos DROP CONSTRAINT ck_productos_1');
        DB::statement('ALTER TABLE productos ADD CONSTRAINT ck_productos_1 CHECK (activo IN (0, 1, 2))');
        $report = $audit->inspect(DB::connection()->getPdo());
        $this->assertFalse($report['healthy']);
        $this->assertContains('Definicion CHECK inesperada: productos.ck_productos_1', $report['issues']);
    }

    public function test_no_se_puede_cotizar_una_variante_deshabilitada(): void
    {
        $this->sembrarCatalogo();
        $variantId = DB::table('variantes_producto')->value('id');
        DB::table('disponibilidades_variante')->where('variante_id', $variantId)->where('canal', 'web')->update(['disponible' => 0]);
        $this->postJson('/api/v1/pedidos/cotizacion', ['canal' => 'web', 'modalidad' => 'recojo',
            'items' => [['variante_id' => $variantId, 'cantidad' => 1]],
        ])->assertUnprocessable();
    }

    public function test_el_acceso_a_mi_cuenta_respeta_el_perfil_de_la_sesion(): void
    {
        $this->get('/cuenta')->assertRedirect('/ingresar');

        $this->post('/admin', [
            'email' => 'admin@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Restaurant/Store')->where('auth.user.cliente_id', null)->has('auth.user.empleado_id'));
        $this->get('/cuenta')->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $this->post('/cuenta/perfil', ['name' => 'Sin perfil de cliente'])->assertForbidden();
        $this->post('/salir');

        $this->crearUsuario(Rol::Cliente, 'acceso@desego.test');
        $this->post('/ingresar', [
            'email' => 'acceso@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/cuenta');
        $this->get('/cuenta')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Restaurant/Account')->where('account.customer.email', 'acceso@desego.test'));
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Restaurant/Store')->has('auth.user.cliente_id')->where('auth.user.empleado_id', null));
        $this->get('/admin')->assertForbidden();
    }

    public function test_el_cliente_puede_registrarse_ver_su_cuenta_y_guardar_direcciones(): void
    {
        $this->post('/registro', ['name' => 'Cliente nuevo', 'email' => 'nuevo@example.test', 'phone' => '988123456',
            'password' => 'ClaveSegura#2026', 'password_confirmation' => 'ClaveSegura#2026',
        ])->assertRedirect('/cuenta')->assertSessionHasNoErrors();
        $this->get('/cuenta')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Restaurant/Account')->where('account.customer.email', 'nuevo@example.test'));
        $this->from('/cuenta')->post('/cuenta/perfil', ['name' => 'Nombre actualizado', 'phone' => '999123456'])
            ->assertRedirect('/cuenta')->assertSessionHasNoErrors();
        $this->from('/cuenta')->post('/cuenta/direcciones', ['label' => 'Casa', 'district' => 'Ate', 'address_line' => 'Calle de pruebas 123'])
            ->assertRedirect('/cuenta')->assertSessionHasNoErrors();
        $this->assertSame('Nombre actualizado', DB::table('clientes')->value('nombre'));
        $this->assertSame(1, DB::table('direcciones_cliente')->count());
        $id = DB::table('direcciones_cliente')->value('id');
        $this->from('/cuenta')->post('/cuenta/direcciones/'.$id.'/predeterminada')->assertRedirect('/cuenta')->assertSessionHasNoErrors();
        $this->from('/cuenta')->post('/cuenta/metodos-pago', ['type' => 'cash', 'is_default' => true])->assertRedirect('/cuenta')->assertSessionHasNoErrors();
        $this->get('/cuenta')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('account.addresses.0.is_default', true)->where('account.payment_methods.0.code', 'Pago en efectivo'));
    }

    public function test_la_reserva_web_retiene_mesas_y_no_confirma_sin_el_anticipo(): void
    {
        $fecha = now('America/Lima')->addDay()->toDateString();
        $this->getJson('/api/reservas/disponibilidad?date='.$fecha.'&time=12:00&people=2')
            ->assertOk()->assertJsonCount(12, 'tables');
        $retencion = $this->postJson('/api/reservas/crear-bloqueo', ['customer_name' => 'Cliente reserva',
            'phone' => '988123456', 'email' => 'reserva@example.test', 'people' => 2, 'date' => $fecha, 'time' => '12:00',
        ])->assertOk()->assertJsonPath('advance_amount', 10)->json();
        $this->assertSame(64, strlen($retencion['hold_token']));
        $this->assertSame(1, DB::table('reservas')->count());
        $this->assertSame(1, DB::table('bloqueos_mesa')->count());
        $this->postJson('/api/reservas/pagos/sin-anticipo', ['hold_token' => $retencion['hold_token']])->assertConflict();
        $this->assertSame('retenida', DB::table('reservas')->value('estado'));
    }

    public function test_el_pago_web_verificado_confirma_el_pedido_sin_duplicar_el_cobro(): void
    {
        $this->sembrarCatalogo();
        $gateway = Mockery::mock(NiubizGateway::class);
        $gateway->shouldReceive('disponible')->andReturn(true);
        $gateway->shouldReceive('merchantId')->andReturn('comercio-pruebas');
        $gateway->shouldReceive('crearSesionCheckout')->once()->andReturnUsing(function (
            string $monto,
            string $ip,
            array $antifraude,
            array $datosMapa,
        ): array {
            $this->assertSame('pago@example.test', $antifraude['MDD4']);
            $this->assertSame('Invitado', $antifraude['MDD75']);
            $this->assertArrayHasKey('MDD32', $antifraude);
            $this->assertArrayHasKey('MDD77', $antifraude);
            $this->assertSame([
                'cardholderCity' => 'Ate',
                'cardholderCountry' => 'PE',
                'cardholderAddress' => 'Calle de prueba 123',
                'cardholderState' => 'Lima',
                'cardholderPhoneNumber' => '988123456',
            ], $datosMapa);
            $this->assertArrayNotHasKey('cardholderPostalCode', $datosMapa);

            return [
                'session_key' => 'sesion-pruebas',
                'merchant_id' => 'comercio-pruebas',
                'script_url' => 'https://example.test/checkout.js',
                'sandbox' => true,
            ];
        });
        $gateway->shouldReceive('autorizarTransaccion')->once()->andReturnUsing(static fn (string $referencia, string $monto): array => [
            'resultado' => 'aprobado', 'codigo_accion' => '000', 'transaccion_id' => 'transaccion-pruebas',
            'monto_autorizado' => $monto, 'moneda' => 'PEN', 'referencia' => $referencia, 'merchant_id' => 'comercio-pruebas',
            'respuesta_hash' => hash('sha256', 'respuesta-pruebas'), 'mensaje' => 'Pago aprobado',
        ]);
        $this->app->instance(NiubizGateway::class, $gateway);
        $respuesta = $this->from('/carta')->post('/pedido', ['order_type' => 'Para llevar', 'customer_name' => 'Cliente pago',
            'phone' => '988123456', 'email' => 'pago@example.test', 'consent' => true, 'payment_preference' => 'Niubiz',
            'checkout_key' => (string) Str::uuid(), 'items' => [['product_id' => DB::table('variantes_producto')->value('id'), 'quantity' => 1]],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $pedidoId = (int) DB::table('pedidos')->value('id');
        $idIntentoExistente = (int) DB::table('intentos_pasarela')->value('id');
        $this->app['session.store']->forget('pagos_pedido.'.$pedidoId);
        $urlReanudada = $this->postJson('/cuenta/pedidos/'.$pedidoId.'/pagar')
            ->assertOk()
            ->json('checkout_url');
        $this->assertStringContainsString('/pagos/niubiz/'.$idIntentoExistente, $urlReanudada);
        $this->assertSame(1, DB::table('pagos')->count());
        $this->assertSame(1, DB::table('intentos_pasarela')->count());

        $checkoutUrl = $respuesta->headers->get('Location');
        $customerId = (int) DB::table('pedidos')->value('cliente_id');
        $addressId = (int) DB::table('direcciones_cliente')->insertGetId([
            'cliente_id' => $customerId,
            'etiqueta' => 'Casa',
            'distrito' => 'Ate',
            'direccion' => 'Calle de prueba 123',
            'referencia' => null,
            'activa' => 1,
        ]);
        DB::table('clientes')->where('id', $customerId)->update([
            'preferencias_declaradas' => json_encode(['direccion_predeterminada' => $addressId], JSON_THROW_ON_ERROR),
        ]);
        $this->get($checkoutUrl)
            ->assertOk()
            ->assertSee('Datos de facturación')
            ->assertSee('value="pago@example.test"', false)
            ->assertSee('value="988123456"', false)
            ->assertSee('value="Calle de prueba 123"', false)
            ->assertSee('value="Ate"', false)
            ->assertDontSee('postal_code', false)
            ->assertDontSee('Código postal');
        $formAction = URL::temporarySignedRoute(
            'customer.payment.checkout',
            now()->addMinutes(15),
            ['attempt' => $idIntentoExistente],
        );
        $this->post($formAction, [
            'email' => 'pago@example.test',
            'phone' => '(988) 123-456',
            'address' => 'Calle de prueba 123',
            'city' => 'Ate',
            'state' => 'Lima',
        ])->assertRedirect();
        $this->get($formAction)->assertOk()->assertSee('sesion-pruebas');
        $this->assertFalse($this->app['session.store']->has(NiubizBillingData::sessionKey($idIntentoExistente)));
        $id = DB::table('intentos_pasarela')->value('id');
        $callback = URL::temporarySignedRoute('customer.payment.return', now()->addMinutes(15), ['attempt' => $id]);
        $this->post($callback, ['transactionToken' => 'token-pruebas'])->assertOk()->assertSee('Pago confirmado');
        $this->post($callback, ['transactionToken' => 'token-pruebas'])->assertOk();
        $this->assertSame(1, DB::table('pagos')->count());
        $this->assertSame('aprobado', DB::table('pagos')->value('estado'));
        $this->assertSame('confirmado', DB::table('pedidos')->value('estado'));
        $this->assertSame(1, DB::table('preparaciones')->count());
    }

    public function test_gateway_envia_metadatos_requeridos_en_la_solicitud_de_sesion_niubiz(): void
    {
        config([
            'services.niubiz.env' => 'sandbox',
            'services.niubiz.user' => 'usuario-pruebas',
            'services.niubiz.password' => 'clave-pruebas',
            'services.niubiz.merchant_id' => '123456789',
        ]);
        Http::fake([
            'https://apisandbox.vnforappstest.com/api.security/v1/security' => Http::response('token-pruebas', 200),
            'https://apisandbox.vnforappstest.com/api.ecommerce/v2/ecommerce/token/session/*' => Http::response([
                'sessionKey' => 'sesion-niubiz-pruebas',
            ], 201),
        ]);

        $sesion = app(NiubizGateway::class)->crearSesionCheckout('32.00', '192.0.2.10', [
            'MDD4' => 'cliente@example.test',
            'MDD32' => '42',
            'MDD75' => 'Registrado',
            'MDD77' => '30',
        ], [
            'cardholderCity' => 'Lima',
            'cardholderCountry' => 'PE',
            'cardholderAddress' => 'Av. de prueba 100',
            'cardholderState' => 'Lima',
            'cardholderPhoneNumber' => '988123456',
        ]);

        $this->assertSame('sesion-niubiz-pruebas', $sesion['session_key']);
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://apisandbox.vnforappstest.com/api.ecommerce/v2/ecommerce/token/session/123456789'
                && $request['antifraud']['merchantDefineData']['MDD4'] === 'cliente@example.test'
                && $request['antifraud']['merchantDefineData']['MDD32'] === '42'
                && ! array_key_exists('cardholderPostalCode', $request['dataMap'])
                && $request['dataMap']['cardholderPhoneNumber'] === '988123456';
        });
        Http::assertSentCount(2);
    }

    public function test_cambiar_la_clave_invalida_las_sesiones_web_anteriores(): void
    {
        $this->post('/admin', ['email' => 'admin@desego.test', 'password' => 'ClaveSegura#2026'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Restaurant/Admin'));
        DB::table('usuarios')->where('id', $this->administradorId)->update(['clave_hash' => Hash::make('ClaveNueva#2026')]);
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Restaurant/Auth'));
    }
}
