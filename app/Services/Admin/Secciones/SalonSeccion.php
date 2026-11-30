<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Salon\SalonService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoSolicitudAtencion;
use Illuminate\Http\Request;

/**
 * Sección operativa `salon` (M06): plano en vivo de mesas, apertura autorizada, atención y limpieza validada.
 */
class SalonSeccion implements SeccionAdmin
{
    public function __construct(private SalonService $salon) {}

    public function clave(): string
    {
        return 'salon';
    }

    public function titulo(): string
    {
        return 'Salón en vivo';
    }

    public function permiso(): Permiso
    {
        return Permiso::MesaAtender;
    }

    /**
     * @return list<Permiso>
     */
    public function permisosAdicionales(): array
    {
        return [Permiso::MesaLimpiar];
    }

    public function orden(): int
    {
        return 20;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        $this->salon->asegurarCodigosQr();

        return $this->salon->mapaSalonEnVivo($actor);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        $mesaId = (int) ($datos['mesa_id'] ?? $datos['table_id'] ?? 0);
        $sesionId = (int) ($datos['sesion_id'] ?? $datos['session_id'] ?? 0);

        return match ($accion) {
            'abrir_sesion', 'open_table' => [
                ...$this->salon->abrirSesionMesa($mesaId, $actor, isset($datos['reserva_id']) ? (int) $datos['reserva_id'] : null),
                'message' => 'Sesión de mesa habilitada correctamente.',
            ],
            'limpiar', 'clean' => [
                ...$this->salon->registrarLimpieza($mesaId, $actor),
                'message' => 'Limpieza validada y mesa liberada.',
            ],
            'habilitacion', 'maintenance' => [
                ...$this->salon->cambiarHabilitacionMesa($mesaId, $actor),
                'message' => 'Estado de habilitación de la mesa actualizado.',
            ],
            'atender_solicitud', 'acknowledge', 'resolve' => [
                ...$this->salon->atenderSolicitud((int) ($datos['solicitud_id'] ?? $datos['request_id'] ?? 0), $actor),
                'message' => 'Solicitud de atención gestionada.',
            ],
            'solicitar_cuenta', 'checkout' => [
                ...$this->salon->solicitarAtencion($sesionId, TipoSolicitudAtencion::SolicitarCuenta, $actor),
                'message' => 'Cuenta marcada como solicitada.',
            ],
            'reabrir', 'reopen' => [
                ...$this->salon->reabrirCuenta($sesionId, $actor),
                'message' => 'Cuenta reabierta.',
            ],
            'cerrar_sesion', 'close' => [
                ...$this->salon->cerrarSesion($sesionId, $actor),
                'message' => 'Sesión cerrada y mesa enviada a limpieza.',
            ],
            default => abort(422, "Acción de salón no soportada: {$accion}."),
        };
    }
}
