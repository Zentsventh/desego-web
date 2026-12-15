<?php

namespace App\Services\Pedidos;

use App\Contracts\Desego\ComandasContrato;
use App\Contracts\Desego\PagosContrato;
use App\Services\Catalogo\CatalogoService;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\Idempotencia;
use App\Services\Compartido\ParametrosNegocio;
use App\Services\Integraciones\NotificacionColaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\CanalComercial;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoDespacho;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoParticipante;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\ModalidadPedido;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Servicio central del módulo M04: Cotización en servidor, registro idempotente de pedidos omnicanal,
 * comandas presenciales (`ComandasContrato`), máquina de estados y seguimiento autorizado (RB-01, RB-02, RB-05).
 */
class PedidoService implements ComandasContrato
{
    public function __construct(
        private CatalogoService $catalogo,
        private Idempotencia $idempotencia,
        private Auditoria $auditoria,
        private ParametrosNegocio $parametros,
        private NotificacionColaService $notificaciones,
    ) {}

    /**
     * Normaliza el payload del storefront web (`Store.tsx`) al contrato canónico de cotización/pedido.
     *
     * @param  array<string, mixed>  $entrada
     * @return array<string, mixed>
     */
    public function normalizarEntradaTienda(array $entrada): array
    {
        $validados = Validator::make($entrada, [
            'order_type' => ['required', Rule::in(['Para llevar', 'Delivery'])],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
            'items.*.selected_options' => ['sometimes', 'array', 'max:30'],
            'items.*.selected_options.*' => ['integer', 'min:1', 'distinct'],
        ])->validate();

        return [
            'canal' => Canal::Web->value,
            'modalidad' => $validados['order_type'] === 'Delivery'
                ? ModalidadPedido::Delivery->value
                : ModalidadPedido::Recojo->value,
            'zona_id' => $entrada['delivery_zone_id'] ?? null,
            'direccion' => $entrada['address_line'] ?? null,
            'nombre' => $entrada['customer_name'] ?? null,
            'telefono' => $entrada['phone'] ?? null,
            'correo' => $entrada['email'] ?? null,
            'consentimiento' => $entrada['consent'] ?? false,
            'promocion' => $entrada['coupon_code'] ?? null,
            'items' => array_map(static fn (array $item): array => [
                'variante_id' => (int) $item['product_id'],
                'cantidad' => (int) $item['quantity'],
                'observacion' => $item['notes'] ?? null,
                'opciones' => array_map(
                    static fn (int $id): array => ['id' => $id, 'cantidad' => 1],
                    $item['selected_options'] ?? [],
                ),
            ], $validados['items']),
        ];
    }

    /**
     * Calcula subtotal, descuentos por promoción vigente, extras de opciones y tarifa de reparto en servidor (RB-01).
     *
     * @param  array<string, mixed>  $entrada
     * @return array{items: list<array<string, mixed>>, subtotal: string, descuento: string, delivery_fee: string, total: string, moneda: string}
     */
    public function cotizar(array $entrada, ?int $clienteId = null, bool $bloquearPromociones = false): array
    {
        $datos = Validator::make($entrada, [
            'canal' => ['required', Rule::in(Canal::valores())],
            'modalidad' => ['required', Rule::in(ModalidadPedido::valores())],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.variante_id' => ['required', 'integer', 'min:1'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:30'],
            'items.*.observacion' => ['nullable', 'string', 'max:300'],
            'items.*.opciones' => ['sometimes', 'array', 'max:30'],
            'items.*.opciones.*.id' => ['sometimes', 'integer', 'distinct'],
            'items.*.opciones.*.opcion_id' => ['sometimes', 'integer', 'distinct'],
            'items.*.opciones.*.cantidad' => ['nullable', 'integer', 'min:1', 'max:20'],
            'zona_id' => ['required_if:modalidad,delivery', 'nullable', 'integer'],
            'promocion' => ['nullable', 'string', 'max:50'],
        ])->validate();

        $canalPrecio = $this->canalComercialDe((string) $datos['canal']);
        $ahoraUtc = CarbonImmutable::now('UTC');
        $lineas = [];
        $subtotalCentimos = 0;
        $descuentoTotalCentimos = 0;
        $promocionAplicada = null;

        foreach ($datos['items'] as $item) {
            $varianteId = (int) $item['variante_id'];
            $cantidad = (int) $item['cantidad'];

            $variante = DB::table('variantes_producto as v')
                ->join('productos as p', 'p.id', '=', 'v.producto_id')
                ->join('categorias_producto as c', 'c.id', '=', 'p.categoria_id')
                ->where('v.id', $varianteId)
                ->where('v.activa', 1)
                ->where('p.activo', 1)
                ->where('p.disponible', 1)
                ->where('c.activa', 1)
                ->select(['v.id', 'v.nombre as variante', 'p.nombre', 'p.estacion_id'])
                ->first();

            $precio = $this->catalogo->precioVigente($varianteId, $canalPrecio);
            if (
                $variante === null
                || $precio === null
                || ! $this->catalogo->disponibleEnCanal($varianteId, $canalPrecio)
                || ! $this->catalogo->componentesComboDisponibles($varianteId, $canalPrecio)
            ) {
                throw ValidationException::withMessages([
                    'items' => 'Uno o más productos seleccionados no se encuentran disponibles para este canal.',
                ]);
            }

            $reglasOpciones = DB::table('variantes_opciones as vo')
                ->join('opciones_producto as o', 'o.id', '=', 'vo.opcion_id')
                ->where('vo.variante_id', $varianteId)
                ->get()
                ->keyBy('opcion_id');

            $seleccionadas = [];
            foreach ($item['opciones'] ?? [] as $op) {
                $opId = (int) ($op['opcion_id'] ?? $op['id'] ?? 0);
                if ($opId > 0) {
                    $seleccionadas[$opId] = max(1, (int) ($op['cantidad'] ?? 1));
                }
            }

            foreach ($reglasOpciones as $opId => $regla) {
                $cantSel = $seleccionadas[(int) $opId] ?? 0;
                if ($cantSel < (int) $regla->cantidad_min || $cantSel > (int) $regla->cantidad_max || ($cantSel > 0 && ! (bool) $regla->activa)) {
                    throw ValidationException::withMessages([
                        'items' => 'Revisa los complementos obligatorios y los límites permitidos.',
                    ]);
                }
            }

            $grupos = DB::table('grupos_opciones_producto')->where('variante_id', $varianteId)->get();
            foreach ($grupos as $grupo) {
                $cantidadSeleccionada = $reglasOpciones->where('grupo_id', $grupo->id)
                    ->sum(static fn (object $regla): int => $seleccionadas[(int) $regla->opcion_id] ?? 0);
                if (($grupo->obligatorio && $cantidadSeleccionada < 1) || $cantidadSeleccionada > (int) $grupo->max_selecciones) {
                    throw ValidationException::withMessages([
                        'items' => 'Revisa los complementos obligatorios y los límites permitidos.',
                    ]);
                }
            }

            $opcionesLinea = [];
            $extraPorUnidadCentimos = 0;
            foreach ($seleccionadas as $opId => $cantOp) {
                $regla = $reglasOpciones->get($opId);
                if ($regla === null) {
                    throw ValidationException::withMessages([
                        'items' => 'La opción solicitada no corresponde a la variante elegida.',
                    ]);
                }
                $precioOpCentimos = self::aCentimos((string) $regla->precio_extra);
                $extraPorUnidadCentimos += $precioOpCentimos * $cantOp;
                $opcionesLinea[] = [
                    'opcion_id' => $opId,
                    'cantidad' => $cantOp,
                    'precio_unitario' => ApiRespuesta::monto((string) $regla->precio_extra),
                ];
            }

            $precioBaseCentimos = self::aCentimos($precio);
            $descuentoUnitarioCentimos = 0;

            $totalLineaCentimos = ($precioBaseCentimos - $descuentoUnitarioCentimos + $extraPorUnidadCentimos) * $cantidad;
            $subtotalCentimos += $totalLineaCentimos;
            $descuentoTotalCentimos += $descuentoUnitarioCentimos * $cantidad;

            $etiqueta = $variante->variante === 'Regular'
                ? (string) $variante->nombre
                : $variante->nombre.' · '.$variante->variante;

            $lineas[] = [
                'variante_id' => $varianteId,
                'descripcion_snapshot' => mb_substr($etiqueta, 0, 220),
                'cantidad' => $cantidad,
                'precio_unitario' => $precio,
                'descuento_unitario' => self::desdeCentimos($descuentoUnitarioCentimos),
                'observacion' => isset($item['observacion']) && trim((string) $item['observacion']) !== ''
                    ? trim((string) $item['observacion'])
                    : null,
                'opciones' => $opcionesLinea,
                'estacion_id' => $variante->estacion_id !== null ? (int) $variante->estacion_id : null,
                'total' => self::desdeCentimos($totalLineaCentimos),
            ];
        }

