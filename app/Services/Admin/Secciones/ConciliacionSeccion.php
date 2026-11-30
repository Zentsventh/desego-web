<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Pagos\ConciliacionService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sección operativa `conciliacion` (M09.4): conciliación financiera de pagos, discrepancias y comprobantes.
 */
class ConciliacionSeccion implements SeccionAdmin
{
    public function __construct(private ConciliacionService $conciliaciones) {}

    public function clave(): string
    {
        return 'conciliacion';
    }

    public function titulo(): string
    {
        return 'Conciliación y comprobantes';
    }

    public function permiso(): Permiso
    {
        return Permiso::CajaConciliar;
    }

    public function orden(): int
    {
        return 48;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CajaConciliar), 403);

        $lista = $this->conciliaciones->listar(30);
        $comprobantes = DB::table('comprobantes')
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(static fn (object $c): array => [
                'id' => (int) $c->id,
                'cuenta_id' => (int) $c->cuenta_id,
                'code' => strtoupper((string) $c->tipo).' '.$c->serie.'-'.$c->numero,
                'amount' => (float) $c->importe,
                'status' => (string) $c->estado,
                'issued_at' => ApiRespuesta::fechaIso($c->emitido_en),
            ])
            ->all();

        return [
            'conciliaciones' => $lista,
            'invoices' => $comprobantes,
            'summary' => [
                'operation_count' => count($lista),
                'invoice_count' => count($comprobantes),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'abrir', 'open' => [
                ...$this->conciliaciones->abrir(
                    (string) ($datos['desde_en'] ?? CarbonImmutable::now('America/Lima')->startOfDay()->utc()->toIso8601String()),
                    (string) ($datos['hasta_en'] ?? CarbonImmutable::now('UTC')->toIso8601String()),
                    $actor,
                ),
                'message' => 'Proceso de conciliación abierto y evaluado.',
            ],
            'evaluar', 'evaluate' => [
                ...$this->conciliaciones->evaluar((int) ($datos['id'] ?? $datos['conciliacion_id'] ?? 0), $actor),
                'message' => 'Conciliación reevaluada.',
            ],
            'cerrar', 'close' => [
                ...$this->conciliaciones->cerrar((int) ($datos['id'] ?? $datos['conciliacion_id'] ?? 0), $actor),
                'message' => 'Conciliación cerrada formalmente.',
            ],
            default => abort(422, "Acción de conciliación no soportada: {$accion}."),
        };
    }
}
