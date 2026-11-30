<?php

namespace App\Services\Reservas;

use App\Services\Compartido\Auditoria;
use App\Services\Compartido\ParametrosNegocio;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoBloqueoMesa;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Administración de mesas del salón y parámetros de `reservas.configuracion`.
 */
class MesaAdminService
{
    private const ZONA_HORARIA = 'America/Lima';

    public function __construct(
        private ParametrosNegocio $parametros,
        private Auditoria $auditoria,
    ) {}

    /**
     * Resumen operativo de todas las mesas con su ocupación activa y próxima reserva vigente.
     *
     * @return list<array<string, mixed>>
     */
    public function resumenMesas(): array
    {
        $mesas = DB::table('mesas')
            ->orderBy('id')
            ->get(['id', 'codigo', 'capacidad', 'sector', 'posicion_x', 'posicion_y', 'qr_codigo', 'estado']);

        if ($mesas->isEmpty()) {
            return [];
        }

        $mesaIds = $mesas->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $ahoraUtc = CarbonImmutable::now('UTC');
        $ahoraLima = $ahoraUtc->setTimezone(self::ZONA_HORARIA);

        $ocupacionesActivas = DB::table('ocupaciones_mesa as o')
            ->join('sesiones_consumo as s', 's.id', '=', 'o.sesion_id')
            ->whereIn('o.mesa_id', $mesaIds)
            ->whereNull('o.fin_en')
            ->get(['o.mesa_id', 'o.id as ocupacion_id', 's.id as sesion_id', 's.estado as sesion_estado'])
            ->keyBy('mesa_id');

        $proximasPorMesa = [];
        $bloqueosFuturos = DB::table('bloqueos_mesa as b')
            ->join('reservas as r', 'r.id', '=', 'b.reserva_id')
            ->whereIn('b.mesa_id', $mesaIds)
            ->where('b.fin_en', '>', $ahoraUtc)
            ->where(static function ($consulta) use ($ahoraUtc): void {
                $consulta->where(static function ($confirmadas): void {
                    $confirmadas->where('b.estado', EstadoBloqueoMesa::Confirmado->value)
                        ->whereIn('r.estado', [EstadoReserva::Confirmada->value, EstadoReserva::Atendida->value]);
                })->orWhere(static function ($retenidas) use ($ahoraUtc): void {
                    $retenidas->where('b.estado', EstadoBloqueoMesa::Retenido->value)
                        ->where('r.estado', EstadoReserva::Retenida->value)
                        ->whereNotNull('r.retencion_expira_en')
                        ->where('r.retencion_expira_en', '>', $ahoraUtc);
                });
            })
            ->orderBy('r.inicio_en')
            ->orderBy('r.id')
            ->get(['b.mesa_id', 'r.id', 'r.contacto_nombre', 'r.personas', 'r.inicio_en', 'r.fin_en', 'r.estado']);

        foreach ($bloqueosFuturos as $bloqueo) {
            $mid = (int) $bloqueo->mesa_id;
            if (! isset($proximasPorMesa[$mid])) {
                $proximasPorMesa[$mid] = $bloqueo;
            }
        }

        $resultado = [];
        foreach ($mesas as $mesa) {
            $id = (int) $mesa->id;
            $ocupacion = $ocupacionesActivas->get($id);
            $proxima = $proximasPorMesa[$id] ?? null;
            $estadoMesa = (string) $mesa->estado;
            $activa = $estadoMesa !== EstadoMesa::Inactiva->value;

            $resumenReserva = null;
            $esHoy = false;
            if ($proxima !== null) {
                $inicioUtc = CarbonImmutable::parse((string) $proxima->inicio_en, 'UTC');
                $finUtc = CarbonImmutable::parse((string) $proxima->fin_en, 'UTC');
                $inicioLima = $inicioUtc->setTimezone(self::ZONA_HORARIA);
                $esHoy = $inicioLima->toDateString() === $ahoraLima->toDateString();

                $resumenReserva = [
                    'id' => (int) $proxima->id,
                    'reservation_code' => ReservaService::formatearCodigo((int) $proxima->id),
                    'customer_name' => (string) $proxima->contacto_nombre,
                    'guest_count' => (int) $proxima->personas,
                    'reservation_at' => $inicioUtc->toIso8601String(),
                    'duration_minutes' => max(15, (int) $inicioUtc->diffInMinutes($finUtc)),
                    'status' => (string) $proxima->estado,
                    'is_today' => $esHoy,
                    'date' => $inicioLima->toDateString(),
                    'time' => $inicioLima->format('H:i'),
                ];
            }

            $estadoEfectivo = $this->resolverEstadoEfectivo($estadoMesa, $ocupacion !== null, $proxima, $esHoy, $ahoraUtc);
            $sector = $mesa->sector !== null && trim((string) $mesa->sector) !== ''
                ? (string) $mesa->sector
                : 'Salón principal';
            $numero = (int) (preg_replace('/\D+/', '', (string) $mesa->codigo) ?: $id);

            $resultado[] = [
                'id' => $id,
                'codigo' => (string) $mesa->codigo,
                'table_number' => $numero,
                'label' => DisponibilidadReservaService::etiquetaMesa((string) $mesa->codigo),
                'capacidad' => (int) $mesa->capacidad,
                'capacity' => (int) $mesa->capacidad,
                'sector' => $sector,
                'zone' => $sector,
                'posicion_x' => $mesa->posicion_x !== null ? (float) $mesa->posicion_x : null,
                'posicion_y' => $mesa->posicion_y !== null ? (float) $mesa->posicion_y : null,
                'qr_codigo' => $mesa->qr_codigo,
                'estado' => $estadoMesa,
                'operational_status' => DisponibilidadReservaService::estadoOperativoLegacy($estadoMesa),
                'effective_status' => $estadoEfectivo,
                'is_active' => $activa,
                'is_online_reservable' => $activa,
                'join_group' => $sector,
                'next_reservation' => $resumenReserva,
                'active_session' => $ocupacion !== null ? [
                    'id' => (int) $ocupacion->sesion_id,
                    'ocupacion_id' => (int) $ocupacion->ocupacion_id,
                    'status' => (string) $ocupacion->sesion_estado,
                ] : null,
            ];
        }

        return $resultado;
    }

