<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Atencion\ConversacionService;
use App\Services\Atencion\VistaEstadoConversacion;
use App\Services\Compartido\IdentidadService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoConversacion;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotHistoryController extends Controller
{
    public function __construct(private IdentidadService $identidad, private ConversacionService $conversaciones) {}

    public function show(Request $request, string $conversation): JsonResponse
    {
        $actor = $this->agente();
        $validated = $request->validate([
            'before' => 'nullable|integer|min:1',
            'after' => 'nullable|integer|min:0',
        ]);

        $detalle = $this->conversaciones->obtenerDetalleAdmin(
            $this->id($conversation),
            $actor,
            isset($validated['before']) ? (int) $validated['before'] : null,
            isset($validated['after']) ? (int) $validated['after'] : null,
        );
        $detalle['conversation'] = VistaEstadoConversacion::adaptarConversacion($detalle['conversation']);

        return response()->json($detalle);
    }

    public function close(string $conversation): JsonResponse
    {
        $this->conversaciones->cambiarEstadoCierre($this->id($conversation), true, $this->agente());

        return response()->json(['ok' => true]);
    }

    public function reopen(string $conversation): JsonResponse
    {
        $this->conversaciones->cambiarEstadoCierre($this->id($conversation), false, $this->agente());

        return response()->json(['ok' => true]);
    }

    public function takeOver(string $conversation): JsonResponse
    {
        $actor = $this->agente();
        $this->conversaciones->tomarControl($this->id($conversation), $actor);

        return response()->json(['ok' => true, 'support_status' => 'human', 'assigned_staff_id' => $actor->usuarioId]);
    }

    public function handoff(string $conversation): JsonResponse
    {
        $this->conversaciones->derivarAHumano($this->id($conversation), $this->agente(), 'derivacion_manual');

        return response()->json(['ok' => true, 'support_status' => VistaEstadoConversacion::desde(EstadoConversacion::Derivada->value)]);
    }

    public function returnToAi(string $conversation): JsonResponse
    {
        $this->conversaciones->devolverABot($this->id($conversation), $this->agente());

        return response()->json(['ok' => true, 'support_status' => 'ai']);
    }

    public function reply(Request $request, string $conversation): JsonResponse
    {
        $actor = $this->agente();
        $validated = $request->validate(['message' => 'required|string|max:2000']);

        return response()->json([
            'ok' => true,
            'message' => $this->conversaciones->responderComoAgente($this->id($conversation), $actor, $validated['message']),
        ]);
    }

    public function markRead(Request $request, string $conversation): JsonResponse
    {
        $actor = $this->agente();
        $validated = $request->validate(['message_id' => 'required|integer|min:1']);
        $this->conversaciones->marcarLeidoPorAgente($actor, $this->id($conversation), (int) $validated['message_id']);

        return response()->json(['ok' => true]);
    }

    private function agente(): Actor
    {
        $actor = $this->identidad->actor();
        abort_unless($actor !== null && $actor->esPersonal() && $actor->puede(Permiso::AtencionResponder), 403);

        return $actor;
    }

    private function id(string $conversation): int
    {
        abort_unless(ctype_digit($conversation), 404);

        return (int) $conversation;
    }
}
