<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Pagos\ComprobanteService;
use App\Services\Pagos\PagoService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoReembolso;
use App\Support\Desego\Domain\MedioPago;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoComprobante;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sección operativa `caja` (M09): cuentas abiertas, cobros presenciales, reembolsos y emisión de comprobantes.
 */
class CajaSeccion implements SeccionAdmin
{
    public function __construct(
        private PagoService $pagos,
        private ComprobanteService $comprobantes,
    ) {}

    public function clave(): string
    {
        return 'caja';
    }

    public function titulo(): string
    {
        return 'Caja y cobros';
    }

    public function permiso(): Permiso
    {
        return Permiso::CajaCobrar;
    }

    public function orden(): int
    {
        return 45;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CajaCobrar), 403);

        $hoyInicioUtc = CarbonImmutable::now('America/Lima')->startOfDay()->utc();

        $pagosRecientes = DB::table('pagos as pg')
            ->leftJoin('clientes as cl', 'cl.id', '=', DB::raw('(SELECT cu.cliente_id FROM cuentas cu WHERE cu.id = pg.cuenta_id LIMIT 1)'))
            ->orderByDesc('pg.id')
            ->limit(100)
            ->select(['pg.*', 'cl.nombre as cliente_nombre'])
            ->get()
            ->map(static fn (object $pg): array => [
                'id' => (int) $pg->id,
                'cuenta_id' => $pg->cuenta_id !== null ? (int) $pg->cuenta_id : null,
                'reserva_id' => $pg->reserva_id !== null ? (int) $pg->reserva_id : null,
                'pedido_id' => $pg->pedido_id !== null ? (int) $pg->pedido_id : null,
                'customer_name' => $pg->cliente_nombre ?? ($pg->reserva_id !== null ? 'Anticipo Reserva #'.$pg->reserva_id : 'Cuenta #'.$pg->cuenta_id),
                'method' => strtoupper((string) $pg->medio),
                'medio' => (string) $pg->medio,
                'amount' => (float) $pg->monto,
                'status' => (string) $pg->estado,
                'reference' => (string) $pg->clave_idempotencia,
                'created_at' => ApiRespuesta::fechaIso((string) $pg->creado_en),
            ])
            ->all();

        $cuentasAbiertas = DB::table('cuentas as cu')
            ->leftJoin('clientes as cl', 'cl.id', '=', 'cu.cliente_id')
            ->leftJoin('ocupaciones_mesa as om', static function ($join): void {
                $join->on('om.sesion_id', '=', 'cu.sesion_id')
                    ->whereNull('om.fin_en');
            })
            ->leftJoin('mesas as m', 'm.id', '=', 'om.mesa_id')
            ->whereIn('cu.estado', [EstadoCuenta::Abierta->value, EstadoCuenta::CuentaSolicitada->value])
            ->orderByDesc('cu.id')
            ->limit(50)
            ->select(['cu.*', 'cl.nombre as cliente_nombre', 'm.codigo as mesa_codigo'])
            ->get()
            ->map(function (object $cu): array {
                $totales = $this->pagos->totalesCuenta((int) $cu->id);
                $codigo = trim((string) ($cu->mesa_codigo ?? ''));
                $mesaEtiqueta = $codigo !== '' ? ('Mesa '.str_pad($codigo, 2, '0', STR_PAD_LEFT)) : null;

                return [
                    'id' => (int) $cu->id,
                    'customer_name' => $cu->cliente_nombre ?? ($mesaEtiqueta !== null ? $mesaEtiqueta : ('Cuenta #'.$cu->id)),
                    'table_label' => $mesaEtiqueta,
                    'estado' => (string) $cu->estado,
                    'total' => (float) $totales['total'],
                    'saldo_exigible' => (float) $totales['saldo_exigible'],
                    'abierta_en' => ApiRespuesta::fechaIso((string) $cu->abierta_en),
                ];
            })
            ->all();

        $cobrosHoy = (float) DB::table('pagos')
            ->whereIn('estado', [EstadoPago::Aprobado->value, EstadoPago::Reembolsado->value])
            ->where('creado_en', '>=', $hoyInicioUtc)
            ->sum('monto');

        $reembolsosHoy = (float) DB::table('reembolsos')
            ->where('estado', EstadoReembolso::Confirmado->value)
            ->where('solicitado_en', '>=', $hoyInicioUtc)
            ->sum('monto');

        return [
            'payments' => $pagosRecientes,
            'open_accounts' => $cuentasAbiertas,
            'summary' => [
                'payments_total' => round($cobrosHoy, 2),
                'refunds_total' => round($reembolsosHoy, 2),
                'net_total' => round($cobrosHoy - $reembolsosHoy, 2),
                'open_orders' => count($cuentasAbiertas),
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
            'cobrar', 'pay' => $this->ejecutarCobro($datos, $actor),
            'reembolsar', 'refund' => [
                ...$this->pagos->reembolsar(
                    (int) ($datos['pago_id'] ?? $datos['id'] ?? 0),
                    (string) ($datos['monto'] ?? $datos['amount'] ?? '0'),
                    (string) ($datos['motivo'] ?? $datos['notes'] ?? 'Devolución autorizada'),
                    $actor,
                ),
                'message' => 'Reembolso registrado correctamente.',
            ],
            'comprobante.emitir', 'invoice.issue' => [
                ...$this->comprobantes->emitir(
                    (int) ($datos['cuenta_id'] ?? 0),
                    TipoComprobante::tryFrom((string) ($datos['tipo'] ?? 'boleta')) ?? TipoComprobante::Boleta,
                    $actor,
                    isset($datos['serie']) ? (string) $datos['serie'] : null,
                    isset($datos['importe']) ? (string) $datos['importe'] : null,
                    isset($datos['referencia_externa']) ? (string) $datos['referencia_externa'] : null,
                ),
                'message' => 'Comprobante emitido correctamente.',
            ],
            'comprobante.anular', 'invoice.void' => [
                ...$this->comprobantes->anular(
                    (int) ($datos['comprobante_id'] ?? $datos['id'] ?? 0),
                    (string) ($datos['motivo'] ?? 'Anulación administrativa'),
                    $actor,
                ),
                'message' => 'Comprobante anulado correctamente.',
            ],
            default => abort(422, "Acción de caja no soportada: {$accion}."),
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function ejecutarCobro(array $datos, Actor $actor): array
    {
        $cuentaId = (int) ($datos['cuenta_id'] ?? 0);
        abort_unless($cuentaId > 0, 422, 'Debes indicar la cuenta a cobrar.');

        $medioRaw = strtolower(trim((string) ($datos['medio'] ?? $datos['method'] ?? 'efectivo')));
        $medio = match ($medioRaw) {
            'yape', 'yape/plin' => MedioPago::Yape,
            'plin' => MedioPago::Plin,
            'pos', 'pos_fisico', 'card', 'tarjeta' => MedioPago::Pos,
            'transferencia' => MedioPago::Transferencia,
            default => MedioPago::Efectivo,
        };

        $monto = isset($datos['monto']) || isset($datos['amount'])
            ? (string) ($datos['monto'] ?? $datos['amount'])
            : $this->pagos->saldoExigible($cuentaId);

        $claveEntrada = trim((string) ($datos['clave_idempotencia'] ?? ''));
        $clave = $claveEntrada !== '' ? $claveEntrada : (string) Str::uuid();
        $resultado = $this->pagos->registrarCobroPresencial($cuentaId, $medio, $monto, $clave, $actor);

        return [...$resultado, 'message' => 'Cobro registrado exitosamente en caja.'];
    }
}
