<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Reservas\MesaAdminService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoReserva;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;

/**
 * Sección administrativa `reservas` del panel web (`Permiso::ReservaVer`).
 */
class ReservasSeccion implements SeccionAdmin
{
    public function __construct(
        private ReservaService $reservas,
        private MesaAdminService $mesas,
    ) {}

    public function clave(): string
    {
        return 'reservas';
    }

    public function titulo(): string
    {
        return 'Reservas y mesas';
    }

    public function permiso(): Permiso
    {
        return Permiso::ReservaVer;
    }

    public function orden(): int
    {
        return 40;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        $listaReservas = $this->reservas->listarParaAdmin($peticion->only(['fecha', 'date', 'estado', 'status', 'buscar', 'search']));
        $listaMesas = $this->mesas->resumenMesas();
        $configuracion = $this->mesas->obtenerConfiguracion();

        $confirmadas = 0;
        $retenidas = 0;
        $atendidas = 0;
        foreach ($listaReservas as $item) {
            if ($item['estado'] === EstadoReserva::Confirmada->value) {
                $confirmadas++;
            } elseif ($item['estado'] === EstadoReserva::Retenida->value) {
                $retenidas++;
            } elseif ($item['estado'] === EstadoReserva::Atendida->value) {
                $atendidas++;
            }
        }

        $mesasActivas = count(array_filter(
            $listaMesas,
            static fn (array $m): bool => $m['estado'] !== EstadoMesa::Inactiva->value,
        ));
        $mesasLibres = count(array_filter(
            $listaMesas,
            static fn (array $m): bool => $m['effective_status'] === 'available',
        ));

        return [
            'reservations' => $listaReservas,
            'tables' => $listaMesas,
            'reservation_settings' => $configuracion,
            'summary' => [
                'reservations_count' => count($listaReservas),
                'active_tables' => $mesasActivas,
                'available_tables' => $mesasLibres,
                'reserved_tables' => $confirmadas + $retenidas + $atendidas,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message?: string}&array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        $id = (int) ($datos['id'] ?? $datos['reserva_id'] ?? 0);

        return match ($accion) {
            'crear', 'reservation.create' => $this->ejecutarCreacion($datos, $actor),
            'confirmar', 'reservation.confirm' => $this->reservas->confirmarReserva($id, $actor),
            'sentar', 'reservation.seat' => $this->reservas->sentarReserva(
                $id,
                isset($datos['mesa_id']) && $datos['mesa_id'] !== '' ? (int) $datos['mesa_id'] : (isset($datos['table_id']) && $datos['table_id'] !== '' ? (int) $datos['table_id'] : null),
                $actor,
            ),
            'finalizar', 'reservation.complete' => $this->reservas->finalizarReserva($id, $actor),
            'cancelar', 'reservation.cancel', 'reservation.delete' => $this->reservas->cancelarReserva($id, $actor, isset($datos['motivo']) ? (string) $datos['motivo'] : (isset($datos['reason']) ? (string) $datos['reason'] : null)),
            'reprogramar', 'reservation.reschedule' => $this->reservas->reprogramarReserva($id, $datos, $actor),
            'actualizar', 'reservation.update' => $this->ejecutarActualizacion($id, $datos, $actor),
            'reembolsar', 'reservation.refund' => $this->reservas->solicitarReembolso($id, (string) ($datos['motivo'] ?? $datos['reason'] ?? 'Reembolso administrativo'), $actor),
            'mesa.crear', 'table.create' => $this->mesas->crearMesa($datos, $actor),
            'mesa.actualizar', 'table.update' => $this->mesas->actualizarMesa((int) ($datos['mesa_id'] ?? $datos['id'] ?? 0), $datos, $actor),
            'configuracion.actualizar', 'config.update' => $this->mesas->actualizarConfiguracion($datos, $actor),
            default => abort(422, "Acción administrativa no soportada en reservas: {$accion}."),
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function ejecutarCreacion(array $datos, Actor $actor): array
    {
        abort_unless($actor->puede(Permiso::ReservaCrear), 403, 'No tienes permiso para registrar reservas.');

        $resultado = $this->reservas->crearRetencion([...$datos, 'confirmar_directo' => true], $actor);

        return [
            ...$resultado,
            'message' => $resultado['estado'] === EstadoReserva::Confirmada->value
                ? 'Reserva confirmada correctamente.'
                : 'Retención de reserva registrada a la espera del anticipo.',
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function ejecutarActualizacion(int $reservaId, array $datos, Actor $actor): array
    {
        $estadoSolicitado = trim((string) ($datos['estado'] ?? $datos['status'] ?? ''));
        if ($estadoSolicitado === 'No asistió') {
            return $this->reservas->registrarInasistencia($reservaId, $actor);
        }
        $estadoMapeado = match ($estadoSolicitado) {
            'Confirmada', EstadoReserva::Confirmada->value => EstadoReserva::Confirmada->value,
            'Sentada', EstadoReserva::Atendida->value => EstadoReserva::Atendida->value,
            'Completada', EstadoReserva::Finalizada->value => EstadoReserva::Finalizada->value,
            'Cancelada', EstadoReserva::Cancelada->value => EstadoReserva::Cancelada->value,
            default => '',
        };

        $actual = $this->reservas->obtenerDetalle($reservaId, $actor);

        if ($estadoMapeado !== '' && $estadoMapeado !== $actual['estado']) {
            return match ($estadoMapeado) {
                EstadoReserva::Confirmada->value => $this->reservas->confirmarReserva($reservaId, $actor),
                EstadoReserva::Atendida->value => $this->reservas->sentarReserva(
                    $reservaId,
                    isset($datos['mesa_id']) && $datos['mesa_id'] !== '' ? (int) $datos['mesa_id'] : (isset($datos['table_id']) && $datos['table_id'] !== '' ? (int) $datos['table_id'] : null),
                    $actor,
                ),
                EstadoReserva::Finalizada->value => $this->reservas->finalizarReserva($reservaId, $actor),
                EstadoReserva::Cancelada->value => $this->reservas->cancelarReserva(
                    $reservaId,
                    $actor,
                    isset($datos['motivo']) ? (string) $datos['motivo'] : (isset($datos['reason']) ? (string) $datos['reason'] : (isset($datos['notes']) ? (string) $datos['notes'] : null)),
                ),
                default => $this->reservas->reprogramarReserva($reservaId, $datos, $actor),
            };
        }

        return $this->reservas->reprogramarReserva($reservaId, $datos, $actor);
    }
}
