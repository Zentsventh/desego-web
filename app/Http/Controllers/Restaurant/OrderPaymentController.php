<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Compartido\IdentidadService;
use App\Services\Pagos\NiubizBillingData;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Support\Desego\Domain\EstadoIntentoPasarela;
use App\Support\Desego\Domain\MedioPago;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class OrderPaymentController extends Controller
{
    public function start(
        Request $request,
        int $id,
        PedidoService $pedidos,
        PagoService $pagos,
        IdentidadService $identidad,
    ): Response {
        $actor = $identidad->actor($request);
        $detalle = $pedidos->obtenerDetalleAutorizado(
            $id,
            $actor,
            null,
            (array) $request->session()->get('platform_orders', []),
        );

        abort_unless($pagos->disponiblePasarela(), 503, 'El pago en línea no está disponible.');

        $intentoPendiente = DB::table('pagos as p')
            ->join('intentos_pasarela as ip', 'ip.pago_id', '=', 'p.id')
            ->where('p.pedido_id', $id)
            ->where('p.cuenta_id', (int) $detalle['cuenta_id'])
            ->where('p.medio', MedioPago::TarjetaNiubiz->value)
            ->where('p.estado', 'pendiente')
            ->where('ip.proveedor', 'niubiz')
            ->where('ip.estado', EstadoIntentoPasarela::Pendiente->value)
            ->orderByDesc('ip.id')
            ->select(['p.clave_idempotencia', 'ip.id as intento_id'])
            ->first();

        if ($intentoPendiente !== null) {
            $clave = (string) $intentoPendiente->clave_idempotencia;
            $intentoId = (int) $intentoPendiente->intento_id;
        } else {
            $clave = $request->session()->get('pagos_pedido.'.$id);
            if (is_string($clave) && $clave !== '') {
                $intentoRechazado = DB::table('pagos as p')
                    ->join('intentos_pasarela as ip', 'ip.pago_id', '=', 'p.id')
                    ->where('p.clave_idempotencia', $clave)
                    ->where('ip.estado', EstadoIntentoPasarela::Rechazado->value)
                    ->exists();
                if ($intentoRechazado) {
                    $clave = '';
                }
            }
            if (! is_string($clave) || $clave === '') {
                $clave = (string) Str::uuid();
            }

            $pago = $pagos->iniciarPagoCuenta((int) $detalle['cuenta_id'], MedioPago::TarjetaNiubiz, $clave, $id, $actor);
            $intentoId = (int) $pago['intento_id'];
        }

        $request->session()->put('pagos_pedido.'.$id, $clave);
        $url = URL::temporarySignedRoute('customer.payment.checkout', now()->addMinutes(15), ['attempt' => $intentoId]);

        return $request->expectsJson()
            ? response()->json(['checkout_url' => $url])
            : ($request->header('X-Inertia') ? Inertia::location($url) : redirect()->to($url));
    }

    public function checkout(Request $request, string $attempt, PagoService $pagos): View|RedirectResponse
    {
        abort_unless(ctype_digit($attempt), 404);
        $intentoId = (int) $attempt;
        $sessionKey = NiubizBillingData::sessionKey($intentoId);
        $formAction = URL::temporarySignedRoute('customer.payment.checkout', now()->addMinutes(15), ['attempt' => $intentoId]);

        if ($request->isMethod('post')) {
            $facturacion = $request->validate(NiubizBillingData::validationRules());
            $request->session()->put($sessionKey, NiubizBillingData::normalize($facturacion));

            return redirect()->to($formAction);
        }

        $facturacion = $request->session()->get($sessionKey);
        if (! is_array($facturacion)) {
            return view('desego.niubiz-billing', [
                'formAction' => $formAction,
                'billingDefaults' => $pagos->datosFacturacionPredeterminados($intentoId),
            ]);
        }

        $datos = $pagos->datosCheckout(
            $intentoId,
            'customer.payment.return',
            (string) $request->ip(),
            false,
            $facturacion,
        );
        $request->session()->forget($sessionKey);
        $datos['attempt']->amount_cents = (int) round((float) $datos['attempt']->monto_solicitado * 100);
        $datos['attempt']->purchase_number = $datos['attempt']->referencia;

        return view('desego.order-payment', $datos);
    }

    public function complete(Request $request, string $attempt, PagoService $pagos): View
    {
        $data = $request->validate(['transactionToken' => ['required', 'string', 'max:200']]);
        abort_unless(ctype_digit($attempt), 404);

        $resultado = $pagos->completarIntentoPasarela((int) $attempt, $data['transactionToken']);
        if (($resultado['estado'] ?? '') === 'rechazado') {
            $pedidoId = DB::table('pagos')->where('id', $resultado['pago_id'])->value('pedido_id');
            $request->session()->forget('pagos_pedido.'.$pedidoId);
        }

        return $this->renderResultado($attempt, $resultado);
    }

    public function status(Request $request, string $attempt, PagoService $pagos): View
    {
        abort_unless(ctype_digit($attempt), 404);
        $resultado = $pagos->consultarEstadoIntento((int) $attempt);
        if (($resultado['estado'] ?? '') === 'rechazado') {
            $pedidoId = DB::table('pagos')->where('id', $resultado['pago_id'] ?? 0)->value('pedido_id');
            if ($pedidoId !== null) {
                $request->session()->forget('pagos_pedido.'.$pedidoId);
            }
        }

        return $this->renderResultado($attempt, $resultado);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function renderResultado(string $attempt, array $result): View
    {
        $intento = DB::table('intentos_pasarela')->where('id', (int) $attempt)->first();
        abort_unless($intento !== null, 404);

        $receipt = (object) [
            'purchase_number' => $intento->referencia,
            'amount_cents' => (int) round((float) $intento->monto_solicitado * 100),
            'provider_reference' => $intento->referencia,
            'updated_at' => $intento->confirmado_en ?? $intento->creado_en,
            'status' => match ($result['estado'] ?? '') {
                'aprobado' => 'authorized',
                'rechazado' => 'declined',
                default => 'unknown',
            },
        ];

        $statusUrl = $receipt->status === 'unknown'
            ? URL::temporarySignedRoute('customer.payment.status', now()->addDay(), ['attempt' => $attempt])
            : null;

        return view('desego.order-payment-result', [...$result, 'receipt' => $receipt, 'statusUrl' => $statusUrl]);
    }
}