        [$lineas, $descuentoTotalCentimos, $promocionAplicada] = $this->aplicarPromocion(
            $lineas, $subtotalCentimos, $datos['promocion'] ?? null, $clienteId, $entrada, $ahoraUtc, $bloquearPromociones,
        );
        $subtotalCentimos -= $descuentoTotalCentimos;

        $tarifaCentimos = 0;
        if ($datos['modalidad'] === ModalidadPedido::Delivery->value) {
            $zona = DB::table('zonas_reparto')
                ->where('id', (int) $datos['zona_id'])
                ->where('activa', 1)
                ->first();

            if ($zona === null) {
                throw ValidationException::withMessages([
                    'zona_id' => 'Selecciona una zona de reparto activa con cobertura.',
                ]);
            }
            $tarifaCentimos = self::aCentimos((string) $zona->tarifa);
        }

        return [
            'items' => $lineas,
            'subtotal' => self::desdeCentimos($subtotalCentimos),
            'descuento' => self::desdeCentimos($descuentoTotalCentimos),
            'delivery_fee' => self::desdeCentimos($tarifaCentimos),
            'total' => self::desdeCentimos($subtotalCentimos + $tarifaCentimos),
            'moneda' => 'PEN',
            'promotion' => $promocionAplicada,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @param  array<string, mixed>  $entrada
     * @return array{list<array<string, mixed>>, int, ?array<string, mixed>}
     */
    private function aplicarPromocion(array $lineas, int $subtotal, ?string $codigo, ?int $clienteId, array $entrada, CarbonImmutable $ahora, bool $bloquear): array
    {
        $codigo = strtoupper(trim((string) $codigo));
        $consulta = DB::table('promociones')->where('activa', 1)->where('desde', '<=', $ahora)->where('hasta', '>', $ahora);
        if ($codigo !== '') {
            $consulta->where('tipo', 'coupon')->where('codigo', $codigo);
        } else {
            $consulta->where('tipo', 'automatic');
        }
        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        foreach ($consulta->orderBy('id')->get() as $promo) {
            if ($subtotal < self::aCentimos((string) $promo->compra_minima)) {
                continue;
            }
            $usos = DB::table('pedidos')->where('promocion_id', $promo->id)->where('estado', '<>', EstadoPedido::Cancelado->value);
            if ($promo->limite_usos !== null && (clone $usos)->count() >= (int) $promo->limite_usos) {
                continue;
            }
            if ((int) $promo->limite_cliente > 0) {
                if ($clienteId !== null) {
                    $usos->where('cliente_id', $clienteId);
                } else {
                    $telefono = preg_replace('/\D+/', '', (string) ($entrada['telefono'] ?? ''));
                    $correo = trim((string) ($entrada['correo'] ?? ''));
                    if (strlen($telefono) >= 9) {
                        $usos->join('clientes', 'clientes.id', '=', 'pedidos.cliente_id')
                            ->whereRaw("RIGHT(REGEXP_REPLACE(COALESCE(clientes.telefono, ''), '[^0-9]', ''), 9) = ?", [substr($telefono, -9)]);
                    } elseif ($correo !== '') {
                        $usos->join('clientes', 'clientes.id', '=', 'pedidos.cliente_id')->where('clientes.correo', $correo);
                    } else {
                        continue;
                    }
                }
                if ($usos->count() >= (int) $promo->limite_cliente) {
                    continue;
                }
            }

            $variantes = DB::table('promociones_variantes')->where('promocion_id', $promo->id)->pluck('variante_id')->map(static fn ($id): int => (int) $id)->all();
            $limite = $promo->descuento_maximo !== null ? self::aCentimos((string) $promo->descuento_maximo) : PHP_INT_MAX;
            $restanteFijo = $promo->tipo_descuento === 'fixed' ? self::aCentimos((string) $promo->descuento_valor) : PHP_INT_MAX;
            $nuevasLineas = [];
            $descuentoTotal = 0;
            foreach ($lineas as $linea) {
                $cantidad = (int) $linea['cantidad'];
                $precio = self::aCentimos($linea['precio_unitario']);
                $maximoLinea = $precio * $cantidad;
                $deseado = $promo->tipo_descuento === 'fixed'
                    ? $restanteFijo
                    : (int) round($precio * (float) ($promo->descuento_valor ?? $promo->descuento_pct) / 100) * $cantidad;
                $descuento = in_array((int) $linea['variante_id'], $variantes, true) ? min($maximoLinea, $deseado, $limite) : 0;
                $unitario = intdiv($descuento, $cantidad);
                $resto = $descuento % $cantidad;
                $totalOriginalUnitario = intdiv(self::aCentimos($linea['total']), $cantidad);
                foreach ([[$cantidad - $resto, $unitario], [$resto, $unitario + 1]] as [$unidades, $rebaja]) {
                    if ($unidades > 0) {
                        $nuevasLineas[] = [...$linea, 'cantidad' => $unidades, 'descuento_unitario' => self::desdeCentimos($rebaja), 'total' => self::desdeCentimos(($totalOriginalUnitario - $rebaja) * $unidades)];
                    }
                }
                $descuentoTotal += $descuento;
                $limite -= $descuento;
                $restanteFijo -= $descuento;
            }
            if ($descuentoTotal > 0) {
                return [$nuevasLineas, $descuentoTotal, [
                    'id' => (int) $promo->id,
                    'code' => $promo->tipo === 'automatic' ? '' : (string) $promo->codigo,
                    'name' => (string) $promo->nombre,
                    'discount_pct' => (float) $promo->descuento_pct,
                ]];
            }
        }
        if ($codigo !== '') {
            throw ValidationException::withMessages(['coupon_code' => 'El cupón no está disponible o no cumple las condiciones del pedido.']);
        }

        return [$lineas, 0, null];
    }

    /**
     * Registra un pedido digital o administrativo con garantía de idempotencia en `solicitudes_idempotentes`
     * y `pedidos.clave_idempotencia` (RB-02).
     *
     * @param  array<string, mixed>  $entrada
     * @return array{id: int, order_id: int, order_number: string, estado: string, total: string, moneda: string, cuenta_id: int}
     */
    public function crearPedidoMulticanal(array $entrada, string $claveIdempotencia, ?Actor $actor = null): array
    {
        return $this->idempotencia->ejecutar('pedido.crear', $claveIdempotencia, $entrada, function () use ($entrada, $claveIdempotencia, $actor): array {
            return DB::transaction(function () use ($entrada, $claveIdempotencia, $actor): array {
                $clientePromocionId = $actor?->clienteId;
                if ($clientePromocionId === null && $actor?->esPersonal() && ! empty($entrada['cliente_id'])) {
                    $clientePromocionId = (int) $entrada['cliente_id'];
                }
                $cotizacion = $this->cotizar($entrada, $clientePromocionId, true);
                $ahoraUtc = CarbonImmutable::now('UTC');
                $modalidad = (string) $entrada['modalidad'];
                $canal = (string) $entrada['canal'];

                $clienteId = $actor?->clienteId;
                $participanteId = null;
                $cuentaId = null;

                if ($modalidad === ModalidadPedido::Salon->value) {
                    $sesionId = ! empty($entrada['sesion_id']) ? (int) $entrada['sesion_id'] : 0;
                    $esPersonalSalon = $actor !== null
                        && $actor->esPersonal()
                        && ($actor->puede(Permiso::ComandaCrear) || $actor->puede(Permiso::MesaAtender));

                    if (! $esPersonalSalon) {
                        $tokenMesa = trim((string) ($entrada['_token_mesa'] ?? ''));
                        abort_unless($tokenMesa !== '' && $sesionId > 0, 403, 'Se requiere autorización de salón o token de mesa válido.');
                        $participante = DB::table('participantes_sesion')
                            ->where('sesion_id', $sesionId)
                            ->where('token_hash', hash('sha256', $tokenMesa))
                            ->where('estado', 'activo')
                            ->first(['id', 'cliente_id']);
                        abort_unless($participante !== null, 403, 'No tienes autorización para registrar pedidos en esta sesión.');
                        $participanteId = (int) $participante->id;
                        if ($clienteId === null && $participante->cliente_id !== null) {
                            $clienteId = (int) $participante->cliente_id;
                        }
                    }

                    if ($sesionId > 0) {
                        $cuentaId = (int) DB::table('cuentas')
                            ->where('sesion_id', $sesionId)
                            ->where('estado', EstadoCuenta::Abierta->value)
                            ->lockForUpdate()
                            ->value('id');
                    }
                    abort_unless($cuentaId !== null && $cuentaId > 0, 409, 'La mesa debe contar con una sesión y cuenta abiertas.');
                } else {
                    if ($clienteId === null && ! empty($entrada['cliente_id']) && $actor !== null && $actor->esPersonal()) {
                        $clienteCandidato = (int) $entrada['cliente_id'];
                        $existeCliente = DB::table('clientes')
                            ->where('id', $clienteCandidato)
                            ->where('estado', 'activo')
                            ->exists();
                        abort_unless($existeCliente, 422, 'El cliente indicado no existe o no está activo.');
                        $clienteId = $clienteCandidato;
                    }
                    if ($clienteId === null) {
                        $contacto = Validator::make($entrada, [
                            'nombre' => ['required', 'string', 'max:160'],
                            'telefono' => ['required', 'string', 'max:30'],
                            'correo' => ['nullable', 'email', 'max:254'],
                            'consentimiento' => ['accepted'],
                        ])->validate();

                        $clienteId = (int) DB::table('clientes')->insertGetId([
                            'nombre' => trim((string) $contacto['nombre']),
                            'telefono' => trim((string) $contacto['telefono']),
                            'correo' => $contacto['correo'] ?? null,
                            'creado_en' => $ahoraUtc,
                            'estado' => 'activo',
                        ]);

                        DB::table('consentimientos_cliente')->insert([
                            'cliente_id' => $clienteId,
                            'finalidad' => 'procesar_pedido',
                            'concedido' => 1,
                            'registrado_en' => $ahoraUtc,
                        ]);
                    }

                    $cuentaId = (int) DB::table('cuentas')->insertGetId([
                        'cliente_id' => $clienteId,
                        'estado' => EstadoCuenta::Abierta->value,
                        'abierta_en' => $ahoraUtc,
                    ]);
                }

                $pedidoId = (int) DB::table('pedidos')->insertGetId([
                    'cuenta_id' => $cuentaId,
                    'cliente_id' => $clienteId,
                    'creado_por' => $actor?->usuarioId,
                    'participante_id' => $participanteId,
                    'promocion_id' => $cotizacion['promotion']['id'] ?? null,
                    'canal' => $canal,
                    'modalidad' => $modalidad,
                    'estado' => EstadoPedido::PendienteConfirmacion->value,
                    'clave_idempotencia' => $claveIdempotencia,
                    'creado_en' => $ahoraUtc,
                ]);

                $this->insertarLineasCotizadas($pedidoId, $cotizacion['items']);

                if ($modalidad === ModalidadPedido::Delivery->value) {
                    $validadoDir = Validator::make($entrada, [
                        'direccion' => ['required', 'string', 'min:4', 'max:250'],
                    ])->validate();

                    $direccionClienteId = null;
                    if (! empty($entrada['direccion_cliente_id'])) {
                        $candidataDirId = (int) $entrada['direccion_cliente_id'];
                        $pertenece = DB::table('direcciones_cliente')
                            ->where('id', $candidataDirId)
                            ->where('cliente_id', $clienteId)
                            ->where('activa', 1)
                            ->exists();
                        if (! $pertenece) {
                            throw ValidationException::withMessages([
                                'direccion_cliente_id' => 'La dirección seleccionada no pertenece al cliente o está inactiva.',
                            ]);
                        }
                        $direccionClienteId = $candidataDirId;
                    }

                    DB::table('despachos')->insert([
                        'pedido_id' => $pedidoId,
                        'zona_id' => (int) $entrada['zona_id'],
                        'direccion_cliente_id' => $direccionClienteId,
                        'direccion_snapshot' => trim((string) $validadoDir['direccion']),
                        'estado' => EstadoDespacho::Pendiente->value,
                        'tarifa_aplicada' => $cotizacion['delivery_fee'],
                    ]);
                }

                DB::table('eventos_pedido')->insert([
                    'pedido_id' => $pedidoId,
                    'usuario_id' => $actor?->usuarioId,
                    'estado_anterior' => null,
                    'estado_nuevo' => EstadoPedido::PendienteConfirmacion->value,
                    'ocurrido_en' => $ahoraUtc,
                ]);

                $this->auditoria->registrar($actor?->usuarioId, 'pedido.creado', 'pedidos', $pedidoId, [
                    'canal' => $canal,
                    'modalidad' => $modalidad,
                    'total' => $cotizacion['total'],
                ]);

                $cliente = DB::table('clientes')
                    ->where('id', $clienteId)
                    ->first(['nombre', 'correo']);
                $correoCliente = trim((string) ($cliente->correo ?? ''));
                if ($correoCliente !== '' && filter_var($correoCliente, FILTER_VALIDATE_EMAIL) !== false) {
                    $numeroPedido = self::formatearNumero($pedidoId);
                    $this->notificaciones->encolar([
                        'cliente_id' => $clienteId,
                        'pedido_id' => $pedidoId,
                        'canal' => 'correo',
                        'tipo' => 'compra_cliente',
                        'destinatario' => $correoCliente,
                    ], sprintf(
                        "Hola %s,\n\nRecibimos tu pedido %s por S/ %s. El pedido está pendiente de confirmación; te avisaremos cuando cambie su estado.\n\nGracias por elegir DESEGO.",
                        trim((string) ($cliente->nombre ?? '')),
                        $numeroPedido,
                        $cotizacion['total'],
                    ), 'Recibimos tu pedido '.$numeroPedido.' · DESEGO');
                }

                return [
                    'id' => $pedidoId,
                    'order_id' => $pedidoId,
                    'order_number' => self::formatearNumero($pedidoId),
                    'cuenta_id' => $cuentaId,
                    'estado' => EstadoPedido::PendienteConfirmacion->value,
                    'total' => $cotizacion['total'],
                    'subtotal' => $cotizacion['subtotal'],
                    'delivery_fee' => $cotizacion['delivery_fee'],
                    'moneda' => 'PEN',
                ];
            });
        });
    }

    /**
     * Implementación de {@see ComandasContrato::registrarPedidoSalon()}: registra una comanda presencial
     * confirmada en la cuenta de salón y genera sus preparaciones KDS por estación.
     */
    public function registrarPedidoSalon(
        int $cuentaId,
        ?int $participanteId,
        ?int $creadoPorUsuarioId,
        string $canal,
        string $claveIdempotencia,
        array $lineas,
    ): array {
        $payloadNormalizado = [
            'cuenta_id' => $cuentaId,
            'participante_id' => $participanteId,
            'canal' => $canal,
            'lineas' => $lineas,
        ];

        return $this->idempotencia->ejecutar('comanda.salon', $claveIdempotencia, $payloadNormalizado, function () use (
            $cuentaId,
            $participanteId,
            $creadoPorUsuarioId,
            $canal,
            $claveIdempotencia,
            $lineas,
        ): array {
            return DB::transaction(function () use (
                $cuentaId,
                $participanteId,
                $creadoPorUsuarioId,
                $canal,
                $claveIdempotencia,
                $lineas,
            ): array {
                $cuenta = DB::table('cuentas')->where('id', $cuentaId)->lockForUpdate()->first();
                abort_unless($cuenta !== null && $cuenta->estado === EstadoCuenta::Abierta->value, 409, 'La cuenta de la sesión no está abierta.');

                $itemsEntrada = array_map(static function (array $linea): array {
                    $variantePorDefecto = isset($linea['variante_id']) && (int) $linea['variante_id'] > 0
                        ? (int) $linea['variante_id']
                        : (int) ($linea['producto_id'] ?? 0);

                    if (! isset($linea['variante_id']) && isset($linea['producto_id'])) {
                        $primeraVariante = DB::table('variantes_producto')
                            ->where('producto_id', (int) $linea['producto_id'])
                            ->where('activa', 1)
                            ->orderBy('id')
                            ->value('id');
                        if ($primeraVariante !== null) {
                            $variantePorDefecto = (int) $primeraVariante;
                        }
                    }

                    return [
                        'variante_id' => $variantePorDefecto,
                        'cantidad' => max(1, (int) ($linea['cantidad'] ?? 1)),
                        'observacion' => $linea['observacion'] ?? null,
                        'opciones' => $linea['opciones'] ?? [],
                    ];
                }, $lineas);

                $cotizacion = $this->cotizar([
                    'canal' => in_array($canal, Canal::valores(), true) ? $canal : Canal::Qr->value,
                    'modalidad' => ModalidadPedido::Salon->value,
                    'items' => $itemsEntrada,
                ]);

                $clienteId = $cuenta->cliente_id !== null ? (int) $cuenta->cliente_id : null;
                if ($clienteId === null && $participanteId !== null) {
                    $clientePart = DB::table('participantes_sesion')->where('id', $participanteId)->value('cliente_id');
                    $clienteId = $clientePart !== null ? (int) $clientePart : null;
                }

                $ahoraUtc = CarbonImmutable::now('UTC');
                $pedidoId = (int) DB::table('pedidos')->insertGetId([
                    'cuenta_id' => $cuentaId,
                    'cliente_id' => $clienteId,
                    'creado_por' => $creadoPorUsuarioId,
                    'participante_id' => $participanteId,
                    'canal' => in_array($canal, Canal::valores(), true) ? $canal : Canal::Qr->value,
                    'modalidad' => ModalidadPedido::Salon->value,
                    'estado' => EstadoPedido::Confirmado->value,
                    'clave_idempotencia' => $claveIdempotencia,
                    'creado_en' => $ahoraUtc,
                    'confirmado_en' => $ahoraUtc,
                ]);

                $detalleIds = $this->insertarLineasCotizadas($pedidoId, $cotizacion['items']);
                $preparacionesCreadas = $this->generarPreparacionesPedido($pedidoId, $detalleIds);

                DB::table('eventos_pedido')->insert([
                    'pedido_id' => $pedidoId,
                    'usuario_id' => $creadoPorUsuarioId,
                    'estado_anterior' => null,
                    'estado_nuevo' => EstadoPedido::Confirmado->value,
                    'motivo' => 'Comanda presencial confirmada',
                    'ocurrido_en' => $ahoraUtc,
                ]);

                return [
                    'pedido_id' => $pedidoId,
                    'estado' => EstadoPedido::Confirmado->value,
                    'total' => $cotizacion['total'],
                    'preparaciones' => $preparacionesCreadas,
                ];
            });
        });
    }

    /**
     * Obtiene el detalle completo de un pedido verificando titularidad, sesión de visitante o permiso de personal.
     *
     * @param  list<int>  $pedidosSesionWeb
     * @return array<string, mixed>
     */
    public function obtenerDetalleAutorizado(
        int $pedidoId,
        ?Actor $actor = null,
        ?string $tokenParticipante = null,
        array $pedidosSesionWeb = [],
    ): array {
        $pedido = DB::table('pedidos')->where('id', $pedidoId)->first();
        abort_unless($pedido !== null, 404, 'El pedido solicitado no existe.');

        $autorizado = false;
        if ($actor !== null && $actor->esPersonal() && $actor->puede(Permiso::PedidoVer)) {
            $autorizado = true;
        } elseif ($actor !== null && $actor->clienteId !== null && (int) $pedido->cliente_id === $actor->clienteId) {
            $autorizado = true;
        } elseif (in_array($pedidoId, array_map('intval', $pedidosSesionWeb), true)) {
            $autorizado = true;
        } elseif ($tokenParticipante !== null && trim($tokenParticipante) !== '' && $pedido->participante_id !== null) {
            $participante = DB::table('participantes_sesion')
                ->where('token_hash', hash('sha256', trim($tokenParticipante)))
                ->where('estado', EstadoParticipante::Activo->value)
                ->where('expira_en', '>', CarbonImmutable::now('UTC'))
                ->first();
            if ($participante !== null && (int) $participante->id === (int) $pedido->participante_id) {
                $autorizado = true;
            }
        }

        abort_unless($autorizado, 404, 'El pedido solicitado no existe o no tienes acceso a él.');

        return $this->construirDetalle($pedido);
    }

    /**
     * Lista pedidos para el panel administrativo (`PedidosSeccion` y `AdminOrdersWorkspace`).
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function listarParaAdmin(Actor $actor, array $filtros = []): array
    {
        abort_unless($actor->puede(Permiso::PedidoVer), 403);

        $consulta = DB::table('pedidos as p')
            ->leftJoin('clientes as cl', 'cl.id', '=', 'p.cliente_id')
            ->leftJoin('cuentas as cu', 'cu.id', '=', 'p.cuenta_id')
            ->leftJoin('ocupaciones_mesa as om', static function ($join): void {
                $join->on('om.sesion_id', '=', 'cu.sesion_id');
            })
            ->leftJoin('mesas as m', 'm.id', '=', 'om.mesa_id')
            ->leftJoin('despachos as d', 'd.pedido_id', '=', 'p.id')
            ->leftJoin('zonas_reparto as zr', 'zr.id', '=', 'd.zona_id')
            ->orderByDesc('p.id')
            ->limit(150)
            ->select([
                'p.*',
                'cl.nombre as cliente_nombre',
                'cl.telefono as cliente_telefono',
                'cl.correo as cliente_correo',
                'cu.estado as cuenta_estado',
                'm.codigo as mesa_codigo',
                'd.direccion_snapshot',
                'd.tarifa_aplicada',
                'd.estado as despacho_estado',
                'zr.nombre as zona_nombre',
            ]);

        if (! empty($filtros['estado'])) {
            $consulta->where('p.estado', (string) $filtros['estado']);
        }
        if (! empty($filtros['modalidad'])) {
            $consulta->where('p.modalidad', (string) $filtros['modalidad']);
        }
        if (! empty($filtros['canal'])) {
            $consulta->where('p.canal', (string) $filtros['canal']);
        }

        $filas = $consulta->get();
        $pedidoIds = $filas->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $detallesPorPedido = [];
        if ($pedidoIds !== []) {
            $detallesRows = DB::table('detalles_pedido')->whereIn('pedido_id', $pedidoIds)->orderBy('id')->get();
            $detalleIds = $detallesRows->pluck('id')->all();
            $extras = [];
            if ($detalleIds !== []) {
                foreach (DB::table('opciones_detalle_pedido')->whereIn('detalle_id', $detalleIds)->get() as $op) {
                    $extras[(int) $op->detalle_id] = ($extras[(int) $op->detalle_id] ?? 0.0)
                        + ((float) $op->precio_unitario * (int) $op->cantidad);
                }
            }
            foreach ($detallesRows as $det) {
                $extra = $extras[(int) $det->id] ?? 0.0;
                $subtotalLinea = round(((float) $det->precio_unitario - (float) $det->descuento_unitario + $extra) * (int) $det->cantidad, 2);
                $detallesPorPedido[(int) $det->pedido_id][] = [
                    'id' => (int) $det->id,
                    'product_id' => (int) $det->variante_id,
                    'product_name' => (string) $det->descripcion_snapshot,
                    'quantity' => (int) $det->cantidad,
                    'unit_price' => (float) $det->precio_unitario,
                    'discount' => (float) $det->descuento_unitario,
                    'line_total' => $subtotalLinea,
                    'notes' => $det->observacion,
                ];
            }
        }

        $pagosPorCuenta = [];
        $reembolsosPorCuenta = [];
        $cuentaIds = $filas->pluck('cuenta_id')->unique()->filter()->all();
        if ($cuentaIds !== []) {
            foreach (DB::table('pagos')->whereIn('cuenta_id', $cuentaIds)->whereIn('estado', [EstadoPago::Aprobado->value, EstadoPago::Reembolsado->value])->get() as $pg) {
                if ($pg->estado === EstadoPago::Aprobado->value) {
                    $pagosPorCuenta[(int) $pg->cuenta_id][] = $pg;
                } else {
                    $reembolsosPorCuenta[(int) $pg->cuenta_id][] = $pg;
                }
            }
        }

        $orders = [];
        $pendientes = 0;
        $hoyLima = CarbonImmutable::now('America/Lima')->toDateString();
        $pedidosHoy = 0;

        foreach ($filas as $fila) {
            $pid = (int) $fila->id;
            $items = $detallesPorPedido[$pid] ?? [];
            $subtotal = round(array_sum(array_column($items, 'line_total')), 2);
            $envio = round((float) ($fila->tarifa_aplicada ?? 0), 2);
            $total = round($subtotal + $envio, 2);

            $pagosCuenta = $pagosPorCuenta[(int) $fila->cuenta_id] ?? [];
            $reembolsosCuenta = $reembolsosPorCuenta[(int) $fila->cuenta_id] ?? [];
            $montoPagado = array_sum(array_map(static fn (object $p): float => (float) $p->monto, $pagosCuenta));
            $estaPagado = $fila->cuenta_estado === EstadoCuenta::Pagada->value || ($total > 0 && $montoPagado + 0.009 >= $total);
            $estaReembolsado = ! $estaPagado && $reembolsosCuenta !== [];
            $ultimoPago = $pagosCuenta !== [] ? end($pagosCuenta) : ($reembolsosCuenta !== [] ? end($reembolsosCuenta) : null);
            $medioPago = $ultimoPago !== null ? self::etiquetaMedioPagoUi((string) $ultimoPago->medio) : 'Pendiente';

            $creadoIso = ApiRespuesta::fechaIso((string) $fila->creado_en) ?? (string) $fila->creado_en;
            if (CarbonImmutable::parse((string) $fila->creado_en, 'UTC')->setTimezone('America/Lima')->toDateString() === $hoyLima) {
                $pedidosHoy++;
            }
            if (! in_array($fila->estado, [EstadoPedido::Entregado->value, EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value], true)) {
                $pendientes++;
            }

            $resumenItems = implode(', ', array_map(
                static fn (array $i): string => $i['quantity'].'x '.$i['product_name'],
                array_slice($items, 0, 3),
            ));

            $notaPedido = '';
            foreach ($items as $itemDetalle) {
                if (is_string($itemDetalle['notes'] ?? null) && trim($itemDetalle['notes']) !== '') {
                    $notaPedido = trim($itemDetalle['notes']);
                    break;
                }
            }

            $estadoUi = ((string) $fila->estado === EstadoPedido::Listo->value && (string) ($fila->despacho_estado ?? '') === EstadoDespacho::EnRuta->value)
                ? 'En reparto'
                : self::etiquetaEstadoUi((string) $fila->estado);

            $orders[] = [
                'id' => $pid,
                'cuenta_id' => (int) $fila->cuenta_id,
                'order_number' => self::formatearNumero($pid),
                'customer_id' => $fila->cliente_id !== null ? (int) $fila->cliente_id : null,
                'customer_name' => $fila->cliente_nombre ?? ($fila->mesa_codigo !== null ? 'Mesa '.$fila->mesa_codigo : 'Cliente mostrador'),
                'recipient_phone' => $fila->cliente_telefono ?? '',
                'customer_email' => $fila->cliente_correo ?? '',
                'order_type' => self::etiquetaModalidad((string) $fila->modalidad),
                'order_channel' => (string) $fila->canal,
                'modalidad' => (string) $fila->modalidad,
                'canal' => (string) $fila->canal,
                'table_label' => $fila->mesa_codigo !== null ? 'Mesa '.str_pad((string) $fila->mesa_codigo, 2, '0', STR_PAD_LEFT) : '',
                'status' => $estadoUi,
                'estado' => (string) $fila->estado,
                'payment_status' => $estaPagado ? 'Pagado' : ($estaReembolsado ? 'Reembolsado' : 'Pendiente'),
                'payment_method' => $medioPago,
                'notes' => $notaPedido,
                'subtotal' => $subtotal,
                'discount' => 0.0,
                'delivery_fee' => $envio,
                'total' => $total,
                'address_line' => $fila->direccion_snapshot ?? '',
                'zone' => $fila->zona_nombre ?? '',
                'delivery_status' => $fila->despacho_estado ?? null,
                'item_summary' => $resumenItems,
                'items' => $items,
                'created_at' => $creadoIso,
            ];
        }

        return [
            'orders' => $orders,
            'customers' => DB::table('clientes')->where('estado', 'activo')->orderByDesc('id')->limit(100)->get([
                'id', 'nombre as full_name', 'telefono as phone', 'correo as email',
            ])->all(),
            'tables' => DB::table('mesas')->where('estado', '<>', 'inactiva')->orderBy('id')->get([
                'id', 'codigo', 'capacidad as capacity', 'estado as status',
            ])->map(static fn (object $m): array => [
                'id' => (int) $m->id,
                'label' => 'Mesa '.str_pad((string) $m->codigo, 2, '0', STR_PAD_LEFT),
                'capacity' => (int) $m->capacity,
                'status' => (string) $m->status,
            ])->all(),
            'delivery_zones' => DB::table('zonas_reparto')->where('activa', 1)->orderBy('id')->get([
                'id', 'nombre as name', 'tarifa as delivery_fee',
            ])->all(),
            'summary' => [
                'orders_today' => $pedidosHoy,
                'pending_orders' => $pendientes,
                'orders_total' => count($orders),
            ],
        ];
    }

    /**
     * Ejecuta una transición autorizada del estado operativo del pedido respetando RB-05 y RN-09.
     *
     * @return array{id: int, estado: string, message: string}
     */
    public function cambiarEstadoPedido(int $pedidoId, string $estadoEntrada, Actor $actor, ?string $motivo = null): array
    {
        $estadoDestino = self::mapearEstadoEntrada($estadoEntrada);
        if (in_array($estadoDestino, [EstadoPedido::Cancelado, EstadoPedido::Rechazado], true)) {
            abort_unless($actor->puede(Permiso::PedidoCancelar), 403, 'No tienes permiso para anular o rechazar pedidos.');
        } else {
            abort_unless(
                $actor->puede(Permiso::PedidoCrear) || $actor->puede(Permiso::PreparacionActualizar) || $actor->puede(Permiso::MesaAtender),
                403,
                'No tienes permiso para actualizar el estado del pedido.',
            );
        }

        return DB::transaction(function () use ($pedidoId, $estadoDestino, $actor, $motivo): array {
            $pedido = DB::table('pedidos')->where('id', $pedidoId)->lockForUpdate()->first();
            abort_unless($pedido !== null, 404, 'Pedido no encontrado.');

            $estadoActual = EstadoPedido::from((string) $pedido->estado);
            if ($estadoActual === $estadoDestino) {
                return ['id' => $pedidoId, 'estado' => $estadoDestino->value, 'message' => 'El pedido ya se encuentra en ese estado.'];
            }

            if ($estadoActual === EstadoPedido::PendienteConfirmacion && $estadoDestino === EstadoPedido::EnPreparacion) {
                $this->confirmarInterno($pedido, $actor);
                $estadoActual = EstadoPedido::Confirmado;
            }

            abort_unless(
                $estadoActual->puedePasarA($estadoDestino),
                409,
                "Transición no permitida de {$estadoActual->value} a {$estadoDestino->value}.",
            );

            if ($estadoDestino === EstadoPedido::Confirmado) {
                $this->confirmarInterno($pedido, $actor);

                return ['id' => $pedidoId, 'estado' => EstadoPedido::Confirmado->value, 'message' => 'Pedido confirmado y enviado a cocina.'];
            }

            if ($estadoDestino === EstadoPedido::Listo) {
                $hayPendientes = DB::table('preparaciones as pr')
                    ->join('detalles_pedido as dp', 'dp.id', '=', 'pr.detalle_id')
                    ->where('dp.pedido_id', $pedidoId)
                    ->whereNotIn('pr.estado', [
                        EstadoPreparacion::Lista->value,
                        EstadoPreparacion::Servida->value,
                        EstadoPreparacion::Cancelada->value,
                    ])
                    ->exists();
                abort_if($hayPendientes, 409, 'Todas las estaciones de cocina deben finalizar sus preparaciones antes de declarar listo el pedido.');
            }

            if ($estadoDestino === EstadoPedido::Entregado && $pedido->modalidad === ModalidadPedido::Delivery->value) {
                $despachoEntregado = DB::table('despachos')
                    ->where('pedido_id', $pedidoId)
                    ->where('estado', EstadoDespacho::Entregado->value)
                    ->exists();
                abort_unless($despachoEntregado, 409, 'Los pedidos delivery deben confirmarse desde el módulo de Despacho.');
            }

            if ($estadoDestino === EstadoPedido::Entregado) {
                $detalleIds = DB::table('detalles_pedido')->where('pedido_id', $pedidoId)->pluck('id');
                if ($detalleIds->isNotEmpty()) {
                    DB::table('preparaciones')
                        ->whereIn('detalle_id', $detalleIds)
                        ->where('estado', EstadoPreparacion::Lista->value)
                        ->update(['estado' => EstadoPreparacion::Servida->value]);
                }
            }

            if (in_array($estadoDestino, [EstadoPedido::Cancelado, EstadoPedido::Rechazado], true)) {
                $motivoLimpio = trim((string) ($motivo ?? 'Cancelación administrativa'));
                $this->limpiarRecursosPedidoCancelado($pedidoId, (int) $pedido->cuenta_id);
            } else {
                $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;
            }

            DB::table('pedidos')->where('id', $pedidoId)->update(['estado' => $estadoDestino->value]);
            DB::table('eventos_pedido')->insert([
                'pedido_id' => $pedidoId,
                'usuario_id' => $actor->usuarioId,
                'estado_anterior' => $estadoActual->value,
                'estado_nuevo' => $estadoDestino->value,
                'motivo' => $motivoLimpio,
                'ocurrido_en' => CarbonImmutable::now('UTC'),
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'pedido.'.$estadoDestino->value, 'pedidos', $pedidoId, [
                'anterior' => $estadoActual->value,
                'nuevo' => $estadoDestino->value,
            ]);

            return [
                'id' => $pedidoId,
                'estado' => $estadoDestino->value,
                'message' => 'Estado del pedido actualizado correctamente.',
            ];
        });
    }

    /**
     * Lleva el pedido al estado pedido desde el panel recorriendo los pasos intermedios del ciclo de vida
     * (pendiente → confirmado → en preparación → listo → entregado). Al declarar «listo» se cierran las
     * preparaciones de cocina pendientes como decisión explícita del personal autorizado.
     *
     * @return array{id: int, estado: string, message: string}
     */
    public function avanzarEstadoPedido(int $pedidoId, string $estadoEntrada, Actor $actor, ?string $motivo = null): array
    {
        $destino = self::mapearEstadoEntrada($estadoEntrada);
        if (in_array($destino, [EstadoPedido::Cancelado, EstadoPedido::Rechazado, EstadoPedido::PendienteConfirmacion], true)) {
            return $this->cambiarEstadoPedido($pedidoId, $destino->value, $actor, $motivo);
        }

        $cadena = [
            EstadoPedido::PendienteConfirmacion,
            EstadoPedido::Confirmado,
            EstadoPedido::EnPreparacion,
            EstadoPedido::Listo,
            EstadoPedido::Entregado,
        ];

        $pedido = DB::table('pedidos')->where('id', $pedidoId)->first();
        abort_unless($pedido !== null, 404, 'Pedido no encontrado.');
        $actual = EstadoPedido::from((string) $pedido->estado);

        if ($actual === $destino) {
            return ['id' => $pedidoId, 'estado' => $destino->value, 'message' => 'El pedido ya se encuentra en ese estado.'];
        }

        abort_if(
            $actual->esFinal(),
            422,
            "El pedido está {$actual->value} y ya no admite cambios de estado.",
        );

        $indiceActual = $actual === EstadoPedido::Borrador ? 0 : (int) array_search($actual, $cadena, true);
        $indiceDestino = (int) array_search($destino, $cadena, true);
        abort_if(
            $indiceDestino < $indiceActual,
            422,
            "No se puede retroceder el pedido de {$actual->value} a {$destino->value}.",
        );

        $resultado = ['id' => $pedidoId, 'estado' => $actual->value, 'message' => 'Estado del pedido actualizado correctamente.'];
        for ($i = $indiceActual + 1; $i <= $indiceDestino; $i++) {
            $paso = $cadena[$i];
            if ($paso === EstadoPedido::Listo) {
                $this->asegurarPreparacionesPedido($pedidoId);
                $detalleIds = DB::table('detalles_pedido')->where('pedido_id', $pedidoId)->pluck('id');
                if ($detalleIds->isNotEmpty()) {
                    DB::table('preparaciones')
                        ->whereIn('detalle_id', $detalleIds)
                        ->whereNotIn('estado', [
                            EstadoPreparacion::Lista->value,
                            EstadoPreparacion::Servida->value,
                            EstadoPreparacion::Cancelada->value,
                        ])
                        ->update(['estado' => EstadoPreparacion::Lista->value]);
                }
            }
            $resultado = $this->cambiarEstadoPedido($pedidoId, $paso->value, $actor, $motivo);
        }

        return $resultado;
    }

    /**
     * Permite al cliente titular cancelar un pedido que aún no ha iniciado preparación en cocina (RN-07).
     *
     * @return array{id: int, estado: string, message: string}
     */
    public function cancelarPorCliente(int $pedidoId, Actor $actor, ?string $motivo = null): array
    {
        abort_unless($actor->clienteId !== null, 403);

        return DB::transaction(function () use ($pedidoId, $actor, $motivo): array {
            $pedido = DB::table('pedidos')
                ->where('id', $pedidoId)
                ->where('cliente_id', $actor->clienteId)
                ->lockForUpdate()
                ->first();
            abort_unless($pedido !== null, 404, 'Pedido no encontrado.');

            $estadoActual = EstadoPedido::from((string) $pedido->estado);
            abort_unless(
                in_array($estadoActual, [EstadoPedido::Borrador, EstadoPedido::PendienteConfirmacion], true),
                409,
                'El pedido ya está confirmado en cocina y no puede cancelarse directamente.',
            );

            DB::table('pedidos')->where('id', $pedidoId)->update(['estado' => EstadoPedido::Cancelado->value]);
            $this->limpiarRecursosPedidoCancelado($pedidoId, (int) $pedido->cuenta_id);
            DB::table('eventos_pedido')->insert([
                'pedido_id' => $pedidoId,
                'usuario_id' => $actor->usuarioId,
                'estado_anterior' => $estadoActual->value,
                'estado_nuevo' => EstadoPedido::Cancelado->value,
                'motivo' => $motivo !== null && trim($motivo) !== '' ? trim($motivo) : 'Cancelado por el cliente',
                'ocurrido_en' => CarbonImmutable::now('UTC'),
            ]);
            $this->auditoria->registrar($actor->usuarioId, 'pedido.cancelado_cliente', 'pedidos', $pedidoId);

            return ['id' => $pedidoId, 'estado' => EstadoPedido::Cancelado->value, 'message' => 'Pedido cancelado correctamente.'];
        });
    }

    private function limpiarRecursosPedidoCancelado(int $pedidoId, int $cuentaId): void
    {
        $detalleIds = DB::table('detalles_pedido')->where('pedido_id', $pedidoId)->pluck('id');
        if ($detalleIds->isNotEmpty()) {
            DB::table('preparaciones')
                ->whereIn('detalle_id', $detalleIds)
                ->whereNotIn('estado', [EstadoPreparacion::Servida->value, EstadoPreparacion::Cancelada->value])
                ->update(['estado' => EstadoPreparacion::Cancelada->value]);
        }

        DB::table('despachos')
            ->where('pedido_id', $pedidoId)
            ->whereNotIn('estado', [EstadoDespacho::Entregado->value, EstadoDespacho::Cancelado->value])
            ->update(['estado' => EstadoDespacho::Cancelado->value]);

        $otrosActivos = DB::table('pedidos')
            ->where('cuenta_id', $cuentaId)
            ->where('id', '<>', $pedidoId)
            ->whereNotIn('estado', [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value])
            ->exists();

        if (! $otrosActivos) {
            $pagosPendientesIds = DB::table('pagos')
                ->where('cuenta_id', $cuentaId)
                ->whereIn('estado', ['creado', 'pendiente'])
                ->pluck('id')
                ->all();

            if ($pagosPendientesIds !== []) {
                DB::table('pagos')
                    ->whereIn('id', $pagosPendientesIds)
                    ->update(['estado' => 'anulado']);

                DB::table('intentos_pasarela')
                    ->whereIn('pago_id', $pagosPendientesIds)
                    ->whereIn('estado', ['iniciado', 'pendiente'])
                    ->update(['estado' => 'cancelado']);
            }
        }
    }

    public static function formatearNumero(int $pedidoId): string
    {
        return 'PED-'.str_pad((string) $pedidoId, 6, '0', STR_PAD_LEFT);
    }

    public static function aCentimos(string|int|float $monto): int
    {
        return (int) round((float) $monto * 100);
    }

    public static function desdeCentimos(int $centimos): string
    {
        return number_format($centimos / 100, 2, '.', '');
    }

    private function confirmarInterno(object $pedido, Actor $actor): void
    {
        $pedidoId = (int) $pedido->id;
        if ($pedido->modalidad !== ModalidadPedido::Salon->value && ($this->parametros->pedidos()['pago_previo_digital'] ?? false)) {
            $saldo = app()->bound(PagosContrato::class)
                ? (float) app(PagosContrato::class)->saldoExigible((int) $pedido->cuenta_id)
                : 0.0;
            abort_if($saldo > 0.009, 409, 'El pedido exige pago verificado antes de pasar a preparación.');
        }

        $ahoraUtc = CarbonImmutable::now('UTC');
        DB::table('pedidos')->where('id', $pedidoId)->update([
            'estado' => EstadoPedido::Confirmado->value,
            'confirmado_en' => $ahoraUtc,
        ]);

        $detalleIds = DB::table('detalles_pedido')->where('pedido_id', $pedidoId)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $yaTienePrep = $detalleIds !== [] && DB::table('preparaciones')->whereIn('detalle_id', $detalleIds)->exists();
        if (! $yaTienePrep) {
            $this->generarPreparacionesPedido($pedidoId, $detalleIds);
        }

        DB::table('eventos_pedido')->insert([
            'pedido_id' => $pedidoId,
            'usuario_id' => $actor->usuarioId,
            'estado_anterior' => (string) $pedido->estado,
            'estado_nuevo' => EstadoPedido::Confirmado->value,
            'ocurrido_en' => $ahoraUtc,
        ]);

        $this->auditoria->registrar($actor->usuarioId, 'pedido.confirmado', 'pedidos', $pedidoId);
    }

    /**
     * @param  list<array<string, mixed>>  $lineasCotizadas
     * @return list<int>
     */
    private function insertarLineasCotizadas(int $pedidoId, array $lineasCotizadas): array
    {
        $detalleIds = [];
        foreach ($lineasCotizadas as $linea) {
            $opciones = $linea['opciones'] ?? [];
            $detalleId = (int) DB::table('detalles_pedido')->insertGetId([
                'pedido_id' => $pedidoId,
                'variante_id' => (int) $linea['variante_id'],
                'descripcion_snapshot' => (string) $linea['descripcion_snapshot'],
                'cantidad' => (int) $linea['cantidad'],
                'precio_unitario' => (string) $linea['precio_unitario'],
                'descuento_unitario' => (string) $linea['descuento_unitario'],
                'observacion' => $linea['observacion'] ?? null,
            ]);
            foreach ($opciones as $op) {
                DB::table('opciones_detalle_pedido')->insert([
                    'detalle_id' => $detalleId,
                    'opcion_id' => (int) $op['opcion_id'],
                    'cantidad' => (int) $op['cantidad'],
                    'precio_unitario' => (string) $op['precio_unitario'],
                ]);
            }
            $detalleIds[] = $detalleId;
        }

        return $detalleIds;
    }

    /**
     * @param  list<int>  $detalleIds
     */
    private function generarPreparacionesPedido(int $pedidoId, array $detalleIds): int
    {
        if ($detalleIds === []) {
            return 0;
        }

        $estacionRespaldo = (int) (DB::table('estaciones_preparacion')->where('activa', 1)->orderBy('id')->value('id') ?? 0);
        abort_unless($estacionRespaldo > 0, 409, 'No existen estaciones de preparación activas para enrutar la comanda.');

        $detalles = DB::table('detalles_pedido as dp')
            ->join('variantes_producto as v', 'v.id', '=', 'dp.variante_id')
            ->join('productos as p', 'p.id', '=', 'v.producto_id')
            ->where('dp.pedido_id', $pedidoId)
            ->whereIn('dp.id', $detalleIds)
            ->get(['dp.id', 'dp.cantidad', 'p.estacion_id']);

        $creadas = 0;
        foreach ($detalles as $det) {
            $estacionId = $det->estacion_id !== null ? (int) $det->estacion_id : $estacionRespaldo;
            DB::table('preparaciones')->insert([
                'detalle_id' => (int) $det->id,
                'estacion_id' => $estacionId,
                'cantidad' => (int) $det->cantidad,
                'estado' => EstadoPreparacion::Registrada->value,
                'inicio_en' => null,
                'fin_en' => null,
            ]);
            $creadas++;
        }

        return $creadas;
    }

    /**
     * @return array<string, mixed>
     */
    private function construirDetalle(object $pedido): array
    {
        $pid = (int) $pedido->id;
        $detallesRows = DB::table('detalles_pedido')->where('pedido_id', $pid)->orderBy('id')->get();
        $detalleIds = $detallesRows->pluck('id')->all();

        $opcionesPorDetalle = [];
        $preparacionesPorDetalle = [];
        if ($detalleIds !== []) {
            foreach (DB::table('opciones_detalle_pedido as od')
                ->join('opciones_producto as o', 'o.id', '=', 'od.opcion_id')
                ->whereIn('od.detalle_id', $detalleIds)
                ->select(['od.*', 'o.nombre as opcion_nombre'])
                ->get() as $op) {
                $opcionesPorDetalle[(int) $op->detalle_id][] = [
                    'opcion_id' => ApiRespuesta::id((int) $op->opcion_id),
                    'nombre' => (string) $op->opcion_nombre,
                    'cantidad' => (int) $op->cantidad,
                    'precio_unitario' => ApiRespuesta::monto((string) $op->precio_unitario),
                ];
            }

            foreach (DB::table('preparaciones as pr')
                ->join('estaciones_preparacion as ep', 'ep.id', '=', 'pr.estacion_id')
                ->whereIn('pr.detalle_id', $detalleIds)
                ->select(['pr.*', 'ep.nombre as estacion_nombre'])
                ->get() as $pr) {
                $preparacionesPorDetalle[(int) $pr->detalle_id][] = [
                    'id' => ApiRespuesta::id((int) $pr->id),
                    'estacion_id' => ApiRespuesta::id((int) $pr->estacion_id),
                    'estacion_nombre' => (string) $pr->estacion_nombre,
                    'cantidad' => (int) $pr->cantidad,
                    'estado' => (string) $pr->estado,
                    'inicio_en' => ApiRespuesta::fechaIso($pr->inicio_en),
                    'fin_en' => ApiRespuesta::fechaIso($pr->fin_en),
                ];
            }
        }

        $items = [];
        $subtotalCentimos = 0;
        foreach ($detallesRows as $det) {
            $did = (int) $det->id;
            $ops = $opcionesPorDetalle[$did] ?? [];
            $extraCent = 0;
            foreach ($ops as $o) {
                $extraCent += self::aCentimos((string) $o['precio_unitario']) * (int) $o['cantidad'];
            }
            $netoCent = max(0, self::aCentimos((string) $det->precio_unitario) - self::aCentimos((string) $det->descuento_unitario)) + $extraCent;
            $lineaCent = $netoCent * (int) $det->cantidad;
            $subtotalCentimos += $lineaCent;

            $items[] = [
                'id' => ApiRespuesta::id($did),
                'variante_id' => ApiRespuesta::id((int) $det->variante_id),
                'descripcion_snapshot' => (string) $det->descripcion_snapshot,
                'cantidad' => (int) $det->cantidad,
                'precio_unitario' => ApiRespuesta::monto((string) $det->precio_unitario),
                'descuento_unitario' => ApiRespuesta::monto((string) $det->descuento_unitario),
                'subtotal' => self::desdeCentimos($lineaCent),
                'observacion' => $det->observacion,
                'opciones' => $ops,
                'preparaciones' => $preparacionesPorDetalle[$did] ?? [],
            ];
        }

        $despacho = DB::table('despachos')->where('pedido_id', $pid)->first();
        $envioCentimos = $despacho !== null ? self::aCentimos((string) $despacho->tarifa_aplicada) : 0;
        $totalesCuenta = app()->bound(PagosContrato::class)
            ? app(PagosContrato::class)->totalesCuenta((int) $pedido->cuenta_id)
            : null;

        return [
            'id' => ApiRespuesta::id($pid),
            'codigo' => self::formatearNumero($pid),
            'cuenta_id' => ApiRespuesta::id((int) $pedido->cuenta_id),
            'cliente_id' => ApiRespuesta::id($pedido->cliente_id !== null ? (int) $pedido->cliente_id : null),
            'canal' => (string) $pedido->canal,
            'modalidad' => (string) $pedido->modalidad,
            'estado' => (string) $pedido->estado,
            'subtotal' => self::desdeCentimos($subtotalCentimos),
            'delivery_fee' => self::desdeCentimos($envioCentimos),
            'total' => self::desdeCentimos($subtotalCentimos + $envioCentimos),
            'saldo_exigible' => $totalesCuenta['saldo_exigible'] ?? self::desdeCentimos($subtotalCentimos + $envioCentimos),
            'moneda' => 'PEN',
            'creado_en' => ApiRespuesta::fechaIso((string) $pedido->creado_en),
            'confirmado_en' => ApiRespuesta::fechaIso($pedido->confirmado_en),
            'items' => $items,
            'despacho' => $despacho !== null ? [
                'id' => ApiRespuesta::id((int) $despacho->id),
                'estado' => (string) $despacho->estado,
                'direccion_snapshot' => (string) $despacho->direccion_snapshot,
                'tarifa_aplicada' => ApiRespuesta::monto((string) $despacho->tarifa_aplicada),
                'salida_en' => ApiRespuesta::fechaIso($despacho->salida_en),
                'entregado_en' => ApiRespuesta::fechaIso($despacho->entregado_en),
            ] : null,
        ];
    }

    private function canalComercialDe(string $canal): string
    {
        return match ($canal) {
            Canal::Qr->value, Canal::Mozo->value, Canal::Presencial->value, 'salon', 'presencial' => CanalComercial::Presencial->value,
            Canal::App->value => CanalComercial::App->value,
            Canal::Whatsapp->value => CanalComercial::Whatsapp->value,
            default => CanalComercial::Web->value,
        };
    }

    public function asegurarPreparacionesPedido(int $pedidoId): int
    {
        $detalleIds = DB::table('detalles_pedido')
            ->where('pedido_id', $pedidoId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($detalleIds === [] || DB::table('preparaciones')->whereIn('detalle_id', $detalleIds)->exists()) {
            return 0;
        }

        return $this->generarPreparacionesPedido($pedidoId, $detalleIds);
    }

    private static function mapearEstadoEntrada(string $entrada): EstadoPedido
    {
        return match (trim($entrada)) {
            'Pendiente', 'pendiente', 'pendiente_confirmacion' => EstadoPedido::PendienteConfirmacion,
            'Confirmado', 'confirmado' => EstadoPedido::Confirmado,
            'Preparando', 'En preparación', 'en_preparacion' => EstadoPedido::EnPreparacion,
            'Listo', 'listo', 'En reparto', 'en_reparto' => EstadoPedido::Listo,
            'Entregado', 'Completado', 'entregado' => EstadoPedido::Entregado,
            'Cancelado', 'cancelado' => EstadoPedido::Cancelado,
            'Rechazado', 'rechazado' => EstadoPedido::Rechazado,
            default => EstadoPedido::tryFrom(trim($entrada)) ?? abort(422, "Estado de pedido no reconocido: {$entrada}."),
        };
    }

    private static function etiquetaMedioPagoUi(string $medio): string
    {
        return match (strtolower(trim($medio))) {
            'efectivo' => 'Efectivo',
            'yape' => 'Yape',
            'plin' => 'Plin',
            'pos' => 'Tarjeta',
            'transferencia' => 'Transferencia',
            'tarjeta_niubiz' => 'Niubiz',
            default => $medio,
        };
    }

    private static function etiquetaEstadoUi(string $estado): string
    {
        return match ($estado) {
            EstadoPedido::Borrador->value, EstadoPedido::PendienteConfirmacion->value => 'Pendiente',
            EstadoPedido::Confirmado->value, EstadoPedido::EnPreparacion->value => 'Preparando',
            EstadoPedido::Listo->value => 'Listo',
            EstadoPedido::Entregado->value => 'Entregado',
            EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value => 'Cancelado',
            default => $estado,
        };
    }

    private static function etiquetaModalidad(string $modalidad): string
    {
        return match ($modalidad) {
            ModalidadPedido::Delivery->value => 'Delivery',
            ModalidadPedido::Recojo->value => 'Para llevar',
            ModalidadPedido::Salon->value => 'Mesa',
            default => $modalidad,
        };
    }
}
