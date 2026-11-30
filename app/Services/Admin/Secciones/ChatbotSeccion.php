<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Atencion\ConversacionService;
use App\Services\Atencion\VistaEstadoConversacion;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoRespuestaFrecuente;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Bandeja de atención omnicanal (M10): conversaciones del chatbot, derivaciones y gestión de `respuestas_frecuentes` (RF-19).
 */
class ChatbotSeccion implements SeccionAdmin
{
    public function __construct(private ConversacionService $conversaciones) {}

    public function clave(): string
    {
        return 'chatbot';
    }

    public function titulo(): string
    {
        return 'Atención y chatbot';
    }

    public function permiso(): Permiso
    {
        return Permiso::AtencionResponder;
    }

    public function orden(): int
    {
        return 80;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        abort_unless($actor->puede($this->permiso()), 403);

        $bandeja = $this->conversaciones->listarBandeja($peticion);
        $bandeja['conversations']['data'] = array_map(
            static fn (array $conversacion): array => VistaEstadoConversacion::adaptarConversacion($conversacion),
            $bandeja['conversations']['data'],
        );

        return [
            ...$bandeja,
            'respuestas_frecuentes' => $this->conversaciones->listarRespuestasFrecuentes(),
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'faq.guardar', 'faq.save' => [
                'id' => $this->conversaciones->guardarRespuestaFrecuente($datos, $actor),
                'message' => 'Respuesta frecuente guardada en la base de conocimiento.',
            ],
            'faq.estado', 'faq.status' => (function () use ($datos, $actor): array {
                $estado = EstadoRespuestaFrecuente::tryFrom((string) ($datos['estado'] ?? 'publicada'))
                    ?? EstadoRespuestaFrecuente::Publicada;
                $this->conversaciones->cambiarEstadoRespuestaFrecuente((int) ($datos['id'] ?? 0), $estado, $actor);

                return ['message' => 'Estado de respuesta frecuente actualizado.'];
            })(),
            default => abort(422, 'Acción no reconocida en el módulo de atención.'),
        };
    }
}
