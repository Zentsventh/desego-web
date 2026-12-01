<?php

declare(strict_types=1);

namespace App\Support\Desego;

use PDO;
use RuntimeException;

/**
 * @return array{dir: string, storage_dir: string, redundant_dir: string, key: string, max_bytes: int, retention_days: int}
 */
function desego_backup_config(): array
{
    $config = (array) config('desego.backup', []);
    $hex = trim((string) ($config['encryption_key_hex'] ?? ''));
    $key = '';
    if ($hex !== '' && preg_match('/^[a-f0-9]{64}$/i', $hex)) {
        $bin = hex2bin($hex);
        $key = is_string($bin) ? $bin : '';
    }
    if ($key === '') {
        $key = trim((string) config('app.key', ''));
    }
    if ($key === '') {
        throw new RuntimeException('Falta configurar DESEGO_BACKUP_KEY o APP_KEY para cifrar respaldos.');
    }

    $storageDir = (string) ($config['storage_dir'] ?? storage_path('app/private/desego/backups'));
    $maxBytes = max(1024 * 1024, (int) ($config['max_dump_bytes'] ?? 104857600));

    return [
        'dir' => $storageDir,
        'storage_dir' => $storageDir,
        'redundant_dir' => trim((string) ($config['redundant_dir'] ?? '')),
        'key' => $key,
        'max_bytes' => $maxBytes,
        'retention_days' => max(7, (int) ($config['retention_days'] ?? 30)),
    ];
}

function desego_backup_ensure_dir(string $directory): void
{
    if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
        throw new RuntimeException('No se pudo crear el directorio privado de respaldos.');
    }
    @chmod($directory, 0700);
    if (! is_writable($directory)) {
        throw new RuntimeException('El directorio de respaldos no tiene permisos de escritura.');
    }
}

function desego_sql_identifier(string $identifier): string
{
    return '`'.str_replace('`', '``', $identifier).'`';
}

function desego_sql_value(PDO $pdo, mixed $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    $quoted = $pdo->quote((string) $value);
    if (! is_string($quoted)) {
        throw new RuntimeException('No se pudo serializar un valor de la base de datos.');
    }

    return $quoted;
}

function desego_backup_dump(PDO $pdo, string $databaseName, int $maxBytes): string
{
    if ($databaseName === '' || $pdo->query('SELECT DATABASE()')->fetchColumn() !== $databaseName) {
        throw new RuntimeException('La base de datos del respaldo no coincide con la conexión activa.');
    }
    $stream = fopen('php://temp/maxmemory:1048576', 'w+b');
    if ($stream === false) {
        throw new RuntimeException('No se pudo abrir el flujo temporal del respaldo.');
    }
    try {
        (new DatabaseSnapshot)->write($pdo, $stream, $maxBytes);
        rewind($stream);
        $sql = stream_get_contents($stream);
        if ($sql === false) {
            throw new RuntimeException('No se pudo leer el respaldo generado.');
        }

        return $sql;
    } finally {
        fclose($stream);
    }
}
