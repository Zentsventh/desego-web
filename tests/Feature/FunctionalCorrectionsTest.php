<?php

namespace Tests\Feature;

use App\Services\Catalogo\CatalogoService;
use App\Services\Compartido\IdentidadService;
use App\Services\Pedidos\PedidoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class FunctionalCorrectionsTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_opciones_obligatorias_son_alternativas_y_conservan_sus_grupos(): void
    {
        $this->sembrarCatalogo();
        $actor = app(IdentidadService::class)->cargarActor($this->administradorId);
        $catalogo = app(CatalogoService::class);
        $producto = DB::table('productos')->first();
        $varianteId = (int) DB::table('variantes_producto')->where('producto_id', $producto->id)->value('id');
        $catalogo->guardarProducto([
            'id' => $producto->id, 'name' => $producto->nombre, 'category_id' => $producto->categoria_id,
            'price' => 30, 'status' => 'available',
            'option_groups' => [
                ['name' => 'Salsa', 'is_required' => true, 'max_selections' => 1, 'options' => [
                    ['name' => 'Salsa roja', 'price_delta' => 2], ['name' => 'Salsa verde', 'price_delta' => 3],
                ]],
                ['name' => 'Extras', 'is_required' => false, 'max_selections' => 1, 'options' => [
                    ['name' => 'Limón', 'price_delta' => 1],
                ]],
            ],
        ], $actor);
        $productoWeb = collect($catalogo->catalogoPublico()['products'])->firstWhere('id', $varianteId);
        $this->assertCount(2, $productoWeb['option_groups']);
        $primera = $productoWeb['option_groups'][0]['options'][0]['id'];
        $segunda = $productoWeb['option_groups'][0]['options'][1]['id'];
        $entrada = ['canal' => 'web', 'modalidad' => 'recojo', 'items' => [['variante_id' => $varianteId, 'cantidad' => 1, 'opciones' => [['id' => $primera]]]]];
        $this->assertSame('32.00', app(PedidoService::class)->cotizar($entrada)['total']);
        $entrada['items'][0]['opciones'][] = ['id' => $segunda];
        try {
            app(PedidoService::class)->cotizar($entrada);
            $this->fail('No se debe aceptar más de una salsa.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $entrada['items'][0]['opciones'] = [];
        $this->expectException(ValidationException::class);
        app(PedidoService::class)->cotizar($entrada);
    }

    public function test_cotizacion_de_reserva_rechaza_mesas_inexistentes_y_capacidad_insuficiente(): void
    {
        $fecha = now('America/Lima')->addDay()->toDateString();
        $base = ['date' => $fecha, 'time' => '12:00', 'people' => 5];
        $this->postJson('/api/reservas/cotizacion', [...$base, 'table_ids' => [999999]])->assertUnprocessable();
        $mesaPequena = (int) DB::table('mesas')->where('capacidad', '<', 5)->value('id');
        $this->postJson('/api/reservas/cotizacion', [...$base, 'table_ids' => [$mesaPequena]])->assertUnprocessable();
        $this->postJson('/api/reservas/cotizacion', $base)->assertOk()->assertJsonPath('tables_count', 2);
        $this->postJson('/api/reservas/cotizacion', [...$base, 'people' => 4])->assertOk()->assertJsonPath('tables_count', 1);
    }
}
