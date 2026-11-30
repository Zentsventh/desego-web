<?php

namespace App\Support\Desego\Domain;

/**
 * participantes_sesion.estado.
 */
enum EstadoParticipante: string
{
    case Activo = 'activo';
    case Expirado = 'expirado';
    case Revocado = 'revocado';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
