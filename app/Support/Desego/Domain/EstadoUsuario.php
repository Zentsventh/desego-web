<?php

namespace App\Support\Desego\Domain;

/**
 * usuarios.estado / empleados.estado.
 */
enum EstadoUsuario: string
{
    case Activo = 'activo';
    case Bloqueado = 'bloqueado';
    case Inactivo = 'inactivo';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
