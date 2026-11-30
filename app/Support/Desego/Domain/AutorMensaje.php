<?php

namespace App\Support\Desego\Domain;

/**
 * mensajes.autor_tipo.
 */
enum AutorMensaje: string
{
    case Cliente = 'cliente';
    case Bot = 'bot';
    case Agente = 'agente';
    case Sistema = 'sistema';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
