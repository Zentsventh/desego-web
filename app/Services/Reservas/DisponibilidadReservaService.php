<?php

namespace App\Services\Reservas;

use App\Contracts\Desego\PagosContrato;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\ParametrosNegocio;
use App\Support\Desego\Domain\EstadoBloqueoMesa;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoReserva;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cálculo de disponibilidad de reservas, duración por tamaño de grupo y combinación de mesas sobre el esquema oficial.
 */
class DisponibilidadReservaService
{
    private const ZONA_HORARIA = 'America/Lima';

    public function __construct(private ParametrosNegocio $parametros) {}

    /**
     * Duración estimada de consumo en minutos según la cantidad de personas.
     */
    public function duracionConsumo(int $personas): int
    {
        $configuracion = $this->parametros->reservas();
        $duraciones = is_array($configuracion['duraciones'] ?? null) ? $configuracion['duraciones'] : [];

        if ($personas <= 2) {
            return max(15, (int) ($duraciones['1-2'] ?? 60));
        }

        if ($personas <= 4) {
            return max(15, (int) ($duraciones['3-4'] ?? 90));
        }

        if ($personas <= 6) {
            return max(15, (int) ($duraciones['5-6'] ?? 120));
        }

        return max(15, (int) ($duraciones['7+'] ?? 150));
    }

    /**
     * Margen operativo de limpieza entre reservas en minutos.
     */
    public function margenLimpieza(): int
    {
        return max(0, (int) ($this->parametros->reservas()['limpieza_minutos'] ?? 15));
    }

    /**
     * Duración total del bloqueo de mesa (consumo + margen de limpieza).
     */
    public function duracionBloqueo(int $personas): int
    {
        return $this->duracionConsumo($personas) + $this->margenLimpieza();
    }

