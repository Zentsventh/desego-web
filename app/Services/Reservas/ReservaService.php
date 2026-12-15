<?php

namespace App\Services\Reservas;

use App\Contracts\Desego\PagosContrato;
use App\Contracts\Desego\SalonContrato;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\ParametrosNegocio;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoBloqueoMesa;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoNotificacion;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoReembolso;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Casos de uso transaccionales del módulo M05 (Reservas y Mesas).
 */
class ReservaService
{
    private const ZONA_HORARIA = 'America/Lima';

    public function __construct(
        private DisponibilidadReservaService $disponibilidad,
        private ParametrosNegocio $parametros,
        private Auditoria $auditoria,
    ) {}

    /**
     * Registra una retención temporal de reserva y bloquea determinísticamente las mesas asignadas (RB-03).
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crearRetencion(array $datos, ?Actor $actor = null): array
    {
        $configuracion = $this->parametros->reservas();
        abort_unless((bool) ($configuracion['habilitadas'] ?? true), 409, 'El sistema de reservas se encuentra temporalmente deshabilitado.');

        $normalizados = $this->normalizarEntradaCreacion($datos, $actor);
        $personas = $normalizados['personas'];
        $inicioUtc = $normalizados['inicio_utc'];
        $duracionConsumo = $normalizados['duracion_minutos'] ?? $this->disponibilidad->duracionConsumo($personas);
        $limpiezaMinutos = $this->disponibilidad->margenLimpieza();
        $finConsumoUtc = $inicioUtc->addMinutes($duracionConsumo);
        $finBloqueoUtc = $finConsumoUtc->addMinutes($limpiezaMinutos);

        $this->disponibilidad->validarVentanaReserva($inicioUtc, $personas, $duracionConsumo);
        $this->validarLimitePorTelefono($normalizados['contacto_telefono'], $inicioUtc, $finConsumoUtc);

        $clienteId = $actor?->clienteId;

        $reservaId = DB::transaction(function () use (
            $normalizados,
            $personas,
            $inicioUtc,
            $finConsumoUtc,
            $finBloqueoUtc,
            $clienteId,
            $configuracion,
            $actor,
        ): int {
            $this->expirarRetencionesVencidasEnTransaccion();

            $idsPreferidos = $normalizados['mesa_ids'];
            if ($idsPreferidos !== null) {
                sort($idsPreferidos);
                $mesasBloqueadas = DB::table('mesas')
                    ->whereIn('id', $idsPreferidos)
                    ->where('estado', '<>', EstadoMesa::Inactiva->value)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'codigo', 'capacidad', 'sector', 'posicion_x', 'posicion_y', 'estado'])
                    ->all();

                if (count($mesasBloqueadas) !== count($idsPreferidos)) {
                    abort(409, 'Alguna de las mesas seleccionadas no está activa o disponible.');
                }
            } else {
                $mesasBloqueadas = DB::table('mesas')
                    ->where('estado', '<>', EstadoMesa::Inactiva->value)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id', 'codigo', 'capacidad', 'sector', 'posicion_x', 'posicion_y', 'estado'])
                    ->all();
            }

            $ocupadas = $this->disponibilidad->mapaMesasNoDisponibles($inicioUtc, $finBloqueoUtc);
            $mesasLibres = array_values(array_filter(
                $mesasBloqueadas,
                static fn (object $mesa): bool => ! isset($ocupadas[(int) $mesa->id]),
            ));

            if ($idsPreferidos !== null && count($mesasLibres) !== count($idsPreferidos)) {
                abort(409, 'La mesa seleccionada ya tiene una reserva o bloqueo vigente en ese intervalo.');
            }

            $mesasAsignadas = $this->disponibilidad->seleccionarCombinacion($personas, $mesasLibres, $idsPreferidos);
            if ($mesasAsignadas === []) {
                abort(409, 'No hay mesas disponibles con capacidad suficiente en el horario elegido.');
            }

            usort($mesasAsignadas, static fn (object $a, object $b): int => ((int) $a->id) <=> ((int) $b->id));

            $anticipoPorMesa = round((float) ($configuracion['anticipo_monto'] ?? 10.0), 2);
            $anticipoMonto = round($anticipoPorMesa * count($mesasAsignadas), 2);
            $anticipoRequerido = $anticipoMonto > 0 ? 1 : 0;
            $retencionMinutos = max(1, (int) ($configuracion['retencion_minutos'] ?? 10));
            $ahoraUtc = CarbonImmutable::now('UTC');
            $retencionExpiraEn = $ahoraUtc->addMinutes($retencionMinutos);

            $nuevoId = (int) DB::table('reservas')->insertGetId([
                'cliente_id' => $clienteId,
                'contacto_nombre' => $normalizados['contacto_nombre'],
                'contacto_telefono' => $normalizados['contacto_telefono'],
                'personas' => $personas,
                'inicio_en' => $inicioUtc,
                'fin_en' => $finConsumoUtc,
                'retencion_expira_en' => $retencionExpiraEn,
                'anticipo_requerido' => $anticipoRequerido,
                'estado' => EstadoReserva::Retenida->value,
                'creada_en' => $ahoraUtc,
            ]);

            foreach ($mesasAsignadas as $mesa) {
                DB::table('bloqueos_mesa')->insert([
                    'reserva_id' => $nuevoId,
                    'mesa_id' => (int) $mesa->id,
                    'inicio_en' => $inicioUtc,
                    'fin_en' => $finBloqueoUtc,
                    'estado' => EstadoBloqueoMesa::Retenido->value,
                ]);
            }

            $this->auditoria->registrar($actor?->usuarioId, 'reserva.retenida', 'reservas', $nuevoId, [
                'personas' => $personas,
                'mesa_ids' => array_map(static fn (object $m): int => (int) $m->id, $mesasAsignadas),
                'inicio_en' => $inicioUtc->toIso8601String(),
                'fin_en' => $finConsumoUtc->toIso8601String(),
                'anticipo_requerido' => $anticipoRequerido === 1,
                'anticipo_monto' => ApiRespuesta::monto($anticipoMonto),
            ]);

            return $nuevoId;
        }, 3);

        $detalle = $this->construirDetalle($reservaId);
        if (! $detalle['anticipo_requerido'] && ! empty($datos['confirmar_directo'])) {
            return $this->confirmarReserva($reservaId, $actor);
        }

        return $detalle;
    }

    /**
     * Confirma una reserva retenida verificando vigencia de la retención y pago aprobado cuando se exige anticipo.
     * Un pago tardío sobre una reserva vencida jamás reactiva la reserva (§49.6 / §56.2).
     *
     * @return array<string, mixed>
     */
    public function confirmarReserva(int $reservaId, ?Actor $actor = null): array
    {
        $resultado = DB::transaction(function () use ($reservaId, $actor): ?array {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

            if ($actor !== null && ! $actor->esPersonal()) {
                if ($reserva->cliente_id === null || (int) $reserva->cliente_id !== $actor->clienteId) {
                    abort(404, 'Reserva no encontrada.');
                }
            } elseif ($actor !== null) {
                abort_unless($actor->puede(Permiso::ReservaCrear), 403, 'No tienes permiso para confirmar reservas.');
            }

            $estadoActual = EstadoReserva::from((string) $reserva->estado);

            if ($estadoActual === EstadoReserva::Confirmada) {
                return $this->construirDetalle($reservaId);
            }

            if ($estadoActual === EstadoReserva::Expirada) {
                return null;
            }

            if (! $estadoActual->puedePasarA(EstadoReserva::Confirmada)) {
                abort(409, 'La reserva no puede confirmarse desde su estado actual.');
            }

            $ahoraUtc = CarbonImmutable::now('UTC');
            $retencionVencida = $reserva->retencion_expira_en !== null
                && CarbonImmutable::parse((string) $reserva->retencion_expira_en, 'UTC')->lessThanOrEqualTo($ahoraUtc);

            if ($retencionVencida) {
                DB::table('reservas')->where('id', $reservaId)->update([
                    'estado' => EstadoReserva::Expirada->value,
                ]);
                DB::table('bloqueos_mesa')
                    ->where('reserva_id', $reservaId)
                    ->where('estado', EstadoBloqueoMesa::Retenido->value)
                    ->update(['estado' => EstadoBloqueoMesa::Expirado->value]);

                $this->auditoria->registrar($actor?->usuarioId, 'reserva.expirada_en_confirmacion', 'reservas', $reservaId, [
                    'retencion_expira_en' => (string) $reserva->retencion_expira_en,
                ]);

                return null;
            }

            $bloqueos = DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->where('estado', EstadoBloqueoMesa::Retenido->value)
                ->orderBy('mesa_id')
                ->lockForUpdate()
                ->get(['id', 'mesa_id', 'inicio_en', 'fin_en']);

            abort_if($bloqueos->isEmpty(), 409, 'La reserva no posee bloqueos de mesa vigentes para confirmar.');

            $mesaIds = $bloqueos->pluck('mesa_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all();
            sort($mesaIds);
            DB::table('mesas')->whereIn('id', $mesaIds)->orderBy('id')->lockForUpdate()->get(['id']);

            foreach ($bloqueos as $bloqueo) {
                $conflicto = DB::table('bloqueos_mesa as b')
                    ->join('reservas as r', 'r.id', '=', 'b.reserva_id')
                    ->where('b.mesa_id', (int) $bloqueo->mesa_id)
                    ->where('b.reserva_id', '<>', $reservaId)
                    ->where('b.estado', EstadoBloqueoMesa::Confirmado->value)
                    ->whereIn('r.estado', [EstadoReserva::Confirmada->value, EstadoReserva::Atendida->value])
                    ->where('b.inicio_en', '<', $bloqueo->fin_en)
                    ->where('b.fin_en', '>', $bloqueo->inicio_en)
                    ->exists();

                if ($conflicto) {
                    abort(409, 'Una de las mesas bloqueadas presenta un conflicto con otra reserva confirmada.');
                }
            }

            if ((int) $reserva->anticipo_requerido === 1) {
                $tienePagoAprobado = DB::table('pagos')
                    ->where('reserva_id', $reservaId)
                    ->where('estado', EstadoPago::Aprobado->value)
                    ->exists();

                abort_unless($tienePagoAprobado, 409, 'El anticipo requerido aún no cuenta con un pago aprobado.');
            }

            DB::table('reservas')->where('id', $reservaId)->update([
                'estado' => EstadoReserva::Confirmada->value,
            ]);

            DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->where('estado', EstadoBloqueoMesa::Retenido->value)
                ->update(['estado' => EstadoBloqueoMesa::Confirmado->value]);

            $this->encolarNotificacion(
                clienteId: $reserva->cliente_id !== null ? (int) $reserva->cliente_id : null,
                reservaId: $reservaId,
                tipo: 'reserva.confirmada',
                destinatario: (string) $reserva->contacto_telefono,
                ahoraUtc: $ahoraUtc,
            );

            $this->auditoria->registrar($actor?->usuarioId, 'reserva.confirmada', 'reservas', $reservaId, [
                'mesa_ids' => $mesaIds,
                'anticipo_requerido' => (int) $reserva->anticipo_requerido === 1,
            ]);

            return $this->construirDetalle($reservaId);
        }, 3);

        if ($resultado === null) {
            abort(409, 'La retención de la reserva ha vencido y no puede reactivarse con un pago tardío.');
        }

        return $resultado;
    }

    /**
     * Expira todas las reservas en estado `retenida` cuyo `retencion_expira_en` ya venció.
     */
    public function expirarRetencionesVencidas(): int
    {
        return DB::transaction(fn (): int => $this->expirarRetencionesVencidasEnTransaccion(), 3);
    }

    /**
     * Sienta al cliente de una reserva confirmada abriendo sesión de consumo y aplicando anticipos aprobados.
     *
     * @return array<string, mixed>
     */
    public function sentarReserva(int $reservaId, ?int $mesaId, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::MesaAtender), 403, 'No tienes permiso para atender mesas y sentar reservas.');

