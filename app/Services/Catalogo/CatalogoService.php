<?php

namespace App\Services\Catalogo;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\ParametrosNegocio;
use App\Services\Pagos\PagoService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\CanalComercial;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoProducto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Servicio central del módulo M03: Catálogo gastronómico, variantes, precios por canal,
 * opciones, alérgenos, combos, promociones y disponibilidad comercial (RB-01).
 */
class CatalogoService
{
    public function __construct(
        private ParametrosNegocio $parametros,
        private Auditoria $auditoria,
    ) {}

    /**
     * Construye el catálogo público filtrado por canal comercial con precios vigentes y disponibilidad real.
     *
     * @return array<string, mixed>
     */
    public function catalogoPublico(string $canal = 'web'): array
    {
        $canalEfectivo = in_array($canal, CanalComercial::valores(), true) ? $canal : CanalComercial::Web->value;
        $ahoraUtc = CarbonImmutable::now('UTC');

        $variantes = DB::table('variantes_producto as v')
            ->join('productos as p', 'p.id', '=', 'v.producto_id')
            ->join('categorias_producto as c', 'c.id', '=', 'p.categoria_id')
            ->where('v.activa', 1)
            ->where('p.activo', 1)
            ->where('c.activa', 1)
            ->orderBy('c.id')
            ->orderBy('p.id')
            ->orderBy('v.id')
            ->select([
                'v.id',
                'v.nombre as variante',
                'p.id as producto_id',
                'p.categoria_id',
                'p.estacion_id',
                'p.nombre',
                'p.descripcion',
                'p.tipo',
                'p.disponible',
                'p.fotografia_url',
                'p.ingredientes_publicados',
                'c.nombre as categoria',
            ])
            ->get();

        $alergenosPorProducto = [];
        $filasAlergenos = DB::table('productos_alergenos as pa')
            ->join('alergenos as a', 'a.id', '=', 'pa.alergeno_id')
            ->select(['pa.producto_id', 'a.id', 'a.nombre'])
            ->get();
        foreach ($filasAlergenos as $al) {
            $alergenosPorProducto[(int) $al->producto_id][] = (string) $al->nombre;
        }

        $productos = [];
        foreach ($variantes as $variante) {
            $vid = (int) $variante->id;
            $precio = $this->precioVigente($vid, $canalEfectivo);
            if ($precio === null) {
                continue;
            }

            $gruposOpciones = $this->gruposOpcionesVariante($vid, true);
            $disponible = (bool) $variante->disponible
                && $this->disponibleEnCanal($vid, $canalEfectivo)
                && $this->componentesComboDisponibles($vid, $canalEfectivo)
                && ! DB::table('grupos_opciones_producto as g')
                    ->where('g.variante_id', $vid)
                    ->where('g.obligatorio', 1)
                    ->whereNotExists(static function ($query): void {
                        $query->selectRaw('1')->from('variantes_opciones as vo')
                            ->join('opciones_producto as o', 'o.id', '=', 'vo.opcion_id')
                            ->whereColumn('vo.grupo_id', 'g.id')->where('o.activa', 1);
                    })->exists();

            $fotoRaw = $variante->fotografia_url !== null ? trim((string) $variante->fotografia_url) : '';
            $imagen = $this->resolverImagenPublica($fotoRaw, (string) $variante->nombre);

            $productos[] = [
                'id' => $vid,
                'product_id' => (int) $variante->producto_id,
                'category_id' => (int) $variante->categoria_id,
                'name' => $variante->nombre.($variante->variante === 'Regular' ? '' : ' · '.$variante->variante),
                'variant_name' => (string) $variante->variante,
                'description' => $variante->descripcion,
                'included_items' => $variante->ingredientes_publicados,
                'category' => (string) $variante->categoria,
                'type' => (string) $variante->tipo,
                'price' => $precio,
                'image' => $imagen,
                'image_url' => $imagen,
                'can_order' => $disponible,
                'status' => $disponible ? 'available' : 'unavailable',
                'allergens' => $alergenosPorProducto[(int) $variante->producto_id] ?? [],
                'option_groups' => $gruposOpciones,
            ];
        }

        $local = $this->parametros->datosRestaurante();
        $niubizDisponible = app(PagoService::class)->disponiblePasarela();
        $horarios = [];
        foreach ($this->parametros->horario() as $dia => $franja) {
            $horarios[] = [
                'day_of_week' => (int) $dia,
                'open_time' => $franja['abre'],
                'close_time' => $franja['cierra'],
                'is_closed' => $franja['cerrado'],
            ];
        }

        $promociones = DB::table('promociones')
            ->where('activa', 1)
            ->where('desde', '<=', $ahoraUtc)
            ->where('hasta', '>', $ahoraUtc)
            ->orderBy('id')
            ->get()
            ->map(static fn (object $p): array => [
                'id' => (int) $p->id,
                'code' => (string) $p->codigo,
                'name' => (string) $p->nombre,
                'discount_pct' => (float) $p->descuento_pct,
                'starts_at' => ApiRespuesta::fechaIso((string) $p->desde),
                'ends_at' => ApiRespuesta::fechaIso((string) $p->hasta),
            ])
            ->all();

        $zonasActivas = DB::table('zonas_reparto')
            ->where('activa', 1)
            ->orderBy('id')
            ->get(['id', 'nombre as name', 'tarifa as delivery_fee']);

        $metodosPago = array_values(array_filter([
            'Pago en efectivo',
            'Tarjeta al recoger',
            'Tarjeta al repartidor',
            'Efectivo con vuelto',
            $niubizDisponible ? 'Niubiz' : null,
        ]));

        return [
            'products' => $productos,
            'categories' => DB::table('categorias_producto')->where('activa', 1)->orderBy('id')->get(['id', 'nombre as name']),
            'delivery_zones' => $zonasActivas,
            'social' => [
                'name' => $local['nombre'],
                'specialty' => 'Pescados, mariscos y gastronomía peruana',
                'address' => $local['direccion'],
                'district' => $local['distrito'],
                'whatsapp_phone' => $local['telefono'],
                'whatsapp_url' => 'https://wa.me/'.preg_replace('/\D/', '', $local['telefono']),
                'postal_code' => $local['codigo_postal'],
                'latitude' => $local['latitud'],
                'longitude' => $local['longitud'],
                'email' => $local['correo'] ?? 'contacto@desego.pe',
                'schedule' => $this->parametros->resumenHorario(),
            ],
            'business_hours' => $horarios,
            'services' => [
                'delivery_enabled' => $zonasActivas->isNotEmpty(),
                'pickup_enabled' => true,
                'dine_in_enabled' => true,
                'reservations_enabled' => $this->parametros->reservas()['habilitadas'],
            ],
            'payment_methods' => $metodosPago,
            'payment_method_options' => $this->opcionesMetodosPago($niubizDisponible),
            'niubiz_available' => $niubizDisponible,
            'is_open_now' => $this->parametros->estaAbiertoAhora(),
            'promotions' => $promociones,
            'branch' => [
                'name' => $local['nombre'],
                'address' => $local['direccion'],
                'district' => $local['distrito'],
                'phone' => $local['telefono'],
            ],
            'delivery_fee' => (float) ($zonasActivas->min('delivery_fee') ?? 0),
            'favorite_ids' => [],
            'customer_profile' => null,
            'customer_addresses' => [],
        ];
    }

