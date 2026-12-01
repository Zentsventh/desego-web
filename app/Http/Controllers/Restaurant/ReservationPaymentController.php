<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Pagos\NiubizBillingData;
use App\Services\Pagos\PagoService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\Domain\EstadoIntentoPasarela;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse;

class ReservationPaymentController extends Controller
{
    public function start(Request $request, PagoService $pagos): JsonResponse
    {
        $data = $request->validate(['hold_token' => ['required', 'string', 'max:64']]);
        $reservaId = $request->session()->get('reservas_retenciones.'.$data['hold_token']);
        abort_unless(is_numeric($reservaId), 404, 'Retención no encontrada.');
        abort_unless($pagos->disponiblePasarela(), 503, 'El pago en línea no está disponible en este momento.');

        $claveSesion = $request->session()->get('reservas_pagos.'.$data['hold_token']);
        if (! is_string($claveSesion) || $claveSesion === '') {
            $claveSesion = 'reserva:'.$data['hold_token'];
        }

        $ultimoIntentoRechazado = DB::table('pagos as p')
            ->join('intentos_pasarela as ip', 'ip.pago_id', '=', 'p.id')
            ->where('p.reserva_id', (int) $reservaId)
            ->where('p.clave_idempotencia', $claveSesion)
            ->where('ip.estado', EstadoIntentoPasarela::Rechazado->value)
            ->exists();

        if ($ultimoIntentoRechazado) {
            $claveSesion = 'reserva:'.$data['hold_token'].':'.Str::random(10);
        }

        $request->session()->put('reservas_pagos.'.$data['hold_token'], $claveSesion);
        $pago = $pagos->iniciarPagoReserva((int) $reservaId, $claveSesion);

        return response()->json(['ok' => true, ...$pago]);
    }

    public function checkout(Request $request, string $attempt, PagoService $pagos): View|RedirectResponse
    {
        abort_unless(ctype_digit($attempt), 404);
        $intentoId = (int) $attempt;
        $sessionKey = NiubizBillingData::sessionKey($intentoId);
        $formAction = URL::temporarySignedRoute(
            'reservation.payment.checkout',
            now()->addMinutes(15),
            ['attempt' => $intentoId],
            false,
        );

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
            'reservation.payment.return',
            (string) $request->ip(),
            true,
            $facturacion,
        );
        $request->session()->forget($sessionKey);
        $datos['attempt']->amount_cents = (int) round((float) $datos['attempt']->monto_solicitado * 100);
        $datos['attempt']->purchase_number = $datos['attempt']->referencia;

        return view('desego.reservation-payment', $datos);
    }

    public function complete(Request $request, string $attempt, PagoService $pagos, ReservaService $reservas): View
    {
        $transactionToken = $request->input('transactionToken', $request->input('transactionCode'));
        if (! is_string($transactionToken) || $transactionToken === '') {
            return view('desego.reservation-payment-result', [
                'result' => [
                    'paid' => false,
                    'message' => 'Niubiz no devolvió un resultado de pago. La reserva no fue confirmada.',
                    'reservation' => null,
                ],
            ]);
        }

        abort_unless(ctype_digit($attempt), 404);
        $result = $pagos->completarIntentoPasarela((int) $attempt, $transactionToken);
        $reservaId = DB::table('pagos')
            ->join('intentos_pasarela', 'intentos_pasarela.pago_id', '=', 'pagos.id')
            ->where('intentos_pasarela.id', (int) $attempt)
            ->value('pagos.reserva_id');

        $result['reservation'] = $reservaId !== null ? $reservas->obtenerDetalle((int) $reservaId) : null;

        return view('desego.reservation-payment-result', ['result' => $result]);
    }

    public function confirmWithoutAdvance(Request $request, ReservaService $reservas): JsonResponse
    {
        $data = $request->validate(['hold_token' => ['required', 'string', 'max:64']]);
        $reservaId = $request->session()->get('reservas_retenciones.'.$data['hold_token']);
        abort_unless(is_numeric($reservaId), 404, 'Retención no encontrada.');

        $reserva = $reservas->confirmarReserva((int) $reservaId);

        return response()->json(['ok' => true, 'reservation' => $reserva]);
    }
}