    /**
     * Valida que el instante de inicio en UTC cumpla horario de atención y ventana de anticipación.
     */
    public function validarVentanaReserva(CarbonImmutable $inicioUtc, int $personas, ?int $duracionPersonalizada = null): void
    {
        $configuracion = $this->parametros->reservas();
        $ahoraUtc = CarbonImmutable::now('UTC');
        $ahoraLima = $ahoraUtc->setTimezone(self::ZONA_HORARIA);
        $inicioLima = $inicioUtc->setTimezone(self::ZONA_HORARIA);

        $minMinutos = max(0, (int) ($configuracion['min_minutos_anticipacion'] ?? 30));
        if ($inicioUtc->lessThan($ahoraUtc->addMinutes($minMinutos))) {
            throw ValidationException::withMessages([
                'inicio_en' => ["Debes reservar con al menos {$minMinutos} minutos de anticipación."],
            ]);
        }

        $maxDias = max(1, (int) ($configuracion['max_dias_anticipacion'] ?? 30));
        if ($inicioLima->startOfDay()->greaterThan($ahoraLima->startOfDay()->addDays($maxDias))) {
            throw ValidationException::withMessages([
                'inicio_en' => ["Solo se permiten reservas con hasta {$maxDias} días de anticipación."],
            ]);
        }

        $diaIso = (string) $inicioLima->dayOfWeekIso;
        $franjaDia = $this->parametros->horario()[$diaIso] ?? null;
        if ($franjaDia === null || ! empty($franjaDia['cerrado'])) {
            throw ValidationException::withMessages([
                'inicio_en' => ['El restaurante permanece cerrado en la fecha seleccionada.'],
            ]);
        }

        $abreTexto = substr((string) ($franjaDia['abre'] ?? '09:00'), 0, 5);
        $cierraTexto = substr((string) ($franjaDia['cierra'] ?? '17:00'), 0, 5);
        $fechaTexto = $inicioLima->toDateString();
        $aperturaLima = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$fechaTexto} {$abreTexto}", self::ZONA_HORARIA);
        $cierreLima = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$fechaTexto} {$cierraTexto}", self::ZONA_HORARIA);
        if ($cierreLima->lessThanOrEqualTo($aperturaLima)) {
            $cierreLima = $cierreLima->addDay();
        }

        $duracionMinutos = $duracionPersonalizada !== null ? max(15, $duracionPersonalizada) : $this->duracionConsumo($personas);
        if ($inicioLima->lessThan($aperturaLima) || $inicioLima->addMinutes($duracionMinutos)->greaterThan($cierreLima)) {
            throw ValidationException::withMessages([
                'inicio_en' => ["El horario debe ubicarse dentro del horario de atención ({$abreTexto} a {$cierraTexto})."],
            ]);
        }
    }

    /**
     * Obtiene los IDs de mesas bloqueadas u ocupadas en el intervalo `[inicioUtc, finBloqueoUtc)`.
     *
     * @return array<int, true>
     */
    public function mapaMesasNoDisponibles(
        CarbonImmutable $inicioUtc,
        CarbonImmutable $finBloqueoUtc,
        ?int $exceptoReservaId = null,
    ): array {
        $ahoraUtc = CarbonImmutable::now('UTC');
        $ocupadas = [];

        $bloqueosIds = DB::table('bloqueos_mesa as b')
            ->join('reservas as r', 'r.id', '=', 'b.reserva_id')
            ->when($exceptoReservaId !== null, static fn ($consulta) => $consulta->where('b.reserva_id', '<>', $exceptoReservaId))
            ->where('b.inicio_en', '<', $finBloqueoUtc)
            ->where('b.fin_en', '>', $inicioUtc)
            ->whereNotIn('r.estado', [
                EstadoReserva::Cancelada->value,
                EstadoReserva::Expirada->value,
                EstadoReserva::Finalizada->value,
            ])
            ->where(static function ($consulta) use ($ahoraUtc): void {
                $consulta->where('b.estado', EstadoBloqueoMesa::Confirmado->value)
                    ->orWhere(static function ($subconsulta) use ($ahoraUtc): void {
                        $subconsulta->where('b.estado', EstadoBloqueoMesa::Retenido->value)
                            ->where('r.estado', EstadoReserva::Retenida->value)
                            ->whereNotNull('r.retencion_expira_en')
                            ->where('r.retencion_expira_en', '>', $ahoraUtc);
                    });
            })
            ->pluck('b.mesa_id')
            ->all();

        foreach ($bloqueosIds as $mesaId) {
            $ocupadas[(int) $mesaId] = true;
        }

        $ventanaOcupacionActiva = $ahoraUtc->addMinutes(60 + $this->margenLimpieza());
        if ($inicioUtc->lessThan($ventanaOcupacionActiva) && $finBloqueoUtc->greaterThan($ahoraUtc)) {
            $ocupacionesActivasIds = DB::table('ocupaciones_mesa')
                ->whereNull('fin_en')
                ->where('inicio_en', '<', $finBloqueoUtc)
                ->pluck('mesa_id')
                ->all();

            foreach ($ocupacionesActivasIds as $mesaId) {
                $ocupadas[(int) $mesaId] = true;
            }
        }

        if ($inicioUtc->lessThan($ahoraUtc->addMinutes($this->margenLimpieza())) && $finBloqueoUtc->greaterThan($ahoraUtc)) {
            $porLimpiarIds = DB::table('mesas')
                ->whereIn('estado', [EstadoMesa::Ocupada->value, EstadoMesa::PorLimpiar->value])
                ->pluck('id')
                ->all();

            foreach ($porLimpiarIds as $mesaId) {
                $ocupadas[(int) $mesaId] = true;
            }
        }

        return $ocupadas;
    }

    /**
     * Devuelve todas las mesas activas (`estado <> 'inactiva'`) ordenadas por `id` ascendente.
     *
     * @return list<object>
     */
    public function mesasActivas(): array
    {
        return DB::table('mesas')
            ->where('estado', '<>', EstadoMesa::Inactiva->value)
            ->orderBy('id')
            ->get(['id', 'codigo', 'capacidad', 'sector', 'posicion_x', 'posicion_y', 'qr_codigo', 'estado'])
            ->all();
    }

    /**
     * Selecciona una mesa individual o una combinación óptima de mesas libres que cubra `$personas`.
     *
     * @param  list<object>  $mesasLibres
     * @param  list<int>|null  $mesaIdsPreferidas
     * @return list<object>
     */
    public function seleccionarCombinacion(int $personas, array $mesasLibres, ?array $mesaIdsPreferidas = null): array
    {
        $porId = [];
        foreach ($mesasLibres as $mesa) {
            $porId[(int) $mesa->id] = $mesa;
        }

        if ($mesaIdsPreferidas !== null && $mesaIdsPreferidas !== []) {
            $idsOrdenados = array_values(array_unique(array_map('intval', $mesaIdsPreferidas)));
            sort($idsOrdenados);

            $seleccion = [];
            $capacidadAcumulada = 0;
            foreach ($idsOrdenados as $id) {
                if (! isset($porId[$id])) {
                    return [];
                }
                $seleccion[] = $porId[$id];
                $capacidadAcumulada += (int) $porId[$id]->capacidad;
            }

            if ($capacidadAcumulada < $personas) {
                throw ValidationException::withMessages([
                    'mesa_ids' => ['La capacidad total de las mesas seleccionadas no cubre la cantidad de personas.'],
                ]);
            }

            return $seleccion;
        }

        $individuales = array_values(array_filter(
            $mesasLibres,
            static fn (object $mesa): bool => (int) $mesa->capacidad >= $personas,
        ));
        usort($individuales, static function (object $a, object $b): int {
            $diferenciaCapacidad = ((int) $a->capacidad) <=> ((int) $b->capacidad);

            return $diferenciaCapacidad !== 0 ? $diferenciaCapacidad : (((int) $a->id) <=> ((int) $b->id));
        });

        if ($individuales !== []) {
            return [$individuales[0]];
        }

        $porSector = [];
        foreach ($mesasLibres as $mesa) {
            $claveSector = trim((string) ($mesa->sector ?? ''));
            $porSector[$claveSector][] = $mesa;
        }

        $mejorCombinacion = null;
        foreach ($porSector as $candidatasSector) {
            $combinacion = $this->armarCombinacionMinima($personas, $candidatasSector);
            if ($combinacion === []) {
                continue;
            }
            if ($mejorCombinacion === null || count($combinacion) < count($mejorCombinacion)) {
                $mejorCombinacion = $combinacion;
            }
        }

        if ($mejorCombinacion !== null) {
            return $mejorCombinacion;
        }

        return $this->armarCombinacionMinima($personas, $mesasLibres);
    }

    /**
     * Formato canónico de disponibilidad para `GET /api/v1/reservas/disponibilidad`.
     *
     * @return array<string, mixed>
     */
    public function consultarApi(string $fecha, ?string $hora = null, int $personas = 2): array
    {
        $base = $this->calcularDisponibilidad($fecha, $hora, $personas);

        $mesasApi = array_map(static fn (array $mesa): array => [
            'id' => (string) ApiRespuesta::id($mesa['id']),
            'codigo' => $mesa['codigo'],
            'etiqueta' => $mesa['label'],
            'sector' => $mesa['zone'],
            'capacidad' => $mesa['capacity'],
            'estado' => $mesa['estado'],
            'disponible' => $mesa['available'],
        ], $base['mesas']);

        $sugerenciaIds = array_map(
            static fn (object $mesa): string => (string) ApiRespuesta::id((int) $mesa->id),
            $base['combinacion_sugerida'],
        );

        $cantidadMesasEstimadas = max(1, count($sugerenciaIds));
        $anticipoPorMesa = (float) $base['anticipo_por_mesa'];
        $anticipoEstimado = round($anticipoPorMesa * $cantidadMesasEstimadas, 2);

        return [
            'habilitadas' => $base['habilitadas'],
            'fecha' => $base['fecha'],
            'hora' => $base['hora'],
            'personas' => $base['personas'],
            'cerrado' => $base['cerrado'],
            'horario' => [
                'abre' => $base['apertura'],
                'cierra' => $base['cierre'],
            ],
            'duracion_minutos' => $base['duracion_consumo'],
            'limpieza_minutos' => $base['limpieza_minutos'],
            'bloqueo_minutos' => $base['duracion_bloqueo'],
            'tolerancia_minutos' => $base['tolerancia_minutos'],
            'retencion_minutos' => $base['retencion_minutos'],
            'anticipo_requerido' => $anticipoPorMesa > 0,
            'anticipo_por_mesa' => ApiRespuesta::monto($anticipoPorMesa),
            'anticipo_estimado' => ApiRespuesta::monto($anticipoEstimado),
            'moneda' => 'PEN',
            'pasarela_disponible' => $base['pasarela_disponible'],
            'disponible' => $base['hora'] !== null ? $sugerenciaIds !== [] : $base['horarios_disponibles'] !== [],
            'horarios' => $base['horarios_disponibles'],
            'franjas' => $base['franjas'],
            'mesas' => $mesasApi,
            'combinacion_sugerida' => $sugerenciaIds,
        ];
    }

    /**
     * Formato compatible con `StoreController::availability`, `ReservationApiController::disponibilidad` y `ReservationForm.tsx`.
     *
     * @return array<string, mixed>
     */
    public function availability(string $date, ?string $time = null, int $guests = 2): array
    {
        $base = $this->calcularDisponibilidad($date, $time, $guests);

        $mesasWeb = array_map(static fn (array $mesa): array => [
            'id' => $mesa['id'],
            'table_number' => $mesa['table_number'],
            'label' => $mesa['label'],
            'zone' => $mesa['zone'],
            'capacity' => $mesa['capacity'],
            'join_group' => $mesa['join_group'],
            'operational_status' => $mesa['operational_status'],
            'available' => $mesa['available'],
        ], $base['mesas']);

        return [
            'ok' => true,
            'today' => $base['hoy'],
            'server_now' => $base['ahora_servidor'],
            'slots' => $base['horarios_disponibles'],
            'opening' => $base['apertura'],
            'closing' => $base['cierre'],
            'advance_amount' => $base['anticipo_por_mesa'],
            'tolerance_minutes' => $base['tolerancia_minutos'],
            'reservations_enabled' => $base['habilitadas'],
            'is_closed' => $base['cerrado'],
            'time' => $base['hora'],
            'guests' => $base['personas'],
            'duration_minutes' => $base['duracion_consumo'],
            'cleaning_minutes' => $base['limpieza_minutos'],
            'tables' => $mesasWeb,
            'niubiz_available' => $base['pasarela_disponible'],
            'suggested_table_count' => count($base['combinacion_sugerida']),
            'phone_verification_required' => (bool) config('services.whatsapp.require_reservation_otp', false),
        ];
    }

    public static function etiquetaMesa(string $codigo): string
    {
        $limpio = trim($codigo);
        if (stripos($limpio, 'mesa') === 0) {
            return $limpio;
        }

        return 'Mesa '.$limpio;
    }

    public static function estadoOperativoLegacy(string $estado): string
    {
        return match ($estado) {
            EstadoMesa::Libre->value => 'available',
            EstadoMesa::Ocupada->value => 'occupied',
            EstadoMesa::PorLimpiar->value => 'cleaning',
            default => 'disabled',
        };
    }

    /**
     * @param  list<object>  $candidatas
     * @return list<object>
     */
    private function armarCombinacionMinima(int $personas, array $candidatas): array
    {
        if ($candidatas === []) {
            return [];
        }

        usort($candidatas, static function (object $a, object $b): int {
            $porCapacidad = ((int) $b->capacidad) <=> ((int) $a->capacidad);
            if ($porCapacidad !== 0) {
                return $porCapacidad;
            }
            $porY = ((float) ($a->posicion_y ?? 0)) <=> ((float) ($b->posicion_y ?? 0));
            if ($porY !== 0) {
                return $porY;
            }
            $porX = ((float) ($a->posicion_x ?? 0)) <=> ((float) ($b->posicion_x ?? 0));
            if ($porX !== 0) {
                return $porX;
            }

            return ((int) $a->id) <=> ((int) $b->id);
        });

        $seleccionadas = [];
        $acumulado = 0;
        foreach ($candidatas as $mesa) {
            $seleccionadas[] = $mesa;
            $acumulado += (int) $mesa->capacidad;
            if ($acumulado >= $personas) {
                usort($seleccionadas, static fn (object $x, object $y): int => ((int) $x->id) <=> ((int) $y->id));

                return $seleccionadas;
            }
        }

        return [];
    }

    /**
     * @return array{
     *     hoy: string,
     *     ahora_servidor: string,
     *     fecha: string,
     *     hora: ?string,
     *     personas: int,
     *     habilitadas: bool,
     *     cerrado: bool,
     *     apertura: ?string,
     *     cierre: ?string,
     *     duracion_consumo: int,
     *     limpieza_minutos: int,
     *     duracion_bloqueo: int,
     *     tolerancia_minutos: int,
     *     retencion_minutos: int,
     *     anticipo_por_mesa: float,
     *     pasarela_disponible: bool,
     *     horarios_disponibles: list<string>,
     *     franjas: list<array<string, mixed>>,
     *     mesas: list<array<string, mixed>>,
     *     combinacion_sugerida: list<object>
     * }
     */
    private function calcularDisponibilidad(string $fecha, ?string $hora, int $personas): array
    {
        Validator::make(
            ['date' => $fecha, 'time' => $hora, 'people' => $personas],
            [
                'date' => ['required', 'date_format:Y-m-d'],
                'time' => ['nullable', 'date_format:H:i'],
                'people' => ['required', 'integer', 'min:1', 'max:40'],
            ],
        )->validate();

        $ahoraLima = CarbonImmutable::now(self::ZONA_HORARIA);
        $ahoraUtc = $ahoraLima->utc();
        $configuracion = $this->parametros->reservas();

        if ($fecha < $ahoraLima->toDateString()) {
            throw ValidationException::withMessages([
                'date' => ['Elige hoy o una fecha futura.'],
            ]);
        }

        $maxDias = max(1, (int) ($configuracion['max_dias_anticipacion'] ?? 30));
        if ($fecha > $ahoraLima->addDays($maxDias)->toDateString()) {
            throw ValidationException::withMessages([
                'date' => ["Solo puedes reservar con hasta {$maxDias} días de anticipación."],
            ]);
        }

        $duracionConsumo = $this->duracionConsumo($personas);
        $limpiezaMinutos = $this->margenLimpieza();
        $duracionBloqueo = $duracionConsumo + $limpiezaMinutos;
        $habilitadas = (bool) ($configuracion['habilitadas'] ?? true);
        $anticipoPorMesa = round((float) ($configuracion['anticipo_monto'] ?? 10.0), 2);
        $toleranciaMinutos = max(0, (int) ($configuracion['tolerancia_minutos'] ?? 15));
        $retencionMinutos = max(1, (int) ($configuracion['retencion_minutos'] ?? 10));
        $minAnticipacion = max(0, (int) ($configuracion['min_minutos_anticipacion'] ?? 30));
        $pasarelaDisponible = $this->pasarelaDisponible();

        $fechaLima = CarbonImmutable::createFromFormat('!Y-m-d', $fecha, self::ZONA_HORARIA);
        $diaIso = (string) $fechaLima->dayOfWeekIso;
        $franjaDia = $this->parametros->horario()[$diaIso] ?? null;
        $cerrado = ! $habilitadas || $franjaDia === null || ! empty($franjaDia['cerrado']);

        if ($cerrado) {
            return [
                'hoy' => $ahoraLima->toDateString(),
                'ahora_servidor' => $ahoraLima->toIso8601String(),
                'fecha' => $fecha,
                'hora' => null,
                'personas' => $personas,
                'habilitadas' => $habilitadas,
                'cerrado' => true,
                'apertura' => null,
                'cierre' => null,
                'duracion_consumo' => $duracionConsumo,
                'limpieza_minutos' => $limpiezaMinutos,
                'duracion_bloqueo' => $duracionBloqueo,
                'tolerancia_minutos' => $toleranciaMinutos,
                'retencion_minutos' => $retencionMinutos,
                'anticipo_por_mesa' => $anticipoPorMesa,
                'pasarela_disponible' => $pasarelaDisponible,
                'horarios_disponibles' => [],
                'franjas' => [],
                'mesas' => [],
                'combinacion_sugerida' => [],
            ];
        }

        $abreTexto = substr((string) ($franjaDia['abre'] ?? '09:00'), 0, 5);
        $cierraTexto = substr((string) ($franjaDia['cierra'] ?? '17:00'), 0, 5);
        $aperturaLima = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$fecha} {$abreTexto}", self::ZONA_HORARIA);
        $cierreLima = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$fecha} {$cierraTexto}", self::ZONA_HORARIA);
        if ($cierreLima->lessThanOrEqualTo($aperturaLima)) {
            $cierreLima = $cierreLima->addDay();
        }

        $mesasActivas = $this->mesasActivas();
        $inicioDiaUtc = $aperturaLima->utc();
        $finDiaUtc = $cierreLima->addMinutes($limpiezaMinutos)->utc();

        $bloqueosDia = DB::table('bloqueos_mesa as b')
            ->join('reservas as r', 'r.id', '=', 'b.reserva_id')
            ->where('b.inicio_en', '<', $finDiaUtc)
            ->where('b.fin_en', '>', $inicioDiaUtc)
            ->whereNotIn('r.estado', [
                EstadoReserva::Cancelada->value,
                EstadoReserva::Expirada->value,
                EstadoReserva::Finalizada->value,
            ])
            ->where(static function ($consulta) use ($ahoraUtc): void {
                $consulta->where('b.estado', EstadoBloqueoMesa::Confirmado->value)
                    ->orWhere(static function ($subconsulta) use ($ahoraUtc): void {
                        $subconsulta->where('b.estado', EstadoBloqueoMesa::Retenido->value)
                            ->where('r.estado', EstadoReserva::Retenida->value)
                            ->whereNotNull('r.retencion_expira_en')
                            ->where('r.retencion_expira_en', '>', $ahoraUtc);
                    });
            })
            ->get(['b.mesa_id', 'b.inicio_en', 'b.fin_en'])
            ->map(static fn (object $fila): array => [
                'mesa_id' => (int) $fila->mesa_id,
                'inicio' => CarbonImmutable::parse((string) $fila->inicio_en, 'UTC'),
                'fin' => CarbonImmutable::parse((string) $fila->fin_en, 'UTC'),
            ])
            ->all();

        $ocupacionesActivas = DB::table('ocupaciones_mesa')
            ->whereNull('fin_en')
            ->get(['mesa_id', 'inicio_en'])
            ->map(static fn (object $fila): array => [
                'mesa_id' => (int) $fila->mesa_id,
                'inicio' => CarbonImmutable::parse((string) $fila->inicio_en, 'UTC'),
            ])
            ->all();

        $instanteMinimoLima = $ahoraLima->addMinutes($minAnticipacion);
        $horariosDisponibles = [];
        $franjas = [];

        for ($cursor = $aperturaLima; $cursor->addMinutes($duracionConsumo)->lessThanOrEqualTo($cierreLima); $cursor = $cursor->addMinutes(30)) {
            if ($cursor->toDateString() !== $fecha) {
                continue;
            }
            if ($fecha === $ahoraLima->toDateString() && $cursor->lessThan($instanteMinimoLima)) {
                continue;
            }

            $inicioFranjaUtc = $cursor->utc();
            $finBloqueoFranjaUtc = $inicioFranjaUtc->addMinutes($duracionBloqueo);
            $libresEnFranja = $this->filtrarMesasLibresEnMemoria(
                $mesasActivas,
                $bloqueosDia,
                $ocupacionesActivas,
                $inicioFranjaUtc,
                $finBloqueoFranjaUtc,
                $ahoraUtc,
                $limpiezaMinutos,
            );
            $combinacion = $this->seleccionarCombinacion($personas, $libresEnFranja);
            $disponibleEnFranja = $combinacion !== [];
            $horaSlot = $cursor->format('H:i');

            if ($disponibleEnFranja) {
                $horariosDisponibles[] = $horaSlot;
            }

            $franjas[] = [
                'hora' => $horaSlot,
                'inicio_en' => $inicioFranjaUtc->toIso8601String(),
                'fin_en' => $inicioFranjaUtc->addMinutes($duracionConsumo)->toIso8601String(),
                'disponible' => $disponibleEnFranja,
                'mesas_libres' => count($libresEnFranja),
            ];
        }

        $horaSeleccionada = null;
        $mesasDetalle = [];
        $combinacionSugerida = [];

        if ($hora !== null && $hora !== '') {
            $candidatoLima = CarbonImmutable::createFromFormat('!Y-m-d H:i', "{$fecha} {$hora}", self::ZONA_HORARIA);
            $dentroDeHorario = $candidatoLima->greaterThanOrEqualTo($aperturaLima)
                && $candidatoLima->addMinutes($duracionConsumo)->lessThanOrEqualTo($cierreLima)
                && ($fecha > $ahoraLima->toDateString() || $candidatoLima->greaterThanOrEqualTo($instanteMinimoLima));

            if ($dentroDeHorario) {
                $horaSeleccionada = $hora;
                $inicioSeleccionUtc = $candidatoLima->utc();
                $finBloqueoSeleccionUtc = $inicioSeleccionUtc->addMinutes($duracionBloqueo);
                $libresSeleccion = $this->filtrarMesasLibresEnMemoria(
                    $mesasActivas,
                    $bloqueosDia,
                    $ocupacionesActivas,
                    $inicioSeleccionUtc,
                    $finBloqueoSeleccionUtc,
                    $ahoraUtc,
                    $limpiezaMinutos,
                );
                $idsLibres = [];
                foreach ($libresSeleccion as $mesaLibre) {
                    $idsLibres[(int) $mesaLibre->id] = true;
                }

                $combinacionSugerida = $this->seleccionarCombinacion($personas, $libresSeleccion);

                foreach ($mesasActivas as $mesa) {
                    $id = (int) $mesa->id;
                    $numero = (int) (preg_replace('/\D+/', '', (string) $mesa->codigo) ?: $id);
                    $sector = $mesa->sector !== null && trim((string) $mesa->sector) !== ''
                        ? (string) $mesa->sector
                        : 'Salón principal';

                    $mesasDetalle[] = [
                        'id' => $id,
                        'codigo' => (string) $mesa->codigo,
                        'table_number' => $numero,
                        'label' => self::etiquetaMesa((string) $mesa->codigo),
                        'zone' => $sector,
                        'capacity' => (int) $mesa->capacidad,
                        'join_group' => $sector,
                        'estado' => (string) $mesa->estado,
                        'operational_status' => self::estadoOperativoLegacy((string) $mesa->estado),
                        'available' => isset($idsLibres[$id]),
                    ];
                }
            }
        }

        return [
            'hoy' => $ahoraLima->toDateString(),
            'ahora_servidor' => $ahoraLima->toIso8601String(),
            'fecha' => $fecha,
            'hora' => $horaSeleccionada,
            'personas' => $personas,
            'habilitadas' => $habilitadas,
            'cerrado' => false,
            'apertura' => $abreTexto,
            'cierre' => $cierraTexto,
            'duracion_consumo' => $duracionConsumo,
            'limpieza_minutos' => $limpiezaMinutos,
            'duracion_bloqueo' => $duracionBloqueo,
            'tolerancia_minutos' => $toleranciaMinutos,
            'retencion_minutos' => $retencionMinutos,
            'anticipo_por_mesa' => $anticipoPorMesa,
            'pasarela_disponible' => $pasarelaDisponible,
            'horarios_disponibles' => $horariosDisponibles,
            'franjas' => $franjas,
            'mesas' => $mesasDetalle,
            'combinacion_sugerida' => $combinacionSugerida,
        ];
    }

    /**
     * @param  list<object>  $mesasActivas
     * @param  list<array{mesa_id: int, inicio: CarbonImmutable, fin: CarbonImmutable}>  $bloqueosDia
     * @param  list<array{mesa_id: int, inicio: CarbonImmutable}>  $ocupacionesActivas
     * @return list<object>
     */
    private function filtrarMesasLibresEnMemoria(
        array $mesasActivas,
        array $bloqueosDia,
        array $ocupacionesActivas,
        CarbonImmutable $inicioUtc,
        CarbonImmutable $finBloqueoUtc,
        CarbonImmutable $ahoraUtc,
        int $limpiezaMinutos,
    ): array {
        $ocupadas = [];

        foreach ($bloqueosDia as $bloqueo) {
            if ($bloqueo['inicio']->lessThan($finBloqueoUtc) && $bloqueo['fin']->greaterThan($inicioUtc)) {
                $ocupadas[$bloqueo['mesa_id']] = true;
            }
        }

        $ventanaOcupacionActiva = $ahoraUtc->addMinutes(60 + $limpiezaMinutos);
        if ($inicioUtc->lessThan($ventanaOcupacionActiva) && $finBloqueoUtc->greaterThan($ahoraUtc)) {
            foreach ($ocupacionesActivas as $ocupacion) {
                if ($ocupacion['inicio']->lessThan($finBloqueoUtc)) {
                    $ocupadas[$ocupacion['mesa_id']] = true;
                }
            }
        }

        $solapaLimpiezaActual = $inicioUtc->lessThan($ahoraUtc->addMinutes($limpiezaMinutos))
            && $finBloqueoUtc->greaterThan($ahoraUtc);

        $libres = [];
        foreach ($mesasActivas as $mesa) {
            $id = (int) $mesa->id;
            if (isset($ocupadas[$id])) {
                continue;
            }
            if ($solapaLimpiezaActual && in_array((string) $mesa->estado, [EstadoMesa::Ocupada->value, EstadoMesa::PorLimpiar->value], true)) {
                continue;
            }
            $libres[] = $mesa;
        }

        return $libres;
    }

    private function pasarelaDisponible(): bool
    {
        if (app()->bound(PagosContrato::class)) {
            return app(PagosContrato::class)->disponiblePasarela();
        }

        return (string) config('services.niubiz.merchant_id', '') !== '';
    }
}
