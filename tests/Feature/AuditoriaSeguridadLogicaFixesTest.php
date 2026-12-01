<?php

namespace Tests\Feature;

use App\Services\Admin\Secciones\ClientesSeccion;
use App\Services\Admin\Secciones\DeliverySeccion;
use App\Services\Admin\Secciones\PromocionesSeccion;
use App\Services\Compartido\IdentidadService;
use App\Services\Despacho\DespachoService;
use App\Services\Identidad\UsuariosAdminService;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Personal\PersonalService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class AuditoriaSeguridadLogicaFixesTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_api_v1_pedidos_impide_suplantacion_de_cliente_y_comanda_salon_sin_autorizacion(): void
    {
        $this->sembrarCatalogo();
        $varianteId = (int) DB::table('variantes_producto')->value('id');
        $clienteVictimaUsuarioId = $this->crearUsuario(Rol::Cliente, 'victima@desego.test', 'Cliente Victima');
        $clienteVictimaId = (int) DB::table('clientes')->where('usuario_id', $clienteVictimaUsuarioId)->value('id');

        // Un llamador anónimo no puede atribuir un pedido a cliente_id de otro usuario
        $this->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/pedidos', [
                'canal' => 'web',
                'modalidad' => 'recojo',
                'cliente_id' => $clienteVictimaId,
                'items' => [['variante_id' => $varianteId, 'cantidad' => 1]],
            ])
            ->assertStatus(422);

        // Un llamador anónimo no puede inyectar pedidos en una sesión de salón abierta
        $admin = app(IdentidadService::class)->cargarActor($this->administradorId);
        $mesaId = (int) DB::table('mesas')->value('id');
        $apertura = app(SalonService::class)->abrirSesionMesa($mesaId, $admin);

        $this->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/pedidos', [
                'canal' => 'qr',
                'modalidad' => 'salon',
                'sesion_id' => $apertura['sesion_id'],
                'items' => [['variante_id' => $varianteId, 'cantidad' => 1]],
            ])
            ->assertStatus(403);
    }

    public function test_totales_cuenta_multiplica_opciones_por_cantidad_de_plato(): void
    {
        $this->sembrarCatalogo();
        $varianteId = (int) DB::table('variantes_producto')->where('activa', 1)->value('id');

        $opcionId = (int) DB::table('opciones_producto')->insertGetId([
            'nombre' => 'Extra Cancha',
            'precio_extra' => '5.00',
            'activa' => 1,
        ]);
        DB::table('variantes_opciones')->insert([
            'variante_id' => $varianteId,
            'opcion_id' => $opcionId,
            'cantidad_min' => 0,
            'cantidad_max' => 3,
        ]);

        $clienteUid = $this->crearUsuario(Rol::Cliente, 'opciones@desego.test', 'Cliente Opciones');
        $actor = app(IdentidadService::class)->cargarActor($clienteUid);

        $pedido = app(PedidoService::class)->crearPedidoMulticanal([
            'canal' => 'web',
            'modalidad' => 'recojo',
            'items' => [[
                'variante_id' => $varianteId,
                'cantidad' => 2,
                'opciones' => [['opcion_id' => $opcionId, 'cantidad' => 1]],
            ]],
        ], (string) Str::uuid(), $actor);

        $totales = app(PagoService::class)->totalesCuenta((int) $pedido['cuenta_id']);
        $this->assertSame($pedido['total'], $totales['total']);
    }

    public function test_rbac_impide_escalada_de_privilegios_y_desactiva_empleados_al_degradar(): void
    {
        $identidad = app(IdentidadService::class);
        $personal = app(PersonalService::class);
        $usuariosAdmin = app(UsuariosAdminService::class);

        $rrhhUid = $this->crearUsuario(Rol::ResponsablePersonal, 'rrhh@desego.test', 'Jefe RRHH');
        $actorRrhh = $identidad->cargarActor($rrhhUid);
        $adminEmpId = (int) DB::table('empleados')->where('usuario_id', $this->administradorId)->value('id');

        // ResponsablePersonal NO puede cambiar clave del administrador
        $this->expectException(HttpException::class);
        try {
            $personal->guardarEmpleado($actorRrhh, [
                'id' => $adminEmpId,
                'nombre' => 'Admin Hacked',
                'cargo' => 'Admin',
                'fecha_ingreso' => now()->toDateString(),
                'estado' => 'activo',
                'clave' => 'NuevaClaveHack#2026',
            ]);
        } finally {
            // Al degradar un mozo a solo cliente, su registro en empleados se inactiva
            $actorAdmin = $identidad->cargarActor($this->administradorId);
            $mozoUid = $this->crearUsuario(Rol::Mozo, 'exmozo@desego.test', 'Ex Mozo', 'ClaveSegura#2026');
            $rolClienteId = (int) DB::table('roles')->where('codigo', Rol::Cliente->value)->value('id');

            $usuariosAdmin->actualizarUsuario($actorAdmin, [
                'id' => $mozoUid,
                'nombre' => 'Ex Mozo',
                'correo' => 'exmozo@desego.test',
                'estado' => 'activo',
                'roles_ids' => [$rolClienteId],
            ]);

            $this->assertSame(
                EstadoUsuario::Inactivo->value,
                DB::table('empleados')->where('usuario_id', $mozoUid)->value('estado'),
            );
            $actorDegradado = $identidad->cargarActor($mozoUid);
            $this->assertFalse($actorDegradado->esPersonal());
        }
    }

    public function test_comprobante_delivery_no_falla_500_y_secciones_admin_soportan_acciones_ui(): void
    {
        $this->sembrarCatalogo();
        $identidad = app(IdentidadService::class);
        $actorAdmin = $identidad->cargarActor($this->administradorId);
        $varianteId = (int) DB::table('variantes_producto')->where('activa', 1)->value('id');
        $zonaId = (int) DB::table('zonas_reparto')->where('activa', 1)->value('id');

        $clienteUid = $this->crearUsuario(Rol::Cliente, 'comprobante@desego.test', 'Cliente Delivery', 'ClaveSegura#2026');
        $actorCliente = $identidad->cargarActor($clienteUid);

        $pedido = app(PedidoService::class)->crearPedidoMulticanal([
            'canal' => 'web',
            'modalidad' => 'delivery',
            'zona_id' => $zonaId,
            'direccion' => 'Av. Principal 123, Huaycán',
            'items' => [['variante_id' => $varianteId, 'cantidad' => 1]],
        ], (string) Str::uuid(), $actorCliente);

        // Iniciar sesión web y abrir comprobante delivery (antes fallaba 500 por $delivery->delivery_fee)
        $this->post('/ingresar', [
            'email' => 'comprobante@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/cuenta');

        $this->get('/cuenta/pedidos/'.$pedido['id'].'/comprobante')->assertOk();

        // PromocionesSeccion soporta toggle y delete
        $promoSeccion = app(PromocionesSeccion::class);
        $creada = $promoSeccion->ejecutar('create', [
            'codigo' => 'TESTFIX10',
            'nombre' => 'Promo Test Fix',
            'descuento_pct' => 10,
            'starts_at' => now('America/Lima')->subHour()->format('Y-m-d H:i:s'),
            'ends_at' => now('America/Lima')->addDays(5)->format('Y-m-d H:i:s'),
        ], $actorAdmin);
        $toggleRes = $promoSeccion->ejecutar('toggle', ['id' => $creada['id']], $actorAdmin);
        $this->assertFalse($toggleRes['activa']);

        // ClientesSeccion soporta customer.delete sin exigir nombre
        $clienteId = (int) DB::table('clientes')->where('usuario_id', $clienteUid)->value('id');
        $clientesSeccion = app(ClientesSeccion::class);
        $clientesSeccion->ejecutar('customer.delete', ['id' => $clienteId], $actorAdmin);
        $this->assertSame('inactivo', DB::table('clientes')->where('id', $clienteId)->value('estado'));

        // DeliverySeccion::liquidar no lanza TypeError
        $despachoId = (int) DB::table('despachos')->where('pedido_id', $pedido['id'])->value('id');
        $repartidorId = (int) DB::table('empleados')->where('estado', 'activo')->value('id');
        app(PedidoService::class)->cambiarEstadoPedido((int) $pedido['id'], 'confirmado', $actorAdmin);
        app(PedidoService::class)->cambiarEstadoPedido((int) $pedido['id'], 'en_preparacion', $actorAdmin);
        DB::table('preparaciones')
            ->whereIn('detalle_id', DB::table('detalles_pedido')->where('pedido_id', $pedido['id'])->pluck('id'))
            ->update(['estado' => 'lista']);
        app(PedidoService::class)->cambiarEstadoPedido((int) $pedido['id'], 'listo', $actorAdmin);
        $despachoSvc = app(DespachoService::class);
        $despachoSvc->empaquetar($despachoId, $actorAdmin);
        $despachoSvc->salirARuta($despachoId, $repartidorId, $actorAdmin);
        $despachoSvc->confirmarEntrega($despachoId, $actorAdmin);

        $deliverySeccion = app(DeliverySeccion::class);
        $liq = $deliverySeccion->ejecutar('liquidar', [
            'id' => $despachoId,
            'monto' => $pedido['total'],
        ], $actorAdmin);
        $this->assertSame($despachoId, $liq['despacho_id']);
        $this->assertIsArray($deliverySeccion->datos(Request::create('/admin/seccion/delivery'), $actorAdmin));
    }
}
