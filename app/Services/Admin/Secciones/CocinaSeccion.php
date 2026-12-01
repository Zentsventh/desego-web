<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Cocina\CocinaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Sección operativa `cocina` (M07 KDS): comandas por estación (`Cocina caliente` y `Barra marina`).
 */
class CocinaSeccion implements SeccionAdmin
{
    public function __construct(private CocinaService $cocina) {}

    public function clave(): string
    {
        return 'cocina';
    }

    public function titulo(): string
    {
        return 'Cocina y barra (KDS)';
    }

    public function permiso(): Permiso
    {
        return Permiso::PreparacionActualizar;
    }

    public function orden(): int
    {
        return 30;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        $estacionId = $peticion->filled('estacion_id') ? (int) $peticion->query('estacion_id') : null;
        $tablero = $this->cocina->tableroKds($actor, $estacionId, $peticion->boolean('servidas'));

        $orders = array_map(static function (array $item): array {
            $estadoUi = match ($item['estado']) {
                EstadoPreparacion::Registrada->value => 'Pendiente',
                EstadoPreparacion::Aceptada->value => 'Aceptada',
                EstadoPreparacion::EnPreparacion->value => 'Preparando',
                EstadoPreparacion::Lista->value => 'Listo',
                EstadoPreparacion::Servida->value => 'Entregado',
                default => $item['estado'],
            };

            $siguienteEstado = collect(EstadoPreparacion::from($item['estado'])->siguientesPermitidos())
                ->first(static fn (EstadoPreparacion $estado): bool => $estado !== EstadoPreparacion::Cancelada);

            $resumenPlato = ($item['cantidad'] ?? 1).'x '.($item['descripcion_snapshot'] ?? '');
            $origen = $item['origen_etiqueta'] ?? ($item['mesa_etiqueta'] ?? ucfirst((string) ($item['pedido_modalidad'] ?? $item['modalidad'] ?? '')));

            return [
                'id' => (int) $item['id'],
                'preparacion_id' => (int) $item['id'],
                'order_number' => $item['pedido_codigo'] ?? ('PED-'.str_pad((string) ($item['pedido_id'] ?? 0), 6, '0', STR_PAD_LEFT)),
                'customer_name' => $origen !== '' ? $origen : 'Salón',
                'order_type' => ucfirst((string) ($item['pedido_modalidad'] ?? 'salon')),
                'item_summary' => $resumenPlato,
                'product_name' => $resumenPlato,
                'category' => $item['estacion_nombre'] ?? '',
                'table_label' => $origen,
                'status' => $estadoUi,
                'estado' => (string) $item['estado'],
                'next_status' => $siguienteEstado === null ? null : [
                    'value' => $siguienteEstado->value,
                    'label' => match ($siguienteEstado) {
                        EstadoPreparacion::Aceptada => 'Aceptar preparación',
                        EstadoPreparacion::EnPreparacion => 'Iniciar preparación',
                        EstadoPreparacion::Lista => 'Marcar como lista',
                        EstadoPreparacion::Servida => 'Marcar como servida',
                        EstadoPreparacion::Registrada, EstadoPreparacion::Cancelada => $siguienteEstado->value,
                    },
                ],
                'elapsed_minutes' => isset($item['segundos_en_cola']) ? (int) floor(((int) $item['segundos_en_cola']) / 60) : 0,
                'notes' => $item['observacion'] ?? '',
                'created_at' => $item['pedido_creado_en'] ?? ($item['inicio_en'] ?? ''),
            ];
        }, $tablero['preparaciones'] ?? []);

        return [
            'orders' => $orders,
            'preparaciones' => $tablero['preparaciones'] ?? [],
            'estaciones' => $tablero['estaciones'] ?? [],
            'summary' => $tablero['resumen'] ?? [
                'pending_orders' => count($orders),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        $prepId = (int) ($datos['preparacion_id'] ?? $datos['id'] ?? 0);
        $entrada = trim((string) ($datos['estado'] ?? $datos['status'] ?? ''));

        $estadoDestino = match ($entrada) {
            'Aceptada', 'aceptada' => EstadoPreparacion::Aceptada,
            'Preparando', 'en_preparacion' => EstadoPreparacion::EnPreparacion,
            'Listo', 'lista' => EstadoPreparacion::Lista,
            'Entregado', 'Servida', 'servida' => EstadoPreparacion::Servida,
            'Cancelado', 'cancelada' => EstadoPreparacion::Cancelada,
            default => abort(422, "Estado de preparación no reconocido: {$entrada}."),
        };

        try {
            $actual = $this->cocina->actualizarEstadoPreparacion($prepId, $estadoDestino, $actor, isset($datos['motivo']) ? (string) $datos['motivo'] : null);
        } catch (HttpExceptionInterface $excepcion) {
            if ($excepcion->getStatusCode() !== 409) {
                throw $excepcion;
            }

            throw ValidationException::withMessages([
                'status' => 'No se pudo aplicar ese cambio. Revisa el estado actualizado de la preparación antes de continuar.',
            ]);
        }

        return [
            ...$actual,
            'message' => 'Estado de preparación actualizado en KDS.',
        ];
    }
}