        return DB::transaction(function () use ($reservaId, $mesaId, $actor): array {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

            $estadoActual = EstadoReserva::from((string) $reserva->estado);
            abort_unless(
                $estadoActual->puedePasarA(EstadoReserva::Atendida),
                409,
                'Solo se puede sentar una reserva en estado confirmada.',
            );

            $bloqueadasIds = DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->where('estado', EstadoBloqueoMesa::Confirmado->value)
                ->orderBy('mesa_id')
                ->pluck('mesa_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $mesaElegidaId = $mesaId ?? ($bloqueadasIds[0] ?? null);
            abort_unless($mesaElegidaId !== null, 422, 'Debes indicar la mesa donde se sentará la reserva.');

            $mesa = DB::table('mesas')->where('id', $mesaElegidaId)->lockForUpdate()->first();
            abort_unless($mesa !== null && $mesa->estado !== EstadoMesa::Inactiva->value, 404, 'La mesa seleccionada no está activa.');

            if ($bloqueadasIds !== [] && ! in_array($mesaElegidaId, $bloqueadasIds, true)) {
                DB::table('bloqueos_mesa')
                    ->where('reserva_id', $reservaId)
                    ->whereIn('estado', [EstadoBloqueoMesa::Retenido->value, EstadoBloqueoMesa::Confirmado->value])
                    ->update(['estado' => EstadoBloqueoMesa::Liberado->value]);
            }

            $apertura = $this->salon()->abrirSesionMesa($mesaElegidaId, $actor, $reservaId);
            $cuentaId = (int) $apertura['cuenta_id'];

            if ($reserva->cliente_id !== null) {
                DB::table('cuentas')
                    ->where('id', $cuentaId)
                    ->whereNull('cliente_id')
                    ->update(['cliente_id' => (int) $reserva->cliente_id]);
            }

            $tienePagosAprobados = DB::table('pagos')
                ->where('reserva_id', $reservaId)
                ->where('estado', EstadoPago::Aprobado->value)
                ->exists();

            $anticipoAplicado = $tienePagosAprobados
                ? $this->pagos()->aplicarAnticipo($reservaId, $cuentaId)
                : '0.00';

            DB::table('reservas')->where('id', $reservaId)->update([
                'estado' => EstadoReserva::Atendida->value,
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'reserva.atendida', 'reservas', $reservaId, [
                'mesa_id' => $mesaElegidaId,
                'sesion_id' => (int) $apertura['sesion_id'],
                'ocupacion_id' => (int) $apertura['ocupacion_id'],
                'cuenta_id' => $cuentaId,
                'anticipo_aplicado' => ApiRespuesta::monto($anticipoAplicado),
            ]);

            return [
                ...$this->construirDetalle($reservaId),
                'sesion_id' => (int) $apertura['sesion_id'],
                'ocupacion_id' => (int) $apertura['ocupacion_id'],
                'cuenta_id' => $cuentaId,
                'anticipo_aplicado' => ApiRespuesta::monto($anticipoAplicado),
                'message' => 'Reserva atendida y vinculada a la sesión de consumo.',
            ];
        }, 3);
    }

    /**
     * Marca como `finalizada` una reserva en estado `atendida` y libera sus bloqueos de mesa.
     *
     * @return array<string, mixed>
     */
    public function finalizarReserva(int $reservaId, Actor $actor): array
    {
        abort_unless(
            $actor->esPersonal() && ($actor->puede(Permiso::MesaAtender) || $actor->puede(Permiso::ReservaCancelar)),
            403,
            'No tienes permiso para finalizar reservas.',
        );

        return DB::transaction(function () use ($reservaId, $actor): array {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

            $estadoActual = EstadoReserva::from((string) $reserva->estado);
            if ($estadoActual === EstadoReserva::Finalizada) {
                return $this->construirDetalle($reservaId);
            }

            abort_unless(
                $estadoActual->puedePasarA(EstadoReserva::Finalizada),
                409,
                'Solo se puede finalizar una reserva que esté siendo atendida.',
            );

            DB::table('reservas')->where('id', $reservaId)->update([
                'estado' => EstadoReserva::Finalizada->value,
            ]);

            DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->whereIn('estado', [EstadoBloqueoMesa::Retenido->value, EstadoBloqueoMesa::Confirmado->value])
                ->update(['estado' => EstadoBloqueoMesa::Liberado->value]);

            $this->auditoria->registrar($actor->usuarioId, 'reserva.finalizada', 'reservas', $reservaId, []);

            return [
                ...$this->construirDetalle($reservaId),
                'message' => 'Reserva finalizada correctamente.',
            ];
        }, 3);
    }

    /**
     * Cancela una reserva respetando titularidad para clientes, permiso RBAC, plazo límite y liberación de bloqueos.
     *
     * @return array<string, mixed>
     */
    public function registrarInasistencia(int $reservaId, Actor $actor): array
    {
        abort_unless($actor->esPersonal() && $actor->puede(Permiso::ReservaCancelar), 403);

        return DB::transaction(function () use ($reservaId, $actor): array {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 404, 'Reserva no encontrada.');
            abort_unless($reserva->estado === EstadoReserva::Confirmada->value, 409, 'Solo se puede registrar la inasistencia de una reserva confirmada.');
            $limite = CarbonImmutable::parse((string) $reserva->inicio_en, 'UTC')->addMinutes(max(0, (int) $this->parametros->reservas()['tolerancia_minutos']));
            abort_if(CarbonImmutable::now('UTC')->lessThan($limite), 409, 'La tolerancia de llegada aún no ha terminado.');

            DB::table('reservas')->where('id', $reservaId)->update(['estado' => EstadoReserva::Expirada->value]);
            DB::table('bloqueos_mesa')->where('reserva_id', $reservaId)
                ->whereIn('estado', [EstadoBloqueoMesa::Confirmado->value, EstadoBloqueoMesa::Retenido->value])
                ->update(['estado' => EstadoBloqueoMesa::Expirado->value]);
            $this->auditoria->registrar($actor->usuarioId, 'reserva.expirada', 'reservas', $reservaId, ['motivo' => 'no_show']);

            return [...$this->construirDetalle($reservaId), 'message' => 'Inasistencia registrada y mesas liberadas.'];
        }, 3);
    }

