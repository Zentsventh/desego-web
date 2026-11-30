<?php

namespace App\Console\Commands;

use App\Services\Integraciones\NotificacionColaService;
use Illuminate\Console\Command;

/**
 * Comando programable para despachar la cola de `notificaciones` pendientes.
 */
class ProcesarNotificacionesCommand extends Command
{
    protected $signature = 'desego:notificaciones-procesar {--limite=50 : Cantidad máxima de notificaciones pendientes a procesar}';

    protected $description = 'Procesa las notificaciones pendientes encoladas enviándolas por correo o WhatsApp.';

    public function handle(NotificacionColaService $cola): int
    {
        $limite = max(1, (int) $this->option('limite'));
        $resumen = $cola->procesarPendientes($limite);

        $this->info(sprintf(
            'Notificaciones procesadas: %d (enviadas: %d, fallidas: %d).',
            $resumen['procesadas'],
            $resumen['enviadas'],
            $resumen['fallidas'],
        ));

        return self::SUCCESS;
    }
}
