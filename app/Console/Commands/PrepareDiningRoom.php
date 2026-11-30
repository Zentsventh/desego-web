<?php

namespace App\Console\Commands;

use App\Support\Desego\Domain\EstadoMesa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PrepareDiningRoom extends Command
{
    protected $signature = 'dining:prepare';

    protected $description = 'Verifica y prepara las doce mesas oficiales del salón con sus identificadores QR vigentes.';

    public function handle(): int
    {
        for ($numero = 1; $numero <= 12; $numero++) {
            $codigo = str_pad((string) $numero, 2, '0', STR_PAD_LEFT);
            $mesa = DB::table('mesas')->where('codigo', $codigo)->first();
            $qrToken = $mesa !== null && trim((string) $mesa->qr_codigo) !== ''
                ? (string) $mesa->qr_codigo
                : sprintf('DSG-MESA-%02d-%s', $numero, strtoupper(bin2hex(random_bytes(4))));

            if ($mesa === null) {
                DB::table('mesas')->insert([
                    'codigo' => $codigo,
                    'capacidad' => $numero <= 4 ? 2 : ($numero <= 8 ? 4 : 6),
                    'sector' => $numero <= 4 ? 'Terraza' : 'Salón principal',
                    'posicion_x' => (($numero - 1) % 4) + 1,
                    'posicion_y' => intdiv($numero - 1, 4) + 1,
                    'qr_codigo' => $qrToken,
                    'estado' => EstadoMesa::Libre->value,
                ]);
            } elseif (trim((string) $mesa->qr_codigo) === '') {
                DB::table('mesas')->where('id', $mesa->id)->update(['qr_codigo' => $qrToken]);
            }
        }

        $this->info('Las doce mesas oficiales están preparadas en el esquema vigente.');

        return self::SUCCESS;
    }
}