    public function cancelarReserva(int $reservaId, ?Actor $actor, ?string $motivo = null): array
    {
        if ($actor !== null) {
            abort_unless($actor->puede(Permiso::ReservaCancelar), 403, 'No tienes permiso para cancelar reservas.');
        }

        $configuracion = $this->parametros->reservas();
        $plazoHoras = max(0, (int) ($configuracion['plazo_cancelacion_horas'] ?? 2));

        return DB::transaction(function () use ($reservaId, $actor, $motivo, $plazoHoras): array {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

            $esPersonal = $actor !== null && $actor->esPersonal();
            if ($actor !== null && ! $esPersonal) {
                if ($reserva->cliente_id === null || (int) $reserva->cliente_id !== $actor->clienteId) {
                    abort(404, 'Reserva no encontrada.');
                }
            }

            $estadoActual = EstadoReserva::from((string) $reserva->estado);
            if ($estadoActual === EstadoReserva::Cancelada) {
                return $this->construirDetalle($reservaId);
            }

            abort_unless(
                $estadoActual->puedePasarA(EstadoReserva::Cancelada),
                409,
                'La reserva no puede cancelarse desde su estado actual.',
            );

            $ahoraUtc = CarbonImmutable::now('UTC');
            if (! $esPersonal && $estadoActual === EstadoReserva::Confirmada && $plazoHoras > 0) {
                $inicioUtc = CarbonImmutable::parse((string) $reserva->inicio_en, 'UTC');
                if ($ahoraUtc->greaterThan($inicioUtc->subHours($plazoHoras))) {
                    abort(409, "Solo es posible cancelar hasta {$plazoHoras} horas antes de la hora reservada.");
                }
            }

            DB::table('reservas')->where('id', $reservaId)->update([
                'estado' => EstadoReserva::Cancelada->value,
            ]);

            DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->whereIn('estado', [EstadoBloqueoMesa::Retenido->value, EstadoBloqueoMesa::Confirmado->value])
                ->update(['estado' => EstadoBloqueoMesa::Liberado->value]);

            $this->encolarNotificacion(
                clienteId: $reserva->cliente_id !== null ? (int) $reserva->cliente_id : null,
                reservaId: $reservaId,
                tipo: 'reserva.cancelada',
                destinatario: (string) $reserva->contacto_telefono,
                ahoraUtc: $ahoraUtc,
            );

            $this->auditoria->registrar($actor?->usuarioId, 'reserva.cancelada', 'reservas', $reservaId, [
                'motivo' => $motivo !== null && trim($motivo) !== '' ? mb_substr(trim($motivo), 0, 240) : 'Cancelación solicitada',
                'por_personal' => $esPersonal,
            ]);

            return [
                ...$this->construirDetalle($reservaId),
                'message' => 'Reserva cancelada y mesas liberadas correctamente.',
            ];
        }, 3);
    }

