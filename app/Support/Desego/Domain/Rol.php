<?php

namespace App\Support\Desego\Domain;

/**
 * Roles del sistema (tabla roles.codigo).
 */
enum Rol: string
{
    case Cliente = 'cliente';
    case Mozo = 'mozo';
    case Recepcion = 'recepcion';
    case CocinaBarra = 'cocina_barra';
    case Caja = 'caja';
    case Despacho = 'despacho';
    case Limpieza = 'limpieza';
    case AgenteAtencion = 'agente_atencion';
    case ResponsablePersonal = 'responsable_personal';
    case Administrador = 'administrador';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
