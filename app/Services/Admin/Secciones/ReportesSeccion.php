<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Informes\InformesService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sección del panel administrativo para indicadores e informes ejecutivos (M12).
 */
class ReportesSeccion implements SeccionAdmin
{
    public function __construct(private InformesService $informes) {}

    public function clave(): string
    {
        return 'reportes';
    }

    public function titulo(): string
    {
        return 'Indicadores e informes';
    }

    public function permiso(): Permiso
    {
        return Permiso::ReporteVer;
    }

    public function orden(): int
    {
        return 170;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->informes->tablero($actor, $peticion->query());
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        throw ValidationException::withMessages([
            'action' => 'El módulo de informes es de solo lectura. Usa la exportación CSV autorizada.',
        ]);
    }
}