    /**
     * Registra una nueva mesa en `mesas` con auditoría.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function crearMesa(array $datos, Actor $actor): array
    {
        $this->exigirPermisoMesas($actor);

        $codigo = $this->resolverCodigoCreacion($datos);
        $capacidad = (int) ($datos['capacidad'] ?? $datos['capacity'] ?? 4);
        $sector = trim((string) ($datos['sector'] ?? $datos['zone'] ?? 'Salón principal'));
        $posicionX = array_key_exists('posicion_x', $datos) && $datos['posicion_x'] !== null && $datos['posicion_x'] !== ''
            ? (float) $datos['posicion_x']
            : null;
        $posicionY = array_key_exists('posicion_y', $datos) && $datos['posicion_y'] !== null && $datos['posicion_y'] !== ''
            ? (float) $datos['posicion_y']
            : null;
        $qrCodigo = isset($datos['qr_codigo']) && trim((string) $datos['qr_codigo']) !== ''
            ? trim((string) $datos['qr_codigo'])
            : Str::random(32);
        $estado = $this->resolverEstadoEntrada($datos, EstadoMesa::Libre->value);

        Validator::make(
            [
                'codigo' => $codigo,
                'capacidad' => $capacidad,
                'sector' => $sector !== '' ? $sector : null,
                'posicion_x' => $posicionX,
                'posicion_y' => $posicionY,
                'qr_codigo' => $qrCodigo,
                'estado' => $estado,
            ],
            [
                'codigo' => ['required', 'string', 'max:20', Rule::unique('mesas', 'codigo')],
                'capacidad' => ['required', 'integer', 'min:1', 'max:40'],
                'sector' => ['nullable', 'string', 'max:60'],
                'posicion_x' => ['nullable', 'numeric', 'between:-999999.99,999999.99'],
                'posicion_y' => ['nullable', 'numeric', 'between:-999999.99,999999.99'],
                'qr_codigo' => ['nullable', 'string', 'max:120', Rule::unique('mesas', 'qr_codigo')],
                'estado' => ['required', Rule::in(EstadoMesa::valores())],
            ],
        )->validate();

        $mesaId = DB::transaction(function () use ($codigo, $capacidad, $sector, $posicionX, $posicionY, $qrCodigo, $estado, $actor): int {
            $id = (int) DB::table('mesas')->insertGetId([
                'codigo' => $codigo,
                'capacidad' => $capacidad,
                'sector' => $sector !== '' ? $sector : null,
                'posicion_x' => $posicionX,
                'posicion_y' => $posicionY,
                'qr_codigo' => $qrCodigo,
                'estado' => $estado,
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'mesa.creada', 'mesas', $id, [
                'codigo' => $codigo,
                'capacidad' => $capacidad,
                'sector' => $sector !== '' ? $sector : null,
                'estado' => $estado,
            ]);

            return $id;
        }, 3);

        $mesaCreada = collect($this->resumenMesas())->firstWhere('id', $mesaId);

        return [
            'ok' => true,
            'mesa' => $mesaCreada,
            'table' => $mesaCreada,
            'message' => "Mesa {$codigo} creada correctamente.",
        ];
    }

    /**
     * Actualiza atributos o estado operativo de una mesa existente respetando integridad de ocupación y limpieza.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizarMesa(int $mesaId, array $datos, Actor $actor): array
    {
        $this->exigirPermisoMesas($actor);

        DB::transaction(function () use ($mesaId, $datos, $actor): void {
            $actual = DB::table('mesas')->where('id', $mesaId)->lockForUpdate()->first();
            abort_unless($actual !== null, 404, 'Mesa no encontrada.');

            $codigo = isset($datos['codigo']) && trim((string) $datos['codigo']) !== ''
                ? trim((string) $datos['codigo'])
                : (isset($datos['label']) && trim((string) $datos['label']) !== ''
                    ? $this->limpiarEtiquetaACodigo((string) $datos['label'])
                    : (string) $actual->codigo);

            $capacidad = isset($datos['capacidad']) || isset($datos['capacity'])
                ? (int) ($datos['capacidad'] ?? $datos['capacity'])
                : (int) $actual->capacidad;

            $sector = array_key_exists('sector', $datos) || array_key_exists('zone', $datos)
                ? trim((string) ($datos['sector'] ?? $datos['zone'] ?? ''))
                : (string) ($actual->sector ?? '');

            $posicionX = array_key_exists('posicion_x', $datos)
                ? ($datos['posicion_x'] !== null && $datos['posicion_x'] !== '' ? (float) $datos['posicion_x'] : null)
                : ($actual->posicion_x !== null ? (float) $actual->posicion_x : null);

            $posicionY = array_key_exists('posicion_y', $datos)
                ? ($datos['posicion_y'] !== null && $datos['posicion_y'] !== '' ? (float) $datos['posicion_y'] : null)
                : ($actual->posicion_y !== null ? (float) $actual->posicion_y : null);

            $qrCodigo = ! empty($datos['regenerar_qr'])
                ? Str::random(32)
                : (array_key_exists('qr_codigo', $datos)
                    ? ($datos['qr_codigo'] !== null && trim((string) $datos['qr_codigo']) !== '' ? trim((string) $datos['qr_codigo']) : null)
                    : $actual->qr_codigo);

            $nuevoEstado = $this->resolverEstadoEntrada($datos, (string) $actual->estado);

            $tieneOcupacionActiva = DB::table('ocupaciones_mesa')
                ->where('mesa_id', $mesaId)
                ->whereNull('fin_en')
                ->exists();

            if ($tieneOcupacionActiva && $nuevoEstado !== EstadoMesa::Ocupada->value) {
                abort(409, 'No se puede cambiar el estado de una mesa mientras tiene una ocupación activa.');
            }

            if ((string) $actual->estado === EstadoMesa::PorLimpiar->value && $nuevoEstado === EstadoMesa::Libre->value) {
                abort(409, 'Una mesa pendiente de limpieza debe liberarse registrando su limpieza validada (RB-04).');
            }

            Validator::make(
                [
                    'codigo' => $codigo,
                    'capacidad' => $capacidad,
                    'sector' => $sector !== '' ? $sector : null,
                    'posicion_x' => $posicionX,
                    'posicion_y' => $posicionY,
                    'qr_codigo' => $qrCodigo,
                    'estado' => $nuevoEstado,
                ],
                [
                    'codigo' => ['required', 'string', 'max:20', Rule::unique('mesas', 'codigo')->ignore($mesaId)],
                    'capacidad' => ['required', 'integer', 'min:1', 'max:40'],
                    'sector' => ['nullable', 'string', 'max:60'],
                    'posicion_x' => ['nullable', 'numeric', 'between:-999999.99,999999.99'],
                    'posicion_y' => ['nullable', 'numeric', 'between:-999999.99,999999.99'],
                    'qr_codigo' => ['nullable', 'string', 'max:120', Rule::unique('mesas', 'qr_codigo')->ignore($mesaId)],
                    'estado' => ['required', Rule::in(EstadoMesa::valores())],
                ],
            )->validate();

            DB::table('mesas')->where('id', $mesaId)->update([
                'codigo' => $codigo,
                'capacidad' => $capacidad,
                'sector' => $sector !== '' ? $sector : null,
                'posicion_x' => $posicionX,
                'posicion_y' => $posicionY,
                'qr_codigo' => $qrCodigo,
                'estado' => $nuevoEstado,
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'mesa.actualizada', 'mesas', $mesaId, [
                'codigo' => $codigo,
                'capacidad' => $capacidad,
                'sector' => $sector !== '' ? $sector : null,
                'estado_anterior' => (string) $actual->estado,
                'estado_nuevo' => $nuevoEstado,
            ]);
        }, 3);

        $mesaActualizada = collect($this->resumenMesas())->firstWhere('id', $mesaId);

        return [
            'ok' => true,
            'mesa' => $mesaActualizada,
            'table' => $mesaActualizada,
            'message' => 'Mesa actualizada correctamente.',
        ];
    }

    /**
     * Desactiva o elimina una mesa si no posee historial referenciado.
     *
     * @return array<string, mixed>
     */
    public function desactivarMesa(int $mesaId, Actor $actor): array
    {
        return $this->actualizarMesa($mesaId, ['estado' => EstadoMesa::Inactiva->value], $actor);
    }

