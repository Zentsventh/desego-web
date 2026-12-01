<?php

namespace App\Console\Commands;

use App\Services\Compartido\Auditoria;
use App\Support\Desego\SqlDump;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

use function App\Support\Desego\desego_backup_config;

class RestoreDesego extends Command
{
    protected $signature = 'desego:restore {archivo : Nombre del archivo .enc en el directorio de respaldos} {--confirm= : Debe ser RESTORE-DESEGO}';

    protected $description = 'Descifra, verifica integridad y restaura un respaldo cifrado de DESEGO.';

    public function handle(SqlDump $parser, Auditoria $auditoria): int
    {
        $nombre = basename((string) $this->argument('archivo'));
        if ($nombre === '' || $this->option('confirm') !== 'RESTORE-DESEGO') {
            $this->error('Indica el nombre de archivo y --confirm=RESTORE-DESEGO.');

            return self::FAILURE;
        }

        $cfg = desego_backup_config();
        $ruta = rtrim((string) $cfg['dir'], DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$nombre;
        if (! is_file($ruta)) {
            $this->error("No existe el respaldo solicitado: {$nombre}");

            return self::FAILURE;
        }

        $pdo = DB::connection()->getPdo();
        try {
            $contenido = (string) file_get_contents($ruta);
            $partes = explode("\n", $contenido, 4);
            if (count($partes) !== 4 || $partes[0] !== 'DSGBKP1') {
                throw new RuntimeException('Formato de respaldo cifrado no válido.');
            }

            $claveRaw = hash('sha256', (string) ($cfg['key'] ?: config('app.key')), true);
            $iv = base64_decode($partes[1], true);
            $tag = base64_decode($partes[2], true);
            $sql = is_string($iv) && is_string($tag)
                ? openssl_decrypt($partes[3], 'aes-256-gcm', $claveRaw, OPENSSL_RAW_DATA, $iv, $tag)
                : false;

            if (! is_string($sql) || $sql === '') {
                throw new RuntimeException('Autenticación GCM fallida o clave de respaldo incorrecta.');
            }

            $backupCodigo = $this->call('desego:backup');
            if ($backupCodigo !== self::SUCCESS) {
                throw new RuntimeException('No se pudo crear el respaldo preventivo antes de restaurar.');
            }

            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $ejecutadas = 0;
            foreach ($parser->statements($sql) as $sentencia) {
                $pdo->exec($sentencia);
                $ejecutadas++;
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

            $auditoria->registrar(null, 'sistema.backup_restaurado', 'sistema', null, [
                'archivo' => $nombre,
                'sentencias' => $ejecutadas,
            ]);

            $this->info("Restauración completada ({$ejecutadas} sentencias ejecutadas).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            } catch (Throwable) {
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
