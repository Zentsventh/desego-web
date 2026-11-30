<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Integraciones\NotificacionColaService;
use App\Services\Integraciones\WhatsappWebhookService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Sección técnica `integraciones` (M14): supervisión de `eventos_integracion`, `notificaciones` y reintentos seguros.
 */
class IntegracionesSeccion implements SeccionAdmin
{
    public function __construct(
        private WhatsappWebhookService $webhooks,
        private NotificacionColaService $notificaciones,
    ) {}

    public function clave(): string
    {
        return 'integraciones';
    }

    public function titulo(): string
    {
        return 'Integraciones y cola';
    }

    public function permiso(): Permiso
    {
        return Permiso::IntegracionSupervisar;
    }

    public function orden(): int
    {
        return 195;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::IntegracionSupervisar), 403);

        $eventos = $this->webhooks->listarEventosRecientes(50);
        $cola = $this->notificaciones->listarRecientes(50);

        return [
            'integration_events' => $eventos,
            'notifications' => $cola,
            'summary' => [
                'operation_count' => count($eventos),
                'pending_notifications' => count(array_filter($cola, static fn (array $n): bool => ($n['estado'] ?? '') === 'pendiente')),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::IntegracionSupervisar), 403);

        return match ($accion) {
            'evento.reintentar' => [
                ...$this->webhooks->reintentarEvento((int) ($datos['id'] ?? 0), $actor),
                'message' => 'Evento de integración reejecutado.',
            ],
            'notificacion.reintentar' => [
                ...$this->notificaciones->reintentar((int) ($datos['id'] ?? 0), $actor),
                'message' => 'Notificación reintentada.',
            ],
            'notificaciones.procesar' => [
                ...$this->notificaciones->procesarPendientes(50),
                'message' => 'Cola de notificaciones procesada.',
            ],
            default => abort(422, "Acción de integraciones no soportada: {$accion}."),
        };
    }
}
