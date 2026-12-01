<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Compartido\Archivos;
use App\Services\Compartido\IdentidadService;
use App\Services\Identidad\CuentaClienteService;
use App\Services\Pedidos\PedidoService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\Domain\TipoSolicitudPrivacidad;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(
        private IdentidadService $identidad,
        private CuentaClienteService $cuenta,
    ) {}

    public function index(): Response|RedirectResponse
    {
        $actor = $this->identidad->actor();

        if ($actor?->clienteId === null) {
            $destino = $actor?->esPersonal() && $actor->permisos !== []
                ? 'admin.home'
                : 'restaurant.login';

            return redirect()->route($destino);
        }

        return Inertia::render('Restaurant/Account', ['account' => $this->cuenta->datos()]);
    }

    public function profile(Request $request, Archivos $archivos): RedirectResponse
    {
        $this->cuenta->cliente();
        $datos = $request->all();
        if ($request->hasFile('avatar')) {
            $datos['avatar_url'] = $archivos->guardarImagen($request->file('avatar'), 'avatars');
        }
        $resultado = $this->cuenta->guardarPerfil($datos);

        return back()->with('success', $resultado['message']);
    }

    public function password(Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->cambiarClave($request->all());

        return back()->with('success', $resultado['message']);
    }

    public function address(Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->guardarDireccion($request->all());

        return back()->with('success', $resultado['message']);
    }

    public function defaultAddress(Request $request, mixed $id = null): RedirectResponse
    {
        $validated = Validator::make(array_merge($request->all(), ['id' => $request->route('id') ?? $id]), [
            'id' => ['required', 'integer', 'min:1'],
        ])->validate();

        $resultado = $this->cuenta->predeterminarDireccion((int) $validated['id']);

        return back()->with('success', $resultado['message']);
    }

    public function deleteAddress(int $id): RedirectResponse
    {
        $resultado = $this->cuenta->eliminarDireccion($id);

        return back()->with('success', $resultado['message']);
    }

    public function paymentMethod(Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->guardarMetodoPago($request->all());

        return back()->with('success', $resultado['message']);
    }

    public function defaultPaymentMethod(string $id): RedirectResponse
    {
        $resultado = $this->cuenta->actualizarMetodoPago($id, false);

        return back()->with('success', $resultado['message']);
    }

    public function deletePaymentMethod(string $id): RedirectResponse
    {
        $resultado = $this->cuenta->actualizarMetodoPago($id, true);

        return back()->with('success', $resultado['message']);
    }

    public function cancelOrder(int $id, Request $request, PedidoService $pedidos): RedirectResponse
    {
        $actor = $this->identidad->actor($request);
        abort_unless($actor !== null, 401);
        $resultado = $pedidos->cancelarPorCliente($id, $actor, $request->input('reason'));

        return back()->with('success', $resultado['message']);
    }

    public function receipt(int $id): View|RedirectResponse
    {
        if ($this->identidad->actor() === null) {
            return redirect()->route('restaurant.login');
        }

        return view('receipt', $this->cuenta->comprobantePedido($id));
    }

    public function cancelReservation(int $id, Request $request, ReservaService $reservas): RedirectResponse
    {
        $actor = $this->identidad->actor($request);
        abort_unless($actor !== null, 401);
        $resultado = $reservas->cancelarReserva($id, $actor, $request->input('reason'));

        return back()->with('success', (string) ($resultado['message'] ?? 'Reserva cancelada.'));
    }

    public function rescheduleReservation(int $id, Request $request, ReservaService $reservas): RedirectResponse
    {
        $actor = $this->identidad->actor($request);
        abort_unless($actor !== null, 401);
        $resultado = $reservas->reprogramarReserva($id, $request->all(), $actor);

        return back()->with('success', (string) ($resultado['message'] ?? 'Reserva reprogramada.'));
    }

    public function preferences(Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->guardarPreferencias($request->all());

        return back()->with('success', $resultado['message']);
    }

    public function consent(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'finalidad' => ['required', 'string', 'max:100'],
            'concedido' => ['required', 'boolean'],
        ]);
        $resultado = $this->cuenta->registrarConsentimiento($datos['finalidad'], (bool) $datos['concedido']);

        return back()->with('success', $resultado['message']);
    }

    public function privacyRequest(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'tipo' => ['required', 'string', 'max:40'],
        ]);
        $resultado = $this->cuenta->solicitarPrivacidad($datos['tipo'], false);

        return back()->with('success', $resultado['message']);
    }

    public function deactivate(Request $request): RedirectResponse
    {
        $this->cuenta->verificarConfirmacionBaja($request->all(), false);
        $resultado = $this->cuenta->solicitarPrivacidad(TipoSolicitudPrivacidad::Oposicion->value, true);

        return redirect('/')->with('success', $resultado['message']);
    }

    public function deleteAccount(Request $request): RedirectResponse
    {
        $this->cuenta->verificarConfirmacionBaja($request->all(), true);
        $resultado = $this->cuenta->solicitarPrivacidad(TipoSolicitudPrivacidad::Cancelacion->value, true);

        return redirect('/')->with('success', $resultado['message']);
    }

    public function toggleFavorite(int $id, Request $request): JsonResponse|RedirectResponse
    {
        $forzar = $request->has('favorited') ? $request->boolean('favorited') : null;
        $resultado = $this->cuenta->alternarFavorito($id, $forzar);

        return $request->expectsJson()
            ? response()->json($resultado)
            : back()->with('success', $resultado['message']);
    }

    public function syncFavorites(Request $request): JsonResponse
    {
        return response()->json($this->cuenta->sincronizarFavoritos((array) $request->input('favorite_ids', [])));
    }

    public function modifyOrder(int $id, Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->modificarPedidoPendiente($id, $request->all());

        return back()->with('success', $resultado['message']);
    }

    public function redeemReward(Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->canjearRecompensa($request->integer('reward_id'));

        return back()->with('success', $resultado['message']);
    }

    public function submitReview(Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->guardarResena($request->all());

        return back()->with('success', $resultado['message']);
    }

    public function createSupportTicket(Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->crearTicketSoporte($request->all(), 'web');

        return back()->with('success', $resultado['message']);
    }

    public function replySupportTicket(int $id, Request $request): RedirectResponse
    {
        $resultado = $this->cuenta->responderTicketSoporte($id, $request->all());

        return back()->with('success', $resultado['message']);
    }

    public function sendVerification(Request $request): JsonResponse|RedirectResponse
    {
        $resultado = $this->cuenta->enviarVerificacionContacto((string) $request->input('channel', 'email'));

        return $request->expectsJson()
            ? response()->json($resultado)
            : back()->with('success', $resultado['message']);
    }

    public function confirmVerification(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'channel' => ['nullable', 'in:email,phone'],
            'code' => ['required', 'string', 'min:4', 'max:12'],
        ]);
        $resultado = $this->cuenta->confirmarVerificacionContacto((string) ($datos['channel'] ?? 'email'), (string) $datos['code']);

        return back()->with('success', $resultado['message']);
    }
}
