<?php

namespace App\Console\Commands;

use App\Services\Reservas\ReservaService;
use Illuminate\Console\Command;

class ProcessReservationExpirations extends Command
{
    protected $signature = 'reservations:process-expirations';

    protected $description = 'Expira retenciones de reservas vencidas y libera sus bloqueos temporales de mesa.';

    public function handle(ReservaService $reservas): int
    {
        $expiradas = $reservas->expirarRetencionesVencidas();

        if ($expiradas > 0) {
            $this->info("Se expiraron {$expiradas} retenciones de reserva vencidas.");
        } else {
            $this->line('No hay retenciones vencidas en este ciclo.');
        }

        return self::SUCCESS;
    }
}
