<?php

namespace App\Support\Desego\Domain;

/**
 * conversaciones.estado.
 */
enum EstadoConversacion: string
{
    case Bot = 'bot';
    case Derivada = 'derivada';
    case AtencionHumana = 'atencion_humana';
    case Cerrada = 'cerrada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
