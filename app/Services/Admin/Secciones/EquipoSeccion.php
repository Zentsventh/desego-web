<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Personal\PersonalService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoAsignacionTurno;
use App\Support\Desego\Domain\EstadoSolicitudAusencia;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sección del panel administrativo para gestión de personal, turnos, asistencias y ausencias (M11).
 */
class EquipoSeccion implements SeccionAdmin
{
    public function __construct(private PersonalService $personal) {}

    public function clave(): string
    {
        return 'equipo';
    }

    public function titulo(): string
    {
        return 'Personal y turnos';
    }

    public function permiso(): Permiso
    {
        return Permiso::PersonalConsultar;
    }

    public function orden(): int
    {
        return 160;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        return $this->personal->resumenPanel($actor, $peticion->query());
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        return match ($accion) {
            'empleado.guardar', 'employee.save' => $this->personal->guardarEmpleado($actor, $datos),
            'empleado.estado', 'employee.status' => $this->cambiarEstado($datos, $actor),
            'empleado.inactivar', 'employee.delete' => $this->personal->cambiarEstadoEmpleado(
                $actor,
                (int) ($datos['id'] ?? 0),
                EstadoUsuario::Inactivo,
            ),
            'turno.guardar', 'shift.save' => $this->personal->guardarTurno($actor, $datos),
            'turno.asignar', 'assignment.save' => $this->personal->asignarTurno($actor, $datos),
            'asignacion.estado', 'assignment.status' => $this->cambiarEstadoAsignacion($datos, $actor),
            'asistencia.entrada', 'attendance.check_in' => $this->personal->registrarEntradaAsistencia(
                $actor,
                (int) ($datos['asignacion_id'] ?? $datos['id'] ?? 0),
                isset($datos['entrada_en']) ? (string) $datos['entrada_en'] : null,
                isset($datos['observacion']) ? (string) $datos['observacion'] : null,
            ),
            'asistencia.salida', 'attendance.check_out' => $this->personal->registrarSalidaAsistencia(
                $actor,
                (int) ($datos['asignacion_id'] ?? $datos['id'] ?? 0),
                isset($datos['salida_en']) ? (string) $datos['salida_en'] : null,
                isset($datos['observacion']) ? (string) $datos['observacion'] : null,
            ),
            'asistencia.registrar', 'attendance.save' => $this->personal->registrarAsistencia($actor, $datos),
            'ausencia.solicitar', 'absence.create' => $this->personal->solicitarAusencia($actor, $datos),
            'ausencia.resolver', 'absence.resolve' => $this->resolverAusencia($datos, $actor),
            default => throw ValidationException::withMessages([
                'action' => 'La acción solicitada en gestión de personal no es válida.',
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{id: int, estado: string, message: string}
     */
    private function cambiarEstado(array $datos, Actor $actor): array
    {
        $valorEstado = (string) ($datos['estado'] ?? $datos['status'] ?? '');
        $normalizado = match ($valorEstado) {
            'active' => EstadoUsuario::Activo->value,
            'inactive' => EstadoUsuario::Inactivo->value,
            'blocked' => EstadoUsuario::Bloqueado->value,
            default => $valorEstado,
        };
        $estado = EstadoUsuario::tryFrom($normalizado);
        if ($estado === null) {
            throw ValidationException::withMessages(['estado' => 'El estado indicado no es válido.']);
        }

        return $this->personal->cambiarEstadoEmpleado($actor, (int) ($datos['id'] ?? 0), $estado);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{id: int, estado: string, message: string}
     */
    private function cambiarEstadoAsignacion(array $datos, Actor $actor): array
    {
        $estado = EstadoAsignacionTurno::tryFrom((string) ($datos['estado'] ?? ''));
        if ($estado === null) {
            throw ValidationException::withMessages(['estado' => 'El estado de asignación no es válido.']);
        }

        return $this->personal->actualizarEstadoAsignacion($actor, (int) ($datos['id'] ?? 0), $estado);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{id: int, estado: string, message: string}
     */
    private function resolverAusencia(array $datos, Actor $actor): array
    {
        $decision = EstadoSolicitudAusencia::tryFrom((string) ($datos['estado'] ?? $datos['decision'] ?? ''));
        if ($decision === null) {
            throw ValidationException::withMessages(['estado' => 'La decisión sobre la solicitud de ausencia no es válida.']);
        }

        return $this->personal->resolverAusencia($actor, (int) ($datos['id'] ?? 0), $decision);
    }
}
