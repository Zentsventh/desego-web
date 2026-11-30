<?php

namespace App\Support\Desego\Domain;

/**
 * asignaciones_turno.estado.
 */
enum EstadoAsignacionTurno: string
{
    case Programada = 'programada';
    case Cumplida = 'cumplida';
    case Ausente = 'ausente';
    case Cancelada = 'cancelada';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
