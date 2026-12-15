<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sección operativa `pedidos` (M04): monitoreo omnicanal, registro de pedidos/comandas y transiciones autorizadas.
 */
class PedidosSeccion implements SeccionAdmin
{
    public function __construct(
        private PedidoService $pedidos,
        private SalonService $salon,
        private PagoService $pagos,
    ) {}

    public function clave(): string
    {
        return 'pedidos';
    }

    public function titulo(): string
    {
        return 'Pedidos y comandas';
    }

    public function permiso(): Permiso
    {
        return Permiso::PedidoVer;
    }

    public function orden(): int
    {
        return 25;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->pedidos->listarParaAdmin($actor, $peticion->query());
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'crear', 'create' => $this->crearDesdePanel($datos, $actor),
            'estado', 'status' => $this->actualizarPedido($datos, $actor),
            default => abort(422, "Acción de pedidos no soportada: {$accion}."),
        };
    }

    /**
     * Aplica el cambio de estado y, si se marca como pagado, registra el cobro presencial en caja.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function actualizarPedido(array $datos, Actor $actor): array
    {
        $pedidoId = (int) ($datos['id'] ?? $datos['pedido_id'] ?? 0);
        $pedido = DB::table('pedidos')->where('id', $pedidoId)->first();
        abort_unless($pedido !== null, 404, 'Pedido no encontrado.');

        $estadoActual = EstadoPedido::from((string) $pedido->estado);
        $estadoSolicitado = trim((string) ($datos['estado'] ?? $datos['status'] ?? ''));
        $pagoSolicitado = trim((string) ($datos['payment_status'] ?? ''));
        $quierePagar = $pagoSolicitado === 'Pagado';

        if (in_array($estadoActual, [EstadoPedido::Cancelado, EstadoPedido::Rechazado], true)) {
            throw ValidationException::withMessages([
                'status' => 'El pedido está cancelado y ya no admite cambios.',
            ]);
        }

        $resultado = ['id' => $pedidoId, 'estado' => $estadoActual->value, 'message' => 'Pedido actualizado correctamente.'];
        if ($estadoSolicitado !== '') {
            $resultado = $this->pedidos->avanzarEstadoPedido(
                $pedidoId,
                $estadoSolicitado,
                $actor,
                isset($datos['notes']) && trim((string) $datos['notes']) !== '' ? (string) $datos['notes'] : (isset($datos['motivo']) ? (string) $datos['motivo'] : null),
            );
        }

        if ($quierePagar) {
            $this->registrarCobroSiCorresponde((int) $pedido->cuenta_id, (string) ($datos['payment_method'] ?? 'Efectivo'), $actor);
            $resultado['message'] = 'Pedido actualizado y cobro registrado en caja.';
        }

        return $resultado;
    }

    private function registrarCobroSiCorresponde(int $cuentaId, string $medioEntrada, Actor $actor): void
    {
        $cuenta = DB::table('cuentas')->where('id', $cuentaId)->first();
        abort_unless($cuenta !== null, 404, 'La cuenta del pedido no existe.');
        if ($cuenta->estado === EstadoCuenta::Pagada->value) {
            return;
        }

        $medio = match (strtolower(trim($medioEntrada))) {
            'yape' => MedioPago::Yape,
            'plin' => MedioPago::Plin,
            'tarjeta', 'pos' => MedioPago::Pos,
            'transferencia' => MedioPago::Transferencia,
            'efectivo', '' => MedioPago::Efectivo,
            default => throw ValidationException::withMessages([
                'status' => 'El medio de pago «'.$medioEntrada.'» solo puede registrarse desde la pasarela en línea.',
            ]),
        };

        $saldo = $this->pagos->saldoExigible($cuentaId);
        if ((float) $saldo <= 0.009) {
            return;
        }

        $this->pagos->registrarCobroPresencial($cuentaId, $medio, $saldo, (string) Str::uuid(), $actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function crearDesdePanel(array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::PedidoCrear) || $actor->puede(Permiso::ComandaCrear), 403);

        $tipo = (string) ($datos['order_type'] ?? $datos['modalidad'] ?? 'Para llevar');
        $esMesa = in_array($tipo, ['Mesa', 'salon'], true);
        $esDelivery = in_array($tipo, ['Delivery', 'delivery'], true);

        $items = array_map(static fn (array $item): array => [
            'variante_id' => (int) ($item['variante_id'] ?? $item['product_id'] ?? 0),
            'cantidad' => max(1, (int) ($item['cantidad'] ?? $item['quantity'] ?? 1)),
            'observacion' => $item['observacion'] ?? $item['notes'] ?? null,
            'opciones' => $item['opciones'] ?? $item['selected_options'] ?? [],
        ], is_array($datos['items'] ?? null) ? $datos['items'] : []);

        $claveEntrada = trim((string) ($datos['clave_idempotencia'] ?? ''));
        $clave = $claveEntrada !== '' ? $claveEntrada : (string) Str::uuid();

        if ($esMesa) {
            $mesaId = $this->resolverMesaId($datos);
            $ocupacion = DB::table('ocupaciones_mesa')->where('mesa_id', $mesaId)->whereNull('fin_en')->first();
            if ($ocupacion === null) {
                $apertura = $this->salon->abrirSesionMesa($mesaId, $actor);
                $sesionId = (int) $apertura['sesion_id'];
            } else {
                $sesionId = (int) $ocupacion->sesion_id;
            }
            $comanda = $this->salon->enviarComanda('sesion:'.$sesionId, $items, $clave, $actor);

            return [...$comanda, 'message' => 'Comanda presencial enviada a cocina.'];
        }

        abort_unless($actor->puede(Permiso::PedidoCrear), 403, 'No tienes permiso para registrar y confirmar pedidos de recojo o delivery.');

        $zonaId = isset($datos['zona_id']) && (int) $datos['zona_id'] > 0
            ? (int) $datos['zona_id']
            : (int) (DB::table('zonas_reparto')->where('activa', 1)->where('nombre', 'like', '%'.trim((string) ($datos['zone'] ?? '')).'%')->value('id')
                ?? DB::table('zonas_reparto')->where('activa', 1)->orderBy('id')->value('id')
                ?? 0);

        $resultado = $this->pedidos->crearPedidoMulticanal([
            'canal' => Canal::Web->value,
            'modalidad' => $esDelivery ? ModalidadPedido::Delivery->value : ModalidadPedido::Recojo->value,
            'cliente_id' => ! empty($datos['customer_id']) ? (int) $datos['customer_id'] : null,
            'nombre' => trim((string) ($datos['customer_name'] ?? 'Cliente mostrador')) ?: 'Cliente mostrador',
            'telefono' => trim((string) ($datos['recipient_phone'] ?? '999999999')) ?: '999999999',
            'consentimiento' => true,
            'zona_id' => $esDelivery ? $zonaId : null,
            'direccion' => $esDelivery ? (trim((string) ($datos['address_line'] ?? '')) ?: 'Dirección registrada en mostrador') : null,
            'items' => $items,
        ], $clave, $actor);

        $this->pedidos->cambiarEstadoPedido((int) $resultado['id'], 'confirmado', $actor);

        return [...$resultado, 'message' => 'Pedido registrado y confirmado correctamente.'];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverMesaId(array $datos): int
    {
        if (! empty($datos['mesa_id']) || ! empty($datos['table_id'])) {
            return (int) ($datos['mesa_id'] ?? $datos['table_id']);
        }
        $etiqueta = trim((string) ($datos['table_label'] ?? ''));
        if ($etiqueta !== '' && preg_match('/(\d+)/', $etiqueta, $m) === 1) {
            $num = str_pad((string) (int) $m[1], 2, '0', STR_PAD_LEFT);
            $id = DB::table('mesas')->whereIn('codigo', [$num, (string) (int) $m[1], $etiqueta])->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        abort(422, 'Debes seleccionar una mesa activa válida.');
    }
}
