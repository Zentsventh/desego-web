<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\IdentidadService;
use App\Services\Identidad\AutenticacionService;
use App\Services\Identidad\CuentaClienteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IdentidadApiController extends Controller
{
    public function login(Request $request, AutenticacionService $autenticacion): JsonResponse
    {
        $sesion = $autenticacion->iniciarSesionApi($request, $request->all());
        $actor = $sesion['actor']->aArreglo();
        $actor['id'] = (string) $actor['id'];
        $actor['cliente_id'] = ApiRespuesta::id($actor['cliente_id']);
        $actor['empleado_id'] = ApiRespuesta::id($actor['empleado_id']);

        return ApiRespuesta::ok([
            'token' => $sesion['token'],
            'sesion_id' => (string) $sesion['sesion_id'],
            'expira_en' => ApiRespuesta::fechaIso($sesion['expira_en']),
            'actor' => $actor,
        ]);
    }

    public function registro(Request $request, AutenticacionService $autenticacion): JsonResponse
    {
        $actor = $autenticacion->registrarCliente($request, $request->all())->aArreglo();
        $actor['id'] = (string) $actor['id'];
        $actor['cliente_id'] = ApiRespuesta::id($actor['cliente_id']);
        $actor['empleado_id'] = ApiRespuesta::id($actor['empleado_id']);

        return ApiRespuesta::ok(['actor' => $actor], 201);
    }

    public function yo(Request $request, IdentidadService $identidad): JsonResponse
    {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401, 'Debes iniciar sesión para continuar.');

        $datos = $actor->aArreglo();
        $datos['id'] = (string) $datos['id'];
        $datos['cliente_id'] = ApiRespuesta::id($datos['cliente_id']);
        $datos['empleado_id'] = ApiRespuesta::id($datos['empleado_id']);

        return ApiRespuesta::ok(['actor' => $datos]);
    }

    public function logout(Request $request, AutenticacionService $autenticacion): JsonResponse
    {
        $autenticacion->cerrarSesionApi($request);

        return ApiRespuesta::ok(['cerrada' => true]);
    }

    public function actualizarPerfil(
        Request $request,
        IdentidadService $identidad,
        CuentaClienteService $cuenta,
    ): JsonResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401, 'Debes iniciar sesión para continuar.');
        abort_unless($actor->clienteId !== null, 403, 'Esta operación está reservada al perfil de cliente.');

        $resultado = $cuenta->guardarPerfil([
            'name' => $request->input('nombre', $request->input('name', $actor->nombre)),
            'phone' => $request->input('telefono', $request->input('phone')),
            'canal_contacto_preferido' => $request->input('canal_contacto_preferido'),
            'document_type' => $request->input('document_type'),
            'document_number' => $request->input('document_number'),
            'birth_date' => $request->input('birth_date'),
        ]);

        if ($request->has('consentimiento_comercial')) {
            $cuenta->registrarConsentimiento('comunicaciones_comerciales', $request->boolean('consentimiento_comercial'));
        }

        $actualizado = $identidad->cargarActor($actor->usuarioId);

        return ApiRespuesta::ok([
            'actualizado' => true,
            'message' => $resultado['message'],
            'actor' => $actualizado !== null ? [
                ...$actualizado->aArreglo(),
                'id' => (string) $actualizado->usuarioId,
                'cliente_id' => ApiRespuesta::id($actualizado->clienteId),
                'empleado_id' => ApiRespuesta::id($actualizado->empleadoId),
            ] : null,
        ]);
    }
}
