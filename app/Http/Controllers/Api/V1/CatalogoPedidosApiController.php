<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Catalogo\CatalogoService;
use App\Services\Cocina\CocinaService;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\IdentidadService;
use App\Services\Pedidos\PedidoService;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CatalogoPedidosApiController extends Controller
{
    public function productos(Request $request, CatalogoService $catalogo): JsonResponse
    {
        $canal = (string) $request->query('canal', 'web');
        $pagina = max(1, (int) $request->query('page', 1));
        $porPagina = min(100, max(1, (int) $request->query('per_page', 60)));
        $categoriaFiltro = trim((string) $request->query('categoria', ''));

        $datos = $catalogo->catalogoPublico($canal);
        $todos = array_values(array_filter(
            $datos['products'],
            static fn (array $p): bool => $categoriaFiltro === '' || mb_strtolower((string) $p['category']) === mb_strtolower($categoriaFiltro),
        ));

        $formateados = array_map(static function (array $product): array {
            $product['id'] = (string) $product['id'];
            $product['product_id'] = (string) $product['product_id'];
            $product['category_id'] = (string) $product['category_id'];
            foreach ($product['option_groups'] as &$group) {
                foreach ($group['options'] as &$option) {
                    $option->id = (string) $option->id;
                }
                unset($option);
            }
            unset($group);

            return $product;
        }, $todos);

        $offset = ($pagina - 1) * $porPagina;
        $paginaItems = array_slice($formateados, $offset, $porPagina);
        $hayMas = count($formateados) > ($offset + $porPagina);

        $categorias = collect($datos['categories'])->map(static function (object $c): array {
            return ['id' => (string) $c->id, 'name' => (string) $c->name];
        })->values()->all();

        $zonas = collect($datos['delivery_zones'])->map(static function (object $z): array {
            return ['id' => (string) $z->id, 'name' => (string) $z->name, 'delivery_fee' => ApiRespuesta::monto((string) $z->delivery_fee)];
        })->values()->all();

        return ApiRespuesta::paginada($paginaItems, $pagina, $porPagina, $hayMas, [
            'products' => $paginaItems,
            'categories' => $categorias,
            'delivery_zones' => $zonas,
            'promotions' => $datos['promotions'],
            'business_hours' => $datos['business_hours'],
            'is_open_now' => $datos['is_open_now'],
            'niubiz_available' => $datos['niubiz_available'],
        ]);
    }

    public function detalleProducto(string $id, Request $request, CatalogoService $catalogo): JsonResponse
    {
        abort_unless(ctype_digit($id), 404);
        $canal = (string) $request->query('canal', 'web');
        $datos = $catalogo->catalogoPublico($canal);

        foreach ($datos['products'] as $prod) {
            if ((int) $prod['id'] === (int) $id || (int) $prod['product_id'] === (int) $id) {
                $prod['id'] = (string) $prod['id'];
                $prod['product_id'] = (string) $prod['product_id'];
                $prod['category_id'] = (string) $prod['category_id'];

                return ApiRespuesta::ok(['producto' => $prod]);
            }
        }

        abort(404, 'El producto solicitado no existe o no se encuentra publicado.');
    }

    public function cotizar(Request $request, PedidoService $pedidos, IdentidadService $identidad): JsonResponse
    {
        $cotizacion = $pedidos->cotizar($request->all(), $identidad->actor($request)?->clienteId);
        $cotizacion['items'] = array_map(static function (array $item): array {
            $item['variante_id'] = (string) $item['variante_id'];
            foreach ($item['opciones'] as &$op) {
                $op['opcion_id'] = (string) $op['opcion_id'];
            }
            unset($op);

            return $item;
        }, $cotizacion['items']);

        return ApiRespuesta::ok($cotizacion);
    }

    public function crearPedido(
        Request $request,
        PedidoService $pedidos,
        IdentidadService $identidad,
    ): JsonResponse {
        $clave = trim((string) $request->header('Idempotency-Key', ''));
        if ($clave === '' || mb_strlen($clave) > 130) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Envía una clave de idempotencia válida (1 a 130 caracteres) en el encabezado Idempotency-Key.']);
        }

        $actor = $identidad->actor($request);
        if ($actor !== null) {
            abort_unless(
                $actor->puede(Permiso::PedidoCrear) || $actor->puede(Permiso::ComandaCrear),
                403,
                'No tienes permiso para registrar pedidos.',
            );
        }

        $entrada = $request->all();
        $tokenMesa = trim((string) $request->header('X-Dining-Token', ''));
        if ($tokenMesa !== '') {
            $entrada['_token_mesa'] = $tokenMesa;
        }

        $pedido = $pedidos->crearPedidoMulticanal($entrada, $clave, $actor);

        return ApiRespuesta::ok([
            'id' => (string) $pedido['id'],
            'codigo' => $pedido['order_number'],
            'cuenta_id' => (string) $pedido['cuenta_id'],
            'estado' => $pedido['estado'],
            'subtotal' => $pedido['subtotal'],
            'delivery_fee' => $pedido['delivery_fee'],
            'total' => $pedido['total'],
            'moneda' => 'PEN',
        ], 201);
    }

    public function listarPedidos(
        Request $request,
        IdentidadService $identidad,
        PedidoService $pedidos,
    ): JsonResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401, 'Debes iniciar sesión para consultar tus pedidos.');

        $pagina = max(1, (int) $request->query('page', 1));
        $porPagina = min(50, max(5, (int) $request->query('per_page', 15)));

        $consulta = DB::table('pedidos')->orderByDesc('id');
        if ($actor->clienteId !== null && ! $actor->esPersonal()) {
            $consulta->where('cliente_id', $actor->clienteId);
        } else {
            abort_unless($actor->puede(Permiso::PedidoVer), 403);
            if ($request->filled('estado')) {
                $consulta->where('estado', (string) $request->query('estado'));
            }
        }

        $filas = $consulta->offset(($pagina - 1) * $porPagina)->limit($porPagina + 1)->pluck('id')->all();
        $hayMas = count($filas) > $porPagina;
        $ids = array_slice($filas, 0, $porPagina);

        $items = array_map(
            fn ($pid): array => $pedidos->obtenerDetalleAutorizado((int) $pid, $actor),
            $ids,
        );

        return ApiRespuesta::paginada($items, $pagina, $porPagina, $hayMas);
    }

    public function detallePedido(
        string $id,
        Request $request,
        PedidoService $pedidos,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        $tokenMesa = $request->header('X-Dining-Token');

        if ($actor === null && ($tokenMesa === null || trim($tokenMesa) === '')) {
            abort(401, 'Debes iniciar sesión para consultar el pedido.');
        }

        return ApiRespuesta::ok($pedidos->obtenerDetalleAutorizado((int) $id, $actor, $tokenMesa));
    }

    public function cancelarPedido(
        string $id,
        Request $request,
        PedidoService $pedidos,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $motivo = $request->input('motivo', $request->input('reason'));
        $resultado = $actor->esPersonal()
            ? $pedidos->cambiarEstadoPedido((int) $id, 'cancelado', $actor, is_string($motivo) ? $motivo : 'Cancelación autorizada')
            : $pedidos->cancelarPorCliente((int) $id, $actor, is_string($motivo) ? $motivo : null);

        return ApiRespuesta::ok([
            'id' => (string) $resultado['id'],
            'estado' => $resultado['estado'],
            'message' => $resultado['message'],
        ]);
    }

    public function preparacionesPedido(
        string $id,
        Request $request,
        CocinaService $cocina,
        PedidoService $pedidos,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        if ($actor->esPersonal()) {
            return ApiRespuesta::ok($cocina->preparacionesDePedido((int) $id, $actor));
        }

        $detalle = $pedidos->obtenerDetalleAutorizado((int) $id, $actor);
        $preparaciones = [];
        foreach ($detalle['items'] as $linea) {
            foreach ($linea['preparaciones'] as $prep) {
                $preparaciones[] = [
                    ...$prep,
                    'descripcion_snapshot' => $linea['descripcion_snapshot'],
                ];
            }
        }

        return ApiRespuesta::ok([
            'pedido_id' => (string) $id,
            'estado_pedido' => $detalle['estado'],
            'preparaciones' => $preparaciones,
        ]);
    }
}
