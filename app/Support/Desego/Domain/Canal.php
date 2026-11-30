<?php

namespace App\Support\Desego\Domain;

/**
 * pedidos.canal, conversaciones.canal y notificaciones.canal de origen.
 */
enum Canal: string
{
    case Web = 'web';
    case App = 'app';
    case Mozo = 'mozo';
    case Qr = 'qr';
    case Whatsapp = 'whatsapp';
    case Presencial = 'presencial';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
