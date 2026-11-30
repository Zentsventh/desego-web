<?php

namespace App\Support\Desego\Domain;

/**
 * eventos_integracion.estado.
 */
enum EstadoIntegracion: string
{
    case Recibido = 'recibido';
    case Procesado = 'procesado';
    case Fallido = 'fallido';
    case Duplicado = 'duplicado';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
