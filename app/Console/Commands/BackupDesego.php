<?php

namespace App\Console\Commands;

use App\Services\Compartido\Auditoria;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

use function App\Support\Desego\desego_backup_config;
use function App\Support\Desego\desego_backup_dump;
use function App\Support\Desego\desego_backup_ensure_dir;

class BackupDesego extends Command
{
    protected $signature = 'desego:backup {--automatic : Evitar duplicar una copia automática reciente} {--retention : Aplicar la política de retención de archivos}';

    protected $description = 'Genera un respaldo cifrado AES-256-GCM de las 61 tablas oficiales y registra el evento en auditoría.';

    public function handle(Auditoria $auditoria): int
    {
        try {
            $cfg = desego_backup_config();
            $dir = (string) $cfg['dir'];
            desego_backup_ensure_dir($dir);

            $archivosExistentes = glob($dir.DIRECTORY_SEPARATOR.'desego_backup_*.enc') ?: [];
            if ($this->option('automatic') && $archivosExistentes !== []) {
                $masReciente = max(array_map('filemtime', $archivosExistentes));
                if ($masReciente >= time() - (20 * 3600)) {
                    $this->info('Ya existe una copia automática reciente.');

                    return self::SUCCESS;
                }
            }

            $pdo = DB::connection()->getPdo();
            $dbName = (string) DB::getDatabaseName();
            $sql = desego_backup_dump($pdo, $dbName, (int) ($cfg['max_bytes'] ?? 104857600));

            $claveRaw = hash('sha256', (string) ($cfg['key'] ?: config('app.key')), true);
            $iv = random_bytes(12);
            $tag = '';
            $cifrado = openssl_encrypt($sql, 'aes-256-gcm', $claveRaw, OPENSSL_RAW_DATA, $iv, $tag);
            if ($cifrado === false) {
                $this->error('No se pudo cifrar el volcado de respaldo.');

                return self::FAILURE;
            }

            $paquete = "DSGBKP1\n".base64_encode($iv)."\n".base64_encode($tag)."\n".$cifrado;
            $nombreArchivo = 'desego_backup_'.CarbonImmutable::now('UTC')->format('Ymd_His').'_'.($this->option('automatic') ? 'auto' : 'manual').'.enc';
            $rutaCompleta = $dir.DIRECTORY_SEPARATOR.$nombreArchivo;
            file_put_contents($rutaCompleta, $paquete);

            $auditoria->registrar(null, 'sistema.backup_creado', 'sistema', null, [
                'archivo' => $nombreArchivo,
                'bytes' => strlen($paquete),
                'sha256' => hash('sha256', $paquete),
                'tipo' => $this->option('automatic') ? 'automatico' : 'manual',
            ]);

            if ($this->option('retention')) {
                $diasRetencion = max(7, (int) ($cfg['retention_days'] ?? 30));
                $eliminados = 0;
                foreach (glob($dir.DIRECTORY_SEPARATOR.'desego_backup_*.enc') ?: [] as $archivo) {
                    if (filemtime($archivo) < time() - ($diasRetencion * 86400)) {
                        @unlink($archivo);
                        $eliminados++;
                    }
                }
                $this->line(json_encode(['eliminados' => $eliminados, 'dias_retencion' => $diasRetencion]));
            }

            $this->info('Copia cifrada creada: '.$nombreArchivo);

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
