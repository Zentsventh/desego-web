<?php

namespace App\Support\Desego\Domain;

/**
 * solicitudes_idempotentes.estado.
 */
enum EstadoSolicitudIdempotente: string
{
    case EnProceso = 'en_proceso';
    case Completada = 'completada';
    case Fallida = 'fallida';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
