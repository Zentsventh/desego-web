<?php

namespace App\Services\Pagos;

use App\Contracts\Desego\PagosContrato;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\Idempotencia;
use App\Services\Compartido\ParametrosNegocio;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoBloqueoMesa;
use App\Support\Desego\Domain\EstadoConciliacion;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoDespacho;
use App\Support\Desego\Domain\EstadoIntegracion;
use App\Support\Desego\Domain\EstadoIntentoPasarela;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\EstadoReembolso;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\EstadoSesionConsumo;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\ResultadoConciliacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Caso de uso central de Caja, Pagos Electrónicos Niubiz, Anticipos y Reembolsos (M09 + webhooks M14).
 */
class PagoService implements PagosContrato
{
    public function __construct(
        private NiubizGateway $pasarela,
        private Idempotencia $idempotencia,
        private Auditoria $auditoria,
        private ParametrosNegocio $parametros,
    ) {}

    public function disponiblePasarela(): bool
    {
        return $this->pasarela->disponible();
    }

    /**
     * @return array{subtotal: string, descuento: string, despacho: string, total: string, pagado: string, anticipo_aplicado: string, reembolsado: string, saldo_exigible: string}
     */
    public function totalesCuenta(int $cuentaId): array
    {
        $existeCuenta = DB::table('cuentas')->where('id', $cuentaId)->exists();
        abort_unless($existeCuenta, 404, 'La cuenta solicitada no existe.');

        $estadosExcluidos = [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value];

        $lineas = DB::table('detalles_pedido')
            ->join('pedidos', 'pedidos.id', '=', 'detalles_pedido.pedido_id')
            ->where('pedidos.cuenta_id', $cuentaId)
            ->whereNotIn('pedidos.estado', $estadosExcluidos)
            ->select(['detalles_pedido.id', 'detalles_pedido.precio_unitario', 'detalles_pedido.descuento_unitario', 'detalles_pedido.cantidad'])
            ->get();

        $brutoDetallesCents = 0;
        $descuentoDetallesCents = 0;
        $detalleIds = [];
        $cantidadPorDetalle = [];
        foreach ($lineas as $linea) {
            $detalleId = (int) $linea->id;
            $detalleIds[] = $detalleId;
            $cantidad = (int) $linea->cantidad;
            $cantidadPorDetalle[$detalleId] = $cantidad;
            $brutoDetallesCents += (int) round((float) $linea->precio_unitario * 100) * $cantidad;
            $descuentoDetallesCents += (int) round((float) $linea->descuento_unitario * 100) * $cantidad;
        }

        $opcionesCents = 0;
        if ($detalleIds !== []) {
            $opciones = DB::table('opciones_detalle_pedido')
                ->whereIn('detalle_id', $detalleIds)
                ->get(['detalle_id', 'precio_unitario', 'cantidad']);
            foreach ($opciones as $opcion) {
                $cantidadLinea = $cantidadPorDetalle[(int) $opcion->detalle_id] ?? 1;
                $opcionesCents += (int) round((float) $opcion->precio_unitario * 100) * (int) $opcion->cantidad * $cantidadLinea;
            }
        }

        $despachos = DB::table('despachos')
            ->join('pedidos', 'pedidos.id', '=', 'despachos.pedido_id')
            ->where('pedidos.cuenta_id', $cuentaId)
            ->whereNotIn('pedidos.estado', $estadosExcluidos)
            ->where('despachos.estado', '!=', EstadoDespacho::Cancelado->value)
            ->pluck('despachos.tarifa_aplicada');

        $despachoCents = 0;
        foreach ($despachos as $tarifa) {
            $despachoCents += (int) round((float) $tarifa * 100);
        }

        $subtotalCents = $brutoDetallesCents + $opcionesCents;
        $totalCents = max(0, $subtotalCents - $descuentoDetallesCents + $despachoCents);

        $pagosAprobados = DB::table('pagos')
            ->where('cuenta_id', $cuentaId)
            ->where('estado', EstadoPago::Aprobado->value)
            ->pluck('monto');

        $pagadoCents = 0;
        foreach ($pagosAprobados as $montoPago) {
            $pagadoCents += (int) round((float) $montoPago * 100);
        }

        $anticiposVigentes = DB::table('aplicaciones_anticipo')
            ->where('cuenta_id', $cuentaId)
            ->whereNull('revertido_en')
            ->pluck('monto');

        $anticipoCents = 0;
        foreach ($anticiposVigentes as $montoAnticipo) {
            $anticipoCents += (int) round((float) $montoAnticipo * 100);
        }

        $reembolsosConfirmados = DB::table('reembolsos')
            ->join('pagos', 'pagos.id', '=', 'reembolsos.pago_id')
            ->where('pagos.cuenta_id', $cuentaId)
            ->where('reembolsos.estado', EstadoReembolso::Confirmado->value)
            ->get(['reembolsos.monto', 'pagos.estado as pago_estado']);

        $reembolsadoTotalCents = 0;
        $reembolsadoSobreAprobadosCents = 0;
        foreach ($reembolsosConfirmados as $reembolso) {
            $cents = (int) round((float) $reembolso->monto * 100);
            $reembolsadoTotalCents += $cents;
            if ((string) $reembolso->pago_estado === EstadoPago::Aprobado->value) {
                $reembolsadoSobreAprobadosCents += $cents;
            }
        }

        $saldoExigibleCents = max(0, $totalCents - $pagadoCents - $anticipoCents + $reembolsadoSobreAprobadosCents);

        return [
            'subtotal' => $this->formatearCents($subtotalCents),
            'descuento' => $this->formatearCents($descuentoDetallesCents),
            'despacho' => $this->formatearCents($despachoCents),
            'total' => $this->formatearCents($totalCents),
            'pagado' => $this->formatearCents($pagadoCents),
            'anticipo_aplicado' => $this->formatearCents($anticipoCents),
            'reembolsado' => $this->formatearCents($reembolsadoTotalCents),
            'saldo_exigible' => $this->formatearCents($saldoExigibleCents),
        ];
    }

    public function saldoExigible(int $cuentaId): string
    {
        return $this->totalesCuenta($cuentaId)['saldo_exigible'];
    }

    private function montoNiubizPendienteCuenta(int $cuentaId): int
    {
        $montos = DB::table('pagos')
            ->where('cuenta_id', $cuentaId)
            ->where('medio', MedioPago::TarjetaNiubiz->value)
            ->where('estado', EstadoPago::Pendiente->value)
            ->pluck('monto');

        return $montos->sum(static fn ($monto): int => (int) round((float) $monto * 100));
    }