    /**
     * Lee la configuración oficial de reservas en `parametros_negocio` con claves canónicas y alias de interfaz.
     *
     * @return array<string, mixed>
     */
    public function obtenerConfiguracion(): array
    {
        $cfg = $this->parametros->reservas();

        return [
            ...$cfg,
            'reservations_enabled' => (bool) $cfg['habilitadas'],
            'advance_amount' => round((float) $cfg['anticipo_monto'], 2),
            'tolerance_minutes' => (int) $cfg['tolerancia_minutos'],
            'hold_duration_minutes' => (int) $cfg['retencion_minutos'],
            'cleaning_minutes' => (int) $cfg['limpieza_minutos'],
            'max_active_reservations_per_phone' => (int) $cfg['max_reservas_activas_por_telefono'],
            'max_advance_days' => (int) $cfg['max_dias_anticipacion'],
            'min_advance_minutes' => (int) $cfg['min_minutos_anticipacion'],
            'cancellation_deadline_hours' => (int) $cfg['plazo_cancelacion_horas'],
            'duration_rules' => $cfg['duraciones'],
        ];
    }

    /**
     * Actualiza `reservas.configuracion` en `ParametrosNegocio` y registra auditoría.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function actualizarConfiguracion(array $datos, Actor $actor): array
    {
        abort_unless(
            $actor->esPersonal() && $actor->puede(Permiso::ConfiguracionAdministrar),
            403,
            'No tienes permiso para modificar la configuración de reservas.',
        );

        $actual = $this->parametros->reservas();

        $normalizado = [
            'habilitadas' => array_key_exists('habilitadas', $datos)
                ? (bool) $datos['habilitadas']
                : (array_key_exists('reservations_enabled', $datos) ? (bool) $datos['reservations_enabled'] : $actual['habilitadas']),
            'anticipo_monto' => array_key_exists('anticipo_monto', $datos) || array_key_exists('advance_amount', $datos)
                ? round((float) ($datos['anticipo_monto'] ?? $datos['advance_amount']), 2)
                : round((float) $actual['anticipo_monto'], 2),
            'tolerancia_minutos' => array_key_exists('tolerancia_minutos', $datos) || array_key_exists('tolerance_minutes', $datos)
                ? (int) ($datos['tolerancia_minutos'] ?? $datos['tolerance_minutes'])
                : (int) $actual['tolerancia_minutos'],
            'retencion_minutos' => array_key_exists('retencion_minutos', $datos) || array_key_exists('hold_duration_minutes', $datos)
                ? (int) ($datos['retencion_minutos'] ?? $datos['hold_duration_minutes'])
                : (int) $actual['retencion_minutos'],
            'limpieza_minutos' => array_key_exists('limpieza_minutos', $datos) || array_key_exists('cleaning_minutes', $datos)
                ? (int) ($datos['limpieza_minutos'] ?? $datos['cleaning_minutes'])
                : (int) $actual['limpieza_minutos'],
            'max_reservas_activas_por_telefono' => array_key_exists('max_reservas_activas_por_telefono', $datos) || array_key_exists('max_active_reservations_per_phone', $datos)
                ? (int) ($datos['max_reservas_activas_por_telefono'] ?? $datos['max_active_reservations_per_phone'])
                : (int) $actual['max_reservas_activas_por_telefono'],
            'max_dias_anticipacion' => array_key_exists('max_dias_anticipacion', $datos) || array_key_exists('max_advance_days', $datos)
                ? (int) ($datos['max_dias_anticipacion'] ?? $datos['max_advance_days'])
                : (int) $actual['max_dias_anticipacion'],
            'min_minutos_anticipacion' => array_key_exists('min_minutos_anticipacion', $datos) || array_key_exists('min_advance_minutes', $datos)
                ? (int) ($datos['min_minutos_anticipacion'] ?? $datos['min_advance_minutes'])
                : (int) $actual['min_minutos_anticipacion'],
            'plazo_cancelacion_horas' => array_key_exists('plazo_cancelacion_horas', $datos) || array_key_exists('cancellation_deadline_hours', $datos)
                ? (int) ($datos['plazo_cancelacion_horas'] ?? $datos['cancellation_deadline_hours'])
                : (int) $actual['plazo_cancelacion_horas'],
            'duraciones' => is_array($datos['duraciones'] ?? null)
                ? array_replace($actual['duraciones'], array_map('intval', $datos['duraciones']))
                : $actual['duraciones'],
        ];

        Validator::make($normalizado, [
            'habilitadas' => ['required', 'boolean'],
            'anticipo_monto' => ['required', 'numeric', 'min:0', 'max:1000'],
            'tolerancia_minutos' => ['required', 'integer', 'min:0', 'max:120'],
            'retencion_minutos' => ['required', 'integer', 'min:1', 'max:60'],
            'limpieza_minutos' => ['required', 'integer', 'min:0', 'max:120'],
            'max_reservas_activas_por_telefono' => ['required', 'integer', 'min:1', 'max:20'],
            'max_dias_anticipacion' => ['required', 'integer', 'min:1', 'max:180'],
            'min_minutos_anticipacion' => ['required', 'integer', 'min:0', 'max:1440'],
            'plazo_cancelacion_horas' => ['required', 'integer', 'min:0', 'max:72'],
            'duraciones' => ['required', 'array'],
        ])->validate();

        $this->parametros->guardar('reservas.configuracion', $normalizado, $actor->usuarioId);

        $configuracionActualizada = $this->obtenerConfiguracion();

        return [
            'ok' => true,
            'config' => $configuracionActualizada,
            'configuration' => $configuracionActualizada,
            'message' => 'Parámetros de reservas actualizados correctamente.',
        ];
    }

    private function exigirPermisoMesas(Actor $actor): void
    {
        abort_unless(
            $actor->esPersonal() && ($actor->puede(Permiso::ConfiguracionAdministrar) || $actor->puede(Permiso::MesaAtender)),
            403,
            'No tienes permiso para administrar la configuración de mesas.',
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverCodigoCreacion(array $datos): string
    {
        if (isset($datos['codigo']) && trim((string) $datos['codigo']) !== '') {
            return trim((string) $datos['codigo']);
        }

        if (isset($datos['label']) && trim((string) $datos['label']) !== '') {
            return $this->limpiarEtiquetaACodigo((string) $datos['label']);
        }

        $total = (int) DB::table('mesas')->count() + 1;

        return str_pad((string) $total, 2, '0', STR_PAD_LEFT);
    }

    private function limpiarEtiquetaACodigo(string $etiqueta): string
    {
        $sinPrefijo = trim((string) preg_replace('/^mesa\s*/iu', '', trim($etiqueta)));
        if ($sinPrefijo === '') {
            throw ValidationException::withMessages(['codigo' => ['El código de mesa no puede estar vacío.']]);
        }

