<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Idempotencia;
use App\Services\Compartido\IdentidadService;
use App\Services\Pagos\PagoService;
use App\Services\Reservas\DisponibilidadReservaService;
use App\Services\Reservas\MesaAdminService;
use App\Services\Reservas\ReservaService;
use App\Services\Salon\SalonService;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoSolicitudAtencion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservasSalonApiController extends Controller
{
    public function disponibilidad(Request $request, DisponibilidadReservaService $disponibilidad): JsonResponse
    {
        $datos = $request->validate([
            'fecha' => ['required_without:date', 'nullable', 'date_format:Y-m-d'],
            'date' => ['required_without:fecha', 'nullable', 'date_format:Y-m-d'],
            'hora' => ['nullable', 'date_format:H:i'],
            'time' => ['nullable', 'date_format:H:i'],
            'personas' => ['sometimes', 'integer', 'min:1', 'max:48'],
            'people' => ['sometimes', 'integer', 'min:1', 'max:48'],
        ]);

        $fecha = (string) ($datos['fecha'] ?? $datos['date']);
        $hora = $datos['hora'] ?? $datos['time'] ?? null;
        $personas = (int) ($datos['personas'] ?? $datos['people'] ?? 2);

        return ApiRespuesta::ok($disponibilidad->consultarApi($fecha, $hora, $personas));
    }

    public function crearReserva(
        Request $request,
        ReservaService $reservas,
        Idempotencia $idempotencia,
        IdentidadService $identidad,
    ): JsonResponse {
        $clave = trim((string) $request->header('Idempotency-Key', ''));
        if ($clave === '') {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Envía una clave de idempotencia.']);
        }

        $actor = $identidad->actor($request);
        if ($actor !== null) {
            abort_unless($actor->puede(Permiso::ReservaCrear), 403, 'No tienes permiso para crear reservas.');
        }

        $reserva = $idempotencia->ejecutar(
            'reserva.crear',
            $clave,
            $request->all(),
            fn (): array => $reservas->crearRetencion($request->all(), $actor),
        );

        return ApiRespuesta::ok($reservas->formatearParaApiV1($reserva), 201);
    }

    public function listarReservas(
        Request $request,
        IdentidadService $identidad,
        ReservaService $reservas,
    ): JsonResponse {
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $pagina = max(1, (int) $request->query('page', 1));
        $porPagina = min(50, max(5, (int) $request->query('per_page', 15)));

        $consulta = DB::table('reservas')->orderByDesc('id');
        if ($actor->clienteId !== null && ! $actor->esPersonal()) {
            $consulta->where('cliente_id', $actor->clienteId);
        } else {
            abort_unless($actor->puede(Permiso::ReservaVer), 403);
        }

        $filas = $consulta->offset(($pagina - 1) * $porPagina)->limit($porPagina + 1)->pluck('id')->all();
        $hayMas = count($filas) > $porPagina;
        $ids = array_slice($filas, 0, $porPagina);

        $items = array_map(
            fn ($rid): array => $reservas->formatearParaApiV1($reservas->obtenerDetalle((int) $rid, $actor)),
            $ids,
        );

        return ApiRespuesta::paginada($items, $pagina, $porPagina, $hayMas);
    }

    public function detalleReserva(
        string $id,
        Request $request,
        ReservaService $reservas,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $detalle = $reservas->obtenerDetalle((int) $id, $actor);

        return ApiRespuesta::ok($reservas->formatearParaApiV1($detalle));
    }

    public function confirmarReserva(
        string $id,
        Request $request,
        ReservaService $reservas,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $confirmada = $reservas->confirmarReserva((int) $id, $actor);

        return ApiRespuesta::ok($reservas->formatearParaApiV1($confirmada));
    }

    public function iniciarPagoReserva(
        string $id,
        Request $request,
        PagoService $pagos,
        ReservaService $reservas,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $clave = trim((string) $request->header('Idempotency-Key', ''));
        if ($clave === '') {
            throw ValidationException::withMessages(['Idempotency-Key' => 'Envía una clave de idempotencia.']);
        }

        $reservas->obtenerDetalle((int) $id, $actor);
        $pago = $pagos->iniciarPagoReserva((int) $id, $clave);

        return ApiRespuesta::ok([
            'pago_id' => (string) $pago['pago_id'],
            'intento_id' => (string) $pago['intento_id'],
            'referencia' => $pago['referencia'],
            'monto' => $pago['monto'],
            'moneda' => 'PEN',
            'estado' => $pago['estado'],
            'checkout_url' => $pago['checkout_url'],
        ], 201);
    }

    public function cancelarReserva(
        string $id,
        Request $request,
        ReservaService $reservas,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $cancelada = $reservas->cancelarReserva((int) $id, $actor, $request->input('motivo', $request->input('reason')));

        return ApiRespuesta::ok($reservas->formatearParaApiV1($cancelada));
    }

    public function listarMesas(
        Request $request,
        IdentidadService $identidad,
        SalonService $salon,
        MesaAdminService $mesas,
    ): JsonResponse {
        $qrToken = trim((string) $request->query('qr', ''));
        if ($qrToken !== '') {
            return ApiRespuesta::ok($salon->vistaPreviaQr($qrToken));
        }

        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);
        abort_unless(
            $actor->puede(Permiso::MesaAtender) || $actor->puede(Permiso::MesaLimpiar) || $actor->puede(Permiso::ReservaVer),
            403,
        );

        $salon->asegurarCodigosQr();
        $resumen = array_map(static function (array $m): array {
            $m['id'] = (string) $m['id'];

            return $m;
        }, $mesas->resumenMesas());

        return ApiRespuesta::ok(['mesas' => $resumen]);
    }

    public function abrirSesionMesa(
        string $id,
        Request $request,
        SalonService $salon,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        abort_unless($actor !== null, 401);

        $reservaId = $request->filled('reserva_id') ? (int) $request->input('reserva_id') : null;
        $apertura = $salon->abrirSesionMesa((int) $id, $actor, $reservaId);

        return ApiRespuesta::ok([
            'sesion_id' => (string) $apertura['sesion_id'],
            'ocupacion_id' => (string) $apertura['ocupacion_id'],
            'cuenta_id' => (string) $apertura['cuenta_id'],
        ], 201);
    }

    public function unirParticipante(
        string $id,
        Request $request,
        SalonService $salon,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);

        if ($actor === null) {
            $qr = trim((string) $request->input('qr_codigo', ''));
            abort_if($qr === '', 401, 'Proporciona el código QR de la mesa o inicia sesión.');
            $participante = $salon->unirPorQr($qr, null);
        } elseif ($actor->esPersonal() && $actor->puede(Permiso::MesaAtender)) {
            $participante = $salon->unirParticipante((int) $id, null);
        } else {
            $qr = trim((string) $request->input('qr_codigo', ''));
            if ($qr !== '') {
                $participante = $salon->unirPorQr($qr, $actor);
            } else {
                $participante = $salon->unirParticipante((int) $id, $actor);
            }
        }

        return ApiRespuesta::ok([
            'participante_id' => (string) $participante['participante_id'],
            'sesion_id' => (string) $participante['sesion_id'],
            'mesa_id' => (string) $participante['mesa_id'],
            'token' => $participante['token'],
            'expira_en' => $participante['expira_en'],
        ], 201);
    }

    public function detalleSesion(
        string $id,
        Request $request,
        SalonService $salon,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $tokenMesa = $request->header('X-Dining-Token');
        $estado = $salon->estadoSesionAutorizado((int) $id, $identidad->actor($request), $tokenMesa);

        return ApiRespuesta::ok($estado);
    }

    public function solicitarAtencion(
        string $id,
        Request $request,
        SalonService $salon,
        IdentidadService $identidad,
    ): JsonResponse {
        abort_unless(ctype_digit($id), 404);
        $actor = $identidad->actor($request);
        $tokenMesa = $request->header('X-Dining-Token');

        if ($request->has('items') && is_array($request->input('items'))) {
            $clave = trim((string) $request->header('Idempotency-Key', ''));
            if ($clave === '') {
                throw ValidationException::withMessages(['Idempotency-Key' => 'Envía una clave de idempotencia.']);
            }
            $referencia = $tokenMesa !== null && trim($tokenMesa) !== '' ? $tokenMesa : 'sesion:'.$id;
            $comanda = $salon->enviarComanda($referencia, $request->input('items'), $clave, $actor);

            return ApiRespuesta::ok([
                'pedido_id' => (string) $comanda['pedido_id'],
                'sesion_id' => (string) $comanda['sesion_id'],
                'cuenta_id' => (string) $comanda['cuenta_id'],
                'estado' => $comanda['estado'],
                'total' => $comanda['total'],
                'preparaciones' => $comanda['preparaciones'],
            ], 201);
        }

        $tipoRaw = (string) $request->input('tipo', 'llamar_mozo');
        $tipo = TipoSolicitudAtencion::tryFrom($tipoRaw) ?? match ($tipoRaw) {
            'bill', 'cuenta' => TipoSolicitudAtencion::SolicitarCuenta,
            'help', 'consulta', 'ayuda' => TipoSolicitudAtencion::Ayuda,
            default => TipoSolicitudAtencion::LlamarMozo,
        };

        $solicitud = $salon->solicitarAtencion((int) $id, $tipo, $actor, $tokenMesa);

        return ApiRespuesta::ok([
            'solicitud_id' => (string) $solicitud['solicitud_id'],
            'sesion_id' => (string) $solicitud['sesion_id'],
            'tipo' => $solicitud['tipo'],
            'estado' => $solicitud['estado'],
            'sesion_estado' => $solicitud['sesion_estado'],
            'cuenta_estado' => $solicitud['cuenta_estado'],
        ], 201);
    }
}
