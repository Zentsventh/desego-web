<?php

namespace Tests\Feature;

use App\Services\Cocina\CocinaService;
use App\Services\Compartido\Idempotencia;
use App\Services\Compartido\IdentidadService;
use App\Services\Pagos\ComprobanteService;
use App\Services\Pagos\ConciliacionService;
use App\Services\Pagos\NiubizGateway;
use App\Services\Pagos\PagoService;
use App\Services\Reservas\ReservaService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\Rol;
use App\Support\Desego\Domain\TipoComprobante;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class ReservasSalonPagosTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_confirmar_ingreso_qr_abre_la_mesa_y_avisa_al_personal(): void
    {
        $mesa = DB::table('mesas')->orderBy('id')->first();
        $ruta = '/api/mobile/dining/tables/'.$mesa->qr_codigo;

        $this->getJson($ruta)->assertOk()->assertJsonPath('can_join', true)->assertJsonPath('occupied', false);
        $this->postJson($ruta.'/join', ['name' => 'Eduardo'])->assertUnprocessable();
        $this->assertDatabaseCount('sesiones_consumo', 0);

        $ingreso = $this->postJson($ruta.'/join', ['name' => 'Eduardo', 'confirm' => true])
            ->assertOk()->assertJsonPath('visit.status', 'open')
            ->assertJsonPath('members.0.name', 'Eduardo')
            ->assertJsonStructure(['member_token']);
        $sesionId = (int) $ingreso->json('visit.id');
        $this->assertDatabaseHas('mesas', ['id' => $mesa->id, 'estado' => 'ocupada']);
        $this->assertDatabaseHas('ocupaciones_mesa', ['sesion_id' => $sesionId, 'mesa_id' => $mesa->id, 'validada_por' => null]);
        $this->assertDatabaseHas('cuentas', ['sesion_id' => $sesionId, 'estado' => 'abierta']);
        $this->getJson($ruta)->assertOk()->assertJsonPath('occupied', true)
            ->assertJsonPath('table.status', 'ocupada');

        $this->postJson($ruta.'/join', ['name' => 'Ana', 'confirm' => true])->assertOk()
            ->assertJsonPath('visit.id', $sesionId)->assertJsonPath('members.1.name', 'Ana');
        $this->assertDatabaseCount('sesiones_consumo', 1);
        $this->assertDatabaseCount('solicitudes_atencion', 1);

        $this->post('/admin', ['email' => 'admin@desego.test', 'password' => 'ClaveSegura#2026'])->assertRedirect('/admin');
        $this->getJson('/api/mobile/dining/floor')->assertOk()
            ->assertJsonPath('tables.0.operational_status', 'open')
            ->assertJsonPath('tables.0.visit.requests.0.kind', 'arrival')
            ->assertJsonPath('tables.0.visit.requests.0.status', 'pending');
    }

    public function test_el_qr_no_abre_mesas_en_limpieza_o_con_una_reserva_proxima(): void
    {
        $mesa = DB::table('mesas')->orderBy('id')->first();
        $ruta = '/api/mobile/dining/tables/'.$mesa->qr_codigo;
        $datos = ['name' => 'Eduardo', 'confirm' => true];
        DB::table('mesas')->where('id', $mesa->id)->update(['estado' => 'por_limpiar']);
        $this->getJson($ruta)->assertOk()->assertJsonPath('can_join', false);
        $this->postJson($ruta.'/join', $datos)->assertConflict();
        $this->assertDatabaseCount('sesiones_consumo', 0);

        DB::table('mesas')->where('id', $mesa->id)->update(['estado' => 'libre']);
        $this->travelTo(now('America/Lima')->setTime(11, 30));
        $retencion = app(ReservaService::class)->crearRetencion([
            'customer_name' => 'Cliente reserva',
            'phone' => '987123456',
            'people' => 2,
            'date' => now('America/Lima')->toDateString(),
            'time' => '12:00',
        ]);
        $mesaReservada = DB::table('bloqueos_mesa')->where('reserva_id', $retencion['id'])->value('mesa_id');
        $qrReservado = DB::table('mesas')->where('id', $mesaReservada)->value('qr_codigo');
        $this->getJson('/api/mobile/dining/tables/'.$qrReservado)
            ->assertOk()->assertJsonPath('can_join', false)->assertJsonPath('occupied', false);
        $this->postJson('/api/mobile/dining/tables/'.$qrReservado.'/join', $datos)->assertConflict();
        $this->assertDatabaseCount('sesiones_consumo', 0);
    }

    public function test_cliente_necesita_el_qr_de_la_sesion_para_unirse(): void
    {
        $mesa = DB::table('mesas')->orderBy('id')->first();
        $mozoId = $this->crearUsuario(Rol::Mozo, 'mozo.qr@desego.test');
        $actor = app(IdentidadService::class)->cargarActor($mozoId);
        $sesionId = app(SalonService::class)->abrirSesionMesa((int) $mesa->id, $actor)['sesion_id'];

        $this->crearUsuario(Rol::Cliente, 'cliente.qr@desego.test');
        $token = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'cliente.qr@desego.test', 'password' => 'ClaveSegura#2026',
        ])->json('token');

        $this->withToken($token)->postJson('/api/v1/sesiones/'.$sesionId.'/participantes')->assertForbidden();
        $this->assertSame(0, DB::table('participantes_sesion')->count());
        $this->withToken($token)->postJson('/api/v1/sesiones/'.($sesionId + 1).'/participantes', [
            'qr_codigo' => $mesa->qr_codigo,
        ])->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/sesiones/'.$sesionId.'/participantes', [
            'qr_codigo' => $mesa->qr_codigo,
        ])->assertCreated()->assertJsonPath('sesion_id', (string) $sesionId);
    }

    public function test_operacion_idempotente_revierte_sus_cambios_si_falla(): void
    {
        try {
            app(Idempotencia::class)->ejecutar('prueba', 'operacion-fallida', [], function (): array {
                DB::table('mesas')->where('id', DB::table('mesas')->value('id'))->update(['sector' => 'Cambio temporal']);
                throw new \RuntimeException('Fallo de prueba');
            });
            $this->fail('La operación debía fallar.');
        } catch (\RuntimeException $excepcion) {
            $this->assertSame('Fallo de prueba', $excepcion->getMessage());
        }

        $this->assertFalse(DB::table('mesas')->where('sector', 'Cambio temporal')->exists());
        $this->assertFalse(DB::table('solicitudes_idempotentes')->where('clave', 'operacion-fallida')->exists());
        $resultado = app(Idempotencia::class)->ejecutar('prueba', 'operacion-fallida', [], fn (): array => ['ok' => true]);
        $this->assertTrue($resultado['ok']);
    }

    public function test_personal_sin_permiso_no_puede_confirmar_reservas(): void
    {
        $cocinaId = $this->crearUsuario(Rol::CocinaBarra, 'cocina.reserva@desego.test');
        $actor = app(IdentidadService::class)->cargarActor($cocinaId);
        $reserva = app(ReservaService::class)->crearRetencion([
            'fecha' => now('America/Lima')->addDay()->toDateString(), 'hora' => '14:00',
            'personas' => 2, 'contacto_nombre' => 'Cliente Reserva', 'contacto_telefono' => '987123456',
        ]);
        $this->expectException(HttpException::class);
        app(ReservaService::class)->confirmarReserva((int) $reserva['id'], $actor);
    }

    public function test_anticipo_cubre_todas_las_mesas_y_no_permite_un_segundo_intento(): void
    {
        $mesas = DB::table('mesas')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $reserva = app(ReservaService::class)->crearRetencion([
            'fecha' => now('America/Lima')->addDay()->toDateString(), 'hora' => '14:00',
            'personas' => 2, 'contacto_nombre' => 'Cliente Reserva', 'contacto_telefono' => '987123456',
            'mesa_ids' => $mesas,
        ]);

        $pagos = app(PagoService::class);
        $pago = $pagos->iniciarPagoReserva((int) $reserva['id'], 'anticipo-uno');
        $this->assertSame('20.00', $pago['monto']);
        $this->assertSame($pago['pago_id'], $pagos->iniciarPagoReserva((int) $reserva['id'], 'anticipo-uno')['pago_id']);
        $this->expectException(HttpException::class);
        $pagos->iniciarPagoReserva((int) $reserva['id'], 'anticipo-dos');
    }

    public function test_reserva_invitada_no_se_asocia_a_cliente_por_correo_o_telefono(): void
    {
        $usuarioId = $this->crearUsuario(Rol::Cliente, 'titular@desego.test');
        DB::table('clientes')->where('usuario_id', $usuarioId)->update(['telefono' => '987123456']);

        $reserva = app(ReservaService::class)->crearRetencion([
            'fecha' => now('America/Lima')->addDay()->toDateString(), 'hora' => '14:00',
            'personas' => 2, 'contacto_nombre' => 'Invitado', 'contacto_telefono' => '987123456',
            'correo' => 'titular@desego.test',
        ]);

        $this->assertNull(DB::table('reservas')->where('id', $reserva['id'])->value('cliente_id'));
    }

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

        $clavePago = (string) Str::uuid();
        $inicioPago = $this->withToken($tokenCliente)
            ->withHeader('Idempotency-Key', $clavePago)
            ->postJson('/api/v1/pedidos/'.$pedidoId.'/pagos', [
                'medio' => 'tarjeta_niubiz',
            ])
            ->assertCreated();

        $pagoId = (int) $inicioPago->json('pago_id');
        $referencia = (string) $inicioPago->json('referencia');
        $monto = (string) $inicioPago->json('monto');

        $this->withToken($tokenCliente)->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/pedidos/'.$pedidoId.'/pagos', ['medio' => 'tarjeta_niubiz'])->assertConflict();
        $this->withToken($tokenCliente)->withHeader('Idempotency-Key', $clavePago)
            ->postJson('/api/v1/pedidos/'.$pedidoId.'/pagos', ['medio' => 'tarjeta_niubiz'])
            ->assertCreated()->assertJsonPath('pago_id', (string) $pagoId);
        $this->assertSame(1, DB::table('pagos')->where('cuenta_id', $cuentaId)->count());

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
