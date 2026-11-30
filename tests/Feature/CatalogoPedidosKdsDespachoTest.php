<?php

namespace Tests\Feature;

use App\Services\Cocina\CocinaService;
use App\Services\Compartido\IdentidadService;
use App\Services\Despacho\DespachoService;
use App\Services\Pedidos\PedidoService;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\Rol;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class CatalogoPedidosKdsDespachoTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_el_catalogo_publica_imagenes_locales_validas_para_los_productos_sin_foto(): void
    {
        $this->sembrarCatalogo();

        $productos = $this->getJson('/api/v1/catalogo/productos')->assertOk()->json('products');

        $this->assertNotEmpty($productos);
        foreach ($productos as $producto) {
            $ruta = $producto['image'];
            $this->assertStringStartsWith('/', $ruta);
            $this->assertFileExists(public_path(ltrim($ruta, '/')));
        }
    }

    public function test_admin_gestiona_categorias_alergenos_productos_y_promociones(): void
    {
        $this->post('/admin', [
            'email' => 'admin@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        $this->post('/admin/acciones/categorias', [
            'action' => 'save',
            'name' => 'Especiales de Temporada',
            'sort_order' => 1,
            'status' => 'active',
        ])->assertRedirect();

        $categoriaId = (int) DB::table('categorias_producto')->where('nombre', 'Especiales de Temporada')->value('id');
        $this->assertGreaterThan(0, $categoriaId);

        $this->post('/admin/acciones/alergenos', [
            'action' => 'save',
            'name' => 'Crustáceos de roca',
        ])->assertRedirect();

        $alergenoId = (int) DB::table('alergenos')->where('nombre', 'Crustáceos de roca')->value('id');
        $this->assertGreaterThan(0, $alergenoId);

        $estacionId = (int) DB::table('estaciones_preparacion')->value('id');
        $this->post('/admin/acciones/carta', [
            'action' => 'save',
            'name' => 'Tiradito Imperial Huaycán',
            'category_id' => $categoriaId,
            'estacion_id' => $estacionId,
            'description' => 'Láminas de pesca del día al ají amarillo.',
            'price' => 38.50,
            'status' => 'available',
            'allergen_ids' => [$alergenoId],
        ])->assertRedirect();

        $productoId = (int) DB::table('productos')->where('nombre', 'Tiradito Imperial Huaycán')->value('id');
        $this->assertGreaterThan(0, $productoId);
        $this->assertSame(1, DB::table('productos_alergenos')->where('producto_id', $productoId)->count());

        $varianteId = (int) DB::table('variantes_producto')->where('producto_id', $productoId)->value('id');
        $this->post('/admin/acciones/promociones', [
            'action' => 'save',
            'code' => 'PROMO15',
            'name' => 'Promo Marina 15%',
            'discount_value' => 15,
            'starts_at' => now('America/Lima')->subHour()->format('Y-m-d H:i:s'),
            'ends_at' => now('America/Lima')->addDays(5)->format('Y-m-d H:i:s'),
            'status' => 'active',
            'variant_ids' => [$varianteId],
        ])->assertRedirect();

        $this->assertSame(1, DB::table('promociones')->where('codigo', 'PROMO15')->count());
        $this->getJson('/api/v1/catalogo/productos/'.$varianteId)
            ->assertOk()
            ->assertJsonPath('producto.name', 'Tiradito Imperial Huaycán');
    }

    public function test_idempotencia_en_api_v1_pedidos_reproduce_respuesta_y_rechaza_conflicto_409(): void
    {
        $this->sembrarCatalogo();
        $variantes = DB::table('variantes_producto')->limit(2)->pluck('id')->all();
        $this->crearUsuario(Rol::Cliente, 'idem@desego.test', 'Cliente Idempotente', 'ClaveSegura#2026');

        $token = (string) $this->postJson('/api/v1/auth/login', [
            'email' => 'idem@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->json('token');

        $clave = (string) Str::uuid();
        $payload = [
            'canal' => 'app',
            'modalidad' => 'recojo',
            'items' => [['variante_id' => (int) $variantes[0], 'cantidad' => 2]],
        ];

        $primera = $this->withToken($token)
            ->withHeader('Idempotency-Key', $clave)
            ->postJson('/api/v1/pedidos', $payload)
            ->assertCreated();

        $segunda = $this->withToken($token)
            ->withHeader('Idempotency-Key', $clave)
            ->postJson('/api/v1/pedidos', $payload)
            ->assertCreated();

        $this->assertSame($primera->json('id'), $segunda->json('id'));
        $this->assertSame(1, DB::table('pedidos')->count());

        $this->withToken($token)
            ->withHeader('Idempotency-Key', $clave)
            ->postJson('/api/v1/pedidos', [
                'canal' => 'app',
                'modalidad' => 'recojo',
                'items' => [['variante_id' => (int) $variantes[1], 'cantidad' => 1]],
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'idempotencia_conflicto');
    }

    public function test_kds_multi_estacion_no_marca_pedido_listo_hasta_completar_todas_las_preparaciones(): void
    {
        $this->sembrarCatalogo();
        $estaciones = DB::table('estaciones_preparacion')->orderBy('id')->pluck('id')->all();
        $this->assertGreaterThanOrEqual(2, count($estaciones));

        $varEst1 = (int) DB::table('variantes_producto')
            ->join('productos', 'productos.id', '=', 'variantes_producto.producto_id')
            ->where('productos.estacion_id', $estaciones[0])
            ->value('variantes_producto.id');

        $varEst2 = (int) DB::table('variantes_producto')
            ->join('productos', 'productos.id', '=', 'variantes_producto.producto_id')
            ->where('productos.estacion_id', $estaciones[1])
            ->value('variantes_producto.id');

        $cocineroId = $this->crearUsuario(Rol::CocinaBarra, 'cocina.kds@desego.test', 'Chef Marino', 'ClaveSegura#2026');
        $identidad = app(IdentidadService::class);
        $actorAdmin = $identidad->cargarActor($this->administradorId);
        $actorCocina = $identidad->cargarActor($cocineroId);

        $pedidosService = app(PedidoService::class);
        $creado = $pedidosService->crearPedidoMulticanal([
            'canal' => 'presencial',
            'modalidad' => 'recojo',
            'nombre' => 'Comensal Mostrador',
            'telefono' => '987000111',
            'consentimiento' => true,
            'items' => [
                ['variante_id' => $varEst1, 'cantidad' => 1],
                ['variante_id' => $varEst2, 'cantidad' => 1],
            ],
        ], (string) Str::uuid(), $actorAdmin);

        $pedidoId = (int) $creado['id'];
        $pedidosService->cambiarEstadoPedido($pedidoId, 'confirmado', $actorAdmin, 'Confirmado en mostrador');

        $preps = DB::table('preparaciones')
            ->join('detalles_pedido', 'detalles_pedido.id', '=', 'preparaciones.detalle_id')
            ->where('detalles_pedido.pedido_id', $pedidoId)
            ->orderBy('preparaciones.id')
            ->pluck('preparaciones.id')
            ->all();

        $this->assertCount(2, $preps);

        $this->post('/admin', [
            'email' => 'cocina.kds@desego.test',
            'password' => 'ClaveSegura#2026',
        ])->assertRedirect('/admin');

        $tablero = '/admin/seccion/cocina';
        $getTablero = fn () => $this->get($tablero)->assertOk();
        $actualizarPreparacion = fn (EstadoPreparacion $estado) => $this->from($tablero)
            ->post('/admin/acciones/operations', [
                'action' => 'kitchen_status',
                'id' => $preps[0],
                'status' => $estado->value,
            ])->assertRedirect($tablero);

        $getTablero()->assertInertia(fn (Assert $pagina) => $pagina
            ->where('data.orders.0.next_status.value', EstadoPreparacion::Aceptada->value));
        $actualizarPreparacion(EstadoPreparacion::Lista)->assertSessionHasErrors('status');
        $this->assertSame(EstadoPreparacion::Registrada->value, DB::table('preparaciones')->where('id', $preps[0])->value('estado'));

        $actualizarPreparacion(EstadoPreparacion::Aceptada)->assertSessionHasNoErrors();
        $getTablero()->assertInertia(fn (Assert $pagina) => $pagina
            ->where('data.orders.0.next_status.value', EstadoPreparacion::EnPreparacion->value));
        $actualizarPreparacion(EstadoPreparacion::Aceptada)->assertSessionHasErrors('status');
        $actualizarPreparacion(EstadoPreparacion::EnPreparacion)->assertSessionHasNoErrors();
        $getTablero()->assertInertia(fn (Assert $pagina) => $pagina
            ->where('data.orders.0.next_status.value', EstadoPreparacion::Lista->value));
        $actualizarPreparacion(EstadoPreparacion::Lista)->assertSessionHasNoErrors();

        $cocina = app(CocinaService::class);
        $this->assertSame('en_preparacion', DB::table('pedidos')->where('id', $pedidoId)->value('estado'));

        $cocina->actualizarEstadoPreparacion((int) $preps[1], EstadoPreparacion::Aceptada, $actorCocina);
        $cocina->actualizarEstadoPreparacion((int) $preps[1], EstadoPreparacion::EnPreparacion, $actorCocina);
        $completo = $cocina->actualizarEstadoPreparacion((int) $preps[1], EstadoPreparacion::Lista, $actorCocina);

        $this->assertSame('listo', $completo['pedido_estado']);
        $this->assertSame('listo', DB::table('pedidos')->where('id', $pedidoId)->value('estado'));
    }

    public function test_ciclo_completo_de_despacho_delivery_incidencia_y_liquidacion_efectivo(): void
    {
        $this->sembrarCatalogo();
        $varianteId = (int) DB::table('variantes_producto')->value('id');
        $zonaId = (int) DB::table('zonas_reparto')->where('activa', 1)->value('id');

        $despachoUserId = $this->crearUsuario(Rol::Despacho, 'despacho.op@desego.test', 'Coordinador Despacho', 'ClaveSegura#2026');
        $repartidorEmpleadoId = (int) DB::table('empleados')->where('usuario_id', $despachoUserId)->value('id');

        $identidad = app(IdentidadService::class);
        $actorAdmin = $identidad->cargarActor($this->administradorId);
        $actorDespacho = $identidad->cargarActor($despachoUserId);

        $pedidos = app(PedidoService::class);
        $creado = $pedidos->crearPedidoMulticanal([
            'canal' => 'web',
            'modalidad' => 'delivery',
            'zona_id' => $zonaId,
            'direccion' => 'Av. José Carlos Mariátegui Mz B Lt 4, Huaycán',
            'nombre' => 'Cliente Delivery',
            'telefono' => '999888777',
            'consentimiento' => true,
            'items' => [['variante_id' => $varianteId, 'cantidad' => 2]],
        ], (string) Str::uuid(), $actorAdmin);

        $pedidoId = (int) $creado['id'];
        $pedidos->cambiarEstadoPedido($pedidoId, 'confirmado', $actorAdmin, 'Confirmado para reparto');

        $cocina = app(CocinaService::class);
        foreach (DB::table('preparaciones')->pluck('id') as $prepId) {
            $cocina->actualizarEstadoPreparacion((int) $prepId, EstadoPreparacion::Aceptada, $actorAdmin);
            $cocina->actualizarEstadoPreparacion((int) $prepId, EstadoPreparacion::EnPreparacion, $actorAdmin);
            $cocina->actualizarEstadoPreparacion((int) $prepId, EstadoPreparacion::Lista, $actorAdmin);
        }

        $despachoId = (int) DB::table('despachos')->where('pedido_id', $pedidoId)->value('id');
        $this->assertGreaterThan(0, $despachoId);

        $despachoService = app(DespachoService::class);
        $despachoService->empaquetar($despachoId, $actorDespacho);
        $despachoService->salirARuta($despachoId, $repartidorEmpleadoId, $actorDespacho);

        $incidencia = $despachoService->registrarIncidencia($despachoId, 'demora_trafico', 'Obras en vía principal', $actorDespacho);
        $incidenciaId = (int) $incidencia['incidencia_id'];
        $despachoService->resolverIncidencia($incidenciaId, $actorDespacho);
        $this->assertNotNull(DB::table('incidencias_despacho')->where('id', $incidenciaId)->value('resuelta_en'));

        $despachoService->confirmarEntrega($despachoId, $actorDespacho);
        $this->assertSame('entregado', DB::table('pedidos')->where('id', $pedidoId)->value('estado'));

        $despachoService->liquidarCobroEfectivo($despachoId, $actorAdmin, (string) $creado['total'], 'efectivo-liq-1');
        $this->assertSame('pagada', DB::table('cuentas')->where('id', $creado['cuenta_id'])->value('estado'));
    }
}
