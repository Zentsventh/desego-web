<?php

namespace App\Services\Pagos;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoConciliacion;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoReembolso;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\ResultadoConciliacion;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Gestión de ventanas de conciliación financiera [desde_en, hasta_en) y clasificación de pagos (M09).
 */
class ConciliacionService
{
    public function __construct(
        private PagoService $pagos,
        private Auditoria $auditoria,
    ) {}

    /**
     * Abre una nueva ventana de conciliación sobre [desde_en, hasta_en) y evalúa sus pagos.
     *
     * @return array{id: int, desde_en: string, hasta_en: string, estado: string, responsable_id: ?int, cerrada_en: ?string, conteos: array<string, int>, importe_conciliado: string, detalles: list<array<string, mixed>>}
     */
    public function abrir(DateTimeInterface|string $desdeEn, DateTimeInterface|string $hastaEn, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CajaConciliar), 403, 'No tienes permiso para abrir conciliaciones.');

        $desde = CarbonImmutable::parse($desdeEn)->utc();
        $hasta = CarbonImmutable::parse($hastaEn)->utc();
        abort_unless($desde->lessThan($hasta), 422, 'El instante inicial debe ser estrictamente menor que el instante final.');

        $conciliacionId = DB::transaction(function () use ($desde, $hasta, $actor): int {
            $id = (int) DB::table('conciliaciones')->insertGetId([
                'desde_en' => $desde->format('Y-m-d H:i:s.u'),
                'hasta_en' => $hasta->format('Y-m-d H:i:s.u'),
                'estado' => EstadoConciliacion::Abierta->value,
                'responsable_id' => $actor->usuarioId,
                'cerrada_en' => null,
            ]);

            $this->evaluarEnTransaccion($id);

            $this->auditoria->registrar($actor->usuarioId, 'conciliacion.abierta', 'conciliaciones', $id, [
                'desde_en' => $desde->toIso8601String(),
                'hasta_en' => $hasta->toIso8601String(),
            ]);

            return $id;
        });

        return $this->obtener($conciliacionId);
    }

    /**
     * Reevalúa los pagos comprendidos en [desde_en, hasta_en) de una conciliación abierta.
     *
     * @return array{id: int, desde_en: string, hasta_en: string, estado: string, responsable_id: ?int, cerrada_en: ?string, conteos: array<string, int>, importe_conciliado: string, detalles: list<array<string, mixed>>}
     */
    public function evaluar(int $conciliacionId, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CajaConciliar), 403, 'No tienes permiso para evaluar conciliaciones.');

        DB::transaction(function () use ($conciliacionId, $actor): void {
            $this->evaluarEnTransaccion($conciliacionId);
            $this->auditoria->registrar($actor->usuarioId, 'conciliacion.evaluada', 'conciliaciones', $conciliacionId);
        });

        return $this->obtener($conciliacionId);
    }

    /**
     * Evalúa y cierra formalmente una conciliación abierta.
     *
     * @return array{id: int, desde_en: string, hasta_en: string, estado: string, responsable_id: ?int, cerrada_en: ?string, conteos: array<string, int>, importe_conciliado: string, detalles: list<array<string, mixed>>}
     */
    public function cerrar(int $conciliacionId, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::CajaConciliar), 403, 'No tienes permiso para cerrar conciliaciones.');

        DB::transaction(function () use ($conciliacionId, $actor): void {
            $this->evaluarEnTransaccion($conciliacionId);

            DB::table('conciliaciones')->where('id', $conciliacionId)->update([
                'estado' => EstadoConciliacion::Cerrada->value,
                'responsable_id' => $actor->usuarioId,
                'cerrada_en' => CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u'),
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'conciliacion.cerrada', 'conciliaciones', $conciliacionId);
        });

        return $this->obtener($conciliacionId);
    }

    /**
     * @return array{id: int, desde_en: string, hasta_en: string, estado: string, responsable_id: ?int, cerrada_en: ?string, conteos: array<string, int>, importe_conciliado: string, detalles: list<array<string, mixed>>}
     */
    public function obtener(int $conciliacionId): array
    {
        $conciliacion = DB::table('conciliaciones')->where('id', $conciliacionId)->first();
        abort_if($conciliacion === null, 404, 'La conciliación solicitada no existe.');

        $filas = DB::table('conciliacion_detalles')
            ->join('pagos', 'pagos.id', '=', 'conciliacion_detalles.pago_id')
            ->where('conciliacion_detalles.conciliacion_id', $conciliacionId)
            ->orderBy('conciliacion_detalles.pago_id')
            ->select([
                'conciliacion_detalles.id',
                'conciliacion_detalles.pago_id',
                'conciliacion_detalles.importe',
                'conciliacion_detalles.resultado',
                'pagos.cuenta_id',
                'pagos.reserva_id',
                'pagos.pedido_id',
                'pagos.medio',
                'pagos.estado as pago_estado',
                'pagos.creado_en as pago_creado_en',
            ])
            ->get();

        $conteos = [];
        foreach (ResultadoConciliacion::cases() as $caso) {
            $conteos[$caso->value] = 0;
        }

        $importeConciliadoCents = 0;
        $detalles = [];
        foreach ($filas as $fila) {
            $resultado = (string) $fila->resultado;
            $conteos[$resultado] = ($conteos[$resultado] ?? 0) + 1;
            if ($resultado === ResultadoConciliacion::Conciliado->value) {
                $importeConciliadoCents += (int) round((float) $fila->importe * 100);
            }
            $detalles[] = [
                'id' => (int) $fila->id,
                'pago_id' => (int) $fila->pago_id,
                'cuenta_id' => $fila->cuenta_id !== null ? (int) $fila->cuenta_id : null,
                'reserva_id' => $fila->reserva_id !== null ? (int) $fila->reserva_id : null,
                'pedido_id' => $fila->pedido_id !== null ? (int) $fila->pedido_id : null,
                'medio' => (string) $fila->medio,
                'pago_estado' => (string) $fila->pago_estado,
                'importe' => ApiRespuesta::monto((string) $fila->importe),
                'resultado' => $resultado,
                'creado_en' => ApiRespuesta::fechaIso((string) $fila->pago_creado_en),
            ];
        }

        return [
            'id' => (int) $conciliacion->id,
            'desde_en' => (string) ApiRespuesta::fechaIso((string) $conciliacion->desde_en),
            'hasta_en' => (string) ApiRespuesta::fechaIso((string) $conciliacion->hasta_en),
            'estado' => (string) $conciliacion->estado,
            'responsable_id' => $conciliacion->responsable_id !== null ? (int) $conciliacion->responsable_id : null,
            'cerrada_en' => ApiRespuesta::fechaIso($conciliacion->cerrada_en !== null ? (string) $conciliacion->cerrada_en : null),
            'conteos' => $conteos,
            'importe_conciliado' => number_format($importeConciliadoCents / 100, 2, '.', ''),
            'detalles' => $detalles,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listar(int $limite = 25): array
    {
        $registros = DB::table('conciliaciones')
            ->orderByDesc('id')
            ->limit(max(1, min(100, $limite)))
            ->get();

        $lista = [];
        foreach ($registros as $registro) {
            $resumen = $this->obtener((int) $registro->id);
            unset($resumen['detalles']);
            $lista[] = $resumen;
        }

        return $lista;
    }

    private function evaluarEnTransaccion(int $conciliacionId): void
    {
        $conciliacion = DB::table('conciliaciones')->where('id', $conciliacionId)->lockForUpdate()->first();
        abort_if($conciliacion === null, 404, 'La conciliación solicitada no existe.');
        abort_unless(
            (string) $conciliacion->estado === EstadoConciliacion::Abierta->value,
            409,
            'La conciliación ya se encuentra cerrada y no admite modificaciones.',
        );

        $pagosRango = DB::table('pagos')
            ->where('creado_en', '>=', $conciliacion->desde_en)
            ->where('creado_en', '<', $conciliacion->hasta_en)
            ->orderBy('id')
            ->get();

        $acumuladoCuentaCents = [];
        $reservasConPagoAprobado = [];

        $cuentasIds = $pagosRango->pluck('cuenta_id')->filter()->map(static fn (mixed $v): int => (int) $v)->unique()->values()->all();
        if ($cuentasIds !== []) {
            $pagosPreviosCuenta = DB::table('pagos')
                ->whereIn('cuenta_id', $cuentasIds)
                ->where('creado_en', '<', $conciliacion->desde_en)
                ->where('estado', EstadoPago::Aprobado->value)
                ->get(['id', 'cuenta_id', 'monto']);
            foreach ($pagosPreviosCuenta as $previoPago) {
                $cid = (int) $previoPago->cuenta_id;
                $reemPrevio = (int) round((float) DB::table('reembolsos')
                    ->where('pago_id', $previoPago->id)
                    ->where('estado', EstadoReembolso::Confirmado->value)
                    ->sum('monto') * 100);
                $netoPrevio = max(0, (int) round((float) $previoPago->monto * 100) - $reemPrevio);
                $acumuladoCuentaCents[$cid] = ($acumuladoCuentaCents[$cid] ?? 0) + $netoPrevio;
            }
        }

        $reservasIds = $pagosRango->pluck('reserva_id')->filter()->map(static fn (mixed $v): int => (int) $v)->unique()->values()->all();
        if ($reservasIds !== []) {
            $previasRes = DB::table('pagos')
                ->whereIn('reserva_id', $reservasIds)
                ->where('creado_en', '<', $conciliacion->desde_en)
                ->where('estado', EstadoPago::Aprobado->value)
                ->pluck('reserva_id');
            foreach ($previasRes as $ridPrev) {
                $reservasConPagoAprobado[(int) $ridPrev] = true;
            }
        }

        foreach ($pagosRango as $pago) {
            $resultado = $this->clasificarPago($pago, $acumuladoCuentaCents, $reservasConPagoAprobado);

            DB::table('conciliacion_detalles')->updateOrInsert(
                [
                    'conciliacion_id' => $conciliacionId,
                    'pago_id' => $pago->id,
                ],
                [
                    'importe' => ApiRespuesta::monto((string) $pago->monto),
                    'resultado' => $resultado->value,
                ],
            );
        }
    }

    /**
     * @param  array<int, int>  $acumuladoCuentaCents
     * @param  array<int, bool>  $reservasConPagoAprobado
     */
    private function clasificarPago(object $pago, array &$acumuladoCuentaCents, array &$reservasConPagoAprobado): ResultadoConciliacion
    {
        $pagoId = (int) $pago->id;
        $estado = EstadoPago::from((string) $pago->estado);

        if (in_array($estado, [EstadoPago::Creado, EstadoPago::Pendiente], true)) {
            return ResultadoConciliacion::Pendiente;
        }

        if (in_array($estado, [EstadoPago::Rechazado, EstadoPago::Anulado], true)) {
            $fueDiferencia = DB::table('conciliacion_detalles')
                ->where('pago_id', $pagoId)
                ->where('resultado', ResultadoConciliacion::Diferencia->value)
                ->exists();

            return $fueDiferencia ? ResultadoConciliacion::Diferencia : ResultadoConciliacion::Rechazado;
        }

        if ($estado === EstadoPago::Reembolsado) {
            return ResultadoConciliacion::Diferencia;
        }

        $yaMarcadoTardio = DB::table('conciliacion_detalles')
            ->where('pago_id', $pagoId)
            ->where('resultado', ResultadoConciliacion::Tardio->value)
            ->exists();
        if ($yaMarcadoTardio) {
            return ResultadoConciliacion::Tardio;
        }

        $intento = DB::table('intentos_pasarela')
            ->where('pago_id', $pagoId)
            ->orderByDesc('id')
            ->first();

        if ($intento !== null) {
            $intentoCents = (int) round((float) $intento->monto_solicitado * 100);
            $pagoCents = (int) round((float) $pago->monto * 100);
            if ($intentoCents !== $pagoCents || ($estado === EstadoPago::Aprobado && (string) $intento->estado !== 'aprobado')) {
                return ResultadoConciliacion::Diferencia;
            }
        }

        if ($pago->reserva_id !== null) {
            $reservaId = (int) $pago->reserva_id;
            $reserva = DB::table('reservas')->where('id', $reservaId)->first();
            if ($reserva !== null) {
                if (in_array((string) $reserva->estado, [EstadoReserva::Expirada->value, EstadoReserva::Cancelada->value], true) && $estado === EstadoPago::Aprobado) {
                    return ResultadoConciliacion::Tardio;
                }
                if ($reserva->retencion_expira_en !== null && $pago->verificado_en !== null) {
                    $verificado = CarbonImmutable::parse((string) $pago->verificado_en, 'UTC');
                    $expiracion = CarbonImmutable::parse((string) $reserva->retencion_expira_en, 'UTC');
                    if ($verificado->greaterThan($expiracion) && (string) $reserva->estado !== EstadoReserva::Confirmada->value) {
                        return ResultadoConciliacion::Tardio;
                    }
                }
            }

            if ($estado === EstadoPago::Aprobado) {
                if (isset($reservasConPagoAprobado[$reservaId])) {
                    return ResultadoConciliacion::Duplicado;
                }
                $reservasConPagoAprobado[$reservaId] = true;
            }

            return ResultadoConciliacion::Conciliado;
        }

        if ($pago->cuenta_id !== null && $estado === EstadoPago::Aprobado) {
            $cuentaId = (int) $pago->cuenta_id;
            $reembolsadoCents = (int) round((float) DB::table('reembolsos')
                ->where('pago_id', $pagoId)
                ->where('estado', EstadoReembolso::Confirmado->value)
                ->sum('monto') * 100);

            $netoPagoCents = max(0, (int) round((float) $pago->monto * 100) - $reembolsadoCents);
            $totales = $this->pagos->totalesCuenta($cuentaId);
            $obligacionCents = max(0, (int) round((float) $totales['total'] * 100) - (int) round((float) $totales['anticipo_aplicado'] * 100));

            $previo = $acumuladoCuentaCents[$cuentaId] ?? 0;
            $acumuladoCuentaCents[$cuentaId] = $previo + $netoPagoCents;

            if ($netoPagoCents > 0 && $acumuladoCuentaCents[$cuentaId] > $obligacionCents) {
                return $previo >= $obligacionCents ? ResultadoConciliacion::Duplicado : ResultadoConciliacion::Diferencia;
            }
        }

        return ResultadoConciliacion::Conciliado;
    }
}