    /**
     * @return array{pago_id: int, intento_id: ?int, referencia: ?string, checkout_url: ?string, monto: string, estado: string}
     */
    public function iniciarPagoCuenta(
        int $cuentaId,
        MedioPago $medio,
        string $claveIdempotencia,
        ?int $pedidoId = null,
        ?Actor $actor = null,
        ?string $montoSolicitado = null,
    ): array {
        $clave = $this->validarClaveIdempotencia($claveIdempotencia);
        $montoNormalizado = ($montoSolicitado !== null && trim($montoSolicitado) !== '')
            ? $this->validarImportePositivo($montoSolicitado)
            : null;

        $huella = [
            'cuenta_id' => $cuentaId,
            'medio' => $medio->value,
            'pedido_id' => $pedidoId,
            'monto_solicitado' => $montoNormalizado,
        ];

        /** @var array{pago_id: int, intento_id: ?int, referencia: ?string, checkout_url: ?string, monto: string, estado: string} */
        return $this->idempotencia->ejecutar('pago.cuenta', $clave, $huella, function () use (
            $cuentaId,
            $medio,
            $clave,
            $pedidoId,
            $actor,
            $montoNormalizado,
        ): array {
            return DB::transaction(function () use ($cuentaId, $medio, $clave, $pedidoId, $actor, $montoNormalizado): array {
                $cuenta = DB::table('cuentas')->where('id', $cuentaId)->lockForUpdate()->first();
                abort_if($cuenta === null, 404, 'La cuenta solicitada no existe.');
                abort_unless(
                    in_array((string) $cuenta->estado, [EstadoCuenta::Abierta->value, EstadoCuenta::CuentaSolicitada->value], true),
                    409,
                    'La cuenta no admite nuevos cobros en su estado actual.',
                );

                if ($pedidoId !== null) {
                    $pedido = DB::table('pedidos')->where('id', $pedidoId)->lockForUpdate()->first();
                    abort_if($pedido === null, 404, 'El pedido asociado al pago no existe.');
                    abort_unless((int) $pedido->cuenta_id === $cuentaId, 422, 'El pedido no pertenece a la cuenta indicada.');
                    abort_if(
                        in_array((string) $pedido->estado, [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value], true),
                        409,
                        'No se puede iniciar un pago para un pedido cancelado o rechazado.',
                    );
                }

                $saldo = $this->saldoExigible($cuentaId);
                $saldoCents = (int) round((float) $saldo * 100);
                $pendienteCents = $this->montoNiubizPendienteCuenta($cuentaId);
                abort_if($saldoCents <= 0, 409, 'La cuenta no tiene saldo exigible pendiente.');

                if ($montoNormalizado !== null) {
                    $solicitadoCents = (int) round((float) $montoNormalizado * 100);
                    abort_if($solicitadoCents <= 0, 422, 'El monto solicitado debe ser mayor que cero.');
                    abort_if($solicitadoCents > $saldoCents, 422, 'El monto solicitado supera el saldo exigible de la cuenta.');
                    $montoFinal = $montoNormalizado;
                } else {
                    $montoFinal = $saldo;
                }

                abort_if(
                    (int) round((float) $montoFinal * 100) + $pendienteCents > $saldoCents,
                    409,
                    'Existe un pago en línea pendiente; verifica su estado antes de iniciar otro cobro.',
                );

                $ahora = $this->ahoraUtcString();
                $pagoId = (int) DB::table('pagos')->insertGetId([
                    'cuenta_id' => $cuentaId,
                    'reserva_id' => null,
                    'pedido_id' => $pedidoId,
                    'medio' => $medio->value,
                    'monto' => $montoFinal,
                    'moneda' => 'PEN',
                    'estado' => EstadoPago::Pendiente->value,
                    'clave_idempotencia' => $clave,
                    'verificado_en' => null,
                    'registrado_por' => $actor?->usuarioId,
                    'despacho_id' => null,
                    'recaudado_por' => null,
                    'creado_en' => $ahora,
                ]);

                $intentoId = null;
                $referencia = null;
                $checkoutUrl = null;

                if ($medio === MedioPago::TarjetaNiubiz) {
                    $referencia = $this->generarReferenciaUnica();
                    $intentoId = (int) DB::table('intentos_pasarela')->insertGetId([
                        'pago_id' => $pagoId,
                        'proveedor' => 'niubiz',
                        'referencia' => $referencia,
                        'estado' => EstadoIntentoPasarela::Pendiente->value,
                        'respuesta_hash' => null,
                        'confirmado_en' => null,
                        'monto_solicitado' => $montoFinal,
                        'medio' => MedioPago::TarjetaNiubiz->value,
                        'creado_en' => $ahora,
                    ]);

                    $esMesa = $cuenta->sesion_id !== null && $pedidoId === null;
                    $checkoutUrl = $this->firmarUrlCheckoutCuenta($intentoId, $esMesa);
                }

                $this->auditoria->registrar($actor?->usuarioId, 'pago.cuenta_iniciado', 'pagos', $pagoId, [
                    'cuenta_id' => $cuentaId,
                    'pedido_id' => $pedidoId,
                    'intento_id' => $intentoId,
                    'medio' => $medio->value,
                    'monto' => $montoFinal,
                ]);

                return [
                    'pago_id' => $pagoId,
                    'intento_id' => $intentoId,
                    'referencia' => $referencia,
                    'checkout_url' => $checkoutUrl,
                    'monto' => $montoFinal,
                    'estado' => EstadoPago::Pendiente->value,
                ];
            });
        });
    }

    /**
     * @return array{pago_id: int, intento_id: int, referencia: string, checkout_url: string, monto: string, estado: string}
     */
    public function iniciarPagoReserva(int $reservaId, string $claveIdempotencia): array
    {
        $clave = $this->validarClaveIdempotencia($claveIdempotencia);

        /** @var array{pago_id: int, intento_id: int, referencia: string, checkout_url: string, monto: string, estado: string} */
        return $this->idempotencia->ejecutar('pago.reserva', $clave, ['reserva_id' => $reservaId], function () use ($reservaId, $clave): array {
            return DB::transaction(function () use ($reservaId, $clave): array {
                $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
                abort_if($reserva === null, 404, 'La reserva solicitada no existe.');
                abort_unless(
                    (string) $reserva->estado === EstadoReserva::Retenida->value,
                    409,
                    'Solo se puede iniciar el pago de una reserva en estado retenida.',
                );

                if ($reserva->retencion_expira_en !== null) {
                    $expira = CarbonImmutable::parse((string) $reserva->retencion_expira_en, 'UTC');
                    abort_if($expira->lessThanOrEqualTo(CarbonImmutable::now('UTC')), 409, 'La retención de la reserva ha expirado.');
                }

                abort_if(DB::table('pagos')->where('reserva_id', $reservaId)->where('medio', MedioPago::TarjetaNiubiz->value)->where('estado', EstadoPago::Pendiente->value)->exists(), 409, 'Existe un pago de anticipo pendiente; verifica su estado antes de iniciar otro.');
                $cantidadMesas = DB::table('bloqueos_mesa')->where('reserva_id', $reservaId)->where('estado', EstadoBloqueoMesa::Retenido->value)->count();
                $anticipoConfig = (float) ($this->parametros->reservas()['anticipo_monto'] ?? 0);
                abort_if($cantidadMesas < 1 || (int) round($anticipoConfig * 100) <= 0, 422, 'La reserva no tiene mesas retenidas o el anticipo configurado no es válido.');
                $monto = ApiRespuesta::monto($anticipoConfig * $cantidadMesas);

                $ahora = $this->ahoraUtcString();
                $pagoId = (int) DB::table('pagos')->insertGetId([
                    'cuenta_id' => null,
                    'reserva_id' => $reservaId,
                    'pedido_id' => null,
                    'medio' => MedioPago::TarjetaNiubiz->value,
                    'monto' => $monto,
                    'moneda' => 'PEN',
                    'estado' => EstadoPago::Pendiente->value,
                    'clave_idempotencia' => $clave,
                    'verificado_en' => null,
                    'registrado_por' => null,
                    'despacho_id' => null,
                    'recaudado_por' => null,
                    'creado_en' => $ahora,
                ]);

                $referencia = $this->generarReferenciaUnica();
                $intentoId = (int) DB::table('intentos_pasarela')->insertGetId([
                    'pago_id' => $pagoId,
                    'proveedor' => 'niubiz',
                    'referencia' => $referencia,
                    'estado' => EstadoIntentoPasarela::Pendiente->value,
                    'respuesta_hash' => null,
                    'confirmado_en' => null,
                    'monto_solicitado' => $monto,
                    'medio' => MedioPago::TarjetaNiubiz->value,
                    'creado_en' => $ahora,
                ]);

                $checkoutUrl = Route::has('reservation.payment.checkout')
                    ? URL::temporarySignedRoute('reservation.payment.checkout', now()->addMinutes(15), ['attempt' => $intentoId], false)
                    : '/reservas/pagos/niubiz/'.$intentoId;

                $this->auditoria->registrar(null, 'pago.reserva_iniciado', 'pagos', $pagoId, [
                    'reserva_id' => $reservaId,
                    'intento_id' => $intentoId,
                    'referencia' => $referencia,
                    'monto' => $monto,
                ]);

                return [
                    'pago_id' => $pagoId,
                    'intento_id' => $intentoId,
                    'referencia' => $referencia,
                    'checkout_url' => $checkoutUrl,
                    'monto' => $monto,
                    'estado' => EstadoPago::Pendiente->value,
                ];
            });
        });
    }