    /**
     * Reprograma fecha/hora, cantidad de personas o asignación de mesas de una reserva activa.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function reprogramarReserva(int $reservaId, array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::ReservaCancelar), 403, 'No tienes permiso para reprogramar reservas.');

        $configuracion = $this->parametros->reservas();
        $plazoHoras = max(0, (int) ($configuracion['plazo_cancelacion_horas'] ?? 2));

        return DB::transaction(function () use ($reservaId, $datos, $actor, $plazoHoras): array {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

            $esPersonal = $actor->esPersonal();
            if (! $esPersonal) {
                if ($reserva->cliente_id === null || (int) $reserva->cliente_id !== $actor->clienteId) {
                    abort(404, 'Reserva no encontrada.');
                }
                if ($plazoHoras > 0) {
                    $inicioActualUtc = CarbonImmutable::parse((string) $reserva->inicio_en, 'UTC');
                    if (CarbonImmutable::now('UTC')->greaterThan($inicioActualUtc->subHours($plazoHoras))) {
                        abort(409, "Solo puedes reprogramar hasta {$plazoHoras} horas antes de la reserva.");
                    }
                }
            }

            $estadoActual = EstadoReserva::from((string) $reserva->estado);
            abort_unless(
                in_array($estadoActual, [EstadoReserva::Retenida, EstadoReserva::Confirmada], true),
                409,
                'Solo se pueden reprogramar reservas retenidas o confirmadas.',
            );

            if ($estadoActual === EstadoReserva::Retenida && $reserva->retencion_expira_en !== null) {
                $expiraUtc = CarbonImmutable::parse((string) $reserva->retencion_expira_en, 'UTC');
                abort_if(CarbonImmutable::now('UTC')->greaterThanOrEqualTo($expiraUtc), 409, 'La retención de la reserva ya expiró.');
            }

            $personas = isset($datos['personas']) || isset($datos['people']) || isset($datos['guest_count'])
                ? max(1, min(40, (int) ($datos['personas'] ?? $datos['people'] ?? $datos['guest_count'])))
                : (int) $reserva->personas;

            $nuevoInicioUtc = $this->extraerInicioUtcOpcional($datos)
                ?? CarbonImmutable::parse((string) $reserva->inicio_en, 'UTC');

            $duracionConsumo = isset($datos['duration_minutes'])
                ? max(30, min(360, (int) $datos['duration_minutes']))
                : $this->disponibilidad->duracionConsumo($personas);

            $cambioHorarioOPersonas = ! $nuevoInicioUtc->equalTo(CarbonImmutable::parse((string) $reserva->inicio_en, 'UTC'))
                || $personas !== (int) $reserva->personas
                || isset($datos['duration_minutes']);
            if ($cambioHorarioOPersonas) {
                $this->disponibilidad->validarVentanaReserva($nuevoInicioUtc, $personas, $duracionConsumo);
            }

            $nuevoFinConsumoUtc = $nuevoInicioUtc->addMinutes($duracionConsumo);
            $nuevoFinBloqueoUtc = $nuevoFinConsumoUtc->addMinutes($this->disponibilidad->margenLimpieza());

            $idsPreferidos = $this->extraerMesaIds($datos);
            $mesasCandidatas = DB::table('mesas')
                ->when($idsPreferidos !== null, static fn ($consulta) => $consulta->whereIn('id', $idsPreferidos))
                ->where('estado', '<>', EstadoMesa::Inactiva->value)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'codigo', 'capacidad', 'sector', 'posicion_x', 'posicion_y', 'estado'])
                ->all();

            if ($idsPreferidos !== null && count($mesasCandidatas) !== count($idsPreferidos)) {
                abort(409, 'Alguna de las mesas solicitadas no está activa.');
            }

            $ocupadas = $this->disponibilidad->mapaMesasNoDisponibles($nuevoInicioUtc, $nuevoFinBloqueoUtc, $reservaId);
            $mesasLibres = array_values(array_filter(
                $mesasCandidatas,
                static fn (object $mesa): bool => ! isset($ocupadas[(int) $mesa->id]),
            ));

            if ($idsPreferidos !== null && count($mesasLibres) !== count($idsPreferidos)) {
                abort(409, 'Las mesas elegidas no están disponibles para el nuevo horario.');
            }

            $mesasAsignadas = $this->disponibilidad->seleccionarCombinacion($personas, $mesasLibres, $idsPreferidos);
            if ($mesasAsignadas === []) {
                abort(409, 'No hay capacidad disponible para reprogramar en ese horario.');
            }

            $contactoNombre = isset($datos['contacto_nombre']) || isset($datos['customer_name'])
                ? trim((string) ($datos['contacto_nombre'] ?? $datos['customer_name']))
                : (string) $reserva->contacto_nombre;
            $contactoTelefono = isset($datos['contacto_telefono']) || isset($datos['phone'])
                ? trim((string) ($datos['contacto_telefono'] ?? $datos['phone']))
                : (string) $reserva->contacto_telefono;

            DB::table('reservas')->where('id', $reservaId)->update([
                'contacto_nombre' => $contactoNombre !== '' ? $contactoNombre : $reserva->contacto_nombre,
                'contacto_telefono' => $contactoTelefono !== '' ? $contactoTelefono : $reserva->contacto_telefono,
                'personas' => $personas,
                'inicio_en' => $nuevoInicioUtc,
                'fin_en' => $nuevoFinConsumoUtc,
            ]);

            DB::table('bloqueos_mesa')
                ->where('reserva_id', $reservaId)
                ->whereIn('estado', [EstadoBloqueoMesa::Retenido->value, EstadoBloqueoMesa::Confirmado->value])
                ->update(['estado' => EstadoBloqueoMesa::Liberado->value]);

            $estadoBloqueoNuevo = $estadoActual === EstadoReserva::Confirmada
                ? EstadoBloqueoMesa::Confirmado->value
                : EstadoBloqueoMesa::Retenido->value;

            foreach ($mesasAsignadas as $mesa) {
                DB::table('bloqueos_mesa')->insert([
                    'reserva_id' => $reservaId,
                    'mesa_id' => (int) $mesa->id,
                    'inicio_en' => $nuevoInicioUtc,
                    'fin_en' => $nuevoFinBloqueoUtc,
                    'estado' => $estadoBloqueoNuevo,
                ]);
            }

            $this->auditoria->registrar($actor->usuarioId, 'reserva.reprogramada', 'reservas', $reservaId, [
                'inicio_en' => $nuevoInicioUtc->toIso8601String(),
                'fin_en' => $nuevoFinConsumoUtc->toIso8601String(),
                'personas' => $personas,
                'mesa_ids' => array_map(static fn (object $m): int => (int) $m->id, $mesasAsignadas),
            ]);

            return [
                ...$this->construirDetalle($reservaId),
                'message' => 'Reserva reprogramada correctamente.',
            ];
        }, 3);
    }

    /**
     * Solicita el reembolso de los pagos aprobados asociados a una reserva mediante `PagosContrato::reembolsar`.
     *
     * @return array<string, mixed>
     */
    public function solicitarReembolso(int $reservaId, string $motivo, Actor $actor): array
    {
        abort_unless(
            $actor->esPersonal() && ($actor->puede(Permiso::CajaConciliar) || $actor->puede(Permiso::CajaCobrar)),
            403,
            'No tienes permiso para gestionar reembolsos de reservas.',
        );

        $motivoLimpio = trim($motivo);
        if ($motivoLimpio === '') {
            throw ValidationException::withMessages([
                'motivo' => ['Debes indicar el motivo del reembolso.'],
            ]);
        }

        $reserva = DB::table('reservas')->where('id', $reservaId)->first();
        abort_unless($reserva !== null, 404, 'Reserva no encontrada.');

        $pagosAprobados = DB::table('pagos')
            ->where('reserva_id', $reservaId)
            ->where('estado', EstadoPago::Aprobado->value)
            ->orderBy('id')
            ->get(['id', 'monto']);

        abort_if($pagosAprobados->isEmpty(), 409, 'La reserva no registra pagos aprobados pendientes de reembolso.');

        $reembolsosProcesados = [];
        $totalReembolsado = 0.0;

        foreach ($pagosAprobados as $pago) {
            $yaReembolsado = (float) DB::table('reembolsos')
                ->where('pago_id', $pago->id)
                ->where('estado', '<>', EstadoReembolso::Rechazado->value)
                ->sum('monto');

            $disponible = round(((float) $pago->monto) - $yaReembolsado, 2);
            if ($disponible <= 0) {
                continue;
            }

            $resultado = $this->pagos()->reembolsar(
                (int) $pago->id,
                ApiRespuesta::monto($disponible),
                $motivoLimpio,
                $actor,
            );
            $reembolsosProcesados[] = $resultado;
            $totalReembolsado += (float) ($resultado['monto'] ?? $disponible);
        }

        abort_if($reembolsosProcesados === [], 409, 'El anticipo de esta reserva ya fue reembolsado en su totalidad.');

        $this->auditoria->registrar($actor->usuarioId, 'reserva.reembolso_solicitado', 'reservas', $reservaId, [
            'motivo' => mb_substr($motivoLimpio, 0, 240),
            'monto_total' => ApiRespuesta::monto($totalReembolsado),
        ]);

        return [
            'ok' => true,
            'reserva_id' => $reservaId,
            'monto_reembolsado' => ApiRespuesta::monto($totalReembolsado),
            'reembolsos' => $reembolsosProcesados,
            'message' => 'Reembolso procesado por S/ '.ApiRespuesta::monto($totalReembolsado).'.',
        ];
    }

