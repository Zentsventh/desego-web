<?php

namespace App\Support\Desego\Domain;

/**
 * mesas.estado.
 */
enum EstadoMesa: string
{
    case Libre = 'libre';
    case Ocupada = 'ocupada';
    case PorLimpiar = 'por_limpiar';
    case Inactiva = 'inactiva';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
