<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Despacho\DespachoService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Sección operativa `delivery` (M08): empaque, asignación de repartidor, entrega, incidencias y zonas de reparto.
 */
class DeliverySeccion implements SeccionAdmin
{
    public function __construct(private DespachoService $despacho) {}

    public function clave(): string
    {
        return 'delivery';
    }

    public function titulo(): string
    {
        return 'Despacho y delivery';
    }

    public function permiso(): Permiso
    {
        return Permiso::DespachoActualizar;
    }

    public function orden(): int
    {
        return 35;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        $estado = $peticion->filled('estado') ? (string) $peticion->query('estado') : null;
        $despachos = $this->despacho->listarDespachos($actor, $estado);
        $zonas = $this->despacho->listarZonas(false);
        $repartidores = $this->despacho->listarRepartidores();

        $orders = array_map(static fn (array $d): array => [
            'id' => (int) $d['id'],
            'despacho_id' => (int) $d['id'],
            'pedido_id' => (int) $d['pedido_id'],
            'order_number' => $d['pedido_codigo'] ?? ('PED-'.str_pad((string) $d['pedido_id'], 6, '0', STR_PAD_LEFT)),
            'customer_name' => $d['cliente_nombre'] ?? 'Cliente delivery',
            'recipient_phone' => $d['cliente_telefono'] ?? '',
            'address_line' => $d['direccion_snapshot'],
            'zone' => $d['zona_nombre'] ?? '',
            'delivery_fee' => (float) $d['tarifa_aplicada'],
            'courier_user_id' => $d['repartidor_id'],
            'courier_name' => $d['repartidor_nombre'] ?? 'Sin asignar',
            'delivery_status' => match ($d['estado']) {
                'en_ruta' => 'En reparto',
                'entregado' => 'Entregado',
                'empaquetado' => 'Empaquetado',
                'fallido', 'incidencia' => 'Incidencia',
                'cancelado' => 'Cancelado',
                default => 'Pendiente',
            },
            'status' => (string) $d['estado'],
            'total' => (float) ($d['total_estimado'] ?? 0),
            'payment_status' => (string) ($d['estado_pago'] ?? 'Pendiente'),
            'created_at' => $d['creado_en'] ?? ($d['pedido_creado_en'] ?? ($d['salida_en'] ?? '')),
        ], $despachos);

        $zonasUi = array_map(static fn (array $z): array => [
            'id' => (int) $z['id'],
            'name' => (string) $z['nombre'],
            'district' => (string) $z['nombre'],
            'delivery_fee' => (float) $z['tarifa'],
            'fee_confirmed' => true,
            'estimated_minutes_min' => 25,
            'estimated_minutes_max' => 45,
            'is_active' => (bool) $z['activa'],
            'status' => $z['activa'] ? 'active' : 'inactive',
        ], $zonas);

        return [
            'orders' => $orders,
            'despachos' => $despachos,
            'delivery_zones' => $zonasUi,
            'couriers' => $repartidores,
            'summary' => [
                'pending_deliveries' => count(array_filter(
                    $despachos,
                    static fn (array $d): bool => ! in_array($d['estado'], ['entregado', 'cancelado'], true),
                )),
                'active_zones' => count(array_filter($zonas, static fn (array $z): bool => (bool) $z['activa'])),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        $id = (int) ($datos['despacho_id'] ?? $datos['id'] ?? 0);

        return match ($accion) {
            'empaquetar', 'pack' => [
                ...$this->despacho->empaquetar($id, $actor),
                'message' => 'Pedido empaquetado correctamente.',
            ],
            'salir_ruta', 'dispatch' => [
                ...$this->despacho->salirARuta($id, (int) ($datos['repartidor_id'] ?? $datos['courier_user_id'] ?? 0), $actor),
                'message' => 'Despacho enviado a ruta.',
            ],
            'entregar', 'deliver' => [
                ...$this->despacho->confirmarEntrega($id, $actor),
                'message' => 'Entrega confirmada exitosamente.',
            ],
            'delivery_status', 'save_delivery' => $this->ejecutarCambioUnificado($id, $datos, $actor),
            'incidencia' => [
                ...$this->despacho->registrarIncidencia(
                    $id,
                    (string) ($datos['categoria'] ?? 'demora'),
                    (string) ($datos['detalle'] ?? $datos['incident_notes'] ?? ''),
                    $actor,
                ),
                'message' => 'Incidencia de despacho registrada.',
            ],
            'resolver_incidencia' => [
                ...$this->despacho->resolverIncidencia((int) ($datos['incidencia_id'] ?? $id), $actor),
                'message' => 'Incidencia resuelta.',
            ],
            'liquidar' => [
                ...$this->despacho->liquidarCobroEfectivo(
                    $id,
                    $actor,
                    isset($datos['monto']) && trim((string) $datos['monto']) !== '' ? (string) $datos['monto'] : null,
                    isset($datos['clave_idempotencia']) && trim((string) $datos['clave_idempotencia']) !== '' ? (string) $datos['clave_idempotencia'] : null,
                ),
                'message' => 'Recaudo de reparto liquidado.',
            ],
            'zona.crear', 'zone.create' => [
                ...$this->despacho->crearZona([
                    'nombre' => $datos['nombre'] ?? $datos['name'] ?? $datos['district'] ?? '',
                    'tarifa' => $datos['tarifa'] ?? $datos['delivery_fee'] ?? 0,
                    'activa' => $datos['activa'] ?? $datos['is_active'] ?? true,
                ], $actor),
                'message' => 'Zona de reparto creada.',
            ],
            'zona.actualizar', 'zone.update' => [
                ...$this->despacho->actualizarZona((int) ($datos['zona_id'] ?? $datos['id'] ?? 0), [
                    'nombre' => $datos['nombre'] ?? $datos['name'] ?? $datos['district'] ?? '',
                    'tarifa' => $datos['tarifa'] ?? $datos['delivery_fee'] ?? 0,
                    'activa' => $datos['activa'] ?? $datos['is_active'] ?? true,
                ], $actor),
                'message' => 'Zona de reparto actualizada.',
            ],
            'zona.estado', 'zone.toggle', 'zone.status' => [
                ...$this->despacho->cambiarEstadoZona(
                    (int) ($datos['zona_id'] ?? $datos['id'] ?? 0),
                    (bool) ($datos['activa'] ?? $datos['is_active'] ?? false),
                    $actor,
                ),
                'message' => 'Estado de zona actualizado.',
            ],
            'zona.eliminar', 'zone.delete' => [
                ...$this->despacho->cambiarEstadoZona(
                    (int) ($datos['zona_id'] ?? $datos['id'] ?? 0),
                    false,
                    $actor,
                ),
                'message' => 'Zona de reparto desactivada.',
            ],
            default => abort(422, "Acción de despacho no soportada: {$accion}."),
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function ejecutarCambioUnificado(int $despachoId, array $datos, Actor $actor): array
    {
        if (! empty($datos['incident_notes'])) {
            $this->despacho->registrarIncidencia($despachoId, 'operativa', (string) $datos['incident_notes'], $actor);
        }

        $estado = trim((string) ($datos['status'] ?? ''));
        if (in_array($estado, ['En reparto', 'en_ruta'], true)) {
            try {
                $this->despacho->empaquetar($despachoId, $actor);
            } catch (HttpExceptionInterface $e) {
                if ($e->getStatusCode() !== 409) {
                    throw $e;
                }
            }
            $repartidorId = (int) ($datos['courier_user_id'] ?? $datos['repartidor_id'] ?? ($this->despacho->listarRepartidores()[0]['empleado_id'] ?? 0));
            abort_unless($repartidorId > 0, 422, 'Selecciona un repartidor activo para salir a ruta.');

            return [...$this->despacho->salirARuta($despachoId, $repartidorId, $actor), 'message' => 'Despacho enviado a ruta.'];
        }

        if (in_array($estado, ['Entregado', 'entregado'], true)) {
            return [...$this->despacho->confirmarEntrega($despachoId, $actor), 'message' => 'Entrega confirmada.'];
        }

        return [...$this->despacho->empaquetar($despachoId, $actor), 'message' => 'Despacho actualizado.'];
    }
}
