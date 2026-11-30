<?php

namespace Database\Seeders;

use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\TipoProducto;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CatalogoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $catalogo = json_decode(file_get_contents(database_path('desego/catalogo.json')), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($catalogo): void {
            $categorias = [];
            foreach ($catalogo['categorias'] as $codigo => $categoria) {
                DB::table('categorias_producto')->insertOrIgnore(['nombre' => $categoria['nombre'], 'activa' => 1]);
                $categorias[$codigo] = DB::table('categorias_producto')->where('nombre', $categoria['nombre'])->value('id');
            }

            foreach ($catalogo['productos'] as $producto) {
                $categoriaId = $categorias[$producto['categoria']];
                if (DB::table('productos')->where('categoria_id', $categoriaId)->where('nombre', $producto['nombre'])->exists()) {
                    continue;
                }
                $esBebida = in_array($producto['categoria'], ['bebidas', 'cervezas'], true);
                $productoId = DB::table('productos')->insertGetId([
                    'categoria_id' => $categoriaId,
                    'estacion_id' => DB::table('estaciones_preparacion')->where('nombre', $esBebida ? 'Barra' : 'Cocina')->value('id'),
                    'nombre' => $producto['nombre'],
                    'descripcion' => $producto['descripcion'],
                    'activo' => 1,
                    'tipo' => $esBebida ? TipoProducto::Bebida->value : TipoProducto::Plato->value,
                    'ingredientes_publicados' => $producto['incluye'],
                    'disponible' => (int) $producto['disponible'],
                ]);
                $varianteId = DB::table('variantes_producto')->insertGetId([
                    'producto_id' => $productoId, 'nombre' => 'Regular', 'activa' => 1,
                ]);
                foreach (Canal::cases() as $canal) {
                    DB::table('precios_variante')->insert([
                        'variante_id' => $varianteId,
                        'canal' => $canal->value,
                        'precio' => $producto['precio'],
                        'valido_desde' => now()->utc(),
                    ]);
                }
            }

            foreach (DB::table('variantes_producto')->get(['id']) as $variante) {
                foreach (Canal::cases() as $canal) {
                    DB::table('disponibilidades_variante')->insertOrIgnore([
                        'variante_id' => $variante->id,
                        'canal' => $canal->value,
                        'disponible' => 1,
                        'actualizado_en' => now()->utc(),
                    ]);
                }
            }
        });
    }
}
