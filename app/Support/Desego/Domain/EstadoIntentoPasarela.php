<?php

namespace App\Support\Desego\Domain;

/**
 * intentos_pasarela.estado.
 */
enum EstadoIntentoPasarela: string
{
    case Creado = 'creado';
    case Pendiente = 'pendiente';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
    case Expirado = 'expirado';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
