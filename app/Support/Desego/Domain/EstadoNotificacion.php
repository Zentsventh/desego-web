<?php

namespace App\Support\Desego\Domain;

/**
 * notificaciones.estado.
 */
enum EstadoNotificacion: string
{
    case Pendiente = 'pendiente';
    case Enviada = 'enviada';
    case Fallida = 'fallida';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
