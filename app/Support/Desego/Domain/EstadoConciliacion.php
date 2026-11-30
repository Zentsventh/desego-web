<?php

namespace App\Support\Desego\Domain;

/**
 * conciliaciones.estado.
 */
enum EstadoConciliacion: string
{
    case Abierta = 'abierta';
    case Cerrada = 'cerrada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