    public function precioVigente(int $varianteId, string $canal): ?string
    {
        $ahoraUtc = CarbonImmutable::now('UTC');
        $precio = DB::table('precios_variante')
            ->where('variante_id', $varianteId)
            ->where('canal', $canal)
            ->where('valido_desde', '<=', $ahoraUtc)
            ->where(static fn ($q) => $q->whereNull('valido_hasta')->orWhere('valido_hasta', '>', $ahoraUtc))
            ->orderByDesc('valido_desde')
            ->orderByDesc('id')
            ->value('precio');

        return $precio === null ? null : ApiRespuesta::monto((string) $precio);
    }

    public function disponibleEnCanal(int $varianteId, string $canal): bool
    {
        $disp = DB::table('disponibilidades_variante')
            ->where('variante_id', $varianteId)
            ->where('canal', $canal)
            ->first();

        if ($disp === null || ! (bool) $disp->disponible) {
            return false;
        }

        $horaLima = CarbonImmutable::now('America/Lima')->format('H:i:s');

        return ($disp->hora_desde === null || $horaLima >= $disp->hora_desde)
            && ($disp->hora_hasta === null || $horaLima < $disp->hora_hasta);
    }

    public function componentesComboDisponibles(int $varianteId, string $canal): bool
    {
        $componentes = DB::table('componentes_combo')
            ->where('combo_variante_id', $varianteId)
            ->where('obligatorio', 1)
            ->pluck('componente_variante_id');

        foreach ($componentes as $compVarianteId) {
            $habilitado = DB::table('variantes_producto as v')
                ->join('productos as p', 'p.id', '=', 'v.producto_id')
                ->where('v.id', $compVarianteId)
                ->where('v.activa', 1)
                ->where('p.activo', 1)
                ->where('p.disponible', 1)
                ->exists();

            if (! $habilitado || ! $this->disponibleEnCanal((int) $compVarianteId, $canal)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Listado administrativo de productos y variantes para la sección `carta`.
     *
     * @return array<string, mixed>
     */
    public function datosAdminCarta(Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoVer), 403);

        $categorias = DB::table('categorias_producto')->orderBy('id')->get();
        $estaciones = DB::table('estaciones_preparacion')->orderBy('id')->get();
        $alergenos = DB::table('alergenos')->orderBy('nombre')->get()->map(static fn (object $a): array => [
            'id' => (int) $a->id,
            'name' => (string) $a->nombre,
            'status' => 'active',
        ])->all();

        $productosRows = DB::table('productos as p')
            ->join('categorias_producto as c', 'c.id', '=', 'p.categoria_id')
            ->leftJoin('estaciones_preparacion as e', 'e.id', '=', 'p.estacion_id')
            ->orderBy('p.id')
            ->select([
                'p.*',
                'c.nombre as categoria_nombre',
                'e.nombre as estacion_nombre',
            ])
            ->get();

        $productos = [];
        foreach ($productosRows as $prod) {
            $variantes = DB::table('variantes_producto')
                ->where('producto_id', $prod->id)
                ->orderBy('id')
                ->get();

            $variantePrincipal = $variantes->first();
            $precioBase = $variantePrincipal !== null
                ? ($this->precioVigente((int) $variantePrincipal->id, CanalComercial::Web->value)
                    ?? $this->precioVigente((int) $variantePrincipal->id, CanalComercial::Presencial->value)
                    ?? '0.00')
                : '0.00';

            $alergenoIds = DB::table('productos_alergenos')
                ->where('producto_id', $prod->id)
                ->pluck('alergeno_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $gruposOpciones = $variantePrincipal !== null
                ? $this->gruposOpcionesVariante((int) $variantePrincipal->id, false)
                : [];

            $estadoTexto = ! $prod->activo ? 'inactive' : ($prod->disponible ? 'available' : 'unavailable');
            $imagen = $prod->fotografia_url ?: $this->imagenPorDefecto((string) $prod->nombre);

            $productos[] = [
                'id' => (int) $prod->id,
                'variante_id' => $variantePrincipal !== null ? (int) $variantePrincipal->id : null,
                'code' => 'PRD-'.str_pad((string) $prod->id, 4, '0', STR_PAD_LEFT),
                'name' => (string) $prod->nombre,
                'category_id' => (int) $prod->categoria_id,
                'category' => (string) $prod->categoria_nombre,
                'estacion_id' => $prod->estacion_id !== null ? (int) $prod->estacion_id : null,
                'estacion_nombre' => $prod->estacion_nombre,
                'type' => (string) $prod->tipo,
                'price' => $precioBase,
                'description' => $prod->descripcion ?? '',
                'included_items' => $prod->ingredientes_publicados ?? '',
                'image_url' => $imagen,
                'status' => $estadoTexto,
                'activo' => (bool) $prod->activo,
                'disponible' => (bool) $prod->disponible,
                'allergen_ids' => $alergenoIds,
                'option_groups' => $gruposOpciones,
                'variants_count' => $variantes->count(),
            ];
        }

        return [
            'products' => $productos,
            'categories' => $categorias->map(static fn (object $c): array => [
                'id' => (int) $c->id,
                'name' => (string) $c->nombre,
                'status' => $c->activa ? 'active' : 'inactive',
            ])->all(),
            'stations' => $estaciones->map(static fn (object $e): array => [
                'id' => (int) $e->id,
                'name' => (string) $e->nombre,
                'activa' => (bool) $e->activa,
            ])->all(),
            'allergens' => $alergenos,
            'summary' => [
                'product_count' => count($productos),
                'available_products' => count(array_filter($productos, static fn (array $p): bool => $p['status'] === 'available')),
                'categories_count' => $categorias->where('activa', 1)->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datosAdminCategorias(Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoVer), 403);

        $filas = DB::table('categorias_producto as c')
            ->leftJoin('productos as p', 'p.categoria_id', '=', 'c.id')
            ->groupBy('c.id', 'c.nombre', 'c.activa')
            ->orderBy('c.id')
            ->select([
                'c.id',
                'c.nombre',
                'c.activa',
                DB::raw('COUNT(p.id) as product_count'),
            ])
            ->get()
            ->map(static fn (object $c): array => [
                'id' => (int) $c->id,
                'name' => (string) $c->nombre,
                'description' => 'Categoría gastronómica oficial',
                'product_count' => (int) $c->product_count,
                'status' => $c->activa ? 'active' : 'inactive',
                'activa' => (bool) $c->activa,
            ])
            ->all();

        return [
            'categories' => $filas,
            'summary' => [
                'categories_count' => count($filas),
                'active_categories' => count(array_filter($filas, static fn (array $f): bool => $f['activa'])),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datosAdminAlergenos(Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoVer), 403);

        $filas = DB::table('alergenos as a')
            ->leftJoin('productos_alergenos as pa', 'pa.alergeno_id', '=', 'a.id')
            ->groupBy('a.id', 'a.nombre')
            ->orderBy('a.nombre')
            ->select([
                'a.id',
                'a.nombre',
                DB::raw('COUNT(pa.producto_id) as product_count'),
            ])
            ->get()
            ->map(static fn (object $a): array => [
                'id' => (int) $a->id,
                'name' => (string) $a->nombre,
                'product_count' => (int) $a->product_count,
                'status' => 'active',
            ])
            ->all();

        return [
            'allergens' => $filas,
            'summary' => [
                'allergens_count' => count($filas),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function datosAdminPromociones(Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoVer), 403);

        $filas = DB::table('promociones as p')
            ->leftJoin('promociones_variantes as pv', 'pv.promocion_id', '=', 'p.id')
            ->groupBy('p.id', 'p.codigo', 'p.nombre', 'p.descuento_pct', 'p.desde', 'p.hasta', 'p.activa')
            ->orderByDesc('p.id')
            ->select([
                'p.*',
                DB::raw('COUNT(pv.variante_id) as variant_count'),
            ])
            ->get()
            ->map(static fn (object $p): array => [
                'id' => (int) $p->id,
                'code' => (string) $p->codigo,
                'name' => (string) $p->nombre,
                'promotion_type' => (string) $p->tipo,
                'discount_type' => (string) $p->tipo_descuento,
                'discount_value' => (float) ($p->descuento_valor ?? $p->descuento_pct),
                'description' => $p->descripcion,
                'min_subtotal' => (float) $p->compra_minima,
                'max_discount' => $p->descuento_maximo !== null ? (float) $p->descuento_maximo : null,
                'usage_limit' => $p->limite_usos,
                'per_customer_limit' => (int) $p->limite_cliente,
                'descuento_pct' => (float) $p->descuento_pct,
                'starts_at' => ApiRespuesta::fechaIso((string) $p->desde),
                'ends_at' => ApiRespuesta::fechaIso((string) $p->hasta),
                'status' => $p->activa ? 'active' : 'inactive',
                'activa' => (bool) $p->activa,
                'product_count' => (int) $p->variant_count,
            ])
            ->all();

        return [
            'promotions' => $filas,
            'summary' => [
                'active_promotions' => count(array_filter($filas, static fn (array $p): bool => $p['activa'])),
                'promotions_total' => count($filas),
            ],
        ];
    }

    /**
     * Guarda o actualiza una categoría de producto.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, message: string}
     */
    public function guardarCategoria(array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);

        $id = isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null;
        $nombre = trim((string) ($datos['nombre'] ?? $datos['name'] ?? ''));
        $activa = isset($datos['activa'])
            ? (bool) $datos['activa']
            : (($datos['status'] ?? 'active') !== 'inactive');

        Validator::make(
            ['nombre' => $nombre],
            ['nombre' => ['required', 'string', 'min:2', 'max:120', Rule::unique('categorias_producto', 'nombre')->ignore($id)]],
        )->validate();

        return DB::transaction(function () use ($id, $nombre, $activa, $actor): array {
            if ($id !== null) {
                abort_unless(DB::table('categorias_producto')->where('id', $id)->exists(), 404);
                DB::table('categorias_producto')->where('id', $id)->update([
                    'nombre' => $nombre,
                    'activa' => $activa ? 1 : 0,
                ]);
                $this->auditoria->registrar($actor->usuarioId, 'catalogo.categoria_actualizada', 'categorias_producto', $id, [
                    'nombre' => $nombre,
                    'activa' => $activa,
                ]);

                return ['id' => $id, 'message' => 'Categoría actualizada correctamente.'];
            }

            $nuevoId = (int) DB::table('categorias_producto')->insertGetId([
                'nombre' => $nombre,
                'activa' => $activa ? 1 : 0,
            ]);
            $this->auditoria->registrar($actor->usuarioId, 'catalogo.categoria_creada', 'categorias_producto', $nuevoId, [
                'nombre' => $nombre,
            ]);

            return ['id' => $nuevoId, 'message' => 'Categoría registrada correctamente.'];
        });
    }

    /**
     * @return array{id: int, message: string}
     */
    public function cambiarEstadoCategoria(int $id, bool $activa, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);
        abort_unless(DB::table('categorias_producto')->where('id', $id)->exists(), 404);

        DB::table('categorias_producto')->where('id', $id)->update(['activa' => $activa ? 1 : 0]);
        $this->auditoria->registrar($actor->usuarioId, 'catalogo.categoria_estado', 'categorias_producto', $id, ['activa' => $activa]);

        return ['id' => $id, 'message' => $activa ? 'Categoría activada.' : 'Categoría desactivada.'];
    }

    /**
     * Guarda o actualiza un alérgeno oficial.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, message: string}
     */
    public function guardarAlergeno(array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);

        $id = isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null;
        $nombre = trim((string) ($datos['nombre'] ?? $datos['name'] ?? ''));

        Validator::make(
            ['nombre' => $nombre],
            ['nombre' => ['required', 'string', 'min:2', 'max:100', Rule::unique('alergenos', 'nombre')->ignore($id)]],
        )->validate();

        if ($id !== null) {
            abort_unless(DB::table('alergenos')->where('id', $id)->exists(), 404);
            DB::table('alergenos')->where('id', $id)->update(['nombre' => $nombre]);
            $this->auditoria->registrar($actor->usuarioId, 'catalogo.alergeno_actualizado', 'alergenos', $id, ['nombre' => $nombre]);

            return ['id' => $id, 'message' => 'Alérgeno actualizado correctamente.'];
        }

        $nuevoId = (int) DB::table('alergenos')->insertGetId(['nombre' => $nombre]);
        $this->auditoria->registrar($actor->usuarioId, 'catalogo.alergeno_creado', 'alergenos', $nuevoId, ['nombre' => $nombre]);

        return ['id' => $nuevoId, 'message' => 'Alérgeno registrado correctamente.'];
    }

    /**
     * @return array{message: string}
     */
    public function eliminarAlergeno(int $id, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);
        abort_unless(DB::table('alergenos')->where('id', $id)->exists(), 404);

        DB::transaction(function () use ($id, $actor): void {
            DB::table('productos_alergenos')->where('alergeno_id', $id)->delete();
            DB::table('alergenos')->where('id', $id)->delete();
            $this->auditoria->registrar($actor->usuarioId, 'catalogo.alergeno_eliminado', 'alergenos', $id);
        });

        return ['message' => 'Alérgeno retirado correctamente.'];
    }

    /**
     * Crea o actualiza un producto con su variante base, precios vigentes por canal, disponibilidad y alérgenos.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, variante_id: int, message: string}
     */
    public function guardarProducto(array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);

        $id = isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null;
        $productoExistente = $id !== null ? DB::table('productos')->where('id', $id)->first() : null;
        if ($id !== null) {
            abort_unless($productoExistente !== null, 404);
        }

        $categoriaId = (int) ($datos['categoria_id'] ?? $datos['category_id'] ?? 0);
        $estacionId = isset($datos['estacion_id']) && (int) $datos['estacion_id'] > 0
            ? (int) $datos['estacion_id']
            : ($productoExistente !== null && $productoExistente->estacion_id !== null
                ? (int) $productoExistente->estacion_id
                : (int) (DB::table('estaciones_preparacion')->where('activa', 1)->orderBy('id')->value('id') ?? 0));
        $nombre = trim((string) ($datos['nombre'] ?? $datos['name'] ?? ''));
        $descripcion = isset($datos['descripcion']) || isset($datos['description'])
            ? trim((string) ($datos['descripcion'] ?? $datos['description'] ?? ''))
            : null;
        $ingredientesPublicados = isset($datos['ingredientes_publicados']) || isset($datos['included_items'])
            ? trim((string) ($datos['ingredientes_publicados'] ?? $datos['included_items'] ?? ''))
            : null;
        $foto = isset($datos['fotografia_url']) || isset($datos['image_url'])
            ? trim((string) ($datos['fotografia_url'] ?? $datos['image_url'] ?? ''))
            : null;
        $tipo = in_array($datos['tipo'] ?? '', TipoProducto::valores(), true)
            ? (string) $datos['tipo']
            : ($productoExistente !== null && is_string($productoExistente->tipo)
                ? (string) $productoExistente->tipo
                : TipoProducto::Plato->value);

        $estadoEntrada = (string) ($datos['status'] ?? 'available');
        $activo = array_key_exists('activo', $datos) ? (bool) $datos['activo'] : ($estadoEntrada !== 'inactive');
        $disponible = array_key_exists('disponible', $datos) ? (bool) $datos['disponible'] : ($estadoEntrada === 'available');
        $precio = round((float) ($datos['precio'] ?? $datos['price'] ?? 0), 2);

        Validator::make(
            [
                'categoria_id' => $categoriaId,
                'nombre' => $nombre,
                'precio' => $precio,
                'fotografia_url' => $foto !== '' ? $foto : null,
            ],
            [
                'categoria_id' => ['required', 'integer', Rule::exists('categorias_producto', 'id')],
                'nombre' => ['required', 'string', 'min:2', 'max:160'],
                'precio' => ['required', 'numeric', 'min:0', 'max:99999'],
                'fotografia_url' => ['nullable', 'string', 'max:500'],
            ],
        )->validate();

        return DB::transaction(function () use (
            $id,
            $categoriaId,
            $estacionId,
            $nombre,
            $descripcion,
            $ingredientesPublicados,
            $foto,
            $tipo,
            $activo,
            $disponible,
            $precio,
            $datos,
            $actor,
        ): array {
            $ahora = CarbonImmutable::now('UTC');

            $valoresProducto = [
                'categoria_id' => $categoriaId,
                'estacion_id' => $estacionId > 0 ? $estacionId : null,
                'nombre' => $nombre,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
                'activo' => $activo ? 1 : 0,
                'tipo' => $tipo,
                'fotografia_url' => $foto !== '' ? $foto : null,
                'ingredientes_publicados' => $ingredientesPublicados !== '' ? $ingredientesPublicados : null,
                'disponible' => $disponible ? 1 : 0,
            ];

            if ($id !== null) {
                abort_unless(DB::table('productos')->where('id', $id)->exists(), 404);
                DB::table('productos')->where('id', $id)->update($valoresProducto);
                $productoId = $id;
            } else {
                $productoId = (int) DB::table('productos')->insertGetId($valoresProducto);
            }

            $variante = DB::table('variantes_producto')->where('producto_id', $productoId)->orderBy('id')->first();
            $nombreVariante = trim((string) ($datos['variante_nombre'] ?? 'Regular')) ?: 'Regular';

            if ($variante === null) {
                $varianteId = (int) DB::table('variantes_producto')->insertGetId([
                    'producto_id' => $productoId,
                    'nombre' => $nombreVariante,
                    'activa' => $activo ? 1 : 0,
                ]);
            } else {
                $varianteId = (int) $variante->id;
                DB::table('variantes_producto')->where('id', $varianteId)->update([
                    'activa' => $activo ? 1 : 0,
                ]);
            }

            $precioFormateado = ApiRespuesta::monto($precio);
            foreach (CanalComercial::valores() as $canal) {
                $precioActual = $this->precioVigente($varianteId, $canal);
                if ($precioActual !== $precioFormateado) {
                    $mismoInstante = DB::table('precios_variante')
                        ->where('variante_id', $varianteId)
                        ->where('canal', $canal)
                        ->whereNull('valido_hasta')
                        ->where('valido_desde', '>=', $ahora)
                        ->first();

                    if ($mismoInstante !== null) {
                        DB::table('precios_variante')
                            ->where('id', $mismoInstante->id)
                            ->update(['precio' => $precioFormateado]);
                    } else {
                        DB::table('precios_variante')
                            ->where('variante_id', $varianteId)
                            ->where('canal', $canal)
                            ->whereNull('valido_hasta')
                            ->where('valido_desde', '<', $ahora)
                            ->update(['valido_hasta' => $ahora]);

                        DB::table('precios_variante')->insert([
                            'variante_id' => $varianteId,
                            'canal' => $canal,
                            'precio' => $precioFormateado,
                            'valido_desde' => $ahora,
                            'valido_hasta' => null,
                        ]);
                    }
                }

                DB::table('disponibilidades_variante')->updateOrInsert(
                    ['variante_id' => $varianteId, 'canal' => $canal],
                    ['disponible' => $disponible ? 1 : 0, 'actualizado_en' => $ahora],
                );
            }

            if (array_key_exists('allergen_ids', $datos) && is_array($datos['allergen_ids'])) {
                DB::table('productos_alergenos')->where('producto_id', $productoId)->delete();
                $idsValidos = DB::table('alergenos')
                    ->whereIn('id', array_map('intval', $datos['allergen_ids']))
                    ->pluck('id');
                foreach ($idsValidos as $alId) {
                    DB::table('productos_alergenos')->insert([
                        'producto_id' => $productoId,
                        'alergeno_id' => (int) $alId,
                    ]);
                }
            }

            if (isset($datos['option_groups']) && is_array($datos['option_groups'])) {
                $this->sincronizarOpcionesVariante($varianteId, $datos['option_groups']);
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                $id !== null ? 'catalogo.producto_actualizado' : 'catalogo.producto_creado',
                'productos',
                $productoId,
                ['nombre' => $nombre, 'precio' => $precioFormateado, 'disponible' => $disponible],
            );

            return [
                'id' => $productoId,
                'variante_id' => $varianteId,
                'message' => $id !== null ? 'Producto actualizado correctamente.' : 'Producto creado correctamente.',
            ];
        });
    }

