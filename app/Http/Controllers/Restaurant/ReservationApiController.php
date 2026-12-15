<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Compartido\IdentidadService;
use App\Services\Compartido\ParametrosNegocio;
use App\Services\Pagos\PagoService;
use App\Services\Reservas\DisponibilidadReservaService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\Domain\EstadoReserva;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class ReservationApiController extends Controller
{
    public function disponibilidad(Request $request, DisponibilidadReservaService $disponibilidad): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['nullable', 'date_format:H:i'],
            'people' => ['nullable', 'integer', 'min:1', 'max:40'],
        ]);

        return response()->json($disponibilidad->availability(
            $data['date'],
            $data['time'] ?? null,
            (int) ($data['people'] ?? 2),
        ))->header('Cache-Control', 'no-store');
    }

    public function cotizacion(
        Request $request,
        DisponibilidadReservaService $disponibilidad,
        ParametrosNegocio $parametros,
    ): JsonResponse {
        $data = $request->validate([
            'people' => ['required', 'integer', 'min:1', 'max:40'],
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'table_ids' => ['sometimes', 'nullable', 'array', 'min:1', 'max:20'],
            'table_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);

        $consulta = $disponibilidad->consultarApi($data['date'], $data['time'], (int) $data['people']);
        abort_unless($consulta['disponible'], 409, 'No hay mesas disponibles para el horario solicitado.');
        if (! empty($data['table_ids'])) {
            $mesas = collect($consulta['mesas'])->whereIn('id', array_map('strval', $data['table_ids']))->where('disponible', true);
            abort_unless($mesas->count() === count($data['table_ids']) && $mesas->sum('capacidad') >= (int) $data['people'], 422, 'Las mesas elegidas no están disponibles o no tienen capacidad suficiente.');
            $cantidad = $mesas->count();
        } else {
            $cantidad = count($consulta['combinacion_sugerida']);
        }
        $configuracion = $parametros->reservas();
        $anticipoUnitario = (float) $configuracion['anticipo_monto'];
        $totalAnticipo = round($cantidad * $anticipoUnitario, 2);

        return response()->json([
            'ok' => true,
            'advance_amount' => $totalAnticipo,
            'advance_per_table' => $anticipoUnitario,
            'tables_count' => $cantidad,
            'currency' => 'PEN',
            'estimated_duration_minutes' => $disponibilidad->duracionConsumo((int) $data['people']),
            'tolerance_minutes' => $configuracion['tolerancia_minutos'],
            'hold_duration_minutes' => $configuracion['retencion_minutos'],
            'policy' => [
                'advance_credit' => 'El anticipo de S/ '.number_format($anticipoUnitario, 2).' por mesa (total S/ '.number_format($totalAnticipo, 2).') se descontará automáticamente de tu consumo final.',
                'tolerance' => "Cuentas con {$configuracion['tolerancia_minutos']} minutos de tolerancia posterior a la hora reservada.",
                'cancellation' => "Cancelación disponible hasta {$configuracion['plazo_cancelacion_horas']} horas antes de la reserva.",
            ],
        ]);
    }

    public function verificarCliente(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'min:7', 'max:20'],
        ]);

        $phone = (string) preg_replace('/[^0-9]/', '', $data['phone']);
        if (strlen($phone) === 9 && str_starts_with($phone, '9')) {
            $phone = '51'.$phone;
        }
        abort_unless(strlen($phone) >= 10 && strlen($phone) <= 15, 422, 'Ingresa un número de teléfono válido con código de país.');
        $rateKey = 'otp_request:'.$phone.':'.$request->ip();

        if (RateLimiter::tooManyAttempts($rateKey, 4)) {
            $seconds = RateLimiter::availableIn($rateKey);

            return response()->json([
                'ok' => false,
                'message' => "Demasiados intentos. Espera {$seconds} segundos antes de solicitar otro código.",
            ], 429);
        }

        RateLimiter::hit($rateKey, 300);

        $otp = (string) random_int(100000, 999999);
        $expiresAt = CarbonImmutable::now('UTC')->addMinutes(10);

        Cache::put('desego:otp:'.$phone, [
            'hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => $expiresAt->toIso8601String(),
        ], $expiresAt);

        if (! app()->environment('testing', 'local')) {
            $token = trim((string) (config('services.whatsapp.token') ?: config('desego.integration_environment.DESEGO_WHATSAPP_TOKEN', '')));
            $endpoint = trim((string) config('services.whatsapp.verification_endpoint'));
            if ($token === '' || ! str_starts_with($endpoint, 'https://')) {
                Cache::forget('desego:otp:'.$phone);
                abort(503, 'La verificación telefónica no está disponible en este momento.');
            }

            try {
                $respuesta = Http::withToken($token)->acceptJson()->connectTimeout(2)->timeout(6)
                    ->post($endpoint, [
                        'messaging_product' => 'whatsapp',
                        'to' => $phone,
                        'type' => 'text',
                        'text' => ['body' => 'Tu código de verificación de DESEGO es '.$otp.'. Vence en 10 minutos.'],
                    ]);
                if (! $respuesta->successful()) {
                    Cache::forget('desego:otp:'.$phone);
                    abort(503, 'No fue posible enviar el código de verificación.');
                }
            } catch (Throwable $excepcion) {
                Cache::forget('desego:otp:'.$phone);
                report($excepcion);
                abort(503, 'No fue posible enviar el código de verificación.');
            }
        }

        return response()->json([
            'ok' => true,
            'message' => 'Código de verificación generado.',
            'expires_at' => $expiresAt->toIso8601String(),
            'debug_code' => app()->environment('testing', 'local') ? $otp : null,
        ]);
    }

    public function validarOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'code' => ['required', 'digits:6'],
        ]);

        $phone = (string) preg_replace('/[^0-9]/', '', $data['phone']);
        if (strlen($phone) === 9 && str_starts_with($phone, '9')) {
            $phone = '51'.$phone;
        }
        $claveCache = 'desego:otp:'.$phone;
        $registro = Cache::get($claveCache);

        if (! is_array($registro) || ! isset($registro['hash'], $registro['expires_at']) || CarbonImmutable::parse($registro['expires_at'])->isPast() || ! Hash::check($data['code'], (string) $registro['hash'])) {
            if (is_array($registro)) {
                $registro['attempts'] = ((int) ($registro['attempts'] ?? 0)) + 1;
                if ($registro['attempts'] >= 5) {
                    Cache::forget($claveCache);
                } else {
                    Cache::put($claveCache, $registro, CarbonImmutable::parse($registro['expires_at']));
                }
            }

            return response()->json([
                'ok' => false,
                'message' => 'Código de verificación incorrecto o expirado.',
            ], 422);
        }

        Cache::forget($claveCache);
        $request->session()->put('reservas_telefono_verificado', ['telefono' => $phone, 'expira_en' => now()->addMinutes(10)->toIso8601String()]);

        return response()->json([
            'ok' => true,
            'message' => 'Teléfono verificado correctamente.',
        ]);
    }

    public function crearBloqueo(
        Request $request,
        ReservaService $reservas,
        IdentidadService $identidad,
    ): JsonResponse {
        $actor = $identidad->actor($request);
        $this->validarOtpSiRequerido($request, $actor !== null);

        $reserva = $reservas->crearRetencion($request->all(), $actor);
        $token = bin2hex(random_bytes(32));
        $request->session()->put('reservas_retenciones.'.$token, $reserva['id']);

        return response()->json([
            'ok' => true,
            'hold_token' => $token,
            'advance_amount' => $reserva['advance_amount'],
            'tables' => array_column($reserva['tables'], 'label'),
            'guest_count' => $reserva['guest_count'],
            'date' => $request->input('date'),
            'time' => $request->input('time'),
            'expires_at' => $reserva['retencion_expira_en'],
            'expires_in_seconds' => $reserva['retencion_expira_en'] !== null
                ? max(0, CarbonImmutable::parse((string) $reserva['retencion_expira_en'], 'UTC')->getTimestamp() - now()->getTimestamp())
                : 0,
        ]);
    }

    public function iniciarPago(
        Request $request,
        ParametrosNegocio $parametros,
        PagoService $pagos,
    ): JsonResponse {
        $data = $request->validate([
            'hold_token' => ['required', 'string'],
            'payment_method' => ['nullable', 'string', 'in:niubiz,direct,yape,plin,tarjeta'],
        ]);

        $reservaId = $request->session()->get('reservas_retenciones.'.$data['hold_token']);
        abort_unless(is_numeric($reservaId), 404, 'Bloqueo de reserva no encontrado.');

        $reserva = DB::table('reservas')->where('id', (int) $reservaId)->first();
        abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

        if (
            $reserva->estado === EstadoReserva::Expirada->value
            || ($reserva->retencion_expira_en !== null && CarbonImmutable::parse((string) $reserva->retencion_expira_en, 'UTC')->lessThanOrEqualTo(now()->utc()))
        ) {
            return response()->json([
                'ok' => false,
                'message' => 'El tiempo para completar el pago de este anticipo ha expirado. Por favor, selecciona tu horario nuevamente.',
            ], 409);
        }

        $mesasBloqueadas = max(1, DB::table('bloqueos_mesa')
            ->where('reserva_id', (int) $reservaId)
            ->whereIn('estado', ['retenido', 'confirmado'])
            ->count());
        $montoAnticipo = round($mesasBloqueadas * (float) $parametros->reservas()['anticipo_monto'], 2);

        return response()->json([
            'ok' => true,
            'hold_token' => $data['hold_token'],
            'amount' => $montoAnticipo,
            'currency' => 'PEN',
            'merchant_name' => 'DESEGO CEVICHERÍA PERUANA',
            'direct_payment' => ! (bool) $reserva->anticipo_requerido,
            'niubiz_available' => $pagos->disponiblePasarela(),
            'checkout_ready' => true,
        ]);
    }

    public function detalle(string $codigo, Request $request, ReservaService $reservas, IdentidadService $identidad): JsonResponse
    {
        $id = $this->resolverReservaAutorizada($codigo, $request, $identidad);

        return response()->json([
            'ok' => true,
            ...$reservas->obtenerDetalle($id, $identidad->actor($request)),
        ]);
    }

    public function cancelar(string $codigo, Request $request, ReservaService $reservas, IdentidadService $identidad): JsonResponse
    {
        $id = $this->resolverReservaAutorizada($codigo, $request, $identidad);
        $actor = $identidad->actor($request);

        return response()->json([
            'ok' => true,
            ...$reservas->cancelarReserva($id, $actor, $request->input('reason')),
        ]);
    }

    private function resolverReservaAutorizada(string $codigo, Request $request, IdentidadService $identidad): int
    {
        $limpio = trim($codigo);
        $id = ctype_digit($limpio)
            ? (int) $limpio
            : (preg_match('/(\d+)$/', $limpio, $m) === 1 ? (int) $m[1] : 0);
        abort_unless($id > 0, 404, 'Reserva no encontrada.');

        $reserva = DB::table('reservas')->where('id', $id)->first();
        abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

        $actor = $identidad->actor($request);
        $enSesion = in_array($id, array_map('intval', array_values((array) $request->session()->get('reservas_retenciones', []))), true);
        $autorizado = $enSesion
            || ($actor !== null && $actor->esPersonal())
            || ($actor !== null && $actor->clienteId !== null && (int) $reserva->cliente_id === $actor->clienteId);

        abort_unless($autorizado, 404, 'Reserva no encontrada.');

        return $id;
    }

    private function validarOtpSiRequerido(Request $request, bool $autenticado): void
    {
        if ($autenticado) {
            return;
        }

        $phone = (string) preg_replace('/[^0-9]/', '', (string) $request->input('phone', ''));
        if (strlen($phone) === 9 && str_starts_with($phone, '9')) {
            $phone = '51'.$phone;
        }

        $requerido = (bool) config('services.whatsapp.require_reservation_otp', false)
            || ($phone !== '' && Cache::has('desego:otp:'.$phone));

        if (! $requerido) {
            return;
        }

        $verificado = $request->session()->get('reservas_telefono_verificado');
        $expiraEn = is_array($verificado) ? ($verificado['expira_en'] ?? null) : null;
        $telefonoVerificado = is_array($verificado) ? (string) ($verificado['telefono'] ?? '') : '';

        $vigente = is_string($expiraEn) && ! CarbonImmutable::parse($expiraEn)->isPast();
        if (! $vigente || $telefonoVerificado === '' || $telefonoVerificado !== $phone) {
            abort(422, 'Debes verificar tu número de teléfono con el código OTP antes de retener una mesa.');
        }
    }
}