    /**
     * Obtiene los parámetros necesarios para renderizar el formulario oficial de checkout de Niubiz.
     *
     * @param  array<string, scalar>  $antifraude
     * @param  array<string, scalar>  $datosMapa
     * @param  array<string, mixed>  $datosFacturacion
     * @return array{attempt: object, sessionKey: string, merchant: string, sandbox: bool, script: string, callback: string}
     */
    public function datosCheckout(
        int $intentoId,
        string $nombreRutaRetorno,
        string $ipCliente = '127.0.0.1',
        bool $firmaRelativa = false,
        array $datosFacturacion = [],
    ): array {
        abort_unless($this->pasarela->disponible(), 503, 'La pasarela Niubiz no está disponible.');

        $intento = DB::table('intentos_pasarela')
            ->join('pagos', 'pagos.id', '=', 'intentos_pasarela.pago_id')
            ->where('intentos_pasarela.id', $intentoId)
            ->select([
                'intentos_pasarela.*',
                'pagos.cuenta_id',
                'pagos.reserva_id',
                'pagos.pedido_id',
                'pagos.moneda',
                'pagos.estado as pago_estado',
            ])
            ->first();

        abort_if($intento === null, 404, 'Intento de pago no encontrado.');
        abort_unless(
            (string) $intento->estado === EstadoIntentoPasarela::Pendiente->value
                && (string) $intento->pago_estado === EstadoPago::Pendiente->value,
            409,
            'Este intento de pago ya fue procesado o no está disponible.',
        );

        $validacion = Validator::make($datosFacturacion, NiubizBillingData::validationRules());
        $facturacion = NiubizBillingData::normalize($validacion->validate());
        $cliente = $this->clienteParaIntento($intento);
        $antiguedadDias = $cliente !== null
            ? max(0, (int) CarbonImmutable::parse((string) $cliente->creado_en, 'UTC')->diffInDays(CarbonImmutable::now('UTC')))
            : 0;
        $antifraude = [
            'MDD4' => $facturacion['email'],
            'MDD32' => (string) ($cliente->id ?? hash('sha256', $facturacion['email'])),
            'MDD75' => $cliente?->usuario_id !== null ? 'Registrado' : 'Invitado',
            'MDD77' => (string) $antiguedadDias,
        ];

        try {
            $sesion = $this->pasarela->crearSesionCheckout(
                (string) $intento->monto_solicitado,
                $ipCliente,
                $antifraude,
                NiubizBillingData::dataMap($facturacion),
            );
        } catch (\Throwable $excepcion) {
            Log::warning('No se pudo iniciar el checkout de Niubiz.', [
                'intento_id' => $intentoId,
                'excepcion' => $excepcion::class,
            ]);
            abort(503, 'No se pudo establecer sesión con Niubiz. No se realizó ningún cobro.');
        }

        $callback = Route::has($nombreRutaRetorno)
            ? URL::temporarySignedRoute($nombreRutaRetorno, now()->addMinutes(20), ['attempt' => $intentoId], ! $firmaRelativa)
            : '/pagos/niubiz/'.$intentoId.'/retorno';

        return [
            'attempt' => $intento,
            'sessionKey' => $sesion['session_key'],
            'merchant' => $sesion['merchant_id'],
            'sandbox' => $sesion['sandbox'],
            'script' => $sesion['script_url'],
            'callback' => $callback,
        ];
    }

