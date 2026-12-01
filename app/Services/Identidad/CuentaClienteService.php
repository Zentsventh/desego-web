<?php

namespace App\Services\Identidad;

use App\Services\Catalogo\CatalogoService;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\IdentidadService;
use App\Services\Compartido\ParametrosNegocio;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoDespacho;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\EstadoSolicitudPrivacidad;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoSolicitudPrivacidad;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Servicio de cuenta personal del cliente (M02 CRM): perfil, direcciones, preferencias,
 * consentimientos, solicitudes de privacidad (Ley N.º 29733), comprobantes y administración CRM.
 */
class CuentaClienteService
{
    public function __construct(
        private IdentidadService $identidad,
        private Auditoria $auditoria,
    ) {}

    public function cliente(): object
    {
        $actor = $this->identidad->actor();
        abort_unless($actor !== null, 401);
        abort_unless($actor->clienteId !== null, 403);
        $cliente = DB::table('clientes')->where('id', $actor->clienteId)->where('estado', 'activo')->first();
        abort_unless($cliente !== null, 403);

        return $cliente;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(): array
    {
        $cliente = $this->cliente();
        $preferencias = $this->preferencias($cliente);
        $pedidos = DB::table('pedidos')->where('cliente_id', $cliente->id)->orderByDesc('id')->limit(100)->get();

        $orders = $pedidos->map(function (object $pedido): array {
            $items = DB::table('detalles_pedido')->where('pedido_id', $pedido->id)->get()->map(function (object $item): array {
                $extra = (float) DB::table('opciones_detalle_pedido')
                    ->where('detalle_id', $item->id)
                    ->selectRaw('COALESCE(SUM(cantidad * precio_unitario), 0) as total')
                    ->value('total');

                return [
                    'id' => (int) $item->id,
                    'product_id' => (int) $item->variante_id,
                    'product_name' => (string) $item->descripcion_snapshot,
                    'quantity' => (int) $item->cantidad,
                    'unit_price' => (float) $item->precio_unitario,
                    'notes' => $item->observacion,
                    'line_total' => round(((float) $item->precio_unitario - (float) $item->descuento_unitario + $extra) * (int) $item->cantidad, 2),
                ];
            });

            $despacho = DB::table('despachos')->where('pedido_id', $pedido->id)->first();
            $total = round($items->sum('line_total') + (float) ($despacho->tarifa_aplicada ?? 0), 2);
            $cuenta = DB::table('cuentas')->where('id', $pedido->cuenta_id)->first();
            $pagado = $cuenta !== null && $cuenta->estado === EstadoCuenta::Pagada->value;
            $estado = EstadoPedido::from((string) $pedido->estado);
            $estadoVista = match ($estado) {
                EstadoPedido::Borrador, EstadoPedido::PendienteConfirmacion => 'Pendiente',
                EstadoPedido::Confirmado, EstadoPedido::EnPreparacion => 'Preparando',
                EstadoPedido::Listo => $despacho?->estado === EstadoDespacho::EnRuta->value ? 'En reparto' : 'Listo',
                EstadoPedido::Entregado => 'Entregado',
                EstadoPedido::Cancelado, EstadoPedido::Rechazado => 'Cancelado',
            };

            return [
                'id' => (int) $pedido->id,
                'order_number' => PedidoService::formatearNumero((int) $pedido->id),
                'order_type' => match (ModalidadPedido::from((string) $pedido->modalidad)) {
                    ModalidadPedido::Delivery => 'Delivery',
                    ModalidadPedido::Recojo => 'Para llevar',
                    ModalidadPedido::Salon => 'Mesa',
                },
                'status' => $estadoVista,
                'has_dining_session' => $cuenta?->sesion_id !== null,
                'payment_status' => $pagado ? 'Pagado' : 'Pendiente',
                'created_at' => ApiRespuesta::fechaIso((string) $pedido->creado_en) ?? (string) $pedido->creado_en,
                'subtotal' => round($items->sum('line_total'), 2),
                'discount' => 0,
                'total' => $total,
                'items' => $items->all(),
                'delivery' => $despacho === null ? null : [
                    'address_line' => (string) $despacho->direccion_snapshot,
                    'delivery_status' => (string) $despacho->estado,
                ],
            ];
        })->all();

        $niubizDisponible = app(PagoService::class)->disponiblePasarela();
        $plazoHoras = max(0, (int) app(ParametrosNegocio::class)->reservas()['plazo_cancelacion_horas']);
        $ahoraUtc = CarbonImmutable::now('UTC');
        $reservaIdsCliente = DB::table('reservas')
            ->where('cliente_id', $cliente->id)
            ->orderByDesc('id')
            ->pluck('id')
            ->map(static fn (mixed $v): int => (int) $v)
            ->all();

        $mesasPorReserva = [];
        if ($reservaIdsCliente !== []) {
            $bloqueosCli = DB::table('bloqueos_mesa as b')
                ->join('mesas as m', 'm.id', '=', 'b.mesa_id')
                ->whereIn('b.reserva_id', $reservaIdsCliente)
                ->whereIn('b.estado', ['retenido', 'confirmado'])
                ->orderBy('b.id')
                ->get(['b.reserva_id', 'm.codigo']);
            foreach ($bloqueosCli as $b) {
                $mesasPorReserva[(int) $b->reserva_id][] = 'Mesa '.str_pad((string) $b->codigo, 2, '0', STR_PAD_LEFT);
            }
        }

        $pagosPorReservaCli = [];
        if ($reservaIdsCliente !== []) {
            $pagosCli = DB::table('pagos')
                ->whereIn('reserva_id', $reservaIdsCliente)
                ->where('estado', EstadoPago::Aprobado->value)
                ->get(['reserva_id', 'monto']);
            foreach ($pagosCli as $p) {
                $rid = (int) $p->reserva_id;
                $pagosPorReservaCli[$rid] = round(($pagosPorReservaCli[$rid] ?? 0.0) + (float) $p->monto, 2);
            }
        }

        $reservas = DB::table('reservas')
            ->where('cliente_id', $cliente->id)
            ->orderByDesc('id')
            ->get(['id', 'personas', 'inicio_en', 'estado', 'anticipo_requerido'])
            ->map(static function (object $reserva) use ($ahoraUtc, $plazoHoras, $mesasPorReserva, $pagosPorReservaCli): array {
                $rid = (int) $reserva->id;
                $estado = EstadoReserva::from((string) $reserva->estado);
                $dentroDelPlazo = $plazoHoras === 0 || $ahoraUtc->lessThanOrEqualTo(
                    CarbonImmutable::parse((string) $reserva->inicio_en, 'UTC')->subHours($plazoHoras),
                );
                $puedeGestionar = $estado->puedePasarA(EstadoReserva::Cancelada);
                $anticipoPagado = $pagosPorReservaCli[$rid] ?? 0.0;

                return [
                    'id' => $rid,
                    'reservation_code' => ReservaService::formatearCodigo($rid),
                    'guest_count' => (int) $reserva->personas,
                    'reservation_at' => (string) $reserva->inicio_en,
                    'tables' => array_values(array_unique($mesasPorReserva[$rid] ?? [])),
                    'advance_amount' => $anticipoPagado,
                    'payment_status' => $anticipoPagado > 0
                        ? 'Pagado'
                        : ((int) $reserva->anticipo_requerido === 1 ? 'Pendiente' : 'Sin anticipo'),
                    'status' => match ($estado) {
                        EstadoReserva::Retenida => 'Pendiente',
                        EstadoReserva::Confirmada => 'Confirmada',
                        EstadoReserva::Atendida => 'Sentada',
                        EstadoReserva::Finalizada => 'Completada',
                        EstadoReserva::Expirada => 'EXPIRED',
                        EstadoReserva::Cancelada => 'Cancelada',
                    },
                    'can_cancel' => $puedeGestionar && ($estado === EstadoReserva::Retenida || $dentroDelPlazo),
                    'can_reschedule' => $puedeGestionar && $dentroDelPlazo,
                ];
            })
            ->all();
        $consentimientos = DB::table('consentimientos_cliente')
            ->where('cliente_id', $cliente->id)
            ->orderByDesc('id')
            ->get()
            ->map(static fn (object $c): array => [
                'id' => (int) $c->id,
                'finalidad' => (string) $c->finalidad,
                'concedido' => (bool) $c->concedido,
                'registrado_en' => ApiRespuesta::fechaIso((string) $c->registrado_en),
                'revocado_en' => ApiRespuesta::fechaIso($c->revocado_en),
            ])
            ->all();

        $solicitudesPrivacidad = DB::table('solicitudes_privacidad')
            ->where('cliente_id', $cliente->id)
            ->orderByDesc('id')
            ->get()
            ->map(static fn (object $s): array => [
                'id' => (int) $s->id,
                'tipo' => (string) $s->tipo,
                'estado' => (string) $s->estado,
                'solicitada_en' => ApiRespuesta::fechaIso((string) $s->solicitada_en),
                'atendida_en' => ApiRespuesta::fechaIso($s->atendida_en),
            ])
            ->all();

        return [
            'customer' => [
                'id' => (int) $cliente->id,
                'full_name' => (string) $cliente->nombre,
                'phone' => $cliente->telefono,
                'email' => $cliente->correo,
                'customer_code' => 'CLI-'.str_pad((string) $cliente->id, 6, '0', STR_PAD_LEFT),
                'document_type' => $preferencias['document_type'] ?? null,
                'document_number' => $preferencias['document_number'] ?? null,
                'birth_date' => $preferencias['birth_date'] ?? null,
                'avatar_url' => $preferencias['avatar_url'] ?? null,
                'canal_contacto_preferido' => $cliente->canal_contacto_preferido,
            ],
            'stats' => [
                'orders_count' => DB::table('pedidos')->where('cliente_id', $cliente->id)->count(),
                'total_spent' => $this->importePagado((int) $cliente->id),
                'active_reservations' => DB::table('reservas')
                    ->where('cliente_id', $cliente->id)
                    ->whereIn('estado', ['retenida', 'confirmada'])
                    ->count(),
            ],
            'orders' => $orders,
            'addresses' => $this->direcciones($cliente),
            'reservations' => $reservas,
            'frequent_products' => [],
            'favorites' => [],
            'reviews' => [],
            'tickets' => [],
            'loyalty' => ['points_balance' => 0, 'lifetime_earned' => 0, 'lifetime_redeemed' => 0, 'tier' => '', 'points_to_next_tier' => 0, 'rewards' => [], 'redemptions' => [], 'transactions' => []],
            'consentimientos' => $consentimientos,
            'solicitudes_privacidad' => $solicitudesPrivacidad,
            'payment_methods' => array_values($preferencias['payment_methods'] ?? []),
            'niubiz_available' => $niubizDisponible,
            'payment_method_options' => app(CatalogoService::class)->opcionesMetodosPago($niubizDisponible),
            'preferences' => array_merge([
                'show_notification_badge' => true,
                'desktop_notifications' => false,
                'sound_notifications' => false,
                'order_emails' => false,
                'promo_emails' => false,
                'preferred_payment' => 'Pago en efectivo',
            ], $preferencias['settings'] ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, message: string}
     */
    public function guardarPerfil(array $input): array
    {
        $cliente = $this->cliente();
        $datos = Validator::make($input, [
            'name' => ['required', 'string', 'min:3', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'canal_contacto_preferido' => ['nullable', 'in:web,whatsapp,correo,telefono'],
            'document_type' => ['nullable', 'in:DNI,RUC,CE,PASAPORTE,OTRO,SIN_DOCUMENTO'],
            'document_number' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'avatar_url' => ['nullable', 'string', 'max:500'],
        ])->validate();

        $preferencias = array_merge(
            $this->preferencias($cliente),
            array_diff_key($datos, array_flip(['name', 'phone', 'canal_contacto_preferido'])),
        );

        DB::table('clientes')->where('id', $cliente->id)->update([
            'nombre' => $datos['name'],
            'telefono' => $datos['phone'] ?? $cliente->telefono,
            'canal_contacto_preferido' => $datos['canal_contacto_preferido'] ?? $cliente->canal_contacto_preferido,
            'preferencias_declaradas' => json_encode($preferencias, JSON_THROW_ON_ERROR),
        ]);

        $this->identidad->olvidar();
        $this->auditoria->registrar($cliente->usuario_id ? (int) $cliente->usuario_id : null, 'crm.perfil_actualizado', 'clientes', (int) $cliente->id);

        return ['ok' => true, 'message' => 'Perfil actualizado correctamente.'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, message: string}
     */
    public function cambiarClave(array $input): array
    {
        $cliente = $this->cliente();
        $datos = Validator::make($input, [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:10', 'max:4096', 'confirmed'],
        ])->validate();

        $hash = DB::table('usuarios')->where('id', $cliente->usuario_id)->value('clave_hash');
        if (! is_string($hash) || ! Hash::check($datos['current_password'], $hash)) {
            throw ValidationException::withMessages(['current_password' => 'La contraseña actual no es correcta.']);
        }

        DB::transaction(function () use ($cliente, $datos): void {
            DB::table('usuarios')->where('id', $cliente->usuario_id)->update(['clave_hash' => Hash::make($datos['password'])]);
            $this->identidad->revocarSesionesUsuario((int) $cliente->usuario_id);
        });

        if (request()->hasSession()) {
            $this->identidad->establecerSesionWeb(request(), (int) $cliente->usuario_id);
        }

        $this->auditoria->registrar((int) $cliente->usuario_id, 'auth.clave_actualizada', 'usuarios', (int) $cliente->usuario_id);

        return ['ok' => true, 'message' => 'Contraseña actualizada correctamente.'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, id: int, message: string}
     */
    public function guardarDireccion(array $input): array
    {
        $cliente = $this->cliente();
        $datos = Validator::make($input, [
            'id' => ['nullable', 'integer', 'min:1'],
            'label' => ['nullable', 'string', 'max:50'],
            'district' => ['required', 'string', 'max:90'],
            'address_line' => ['required', 'string', 'min:5', 'max:240'],
            'reference' => ['nullable', 'string', 'max:240'],
        ])->validate();

        $valores = [
            'etiqueta' => $datos['label'] ?? null,
            'distrito' => $datos['district'],
            'direccion' => $datos['address_line'],
            'referencia' => $datos['reference'] ?? null,
            'activa' => 1,
        ];

        if (! empty($datos['id'])) {
            $query = DB::table('direcciones_cliente')->where('id', $datos['id'])->where('cliente_id', $cliente->id);
            abort_unless($query->exists(), 404);
            $query->update($valores);
            $direccionId = (int) $datos['id'];
        } else {
            $direccionId = (int) DB::table('direcciones_cliente')->insertGetId([
                'cliente_id' => $cliente->id,
                ...$valores,
            ]);
        }

        if (! empty($input['is_default'])) {
            $this->predeterminarDireccion($direccionId);
        }

        return ['ok' => true, 'id' => $direccionId, 'message' => 'Dirección guardada correctamente.'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function direcciones(object $cliente): array
    {
        $predeterminada = $this->preferencias($cliente)['direccion_predeterminada'] ?? null;

        return DB::table('direcciones_cliente')
            ->where('cliente_id', $cliente->id)
            ->where('activa', 1)
            ->orderBy('id')
            ->get(['id', 'etiqueta as label', 'distrito as district', 'direccion as address_line', 'referencia as reference'])
            ->map(static fn (object $fila): array => [
                ...(array) $fila,
                'id' => (int) $fila->id,
                'is_default' => (int) $fila->id === (int) $predeterminada,
            ])
            ->all();
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function predeterminarDireccion(int $id): array
    {
        $cliente = $this->cliente();
        abort_unless(
            DB::table('direcciones_cliente')->where('id', $id)->where('cliente_id', $cliente->id)->where('activa', 1)->exists(),
            404,
            'Dirección no encontrada.',
        );

        $preferencias = $this->preferencias($cliente);
        $preferencias['direccion_predeterminada'] = $id;
        $this->guardarMetadatos($cliente, $preferencias);

        return ['ok' => true, 'message' => 'Dirección predeterminada actualizada.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function eliminarDireccion(int $id): array
    {
        $cliente = $this->cliente();
        $afectadas = DB::table('direcciones_cliente')
            ->where('id', $id)
            ->where('cliente_id', $cliente->id)
            ->update(['activa' => 0]);

        abort_unless($afectadas > 0, 404, 'Dirección no encontrada.');

        return ['ok' => true, 'message' => 'Dirección eliminada correctamente.'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, message: string}
     */
    public function guardarPreferencias(array $input): array
    {
        $datos = Validator::make($input, [
            'show_notification_badge' => ['sometimes', 'boolean'],
            'desktop_notifications' => ['sometimes', 'boolean'],
            'sound_notifications' => ['sometimes', 'boolean'],
            'order_emails' => ['sometimes', 'boolean'],
            'promo_emails' => ['sometimes', 'boolean'],
            'preferred_payment' => ['nullable', 'string', 'max:50'],
        ])->validate();

        $cliente = $this->cliente();
        $preferencias = $this->preferencias($cliente);
        $preferencias['settings'] = array_merge($preferencias['settings'] ?? [], $datos);
        $this->guardarMetadatos($cliente, $preferencias);

        if (array_key_exists('promo_emails', $datos)) {
            $this->registrarConsentimiento('comunicaciones_comerciales', (bool) $datos['promo_emails']);
        }

        return ['ok' => true, 'message' => 'Preferencias guardadas correctamente.'];
    }

    /**
     * Registra o revoca un consentimiento explícito del cliente en `consentimientos_cliente` (Ley N.º 29733).
     *
     * @return array{ok: bool, id: int, message: string}
     */
    public function registrarConsentimiento(string $finalidad, bool $concedido): array
    {
        $cliente = $this->cliente();
        $ahoraUtc = CarbonImmutable::now('UTC');
        $finalidadLimpia = mb_substr(trim($finalidad), 0, 100);
        abort_if($finalidadLimpia === '', 422, 'Debes indicar la finalidad del consentimiento.');

        if (! $concedido) {
            DB::table('consentimientos_cliente')
                ->where('cliente_id', $cliente->id)
                ->where('finalidad', $finalidadLimpia)
                ->whereNull('revocado_en')
                ->update(['concedido' => 0, 'revocado_en' => $ahoraUtc]);
        }

        $id = (int) DB::table('consentimientos_cliente')->insertGetId([
            'cliente_id' => $cliente->id,
            'finalidad' => $finalidadLimpia,
            'concedido' => $concedido ? 1 : 0,
            'registrado_en' => $ahoraUtc,
            'revocado_en' => $concedido ? null : $ahoraUtc,
        ]);

        $this->auditoria->registrar($cliente->usuario_id ? (int) $cliente->usuario_id : null, 'privacidad.consentimiento', 'consentimientos_cliente', $id, [
            'finalidad' => $finalidadLimpia,
            'concedido' => $concedido,
        ]);

        return ['ok' => true, 'id' => $id, 'message' => 'Consentimiento actualizado correctamente.'];
    }

    /**
     * Registra una solicitud ARCO / privacidad en `solicitudes_privacidad` y desactiva el acceso si aplica.
     *
     * @return array{ok: bool, id: int, message: string}
     */
    public function solicitarPrivacidad(string $tipoEntrada, bool $cerrarAcceso = false): array
    {
        $cliente = $this->cliente();
        $tipo = in_array($tipoEntrada, TipoSolicitudPrivacidad::valores(), true)
            ? $tipoEntrada
            : TipoSolicitudPrivacidad::Cancelacion->value;
        $ahoraUtc = CarbonImmutable::now('UTC');

        $solicitudId = DB::transaction(function () use ($cliente, $tipo, $cerrarAcceso, $ahoraUtc): int {
            $id = (int) DB::table('solicitudes_privacidad')->insertGetId([
                'cliente_id' => $cliente->id,
                'tipo' => $tipo,
                'estado' => EstadoSolicitudPrivacidad::Recibida->value,
                'solicitada_en' => $ahoraUtc,
                'atendida_en' => null,
                'responsable_id' => null,
            ]);

            if ($cerrarAcceso && $cliente->usuario_id !== null) {
                DB::table('usuarios')->where('id', $cliente->usuario_id)->update([
                    'estado' => EstadoUsuario::Inactivo->value,
                ]);
                $this->identidad->revocarSesionesUsuario((int) $cliente->usuario_id);
            }

            $this->auditoria->registrar($cliente->usuario_id ? (int) $cliente->usuario_id : null, 'privacidad.solicitud_creada', 'solicitudes_privacidad', $id, [
                'tipo' => $tipo,
                'cerrar_acceso' => $cerrarAcceso,
            ]);

            return $id;
        });

        if ($cerrarAcceso && request()->hasSession()) {
            $this->identidad->cerrarSesionWeb(request());
        }

        return [
            'ok' => true,
            'id' => $solicitudId,
            'message' => 'Tu solicitud de privacidad fue registrada correctamente.',
        ];
    }

    /**
     * Construye los datos verificados de la constancia/comprobante de un pedido perteneciente al cliente.
     *
     * @return array<string, mixed>
     */
    public function comprobantePedido(int $pedidoId): array
    {
        $cliente = $this->cliente();
        $pedido = DB::table('pedidos')->where('id', $pedidoId)->where('cliente_id', $cliente->id)->first();
        abort_unless($pedido !== null, 404, 'Pedido no encontrado.');

        $detalles = DB::table('detalles_pedido')->where('pedido_id', $pedidoId)->orderBy('id')->get();
        $items = [];
        $subtotal = 0.0;
        $descuentoTotal = 0.0;

        foreach ($detalles as $det) {
            $opciones = DB::table('opciones_detalle_pedido as od')
                ->join('opciones_producto as o', 'o.id', '=', 'od.opcion_id')
                ->where('od.detalle_id', $det->id)
                ->get(['o.nombre as name', 'od.precio_unitario as price_delta', 'od.cantidad'])
                ->map(static fn (object $o): array => [
                    'name' => (string) $o->name,
                    'price_delta' => round((float) $o->price_delta * (int) $o->cantidad, 2),
                ])
                ->all();

            $extra = array_sum(array_column($opciones, 'price_delta'));
            $unit = max(0.0, (float) $det->precio_unitario - (float) $det->descuento_unitario + $extra);
            $lineTotal = round($unit * (int) $det->cantidad, 2);
            $subtotal += $lineTotal;
            $descuentoTotal += round((float) $det->descuento_unitario * (int) $det->cantidad, 2);

            $items[] = (object) [
                'quantity' => (int) $det->cantidad,
                'product_name' => (string) $det->descripcion_snapshot,
                'selected_options' => $opciones,
                'notes' => $det->observacion,
                'unit_price' => $unit,
                'line_total' => $lineTotal,
            ];
        }

        $despacho = DB::table('despachos as d')
            ->leftJoin('zonas_reparto as zr', 'zr.id', '=', 'd.zona_id')
            ->where('d.pedido_id', $pedidoId)
            ->select(['d.*', 'zr.nombre as zona_nombre'])
            ->first();

        $envio = round((float) ($despacho->tarifa_aplicada ?? 0), 2);
        $total = round($subtotal + $envio, 2);

        $pagoAprobado = DB::table('pagos')
            ->where('cuenta_id', $pedido->cuenta_id)
            ->where('estado', EstadoPago::Aprobado->value)
            ->orderByDesc('id')
            ->first();

        $comprobante = DB::table('comprobantes')
            ->where('cuenta_id', $pedido->cuenta_id)
            ->where('estado', 'emitido')
            ->orderByDesc('id')
            ->first();

        $local = app(ParametrosNegocio::class)->datosRestaurante();

        return [
            'restaurant' => [
                'name' => $local['nombre'],
                'address' => $local['direccion'].', '.$local['distrito'],
                'whatsapp' => $local['telefono'],
            ],
            'customer' => (object) [
                'full_name' => (string) $cliente->nombre,
            ],
            'order' => (object) [
                'id' => $pedidoId,
                'order_number' => PedidoService::formatearNumero($pedidoId),
                'customer_name' => (string) $cliente->nombre,
                'created_at' => CarbonImmutable::parse((string) $pedido->creado_en, 'UTC')->setTimezone('America/Lima')->format('d/m/Y H:i'),
                'order_type' => $pedido->modalidad === 'salon' ? 'Mesa' : ($pedido->modalidad === 'delivery' ? 'Delivery' : 'Para llevar'),
                'status' => ucfirst(str_replace('_', ' ', (string) $pedido->estado)),
                'payment_status' => $pagoAprobado !== null ? 'Pagado' : 'Pendiente',
                'payment_method' => $pagoAprobado !== null ? strtoupper((string) $pagoAprobado->medio) : 'Por confirmar',
                'payment_preference' => null,
                'subtotal' => round($subtotal + $descuentoTotal, 2),
                'discount' => round($descuentoTotal, 2),
                'delivery_fee' => $envio,
                'total' => $total,
            ],
            'invoice' => $comprobante !== null ? (object) [
                'invoice_number' => $comprobante->serie.'-'.$comprobante->numero,
            ] : null,
            'delivery' => $despacho !== null ? (object) [
                'address_line' => (string) $despacho->direccion_snapshot,
                'zone' => $despacho->zona_nombre,
                'recipient_phone' => (string) ($cliente->telefono ?? ''),
                'delivery_fee' => $envio,
            ] : null,
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, message: string}
     */
    public function guardarMetodoPago(array $input): array
    {
        $datos = Validator::make($input, [
            'id' => ['nullable', 'uuid'],
            'type' => ['required', 'in:cash,card_pickup,card_delivery,cash_change,niubiz,yape'],
            'label' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:160'],
            'change_amount' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'is_default' => ['sometimes', 'boolean'],
        ])->validate();

        $cliente = $this->cliente();
        $preferencias = $this->preferencias($cliente);
        $metodos = $preferencias['payment_methods'] ?? [];
        if (! empty($datos['id'])) {
            abort_unless(isset($metodos[$datos['id']]), 404);
        }
        $id = $datos['id'] ?? (string) Str::uuid();
        $predeterminado = ! empty($datos['is_default']) || $metodos === [];
        if ($predeterminado) {
            foreach ($metodos as &$metodo) {
                $metodo['is_default'] = false;
            }
            unset($metodo);
        }
        $codigos = [
            'cash' => 'Pago en efectivo',
            'card_pickup' => 'Tarjeta al recoger',
            'card_delivery' => 'Tarjeta al repartidor',
            'cash_change' => 'Efectivo con vuelto',
            'niubiz' => 'Niubiz',
            'yape' => 'Yape / Plin',
        ];
        $metodos[$id] = [...$datos, 'id' => $id, 'code' => $codigos[$datos['type']], 'is_default' => $predeterminado];
        $preferencias['payment_methods'] = $metodos;
        $this->guardarMetadatos($cliente, $preferencias);

        return ['ok' => true, 'message' => 'Preferencia de pago guardada.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function actualizarMetodoPago(string $id, bool $eliminar = false): array
    {
        $cliente = $this->cliente();
        $preferencias = $this->preferencias($cliente);
        $metodos = $preferencias['payment_methods'] ?? [];
        abort_unless(isset($metodos[$id]), 404);
        if ($eliminar) {
            unset($metodos[$id]);
        } else {
            foreach ($metodos as $clave => &$metodo) {
                $metodo['is_default'] = $clave === $id;
            }
            unset($metodo);
        }
        $preferencias['payment_methods'] = $metodos;
        $this->guardarMetadatos($cliente, $preferencias);

        return ['ok' => true, 'message' => 'Preferencia de pago actualizada.'];
    }

    /**
     * Listado administrativo CRM de clientes y solicitudes de privacidad para `ClientesSeccion`.
     *
     * @return array<string, mixed>
     */
    public function listarClientesAdmin(Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::ClienteVer), 403);

        $clientesRows = DB::table('clientes')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $conteosPedidos = DB::table('pedidos')
            ->whereNotNull('cliente_id')
            ->groupBy('cliente_id')
            ->selectRaw('cliente_id, COUNT(*) as total')
            ->pluck('total', 'cliente_id');

        $clientes = [];
        foreach ($clientesRows as $cl) {
            $cid = (int) $cl->id;
            $prefs = $this->preferencias($cl);
            $clientes[] = [
                'id' => $cid,
                'customer_code' => 'CLI-'.str_pad((string) $cid, 6, '0', STR_PAD_LEFT),
                'full_name' => (string) $cl->nombre,
                'phone' => $cl->telefono ?? '',
                'email' => $cl->correo ?? '',
                'document_type' => $prefs['document_type'] ?? 'SIN_DOCUMENTO',
                'document_number' => $prefs['document_number'] ?? '',
                'birth_date' => $prefs['birth_date'] ?? null,
                'canal_contacto_preferido' => $cl->canal_contacto_preferido ?? 'web',
                'orders_count' => (int) ($conteosPedidos[$cid] ?? 0),
                'total_spent' => $this->importePagado($cid),
                'status' => $cl->estado === 'activo' ? 'active' : 'inactive',
                'estado' => (string) $cl->estado,
                'created_at' => ApiRespuesta::fechaIso((string) $cl->creado_en),
            ];
        }

        $solicitudes = DB::table('solicitudes_privacidad as sp')
            ->join('clientes as cl', 'cl.id', '=', 'sp.cliente_id')
            ->orderByDesc('sp.id')
            ->limit(50)
            ->select(['sp.*', 'cl.nombre as cliente_nombre', 'cl.correo as cliente_correo'])
            ->get()
            ->map(static fn (object $s): array => [
                'id' => (int) $s->id,
                'cliente_id' => (int) $s->cliente_id,
                'customer_name' => (string) $s->cliente_nombre,
                'customer_email' => $s->cliente_correo,
                'tipo' => (string) $s->tipo,
                'estado' => (string) $s->estado,
                'solicitada_en' => ApiRespuesta::fechaIso((string) $s->solicitada_en),
                'atendida_en' => ApiRespuesta::fechaIso($s->atendida_en),
            ])
            ->all();

        return [
            'customers' => $clientes,
            'privacy_requests' => $solicitudes,
            'summary' => [
                'customers_total' => DB::table('clientes')->count(),
                'active_customers' => DB::table('clientes')->where('estado', 'activo')->count(),
                'pending_privacy_requests' => DB::table('solicitudes_privacidad')->whereIn('estado', [EstadoSolicitudPrivacidad::Recibida->value, EstadoSolicitudPrivacidad::EnProceso->value])->count(),
            ],
        ];
    }

    /**
     * Valida la contraseña actual (y palabra de confirmación ELIMINAR al eliminar cuenta) antes de baja/desactivación.
     *
     * @param  array<string, mixed>  $input
     */
    public function verificarConfirmacionBaja(array $input, bool $requierePalabraEliminar): void
    {
        $cliente = $this->cliente();
        $reglas = [
            'password' => ['required', 'string'],
        ];
        if ($requierePalabraEliminar) {
            $reglas['confirmation'] = ['required', 'string', 'in:ELIMINAR'];
        }
        $datos = Validator::make($input, $reglas, [
            'confirmation.in' => 'Debes escribir ELIMINAR en mayúsculas para confirmar.',
        ])->validate();

        $hash = DB::table('usuarios')->where('id', $cliente->usuario_id)->value('clave_hash');
        if (! is_string($hash) || ! Hash::check((string) $datos['password'], $hash)) {
            throw ValidationException::withMessages(['password' => 'La contraseña actual no es correcta.']);
        }
    }

    /**
     * Crea o actualiza un expediente de cliente desde el panel CRM.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, message: string}
     */
    public function guardarClienteAdmin(array $datos, Actor $actor): array
    {
        abort_unless(
            $actor->esAdministrador()
            || $actor->puede(Permiso::ConfiguracionAdministrar)
            || $actor->puede(Permiso::RolesAdministrar),
            403,
            'No tienes permiso para modificar expedientes de clientes.',
        );

        $id = isset($datos['id']) && (int) $datos['id'] > 0 ? (int) $datos['id'] : null;
        $nombre = trim((string) ($datos['nombre'] ?? $datos['full_name'] ?? ''));
        $telefono = isset($datos['telefono']) || isset($datos['phone'])
            ? trim((string) ($datos['telefono'] ?? $datos['phone'] ?? ''))
            : null;
        $correo = isset($datos['correo']) || isset($datos['email'])
            ? mb_strtolower(trim((string) ($datos['correo'] ?? $datos['email'] ?? '')))
            : null;
        $estadoRaw = strtolower(trim((string) ($datos['status'] ?? $datos['estado'] ?? 'active')));
        $estado = in_array($estadoRaw, ['inactive', 'inactivo', 'blocked', 'bloqueado'], true) ? 'inactivo' : 'activo';

        Validator::make(
            ['nombre' => $nombre, 'correo' => $correo !== '' ? $correo : null],
            [
                'nombre' => ['required', 'string', 'min:3', 'max:160'],
                'correo' => ['nullable', 'email', 'max:254'],
            ],
        )->validate();

        $metadatos = [
            'document_type' => $datos['document_type'] ?? 'SIN_DOCUMENTO',
            'document_number' => trim((string) ($datos['document_number'] ?? '')),
            'birth_date' => ! empty($datos['birth_date']) ? (string) $datos['birth_date'] : null,
            'notes' => trim((string) ($datos['notes'] ?? '')),
        ];

        if ($id !== null) {
            $existente = DB::table('clientes')->where('id', $id)->first();
            abort_unless($existente !== null, 404);
            $prefs = array_merge($this->preferencias($existente), $metadatos);

            DB::table('clientes')->where('id', $id)->update([
                'nombre' => $nombre,
                'telefono' => $telefono !== '' ? $telefono : null,
                'correo' => $correo !== '' ? $correo : null,
                'estado' => $estado,
                'preferencias_declaradas' => json_encode($prefs, JSON_THROW_ON_ERROR),
            ]);
            $this->auditoria->registrar($actor->usuarioId, 'crm.cliente_actualizado', 'clientes', $id);

            return ['id' => $id, 'message' => 'Expediente del cliente actualizado.'];
        }

        $nuevoId = (int) DB::table('clientes')->insertGetId([
            'nombre' => $nombre,
            'telefono' => $telefono !== '' ? $telefono : null,
            'correo' => $correo !== '' ? $correo : null,
            'creado_en' => CarbonImmutable::now('UTC'),
            'estado' => $estado,
            'preferencias_declaradas' => json_encode($metadatos, JSON_THROW_ON_ERROR),
        ]);
        $this->auditoria->registrar($actor->usuarioId, 'crm.cliente_creado', 'clientes', $nuevoId);

        return ['id' => $nuevoId, 'message' => 'Expediente del cliente registrado.'];
    }

    /**
     * Archiva/desactiva un expediente de cliente sin sobrescribir sus metadatos.
     *
     * @return array{id: int, message: string}
     */
    public function desactivarClienteAdmin(int $clienteId, Actor $actor): array
    {
        abort_unless(
            $actor->esAdministrador()
            || $actor->puede(Permiso::ConfiguracionAdministrar)
            || $actor->puede(Permiso::RolesAdministrar),
            403,
            'No tienes permiso para desactivar clientes.',
        );

        $cliente = DB::table('clientes')->where('id', $clienteId)->first(['id', 'usuario_id']);
        abort_unless($cliente !== null, 404, 'Cliente no encontrado.');

        DB::transaction(function () use ($cliente, $clienteId, $actor): void {
            DB::table('clientes')->where('id', $clienteId)->update(['estado' => 'inactivo']);
            if ($cliente->usuario_id !== null) {
                $esEmpleado = DB::table('empleados')->where('usuario_id', $cliente->usuario_id)->where('estado', 'activo')->exists();
                if (! $esEmpleado) {
                    DB::table('usuarios')->where('id', $cliente->usuario_id)->update(['estado' => EstadoUsuario::Inactivo->value]);
                    $this->identidad->revocarSesionesUsuario((int) $cliente->usuario_id);
                }
            }
            $this->auditoria->registrar($actor->usuarioId, 'crm.cliente_desactivado', 'clientes', $clienteId);
        });

        return ['id' => $clienteId, 'message' => 'Expediente del cliente archivado correctamente.'];
    }

    /**
     * Registra una dirección para un cliente desde el panel CRM.
     *
     * @param  array<string, mixed>  $datos
     * @return array{id: int, message: string}
     */
    public function guardarDireccionAdmin(array $datos, Actor $actor): array
    {
        abort_unless(
            $actor->esAdministrador()
            || $actor->puede(Permiso::ConfiguracionAdministrar)
            || $actor->puede(Permiso::RolesAdministrar),
            403,
            'No tienes permiso para gestionar direcciones de clientes.',
        );

        $clienteId = (int) ($datos['customer_id'] ?? $datos['cliente_id'] ?? 0);
        abort_unless(DB::table('clientes')->where('id', $clienteId)->exists(), 404, 'Cliente no encontrado.');

        $validado = Validator::make($datos, [
            'label' => ['nullable', 'string', 'max:50'],
            'district' => ['required', 'string', 'max:90'],
            'address_line' => ['required', 'string', 'min:5', 'max:240'],
            'reference' => ['nullable', 'string', 'max:240'],
        ])->validate();

        $direccionId = (int) DB::table('direcciones_cliente')->insertGetId([
            'cliente_id' => $clienteId,
            'etiqueta' => $validado['label'] ?? null,
            'distrito' => $validado['district'],
            'direccion' => $validado['address_line'],
            'referencia' => $validado['reference'] ?? null,
            'activa' => 1,
        ]);

        $this->auditoria->registrar($actor->usuarioId, 'crm.direccion_creada', 'direcciones_cliente', $direccionId, ['cliente_id' => $clienteId]);

        return ['id' => $direccionId, 'message' => 'Dirección registrada para el cliente.'];
    }

    /**
     * Desactiva una dirección de cliente desde el panel CRM.
     *
     * @return array{id: int, message: string}
     */
    public function eliminarDireccionAdmin(int $direccionId, Actor $actor): array
    {
        abort_unless(
            $actor->esAdministrador()
            || $actor->puede(Permiso::ConfiguracionAdministrar)
            || $actor->puede(Permiso::RolesAdministrar),
            403,
            'No tienes permiso para eliminar direcciones de clientes.',
        );

        $afectadas = DB::table('direcciones_cliente')->where('id', $direccionId)->update(['activa' => 0]);
        abort_unless($afectadas > 0, 404, 'Dirección no encontrada.');

        $this->auditoria->registrar($actor->usuarioId, 'crm.direccion_eliminada', 'direcciones_cliente', $direccionId);

        return ['id' => $direccionId, 'message' => 'Dirección eliminada correctamente.'];
    }

    /**
     * Atiende o rechaza una solicitud de privacidad y anonimiza datos personales si corresponde a cancelación/supresión.
     *
     * @return array{id: int, message: string}
     */
    public function atenderSolicitudPrivacidad(int $solicitudId, string $estadoDestino, Actor $actor): array
    {
        abort_unless(
            $actor->esAdministrador()
            || $actor->puede(Permiso::ConfiguracionAdministrar)
            || $actor->puede(Permiso::RolesAdministrar),
            403,
            'No tienes permiso para resolver solicitudes de privacidad.',
        );

        $estado = Validator::make(
            ['estado' => $estadoDestino],
            ['estado' => ['required', Rule::in(EstadoSolicitudPrivacidad::valores())]],
        )->validate()['estado'];

        return DB::transaction(function () use ($solicitudId, $estado, $actor): array {
            $sol = DB::table('solicitudes_privacidad')->where('id', $solicitudId)->lockForUpdate()->first();
            abort_unless($sol !== null, 404);

            $ahoraUtc = CarbonImmutable::now('UTC');
            DB::table('solicitudes_privacidad')->where('id', $solicitudId)->update([
                'estado' => $estado,
                'atendida_en' => $ahoraUtc,
                'responsable_id' => $actor->usuarioId,
            ]);

            if ($estado === EstadoSolicitudPrivacidad::Atendida->value && $sol->tipo === TipoSolicitudPrivacidad::Cancelacion->value) {
                $cliente = DB::table('clientes')->where('id', $sol->cliente_id)->first(['id', 'usuario_id']);
                DB::table('clientes')->where('id', $sol->cliente_id)->update([
                    'nombre' => 'Titular anonimizado #'.$sol->cliente_id,
                    'telefono' => null,
                    'correo' => null,
                    'preferencias_declaradas' => null,
                    'estado' => 'inactivo',
                ]);
                DB::table('direcciones_cliente')->where('cliente_id', $sol->cliente_id)->update([
                    'direccion' => 'Anonimizada por solicitud Ley 29733',
                    'referencia' => null,
                    'activa' => 0,
                ]);
                if ($cliente !== null && $cliente->usuario_id !== null) {
                    $uid = (int) $cliente->usuario_id;
                    DB::table('usuarios')->where('id', $uid)->update([
                        'correo' => 'anonimizado-'.$sol->cliente_id.'-'.Str::lower(Str::random(6)).'@invalid.local',
                        'estado' => EstadoUsuario::Inactivo->value,
                    ]);
                    $this->identidad->revocarSesionesUsuario($uid);
                }
            }

            $this->auditoria->registrar($actor->usuarioId, 'privacidad.solicitud_atendida', 'solicitudes_privacidad', $solicitudId, [
                'estado' => $estado,
            ]);

            return ['id' => $solicitudId, 'message' => 'Solicitud de privacidad actualizada.'];
        });
    }

    /**
     * @param  array<string, mixed>  $preferencias
     */
    private function guardarMetadatos(object $cliente, array $preferencias): void
    {
        DB::table('clientes')->where('id', $cliente->id)->update([
            'preferencias_declaradas' => json_encode($preferencias, JSON_THROW_ON_ERROR),
        ]);
    }

    private function importePagado(int $clienteId): float
    {
        $cuentasIds = DB::table('cuentas')->where('cliente_id', $clienteId)->pluck('id')->all();
        if ($cuentasIds === []) {
            return 0.0;
        }

        $cobradoBruto = (float) DB::table('pagos')
            ->whereIn('cuenta_id', $cuentasIds)
            ->whereIn('estado', [EstadoPago::Aprobado->value, EstadoPago::Reembolsado->value])
            ->sum('monto');

        $reembolsado = (float) DB::table('reembolsos as r')
            ->join('pagos as p', 'p.id', '=', 'r.pago_id')
            ->whereIn('p.cuenta_id', $cuentasIds)
            ->where('r.estado', 'confirmado')
            ->sum('r.monto');

        return round(max(0.0, $cobradoBruto - $reembolsado), 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function preferencias(object $cliente): array
    {
        $preferencias = json_decode((string) ($cliente->preferencias_declaradas ?? ''), true);

        return is_array($preferencias) ? $preferencias : [];
    }
}
