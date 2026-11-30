<?php

namespace App\Support\Desego\Domain;

/**
 * solicitudes_atencion.estado.
 */
enum EstadoSolicitudAtencion: string
{
    case Pendiente = 'pendiente';
    case EnAtencion = 'en_atencion';
    case Atendida = 'atendida';
    case Cancelada = 'cancelada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