    /**
     * Lista reservas para el panel administrativo con proyección sin N+1.
     *
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    public function listarParaAdmin(array $filtros = []): array
    {
        $this->expirarRetencionesVencidas();

        $consulta = DB::table('reservas as r')
            ->leftJoin('clientes as c', 'c.id', '=', 'r.cliente_id')
            ->select([
                'r.id',
                'r.cliente_id',
                'r.contacto_nombre',
                'r.contacto_telefono',
                'r.personas',
                'r.inicio_en',
                'r.fin_en',
                'r.retencion_expira_en',
                'r.anticipo_requerido',
                'r.estado',
                'r.creada_en',
                'c.correo as cliente_correo',
            ]);

        $fecha = trim((string) ($filtros['fecha'] ?? $filtros['date'] ?? ''));
        if ($fecha !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1) {
            $desdeUtc = CarbonImmutable::createFromFormat('!Y-m-d', $fecha, self::ZONA_HORARIA)->utc();
            $hastaUtc = $desdeUtc->addDay()->subMicrosecond();
            $consulta->whereBetween('r.inicio_en', [$desdeUtc, $hastaUtc]);
        }

        $estado = trim((string) ($filtros['estado'] ?? $filtros['status'] ?? ''));
        if ($estado !== '' && in_array($estado, EstadoReserva::valores(), true)) {
            $consulta->where('r.estado', $estado);
        }

        $busqueda = trim((string) ($filtros['buscar'] ?? $filtros['search'] ?? ''));
        if ($busqueda !== '') {
            $idPorCodigo = self::extraerIdDesdeCodigo($busqueda);
            $consulta->where(static function ($anidada) use ($busqueda, $idPorCodigo): void {
                $anidada->where('r.contacto_nombre', 'LIKE', "%{$busqueda}%")
                    ->orWhere('r.contacto_telefono', 'LIKE', "%{$busqueda}%");
                if ($idPorCodigo !== null) {
                    $anidada->orWhere('r.id', $idPorCodigo);
                }
            });
        }

        $filas = $consulta->orderByDesc('r.inicio_en')->limit(100)->get()->all();

        return $this->hidratarColeccionReservas($filas);
    }

    /**
     * Eventos de reservas para la vista de calendario semanal administrativo.
     *
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    public function calendarioParaAdmin(array $filtros): array
    {
        $this->expirarRetencionesVencidas();

        $hoyLima = CarbonImmutable::now(self::ZONA_HORARIA);
        $desdeTexto = trim((string) ($filtros['desde'] ?? $filtros['from'] ?? $hoyLima->startOfWeek()->toDateString()));
        $hastaTexto = trim((string) ($filtros['hasta'] ?? $filtros['to'] ?? $hoyLima->endOfWeek()->toDateString()));

        Validator::make(
            ['from' => $desdeTexto, 'to' => $hastaTexto],
            [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ],
        )->validate();

        $desdeUtc = CarbonImmutable::createFromFormat('!Y-m-d', $desdeTexto, self::ZONA_HORARIA)->utc();
        $hastaUtc = CarbonImmutable::createFromFormat('!Y-m-d', $hastaTexto, self::ZONA_HORARIA)->endOfDay()->utc();

        $filas = DB::table('reservas as r')
            ->leftJoin('clientes as c', 'c.id', '=', 'r.cliente_id')
            ->whereBetween('r.inicio_en', [$desdeUtc, $hastaUtc])
            ->whereNotIn('r.estado', [EstadoReserva::Cancelada->value, EstadoReserva::Expirada->value])
            ->orderBy('r.inicio_en')
            ->get([
                'r.id',
                'r.cliente_id',
                'r.contacto_nombre',
                'r.contacto_telefono',
                'r.personas',
                'r.inicio_en',
                'r.fin_en',
                'r.retencion_expira_en',
                'r.anticipo_requerido',
                'r.estado',
                'r.creada_en',
                'c.correo as cliente_correo',
            ])
            ->all();

        return $this->hidratarColeccionReservas($filas);
    }

    /**
     * Lista reservas paginadas para `/api/v1/reservas` respetando titularidad o `Permiso::ReservaVer`.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{items: list<array<string, mixed>>, hay_mas: bool}
     */
    public function listarParaActor(Actor $actor, int $pagina = 1, int $porPagina = 20, array $filtros = []): array
    {
        $this->expirarRetencionesVencidas();

        $pagina = max(1, $pagina);
        $porPagina = max(1, min(50, $porPagina));

        $consulta = DB::table('reservas as r')
            ->leftJoin('clientes as c', 'c.id', '=', 'r.cliente_id')
            ->select([
                'r.id',
                'r.cliente_id',
                'r.contacto_nombre',
                'r.contacto_telefono',
                'r.personas',
                'r.inicio_en',
                'r.fin_en',
                'r.retencion_expira_en',
                'r.anticipo_requerido',
                'r.estado',
                'r.creada_en',
                'c.correo as cliente_correo',
            ]);

        if ($actor->esPersonal() && $actor->puede(Permiso::ReservaVer)) {
            $estado = trim((string) ($filtros['estado'] ?? ''));
            if ($estado !== '' && in_array($estado, EstadoReserva::valores(), true)) {
                $consulta->where('r.estado', $estado);
            }
        } elseif ($actor->clienteId !== null) {
            $consulta->where('r.cliente_id', $actor->clienteId);
        } else {
            abort(403, 'No tienes permiso para consultar reservas.');
        }

        $filas = $consulta
            ->orderByDesc('r.inicio_en')
            ->orderByDesc('r.id')
            ->offset(($pagina - 1) * $porPagina)
            ->limit($porPagina + 1)
            ->get()
            ->all();

        $hayMas = count($filas) > $porPagina;
        if ($hayMas) {
            array_pop($filas);
        }

        $hidratadas = $this->hidratarColeccionReservas($filas);

        return [
            'items' => array_map(fn (array $item): array => $this->formatearParaApiV1($item), $hidratadas),
            'hay_mas' => $hayMas,
        ];
    }