        return mb_substr($sinPrefijo, 0, 20);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverEstadoEntrada(array $datos, string $actual): string
    {
        if (isset($datos['estado']) && is_string($datos['estado']) && in_array($datos['estado'], EstadoMesa::valores(), true)) {
            return $datos['estado'];
        }

        if (array_key_exists('is_active', $datos)) {
            $activa = (bool) $datos['is_active'];
            if (! $activa) {
                return EstadoMesa::Inactiva->value;
            }
            if ($actual === EstadoMesa::Inactiva->value) {
                return EstadoMesa::Libre->value;
            }
        }

        if (isset($datos['operational_status']) && is_string($datos['operational_status'])) {
            return match ($datos['operational_status']) {
                'available', 'libre' => EstadoMesa::Libre->value,
                'occupied', 'ocupada' => EstadoMesa::Ocupada->value,
                'cleaning', 'por_limpiar' => EstadoMesa::PorLimpiar->value,
                'disabled', 'maintenance', 'inactiva' => EstadoMesa::Inactiva->value,
                default => $actual,
            };
        }

        return $actual;
    }

    private function resolverEstadoEfectivo(
        string $estadoMesa,
        bool $tieneOcupacionActiva,
        ?object $proximaReserva,
        bool $esHoy,
        CarbonImmutable $ahoraUtc,
    ): string {
        if ($estadoMesa === EstadoMesa::Inactiva->value) {
            return 'disabled';
        }

        if ($estadoMesa === EstadoMesa::PorLimpiar->value) {
            return 'cleaning';
        }

        if ($tieneOcupacionActiva || $estadoMesa === EstadoMesa::Ocupada->value) {
            return 'occupied';
        }

        if ($proximaReserva !== null && $esHoy) {
            $inicioUtc = CarbonImmutable::parse((string) $proximaReserva->inicio_en, 'UTC');
            $finUtc = CarbonImmutable::parse((string) $proximaReserva->fin_en, 'UTC');
            if ($ahoraUtc->greaterThanOrEqualTo($inicioUtc->subMinutes(45)) && $ahoraUtc->lessThan($finUtc)) {
                return 'reserved';
            }
        }

        return 'available';
    }
}
