<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Catalogo\CatalogoService;
use App\Services\Cocina\CocinaService;
use App\Services\Compartido\IdentidadService;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\CanalComercial;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\EstadoSesionConsumo;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoSolicitudAtencion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Controlador web y operativo del salón y QR de mesa (M06, RB-04 / RN-34).
 * El escaneo público consulta el estado. La confirmación del comensal abre la sesión de una mesa libre.
 */
class DiningController extends Controller
{
    public function __construct(
        private SalonService $salon,
        private CatalogoService $catalogo,
        private IdentidadService $identidad,
    ) {}

    public function show(string $token): Response
    {
        $this->salon->obtenerMesaPorToken($token);

        return Inertia::render('Restaurant/Table', [
            'tablePreview' => $this->salon->vistaPreviaQr($token),
            'qrToken' => $token,
            'catalog' => $this->conModelos3d($this->catalogo->catalogoPublico(CanalComercial::Presencial->value)),
        ]);
    }

    public function payment(): Response
    {
        return Inertia::render('Restaurant/TablePayment');
    }

    public function preview(string $token): JsonResponse
    {
        return response()->json($this->salon->vistaPreviaQr($token));
    }

    public function join(Request $request, string $token): JsonResponse
    {
        $tokenMiembroExistente = trim((string) $request->input('member_token', ''));
        if ($tokenMiembroExistente !== '') {
            try {
                $estadoExistente = $this->salon->estadoSesionPorToken($tokenMiembroExistente);
            } catch (HttpExceptionInterface $excepcion) {
                if (! in_array($excepcion->getStatusCode(), [401, 404], true)) {
                    throw $excepcion;
                }
                $estadoExistente = null;
            }

            if ($estadoExistente !== null) {
                $mesa = $this->salon->obtenerMesaPorToken($token);
                abort_unless((int) ($estadoExistente['mesa']['id'] ?? 0) === (int) $mesa->id, 403, 'La participación no corresponde a esta mesa.');

                return response()->json([
                    'ok' => true,
                    'member_token' => $tokenMiembroExistente,
                    ...$this->formatearSesionMesaUi($estadoExistente),
                ]);
            }
        }

        $datos = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'confirm' => ['accepted'],
        ], [
            'name.required' => 'Escribe tu nombre para ingresar a la mesa.',
            'confirm.accepted' => 'Confirma que estás en esta mesa para ingresar.',
        ]);

        $actor = $this->identidad->actor($request);
        $participante = $this->salon->unirPorQr($token, $actor, nombre: $datos['name']);
        $estado = $this->salon->estadoSesionPorToken($participante['token']);

        return response()->json([
            'ok' => true,
            'member_token' => $participante['token'],
            ...$this->formatearSesionMesaUi($estado),
        ]);
    }

    public function state(Request $request): JsonResponse
    {
        $token = (string) $request->header('X-Dining-Token', '');
        $estado = $this->salon->estadoSesionPorToken($token);

        return response()->json([
            'ok' => true,
            ...$this->formatearSesionMesaUi($estado),
        ]);
    }

    public function order(Request $request): JsonResponse
    {
        $token = (string) $request->header('X-Dining-Token', '');
        $validados = $request->validate([
            'checkout_key' => ['nullable', 'string', 'max:130'],
            'notes' => ['nullable', 'string', 'max:300'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
            'items.*.selected_options' => ['nullable', 'array'],
            'items.*.opciones' => ['nullable', 'array'],
        ]);

        $clave = trim((string) ($validados['checkout_key'] ?? $request->header('Idempotency-Key') ?? ''));
        if ($clave === '') {
            $clave = (string) Str::uuid();
        }
        $notaGeneral = isset($validados['notes']) && trim((string) $validados['notes']) !== ''
            ? trim((string) $validados['notes'])
            : null;

        $lineas = array_map(static function (array $i) use ($notaGeneral): array {
            $notaItem = isset($i['notes']) && trim((string) $i['notes']) !== '' ? trim((string) $i['notes']) : null;

            return [
                'variante_id' => (int) $i['product_id'],
                'cantidad' => (int) $i['quantity'],
                'observacion' => $notaItem ?? $notaGeneral,
                'opciones' => $i['opciones'] ?? $i['selected_options'] ?? [],
            ];
        }, $validados['items']);

        $this->salon->enviarComanda($token, $lineas, $clave, $this->identidad->actor($request));
        $estado = $this->salon->estadoSesionPorToken($token);

        return response()->json([
            'ok' => true,
            ...$this->formatearSesionMesaUi($estado),
        ]);
    }

    public function attention(Request $request): JsonResponse
    {
        $token = (string) $request->header('X-Dining-Token', '');
        $estadoPrevio = $this->salon->estadoSesionPorToken($token);
        $sesionId = (int) $estadoPrevio['sesion']['id'];

        $kind = (string) $request->input('kind', 'waiter');
        $tipo = match ($kind) {
            'bill' => TipoSolicitudAtencion::SolicitarCuenta,
            'help' => TipoSolicitudAtencion::Ayuda,
            default => TipoSolicitudAtencion::LlamarMozo,
        };

        $this->salon->solicitarAtencion($sesionId, $tipo, $this->identidad->actor($request), $token);
        $estado = $this->salon->estadoSesionPorToken($token);

        return response()->json([
            'ok' => true,
            ...$this->formatearSesionMesaUi($estado),
        ]);
    }

    public function floor(Request $request): JsonResponse
    {
        $actor = $this->exigirPersonal($request);
        $this->salon->asegurarCodigosQr();
        $mapa = $this->salon->mapaSalonEnVivo($actor);

        $tables = array_map(function (array $m): array {
            $estadoOperativo = match ($m['estado']) {
                EstadoMesa::Ocupada->value => ($m['sesion']['sesion']['estado'] ?? '') === EstadoSesionConsumo::CuentaSolicitada->value ? 'checkout' : 'open',
                EstadoMesa::PorLimpiar->value => 'cleaning',
                EstadoMesa::Inactiva->value => 'maintenance',
                default => 'available',
            };

            return [
                'id' => (int) $m['id'],
                'label' => (string) $m['etiqueta'],
                'table_number' => (int) $m['numero'],
                'operational_status' => $estadoOperativo,
                'zone' => $m['sector'],
                'capacity' => (int) $m['capacidad'],
                'qr_url' => $m['qr_url'],
                'visit' => $m['sesion'] !== null ? $this->formatearSesionMesaUi($m['sesion']) : null,
            ];
        }, $mapa['mesas']);

        return response()->json([
            'ok' => true,
            'tables' => $tables,
            'permissions' => $actor->permisos,
        ]);
    }

    public function action(
        Request $request,
        CocinaService $cocina,
        PagoService $pagos,
        PedidoService $pedidos,
    ): JsonResponse {
        $actor = $this->exigirPersonal($request);
        $accion = (string) $request->input('action', '');
        $mesaId = (int) $request->input('table_id', 0);
        $sesionId = (int) $request->input('session_id', 0);

        return match ($accion) {
            'open_table' => response()->json(['ok' => true, ...$this->salon->abrirSesionMesa($mesaId, $actor)]),
            'maintenance' => response()->json(['ok' => true, ...$this->salon->cambiarHabilitacionMesa($mesaId, $actor)]),
            'clean' => response()->json(['ok' => true, ...$this->salon->registrarLimpieza($mesaId, $actor)]),
            'acknowledge', 'resolve' => response()->json([
                'ok' => true,
                ...$this->salon->atenderSolicitud((int) $request->input('request_id', 0), $actor),
            ]),
            'reopen' => response()->json(['ok' => true, ...$this->salon->reabrirCuenta($sesionId, $actor)]),
            'checkout' => response()->json([
                'ok' => true,
                ...$this->salon->solicitarAtencion($sesionId, TipoSolicitudAtencion::SolicitarCuenta, $actor),
            ]),
            'close' => response()->json(['ok' => true, ...$this->salon->cerrarSesion($sesionId, $actor)]),
            'quick_order' => response()->json($this->registrarComandaMozo($request, $sesionId, $mesaId, $actor)),
            'pay' => response()->json($this->cobrarMesa($request, $sesionId, $pagos, $actor)),
            'status', 'deliver_all' => response()->json($this->actualizarEntregaSalon($request, $sesionId, $cocina, $pedidos, $actor, $accion === 'deliver_all')),
            'trip_start', 'trip_arrived' => response()->json(['ok' => true]),
            default => abort(422, "Acción de salón no reconocida: {$accion}."),
        };
    }

    public function tts(): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'fallback' => true,
            'message' => 'Síntesis local del navegador habilitada.',
        ]);
    }

    private function exigirPersonal(Request $request): Actor
    {
        $actor = $this->identidad->actor($request);
        abort_unless($actor !== null && $actor->esPersonal(), 403, 'Acceso exclusivo para personal autorizado.');

        return $actor;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function registrarComandaMozo(Request $request, int $sesionId, int $mesaId, Actor $actor): array
    {
        if ($sesionId <= 0 && $mesaId > 0) {
            $apertura = $this->salon->abrirSesionMesa($mesaId, $actor);
            $sesionId = (int) $apertura['sesion_id'];
        }
        $items = $request->input('items');
        if (! is_array($items) || $items === []) {
            $primeraVariante = (int) (DB::table('variantes_producto')->where('activa', 1)->orderBy('id')->value('id') ?? 0);
            abort_unless($primeraVariante > 0, 422, 'No hay variantes activas en el catálogo.');
            $items = [['variante_id' => $primeraVariante, 'cantidad' => 1]];
        } else {
            $items = array_map(static fn (array $i): array => [
                'variante_id' => (int) ($i['variante_id'] ?? $i['product_id'] ?? 0),
                'cantidad' => max(1, (int) ($i['cantidad'] ?? $i['quantity'] ?? 1)),
                'observacion' => $i['observacion'] ?? $i['notes'] ?? null,
                'opciones' => $i['opciones'] ?? $i['selected_options'] ?? [],
            ], $items);
        }

        $clave = trim((string) ($request->input('checkout_key') ?: Str::uuid()));

        return ['ok' => true, ...$this->salon->enviarComanda('sesion:'.$sesionId, $items, $clave, $actor)];
    }

    /**
     * @return array<string, mixed>
     */
    private function cobrarMesa(Request $request, int $sesionId, PagoService $pagos, Actor $actor): array
    {
        $cuentaId = (int) (DB::table('cuentas')->where('sesion_id', $sesionId)->value('id') ?? 0);
        abort_unless($cuentaId > 0, 404, 'Cuenta de sesión no encontrada.');

        $medioRaw = strtolower(trim((string) $request->input('method', 'efectivo')));
        $medio = match ($medioRaw) {
            'yape', 'yape/plin' => MedioPago::Yape,
            'plin' => MedioPago::Plin,
            'pos', 'pos_fisico', 'card', 'tarjeta' => MedioPago::Pos,
            'transferencia' => MedioPago::Transferencia,
            default => MedioPago::Efectivo,
        };

        $cerrarSesion = $request->boolean('close_session', true);

        return DB::transaction(function () use ($request, $sesionId, $cuentaId, $pagos, $actor, $medio, $cerrarSesion): array {
            $saldo = $pagos->saldoExigible($cuentaId);
            if ((float) $saldo > 0.009) {
                $monto = $request->filled('amount') ? (string) $request->input('amount') : $saldo;
                $pagos->registrarCobroPresencial($cuentaId, $medio, $monto, (string) Str::uuid(), $actor);
            }

            if ((float) $pagos->saldoExigible($cuentaId) <= 0.009 && $cerrarSesion && $actor->puede(Permiso::MesaAtender)) {
                $hayPendientesCocina = DB::table('preparaciones as pr')
                    ->join('detalles_pedido as dp', 'dp.id', '=', 'pr.detalle_id')
                    ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
                    ->where('p.cuenta_id', $cuentaId)
                    ->whereNotIn('pr.estado', [EstadoPreparacion::Servida->value, EstadoPreparacion::Cancelada->value])
                    ->exists();
                if (! $hayPendientesCocina) {
                    $this->salon->cerrarSesion($sesionId, $actor);
                }
            }

            return ['ok' => true, 'saldo_restante' => $pagos->saldoExigible($cuentaId)];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function actualizarEntregaSalon(
        Request $request,
        int $sesionId,
        CocinaService $cocina,
        PedidoService $pedidos,
        Actor $actor,
        bool $entregarTodo,
    ): array {
        if ($entregarTodo) {
            $cuentaId = (int) (DB::table('cuentas')->where('sesion_id', $sesionId)->value('id') ?? 0);
            $puedePreparar = $actor->puede(Permiso::PreparacionActualizar);

            $consulta = DB::table('preparaciones as pr')
                ->join('detalles_pedido as dp', 'dp.id', '=', 'pr.detalle_id')
                ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
                ->where('p.cuenta_id', $cuentaId);

            if ($puedePreparar) {
                $consulta->whereNotIn('pr.estado', [EstadoPreparacion::Servida->value, EstadoPreparacion::Cancelada->value]);
            } else {
                $consulta->where('pr.estado', EstadoPreparacion::Lista->value);
            }

            $preps = $consulta->pluck('pr.id');

            if ($preps->isEmpty() && ! $puedePreparar) {
                abort(409, 'Aún no hay platos listos en cocina para entregar en esta mesa.');
            }

            foreach ($preps as $prepId) {
                $actual = (string) DB::table('preparaciones')->where('id', $prepId)->value('estado');
                $secuencia = [
                    EstadoPreparacion::Registrada->value => EstadoPreparacion::Aceptada,
                    EstadoPreparacion::Aceptada->value => EstadoPreparacion::EnPreparacion,
                    EstadoPreparacion::EnPreparacion->value => EstadoPreparacion::Lista,
                    EstadoPreparacion::Lista->value => EstadoPreparacion::Servida,
                ];
                while (isset($secuencia[$actual])) {
                    $siguiente = $secuencia[$actual];
                    $cocina->actualizarEstadoPreparacion((int) $prepId, $siguiente, $actor);
                    $actual = $siguiente->value;
                }
            }

            return ['ok' => true];
        }

        $pedidoId = (int) $request->input('order_id', 0);
        if ($pedidoId > 0 && $request->filled('status')) {
            return ['ok' => true, ...$pedidos->cambiarEstadoPedido($pedidoId, (string) $request->input('status'), $actor)];
        }

        return ['ok' => true];
    }

    /**
     * @param  array<string, mixed>  $estado
     * @return array<string, mixed>
     */
    private function formatearSesionMesaUi(array $estado): array
    {
        $pedidosUi = array_map(static function (array $ped): array {
            $estadoUi = match ($ped['estado']) {
                EstadoPedido::Listo->value => 'Listo',
                EstadoPedido::Entregado->value => 'Entregado',
                EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value => 'Cancelado',
                default => 'Preparando',
            };

            return [
                'id' => (int) $ped['id'],
                'order_number' => (string) $ped['codigo'],
                'status' => $estadoUi,
                'total' => (float) $ped['total'],
                'created_at' => $ped['creado_en'],
                'mine' => (bool) ($ped['es_mio'] ?? false),
                'is_mine' => (bool) ($ped['es_mio'] ?? false),
                'items' => array_map(static fn (array $d): array => [
                    'id' => (int) $d['id'],
                    'quantity' => (int) $d['cantidad'],
                    'product_name' => (string) $d['descripcion_snapshot'],
                    'notes' => $d['observacion'],
                    'price' => (float) $d['precio_unitario'],
                    'subtotal' => (float) $d['subtotal'],
                    'line_total' => (float) $d['subtotal'],
                ], $ped['detalles'] ?? []),
            ];
        }, $estado['pedidos'] ?? []);

        $solicitudesUi = array_map(static fn (array $s): array => [
            'id' => (int) $s['id'],
            'kind' => match ($s['tipo']) {
                TipoSolicitudAtencion::SolicitarCuenta->value => 'bill',
                TipoSolicitudAtencion::Ayuda->value => 'help',
                TipoSolicitudAtencion::LlegadaQr->value => 'arrival',
                default => 'waiter',
            },
            'status' => $s['estado'] === 'atendida' ? 'resolved' : ($s['estado'] === 'en_atencion' ? 'acknowledged' : 'pending'),
        ], $estado['solicitudes_atencion'] ?? []);

        $miembrosUi = array_map(static fn (array $p): array => [
            'id' => (string) $p['id'],
            'name' => (string) $p['nombre'],
        ], $estado['participantes'] ?? []);

        $totales = $estado['totales'] ?? ['total' => '0.00', 'pagado' => '0.00', 'saldo_exigible' => '0.00'];
        $estadoSesionRaw = (string) ($estado['sesion']['estado'] ?? 'abierta');
        $estadoVisita = match ($estadoSesionRaw) {
            EstadoSesionConsumo::CuentaSolicitada->value => 'checkout',
            EstadoSesionConsumo::Pagada->value => 'paid',
            EstadoSesionConsumo::Cerrada->value => 'closed',
            default => 'open',
        };

        return [
            'table' => $estado['mesa'] !== null ? [
                'id' => (int) $estado['mesa']['id'],
                'number' => (int) $estado['mesa']['numero'],
                'label' => (string) $estado['mesa']['etiqueta'],
            ] : null,
            'visit' => [
                'id' => (int) ($estado['sesion']['id'] ?? 0),
                'status' => $estadoVisita,
                'started_at' => $estado['sesion']['abierta_en'] ?? null,
                'elapsed_seconds' => (int) ($estado['sesion']['segundos_transcurridos'] ?? 0),
            ],
            'members' => $miembrosUi,
            'orders' => $pedidosUi,
            'requests' => $solicitudesUi,
            'trips' => [],
            'total' => (float) ($totales['total'] ?? 0),
            'paid' => (float) ($totales['pagado'] ?? 0),
            'balance' => (float) ($totales['saldo_exigible'] ?? 0),
            'my_total' => (float) ($estado['mi_consumo'] ?? 0),
            'my_balance' => (float) ($estado['mi_consumo'] ?? 0),
            'niubiz_available' => (bool) ($estado['pasarela_disponible'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed>
     */
    private function conModelos3d(array $catalog): array
    {
        $models = (array) config('dining.product_models', []);
        $catalog['products'] = array_map(static function (array $product) use ($models): array {
            $product['model_url'] = $models[$product['id']] ?? null;

            return $product;
        }, $catalog['products'] ?? []);

        return $catalog;
    }
}