    /**
     * Desactiva comercialmente un producto conservando su trazabilidad histórica en pedidos anteriores (RN-05).
     *
     * @return array{id: int, message: string}
     */
    public function desactivarProducto(int $productoId, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);
        abort_unless(DB::table('productos')->where('id', $productoId)->exists(), 404);

        DB::transaction(function () use ($productoId, $actor): void {
            DB::table('productos')->where('id', $productoId)->update([
                'activo' => 0,
                'disponible' => 0,
            ]);
            DB::table('variantes_producto')->where('producto_id', $productoId)->update(['activa' => 0]);
            $this->auditoria->registrar($actor->usuarioId, 'catalogo.producto_desactivado', 'productos', $productoId);
        });

        return ['id' => $productoId, 'message' => 'Producto desactivado de la carta pública.'];
    }

    /**
     * Crea o actualiza una promoción porcentual y la vincula a las variantes indicadas (o a todas las activas).
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, message: string}
     */
    public function guardarPromocion(array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);

        $id = isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null;
        $codigo = strtoupper(trim((string) ($datos['codigo'] ?? $datos['code'] ?? '')));
        $nombre = trim((string) ($datos['nombre'] ?? $datos['name'] ?? ''));
        $tipo = (string) ($datos['promotion_type'] ?? 'coupon');
        $tipoDescuento = (string) ($datos['discount_type'] ?? 'percentage');
        $valorDescuento = round((float) ($datos['descuento_pct'] ?? $datos['discount_value'] ?? 0), 2);
        if ($tipo === 'automatic' && $codigo === '') {
            $codigo = $id !== null ? (string) DB::table('promociones')->where('id', $id)->value('codigo') : 'AUTO-'.strtoupper((string) Str::uuid());
        }
        $descuentoPct = $tipoDescuento === 'percentage' ? $valorDescuento : 0;
        $activa = array_key_exists('activa', $datos)
            ? (bool) $datos['activa']
            : (($datos['status'] ?? 'active') !== 'inactive');

        try {
            $desde = ! empty($datos['desde']) || ! empty($datos['starts_at'])
                ? CarbonImmutable::parse((string) ($datos['desde'] ?? $datos['starts_at']), 'America/Lima')->utc()
                : CarbonImmutable::now('UTC');
            $hasta = ! empty($datos['hasta']) || ! empty($datos['ends_at'])
                ? CarbonImmutable::parse((string) ($datos['hasta'] ?? $datos['ends_at']), 'America/Lima')->utc()
                : $desde->addDays(30);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'starts_at' => 'Formato de fecha de vigencia no válido.',
            ]);
        }

        if ($hasta->lessThanOrEqualTo($desde)) {
            throw ValidationException::withMessages([
                'ends_at' => 'La fecha de cierre de la promoción debe ser posterior al inicio.',
            ]);
        }

        Validator::make(
            [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descuento_pct' => $descuentoPct,
                'tipo' => $tipo,
                'tipo_descuento' => $tipoDescuento,
                'valor_descuento' => $valorDescuento,
                'compra_minima' => $datos['min_subtotal'] ?? 0,
                'descuento_maximo' => ($datos['max_discount'] ?? '') !== '' ? $datos['max_discount'] : null,
                'limite_usos' => ($datos['usage_limit'] ?? '') !== '' ? $datos['usage_limit'] : null,
                'limite_cliente' => $datos['per_customer_limit'] ?? 0,
                'descripcion' => $datos['description'] ?? null,
            ],
            [
                'codigo' => ['required', 'string', 'min:3', 'max:50', Rule::unique('promociones', 'codigo')->ignore($id)],
                'nombre' => ['required', 'string', 'min:3', 'max:130'],
                'descuento_pct' => ['required', 'numeric', 'min:0', 'max:100'],
                'tipo' => ['required', Rule::in(['coupon', 'automatic'])],
                'tipo_descuento' => ['required', Rule::in(['percentage', 'fixed'])],
                'valor_descuento' => ['required', 'numeric', 'gt:0', $tipoDescuento === 'percentage' ? 'max:100' : 'max:999999.99'],
                'compra_minima' => ['required', 'numeric', 'min:0', 'max:999999.99'],
                'descuento_maximo' => ['nullable', 'numeric', 'gt:0', 'max:999999.99'],
                'limite_usos' => ['nullable', 'integer', 'min:1'],
                'limite_cliente' => ['required', 'integer', 'min:0'],
                'descripcion' => ['nullable', 'string', 'max:255'],
            ],
        )->validate();

        return DB::transaction(function () use ($id, $codigo, $nombre, $descuentoPct, $valorDescuento, $tipo, $tipoDescuento, $desde, $hasta, $activa, $datos, $actor): array {
            $valores = [
                'codigo' => $codigo,
                'nombre' => $nombre,
                'descuento_pct' => ApiRespuesta::monto($descuentoPct),
                'tipo' => $tipo,
                'tipo_descuento' => $tipoDescuento,
                'descuento_valor' => ApiRespuesta::monto($valorDescuento),
                'compra_minima' => ApiRespuesta::monto((float) ($datos['min_subtotal'] ?? 0)),
                'descuento_maximo' => ($datos['max_discount'] ?? '') !== '' && $datos['max_discount'] !== null ? ApiRespuesta::monto((float) $datos['max_discount']) : null,
                'limite_usos' => ($datos['usage_limit'] ?? '') !== '' && $datos['usage_limit'] !== null ? (int) $datos['usage_limit'] : null,
                'limite_cliente' => (int) ($datos['per_customer_limit'] ?? 0),
                'descripcion' => ($datos['description'] ?? '') !== '' ? (string) $datos['description'] : null,
                'desde' => $desde,
                'hasta' => $hasta,
                'activa' => $activa ? 1 : 0,
            ];

            if ($id !== null) {
                abort_unless(DB::table('promociones')->where('id', $id)->exists(), 404);
                DB::table('promociones')->where('id', $id)->update($valores);
                $promoId = $id;
            } else {
                $promoId = (int) DB::table('promociones')->insertGetId($valores);
            }

            if (array_key_exists('variante_ids', $datos) && is_array($datos['variante_ids']) && $datos['variante_ids'] !== []) {
                $varianteIds = DB::table('variantes_producto')->whereIn('id', array_map('intval', $datos['variante_ids']))->pluck('id')->all();
                DB::table('promociones_variantes')->where('promocion_id', $promoId)->delete();
                foreach ($varianteIds as $vid) {
                    DB::table('promociones_variantes')->insert([
                        'promocion_id' => $promoId,
                        'variante_id' => (int) $vid,
                    ]);
                }
            } elseif ($id === null) {
                $varianteIds = DB::table('variantes_producto')->where('activa', 1)->pluck('id')->all();
                foreach ($varianteIds as $vid) {
                    DB::table('promociones_variantes')->insert([
                        'promocion_id' => $promoId,
                        'variante_id' => (int) $vid,
                    ]);
                }
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                $id !== null ? 'catalogo.promocion_actualizada' : 'catalogo.promocion_creada',
                'promociones',
                $promoId,
                ['codigo' => $codigo, 'descuento_pct' => $descuentoPct, 'activa' => $activa],
            );

            return [
                'id' => $promoId,
                'message' => $id !== null ? 'Promocion actualizada correctamente.' : 'Promoción creada correctamente.',
            ];
        });
    }

    /**
     * Activa, desactiva o archiva una promoción existente sin sobrescribir sus variantes.
     *
     * @return array{id: int, activa: bool, message: string}
     */
    public function cambiarEstadoPromocion(int $promocionId, ?bool $activa, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CatalogoAdministrar), 403);

        $promo = DB::table('promociones')->where('id', $promocionId)->first(['id', 'codigo', 'activa']);
        abort_unless($promo !== null, 404, 'Promoción no encontrada.');

        $nuevoEstado = $activa ?? ! (bool) $promo->activa;
        DB::table('promociones')->where('id', $promocionId)->update(['activa' => $nuevoEstado ? 1 : 0]);

        $this->auditoria->registrar($actor->usuarioId, 'catalogo.promocion_estado', 'promociones', $promocionId, [
            'codigo' => (string) $promo->codigo,
            'activa' => $nuevoEstado,
        ]);

        return [
            'id' => $promocionId,
            'activa' => $nuevoEstado,
            'message' => $nuevoEstado ? 'Promoción activada correctamente.' : 'Promoción desactivada correctamente.',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function opcionesMetodosPago(bool $niubizDisponible = true): array
    {
        return [
            ['code' => 'Pago en efectivo', 'label' => 'Pago en efectivo', 'available' => true, 'online' => false],
            ['code' => 'Tarjeta al recoger', 'label' => 'POS físico al recoger', 'available' => true, 'online' => false],
            ['code' => 'Tarjeta al repartidor', 'label' => 'POS / Yape / Plin contraentrega', 'available' => true, 'online' => false],
            ['code' => 'Efectivo con vuelto', 'label' => 'Efectivo con vuelto exacto', 'available' => true, 'online' => false],
            ['code' => 'Niubiz', 'label' => 'Tarjeta en línea (Niubiz)', 'available' => $niubizDisponible, 'online' => true],
        ];
    }

    public function resolverImagenPublica(string $url, string $nombreProducto): string
    {
        if ($url === '') {
            return $this->imagenPorDefecto($nombreProducto);
        }
        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            return $url;
        }

        $relativo = ltrim($url, '/');
        if (is_file(public_path($relativo))) {
            return '/'.$relativo;
        }

        if (str_starts_with($relativo, 'uploads/')) {
            $uploadBase = rtrim((string) config('desego.upload_path', public_path('uploads')), '/\\');
            $subRuta = substr($relativo, strlen('uploads/'));
            if (is_file($uploadBase.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $subRuta))) {
                return '/'.$relativo;
            }
        }

        return $this->imagenPorDefecto($nombreProducto);
    }

    public function imagenPorDefecto(string $nombre): string
    {
        $plato = Str::slug($nombre);

        return match (true) {
            $plato === 'arroz-con-pato' => '/images/menu/arroz-con-pato.png',
            $plato === 'choritos-a-la-chalaca' => '/images/menu/choritos-a-la-chalaca.png',
            $plato === 'ronda-marina' => '/images/menu/ronda-marina.png',
            in_array($plato, ['chicharron-de-calamar', 'chicharron-de-pota'], true) => '/images/menu/chicharron-de-calamar.webp',
            $plato === 'chicharron-de-langostinos' => '/images/menu/chicharron-de-langostinos.webp',
            $plato === 'maracuya' => '/images/menu/maracuya.webp',
            str_starts_with($plato, 'spaghetti') || str_starts_with($plato, 'tallarin') => '/images/menu/spaghetti-de-mariscos.webp',
            in_array($plato, ['artesanales', 'heineken', 'corona', 'flying-fish'], true) => '/images/menu/cervezas-artesanales.png',
            str_starts_with($plato, 'causa') => '/assets/images/dish_causa_marina.jpg',
            str_starts_with($plato, 'tiradito') => '/assets/images/dish_tiradito.jpg',
            str_starts_with($plato, 'leche-') => '/assets/images/dish_leche_tigre.jpg',
            str_starts_with($plato, 'ceviche-mixto') => '/assets/images/dish_ceviche_mixto.jpg',
            str_starts_with($plato, 'ceviche-clasico') => '/assets/images/dish_ceviche_clasico.jpg',
            str_starts_with($plato, 'chicharron') || str_starts_with($plato, 'jalea') || $plato === 'yucas-fritas' => '/assets/images/dish_jalea_mixta.jpg',
            str_contains($plato, 'arroz') || str_contains($plato, 'chaufa') => '/assets/images/dish_arroz_mariscos.jpg',
            str_starts_with($plato, 'chicha') || $plato === 'bebidas-refrescantes' => '/assets/images/drink_chicha_morada.jpg',
            str_starts_with($plato, 'parihuela') || str_starts_with($plato, 'chilcano') || str_starts_with($plato, 'sudado') => '/assets/images/dish_chupe_langostinos.jpg',
            default => '/images/menu/food_ceviche.jpg',
        };
    }

    /**
     * @param  array<int, mixed>  $grupos
     */
    /**
     * @return list<array<string, mixed>>
     */
    private function gruposOpcionesVariante(int $varianteId, bool $soloActivas): array
    {
        $filas = DB::table('variantes_opciones as vo')
            ->join('opciones_producto as o', 'o.id', '=', 'vo.opcion_id')
            ->leftJoin('grupos_opciones_producto as g', 'g.id', '=', 'vo.grupo_id')
            ->where('vo.variante_id', $varianteId)
            ->when($soloActivas, static fn ($query) => $query->where('o.activa', 1))
            ->orderBy('vo.id')
            ->get(['vo.cantidad_min', 'vo.cantidad_max', 'vo.grupo_id', 'g.nombre as grupo_nombre', 'g.obligatorio', 'g.max_selecciones', 'o.id', 'o.nombre', 'o.precio_extra', 'o.activa']);

        $grupos = [];
        foreach ($filas as $fila) {
            $clave = $fila->grupo_id !== null ? 'grupo-'.$fila->grupo_id : ((int) $fila->cantidad_min > 0 ? 'legacy-'.$fila->id : 'legacy-opcionales');
            if (! isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'id' => $clave,
                    'name' => $fila->grupo_nombre ?? 'Opciones y complementos',
                    'is_required' => $fila->grupo_id !== null ? (bool) $fila->obligatorio : (int) $fila->cantidad_min > 0,
                    'max_selections' => $fila->grupo_id !== null ? (int) $fila->max_selecciones : ($clave === 'legacy-opcionales' ? $filas->count() : 1),
                    'options' => [],
                ];
            }
            $grupos[$clave]['options'][] = [
                'id' => (int) $fila->id,
                'name' => (string) $fila->nombre,
                'price_delta' => (float) $fila->precio_extra,
                'is_available' => (bool) $fila->activa,
            ];
        }

        return array_values($grupos);
    }

    private function sincronizarOpcionesVariante(int $varianteId, array $grupos): void
    {
        $opcionesAnteriores = DB::table('variantes_opciones')->where('variante_id', $varianteId)->pluck('opcion_id')->map(static fn ($id): int => (int) $id)->all();
        DB::table('variantes_opciones')->where('variante_id', $varianteId)->delete();
        DB::table('grupos_opciones_producto')->where('variante_id', $varianteId)->delete();

        foreach ($grupos as $grupo) {
            if (! is_array($grupo) || empty($grupo['options']) || ! is_array($grupo['options'])) {
                continue;
            }
            $obligatorio = ! empty($grupo['is_required']);
            $maxGrupo = max(1, (int) ($grupo['max_selections'] ?? 1));
            $grupoId = DB::table('grupos_opciones_producto')->insertGetId([
                'variante_id' => $varianteId,
                'nombre' => mb_substr(trim((string) ($grupo['name'] ?? 'Opciones y complementos')) ?: 'Opciones y complementos', 0, 160),
                'obligatorio' => $obligatorio,
                'max_selecciones' => $maxGrupo,
            ]);

            foreach ($grupo['options'] as $op) {
                if (! is_array($op)) {
                    continue;
                }
                $nombreOp = trim((string) ($op['name'] ?? ''));
                if ($nombreOp === '') {
                    continue;
                }
                $precioExtra = max(0.0, round((float) ($op['price_delta'] ?? 0), 2));
                $activaOp = ($op['is_available'] ?? true) !== false;

                $opcionAnteriorId = (int) ($op['id'] ?? 0);
                $existente = in_array($opcionAnteriorId, $opcionesAnteriores, true)
                    ? DB::table('opciones_producto')->where('id', $opcionAnteriorId)->first()
                    : null;
                if ($existente !== null && $existente->nombre === $nombreOp && (float) $existente->precio_extra === $precioExtra && (bool) $existente->activa === $activaOp) {
                    $opcionId = (int) $existente->id;
                } else {
                    $opcionId = (int) DB::table('opciones_producto')->insertGetId([
                        'nombre' => $nombreOp,
                        'precio_extra' => ApiRespuesta::monto($precioExtra),
                        'activa' => $activaOp ? 1 : 0,
                    ]);
                }

                DB::table('variantes_opciones')->updateOrInsert(
                    ['variante_id' => $varianteId, 'opcion_id' => $opcionId],
                    ['cantidad_min' => 0, 'cantidad_max' => 1, 'grupo_id' => $grupoId],
                );
            }
        }
    }
}
