<?php

namespace App\Support\Desego\Domain;

/**
 * solicitudes_atencion.tipo.
 */
enum TipoSolicitudAtencion: string
{
    case LlamarMozo = 'llamar_mozo';
    case SolicitarCuenta = 'solicitar_cuenta';
    case Ayuda = 'ayuda';
    case Incidencia = 'incidencia';
    case LlegadaQr = 'llegada_qr';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(static fn (self $caso): string => $caso->value, self::cases());
    }
}
