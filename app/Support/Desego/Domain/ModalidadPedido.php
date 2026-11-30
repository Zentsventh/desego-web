<?php

namespace App\Support\Desego\Domain;

/**
 * pedidos.modalidad.
 */
enum ModalidadPedido: string
{
    case Salon = 'salon';
    case Recojo = 'recojo';
    case Delivery = 'delivery';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