    /**
     * Obtiene el detalle completo de una reserva verificando titularidad o `Permiso::ReservaVer`.
     *
     * @return array<string, mixed>
     */
    public function obtenerDetalle(int $reservaId, ?Actor $actor = null): array
    {
        $this->expirarRetencionesVencidas();

        $fila = DB::table('reservas')->where('id', $reservaId)->first(['id', 'cliente_id']);
        abort_unless($fila !== null, 404, 'Reserva no encontrada.');

        if ($actor !== null) {
            if ($actor->esPersonal()) {
                abort_unless(
                    $actor->puede(Permiso::ReservaVer) || $actor->puede(Permiso::MesaAtender),
                    403,
                    'No tienes permiso para consultar el detalle de reservas.',
                );
            } else {
                if ($fila->cliente_id === null || (int) $fila->cliente_id !== $actor->clienteId) {
                    abort(404, 'Reserva no encontrada.');
                }
            }
        }

        return $this->construirDetalle($reservaId);
    }

    /**
     * Proyecta el detalle interno al formato canónico `/api/v1` (IDs string, importes decimales `"0.00"`).
     *
     * @param  array<string, mixed>  $detalle
     * @return array<string, mixed>
     */
    public function formatearParaApiV1(array $detalle): array
    {
        $mesas = array_map(static fn (array $mesa): array => [
            'id' => (string) ApiRespuesta::id($mesa['id']),
            'codigo' => $mesa['codigo'],
            'etiqueta' => $mesa['label'],
            'sector' => $mesa['sector'],
            'capacidad' => $mesa['capacity'],
            'estado_bloqueo' => $mesa['bloqueo_estado'],
        ], $detalle['tables']);

        return [
            'id' => (string) ApiRespuesta::id($detalle['id']),
            'codigo' => $detalle['codigo'],
            'cliente_id' => ApiRespuesta::id($detalle['cliente_id']),
            'contacto_nombre' => $detalle['contacto_nombre'],
            'contacto_telefono' => $detalle['contacto_telefono'],
            'personas' => $detalle['personas'],
            'inicio_en' => $detalle['inicio_en'],
            'fin_en' => $detalle['fin_en'],
            'duracion_minutos' => $detalle['duration_minutes'],
            'retencion_expira_en' => $detalle['retencion_expira_en'],
            'limite_llegada_en' => $detalle['arrival_deadline'],
            'anticipo_requerido' => $detalle['anticipo_requerido'],
            'anticipo_monto' => ApiRespuesta::monto($detalle['advance_amount']),
            'anticipo_pagado' => ApiRespuesta::monto($detalle['anticipo_pagado']),
            'anticipo_aplicado' => ApiRespuesta::monto($detalle['applied_credit_amount']),
            'moneda' => 'PEN',
            'estado' => $detalle['estado'],
            'creada_en' => $detalle['creada_en'],
            'mesas' => $mesas,
        ];
    }

    public static function formatearCodigo(int $reservaId): string
    {
        return 'RES-'.str_pad((string) $reservaId, 6, '0', STR_PAD_LEFT);
    }

    public static function extraerIdDesdeCodigo(string|int $codigo): ?int
    {
        if (is_int($codigo)) {
            return $codigo > 0 ? $codigo : null;
        }

        $limpio = trim($codigo);
        if (ctype_digit($limpio)) {
            $entero = (int) $limpio;

            return $entero > 0 ? $entero : null;
        }

        if (preg_match('/^RES-0*(\d+)$/i', $limpio, $coincidencias) === 1) {
            $entero = (int) $coincidencias[1];

            return $entero > 0 ? $entero : null;
        }

        return null;
    }

