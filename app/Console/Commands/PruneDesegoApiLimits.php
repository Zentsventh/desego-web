<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneDesegoApiLimits extends Command
{
    protected $signature = 'desego:prune-api-limits {--dias=30 : Días de retención para llaves idempotentes y sesiones vencidas}';

    protected $description = 'Depura sesiones de acceso expiradas/revocadas y solicitudes idempotentes antiguas.';

    public function handle(): int
    {
        $dias = max(7, (int) $this->option('dias'));
        $umbral = CarbonImmutable::now('UTC')->subDays($dias);

        $sesiones = DB::table('sesiones_acceso')
            ->where(static function ($q) use ($umbral): void {
                $q->where('expira_en', '<', $umbral)
                    ->orWhere('revocada_en', '<', $umbral);
            })
            ->delete();

        $idempotentes = DB::table('solicitudes_idempotentes')
            ->where('creada_en', '<', $umbral)
            ->delete();

        $this->info("Depuración completada: {$sesiones} sesiones y {$idempotentes} llaves idempotentes retiradas.");

        return self::SUCCESS;
    }
}
