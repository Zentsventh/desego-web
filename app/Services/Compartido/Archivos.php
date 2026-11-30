<?php

namespace App\Services\Compartido;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Almacenamiento validado y renombrado seguro de imágenes públicas del catálogo.
 */
class Archivos
{
    /**
     * @param  list<string>  $extensionesPermitidas
     */
    public function guardarImagen(?UploadedFile $archivo, string $carpeta = 'products', array $extensionesPermitidas = ['jpg', 'jpeg', 'png', 'webp'], int $maxKb = 4096): ?string
    {
        if ($archivo === null) {
            return null;
        }
        if (! $archivo->isValid() || ($archivo->getSize() ?: 0) > $maxKb * 1024) {
            throw ValidationException::withMessages(['image' => 'El archivo excede el tamaño máximo permitido o no es válido.']);
        }

        $rutaTemporal = $archivo->getRealPath();
        $infoImagen = is_string($rutaTemporal) && $rutaTemporal !== '' ? @getimagesize($rutaTemporal) : false;
        if ($infoImagen === false) {
            throw ValidationException::withMessages(['image' => 'El archivo enviado no es una imagen válida.']);
        }

        $mapaMime = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        $extension = $mapaMime[$infoImagen['mime'] ?? ''] ?? strtolower((string) $archivo->guessExtension());
        if (! in_array($extension, $extensionesPermitidas, true)) {
            throw ValidationException::withMessages(['image' => 'Formato de imagen no permitido. Usa JPG, PNG o WebP.']);
        }

        $subcarpeta = trim(preg_replace('/[^a-z0-9_-]/i', '', $carpeta) ?: 'products', '/');
        $directorioBase = rtrim((string) config('desego.upload_path', public_path('uploads')), '/\\');
        $destino = $directorioBase.DIRECTORY_SEPARATOR.$subcarpeta;
        if (! is_dir($destino)) {
            mkdir($destino, 0755, true);
        }

        $nombre = Str::uuid()->toString().'.'.$extension;
        $archivo->move($destino, $nombre);

        return '/uploads/'.$subcarpeta.'/'.$nombre;
    }
}
