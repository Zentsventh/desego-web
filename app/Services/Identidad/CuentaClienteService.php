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
use App\Support\Desego\Domain\AutorMensaje;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoConversacion;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoDespacho;
use App\Support\Desego\Domain\EstadoIntentoPasarela;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\EstadoSolicitudPrivacidad;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoSolicitudPrivacidad;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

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
        $resenasGuardadas = $this->resenasNormalizadas($preferencias);
        $resenasPorPedido = [];
        foreach ($resenasGuardadas as $rev) {
            $resenasPorPedido[(int) ($rev['order_id'] ?? 0)][] = (int) ($rev['product_id'] ?? 0);
        }

        $pedidos = DB::table('pedidos')->where('cliente_id', $cliente->id)->orderByDesc('id')->limit(100)->get();

        $orders = $pedidos->map(function (object $pedido) use ($cliente, $preferencias, $resenasPorPedido): array {
            $detallesRows = DB::table('detalles_pedido')->where('pedido_id', $pedido->id)->get();
            $notaPedido = null;
            $items = $detallesRows->map(function (object $item) use (&$notaPedido): array {
                if ($notaPedido === null && is_string($item->observacion) && trim($item->observacion) !== '') {
                    $notaPedido = trim($item->observacion);
                }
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

            $despacho = DB::table('despachos as d')
                ->leftJoin('zonas_reparto as zr', 'zr.id', '=', 'd.zona_id')
                ->where('d.pedido_id', $pedido->id)
                ->select(['d.*', 'zr.nombre as zona_nombre'])
                ->first();
            $total = round($items->sum('line_total') + (float) ($despacho->tarifa_aplicada ?? 0), 2);
            $cuenta = DB::table('cuentas')->where('id', $pedido->cuenta_id)->first();
            $pagado = $cuenta !== null && $cuenta->estado === EstadoCuenta::Pagada->value;
            $ultimoIntento = DB::table('pagos as pg')
                ->join('intentos_pasarela as ip', 'ip.pago_id', '=', 'pg.id')
                ->where('pg.pedido_id', $pedido->id)
                ->orderByDesc('ip.id')
                ->value('ip.estado');

            $estado = EstadoPedido::from((string) $pedido->estado);
            $estadoVista = match ($estado) {
                EstadoPedido::Borrador, EstadoPedido::PendienteConfirmacion => 'Pendiente',
                EstadoPedido::Confirmado, EstadoPedido::EnPreparacion => 'Preparando',
                EstadoPedido::Listo => $despacho?->estado === EstadoDespacho::EnRuta->value ? 'En reparto' : 'Listo',
                EstadoPedido::Entregado => 'Entregado',
                EstadoPedido::Cancelado, EstadoPedido::Rechazado => 'Cancelado',
            };

            $pid = (int) $pedido->id;
            $notasMeta = $preferencias['order_notes'][$pid] ?? null;
            $telefonoMeta = $preferencias['order_phones'][$pid] ?? null;

            return [
                'id' => $pid,
                'order_number' => PedidoService::formatearNumero($pid),
                'order_type' => match (ModalidadPedido::from((string) $pedido->modalidad)) {
                    ModalidadPedido::Delivery => 'Delivery',
                    ModalidadPedido::Recojo => 'Para llevar',
                    ModalidadPedido::Salon => 'Mesa',
                },
                'notes' => is_string($notasMeta) && $notasMeta !== '' ? $notasMeta : $notaPedido,
                'status' => $estadoVista,
                'has_dining_session' => $cuenta?->sesion_id !== null,
                'payment_status' => $pagado ? 'Pagado' : 'Pendiente',
                'payment_preference' => (string) ($preferencias['settings']['preferred_payment'] ?? 'Pago en efectivo'),
                'online_payment_pending' => ! $pagado && $ultimoIntento === EstadoIntentoPasarela::Pendiente->value,
                'online_payment_declined' => ! $pagado && $ultimoIntento === EstadoIntentoPasarela::Rechazado->value,
                'latest_payment_attempt_status' => is_string($ultimoIntento) ? $ultimoIntento : null,
                'created_at' => ApiRespuesta::fechaIso((string) $pedido->creado_en) ?? (string) $pedido->creado_en,
                'subtotal' => round($items->sum('line_total'), 2),
                'discount' => 0,
                'total' => $total,
                'items' => $items->all(),
                'reviewed_product_ids' => array_values(array_unique($resenasPorPedido[$pid] ?? [])),
                'delivery' => $despacho === null ? null : [
                    'address_line' => (string) $despacho->direccion_snapshot,
                    'zone' => (string) ($despacho->zona_nombre ?? ''),
                    'recipient_phone' => is_string($telefonoMeta) && $telefonoMeta !== '' ? $telefonoMeta : (string) ($cliente->telefono ?? ''),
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

        $catalogoPublico = app(CatalogoService::class)->catalogoPublico('web');
        $productosPorId = [];
        foreach (($catalogoPublico['products'] ?? []) as $prod) {
            $productosPorId[(int) $prod['id']] = $prod;
        }

        $favoriteIds = $this->favoritosIds($preferencias, $productosPorId);
        $favorites = array_values(array_filter(array_map(
            static fn (int $pid): ?array => isset($productosPorId[$pid]) ? [
                'id' => (int) $productosPorId[$pid]['id'],
                'name' => (string) $productosPorId[$pid]['name'],
                'category' => (string) ($productosPorId[$pid]['category'] ?? ''),
                'description' => (string) ($productosPorId[$pid]['description'] ?? ''),
                'price' => (float) ($productosPorId[$pid]['price'] ?? 0),
                'image' => $productosPorId[$pid]['image'] ?? null,
                'image_url' => $productosPorId[$pid]['image_url'] ?? ($productosPorId[$pid]['image'] ?? null),
                'can_order' => (bool) ($productosPorId[$pid]['can_order'] ?? true),
            ] : null,
            $favoriteIds,
        )));

        $frecuentesRows = DB::table('detalles_pedido as dp')
            ->join('pedidos as p', 'p.id', '=', 'dp.pedido_id')
            ->where('p.cliente_id', $cliente->id)
            ->whereNotIn('p.estado', [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value])
            ->groupBy('dp.variante_id')
            ->selectRaw('dp.variante_id, COUNT(DISTINCT dp.pedido_id) as times_ordered, SUM(dp.cantidad) as total_quantity')
            ->orderByDesc('total_quantity')
            ->limit(6)
            ->get();

        $frequentProducts = [];
        foreach ($frecuentesRows as $row) {
            $vid = (int) $row->variante_id;
            if (! isset($productosPorId[$vid])) {
                continue;
            }
            $base = $productosPorId[$vid];
            $frequentProducts[] = [
                'id' => $vid,
                'name' => (string) $base['name'],
                'description' => (string) ($base['description'] ?? ''),
                'price' => (float) ($base['price'] ?? 0),
                'image' => $base['image'] ?? null,
                'image_url' => $base['image_url'] ?? ($base['image'] ?? null),
                'can_order' => (bool) ($base['can_order'] ?? true),
                'times_ordered' => (int) $row->times_ordered,
                'total_quantity' => (int) $row->total_quantity,
            ];
        }

        $stats = [
            'orders_count' => DB::table('pedidos')->where('cliente_id', $cliente->id)->count(),
            'total_spent' => $this->importePagado((int) $cliente->id),
            'active_reservations' => DB::table('reservas')
                ->where('cliente_id', $cliente->id)
                ->whereIn('estado', ['retenida', 'confirmada'])
                ->count(),
            'favorites_count' => count($favoriteIds),
        ];

        $loyalty = $this->construirFidelizacion((int) $cliente->id, $preferencias);
        $tickets = $this->construirTicketsSoporte($cliente, $preferencias);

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
                'email_verified_at' => $preferencias['email_verified_at'] ?? null,
                'phone_verified_at' => $preferencias['phone_verified_at'] ?? null,
            ],
            'stats' => $stats,
            'orderStats' => $stats,
            'activeReservationsCount' => $stats['active_reservations'],
            'orders' => $orders,
            'addresses' => $this->direcciones($cliente),
            'reservations' => $reservas,
            'frequent_products' => $frequentProducts,
            'favorite_ids' => $favoriteIds,
            'favorites' => $favorites,
            'reviews' => $resenasGuardadas,
            'tickets' => $tickets,
            'loyalty' => $loyalty,
            'rewards' => $loyalty['rewards'],
            'redemptions' => $loyalty['redemptions'],
            'transactions' => $loyalty['transactions'],
            'consentimientos' => $consentimientos,
            'solicitudes_privacidad' => $solicitudesPrivacidad,
            'payment_methods' => array_values($preferencias['payment_methods'] ?? []),
            'niubiz_available' => $niubizDisponible,
            'payment_method_options' => $this->opcionesMetodosPagoCuenta($niubizDisponible),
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
     * @return array{ok: bool, id: string, message: string}
     */
    public function guardarMetodoPago(array $input): array
    {
        $datos = Validator::make($input, [
            'id' => ['nullable', 'uuid'],
            'type' => ['required', 'in:cash,cash_change,yape,plin,card,card_pickup,card_delivery,niubiz'],
            'label' => ['nullable', 'string', 'max:80'],
            'holder_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'brand' => ['nullable', 'string', 'max:30'],
            'last4' => ['nullable', 'digits:4'],
            'expiry' => ['nullable', 'string', 'max:10'],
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
            'cash_change' => 'Efectivo con vuelto',
            'yape' => 'Yape / Plin',
            'plin' => 'Yape / Plin',
            'card' => 'Tarjeta guardada',
            'card_pickup' => 'Tarjeta al recoger',
            'card_delivery' => 'Tarjeta al repartidor',
            'niubiz' => 'Niubiz',
        ];
        $etiquetasDefecto = [
            'cash' => 'Efectivo exacto',
            'cash_change' => isset($datos['change_amount']) && (float) $datos['change_amount'] > 0
                ? 'Efectivo (vuelto de S/ '.(int) round((float) $datos['change_amount']).')'
                : 'Efectivo con vuelto',
            'yape' => 'Yape'.(! empty($datos['phone']) ? ' · '.$datos['phone'] : ''),
            'plin' => 'Plin'.(! empty($datos['phone']) ? ' · '.$datos['phone'] : ''),
            'card' => (! empty($datos['brand']) ? $datos['brand'] : 'Tarjeta').(! empty($datos['last4']) ? ' •••• '.$datos['last4'] : ''),
            'card_pickup' => 'Tarjeta en local (POS)',
            'card_delivery' => 'Tarjeta en delivery (POS)',
            'niubiz' => 'Tarjeta online (Niubiz)',
        ];
        $etiquetaFinal = isset($datos['label']) && trim((string) $datos['label']) !== ''
            ? trim((string) $datos['label'])
            : $etiquetasDefecto[$datos['type']];

        $metodos[$id] = [
            ...$datos,
            'id' => $id,
            'label' => $etiquetaFinal,
            'code' => $codigos[$datos['type']],
            'is_default' => $predeterminado,
        ];
        $preferencias['payment_methods'] = $metodos;
        $this->guardarMetadatos($cliente, $preferencias);

        return ['ok' => true, 'id' => $id, 'message' => 'Preferencia de pago guardada.'];
    }

    /**
     * Alterna o fija un plato favorito sincronizado en la cuenta del cliente.
     *
     * @return array{ok: bool, favorited: bool, favorite_ids: list<int>, message: string}
     */
    public function alternarFavorito(int $productoId, ?bool $forzar = null): array
    {
        abort_if($productoId < 1, 422, 'Identificador de plato inválido.');
        $existeVariante = DB::table('variantes_producto')->where('id', $productoId)->exists()
            || DB::table('productos')->where('id', $productoId)->exists();
        abort_unless($existeVariante, 404, 'El plato seleccionado no existe.');

        $cliente = $this->cliente();
        $preferencias = $this->preferencias($cliente);
        $actuales = array_values(array_unique(array_map('intval', (array) ($preferencias['favorite_ids'] ?? []))));
        $estaba = in_array($productoId, $actuales, true);
        $debeQuedar = $forzar !== null ? $forzar : ! $estaba;

        if ($debeQuedar && ! $estaba) {
            $actuales[] = $productoId;
        } elseif (! $debeQuedar && $estaba) {
            $actuales = array_values(array_filter($actuales, static fn (int $id): bool => $id !== $productoId));
        }

        $preferencias['favorite_ids'] = $actuales;
        $this->guardarMetadatos($cliente, $preferencias);

        return [
            'ok' => true,
            'favorited' => $debeQuedar,
            'favorite_ids' => $actuales,
            'message' => $debeQuedar ? 'Plato guardado en tus favoritos.' : 'Plato retirado de tus favoritos.',
        ];
    }

    /**
     * Fusiona una lista de IDs favoritos locales con los favoritos de la cuenta en servidor.
     *
     * @param  array<int, mixed>  $ids
     * @return array{ok: bool, favorite_ids: list<int>}
     */
    public function sincronizarFavoritos(array $ids): array
    {
        $cliente = $this->cliente();
        $preferencias = $this->preferencias($cliente);
        $entrantes = array_values(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0,
        ));

        if ($entrantes !== []) {
            $validos = DB::table('variantes_producto')
                ->whereIn('id', $entrantes)
                ->pluck('id')
                ->map(static fn (mixed $v): int => (int) $v)
                ->all();
            $combinados = array_values(array_unique([
                ...array_map('intval', (array) ($preferencias['favorite_ids'] ?? [])),
                ...$validos,
            ]));
            $preferencias['favorite_ids'] = $combinados;
            $this->guardarMetadatos($cliente, $preferencias);
        }

        return [
            'ok' => true,
            'favorite_ids' => array_values(array_unique(array_map('intval', (array) ($preferencias['favorite_ids'] ?? [])))),
        ];
    }

    /**
     * Canjea una recompensa del Club DeSego descontando puntos acumulados.
     *
     * @return array{ok: bool, code: string, points_balance: int, message: string}
     */
    public function canjearRecompensa(int $rewardId): array
    {
        $cliente = $this->cliente();
        $preferencias = $this->preferencias($cliente);
        $fidelizacion = $this->construirFidelizacion((int) $cliente->id, $preferencias);
        $recompensa = collect($fidelizacion['rewards'])->firstWhere('id', $rewardId);
        abort_unless(is_array($recompensa), 404, 'La recompensa seleccionada no existe.');

        $costo = (int) $recompensa['points_cost'];
        if ((int) $fidelizacion['points_balance'] < $costo) {
            throw ValidationException::withMessages([
                'reward_id' => 'Aún no cuentas con suficientes puntos para canjear esta recompensa.',
            ]);
        }

        $canjes = is_array($preferencias['loyalty_redemptions'] ?? null) ? $preferencias['loyalty_redemptions'] : [];
        $codigo = 'CLUB-'.strtoupper(Str::random(6));
        $nuevoId = count($canjes) + 1;
        $canjes[] = [
            'id' => $nuevoId,
            'reward_id' => (int) $recompensa['id'],
            'redemption_code' => $codigo,
            'reward_name' => (string) $recompensa['name'],
            'points_spent' => $costo,
            'status' => 'Disponible',
            'issued_at' => CarbonImmutable::now('UTC')->toIso8601String(),
        ];

        $preferencias['loyalty_redemptions'] = $canjes;
        $this->guardarMetadatos($cliente, $preferencias);

        return [
            'ok' => true,
            'code' => $codigo,
            'redemption_code' => $codigo,
            'points_balance' => (int) $fidelizacion['points_balance'] - $costo,
            'message' => '¡Recompensa canjeada! Tu código es '.$codigo.'.',
        ];
    }

    /**
     * Registra la calificación y reseña de un plato pedido por el cliente.
     *
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, id: int, message: string}
     */
    public function guardarResena(array $input): array
    {
        $cliente = $this->cliente();
        $datos = Validator::make($input, [
            'order_id' => ['required', 'integer', 'min:1'],
            'product_id' => ['required', 'integer', 'min:1'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['required', 'string', 'min:4', 'max:500'],
        ])->validate();

        $pedido = DB::table('pedidos')
            ->where('id', (int) $datos['order_id'])
            ->where('cliente_id', $cliente->id)
            ->first();
        abort_unless($pedido !== null, 404, 'El pedido indicado no pertenece a tu cuenta.');

        $nombrePlato = (string) (DB::table('detalles_pedido')
            ->where('pedido_id', $pedido->id)
            ->where('variante_id', (int) $datos['product_id'])
            ->value('descripcion_snapshot')
            ?? DB::table('productos as p')
                ->join('variantes_producto as vp', 'vp.producto_id', '=', 'p.id')
                ->where('vp.id', (int) $datos['product_id'])
                ->value('p.nombre')
            ?? 'Plato DeSego');

        $preferencias = $this->preferencias($cliente);
        $resenas = $this->resenasNormalizadas($preferencias);
        $nuevoId = ($resenas !== [] ? max(array_column($resenas, 'id')) : 0) + 1;

        array_unshift($resenas, [
            'id' => $nuevoId,
            'order_id' => (int) $datos['order_id'],
            'product_id' => (int) $datos['product_id'],
            'product_name' => $nombrePlato,
            'rating' => (int) $datos['rating'],
            'comment' => trim((string) $datos['comment']),
            'status' => 'Publicada',
            'created_at' => CarbonImmutable::now('UTC')->toIso8601String(),
        ]);

        $preferencias['reviews'] = array_slice($resenas, 0, 100);
        $this->guardarMetadatos($cliente, $preferencias);

        return ['ok' => true, 'id' => $nuevoId, 'message' => '¡Gracias por compartir tu reseña!'];
    }

    /**
     * Crea un ticket de soporte vinculado a una conversación de atención humana para seguimiento en Web, App y Admin.
     *
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, id: int, ticket_number: string, message: string}
     */
    public function crearTicketSoporte(array $input, string $canalOrigen = 'web'): array
    {
        $cliente = $this->cliente();
        $datos = Validator::make($input, [
            'subject' => ['required', 'string', 'min:4', 'max:180'],
            'category' => ['required', 'in:orders,reservations,loyalty,billing,access,other'],
            'priority' => ['nullable', 'in:low,normal,high'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
        ])->validate();

        $ahoraUtc = CarbonImmutable::now('UTC');
        $canal = $canalOrigen === 'app' ? Canal::App->value : Canal::Web->value;

        $conversacionId = DB::transaction(function () use ($cliente, $datos, $ahoraUtc, $canal): int {
            $cid = (int) DB::table('conversaciones')->insertGetId([
                'cliente_id' => $cliente->id,
                'canal' => $canal,
                'estado' => EstadoConversacion::Derivada->value,
                'asignado_a' => null,
                'iniciada_en' => $ahoraUtc,
            ]);

            DB::table('mensajes')->insert([
                'conversacion_id' => $cid,
                'autor_tipo' => AutorMensaje::Cliente->value,
                'contenido' => '['.strtoupper((string) $datos['category']).'] '.trim((string) $datos['subject']).":\n".trim((string) $datos['message']),
                'autor_usuario_id' => $cliente->usuario_id ? (int) $cliente->usuario_id : null,
                'id_externo' => null,
                'enviado_en' => $ahoraUtc,
            ]);

            return $cid;
        });

        $preferencias = $this->preferencias($cliente);
        $tickets = is_array($preferencias['support_tickets'] ?? null) ? $preferencias['support_tickets'] : [];
        $numero = 'SOP-'.str_pad((string) $conversacionId, 5, '0', STR_PAD_LEFT);
        array_unshift($tickets, [
            'id' => $conversacionId,
            'conversacion_id' => $conversacionId,
            'ticket_number' => $numero,
            'subject' => trim((string) $datos['subject']),
            'category' => (string) $datos['category'],
            'priority' => (string) ($datos['priority'] ?? 'normal'),
            'created_at' => $ahoraUtc->toIso8601String(),
        ]);
        $preferencias['support_tickets'] = array_slice($tickets, 0, 50);
        $this->guardarMetadatos($cliente, $preferencias);

        return [
            'ok' => true,
            'id' => $conversacionId,
            'ticket_number' => $numero,
            'message' => 'Solicitud de soporte registrada correctamente.',
        ];
    }

    /**
     * Agrega una respuesta del cliente a un ticket de soporte existente.
     *
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, message: string}
     */
    public function responderTicketSoporte(int $ticketId, array $input): array
    {
        $cliente = $this->cliente();
        $datos = Validator::make($input, [
            'message' => ['required', 'string', 'min:2', 'max:2000'],
        ])->validate();

        $conv = DB::table('conversaciones')
            ->where('id', $ticketId)
            ->where('cliente_id', $cliente->id)
            ->first();
        abort_unless($conv !== null, 404, 'Solicitud de soporte no encontrada.');

        DB::transaction(function () use ($conv, $cliente, $datos): void {
            if ($conv->estado === EstadoConversacion::Cerrada->value || $conv->estado === EstadoConversacion::Bot->value) {
                DB::table('conversaciones')->where('id', $conv->id)->update([
                    'estado' => EstadoConversacion::Derivada->value,
                ]);
            }

            DB::table('mensajes')->insert([
                'conversacion_id' => $conv->id,
                'autor_tipo' => AutorMensaje::Cliente->value,
                'contenido' => trim((string) $datos['message']),
                'autor_usuario_id' => $cliente->usuario_id ? (int) $cliente->usuario_id : null,
                'id_externo' => null,
                'enviado_en' => CarbonImmutable::now('UTC'),
            ]);
        });

        return ['ok' => true, 'message' => 'Respuesta enviada al equipo de soporte.'];
    }

    /**
     * Permite al cliente actualizar notas o dirección de entrega de un pedido aún pendiente.
     *
     * @param  array<string, mixed>  $input
     * @return array{ok: bool, message: string}
     */
    public function modificarPedidoPendiente(int $pedidoId, array $input): array
    {
        $cliente = $this->cliente();
        $datos = Validator::make($input, [
            'notes' => ['nullable', 'string', 'max:300'],
            'recipient_phone' => ['nullable', 'string', 'max:30'],
            'address_line' => ['nullable', 'string', 'min:5', 'max:255'],
            'district' => ['nullable', 'string', 'max:100'],
        ])->validate();

        $pedido = DB::table('pedidos')
            ->where('id', $pedidoId)
            ->where('cliente_id', $cliente->id)
            ->first();
        abort_unless($pedido !== null, 404, 'Pedido no encontrado.');
        abort_unless(
            in_array((string) $pedido->estado, [EstadoPedido::Borrador->value, EstadoPedido::PendienteConfirmacion->value], true),
            409,
            'Solo puedes modificar pedidos que aún no entraron a cocina.',
        );

        $preferencias = $this->preferencias($cliente);
        if (array_key_exists('notes', $datos)) {
            $nota = trim((string) ($datos['notes'] ?? ''));
            $preferencias['order_notes'][$pedidoId] = $nota;
            $primerDetalleId = DB::table('detalles_pedido')->where('pedido_id', $pedidoId)->orderBy('id')->value('id');
            if ($primerDetalleId !== null) {
                DB::table('detalles_pedido')->where('id', $primerDetalleId)->update([
                    'observacion' => $nota !== '' ? $nota : null,
                ]);
            }
        }

        if (! empty($datos['recipient_phone'])) {
            $preferencias['order_phones'][$pedidoId] = trim((string) $datos['recipient_phone']);
        }

        if ($pedido->modalidad === ModalidadPedido::Delivery->value && ! empty($datos['address_line'])) {
            $direccionCompleta = trim((string) $datos['address_line']);
            if (! empty($datos['district']) && ! str_contains(mb_strtolower($direccionCompleta), mb_strtolower((string) $datos['district']))) {
                $direccionCompleta .= ', '.trim((string) $datos['district']);
            }
            DB::table('despachos')->where('pedido_id', $pedidoId)->update([
                'direccion_snapshot' => mb_substr($direccionCompleta, 0, 250),
            ]);
        }

        $this->guardarMetadatos($cliente, $preferencias);

        return ['ok' => true, 'message' => 'Datos del pedido actualizados correctamente.'];
    }

    /**
     * Genera y envía un código OTP de verificación de contacto (correo o teléfono) para la cuenta del cliente.
     *
     * @return array{ok: bool, message: string, dev_code: ?string}
     */
    public function enviarVerificacionContacto(string $canal = 'email'): array
    {
        $cliente = $this->cliente();
        $canalLimpio = $canal === 'phone' ? 'phone' : 'email';
        $destino = $canalLimpio === 'phone' ? trim((string) ($cliente->telefono ?? '')) : trim((string) ($cliente->correo ?? ''));
        abort_if($destino === '', 422, 'Primero guarda un '.($canalLimpio === 'phone' ? 'teléfono' : 'correo').' válido en tu perfil.');

        $codigo = (string) random_int(100000, 999999);
        Cache::put(
            "desego:verify:{$canalLimpio}:{$cliente->id}",
            ['hash' => Hash::make($codigo), 'attempts' => 0],
            now()->addMinutes(15),
        );

        if ($canalLimpio === 'email' && ! app()->environment('testing')) {
            try {
                Mail::raw(
                    "Tu código de verificación de cuenta DESEGO Cevichería es: {$codigo}. Vence en 15 minutos.",
                    static function ($mail) use ($destino): void {
                        $mail->to($destino)->subject('Código de verificación · DESEGO Cevichería');
                    },
                );
            } catch (Throwable) {
                // En entorno local sin SMTP alcanzable se permite continuar con dev_code.
            }
        }

        return [
            'ok' => true,
            'message' => 'Código de verificación enviado.',
            'dev_code' => app()->environment('local', 'testing') ? $codigo : null,
        ];
    }

    /**
     * Confirma el código OTP de verificación de correo o teléfono del cliente.
     *
     * @return array{ok: bool, message: string}
     */
    public function confirmarVerificacionContacto(string $canal, string $codigo): array
    {
        $cliente = $this->cliente();
        $canalLimpio = $canal === 'phone' ? 'phone' : 'email';
        $cacheKey = "desego:verify:{$canalLimpio}:{$cliente->id}";
        $registro = Cache::get($cacheKey);

        if (! is_array($registro) || ! isset($registro['hash']) || ! Hash::check(trim($codigo), (string) $registro['hash'])) {
            throw ValidationException::withMessages([
                'code' => 'El código ingresado no es válido o ha expirado.',
            ]);
        }

        Cache::forget($cacheKey);
        $preferencias = $this->preferencias($cliente);
        $campo = $canalLimpio === 'phone' ? 'phone_verified_at' : 'email_verified_at';
        $preferencias[$campo] = CarbonImmutable::now('UTC')->toIso8601String();
        $this->guardarMetadatos($cliente, $preferencias);

        return [
            'ok' => true,
            'message' => $canalLimpio === 'phone' ? 'Teléfono verificado correctamente.' : 'Correo electrónico verificado correctamente.',
        ];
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

    /**
     * @param  array<string, mixed>  $preferencias
     * @param  array<int, array<string, mixed>>  $productosPorId
     * @return list<int>
     */
    private function favoritosIds(array $preferencias, array $productosPorId): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($preferencias['favorite_ids'] ?? []))));

        return array_values(array_filter(
            $ids,
            static fn (int $id): bool => $id > 0 && ($productosPorId === [] || isset($productosPorId[$id])),
        ));
    }

    /**
     * @param  array<string, mixed>  $preferencias
     * @return list<array<string, mixed>>
     */
    private function resenasNormalizadas(array $preferencias): array
    {
        $raw = $preferencias['reviews'] ?? [];
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn (mixed $r): bool => is_array($r) && isset($r['id'])));
    }

    /**
     * @param  array<string, mixed>  $preferencias
     * @return array<string, mixed>
     */
    private function construirFidelizacion(int $clienteId, array $preferencias): array
    {
        $catalogoRecompensas = [
            [
                'id' => 1,
                'reward_code' => 'CHICHA30',
                'name' => 'Vaso de Chicha Morada',
                'description' => 'Chicha morada artesanal de maíz morado con limón fresco.',
                'reward_type' => 'product',
                'points_cost' => 30,
                'discount_amount' => 8.0,
            ],
            [
                'id' => 2,
                'reward_code' => 'DESC10',
                'name' => 'Vale de S/ 10.00 en carta',
                'description' => 'Descuento directo aplicable en tu próximo pedido web o en salón.',
                'reward_type' => 'discount',
                'points_cost' => 50,
                'discount_amount' => 10.0,
            ],
            [
                'id' => 3,
                'reward_code' => 'TIGRE80',
                'name' => 'Leche de Tigre Clásica',
                'description' => 'Concentrado marino al limón recién exprimido con cancha y choclo.',
                'reward_type' => 'product',
                'points_cost' => 80,
                'discount_amount' => 18.0,
            ],
            [
                'id' => 4,
                'reward_code' => 'DESC25',
                'name' => 'Vale de S/ 25.00 Marina',
                'description' => 'Ideal para rondas, dúos o tríos marinos en familia.',
                'reward_type' => 'discount',
                'points_cost' => 120,
                'discount_amount' => 25.0,
            ],
        ];

        $pagosRows = DB::table('pagos as pg')
            ->join('cuentas as cu', 'cu.id', '=', 'pg.cuenta_id')
            ->where('cu.cliente_id', $clienteId)
            ->where('pg.estado', EstadoPago::Aprobado->value)
            ->orderBy('pg.id')
            ->get(['pg.id', 'pg.monto', 'pg.creado_en', 'pg.pedido_id']);

        $eventos = [];
        foreach ($pagosRows as $pg) {
            $pts = (int) floor(((float) $pg->monto) / 10);
            if ($pts <= 0) {
                continue;
            }
            $eventos[] = [
                'type' => 'earn',
                'delta' => $pts,
                'description' => $pg->pedido_id
                    ? 'Consumo en pedido '.PedidoService::formatearNumero((int) $pg->pedido_id)
                    : 'Consumo pagado en DESEGO',
                'created_at' => ApiRespuesta::fechaIso((string) $pg->creado_en) ?? (string) $pg->creado_en,
            ];
        }

        $canjesGuardados = is_array($preferencias['loyalty_redemptions'] ?? null) ? $preferencias['loyalty_redemptions'] : [];
        $redemptions = [];
        foreach ($canjesGuardados as $idx => $c) {
            if (! is_array($c)) {
                continue;
            }
            $gasto = max(0, (int) ($c['points_spent'] ?? 0));
            $emitido = (string) ($c['issued_at'] ?? CarbonImmutable::now('UTC')->toIso8601String());
            $redemptions[] = [
                'id' => (int) ($c['id'] ?? ($idx + 1)),
                'redemption_code' => (string) ($c['redemption_code'] ?? ''),
                'points_spent' => $gasto,
                'status' => (string) ($c['status'] ?? 'Disponible'),
                'reward_name' => (string) ($c['reward_name'] ?? 'Recompensa Club'),
                'issued_at' => $emitido,
                'used_at' => $c['used_at'] ?? null,
            ];
            if ($gasto > 0) {
                $eventos[] = [
                    'type' => 'redeem',
                    'delta' => -$gasto,
                    'description' => 'Canje: '.($c['reward_name'] ?? 'Recompensa').' ('.($c['redemption_code'] ?? '').')',
                    'created_at' => $emitido,
                ];
            }
        }

        usort($eventos, static fn (array $a, array $b): int => strcmp((string) $a['created_at'], (string) $b['created_at']));

        $saldo = 0;
        $ganados = 0;
        $canjeados = 0;
        $transacciones = [];
        foreach ($eventos as $i => $ev) {
            $delta = (int) $ev['delta'];
            if ($delta > 0) {
                $ganados += $delta;
            } else {
                $canjeados += abs($delta);
            }
            $saldo = max(0, $saldo + $delta);
            $transacciones[] = [
                'id' => $i + 1,
                'transaction_type' => (string) $ev['type'],
                'points_delta' => $delta,
                'balance_after' => $saldo,
                'description' => (string) $ev['description'],
                'created_at' => (string) $ev['created_at'],
            ];
        }

        $transacciones = array_reverse($transacciones);
        $redemptions = array_reverse($redemptions);

        if ($ganados >= 150) {
            $tier = 'Oro';
            $nextTier = null;
            $pointsToNext = 0;
        } elseif ($ganados >= 50) {
            $tier = 'Plata';
            $nextTier = 'Oro';
            $pointsToNext = 150 - $ganados;
        } else {
            $tier = 'Bronce';
            $nextTier = 'Plata';
            $pointsToNext = 50 - $ganados;
        }

        return [
            'points_balance' => $saldo,
            'lifetime_earned' => $ganados,
            'lifetime_redeemed' => $canjeados,
            'tier' => $tier,
            'next_tier' => $nextTier,
            'points_to_next_tier' => $pointsToNext,
            'points_to_next' => $pointsToNext,
            'rewards' => $catalogoRecompensas,
            'redemptions' => $redemptions,
            'transactions' => $transacciones,
        ];
    }

    /**
     * @param  array<string, mixed>  $preferencias
     * @return list<array<string, mixed>>
     */
    private function construirTicketsSoporte(object $cliente, array $preferencias): array
    {
        $guardados = is_array($preferencias['support_tickets'] ?? null) ? $preferencias['support_tickets'] : [];
        if ($guardados === []) {
            return [];
        }

        $salida = [];
        foreach ($guardados as $t) {
            if (! is_array($t) || empty($t['conversacion_id'])) {
                continue;
            }
            $cid = (int) $t['conversacion_id'];
            $conv = DB::table('conversaciones')->where('id', $cid)->where('cliente_id', $cliente->id)->first();
            if ($conv === null) {
                continue;
            }

            $mensajesRows = DB::table('mensajes')
                ->where('conversacion_id', $cid)
                ->orderBy('id')
                ->limit(50)
                ->get();

            $mensajes = $mensajesRows->map(static fn (object $m): array => [
                'id' => (int) $m->id,
                'author_name' => $m->autor_tipo === AutorMensaje::Cliente->value
                    ? (string) $cliente->nombre
                    : ($m->autor_tipo === AutorMensaje::Agente->value ? 'Asesor DESEGO' : 'Atención DESEGO'),
                'message' => (string) $m->contenido,
                'is_customer_message' => $m->autor_tipo === AutorMensaje::Cliente->value,
                'created_at' => ApiRespuesta::fechaIso((string) $m->enviado_en),
            ])->all();

            $estadoTicket = match ((string) $conv->estado) {
                EstadoConversacion::Cerrada->value => 'Cerrado',
                EstadoConversacion::AtencionHumana->value => 'En atención',
                default => 'Abierto',
            };

            $salida[] = [
                'id' => $cid,
                'ticket_number' => (string) ($t['ticket_number'] ?? ('SOP-'.str_pad((string) $cid, 5, '0', STR_PAD_LEFT))),
                'subject' => (string) ($t['subject'] ?? 'Consulta de soporte'),
                'category' => (string) ($t['category'] ?? 'other'),
                'priority' => (string) ($t['priority'] ?? 'normal'),
                'status' => $estadoTicket,
                'created_at' => (string) ($t['created_at'] ?? ApiRespuesta::fechaIso((string) $conv->iniciada_en)),
                'messages' => $mensajes,
            ];
        }

        return $salida;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function opcionesMetodosPagoCuenta(bool $niubizDisponible): array
    {
        return [
            [
                'type' => 'cash',
                'code' => 'Pago en efectivo',
                'title' => 'Efectivo exacto',
                'label' => 'Efectivo exacto',
                'scope_label' => 'Al recibir o en caja',
                'description' => 'Pago en soles sin necesidad de vuelto al recibir o recoger tu pedido.',
                'modalities' => ['delivery', 'recojo'],
                'requires_change_amount' => false,
                'available' => true,
                'online' => false,
            ],
            [
                'type' => 'cash_change',
                'code' => 'Efectivo con vuelto',
                'title' => 'Efectivo con vuelto',
                'label' => 'Efectivo con vuelto',
                'scope_label' => 'Entrega a domicilio',
                'description' => 'Llevamos tu vuelto exacto indicando con qué billete pagarás.',
                'modalities' => ['delivery'],
                'requires_change_amount' => true,
                'available' => true,
                'online' => false,
            ],
            [
                'type' => 'yape',
                'code' => 'Yape / Plin',
                'title' => 'Yape',
                'label' => 'Yape',
                'scope_label' => 'Billetera móvil',
                'description' => 'Pago rápido desde tu celular afiliado a Yape.',
                'modalities' => ['delivery', 'recojo'],
                'requires_change_amount' => false,
                'available' => true,
                'online' => false,
            ],
            [
                'type' => 'plin',
                'code' => 'Yape / Plin',
                'title' => 'Plin',
                'label' => 'Plin',
                'scope_label' => 'Billetera móvil',
                'description' => 'Pago rápido desde tu celular afiliado a Plin.',
                'modalities' => ['delivery', 'recojo'],
                'requires_change_amount' => false,
                'available' => true,
                'online' => false,
            ],
            [
                'type' => 'card',
                'code' => 'Tarjeta guardada',
                'title' => 'Referencia de tarjeta',
                'label' => 'Tarjeta (últimos 4 dígitos)',
                'scope_label' => 'Preferencia rápida',
                'description' => 'Guarda solo marca, titular y últimos 4 dígitos para identificar tu medio preferido.',
                'modalities' => ['delivery', 'recojo'],
                'requires_change_amount' => false,
                'available' => true,
                'online' => false,
            ],
            [
                'type' => 'card_delivery',
                'code' => 'Tarjeta al repartidor',
                'title' => 'Tarjeta con POS (Delivery)',
                'label' => 'POS a domicilio',
                'scope_label' => 'POS inalámbrico',
                'description' => 'El repartidor lleva un terminal POS para cobrar en tu puerta.',
                'modalities' => ['delivery'],
                'requires_change_amount' => false,
                'available' => true,
                'online' => false,
            ],
            [
                'type' => 'card_pickup',
                'code' => 'Tarjeta al recoger',
                'title' => 'Tarjeta en local (Recojo)',
                'label' => 'POS en caja',
                'scope_label' => 'POS en local',
                'description' => 'Paga con tarjeta de débito o crédito directamente en caja.',
                'modalities' => ['recojo'],
                'requires_change_amount' => false,
                'available' => true,
                'online' => false,
            ],
            [
                'type' => 'niubiz',
                'code' => 'Niubiz',
                'title' => 'Tarjeta en línea (Niubiz)',
                'label' => 'Pasarela online Niubiz',
                'scope_label' => 'Pago web seguro 3DS',
                'description' => 'Pago en línea con tarjeta Visa o Mastercard validado al instante.',
                'modalities' => ['delivery', 'recojo'],
                'requires_change_amount' => false,
                'available' => $niubizDisponible,
                'online' => true,
            ],
        ];
    }
}
