<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Atencion\ConversacionService;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\IdentidadService;
use App\Services\Integraciones\WhatsappWebhookService;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PagosAtencionApiController extends Controller
{
    public function iniciarPagoPedido(
        string $id,
        Request $request,
        PedidoService $pedidos,
        PagoService $pagos,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401, 'Debes iniciar sesión para iniciar un cobro.');

        $clave = trim((string) $request->header('Idempotency-Key', ''));
        if ($clave === '' || mb_strlen($clave) > 130) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Envía una clave de idempotencia válida (1 a 130 caracteres).']);
        }

        $detalle = $pedidos->obtenerDetalleAutorizado((int) $id, $actor, $request->header('X-Dining-Token'));
        $medio = MedioPago::tryFrom((string) $request->input('medio', MedioPago::TarjetaNiubiz->value)) ?? MedioPago::TarjetaNiubiz;
        $esCajero = $actor->esPersonal() && $actor->puede(Permiso::CajaCobrar);
        if (! $esCajero && $medio !== MedioPago::TarjetaNiubiz) {
            abort(403, 'Solo el personal de caja puede registrar medios de pago presenciales.');
        }
        if ($medio === MedioPago::TarjetaNiubiz && ! $pagos->disponiblePasarela()) {
            abort(503, 'La pasarela Niubiz no está disponible en este momento.');
        }

        $montoSolicitado = ($esCajero && $request->filled('monto')) ? (string) $request->input('monto') : null;
        $pago = $pagos->iniciarPagoCuenta(
            (int) $detalle['cuenta_id'],
            $medio,
            $clave,
            (int) $id,
            $actor,
            $montoSolicitado,
        );

        return ApiRespuesta::ok([
            'pago_id' => (string) $pago['pago_id'],
            'intento_id' => ApiRespuesta::id($pago['intento_id']),
            'referencia' => $pago['referencia'],
            'checkout_url' => $pago['checkout_url'],
            'monto' => $pago['monto'],
            'moneda' => 'PEN',
            'estado' => $pago['estado'],
        ], 201);
    }

    public function iniciarPagoCuenta(
        string $id,
        Request $request,
        PagoService $pagos,
        SalonService $salon,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        $tokenMesa = $request->header('X-Dining-Token');

        $cuenta = DB::table('cuentas')->where('id', (int) $id)->first();
        abort_unless($cuenta !== null, 404, 'Cuenta no encontrada.');

        if ($cuenta->sesion_id !== null) {
            $salon->estadoSesionAutorizado((int) $cuenta->sesion_id, $actor, $tokenMesa);
        } else {
            abort_unless($actor !== null, 401);
            $autorizado = ($actor->esPersonal() && $actor->puede(Permiso::CajaCobrar))
                || ($actor->clienteId !== null && (int) $cuenta->cliente_id === $actor->clienteId);
            abort_unless($autorizado, 403);
        }

        $clave = trim((string) $request->header('Idempotency-Key', ''));
        if ($clave === '' || mb_strlen($clave) > 130) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Envía una clave de idempotencia válida (1 a 130 caracteres).']);
        }

        $medio = MedioPago::tryFrom((string) $request->input('medio', MedioPago::TarjetaNiubiz->value)) ?? MedioPago::TarjetaNiubiz;
        $esCajero = $actor !== null && $actor->esPersonal() && $actor->puede(Permiso::CajaCobrar);
        if (! $esCajero && $medio !== MedioPago::TarjetaNiubiz) {
            abort(403, 'Solo el personal de caja puede registrar medios de pago presenciales.');
        }
        if ($medio === MedioPago::TarjetaNiubiz && ! $pagos->disponiblePasarela()) {
            abort(503, 'La pasarela Niubiz no está disponible en este momento.');
        }

        $pago = $pagos->iniciarPagoCuenta(
            (int) $id,
            $medio,
            $clave,
            null,
            $actor,
            $request->filled('monto') ? (string) $request->input('monto') : null,
        );

        return ApiRespuesta::ok([
            'pago_id' => (string) $pago['pago_id'],
            'intento_id' => ApiRespuesta::id($pago['intento_id']),
            'referencia' => $pago['referencia'],
            'checkout_url' => $pago['checkout_url'],
            'monto' => $pago['monto'],
            'moneda' => 'PEN',
            'estado' => $pago['estado'],
        ], 201);
    }

    public function consultarPago(
        string $id,
        Request $request,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $pago = DB::table('pagos')->where('id', (int) $id)->first();
        abort_unless($pago !== null, 404, 'Pago no encontrado.');

        $autorizado = $actor->esPersonal() && ($actor->puede(Permiso::CajaCobrar) || $actor->puede(Permiso::CajaConciliar) || $actor->puede(Permiso::PedidoVer));
        if (! $autorizado && $actor->clienteId !== null) {
            if ($pago->cuenta_id !== null) {
                $autorizado = DB::table('cuentas')->where('id', $pago->cuenta_id)->where('cliente_id', $actor->clienteId)->exists();
            } elseif ($pago->reserva_id !== null) {
                $autorizado = DB::table('reservas')->where('id', $pago->reserva_id)->where('cliente_id', $actor->clienteId)->exists();
            }
        }
        abort_unless($autorizado, 404, 'Pago no encontrado.');

        $intento = DB::table('intentos_pasarela')->where('pago_id', $pago->id)->orderByDesc('id')->first();

        return ApiRespuesta::ok([
            'id' => (string) $pago->id,
            'cuenta_id' => ApiRespuesta::id($pago->cuenta_id !== null ? (int) $pago->cuenta_id : null),
            'reserva_id' => ApiRespuesta::id($pago->reserva_id !== null ? (int) $pago->reserva_id : null),
            'pedido_id' => ApiRespuesta::id($pago->pedido_id !== null ? (int) $pago->pedido_id : null),
            'medio' => (string) $pago->medio,
            'monto' => ApiRespuesta::monto((string) $pago->monto),
            'moneda' => (string) $pago->moneda,
            'estado' => (string) $pago->estado,
            'referencia_pasarela' => $intento?->referencia,
            'creado_en' => ApiRespuesta::fechaIso((string) $pago->creado_en),
            'verificado_en' => ApiRespuesta::fechaIso($pago->verificado_en),
        ]);
    }

    public function webhookNiubiz(Request $request, PagoService $pagos): JsonResponse
    {
        $firma = $request->header('X-Niubiz-Signature', $request->header('X-Webhook-Signature'));
        $resultado = $pagos->procesarWebhookNiubiz($request->all(), $firma, $request->getContent());

        return ApiRespuesta::ok([
            ...$resultado,
            'evento_id' => (string) $resultado['evento_id'],
            'pago_id' => isset($resultado['pago_id']) ? (string) $resultado['pago_id'] : null,
        ]);
    }

    public function consultarAsistente(
        Request $request,
        ConversacionService $conversaciones,
        IdentidadService $identidad,
    ): JsonResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401, 'Debes iniciar sesión para realizar consultas en este canal.');
        abort_unless($actor->puede(Permiso::AtencionConsultar), 403);

        $datos = $request->validate([
            'mensaje' => ['required_without:message', 'nullable', 'string', 'max:1000'],
            'message' => ['required_without:mensaje', 'nullable', 'string', 'max:1000'],
            'conversacion_id' => ['nullable', 'integer', 'min:1'],
            'canal' => ['nullable', 'in:web,app'],
        ]);

        $contenido = (string) ($datos['mensaje'] ?? $datos['message']);
        $resultado = $conversaciones->procesarConsultaAutenticada(
            $actor,
            $contenido,
            isset($datos['conversacion_id']) ? (int) $datos['conversacion_id'] : null,
            (string) ($datos['canal'] ?? 'app'),
        );

        return ApiRespuesta::ok([
            'conversacion_id' => (string) $resultado['conversacion_id'],
            'canal' => $resultado['canal'],
            'estado' => $resultado['estado'],
            'requiere_derivacion' => $resultado['requiere_derivacion'],
            'mensaje_cliente_id' => (string) $resultado['mensaje_cliente_id'],
            'mensaje_respuesta_id' => ApiRespuesta::id($resultado['mensaje_respuesta_id']),
            'respuesta' => $resultado['respuesta'],
        ]);
    }

    public function detalleConversacion(
        string $id,
        Request $request,
        ConversacionService $conversaciones,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $despuesDe = max(0, (int) $request->query('after', 0));
        $actualizaciones = $conversaciones->actualizacionesWeb($request, $actor, (int) $id, $despuesDe);

        return ApiRespuesta::ok([
            'conversacion_id' => (string) $id,
            ...$actualizaciones,
        ]);
    }

    public function derivarConversacion(
        string $id,
        Request $request,
        ConversacionService $conversaciones,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $conversaciones->obtenerConversacionAutorizada((int) $id, $actor, $request);
        $resultado = $conversaciones->derivarAHumano((int) $id, $actor, (string) $request->input('motivo', 'solicitada_por_cliente'));

        return ApiRespuesta::ok([
            'conversacion_id' => (string) $id,
            'estado' => $resultado['estado'],
            'ultimo_mensaje_id' => (string) $resultado['ultimo_mensaje_id'],
        ]);
    }

    public function verificarWhatsapp(Request $request, WhatsappWebhookService $whatsapp): HttpResponse|JsonResponse
    {
        $desafio = $whatsapp->verificarDesafio($request);
        if ($desafio === null) {
            return ApiRespuesta::error(403, 'verificacion_fallida', 'Token de verificación de WhatsApp inválido.');
        }

        return response($desafio, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function webhookWhatsapp(Request $request, WhatsappWebhookService $whatsapp): JsonResponse
    {
        $cuerpoCrudo = $request->getContent();
        $firma = $request->header('X-Hub-Signature-256');

        if (! $whatsapp->firmaValida($cuerpoCrudo, $firma)) {
            return ApiRespuesta::error(401, 'firma_invalida', 'Firma de autenticidad de WhatsApp inválida.');
        }

        $resultado = $whatsapp->procesarEvento($request->all(), $cuerpoCrudo);

        return ApiRespuesta::ok($resultado);
    }
}
