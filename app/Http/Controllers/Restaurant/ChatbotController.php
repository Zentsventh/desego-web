<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Atencion\ConversacionService;
use App\Services\Atencion\VistaEstadoConversacion;
use App\Services\Compartido\IdentidadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotController extends Controller
{
    public function message(Request $request, ConversacionService $conversaciones, IdentidadService $identidad): JsonResponse
    {
        $validated = $request->validate([
            'message' => 'required|string|max:600',
            'conversation_id' => 'nullable|integer|min:1',
        ]);

        $resultado = $conversaciones->procesarMensajeWeb(
            $request,
            $identidad->actor($request),
            $validated['message'],
            isset($validated['conversation_id']) ? (int) $validated['conversation_id'] : null,
        );

        return response()->json([
            'ok' => true,
            'reply' => $resultado['respuesta'],
            'conversation_id' => (string) $resultado['conversacion_id'],
            'handoff_status' => VistaEstadoConversacion::desde($resultado['estado']),
            'last_message_id' => $resultado['mensaje_respuesta_id'] ?? $resultado['mensaje_cliente_id'],
        ]);
    }

    public function updates(Request $request, string $conversation, ConversacionService $conversaciones, IdentidadService $identidad): JsonResponse
    {
        $validated = $request->validate(['after' => 'nullable|integer|min:0']);
        abort_unless(ctype_digit($conversation), 404);

        $actualizaciones = $conversaciones->actualizacionesWeb(
            $request,
            $identidad->actor($request),
            (int) $conversation,
            (int) ($validated['after'] ?? 0),
        );
        $actualizaciones['status'] = VistaEstadoConversacion::desde((string) $actualizaciones['status']);

        return response()->json(['ok' => true, ...$actualizaciones]);
    }

    public function markRead(Request $request, string $conversation, ConversacionService $conversaciones, IdentidadService $identidad): JsonResponse
    {
        $validated = $request->validate(['message_id' => 'required|integer|min:1']);
        abort_unless(ctype_digit($conversation), 404);

        $conversaciones->marcarLeidoPorCliente($request, $identidad->actor($request), (int) $conversation, (int) $validated['message_id']);

        return response()->json(['ok' => true]);
    }
}
