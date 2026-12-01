<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Compartido\IdentidadService;
use App\Services\Pagos\NiubizBillingData;
use App\Services\Pagos\PagoService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Domain\MedioPago;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse;

class DiningPaymentController extends Controller
{
    public function start(
        Request $request,
        SalonService $salon,
        PagoService $pagos,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless($pagos->disponiblePasarela(), 503, 'El pago en línea con Niubiz no está disponible.');

        $entrada = $request->validate([
            ...NiubizBillingData::validationRules(),
            'scope' => ['sometimes', 'string', 'in:mine,all'],
        ]);

        $token = (string) $request->header('X-Dining-Token', '');
        $estado = $salon->estadoSesionPorToken($token);
        $cuentaId = (int) ($estado['cuenta']['id'] ?? 0);
        abort_unless($cuentaId > 0, 409, 'La mesa no cuenta con una sesión activa para cobro.');

        $alcance = (string) ($entrada['scope'] ?? 'all');
        $saldoCuenta = (float) ($estado['totales']['saldo_exigible'] ?? 0);
        $miConsumo = (float) ($estado['mi_consumo'] ?? 0);

        if ($alcance === 'mine') {
            abort_if($miConsumo <= 0.009, 422, 'No tienes consumos propios pendientes de pago en esta mesa.');
            $montoSolicitado = number_format(min($miConsumo, $saldoCuenta), 2, '.', '');
        } else {
            $montoSolicitado = null;
        }

        $clave = (string) ($request->header('Idempotency-Key') ?: Str::uuid());
        $pago = $pagos->iniciarPagoCuenta(
            $cuentaId,
            MedioPago::TarjetaNiubiz,
            $clave,
            null,
            $identidad->actor($request),
            $montoSolicitado,
        );
        $request->session()->put(
            NiubizBillingData::sessionKey((int) $pago['intento_id']),
            NiubizBillingData::normalize($entrada),
        );

        $url = URL::temporarySignedRoute('dining.payment.checkout', now()->addMinutes(15), [
            'attempt' => $pago['intento_id'],
        ]);

        return response()->json([
            'ok' => true,
            'checkout_url' => $url,
            'pago_id' => $pago['pago_id'],
            'intento_id' => $pago['intento_id'],
        ]);
    }

    public function checkout(Request $request, string $attempt, PagoService $pagos): View|RedirectResponse
    {
        abort_unless(ctype_digit($attempt), 404);
        $intentoId = (int) $attempt;
        $sessionKey = NiubizBillingData::sessionKey($intentoId);
        $formAction = URL::temporarySignedRoute('dining.payment.checkout', now()->addMinutes(15), ['attempt' => $intentoId]);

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
            'dining.payment.return',
            (string) $request->ip(),
            false,
            $facturacion,
        );
        $request->session()->forget($sessionKey);
        $datos['attempt']->amount_cents = (int) round((float) $datos['attempt']->monto_solicitado * 100);
        $datos['attempt']->purchase_number = $datos['attempt']->referencia;

        return view('desego.dining-payment', $datos);
    }

    public function complete(Request $request, string $attempt, PagoService $pagos): View
    {
        abort_unless(ctype_digit($attempt), 404);
        $token = (string) $request->input('transactionToken', '');
        abort_if($token === '', 422, 'Falta el token de transacción de Niubiz.');

        $resultado = $pagos->completarIntentoPasarela((int) $attempt, $token);

        return view('desego.dining-payment-result', [
            'paid' => (bool) ($resultado['paid'] ?? false),
            'message' => (string) ($resultado['message'] ?? 'Operación procesada.'),
        ]);
    }
}
