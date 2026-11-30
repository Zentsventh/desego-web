<?php

namespace App\Support\Desego\Domain;

/**
 * solicitudes_ausencia.tipo.
 */
enum TipoAusencia: string
{
    case Permiso = 'permiso';
    case Vacaciones = 'vacaciones';
    case DescansoMedico = 'descanso_medico';
    case Otro = 'otro';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
