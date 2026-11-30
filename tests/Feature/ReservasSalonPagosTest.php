<?php

namespace Tests\Feature;

use App\Services\Cocina\CocinaService;
use App\Services\Compartido\IdentidadService;
use App\Services\Pagos\ComprobanteService;
use App\Services\Pagos\ConciliacionService;
use App\Services\Pagos\NiubizGateway;
use App\Services\Pagos\PagoService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\Rol;
use App\Support\Desego\Domain\TipoComprobante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class ReservasSalonPagosTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_reserva_expirada_libera_bloqueo_y_no_permite_confirmacion_tardia(): void
    {
        $this->crearUsuario(Rol::Cliente, 'reserva.exp@desego.test', 'Cliente Reserva', 'ClaveSegura#2026');
        $token = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'reserva.exp@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->json('token');

        $fecha = now('America/Lima')->addDay()->toDateString();
        $creada = $this->withToken($token)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/reservas', [
                'fecha' => $fecha,
                'hora' => '14:00',
                'personas' => 4,
                'contacto_nombre' => 'Cliente Reserva',
                'contacto_telefono' => '987111222',
            ])
            ->assertCreated();

        $reservaId = (int) $creada->json('id');
        DB::table('reservas')->where('id', $reservaId)->update([
            'retencion_expira_en' => now('UTC')->subMinutes(5)->format('Y-m-d H:i:s.u'),
        ]);

        $this->artisan('reservations:process-expirations')->assertExitCode(0);

        $this->assertSame('expirada', DB::table('reservas')->where('id', $reservaId)->value('estado'));
        $this->assertSame('expirado', DB::table('bloqueos_mesa')->where('reserva_id', $reservaId)->value('estado'));

        $this->withToken($token)
            ->postJson('/api/v1/reservas/'.$reservaId.'/confirmacion')
            ->assertStatus(409)
            ->assertJsonPath('code', 'conflicto_estado');
    }

    public function test_escaneo_qr_no_ocupa_mesa_y_ciclo_de_salon_exige_limpieza_obligatoria(): void
    {
        $this->sembrarCatalogo();
        $varianteId = (int) DB::table('variantes_producto')->value('id');
        $mesa = DB::table('mesas')->orderBy('id')->first();

        $this->getJson('/api/v1/mesas?qr='.$mesa->qr_codigo)
            ->assertOk()
            ->assertJsonPath('ocupada', false)
            ->assertJsonPath('sesion_abierta', false);

        $this->get('/mesa/'.$mesa->qr_codigo)->assertOk();
        $this->assertSame('libre', DB::table('mesas')->where('id', $mesa->id)->value('estado'));
        $this->assertSame(0, DB::table('sesiones_consumo')->count());
        $this->assertSame(0, DB::table('ocupaciones_mesa')->count());

        $mozoId = $this->crearUsuario(Rol::Mozo, 'mozo.salon@desego.test', 'Mozo Salón', 'ClaveSegura#2026');
        $cajaId = $this->crearUsuario(Rol::Caja, 'caja.salon@desego.test', 'Cajero Salón', 'ClaveSegura#2026');
        $limpiezaId = $this->crearUsuario(Rol::Limpieza, 'limpieza.salon@desego.test', 'Personal Limpieza', 'ClaveSegura#2026');

        $tokenMozo = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'mozo.salon@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->json('token');

        $apertura = $this->withToken($tokenMozo)
            ->postJson('/api/v1/mesas/'.$mesa->id.'/sesiones')
            ->assertCreated();

        $sesionId = (int) $apertura->json('sesion_id');
        $ocupacionId = (int) $apertura->json('ocupacion_id');
        $cuentaId = (int) $apertura->json('cuenta_id');
        $this->assertSame('ocupada', DB::table('mesas')->where('id', $mesa->id)->value('estado'));

        $participante = $this->postJson('/api/v1/sesiones/'.$sesionId.'/participantes', [
            'qr_codigo' => $mesa->qr_codigo,
        ])->assertCreated();

        $tokenMesa = (string) $participante->json('token');

        $comanda = $this->withHeader('X-Dining-Token', $tokenMesa)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/sesiones/'.$sesionId.'/solicitudes', [
                'items' => [['variante_id' => $varianteId, 'cantidad' => 2]],
            ])
            ->assertCreated();

        $pedidoId = (int) $comanda->json('pedido_id');
        $this->assertGreaterThan(0, $pedidoId);

        $this->withHeader('X-Dining-Token', $tokenMesa)
            ->postJson('/api/v1/sesiones/'.$sesionId.'/solicitudes', [
                'tipo' => 'solicitar_cuenta',
            ])
            ->assertCreated()
            ->assertJsonPath('tipo', 'solicitar_cuenta');

        $identidad = app(IdentidadService::class);
        $actorAdmin = $identidad->cargarActor($this->administradorId);
        $actorMozo = $identidad->cargarActor($mozoId);
        $actorCaja = $identidad->cargarActor($cajaId);
        $actorLimpieza = $identidad->cargarActor($limpiezaId);

        $cocina = app(CocinaService::class);
        foreach (DB::table('preparaciones')->pluck('id') as $prepId) {
            $cocina->actualizarEstadoPreparacion((int) $prepId, EstadoPreparacion::Aceptada, $actorAdmin);
            $cocina->actualizarEstadoPreparacion((int) $prepId, EstadoPreparacion::EnPreparacion, $actorAdmin);
            $cocina->actualizarEstadoPreparacion((int) $prepId, EstadoPreparacion::Lista, $actorAdmin);
            $cocina->actualizarEstadoPreparacion((int) $prepId, EstadoPreparacion::Servida, $actorMozo);
        }

        $salon = app(SalonService::class);
        foreach (DB::table('solicitudes_atencion')->where('sesion_id', $sesionId)->pluck('id') as $solId) {
            $salon->atenderSolicitud((int) $solId, $actorMozo);
        }

        $pagos = app(PagoService::class);
        $saldo = $pagos->saldoExigible($cuentaId);
        $pagos->registrarCobroPresencial($cuentaId, MedioPago::Efectivo, $saldo, 'cobro-salon-1', $actorCaja);

        $salon->cerrarSesion($sesionId, $actorMozo);
        $this->assertSame('por_limpiar', DB::table('mesas')->where('id', $mesa->id)->value('estado'));

        $this->withToken($tokenMozo)
            ->postJson('/api/v1/mesas/'.$mesa->id.'/sesiones')
            ->assertStatus(409);

        $salon->registrarLimpieza((int) $mesa->id, $actorLimpieza);
        $this->assertSame('libre', DB::table('mesas')->where('id', $mesa->id)->value('estado'));
        $this->assertSame(1, DB::table('limpiezas_mesa')->where('ocupacion_id', $ocupacionId)->count());
    }

    public function test_webhook_niubiz_deduplica_eventos_concilia_y_emite_comprobante_unico(): void
    {
        $this->sembrarCatalogo();
        config(['desego.integration_environment.DESEGO_WEBHOOK_SECRET' => 'secreto-webhook-niubiz-2026']);

        $this->crearUsuario(Rol::Cliente, 'pago.wh@desego.test', 'Cliente Webhook', 'ClaveSegura#2026');
        $tokenCliente = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'pago.wh@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->json('token');

        $varianteId = (int) DB::table('variantes_producto')->value('id');
        $pedido = $this->withToken($tokenCliente)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/pedidos', [
                'canal' => 'app',
                'modalidad' => 'recojo',
                'items' => [['variante_id' => $varianteId, 'cantidad' => 1]],
            ])
            ->assertCreated();

        $pedidoId = (int) $pedido->json('id');
        $cuentaId = (int) $pedido->json('cuenta_id');
        $montoPedido = (string) $pedido->json('total');

        $gateway = Mockery::mock(NiubizGateway::class);
        $gateway->shouldReceive('disponible')->andReturn(true);
        $gateway->shouldReceive('merchantId')->andReturn('comercio-pruebas');
        $gateway->shouldReceive('sanitizarDatos')->andReturnUsing(static fn (array $d): array => $d);
        $gateway->shouldReceive('crearSesionCheckout')->andReturn([
            'session_key' => 'sesion-wh', 'merchant_id' => 'comercio-pruebas', 'script_url' => 'https://example.test/checkout.js', 'sandbox' => true,
        ]);
        $gateway->shouldReceive('consultarTransaccion')->andReturnUsing(static fn (string $referencia): array => [
            'resultado' => 'aprobado',
            'codigo_accion' => '000',
            'transaccion_id' => 'tx-wh-001',
            'monto_autorizado' => $montoPedido,
            'referencia' => $referencia,
            'merchant_id' => 'comercio-pruebas',
            'moneda' => 'PEN',
            'respuesta_hash' => hash('sha256', 'consulta-wh-001'),
        ]);
        $this->app->instance(NiubizGateway::class, $gateway);

        $inicioPago = $this->withToken($tokenCliente)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/pedidos/'.$pedidoId.'/pagos', [
                'medio' => 'tarjeta_niubiz',
            ])
            ->assertCreated();

        $pagoId = (int) $inicioPago->json('pago_id');
        $referencia = (string) $inicioPago->json('referencia');
        $monto = (string) $inicioPago->json('monto');

        $cuerpo = json_encode([
            'event_id' => 'evt-niubiz-0001',
            'purchaseNumber' => $referencia,
            'transactionId' => 'tx-wh-001',
            'amount' => $monto,
            'currency' => 'PEN',
            'status' => 'Authorized',
            'actionCode' => '000',
        ], JSON_THROW_ON_ERROR);
        $firma = hash_hmac('sha256', $cuerpo, 'secreto-webhook-niubiz-2026');

        $this->call('POST', '/api/v1/webhooks/niubiz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_NIUBIZ_SIGNATURE' => $firma,
        ], $cuerpo)->assertOk();

        $this->call('POST', '/api/v1/webhooks/niubiz', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_NIUBIZ_SIGNATURE' => $firma,
        ], $cuerpo)->assertOk();

        $this->assertSame(1, DB::table('pagos')->where('cuenta_id', $cuentaId)->where('estado', 'aprobado')->count());
        $this->assertSame(1, DB::table('eventos_integracion')->where('evento_externo', 'evt-niubiz-0001')->count());

        $this->withToken($tokenCliente)
            ->getJson('/api/v1/pagos/'.$pagoId)
            ->assertOk()
            ->assertJsonPath('estado', 'aprobado');

        $actorAdmin = app(IdentidadService::class)->cargarActor($this->administradorId);

        $conciliacion = app(ConciliacionService::class);
        $abierta = $conciliacion->abrir(now('UTC')->subHour(), now('UTC')->addHour(), $actorAdmin);
        $evaluada = $conciliacion->evaluar((int) $abierta['id'], $actorAdmin);
        $this->assertSame($montoPedido, $evaluada['importe_conciliado']);
        $cerrada = $conciliacion->cerrar((int) $abierta['id'], $actorAdmin);
        $this->assertSame('cerrada', $cerrada['estado']);

        $comprobantes = app(ComprobanteService::class);
        $boleta = $comprobantes->emitir($cuentaId, TipoComprobante::Boleta, $actorAdmin);
        $this->assertSame('emitido', $boleta['estado']);
        $this->assertSame(1, DB::table('comprobantes')->where('cuenta_id', $cuentaId)->count());
    }
}
