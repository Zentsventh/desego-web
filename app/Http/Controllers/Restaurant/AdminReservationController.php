<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Compartido\IdentidadService;
use App\Services\Reservas\MesaAdminService;
use App\Services\Reservas\ReservaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Permiso;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminReservationController extends Controller
{
    public function __construct(
        private IdentidadService $identidad,
        private ReservaService $reservas,
        private MesaAdminService $mesas,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->autorizar([Permiso::ReservaVer]);

        return response()->json([
            'ok' => true,
            'reservations' => $this->reservas->listarParaAdmin($request->all()),
        ]);
    }

    public function calendario(Request $request): JsonResponse
    {
        $this->autorizar([Permiso::ReservaVer]);

        try {
            $desde = $request->query('from') ? CarbonImmutable::parse((string) $request->query('from'), 'America/Lima')->startOfDay()->utc() : null;
            $hasta = $request->query('to') ? CarbonImmutable::parse((string) $request->query('to'), 'America/Lima')->endOfDay()->utc() : null;
        } catch (\Throwable) {
            abort(422, 'El rango de fechas del calendario no es válido.');
        }

        $lista = $this->reservas->calendarioParaAdmin($request->all());

        $eventos = array_values(array_filter($lista, static function (array $r) use ($desde, $hasta): bool {
            if (empty($r['reservation_at'])) {
                return false;
            }
            $instante = CarbonImmutable::parse((string) $r['reservation_at']);
            if ($desde !== null && $instante->lessThan($desde)) {
                return false;
            }
            if ($hasta !== null && $instante->greaterThan($hasta)) {
                return false;
            }

            return true;
        }));

        return response()->json([
            'ok' => true,
            'events' => $eventos,
        ]);
    }

    public function checkIn(int $id): JsonResponse
    {
        $actor = $this->autorizar([Permiso::MesaAtender]);

        return response()->json(['ok' => true, ...$this->reservas->sentarReserva($id, null, $actor)]);
    }

    public function asignarMesa(Request $request, int $id): JsonResponse
    {
        $actor = $this->autorizar([Permiso::ReservaCancelar]);
        $data = $request->validate([
            'table_ids' => ['required', 'array', 'min:1'],
            'table_ids.*' => ['integer', 'min:1'],
        ]);

        return response()->json(['ok' => true, ...$this->reservas->reprogramarReserva($id, $data, $actor)]);
    }

    public function sentar(Request $request, int $id): JsonResponse
    {
        $actor = $this->autorizar([Permiso::MesaAtender]);
        $mesaId = $request->filled('table_id') ? (int) $request->input('table_id') : null;

        return response()->json(['ok' => true, ...$this->reservas->sentarReserva($id, $mesaId, $actor)]);
    }

    public function finalizar(int $id): JsonResponse
    {
        $actor = $this->autorizar([Permiso::MesaAtender, Permiso::ReservaCancelar]);

        return response()->json(['ok' => true, ...$this->reservas->finalizarReserva($id, $actor)]);
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $actor = $this->autorizar([Permiso::ReservaCancelar]);

        return response()->json([
            'ok' => true,
            ...$this->reservas->cancelarReserva($id, $actor, (string) $request->input('reason', 'Cancelación desde panel')),
        ]);
    }

    public function reembolsar(Request $request, int $id): JsonResponse
    {
        $actor = $this->autorizar([Permiso::CajaConciliar, Permiso::CajaCobrar]);

        return response()->json([
            'ok' => true,
            ...$this->reservas->solicitarReembolso($id, (string) $request->input('reason', 'Reembolso autorizado'), $actor),
        ]);
    }

    public function mesas(): JsonResponse
    {
        $this->autorizar([Permiso::ReservaVer, Permiso::MesaAtender, Permiso::MesaLimpiar]);

        return response()->json([
            'ok' => true,
            'tables' => $this->mesas->resumenMesas(),
        ]);
    }

    public function crearMesa(Request $request): JsonResponse
    {
        $actor = $this->autorizar([Permiso::ConfiguracionAdministrar]);

        return response()->json($this->mesas->crearMesa($request->all(), $actor));
    }

    public function actualizarMesa(Request $request, int $id): JsonResponse
    {
        $actor = $this->autorizar([Permiso::ConfiguracionAdministrar, Permiso::MesaAtender]);

        return response()->json($this->mesas->actualizarMesa($id, $request->all(), $actor));
    }

    public function configuracion(): JsonResponse
    {
        $this->autorizar([Permiso::ReservaVer, Permiso::ConfiguracionAdministrar]);

        return response()->json([
            'ok' => true,
            'config' => $this->mesas->obtenerConfiguracion(),
        ]);
    }

    public function actualizarConfiguracion(Request $request): JsonResponse
    {
        $actor = $this->autorizar([Permiso::ConfiguracionAdministrar]);

        return response()->json($this->mesas->actualizarConfiguracion($request->all(), $actor));
    }

    /**
     * @param  list<Permiso>  $permisos
     */
    private function autorizar(array $permisos): Actor
    {
        $actor = $this->identidad->actor();
        abort_unless($actor !== null && $actor->esPersonal(), 403);

        foreach ($permisos as $permiso) {
            if ($actor->puede($permiso)) {
                return $actor;
            }
        }

        abort(403, 'No tienes permiso para realizar esta acción.');
    }
}
