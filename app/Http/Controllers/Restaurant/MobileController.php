<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuthenticateRequest;
use App\Http\Requests\RegisterAccountRequest;
use App\Services\Catalogo\CatalogoService;
use App\Services\Compartido\IdentidadService;
use App\Services\Identidad\AutenticacionService;
use App\Services\Identidad\CuentaClienteService;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\Rol;
use App\Support\Desego\Domain\TipoSolicitudPrivacidad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class MobileController extends Controller
{
    public function session(Request $request, IdentidadService $identidad): JsonResponse
    {
        return $this->respuestaSesion($request, $identidad->actor($request));
    }

    public function login(AuthenticateRequest $request, AutenticacionService $autenticacion): JsonResponse
    {
        $datos = $request->validated();
        if (! empty($datos['remember'])) {
            config(['session.lifetime' => max((int) config('session.lifetime', 120), 43200)]);
        }
        $actor = $autenticacion->iniciarSesionWeb($request, $datos['email'], $datos['password'], false);
        if ($this->usuarioCliente($actor) === null) {
            $autenticacion->cerrarSesionWeb($request);
            abort(403, 'La aplicación está disponible para clientes.');
        }
        $request->session()->put('desego_remember', ! empty($datos['remember']));

        return $this->respuestaSesion($request, $actor);
    }

    public function register(RegisterAccountRequest $request, AutenticacionService $autenticacion): JsonResponse
    {
        if ($request->boolean('remember')) {
            config(['session.lifetime' => max((int) config('session.lifetime', 120), 43200)]);
        }
        $actor = $autenticacion->registrarCliente($request, $request->validated());
        $request->session()->put('desego_remember', $request->boolean('remember'));

        return $this->respuestaSesion($request, $actor, 201);
    }

    public function logout(Request $request, AutenticacionService $autenticacion): JsonResponse
    {
        $autenticacion->cerrarSesionWeb($request);

        return $this->respuestaSesion($request, null);
    }

    public function sync(Request $request, IdentidadService $identidad, CatalogoService $catalogo, CuentaClienteService $cuenta): JsonResponse
    {
        $usuario = $this->usuarioCliente($identidad->actor($request));
        $datosCuenta = $usuario !== null ? $cuenta->datos() : null;
        $datosCatalogo = $catalogo->catalogoPublico('web');
        if ($datosCuenta !== null) {
            $datosCatalogo['favorite_ids'] = $datosCuenta['favorite_ids'] ?? [];
        }

        return response()->json([
            'ok' => true,
            'authenticated' => $usuario !== null,
            'user' => $usuario,
            'catalog' => $datosCatalogo,
            'account' => $datosCuenta,
            'server_time' => now()->toIso8601String(),
            'csrfToken' => $request->session()->token(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function account(CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json(['ok' => true, ...$cuenta->datos()])->header('Cache-Control', 'no-store, private');
    }

    public function profile(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->guardarPerfil($request->all()));
    }

    public function password(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json([...$cuenta->cambiarClave($request->all()), 'csrfToken' => $request->session()->token()]);
    }

    public function preferences(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->guardarPreferencias($request->all()));
    }

    public function address(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->guardarDireccion($request->all()));
    }

    public function defaultAddress(int $id, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->predeterminarDireccion($id));
    }

    public function deleteAddress(int $id, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->eliminarDireccion($id));
    }

    public function toggleFavorite(int $id, Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        $forzar = $request->has('favorited') ? $request->boolean('favorited') : null;

        return response()->json($cuenta->alternarFavorito($id, $forzar));
    }

    public function syncFavorites(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        $ids = (array) $request->input('favorite_ids', []);

        return response()->json($cuenta->sincronizarFavoritos($ids));
    }

    public function savePaymentMethod(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->guardarMetodoPago($request->all()));
    }

    public function defaultPaymentMethod(string $id, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->actualizarMetodoPago($id, false));
    }

    public function deletePaymentMethod(string $id, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->actualizarMetodoPago($id, true));
    }

    public function checkout(
        Request $request,
        PedidoService $pedidos,
        IdentidadService $identidad,
    ): JsonResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->clienteId !== null, 401, 'Ingresa a tu cuenta para confirmar el pedido.');

        $entrada = $request->all();
        if (($entrada['order_type'] ?? '') === 'Delivery' && empty($entrada['delivery_zone_id'])) {
            $distrito = trim((string) ($entrada['district'] ?? ''));
            $zonaId = null;
            if ($distrito !== '') {
                $zonaId = DB::table('zonas_reparto')
                    ->where('activa', 1)
                    ->where(function ($q) use ($distrito): void {
                        $q->where('nombre', 'like', '%'.$distrito.'%');
                        foreach (preg_split('/[\s\/,;-]+/', $distrito) ?: [] as $parte) {
                            $p = trim($parte);
                            if (mb_strlen($p) >= 3) {
                                $q->orWhere('nombre', 'like', '%'.$p.'%');
                            }
                        }
                    })
                    ->orderBy('id')
                    ->value('id');
            }
            if ($zonaId === null) {
                $zonaId = DB::table('zonas_reparto')->where('activa', 1)->orderBy('id')->value('id');
            }
            if ($zonaId !== null) {
                $entrada['delivery_zone_id'] = (int) $zonaId;
            }
        }

        $notaGeneral = trim((string) ($entrada['notes'] ?? ''));
        if ($notaGeneral !== '' && isset($entrada['items'][0]) && is_array($entrada['items'][0]) && empty($entrada['items'][0]['notes'])) {
            $entrada['items'][0]['notes'] = $notaGeneral;
        }

        $clave = trim((string) ($request->input('checkout_key') ?: $request->header('Idempotency-Key') ?: Str::uuid()));
        $normalizada = $pedidos->normalizarEntradaTienda($entrada);
        $normalizada['canal'] = Canal::App->value;
        if ($request->filled('saved_address_id')) {
            $normalizada['direccion_cliente_id'] = $request->integer('saved_address_id');
        }

        $resultado = $pedidos->crearPedidoMulticanal($normalizada, $clave, $actor);

        return response()->json([
            'ok' => true,
            ...$resultado,
        ]);
    }

    public function cancelOrder(int $id, Request $request, PedidoService $pedidos, IdentidadService $identidad): JsonResponse
    {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->clienteId !== null, 401);

        return response()->json([
            'ok' => true,
            ...$pedidos->cancelarPorCliente($id, $actor, $request->input('reason')),
        ]);
    }

    public function modifyOrder(int $id, Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->modificarPedidoPendiente($id, $request->all()));
    }

    public function payOrder(
        int $id,
        Request $request,
        PedidoService $pedidos,
        PagoService $pagos,
        IdentidadService $identidad,
    ): Response {
        $request->headers->set('Accept', 'application/json');
        $respuesta = app(OrderPaymentController::class)->start($request, $id, $pedidos, $pagos, $identidad);
        if ($respuesta instanceof JsonResponse) {
            $payload = (array) $respuesta->getData(true);

            return response()->json(['ok' => true, ...$payload], $respuesta->getStatusCode());
        }

        return $respuesta;
    }

    public function reserve(Request $request, ReservaService $reservas, IdentidadService $identidad): JsonResponse
    {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->clienteId !== null, 401, 'Ingresa a tu cuenta para reservar.');

        $resultado = $reservas->crearRetencion([...$request->all(), 'canal' => Canal::App->value], $actor);

        return response()->json([
            'ok' => true,
            ...$resultado,
        ]);
    }

    public function cancelReservation(int $id, Request $request, ReservaService $reservas, IdentidadService $identidad): JsonResponse
    {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->clienteId !== null, 401);

        return response()->json([
            'ok' => true,
            ...$reservas->cancelarReserva($id, $actor, $request->input('reason')),
        ]);
    }

    public function rescheduleReservation(int $id, Request $request, ReservaService $reservas, IdentidadService $identidad): JsonResponse
    {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null && $actor->clienteId !== null, 401);

        return response()->json([
            'ok' => true,
            ...$reservas->reprogramarReserva($id, $request->all(), $actor),
        ]);
    }

    public function redeemReward(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->canjearRecompensa($request->integer('reward_id')));
    }

    public function submitReview(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->guardarResena($request->all()));
    }

    public function createSupportTicket(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->crearTicketSoporte($request->all(), 'app'));
    }

    public function replySupportTicket(int $id, Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->responderTicketSoporte($id, $request->all()));
    }

    public function sendVerification(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        return response()->json($cuenta->enviarVerificacionContacto((string) $request->input('channel', 'email')));
    }

    public function confirmVerification(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        $datos = $request->validate([
            'channel' => ['nullable', 'in:email,phone'],
            'code' => ['required', 'string', 'min:4', 'max:12'],
        ]);

        return response()->json($cuenta->confirmarVerificacionContacto((string) ($datos['channel'] ?? 'email'), (string) $datos['code']));
    }

    public function consent(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        $datos = $request->validate([
            'finalidad' => ['required', 'string', 'max:100'],
            'concedido' => ['required', 'boolean'],
        ]);

        return response()->json($cuenta->registrarConsentimiento((string) $datos['finalidad'], (bool) $datos['concedido']));
    }

    public function privacyRequest(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', 'string', 'max:40'],
        ]);

        return response()->json($cuenta->solicitarPrivacidad((string) $datos['tipo'], false));
    }

    public function deactivateAccount(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        $cuenta->verificarConfirmacionBaja($request->all(), false);

        return response()->json($cuenta->solicitarPrivacidad(TipoSolicitudPrivacidad::Oposicion->value, true));
    }

    public function deleteAccount(Request $request, CuentaClienteService $cuenta): JsonResponse
    {
        $cuenta->verificarConfirmacionBaja($request->all(), true);

        return response()->json($cuenta->solicitarPrivacidad(TipoSolicitudPrivacidad::Cancelacion->value, true));
    }

    private function respuestaSesion(Request $request, ?Actor $actor, int $status = 200): JsonResponse
    {
        $usuario = $this->usuarioCliente($actor);

        return response()->json([
            'ok' => true,
            'authenticated' => $usuario !== null,
            'user' => $usuario,
            'csrfToken' => $request->session()->token(),
        ], $status)->header('Cache-Control', 'no-store, private');
    }

    /** @return array{id: int, name: string, email: string, role_code: string}|null */
    private function usuarioCliente(?Actor $actor): ?array
    {
        if ($actor?->clienteId === null || ! $actor->tieneRol(Rol::Cliente)) {
            return null;
        }

        return ['id' => $actor->usuarioId, 'name' => $actor->nombre, 'email' => $actor->correo, 'role_code' => 'customer'];
    }
}
