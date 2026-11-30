<?php

namespace App\Support\Desego\Domain;

/**
 * solicitudes_privacidad.estado.
 */
enum EstadoSolicitudPrivacidad: string
{
    case Recibida = 'recibida';
    case EnProceso = 'en_proceso';
    case Atendida = 'atendida';
    case Rechazada = 'rechazada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
