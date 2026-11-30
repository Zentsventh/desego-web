<?php

namespace App\Support\Desego\Domain;

/**
 * reembolsos.estado.
 */
enum EstadoReembolso: string
{
    case Solicitado = 'solicitado';
    case Aprobado = 'aprobado';
    case Rechazado = 'rechazado';
    case Confirmado = 'confirmado';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
