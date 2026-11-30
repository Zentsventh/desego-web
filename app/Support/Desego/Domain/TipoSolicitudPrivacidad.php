<?php

namespace App\Support\Desego\Domain;

/**
 * solicitudes_privacidad.tipo.
 */
enum TipoSolicitudPrivacidad: string
{
    case Acceso = 'acceso';
    case Rectificacion = 'rectificacion';
    case Cancelacion = 'cancelacion';
    case Oposicion = 'oposicion';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
