<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Requests\AuthenticateRequest;
use App\Http\Requests\RegisterAccountRequest;
use App\Services\Catalogo\CatalogoService;
use App\Services\Compartido\IdentidadService;
use App\Services\Identidad\AutenticacionService;
use App\Services\Identidad\CuentaClienteService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        return response()->json([
            'ok' => true,
            'authenticated' => $usuario !== null,
            'user' => $usuario,
            'catalog' => $catalogo->catalogoPublico('web'),
            'account' => $usuario !== null ? $cuenta->datos() : null,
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
