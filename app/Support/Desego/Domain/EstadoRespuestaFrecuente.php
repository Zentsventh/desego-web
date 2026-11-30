<?php

namespace App\Support\Desego\Domain;

/**
 * respuestas_frecuentes.estado.
 */
enum EstadoRespuestaFrecuente: string
{
    case Borrador = 'borrador';
    case Publicada = 'publicada';
    case Archivada = 'archivada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
