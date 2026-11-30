<?php

namespace App\Services\Atencion;

use App\Support\Desego\Domain\EstadoConversacion;

/**
 * Traduce los estados oficiales de `conversaciones.estado` al vocabulario que consumen los componentes React
 * del chatbot (`ai`, `requested`, `human`).
 */
class VistaEstadoConversacion
{
    public static function desde(string $estado): string
    {
        return match ($estado) {
            EstadoConversacion::Derivada->value => 'requested',
            EstadoConversacion::AtencionHumana->value => 'human',
            default => 'ai',
        };
    }

    /**
     * @param  array<string, mixed>  $conversacion
     * @return array<string, mixed>
     */
    public static function adaptarConversacion(array $conversacion): array
    {
        $estado = (string) ($conversacion['estado'] ?? $conversacion['support_status'] ?? EstadoConversacion::Bot->value);
        $conversacion['support_status'] = self::desde($estado);

        return $conversacion;
    }
}