    private function expirarRetencionesVencidasEnTransaccion(): int
    {
        $ahoraUtc = CarbonImmutable::now('UTC');
        $vencidasIds = DB::table('reservas')
            ->where('estado', EstadoReserva::Retenida->value)
            ->whereNotNull('retencion_expira_en')
            ->where('retencion_expira_en', '<=', $ahoraUtc)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($vencidasIds !== []) {
            DB::table('reservas')
                ->whereIn('id', $vencidasIds)
                ->update(['estado' => EstadoReserva::Expirada->value]);

            DB::table('bloqueos_mesa')
                ->whereIn('reserva_id', $vencidasIds)
                ->where('estado', EstadoBloqueoMesa::Retenido->value)
                ->update(['estado' => EstadoBloqueoMesa::Expirado->value]);

            foreach ($vencidasIds as $id) {
                $this->auditoria->registrar(null, 'reserva.expirada', 'reservas', $id, ['motivo' => 'retencion_vencida']);
            }
        }

        $toleranciaMinutos = max(0, (int) ($this->parametros->reservas()['tolerancia_minutos'] ?? 15));
        $corteNoShowUtc = $ahoraUtc->subMinutes($toleranciaMinutos);
        $noShowIds = DB::table('reservas')
            ->where('estado', EstadoReserva::Confirmada->value)
            ->where('inicio_en', '<=', $corteNoShowUtc)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($noShowIds !== []) {
            DB::table('reservas')
                ->whereIn('id', $noShowIds)
                ->update(['estado' => EstadoReserva::Expirada->value]);

            DB::table('bloqueos_mesa')
                ->whereIn('reserva_id', $noShowIds)
                ->whereIn('estado', [EstadoBloqueoMesa::Confirmado->value, EstadoBloqueoMesa::Retenido->value])
                ->update(['estado' => EstadoBloqueoMesa::Expirado->value]);

            foreach ($noShowIds as $id) {
                $this->auditoria->registrar(null, 'reserva.expirada', 'reservas', $id, ['motivo' => 'no_show']);
            }
        }

        return count($vencidasIds) + count($noShowIds);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{
     *     contacto_nombre: string,
     *     contacto_telefono: string,
     *     correo: ?string,
     *     personas: int,
     *     inicio_utc: CarbonImmutable,
     *     duracion_minutos: ?int,
     *     mesa_ids: ?list<int>
     * }
     */
    private function normalizarEntradaCreacion(array $datos, ?Actor $actor): array
    {
        $nombreDefecto = $actor !== null && ! $actor->esPersonal() ? $actor->nombre : '';
        $telefonoDefecto = '';
        if ($actor?->clienteId !== null) {
            $telefonoDefecto = (string) (DB::table('clientes')->where('id', $actor->clienteId)->value('telefono') ?? '');
        }

        $contactoNombre = trim((string) ($datos['contacto_nombre'] ?? $datos['nombre_contacto'] ?? $datos['customer_name'] ?? $datos['nombre'] ?? $nombreDefecto));
        $contactoTelefono = trim((string) ($datos['contacto_telefono'] ?? $datos['telefono_contacto'] ?? $datos['phone'] ?? $datos['telefono'] ?? $telefonoDefecto));
        $correoCrudo = trim((string) ($datos['correo'] ?? $datos['email'] ?? ''));
        $personasRaw = $datos['personas'] ?? $datos['people'] ?? $datos['guest_count'] ?? null;

        Validator::make(
            [
                'contacto_nombre' => $contactoNombre,
                'contacto_telefono' => $contactoTelefono,
                'correo' => $correoCrudo !== '' ? $correoCrudo : null,
                'personas' => $personasRaw,
            ],
            [
                'contacto_nombre' => ['required', 'string', 'min:2', 'max:160'],
                'contacto_telefono' => ['required', 'string', 'min:6', 'max:30'],
                'correo' => ['nullable', 'email', 'max:254'],
                'personas' => ['required', 'integer', 'min:1', 'max:40'],
            ],
        )->validate();

        $inicioUtc = $this->extraerInicioUtcOpcional($datos);
        if ($inicioUtc === null) {
            throw ValidationException::withMessages([
                'inicio_en' => ['Debes especificar la fecha y hora de inicio de la reserva.'],
            ]);
        }

        $duracionPersonalizada = isset($datos['duration_minutes']) || isset($datos['duracion_minutos'])
            ? max(30, min(360, (int) ($datos['duracion_minutos'] ?? $datos['duration_minutes'])))
            : null;

        return [
            'contacto_nombre' => $contactoNombre,
            'contacto_telefono' => $contactoTelefono,
            'correo' => $correoCrudo !== '' ? mb_strtolower($correoCrudo) : null,
            'personas' => (int) $personasRaw,
            'inicio_utc' => $inicioUtc,
            'duracion_minutos' => $duracionPersonalizada,
            'mesa_ids' => $this->extraerMesaIds($datos),
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function extraerInicioUtcOpcional(array $datos): ?CarbonImmutable
    {
        if (! empty($datos['inicio_en']) && is_string($datos['inicio_en'])) {
            try {
                return CarbonImmutable::parse($datos['inicio_en'], self::ZONA_HORARIA)->utc();
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'inicio_en' => ['El formato de inicio_en no es una fecha/hora ISO válida.'],
                ]);
            }
        }

        $fecha = trim((string) ($datos['fecha'] ?? $datos['date'] ?? ''));
        $hora = trim((string) ($datos['hora'] ?? $datos['time'] ?? ''));
        if ($fecha !== '' && $hora !== '') {
            Validator::make(
                ['fecha' => $fecha, 'hora' => substr($hora, 0, 5)],
                ['fecha' => ['required', 'date_format:Y-m-d'], 'hora' => ['required', 'date_format:H:i']],
            )->validate();

            return CarbonImmutable::createFromFormat('!Y-m-d H:i', $fecha.' '.substr($hora, 0, 5), self::ZONA_HORARIA)->utc();
        }

        if (! empty($datos['reservation_at']) && is_string($datos['reservation_at'])) {
            $texto = trim($datos['reservation_at']);
            try {
                return CarbonImmutable::parse($texto, self::ZONA_HORARIA)->utc();
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'reservation_at' => ['La fecha y hora indicada no es válida.'],
                ]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return list<int>|null
     */
    private function extraerMesaIds(array $datos): ?array
    {
        $lista = $datos['mesa_ids'] ?? $datos['table_ids'] ?? null;
        if ($lista === null && isset($datos['mesa_id']) && $datos['mesa_id'] !== '') {
            $lista = [$datos['mesa_id']];
        }
        if (! is_array($lista) || $lista === []) {
            return null;
        }

        Validator::make(
            ['mesa_ids' => $lista],
            [
                'mesa_ids' => ['array', 'min:1', 'max:20'],
                'mesa_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            ],
        )->validate();

        $ids = array_values(array_unique(array_map('intval', $lista)));
        sort($ids);

        return $ids;
    }

    private function validarLimitePorTelefono(string $telefono, CarbonImmutable $inicioUtc, CarbonImmutable $finUtc): void
    {
        $configuracion = $this->parametros->reservas();
        $maximoActivas = max(1, (int) ($configuracion['max_reservas_activas_por_telefono'] ?? 2));
        $digitos = preg_replace('/\D+/', '', $telefono) ?? '';
        $sufijo = strlen($digitos) >= 9 ? substr($digitos, -9) : $digitos;
        $ahoraUtc = CarbonImmutable::now('UTC');

        $reservasTelefono = DB::table('reservas')
            ->where('fin_en', '>', $ahoraUtc)
            ->where(static function ($consulta) use ($ahoraUtc): void {
                $consulta->whereIn('estado', [EstadoReserva::Confirmada->value, EstadoReserva::Atendida->value])
                    ->orWhere(static function ($sub) use ($ahoraUtc): void {
                        $sub->where('estado', EstadoReserva::Retenida->value)
                            ->whereNotNull('retencion_expira_en')
                            ->where('retencion_expira_en', '>', $ahoraUtc);
                    });
            })
            ->get(['contacto_telefono', 'inicio_en', 'fin_en']);

        $activasCoincidentes = 0;
        foreach ($reservasTelefono as $existente) {
            $digitosExistente = preg_replace('/\D+/', '', (string) $existente->contacto_telefono) ?? '';
            $sufijoExistente = strlen($digitosExistente) >= 9 ? substr($digitosExistente, -9) : $digitosExistente;

            if ($sufijo === '' || $sufijoExistente !== $sufijo) {
                continue;
            }

            $activasCoincidentes++;

            $inicioExistente = CarbonImmutable::parse((string) $existente->inicio_en, 'UTC');
            $finExistente = CarbonImmutable::parse((string) $existente->fin_en, 'UTC');
            if ($inicioExistente->lessThan($finUtc) && $finExistente->greaterThan($inicioUtc)) {
                throw ValidationException::withMessages([
                    'contacto_telefono' => ['Ya cuentas con una reserva activa registrada en ese mismo horario.'],
                ]);
            }
        }

        if ($activasCoincidentes >= $maximoActivas) {
            throw ValidationException::withMessages([
                'contacto_telefono' => ["Se alcanzó el máximo de {$maximoActivas} reservas activas para este número de contacto."],
            ]);
        }
    }

    private function encolarNotificacion(
        ?int $clienteId,
        int $reservaId,
        string $tipo,
        string $destinatario,
        CarbonImmutable $ahoraUtc,
    ): void {
        $canalPreferido = $clienteId !== null
            ? (string) (DB::table('clientes')->where('id', $clienteId)->value('canal_contacto_preferido') ?? '')
            : '';

        $canal = in_array($canalPreferido, Canal::valores(), true)
            ? $canalPreferido
            : Canal::Web->value;

        DB::table('notificaciones')->insert([
            'cliente_id' => $clienteId,
            'reserva_id' => $reservaId,
            'pedido_id' => null,
            'canal' => $canal,
            'tipo' => $tipo,
            'estado' => EstadoNotificacion::Pendiente->value,
            'programada_en' => $ahoraUtc,
            'destinatario' => mb_substr($destinatario, 0, 254),
            'referencia_proveedor' => null,
            'ultimo_error' => null,
            'enviada_en' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function construirDetalle(int $reservaId): array
    {
        $fila = DB::table('reservas as r')
            ->leftJoin('clientes as c', 'c.id', '=', 'r.cliente_id')
            ->where('r.id', $reservaId)
            ->first([
                'r.id',
                'r.cliente_id',
                'r.contacto_nombre',
                'r.contacto_telefono',
                'r.personas',
                'r.inicio_en',
                'r.fin_en',
                'r.retencion_expira_en',
                'r.anticipo_requerido',
                'r.estado',
                'r.creada_en',
                'c.correo as cliente_correo',
            ]);

        abort_unless($fila !== null, 404, 'Reserva no encontrada.');

        return $this->hidratarColeccionReservas([$fila])[0];
    }

    /**
     * @param  list<object>  $filas
     * @return list<array<string, mixed>>
     */
    private function hidratarColeccionReservas(array $filas): array
    {
        if ($filas === []) {
            return [];
        }

        $reservaIds = array_map(static fn (object $r): int => (int) $r->id, $filas);
        $configuracion = $this->parametros->reservas();
        $anticipoPorMesa = round((float) ($configuracion['anticipo_monto'] ?? 10.0), 2);
        $toleranciaMinutos = max(0, (int) ($configuracion['tolerancia_minutos'] ?? 15));

        $bloqueosActivosPorReserva = [];
        $bloqueosHistoricosPorReserva = [];
        $bloqueosFilas = DB::table('bloqueos_mesa as b')
            ->join('mesas as m', 'm.id', '=', 'b.mesa_id')
            ->whereIn('b.reserva_id', $reservaIds)
            ->orderBy('b.id')
            ->get(['b.reserva_id', 'b.mesa_id', 'b.estado as bloqueo_estado', 'm.codigo', 'm.capacidad', 'm.sector']);

        foreach ($bloqueosFilas as $b) {
            $rid = (int) $b->reserva_id;
            $mid = (int) $b->mesa_id;
            $numero = (int) (preg_replace('/\D+/', '', (string) $b->codigo) ?: $mid);
            $itemMesa = [
                'id' => $mid,
                'codigo' => (string) $b->codigo,
                'table_number' => $numero,
                'label' => DisponibilidadReservaService::etiquetaMesa((string) $b->codigo),
                'sector' => $b->sector,
                'capacity' => (int) $b->capacidad,
                'bloqueo_estado' => (string) $b->bloqueo_estado,
            ];
            $bloqueosHistoricosPorReserva[$rid][$mid] = $itemMesa;
            if (in_array((string) $b->bloqueo_estado, [EstadoBloqueoMesa::Retenido->value, EstadoBloqueoMesa::Confirmado->value], true)) {
                $bloqueosActivosPorReserva[$rid][$mid] = $itemMesa;
            }
        }

        $pagosPorReserva = [];
        $pagosIds = [];
        $pagosFilas = DB::table('pagos')
            ->whereIn('reserva_id', $reservaIds)
            ->orderBy('id')
            ->get(['id', 'reserva_id', 'monto', 'estado', 'medio']);

        foreach ($pagosFilas as $p) {
            $rid = (int) $p->reserva_id;
            $pagosPorReserva[$rid][] = $p;
            $pagosIds[] = (int) $p->id;
        }

        $aplicadoPorPago = [];
        if ($pagosIds !== []) {
            $aplicaciones = DB::table('aplicaciones_anticipo')
                ->whereIn('pago_id', $pagosIds)
                ->whereNull('revertido_en')
                ->get(['pago_id', 'monto']);
            foreach ($aplicaciones as $ap) {
                $aplicadoPorPago[(int) $ap->pago_id] = (float) $ap->monto;
            }
        }

        $salida = [];
        foreach ($filas as $fila) {
            $id = (int) $fila->id;
            $inicioUtc = CarbonImmutable::parse((string) $fila->inicio_en, 'UTC');
            $finUtc = CarbonImmutable::parse((string) $fila->fin_en, 'UTC');
            $inicioLima = $inicioUtc->setTimezone(self::ZONA_HORARIA);
            $duracionMinutos = max(1, (int) $inicioUtc->diffInMinutes($finUtc));
            $limiteLlegadaUtc = $inicioUtc->addMinutes($toleranciaMinutos);

            $mesas = array_values($bloqueosActivosPorReserva[$id] ?? $bloqueosHistoricosPorReserva[$id] ?? []);
            $primeraMesaId = $mesas[0]['id'] ?? null;
            $etiquetasMesas = array_map(static fn (array $m): string => $m['label'], $mesas);
            $etiquetaResumen = $etiquetasMesas !== [] ? implode(' + ', $etiquetasMesas) : null;

            $pagosReserva = $pagosPorReserva[$id] ?? [];
            $montoPagado = 0.0;
            $montoAplicado = 0.0;
            $estadoPago = (int) $fila->anticipo_requerido === 1 ? EstadoPago::Pendiente->value : 'no_requerido';

            foreach ($pagosReserva as $pago) {
                if ($pago->estado === EstadoPago::Aprobado->value) {
                    $montoPagado += (float) $pago->monto;
                    $estadoPago = EstadoPago::Aprobado->value;
                } elseif ($pago->estado === EstadoPago::Reembolsado->value && $estadoPago !== EstadoPago::Aprobado->value) {
                    $estadoPago = EstadoPago::Reembolsado->value;
                }
                $montoAplicado += $aplicadoPorPago[(int) $pago->id] ?? 0.0;
            }

            $anticipoRequeridoBool = (int) $fila->anticipo_requerido === 1;
            $anticipoEsperado = $anticipoRequeridoBool
                ? ($montoPagado > 0 ? $montoPagado : round($anticipoPorMesa * max(1, count($mesas)), 2))
                : 0.0;

            $expiraUtc = $fila->retencion_expira_en !== null
                ? CarbonImmutable::parse((string) $fila->retencion_expira_en, 'UTC')
                : null;

            $codigo = self::formatearCodigo($id);

            $salida[] = [
                'ok' => true,
                'id' => $id,
                'reserva_id' => $id,
                'codigo' => $codigo,
                'reservation_code' => $codigo,
                'hold_token' => (string) $id,
                'cliente_id' => $fila->cliente_id !== null ? (int) $fila->cliente_id : null,
                'contacto_nombre' => (string) $fila->contacto_nombre,
                'customer_name' => (string) $fila->contacto_nombre,
                'contacto_telefono' => (string) $fila->contacto_telefono,
                'customer_phone' => (string) $fila->contacto_telefono,
                'customer_email' => $fila->cliente_correo,
                'personas' => (int) $fila->personas,
                'guest_count' => (int) $fila->personas,
                'inicio_en' => $inicioUtc->toIso8601String(),
                'reservation_at' => $inicioUtc->toIso8601String(),
                'fin_en' => $finUtc->toIso8601String(),
                'date' => $inicioLima->toDateString(),
                'time' => $inicioLima->format('H:i'),
                'duration_minutes' => $duracionMinutos,
                'tolerance_minutes' => $toleranciaMinutos,
                'retencion_expira_en' => $expiraUtc?->toIso8601String(),
                'expires_at' => $expiraUtc?->toIso8601String(),
                'expires_in_seconds' => $expiraUtc !== null
                    ? max(0, CarbonImmutable::now('UTC')->diffInSeconds($expiraUtc, false))
                    : 0,
                'arrival_deadline' => $limiteLlegadaUtc->toIso8601String(),
                'anticipo_requerido' => $anticipoRequeridoBool,
                'advance_amount' => round($anticipoEsperado, 2),
                'anticipo_pagado' => round($montoPagado, 2),
                'applied_credit_amount' => round($montoAplicado, 2),
                'payment_status' => $estadoPago,
                'estado' => (string) $fila->estado,
                'status' => (string) $fila->estado,
                'table_id' => $primeraMesaId,
                'table_label' => $etiquetaResumen,
                'tables' => $mesas,
                'table_labels' => $etiquetasMesas,
                'creada_en' => ApiRespuesta::fechaIso($fila->creada_en),
                'created_at' => ApiRespuesta::fechaIso($fila->creada_en),
            ];
        }

        return $salida;
    }

    private function salon(): SalonContrato
    {
        return app(SalonContrato::class);
    }

    private function pagos(): PagosContrato
    {
        return app(PagosContrato::class);
    }
}
