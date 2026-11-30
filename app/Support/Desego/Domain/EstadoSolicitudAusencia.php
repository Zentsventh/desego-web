<?php

namespace App\Support\Desego\Domain;

/**
 * solicitudes_ausencia.estado.
 */
enum EstadoSolicitudAusencia: string
{
    case Pendiente = 'pendiente';
    case Aprobada = 'aprobada';
    case Rechazada = 'rechazada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