    /**
     * @return array{email: string, phone: string, address: string, city: string, state: string}
     */
    public function datosFacturacionPredeterminados(int $intentoId): array
    {
        $intento = DB::table('intentos_pasarela')
            ->join('pagos', 'pagos.id', '=', 'intentos_pasarela.pago_id')
            ->where('intentos_pasarela.id', $intentoId)
            ->first([
                'pagos.cuenta_id',
                'pagos.reserva_id',
            ]);

        abort_if($intento === null, 404, 'Intento de pago no encontrado.');

        $cliente = $this->clienteParaIntento($intento);
        $valores = [
            'email' => trim((string) ($cliente->correo ?? '')),
            'phone' => trim((string) ($cliente->telefono ?? '')),
            'address' => '',
            'city' => '',
            'state' => '',
        ];

        if ($cliente === null) {
            return $valores;
        }

        $preferencias = json_decode((string) ($cliente->preferencias_declaradas ?? ''), true);
        $direccionPredeterminada = is_array($preferencias) && is_numeric($preferencias['direccion_predeterminada'] ?? null)
            ? (int) $preferencias['direccion_predeterminada']
            : null;
        $direcciones = DB::table('direcciones_cliente')
            ->where('cliente_id', (int) $cliente->id)
            ->where('activa', 1)
            ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$direccionPredeterminada ?? 0])
            ->orderByDesc('id')
            ->first(['direccion', 'distrito']);

        if ($direcciones !== null) {
            $valores['address'] = trim((string) $direcciones->direccion);
            $valores['city'] = trim((string) $direcciones->distrito);
            $valores['state'] = 'Lima';
        }

        return $valores;
    }

    private function clienteParaIntento(object $intento): ?object
    {
        $clienteId = $intento->cuenta_id !== null
            ? DB::table('cuentas')->where('id', (int) $intento->cuenta_id)->value('cliente_id')
            : null;

        if ($clienteId === null && $intento->reserva_id !== null) {
            $clienteId = DB::table('reservas')->where('id', (int) $intento->reserva_id)->value('cliente_id');
        }

        return $clienteId !== null
            ? DB::table('clientes')
                ->where('id', (int) $clienteId)
                ->first(['id', 'usuario_id', 'creado_en', 'correo', 'telefono', 'preferencias_declaradas'])
            : null;
    }

    /**
     * Completa y autoriza servidor-a-servidor un intento de pasarela tras recibir el token del checkout.
     *
     * @return array{paid: bool, tardio: bool, estado: string, pago_id: int, intento_id: int, message: string, reserva_id?: ?int, cuenta_id?: ?int, saldo_restante?: string}
     */
    public function completarIntentoPasarela(int $intentoId, string $transactionToken): array
    {
        $token = trim($transactionToken);
        abort_unless(preg_match('/^[A-Za-z0-9._-]{8,200}$/', $token) === 1, 422, 'El token de transacción de Niubiz no es válido.');

        $intento = DB::table('intentos_pasarela')->where('id', $intentoId)->first();
        abort_if($intento === null, 404, 'Intento de pasarela no encontrado.');

        $pago = DB::table('pagos')->where('id', $intento->pago_id)->first();
        abort_if($pago === null, 404, 'Pago asociado no encontrado.');

        if ((string) $pago->estado === EstadoPago::Aprobado->value) {
            $esTardio = DB::table('conciliacion_detalles')
                ->where('pago_id', $pago->id)
                ->where('resultado', ResultadoConciliacion::Tardio->value)
                ->exists();

            return [
                'paid' => ! $esTardio,
                'tardio' => $esTardio,
                'estado' => EstadoPago::Aprobado->value,
                'pago_id' => (int) $pago->id,
                'intento_id' => $intentoId,
                'reserva_id' => $pago->reserva_id !== null ? (int) $pago->reserva_id : null,
                'cuenta_id' => $pago->cuenta_id !== null ? (int) $pago->cuenta_id : null,
                'message' => $esTardio
                    ? 'El pago ingresó fuera de plazo y permanece en conciliación.'
                    : 'Tu pago ya fue confirmado por Niubiz.',
            ];
        }

        if ((string) $pago->estado === EstadoPago::Rechazado->value) {
            return [
                'paid' => false,
                'tardio' => false,
                'estado' => EstadoPago::Rechazado->value,
                'pago_id' => (int) $pago->id,
                'intento_id' => $intentoId,
                'message' => 'El pago fue rechazado previamente por Niubiz.',
            ];
        }

        $verificacion = $this->pasarela->autorizarTransaccion(
            (string) $intento->referencia,
            (string) $intento->monto_solicitado,
            $token,
            (string) $pago->moneda,
        );

        return $this->aplicarResultadoPasarela($intentoId, $verificacion);
    }

    /**
     * Reconsulta servidor-a-servidor el estado de un intento pendiente en Niubiz.
     *
     * @return array{paid: bool, tardio: bool, estado: string, pago_id: int, intento_id: int, message: string, reserva_id?: ?int, cuenta_id?: ?int, saldo_restante?: string}
     */
    public function consultarEstadoIntento(int $intentoId): array
    {
        $intento = DB::table('intentos_pasarela')->where('id', $intentoId)->first();
        abort_if($intento === null, 404, 'Intento de pasarela no encontrado.');

        $pago = DB::table('pagos')->where('id', $intento->pago_id)->first();
        abort_if($pago === null, 404, 'Pago asociado no encontrado.');

        if ((string) $pago->estado === EstadoPago::Aprobado->value) {
            $esTardio = DB::table('conciliacion_detalles')
                ->where('pago_id', $pago->id)
                ->where('resultado', ResultadoConciliacion::Tardio->value)
                ->exists();

            return [
                'paid' => ! $esTardio,
                'tardio' => $esTardio,
                'estado' => EstadoPago::Aprobado->value,
                'pago_id' => (int) $pago->id,
                'intento_id' => $intentoId,
                'message' => 'Pago confirmado por Niubiz.',
            ];
        }

        if ((string) $pago->estado === EstadoPago::Rechazado->value) {
            return [
                'paid' => false,
                'tardio' => false,
                'estado' => EstadoPago::Rechazado->value,
                'pago_id' => (int) $pago->id,
                'intento_id' => $intentoId,
                'message' => 'Niubiz no autorizó la operación.',
            ];
        }

        $verificacion = $this->pasarela->consultarTransaccion(
            (string) $intento->referencia,
            (string) $intento->monto_solicitado,
            (string) $pago->moneda,
        );

        return $this->aplicarResultadoPasarela($intentoId, $verificacion);
    }

    /**
     * Procesa un webhook entrante de Niubiz autenticado con HMAC y deduplicado en eventos_integracion.
     *
     * @param  array<string, mixed>  $payload
     * @return array{duplicado: bool, procesado: bool, evento_id: int, estado: string, pago_id?: int, pago_estado?: string, tardio?: bool, mensaje: string}
     */
    public function procesarWebhookNiubiz(array $payload, ?string $firmaCabecera, ?string $cuerpoCrudo = null): array
    {
        $this->verificarFirmaWebhook($payload, $firmaCabecera, $cuerpoCrudo);

        $eventoExterno = trim((string) (
            $payload['evento_id']
            ?? $payload['event_id']
            ?? $payload['id']
            ?? ($payload['header']['ecoreTransactionUUID'] ?? null)
            ?? ($payload['order']['transactionId'] ?? '')
        ));
        abort_if($eventoExterno === '' || strlen($eventoExterno) > 170, 422, 'El webhook no contiene un identificador externo válido.');

        $referencia = trim((string) (
            $payload['referencia']
            ?? $payload['purchase_number']
            ?? $payload['purchaseNumber']
            ?? ($payload['order']['purchaseNumber'] ?? '')
        ));
        abort_if($referencia === '', 422, 'El webhook no contiene la referencia del intento de pasarela.');

        $resumenHash = hash('sha256', json_encode($this->pasarela->sanitizarDatos($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
        $ahora = $this->ahoraUtcString();

        try {
            $eventoId = (int) DB::table('eventos_integracion')->insertGetId([
                'servicio' => 'niubiz',
                'evento_externo' => $eventoExterno,
                'resumen_hash' => $resumenHash,
                'estado' => EstadoIntegracion::Recibido->value,
                'intentos' => 1,
                'siguiente_intento_en' => null,
                'recibido_en' => $ahora,
            ]);
        } catch (QueryException $excepcion) {
            if ((int) ($excepcion->errorInfo[1] ?? 0) !== 1062) {
                throw $excepcion;
            }

            $existente = DB::table('eventos_integracion')
                ->where('servicio', 'niubiz')
                ->where('evento_externo', $eventoExterno)
                ->first();

            if ($existente !== null && (string) $existente->estado === EstadoIntegracion::Procesado->value) {
                DB::table('eventos_integracion')->where('id', $existente->id)->increment('intentos');

                return [
                    'duplicado' => true,
                    'procesado' => false,
                    'evento_id' => (int) $existente->id,
                    'estado' => EstadoIntegracion::Duplicado->value,
                    'mensaje' => 'Evento externo ya procesado previamente; no se vuelve a acreditar el pago.',
                ];
            }

            abort_if($existente === null, 409, 'Conflicto al registrar el evento de integración.');
            DB::table('eventos_integracion')->where('id', $existente->id)->update([
                'estado' => EstadoIntegracion::Recibido->value,
                'intentos' => ((int) $existente->intentos) + 1,
                'siguiente_intento_en' => null,
            ]);
            $eventoId = (int) $existente->id;
        }

        $intento = DB::table('intentos_pasarela')
            ->where('proveedor', 'niubiz')
            ->where('referencia', $referencia)
            ->first();

        if ($intento === null) {
            DB::table('eventos_integracion')->where('id', $eventoId)->update([
                'estado' => EstadoIntegracion::Fallido->value,
            ]);
            abort(404, 'No existe un intento de pasarela para la referencia indicada.');
        }

        $pago = DB::table('pagos')->where('id', $intento->pago_id)->first();
        abort_if($pago === null, 404, 'El pago vinculado al intento no existe.');

        $verificacion = $this->pasarela->consultarTransaccion(
            (string) $intento->referencia,
            (string) $intento->monto_solicitado,
            (string) $pago->moneda,
        );

        $resultado = $this->aplicarResultadoPasarela((int) $intento->id, $verificacion);

        if ($verificacion['resultado'] === 'pendiente') {
            DB::table('eventos_integracion')->where('id', $eventoId)->update([
                'estado' => EstadoIntegracion::Fallido->value,
                'siguiente_intento_en' => CarbonImmutable::now('UTC')->addMinutes(5)->format('Y-m-d H:i:s.u'),
            ]);
        } else {
            DB::table('eventos_integracion')->where('id', $eventoId)->update([
                'estado' => EstadoIntegracion::Procesado->value,
                'siguiente_intento_en' => null,
            ]);
        }

        return [
            'duplicado' => false,
            'procesado' => $verificacion['resultado'] !== 'pendiente',
            'evento_id' => $eventoId,
            'estado' => $verificacion['resultado'] === 'pendiente'
                ? EstadoIntegracion::Fallido->value
                : EstadoIntegracion::Procesado->value,
            'pago_id' => $resultado['pago_id'],
            'pago_estado' => $resultado['estado'],
            'tardio' => $resultado['tardio'],
            'mensaje' => $resultado['message'],
        ];
    }

    /**
     * @return array{pago_id: int, monto: string, saldo_restante: string, cuenta_estado: string}
     */
    public function registrarCobroPresencial(
        int $cuentaId,
        MedioPago $medio,
        string $monto,
        string $claveIdempotencia,
        Actor $actor,
        ?int $despachoId = null,
        ?int $recaudadoPorEmpleadoId = null,
    ): array {
        abort_unless($actor->puede(Permiso::CajaCobrar), 403, 'No tienes permiso para registrar cobros en caja.');
        abort_unless(
            in_array($medio, [MedioPago::Efectivo, MedioPago::Yape, MedioPago::Plin, MedioPago::Pos, MedioPago::Transferencia], true),
            422,
            'El medio de pago presencial debe ser efectivo, Yape, Plin, POS o transferencia.',
        );

        $clave = $this->validarClaveIdempotencia($claveIdempotencia);
        $montoNormalizado = $this->validarImportePositivo($monto);

        $huella = [
            'cuenta_id' => $cuentaId,
            'medio' => $medio->value,
            'monto' => $montoNormalizado,
            'despacho_id' => $despachoId,
            'recaudado_por' => $recaudadoPorEmpleadoId,
        ];

        /** @var array{pago_id: int, monto: string, saldo_restante: string, cuenta_estado: string} */
        return $this->idempotencia->ejecutar('pago.presencial', $clave, $huella, function () use (
            $cuentaId,
            $medio,
            $montoNormalizado,
            $clave,
            $actor,
            $despachoId,
            $recaudadoPorEmpleadoId,
        ): array {
            return DB::transaction(function () use (
                $cuentaId,
                $medio,
                $montoNormalizado,
                $clave,
                $actor,
                $despachoId,
                $recaudadoPorEmpleadoId,
            ): array {
                $cuenta = DB::table('cuentas')->where('id', $cuentaId)->lockForUpdate()->first();
                abort_if($cuenta === null, 404, 'La cuenta solicitada no existe.');
                abort_unless(
                    in_array((string) $cuenta->estado, [EstadoCuenta::Abierta->value, EstadoCuenta::CuentaSolicitada->value], true),
                    409,
                    'La cuenta ya está pagada, cerrada o anulada.',
                );

                $pedidoIdAsociado = null;
                if ($despachoId !== null) {
                    $despacho = DB::table('despachos')
                        ->join('pedidos', 'pedidos.id', '=', 'despachos.pedido_id')
                        ->where('despachos.id', $despachoId)
                        ->select(['despachos.id', 'despachos.pedido_id', 'pedidos.cuenta_id'])
                        ->first();
                    abort_if($despacho === null, 404, 'El despacho indicado no existe.');
                    abort_unless((int) $despacho->cuenta_id === $cuentaId, 422, 'El despacho no pertenece a la cuenta indicada.');
                    $pedidoIdAsociado = (int) $despacho->pedido_id;
                }

                if ($recaudadoPorEmpleadoId !== null) {
                    abort_unless(
                        DB::table('empleados')->where('id', $recaudadoPorEmpleadoId)->exists(),
                        404,
                        'El empleado recaudador indicado no existe.',
                    );
                }

                $saldoActual = $this->saldoExigible($cuentaId);
                $saldoCents = (int) round((float) $saldoActual * 100);
                $montoCents = (int) round((float) $montoNormalizado * 100);
                abort_if($saldoCents <= 0, 409, 'La cuenta no tiene saldo pendiente por cobrar.');
                abort_if($montoCents > $saldoCents, 422, 'El monto del cobro supera el saldo exigible de la cuenta.');
                abort_if($montoCents + $this->montoNiubizPendienteCuenta($cuentaId) > $saldoCents, 409, 'Existe un pago en línea pendiente; verifica su estado antes de cobrar.');

                $ahora = $this->ahoraUtcString();
                $pagoId = (int) DB::table('pagos')->insertGetId([
                    'cuenta_id' => $cuentaId,
                    'reserva_id' => null,
                    'pedido_id' => $pedidoIdAsociado,
                    'medio' => $medio->value,
                    'monto' => $montoNormalizado,
                    'moneda' => 'PEN',
                    'estado' => EstadoPago::Aprobado->value,
                    'clave_idempotencia' => $clave,
                    'verificado_en' => $ahora,
                    'registrado_por' => $actor->usuarioId,
                    'despacho_id' => $despachoId,
                    'recaudado_por' => $recaudadoPorEmpleadoId,
                    'creado_en' => $ahora,
                ]);

                $estadoCuenta = $this->sincronizarCuentaTrasPago($cuenta, $pedidoIdAsociado, $actor->usuarioId, $ahora);
                $saldoRestante = $this->saldoExigible($cuentaId);

                $this->auditoria->registrar($actor->usuarioId, 'pago.cobro_presencial', 'pagos', $pagoId, [
                    'cuenta_id' => $cuentaId,
                    'medio' => $medio->value,
                    'monto' => $montoNormalizado,
                    'saldo_restante' => $saldoRestante,
                    'cuenta_estado' => $estadoCuenta,
                ]);

                return [
                    'pago_id' => $pagoId,
                    'monto' => $montoNormalizado,
                    'saldo_restante' => $saldoRestante,
                    'cuenta_estado' => $estadoCuenta,
                ];
            });
        });
    }

    public function aplicarAnticipo(int $reservaId, int $cuentaId): string
    {
        return DB::transaction(function () use ($reservaId, $cuentaId): string {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            abort_if($reserva === null, 404, 'La reserva solicitada no existe.');

            $cuenta = DB::table('cuentas')->where('id', $cuentaId)->lockForUpdate()->first();
            abort_if($cuenta === null, 404, 'La cuenta solicitada no existe.');
            abort_unless(
                in_array((string) $cuenta->estado, [EstadoCuenta::Abierta->value, EstadoCuenta::CuentaSolicitada->value], true),
                409,
                'La cuenta no admite aplicación de anticipos en su estado actual.',
            );

            $pagosReserva = DB::table('pagos')
                ->where('reserva_id', $reservaId)
                ->where('estado', EstadoPago::Aprobado->value)
                ->lockForUpdate()
                ->get();

            $aplicadoCents = 0;
            $ahora = $this->ahoraUtcString();

            foreach ($pagosReserva as $pago) {
                $existente = DB::table('aplicaciones_anticipo')
                    ->where('pago_id', $pago->id)
                    ->lockForUpdate()
                    ->first();

                if ($existente === null) {
                    $aplicacionId = (int) DB::table('aplicaciones_anticipo')->insertGetId([
                        'pago_id' => $pago->id,
                        'cuenta_id' => $cuentaId,
                        'monto' => $pago->monto,
                        'aplicado_en' => $ahora,
                        'revertido_en' => null,
                        'revertido_por' => null,
                        'motivo_reversion' => null,
                    ]);
                    $aplicadoCents += (int) round((float) $pago->monto * 100);

                    $this->auditoria->registrar(null, 'anticipo.aplicado', 'aplicaciones_anticipo', $aplicacionId, [
                        'pago_id' => (int) $pago->id,
                        'reserva_id' => $reservaId,
                        'cuenta_id' => $cuentaId,
                        'monto' => ApiRespuesta::monto((string) $pago->monto),
                    ]);

                    continue;
                }

                if ($existente->revertido_en === null && (int) $existente->cuenta_id === $cuentaId) {
                    $aplicadoCents += (int) round((float) $existente->monto * 100);

                    continue;
                }

                if ($existente->revertido_en !== null) {
                    DB::table('aplicaciones_anticipo')->where('id', $existente->id)->update([
                        'cuenta_id' => $cuentaId,
                        'monto' => $pago->monto,
                        'aplicado_en' => $ahora,
                        'revertido_en' => null,
                        'revertido_por' => null,
                        'motivo_reversion' => null,
                    ]);
                    $aplicadoCents += (int) round((float) $pago->monto * 100);

                    $this->auditoria->registrar(null, 'anticipo.reaplicado', 'aplicaciones_anticipo', (int) $existente->id, [
                        'pago_id' => (int) $pago->id,
                        'reserva_id' => $reservaId,
                        'cuenta_id' => $cuentaId,
                        'monto' => ApiRespuesta::monto((string) $pago->monto),
                    ]);
                }
            }

            $totales = $this->totalesCuenta($cuentaId);
            if ((int) round((float) $totales['total'] * 100) > 0 && $totales['saldo_exigible'] === '0.00') {
                $this->sincronizarCuentaTrasPago($cuenta, null, null, $ahora);
            }

            return $this->formatearCents($aplicadoCents);
        });
    }

    public function revertirAnticipo(int $pagoId, string $motivo, Actor $actor): void
    {
        abort_unless(
            $actor->puede(Permiso::CajaCobrar) || $actor->puede(Permiso::CajaConciliar),
            403,
            'No tienes permiso para revertir anticipos.',
        );

        $motivoLimpio = mb_substr(trim($motivo), 0, 255);
        abort_if($motivoLimpio === '', 422, 'Debes indicar el motivo de la reversión del anticipo.');

        DB::transaction(function () use ($pagoId, $motivoLimpio, $actor): void {
            $aplicacion = DB::table('aplicaciones_anticipo')
                ->where('pago_id', $pagoId)
                ->lockForUpdate()
                ->first();

            abort_if($aplicacion === null, 404, 'No existe una aplicación de anticipo registrada para este pago.');
            abort_if($aplicacion->revertido_en !== null, 409, 'La aplicación de anticipo ya fue revertida.');

            $aplicadoEn = CarbonImmutable::parse((string) $aplicacion->aplicado_en, 'UTC');
            $ahora = CarbonImmutable::now('UTC');
            $revertidoEn = ($ahora->lessThan($aplicadoEn) ? $aplicadoEn : $ahora)->format('Y-m-d H:i:s.u');

            DB::table('aplicaciones_anticipo')->where('id', $aplicacion->id)->update([
                'revertido_en' => $revertidoEn,
                'revertido_por' => $actor->usuarioId,
                'motivo_reversion' => $motivoLimpio,
            ]);

            $cuenta = DB::table('cuentas')->where('id', $aplicacion->cuenta_id)->lockForUpdate()->first();
            if ($cuenta !== null && (string) $cuenta->estado === EstadoCuenta::Pagada->value && $this->saldoExigible((int) $cuenta->id) !== '0.00') {
                DB::table('cuentas')->where('id', $cuenta->id)->update(['estado' => EstadoCuenta::Abierta->value]);
                if ($cuenta->sesion_id !== null) {
                    DB::table('sesiones_consumo')
                        ->where('id', $cuenta->sesion_id)
                        ->where('estado', EstadoSesionConsumo::Pagada->value)
                        ->update(['estado' => EstadoSesionConsumo::Abierta->value]);
                }
            }

            $this->auditoria->registrar($actor->usuarioId, 'anticipo.revertido', 'aplicaciones_anticipo', (int) $aplicacion->id, [
                'pago_id' => $pagoId,
                'cuenta_id' => (int) $aplicacion->cuenta_id,
                'monto' => ApiRespuesta::monto((string) $aplicacion->monto),
                'motivo' => $motivoLimpio,
            ]);
        });
    }

    /**
     * @return array{reembolso_id: int, estado: string, monto: string}
     */
    public function reembolsar(int $pagoId, string $monto, string $motivo, Actor $actor): array
    {
        abort_unless(
            $actor->puede(Permiso::CajaConciliar) || $actor->puede(Permiso::CajaCobrar),
            403,
            'No tienes permiso para registrar reembolsos.',
        );

        $motivoLimpio = mb_substr(trim($motivo), 0, 200);
        abort_if($motivoLimpio === '', 422, 'Debes indicar el motivo del reembolso.');
        $montoFormateado = $this->validarImportePositivo($monto);

        return DB::transaction(function () use ($pagoId, $montoFormateado, $motivoLimpio, $actor): array {
            $pago = DB::table('pagos')->where('id', $pagoId)->lockForUpdate()->first();
            abort_if($pago === null, 404, 'El pago solicitado no existe.');

            $estadoActual = EstadoPago::from((string) $pago->estado);
            abort_unless(
                $estadoActual === EstadoPago::Aprobado && $estadoActual->puedePasarA(EstadoPago::Reembolsado),
                409,
                'Solo se pueden reembolsar pagos que se encuentren aprobados.',
            );

            if ($pago->reserva_id !== null) {
                $anticipoAplicadoActivo = DB::table('aplicaciones_anticipo')
                    ->where('pago_id', $pagoId)
                    ->whereNull('revertido_en')
                    ->exists();
                abort_if(
                    $anticipoAplicadoActivo,
                    409,
                    'El anticipo está aplicado a una cuenta de salón; reviértelo antes de reembolsar.',
                );
            }

            $reembolsosPrevios = DB::table('reembolsos')
                ->where('pago_id', $pagoId)
                ->where('estado', '!=', EstadoReembolso::Rechazado->value)
                ->lockForUpdate()
                ->pluck('monto');

            $previosCents = 0;
            foreach ($reembolsosPrevios as $previo) {
                $previosCents += (int) round((float) $previo * 100);
            }

            $totalPagoCents = (int) round((float) $pago->monto * 100);
            $solicitudCents = (int) round((float) $montoFormateado * 100);
            abort_if($previosCents + $solicitudCents > $totalPagoCents, 422, 'El monto a reembolsar excede el saldo disponible del pago.');

            $instante = $this->ahoraUtcString();
            $referencia = 'RMB-'.$pagoId.'-'.strtoupper(Str::random(8));

            $reembolsoId = (int) DB::table('reembolsos')->insertGetId([
                'pago_id' => $pagoId,
                'referencia' => $referencia,
                'monto' => $montoFormateado,
                'estado' => EstadoReembolso::Confirmado->value,
                'solicitado_en' => $instante,
                'confirmado_en' => $instante,
            ]);

            if ($previosCents + $solicitudCents >= $totalPagoCents) {
                DB::table('pagos')->where('id', $pagoId)->update([
                    'estado' => EstadoPago::Reembolsado->value,
                ]);
            }

            if ($pago->cuenta_id !== null) {
                $cuenta = DB::table('cuentas')->where('id', $pago->cuenta_id)->lockForUpdate()->first();
                if ($cuenta !== null && (string) $cuenta->estado === EstadoCuenta::Pagada->value && $this->saldoExigible((int) $cuenta->id) !== '0.00') {
                    DB::table('cuentas')->where('id', $cuenta->id)->update(['estado' => EstadoCuenta::Abierta->value]);
                    if ($cuenta->sesion_id !== null) {
                        DB::table('sesiones_consumo')
                            ->where('id', $cuenta->sesion_id)
                            ->where('estado', EstadoSesionConsumo::Pagada->value)
                            ->update(['estado' => EstadoSesionConsumo::Abierta->value]);
                    }
                }
            }

            $this->auditoria->registrar($actor->usuarioId, 'pago.reembolsado', 'reembolsos', $reembolsoId, [
                'pago_id' => $pagoId,
                'monto' => $montoFormateado,
                'referencia' => $referencia,
                'motivo' => $motivoLimpio,
            ]);

            return [
                'reembolso_id' => $reembolsoId,
                'estado' => EstadoReembolso::Confirmado->value,
                'monto' => $montoFormateado,
            ];
        });
    }

    /**
     * Aplica de forma atómica el resultado verificado de la pasarela sobre intentos_pasarela, pagos y entidades asociadas.
     *
     * @param  array{resultado: string, codigo_accion: ?string, transaccion_id: ?string, monto_autorizado: ?string, moneda: ?string, referencia: ?string, merchant_id: ?string, respuesta_hash: ?string, mensaje: string}  $verificacion
     * @return array{paid: bool, tardio: bool, estado: string, pago_id: int, intento_id: int, message: string, reserva_id?: ?int, cuenta_id?: ?int, saldo_restante?: string}
     */
    private function aplicarResultadoPasarela(int $intentoId, array $verificacion): array
    {
        return DB::transaction(function () use ($intentoId, $verificacion): array {
            $intento = DB::table('intentos_pasarela')->where('id', $intentoId)->lockForUpdate()->first();
            abort_if($intento === null, 404, 'Intento de pasarela no encontrado.');

            $pago = DB::table('pagos')->where('id', $intento->pago_id)->lockForUpdate()->first();
            abort_if($pago === null, 404, 'Pago asociado no encontrado.');

            $estadoActual = EstadoPago::from((string) $pago->estado);

            if ($estadoActual === EstadoPago::Aprobado) {
                $esTardio = DB::table('conciliacion_detalles')
                    ->where('pago_id', $pago->id)
                    ->where('resultado', ResultadoConciliacion::Tardio->value)
                    ->exists();

                return [
                    'paid' => ! $esTardio,
                    'tardio' => $esTardio,
                    'estado' => EstadoPago::Aprobado->value,
                    'pago_id' => (int) $pago->id,
                    'intento_id' => $intentoId,
                    'reserva_id' => $pago->reserva_id !== null ? (int) $pago->reserva_id : null,
                    'cuenta_id' => $pago->cuenta_id !== null ? (int) $pago->cuenta_id : null,
                    'message' => $esTardio
                        ? 'El pago ingresó fuera de plazo y permanece en conciliación.'
                        : 'Pago confirmado por Niubiz.',
                ];
            }

            if (in_array($estadoActual, [EstadoPago::Rechazado, EstadoPago::Anulado, EstadoPago::Reembolsado], true)) {
                return [
                    'paid' => false,
                    'tardio' => false,
                    'estado' => $estadoActual->value,
                    'pago_id' => (int) $pago->id,
                    'intento_id' => $intentoId,
                    'message' => 'El pago ya se encuentra cerrado con estado '.$estadoActual->value.'.',
                ];
            }

            if ($verificacion['resultado'] === 'pendiente') {
                if ($verificacion['respuesta_hash'] !== null) {
                    DB::table('intentos_pasarela')->where('id', $intentoId)->update([
                        'respuesta_hash' => $verificacion['respuesta_hash'],
                    ]);
                }

                return [
                    'paid' => false,
                    'tardio' => false,
                    'estado' => EstadoPago::Pendiente->value,
                    'pago_id' => (int) $pago->id,
                    'intento_id' => $intentoId,
                    'message' => $verificacion['mensaje'],
                ];
            }

            $ahora = $this->ahoraUtcString();

            if ($verificacion['resultado'] === 'rechazado') {
                abort_unless($estadoActual->puedePasarA(EstadoPago::Rechazado), 409, 'Transición de estado de pago no permitida.');

                DB::table('intentos_pasarela')->where('id', $intentoId)->update([
                    'estado' => EstadoIntentoPasarela::Rechazado->value,
                    'respuesta_hash' => $verificacion['respuesta_hash'],
                    'confirmado_en' => $ahora,
                ]);
                DB::table('pagos')->where('id', $pago->id)->update([
                    'estado' => EstadoPago::Rechazado->value,
                    'verificado_en' => $ahora,
                ]);

                $this->auditoria->registrar(null, 'pago.rechazado', 'pagos', (int) $pago->id, [
                    'intento_id' => $intentoId,
                    'codigo_accion' => $verificacion['codigo_accion'],
                ]);

                return [
                    'paid' => false,
                    'tardio' => false,
                    'estado' => EstadoPago::Rechazado->value,
                    'pago_id' => (int) $pago->id,
                    'intento_id' => $intentoId,
                    'message' => $verificacion['mensaje'],
                ];
            }

            $monedaValida = $verificacion['moneda'] === 'PEN' && (string) $pago->moneda === 'PEN';
            $montoValido = $verificacion['monto_autorizado'] !== null
                && (int) round((float) $verificacion['monto_autorizado'] * 100) === (int) round((float) $pago->monto * 100)
                && (int) round((float) $intento->monto_solicitado * 100) === (int) round((float) $pago->monto * 100);

            if (! $monedaValida || ! $montoValido) {
                abort_unless($estadoActual->puedePasarA(EstadoPago::Rechazado), 409, 'Transición de estado de pago no permitida.');

                DB::table('intentos_pasarela')->where('id', $intentoId)->update([
                    'estado' => EstadoIntentoPasarela::Rechazado->value,
                    'respuesta_hash' => $verificacion['respuesta_hash'],
                    'confirmado_en' => $ahora,
                ]);
                DB::table('pagos')->where('id', $pago->id)->update([
                    'estado' => EstadoPago::Rechazado->value,
                    'verificado_en' => $ahora,
                ]);
                $this->registrarIncidenciaConciliacion((int) $pago->id, (string) $pago->monto, ResultadoConciliacion::Diferencia);

                return [
                    'paid' => false,
                    'tardio' => false,
                    'estado' => EstadoPago::Rechazado->value,
                    'pago_id' => (int) $pago->id,
                    'intento_id' => $intentoId,
                    'message' => 'El importe o la moneda informados por la pasarela no coinciden con la orden.',
                ];
            }

            abort_unless($estadoActual->puedePasarA(EstadoPago::Aprobado), 409, 'Transición de estado de pago no permitida.');

            DB::table('intentos_pasarela')->where('id', $intentoId)->update([
                'estado' => EstadoIntentoPasarela::Aprobado->value,
                'respuesta_hash' => $verificacion['respuesta_hash'],
                'confirmado_en' => $ahora,
            ]);
            DB::table('pagos')->where('id', $pago->id)->update([
                'estado' => EstadoPago::Aprobado->value,
                'verificado_en' => $ahora,
            ]);

            if ($pago->reserva_id !== null) {
                return $this->procesarAprobacionReserva($pago, $intentoId, $ahora);
            }

            $cuenta = DB::table('cuentas')->where('id', $pago->cuenta_id)->lockForUpdate()->first();
            abort_if($cuenta === null, 404, 'La cuenta asociada al pago no existe.');

            $this->sincronizarCuentaTrasPago(
                $cuenta,
                $pago->pedido_id !== null ? (int) $pago->pedido_id : null,
                $pago->registrado_por !== null ? (int) $pago->registrado_por : null,
                $ahora,
            );
            $saldoRestante = $this->saldoExigible((int) $cuenta->id);

            $this->auditoria->registrar(
                $pago->registrado_por !== null ? (int) $pago->registrado_por : null,
                'pago.aprobado',
                'pagos',
                (int) $pago->id,
                [
                    'cuenta_id' => (int) $cuenta->id,
                    'pedido_id' => $pago->pedido_id !== null ? (int) $pago->pedido_id : null,
                    'intento_id' => $intentoId,
                    'monto' => ApiRespuesta::monto((string) $pago->monto),
                    'saldo_restante' => $saldoRestante,
                ],
            );

            return [
                'paid' => true,
                'tardio' => false,
                'estado' => EstadoPago::Aprobado->value,
                'pago_id' => (int) $pago->id,
                'intento_id' => $intentoId,
                'cuenta_id' => (int) $cuenta->id,
                'saldo_restante' => $saldoRestante,
                'message' => 'Pago confirmado por Niubiz.',
            ];
        });
    }

    /**
     * @return array{paid: bool, tardio: bool, estado: string, pago_id: int, intento_id: int, reserva_id: int, message: string}
     */
    private function procesarAprobacionReserva(object $pago, int $intentoId, string $ahora): array
    {
        $reservaId = (int) $pago->reserva_id;
        $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
        abort_if($reserva === null, 404, 'La reserva asociada al pago no existe.');

        $estadoReserva = EstadoReserva::from((string) $reserva->estado);

        if ($estadoReserva === EstadoReserva::Retenida && $reserva->retencion_expira_en !== null) {
            $expiraEn = CarbonImmutable::parse((string) $reserva->retencion_expira_en, 'UTC');
            if ($expiraEn->lessThanOrEqualTo(CarbonImmutable::now('UTC')) && $estadoReserva->puedePasarA(EstadoReserva::Expirada)) {
                DB::table('reservas')->where('id', $reservaId)->update(['estado' => EstadoReserva::Expirada->value]);
                DB::table('bloqueos_mesa')
                    ->where('reserva_id', $reservaId)
                    ->where('estado', EstadoBloqueoMesa::Retenido->value)
                    ->update(['estado' => EstadoBloqueoMesa::Expirado->value]);
                $estadoReserva = EstadoReserva::Expirada;
            }
        }

        if (in_array($estadoReserva, [EstadoReserva::Expirada, EstadoReserva::Cancelada], true)) {
            $this->registrarIncidenciaConciliacion((int) $pago->id, (string) $pago->monto, ResultadoConciliacion::Tardio);

            $this->auditoria->registrar(null, 'pago.reserva_tardio', 'pagos', (int) $pago->id, [
                'reserva_id' => $reservaId,
                'reserva_estado' => $estadoReserva->value,
                'resultado_conciliacion' => ResultadoConciliacion::Tardio->value,
                'monto' => ApiRespuesta::monto((string) $pago->monto),
            ]);

            return [
                'paid' => false,
                'tardio' => true,
                'estado' => EstadoPago::Aprobado->value,
                'pago_id' => (int) $pago->id,
                'intento_id' => $intentoId,
                'reserva_id' => $reservaId,
                'message' => 'El pago ingresó fuera de plazo cuando la reserva ya estaba '.$estadoReserva->value.'. Se registró en conciliación para devolución sin reactivar la reserva.',
            ];
        }

        if ($estadoReserva === EstadoReserva::Retenida && $estadoReserva->puedePasarA(EstadoReserva::Confirmada)) {
            $bloqueosReserva = DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->where('estado', EstadoBloqueoMesa::Retenido->value)
                ->lockForUpdate()
                ->get(['id', 'mesa_id', 'inicio_en', 'fin_en']);

            $hayConflicto = false;
            foreach ($bloqueosReserva as $bloqueo) {
                $colision = DB::table('bloqueos_mesa')
                    ->where('mesa_id', (int) $bloqueo->mesa_id)
                    ->where('reserva_id', '!=', $reservaId)
                    ->where('estado', EstadoBloqueoMesa::Confirmado->value)
                    ->where('inicio_en', '<', $bloqueo->fin_en)
                    ->where('fin_en', '>', $bloqueo->inicio_en)
                    ->exists();
                if ($colision) {
                    $hayConflicto = true;
                    break;
                }
            }

            if ($hayConflicto) {
                DB::table('reservas')->where('id', $reservaId)->update(['estado' => EstadoReserva::Expirada->value]);
                DB::table('bloqueos_mesa')
                    ->where('reserva_id', $reservaId)
                    ->where('estado', EstadoBloqueoMesa::Retenido->value)
                    ->update(['estado' => EstadoBloqueoMesa::Expirado->value]);

                $this->registrarIncidenciaConciliacion((int) $pago->id, (string) $pago->monto, ResultadoConciliacion::Tardio);
                $this->auditoria->registrar(null, 'pago.reserva_conflicto_mesa', 'pagos', (int) $pago->id, [
                    'reserva_id' => $reservaId,
                    'monto' => ApiRespuesta::monto((string) $pago->monto),
                ]);

                return [
                    'paid' => false,
                    'tardio' => true,
                    'estado' => EstadoPago::Aprobado->value,
                    'pago_id' => (int) $pago->id,
                    'intento_id' => $intentoId,
                    'reserva_id' => $reservaId,
                    'message' => 'La mesa fue confirmada por otra reserva antes de completarse el pago. Se registró en conciliación para devolución.',
                ];
            }

            DB::table('reservas')->where('id', $reservaId)->update([
                'estado' => EstadoReserva::Confirmada->value,
            ]);
            DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->where('estado', EstadoBloqueoMesa::Retenido->value)
                ->update(['estado' => EstadoBloqueoMesa::Confirmado->value]);

            DB::table('notificaciones')->insert([
                'cliente_id' => $reserva->cliente_id,
                'reserva_id' => $reservaId,
                'pedido_id' => null,
                'canal' => 'web',
                'tipo' => 'reserva.confirmada',
                'estado' => 'pendiente',
                'programada_en' => $ahora,
                'destinatario' => null,
                'referencia_proveedor' => null,
                'ultimo_error' => null,
                'enviada_en' => null,
            ]);

            $this->auditoria->registrar(null, 'pago.reserva_confirmada', 'reservas', $reservaId, [
                'pago_id' => (int) $pago->id,
                'intento_id' => $intentoId,
                'monto' => ApiRespuesta::monto((string) $pago->monto),
            ]);
        }

        return [
            'paid' => true,
            'tardio' => false,
            'estado' => EstadoPago::Aprobado->value,
            'pago_id' => (int) $pago->id,
            'intento_id' => $intentoId,
            'reserva_id' => $reservaId,
            'message' => 'Pago aprobado por Niubiz y reserva confirmada.',
        ];
    }

    /**
     * Actualiza el estado de la cuenta (y su sesión de consumo si aplica) cuando el saldo exigible llega a 0.00,
     * y confirma los pedidos pendientes de confirmación generando sus preparaciones por estación.
     */
    private function sincronizarCuentaTrasPago(object $cuenta, ?int $pedidoIdDirecto, ?int $usuarioId, string $ahora): string
    {
        $cuentaId = (int) $cuenta->id;
        $saldo = $this->saldoExigible($cuentaId);
        $estadoCuenta = (string) $cuenta->estado;

        if ($saldo === '0.00' && in_array($estadoCuenta, [EstadoCuenta::Abierta->value, EstadoCuenta::CuentaSolicitada->value], true)) {
            $estadoCuenta = EstadoCuenta::Pagada->value;
            DB::table('cuentas')->where('id', $cuentaId)->update(['estado' => $estadoCuenta]);

            if ($cuenta->sesion_id !== null) {
                $sesion = DB::table('sesiones_consumo')->where('id', $cuenta->sesion_id)->lockForUpdate()->first();
                if ($sesion !== null && in_array((string) $sesion->estado, [EstadoSesionConsumo::Abierta->value, EstadoSesionConsumo::CuentaSolicitada->value], true)) {
                    DB::table('sesiones_consumo')->where('id', $sesion->id)->update([
                        'estado' => EstadoSesionConsumo::Pagada->value,
                    ]);
                }
            }
        }

        $pedidosPorConfirmar = collect();
        if ($saldo === '0.00') {
            if ($pedidoIdDirecto !== null) {
                $directo = DB::table('pedidos')->where('id', $pedidoIdDirecto)->lockForUpdate()->first();
                if ($directo !== null && (string) $directo->estado === EstadoPedido::PendienteConfirmacion->value) {
                    $pedidosPorConfirmar->push($directo);
                }
            }
            $pendientesCuenta = DB::table('pedidos')
                ->where('cuenta_id', $cuentaId)
                ->where('estado', EstadoPedido::PendienteConfirmacion->value)
                ->lockForUpdate()
                ->get();
            foreach ($pendientesCuenta as $pendiente) {
                if (! $pedidosPorConfirmar->contains('id', $pendiente->id)) {
                    $pedidosPorConfirmar->push($pendiente);
                }
            }
        }

        foreach ($pedidosPorConfirmar as $pedido) {
            $estadoPedido = EstadoPedido::from((string) $pedido->estado);
            if (! $estadoPedido->puedePasarA(EstadoPedido::Confirmado)) {
                continue;
            }

            DB::table('pedidos')->where('id', $pedido->id)->update([
                'estado' => EstadoPedido::Confirmado->value,
                'confirmado_en' => $ahora,
            ]);

            DB::table('eventos_pedido')->insert([
                'pedido_id' => $pedido->id,
                'usuario_id' => $usuarioId,
                'estado_anterior' => $estadoPedido->value,
                'estado_nuevo' => EstadoPedido::Confirmado->value,
                'motivo' => 'Pago verificado',
                'ocurrido_en' => $ahora,
            ]);

            $this->crearPreparacionesSiFaltan((int) $pedido->id);
        }

        return $estadoCuenta;
    }

    private function crearPreparacionesSiFaltan(int $pedidoId): void
    {
        $estacionFallback = DB::table('estaciones_preparacion')
            ->where('activa', 1)
            ->orderBy('id')
            ->value('id') ?? DB::table('estaciones_preparacion')->orderBy('id')->value('id');

        if ($estacionFallback === null) {
            return;
        }

        $detalles = DB::table('detalles_pedido')
            ->join('variantes_producto', 'variantes_producto.id', '=', 'detalles_pedido.variante_id')
            ->join('productos', 'productos.id', '=', 'variantes_producto.producto_id')
            ->where('detalles_pedido.pedido_id', $pedidoId)
            ->select(['detalles_pedido.id', 'detalles_pedido.cantidad', 'productos.estacion_id'])
            ->get();

        foreach ($detalles as $detalle) {
            $yaExiste = DB::table('preparaciones')->where('detalle_id', $detalle->id)->exists();
            if ($yaExiste) {
                continue;
            }

            DB::table('preparaciones')->insert([
                'detalle_id' => $detalle->id,
                'estacion_id' => $detalle->estacion_id !== null ? (int) $detalle->estacion_id : (int) $estacionFallback,
                'cantidad' => (int) $detalle->cantidad,
                'estado' => EstadoPreparacion::Registrada->value,
                'inicio_en' => null,
                'fin_en' => null,
            ]);
        }
    }

    private function registrarIncidenciaConciliacion(int $pagoId, string $importe, ResultadoConciliacion $resultado): void
    {
        $ahora = CarbonImmutable::now('UTC');
        $conciliacion = DB::table('conciliaciones')
            ->where('estado', EstadoConciliacion::Abierta->value)
            ->where('desde_en', '<=', $ahora->format('Y-m-d H:i:s.u'))
            ->where('hasta_en', '>', $ahora->format('Y-m-d H:i:s.u'))
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        if ($conciliacion === null) {
            $inicioDia = $ahora->startOfDay();
            $finDia = $inicioDia->addDay();
            $conciliacionId = (int) DB::table('conciliaciones')->insertGetId([
                'desde_en' => $inicioDia->format('Y-m-d H:i:s.u'),
                'hasta_en' => $finDia->format('Y-m-d H:i:s.u'),
                'estado' => EstadoConciliacion::Abierta->value,
                'responsable_id' => null,
                'cerrada_en' => null,
            ]);
        } else {
            $conciliacionId = (int) $conciliacion->id;
        }

        DB::table('conciliacion_detalles')->updateOrInsert(
            [
                'conciliacion_id' => $conciliacionId,
                'pago_id' => $pagoId,
            ],
            [
                'importe' => ApiRespuesta::monto($importe),
                'resultado' => $resultado->value,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function verificarFirmaWebhook(array $payload, ?string $firmaCabecera, ?string $cuerpoCrudo = null): void
    {
        $secreto = trim((string) (config('desego.integration_environment.DESEGO_WEBHOOK_SECRET') ?: env('DESEGO_WEBHOOK_SECRET', '')));
        abort_if($secreto === '', 401, 'El secreto de verificación de webhooks no está configurado.');

        $firma = trim((string) $firmaCabecera);
        if (str_starts_with(strtolower($firma), 'sha256=')) {
            $firma = substr($firma, 7);
        }
        abort_if($firma === '', 401, 'Falta la firma de autenticación del webhook.');

        $candidatos = [];
        if ($cuerpoCrudo !== null && $cuerpoCrudo !== '') {
            $candidatos[] = hash_hmac('sha256', $cuerpoCrudo, $secreto);
        }
        $jsonSinEscape = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($jsonSinEscape)) {
            $candidatos[] = hash_hmac('sha256', $jsonSinEscape, $secreto);
        }
        $jsonEstandar = json_encode($payload);
        if (is_string($jsonEstandar)) {
            $candidatos[] = hash_hmac('sha256', $jsonEstandar, $secreto);
        }

        $valida = false;
        foreach (array_unique($candidatos) as $esperada) {
            if (hash_equals($esperada, $firma)) {
                $valida = true;
                break;
            }
        }

        abort_unless($valida, 401, 'La firma HMAC del webhook de Niubiz no es válida.');
    }

    private function generarReferenciaUnica(): string
    {
        do {
            $referencia = (string) random_int(100000000000, 999999999999);
            $existe = DB::table('intentos_pasarela')
                ->where('proveedor', 'niubiz')
                ->where('referencia', $referencia)
                ->exists();
        } while ($existe);

        return $referencia;
    }

    private function firmarUrlCheckoutCuenta(int $intentoId, bool $esMesa): string
    {
        if ($esMesa && Route::has('dining.payment.checkout')) {
            return URL::temporarySignedRoute('dining.payment.checkout', now()->addMinutes(15), ['attempt' => $intentoId]);
        }
        if (Route::has('customer.payment.checkout')) {
            return URL::temporarySignedRoute('customer.payment.checkout', now()->addMinutes(15), ['attempt' => $intentoId]);
        }

        return $esMesa ? '/dining/payments/'.$intentoId : '/pagos/niubiz/'.$intentoId;
    }

    private function validarClaveIdempotencia(string $clave): string
    {
        $limpia = trim($clave);
        abort_if($limpia === '' || strlen($limpia) > 130, 422, 'La clave de idempotencia es obligatoria y no puede superar 130 caracteres.');

        return $limpia;
    }

    private function validarImportePositivo(string $monto): string
    {
        abort_unless(is_numeric($monto), 422, 'El importe debe ser un valor numérico válido.');
        $cents = (int) round((float) $monto * 100);
        abort_if($cents <= 0, 422, 'El importe debe ser mayor que cero.');

        return $this->formatearCents($cents);
    }

    private function formatearCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private function ahoraUtcString(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
    }
}
