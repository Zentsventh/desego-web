<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Catalogo\CatalogoService;
use App\Services\Compartido\IdentidadService;
use App\Services\Identidad\CuentaClienteService;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Reservas\DisponibilidadReservaService;
use App\Services\Reservas\ReservaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

class StoreController extends Controller
{
    public function index(
        Request $request,
        CatalogoService $catalogo,
        IdentidadService $identidad,
    ): Response {
        $datosCatalogo = $catalogo->catalogoPublico('web');
        $actor = $identidad->actor($request);

        if ($actor !== null && $actor->clienteId !== null) {
            $cuenta = app(CuentaClienteService::class)->datos();
            $datosCatalogo['customer_profile'] = [
                'id' => $actor->clienteId,
                'name' => $cuenta['customer']['full_name'],
                'email' => $cuenta['customer']['email'],
                'phone' => $cuenta['customer']['phone'],
                'preferred_payment' => $cuenta['preferences']['preferred_payment'],
                'saved_payment_methods' => $cuenta['payment_methods'],
            ];
            $datosCatalogo['customer_addresses'] = $cuenta['addresses'];
            $datosCatalogo['favorite_ids'] = $cuenta['favorite_ids'] ?? [];
        }

        return Inertia::render('Restaurant/Store', [
            'catalog' => $datosCatalogo,
            'lastOrder' => $this->ultimoPedido($request, $actor?->clienteId),
            'canonicalUrl' => $request->url(),
        ]);
    }

    public function checkout(
        Request $request,
        PedidoService $pedidos,
        PagoService $pagos,
        IdentidadService $identidad,
    ): BaseResponse {
        $preferencia = trim((string) $request->input('payment_preference', ''));
        $usaNiubiz = in_array($preferencia, [
            'Niubiz',
            'Pago con tarjeta en el app o web con Niubiz',
            'Pago con tarjeta en el app o web con NIubiz',
        ], true);

        if ($usaNiubiz) {
            abort_unless($pagos->disponiblePasarela(), 503, 'El pago en línea no está disponible.');
        }

        $actor = $identidad->actor($request);
        $clave = trim((string) ($request->input('checkout_key') ?: $request->header('Idempotency-Key') ?: Str::uuid()));
        $entradaNormalizada = $pedidos->normalizarEntradaTienda($request->all());
        $resultado = $pedidos->crearPedidoMulticanal($entradaNormalizada, $clave, $actor);

        if ($actor?->clienteId === null) {
            $request->session()->push('platform_orders', (int) $resultado['order_id']);
        }

        if ($usaNiubiz) {
            return app(OrderPaymentController::class)->start($request, (int) $resultado['order_id'], $pedidos, $pagos, $identidad);
        }

        return back()
            ->with('result', ['type' => 'order', ...$resultado])
            ->with('success', 'Tu pedido ya está en nuestro restaurante.');
    }

    public function quote(Request $request, PedidoService $pedidos, IdentidadService $identidad): RedirectResponse
    {
        $cotizacion = $pedidos->cotizar($pedidos->normalizarEntradaTienda($request->all()), $identidad->actor($request)?->clienteId);

        return back()->with('result', [
            'type' => 'quote',
            'quote' => [
                ...$cotizacion,
                'discount' => (float) $cotizacion['descuento'],
                'discount_total' => (float) $cotizacion['descuento'],
                'delivery' => ['delivery_fee' => (float) $cotizacion['delivery_fee']],
            ],
        ]);
    }

    public function reserve(
        Request $request,
        ReservaService $reservas,
        IdentidadService $identidad,
    ): RedirectResponse {
        $actor = $identidad->actor($request);
        $reserva = $reservas->crearRetencion($request->all(), $actor);
        $token = bin2hex(random_bytes(32));
        $request->session()->put('reservas_retenciones.'.$token, $reserva['id']);

        return back()
            ->with('result', ['type' => 'reservation', 'hold_token' => $token, ...$reserva])
            ->with('success', 'Recibimos tu solicitud de reserva.');
    }

    public function availability(Request $request, DisponibilidadReservaService $disponibilidad): JsonResponse
    {
        $datos = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'people' => ['nullable', 'integer', 'min:1', 'max:40'],
        ]);

        return response()
            ->json($disponibilidad->availability($datos['date'], $datos['time'] ?? null, (int) ($datos['people'] ?? 2)))
            ->header('Cache-Control', 'no-store');
    }

    public function sitemap(Request $request): HttpResponse
    {
        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $today = now('America/Lima')->format('Y-m-d');
        $urls = [
            ['loc' => $base.'/', 'priority' => '1.0', 'changefreq' => 'daily'],
            ['loc' => $base.'/carta', 'priority' => '0.9', 'changefreq' => 'weekly'],
            ['loc' => $base.'/nuestra-esencia', 'priority' => '0.7', 'changefreq' => 'monthly'],
            ['loc' => $base.'/reservar', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => $base.'/ubicacion', 'priority' => '0.8', 'changefreq' => 'monthly'],
            ['loc' => $base.'/ingresar', 'priority' => '0.6', 'changefreq' => 'monthly'],
            ['loc' => $base.'/registro', 'priority' => '0.6', 'changefreq' => 'monthly'],
        ];

        $categories = DB::table('categorias_producto')->where('activa', 1)->get(['nombre']);
        foreach ($categories as $category) {
            $urls[] = [
                'loc' => $base.'/?categoria='.urlencode((string) $category->nombre),
                'priority' => '0.8',
                'changefreq' => 'weekly',
            ];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.htmlspecialchars($url['loc'], ENT_XML1, 'UTF-8')."</loc>\n";
            $xml .= '    <lastmod>'.$today."</lastmod>\n";
            $xml .= '    <changefreq>'.$url['changefreq']."</changefreq>\n";
            $xml .= '    <priority>'.$url['priority']."</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= "</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * @return ?array<string, mixed>
     */
    private function ultimoPedido(Request $request, ?int $clienteId): ?array
    {
        $consulta = DB::table('pedidos');
        if ($clienteId !== null) {
            $consulta->where('cliente_id', $clienteId);
        } else {
            $ids = array_values(array_filter(array_map('intval', (array) $request->session()->get('platform_orders', []))));
            if ($ids === []) {
                return null;
            }
            $consulta->whereIn('id', $ids);
        }

        $pedido = $consulta->orderByDesc('id')->first();
        if ($pedido === null) {
            return null;
        }

        return [
            'id' => (int) $pedido->id,
            'order_number' => PedidoService::formatearNumero((int) $pedido->id),
            'status' => (string) $pedido->estado,
            'order_type' => (string) $pedido->modalidad,
        ];
    }
}
