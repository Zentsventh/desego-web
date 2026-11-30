<?php

namespace App\Support\Desego\Domain;

/**
 * bloqueos_mesa.estado.
 */
enum EstadoBloqueoMesa: string
{
    case Retenido = 'retenido';
    case Confirmado = 'confirmado';
    case Liberado = 'liberado';
    case Expirado = 'expirado';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
