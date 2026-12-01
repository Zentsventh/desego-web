<?php

namespace App\Services\Salon;

use App\Contracts\Desego\ComandasContrato;
use App\Contracts\Desego\PagosContrato;
use App\Contracts\Desego\SalonContrato;
use App\Models\Mesa;
use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\ParametrosNegocio;
use App\Services\Reservas\DisponibilidadReservaService;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoCuenta;
use App\Support\Desego\Domain\EstadoMesa;
use App\Support\Desego\Domain\EstadoPago;
use App\Support\Desego\Domain\EstadoParticipante;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\EstadoPreparacion;
use App\Support\Desego\Domain\EstadoReembolso;
use App\Support\Desego\Domain\EstadoSesionConsumo;
use App\Support\Desego\Domain\EstadoSolicitudAtencion;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoSolicitudAtencion;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Servicio de dominio M06: Salón, sesiones de consumo, ocupaciones, participantes QR,
 * solicitudes de atención y ciclo obligatorio de limpieza de mesas (RB-04).
 */
class SalonService implements SalonContrato
{
    public function __construct(
        private Auditoria $auditoria,
        private ParametrosNegocio $parametros,
    ) {}

    public function obtenerMesaPorToken(string $token): Mesa
    {
        $limpio = trim($token);
        if ($limpio === '') {
            throw new ModelNotFoundException('La mesa solicitada no existe.');
        }

        $mesa = Mesa::where('qr_codigo', $limpio)->first();
        if ($mesa === null) {
            throw (new ModelNotFoundException('La mesa solicitada no existe.'))->setModel(Mesa::class, [$limpio]);
        }

        return $mesa;
    }

    /**
     * Asegura que cada fila de `mesas` cuente con un `qr_codigo` único sin crear sesiones ni pedidos.
     */
    public function asegurarCodigosQr(): int
    {
        return DB::transaction(function (): int {
            if ((int) DB::table('mesas')->count() === 0) {
                for ($numero = 1; $numero <= 12; $numero++) {
                    $codigo = str_pad((string) $numero, 2, '0', STR_PAD_LEFT);
                    DB::table('mesas')->insert([
                        'codigo' => $codigo,
                        'capacidad' => 4,
                        'sector' => 'Salón principal',
                        'posicion_x' => (($numero - 1) % 4) + 1,
                        'posicion_y' => intdiv($numero - 1, 4) + 1,
                        'qr_codigo' => $this->generarQrUnico(),
                        'estado' => EstadoMesa::Libre->value,
                    ]);
                }
            }

            $mesas = DB::table('mesas')->orderBy('id')->lockForUpdate()->get(['id', 'qr_codigo']);
            $vistos = [];
            $actualizadas = 0;

            foreach ($mesas as $mesa) {
                $actual = trim((string) ($mesa->qr_codigo ?? ''));
                if ($actual === '' || isset($vistos[$actual])) {
                    $nuevo = $this->generarQrUnico();
                    DB::table('mesas')->where('id', $mesa->id)->update(['qr_codigo' => $nuevo]);
                    $vistos[$nuevo] = true;
                    $actualizadas++;
                } else {
                    $vistos[$actual] = true;
                }
            }

            return $mesas->count() > 0 ? $mesas->count() : 12;
        });
    }

    /**
     * Consulta pública por código QR de mesa. Jamás abre sesión ni ocupa la mesa por sí sola (RB-04).
     *
     * @return array{
     *     ok: bool,
     *     mesa: array{id: int, codigo: string, numero: int, etiqueta: string, capacidad: int, sector: ?string, estado: string},
     *     ocupada: bool,
     *     sesion_abierta: bool,
     *     requiere_apertura_personal: bool,
     *     table: array{id: int, number: int, label: string, capacity: int, zone: ?string, status: string},
     *     occupied: bool,
     *     can_join: bool,
     *     maintenance: bool
     * }
     */
    public function vistaPreviaQr(string $qrCodigo): array
    {
        $limpio = trim($qrCodigo);
        if ($limpio === '') {
            abort(404, 'El código QR de esta mesa no está disponible.');
        }

        $mesa = DB::table('mesas')->where('qr_codigo', $limpio)->first();
        if ($mesa === null) {
            abort(404, 'El código QR de esta mesa no está disponible.');
        }

        $ocupacion = DB::table('ocupaciones_mesa')
            ->join('sesiones_consumo', 'sesiones_consumo.id', '=', 'ocupaciones_mesa.sesion_id')
            ->where('ocupaciones_mesa.mesa_id', $mesa->id)
            ->whereNull('ocupaciones_mesa.fin_en')
            ->select([
                'ocupaciones_mesa.id as ocupacion_id',
                'sesiones_consumo.id as sesion_id',
                'sesiones_consumo.estado as sesion_estado',
            ])
            ->first();

        $numero = $this->numeroMesa((string) $mesa->codigo, (int) $mesa->id);
        $etiqueta = $this->etiquetaMesa((string) $mesa->codigo);
        $tieneOcupacionActiva = $ocupacion !== null;
        $sesionAbierta = $ocupacion !== null && $ocupacion->sesion_estado === EstadoSesionConsumo::Abierta->value;
        $inactiva = $mesa->estado === EstadoMesa::Inactiva->value;
        $puedeAbrirPorQr = ! $tieneOcupacionActiva
            && $mesa->estado === EstadoMesa::Libre->value
            && ! $this->mesaBloqueadaParaIngresoQr((int) $mesa->id);
        $puedeIngresar = ! $inactiva && ($sesionAbierta || $puedeAbrirPorQr);

        return [
            'ok' => true,
            'mesa' => [
                'id' => (int) $mesa->id,
                'codigo' => (string) $mesa->codigo,
                'numero' => $numero,
                'etiqueta' => $etiqueta,
                'capacidad' => (int) $mesa->capacidad,
                'sector' => $mesa->sector !== null ? (string) $mesa->sector : null,
                'estado' => (string) $mesa->estado,
            ],
            'ocupada' => $tieneOcupacionActiva,
            'sesion_abierta' => $sesionAbierta,
            'requiere_apertura_personal' => ! $puedeIngresar,
            'table' => [
                'id' => (int) $mesa->id,
                'number' => $numero,
                'label' => $etiqueta,
                'capacity' => (int) $mesa->capacidad,
                'zone' => $mesa->sector !== null ? (string) $mesa->sector : null,
                'status' => (string) $mesa->estado,
            ],
            'occupied' => $tieneOcupacionActiva,
            'can_join' => $puedeIngresar,
            'maintenance' => $inactiva,
        ];
    }

    /**
     * Abre una sesión de consumo autorizada por personal con `mesa.atender`.
     *
     * @return array{sesion_id: int, ocupacion_id: int, cuenta_id: int}
     */
    public function abrirSesionMesa(int $mesaId, Actor $actor, ?int $reservaId = null): array
    {
        if (! $actor->puede(Permiso::MesaAtender)) {
            abort(403, 'No tienes permiso para abrir sesiones de mesa.');
        }

        return DB::transaction(function () use ($mesaId, $actor, $reservaId): array {
            $mesa = DB::table('mesas')->where('id', $mesaId)->lockForUpdate()->first();
            if ($mesa === null) {
                abort(404, 'La mesa solicitada no existe.');
            }

            return $this->crearSesionMesa($mesa, $actor, $reservaId);
        }, 3);
    }

    /** @return array{sesion_id: int, ocupacion_id: int, cuenta_id: int} */
    private function crearSesionMesa(object $mesa, ?Actor $actor, ?int $reservaId, bool $porQr = false): array
    {
        $mesaId = (int) $mesa->id;
        if ($mesa->estado === EstadoMesa::PorLimpiar->value) {
            abort(409, 'La mesa está pendiente de limpieza. Registra la limpieza validada antes de ocuparla.');
        }
        if ($mesa->estado === EstadoMesa::Ocupada->value) {
            abort(409, 'La mesa ya se encuentra ocupada.');
        }
        if ($mesa->estado !== EstadoMesa::Libre->value) {
            abort(409, 'La mesa no se encuentra habilitada para atención.');
        }

        $ocupacionActiva = DB::table('ocupaciones_mesa')
            ->where('mesa_id', $mesaId)
            ->whereNull('fin_en')
            ->lockForUpdate()
            ->exists();

        if ($ocupacionActiva) {
            abort(409, 'La mesa ya cuenta con una ocupación activa.');
        }

        $clienteId = null;
        if ($reservaId !== null) {
            $reserva = DB::table('reservas')->where('id', $reservaId)->lockForUpdate()->first();
            if ($reserva === null) {
                abort(404, 'La reserva indicada no existe.');
            }
            $clienteId = $reserva->cliente_id !== null ? (int) $reserva->cliente_id : null;
        }

        $ahora = CarbonImmutable::now('UTC');
        $ahoraSql = $this->formatoUtc($ahora);

        $sesionId = (int) DB::table('sesiones_consumo')->insertGetId([
            'reserva_id' => $reservaId,
            'abierta_por' => $porQr ? null : $actor?->usuarioId,
            'estado' => EstadoSesionConsumo::Abierta->value,
            'abierta_en' => $ahoraSql,
            'cerrada_en' => null,
        ]);

        $ocupacionId = (int) DB::table('ocupaciones_mesa')->insertGetId([
            'sesion_id' => $sesionId,
            'mesa_id' => $mesaId,
            'validada_por' => $porQr ? null : $actor?->usuarioId,
            'inicio_en' => $ahoraSql,
            'fin_en' => null,
        ]);

        $cuentaId = (int) DB::table('cuentas')->insertGetId([
            'sesion_id' => $sesionId,
            'cliente_id' => $clienteId,
            'estado' => EstadoCuenta::Abierta->value,
            'abierta_en' => $ahoraSql,
            'cerrada_en' => null,
        ]);

        DB::table('mesas')->where('id', $mesaId)->update([
            'estado' => EstadoMesa::Ocupada->value,
        ]);

        if ($porQr) {
            DB::table('solicitudes_atencion')->insert([
                'sesion_id' => $sesionId,
                'tipo' => TipoSolicitudAtencion::LlegadaQr->value,
                'estado' => EstadoSolicitudAtencion::Pendiente->value,
                'solicitada_en' => $ahoraSql,
            ]);
        }

        $this->auditoria->registrar(
            $actor?->usuarioId,
            'salon.sesion_abierta',
            'sesiones_consumo',
            $sesionId,
            [
                'mesa_id' => $mesaId,
                'ocupacion_id' => $ocupacionId,
                'cuenta_id' => $cuentaId,
                'reserva_id' => $reservaId,
                'por_qr' => $porQr,
            ],
        );

        return [
            'sesion_id' => $sesionId,
            'ocupacion_id' => $ocupacionId,
            'cuenta_id' => $cuentaId,
        ];
    }

    /**
     * Registra un participante en una sesión abierta con una ocupación activa.
     * Guarda únicamente el hash SHA-256 del token y devuelve el token en claro una sola vez.
     *
     * @return array{participante_id: int, sesion_id: int, mesa_id: int, token: string, expira_en: string}
     */
    public function unirParticipante(int $sesionId, ?Actor $actorCliente = null, ?string $nombre = null): array
    {
        return DB::transaction(function () use ($sesionId, $actorCliente, $nombre): array {
            $sesion = DB::table('sesiones_consumo')->where('id', $sesionId)->lockForUpdate()->first();
            if ($sesion === null) {
                abort(404, 'La sesión de consumo solicitada no existe.');
            }
            if ($sesion->estado !== EstadoSesionConsumo::Abierta->value) {
                abort(409, 'La sesión de esta mesa no admite nuevos participantes en su estado actual.');
            }

            $ocupacion = DB::table('ocupaciones_mesa')
                ->where('sesion_id', $sesionId)
                ->whereNull('fin_en')
                ->lockForUpdate()
                ->first();

            if ($ocupacion === null) {
                abort(409, 'La sesión ya no tiene una ocupación activa.');
            }

            $vigenciaMinutos = max(15, (int) ($this->parametros->salon()['participante_vigencia_minutos'] ?? 240));
            $expiraEn = CarbonImmutable::now('UTC')->addMinutes($vigenciaMinutos);
            $tokenClaro = Str::random(48);
            $tokenHash = hash('sha256', $tokenClaro);

            $participanteId = (int) DB::table('participantes_sesion')->insertGetId([
                'sesion_id' => $sesionId,
                'cliente_id' => $actorCliente?->clienteId,
                'nombre' => $nombre,
                'token_hash' => $tokenHash,
                'expira_en' => $this->formatoUtc($expiraEn),
                'estado' => EstadoParticipante::Activo->value,
            ]);

            $this->auditoria->registrar(
                $actorCliente?->usuarioId,
                'salon.participante_unido',
                'participantes_sesion',
                $participanteId,
                [
                    'sesion_id' => $sesionId,
                    'mesa_id' => (int) $ocupacion->mesa_id,
                    'cliente_id' => $actorCliente?->clienteId,
                ],
            );

            return [
                'participante_id' => $participanteId,
                'sesion_id' => $sesionId,
                'mesa_id' => (int) $ocupacion->mesa_id,
                'token' => $tokenClaro,
                'expira_en' => (string) ApiRespuesta::fechaIso($expiraEn),
            ];
        });
    }

    /**
     * Abre una sesión para el ingreso web por QR o agrega al comensal a una sesión existente.
     *
     * @return array{participante_id: int, sesion_id: int, mesa_id: int, token: string, expira_en: string}
     */
    public function unirPorQr(string $qrCodigo, ?Actor $actorCliente = null, ?int $sesionEsperada = null, ?string $nombre = null): array
    {
        $limpio = trim($qrCodigo);
        if ($limpio === '') {
            abort(404, 'El código QR de esta mesa no está disponible.');
        }

        return DB::transaction(function () use ($limpio, $actorCliente, $sesionEsperada, $nombre): array {
            $mesa = DB::table('mesas')->where('qr_codigo', $limpio)->lockForUpdate()->first();
            abort_if($mesa === null, 404, 'El código QR de esta mesa no está disponible.');
            abort_if($mesa->estado === EstadoMesa::Inactiva->value, 409, 'Esta mesa no se encuentra habilitada para atención.');

            $sesionId = DB::table('ocupaciones_mesa')
                ->where('mesa_id', $mesa->id)
                ->whereNull('fin_en')
                ->value('sesion_id');

            abort_if($sesionEsperada !== null && (int) $sesionId !== $sesionEsperada, 403, 'El QR no corresponde a esta sesión de mesa.');

            if ($sesionId === null) {
                abort_if($mesa->estado === EstadoMesa::Libre->value && $this->mesaBloqueadaParaIngresoQr((int) $mesa->id), 409, 'Esta mesa está reservada. Consulta al personal o escanea el QR de otra mesa.');

                $sesionId = $this->crearSesionMesa($mesa, $actorCliente, null, porQr: true)['sesion_id'];
            }

            return $this->unirParticipante((int) $sesionId, $actorCliente, $nombre);
        }, 3);
    }

    private function mesaBloqueadaParaIngresoQr(int $mesaId): bool
    {
        $ahora = CarbonImmutable::now('UTC');
        $configuracion = $this->parametros->reservas();
        $finEstimado = $ahora->addMinutes($configuracion['duraciones']['1-2'] + $configuracion['limpieza_minutos']);
        $noDisponibles = app(DisponibilidadReservaService::class)->mapaMesasNoDisponibles($ahora, $finEstimado);

        return isset($noDisponibles[$mesaId]);
    }

    /**
     * Consulta el estado completo de la sesión a partir del token opaco del participante.
     *
     * @return array<string, mixed>
     */
    public function estadoSesionPorToken(string $tokenClaro): array
    {
        $participante = $this->resolverParticipanteActivo($tokenClaro);

        return $this->construirEstadoSesion(
            (int) $participante->sesion_id,
            (int) $participante->id,
            $participante->cliente_id !== null ? (int) $participante->cliente_id : null,
        );
    }

    /**
     * Consulta el estado completo de la sesión verificando autorización de personal, titular o token.
     *
     * @return array<string, mixed>
     */
    public function estadoSesionAutorizado(int $sesionId, ?Actor $actor, ?string $tokenClaro = null): array
    {
        $sesionExiste = DB::table('sesiones_consumo')->where('id', $sesionId)->exists();
        if (! $sesionExiste) {
            abort(404, 'La sesión de consumo solicitada no existe.');
        }

        $participanteId = null;
        $clienteId = $actor?->clienteId;
        $autorizado = false;

        if ($actor !== null && (
            $actor->puede(Permiso::MesaAtender)
            || $actor->puede(Permiso::CajaCobrar)
            || ($actor->esPersonal() && $actor->puede(Permiso::PedidoVer))
        )) {
            $autorizado = true;
        }

        if ($tokenClaro !== null && trim($tokenClaro) !== '') {
            $participante = $this->resolverParticipanteActivo($tokenClaro);
            if ((int) $participante->sesion_id !== $sesionId) {
                abort(403, 'El token de participante no corresponde a esta sesión de mesa.');
            }
            $participanteId = (int) $participante->id;
            $clienteId = $participante->cliente_id !== null ? (int) $participante->cliente_id : $clienteId;
            $autorizado = true;
        }

        if (! $autorizado && $actor !== null && $actor->clienteId !== null) {
            $participanteCliente = DB::table('participantes_sesion')
                ->where('sesion_id', $sesionId)
                ->where('cliente_id', $actor->clienteId)
                ->where('estado', EstadoParticipante::Activo->value)
                ->where('expira_en', '>', $this->formatoUtc(CarbonImmutable::now('UTC')))
                ->first();

            $esTitularCuenta = DB::table('cuentas')
                ->where('sesion_id', $sesionId)
                ->where('cliente_id', $actor->clienteId)
                ->exists();

            if ($participanteCliente !== null) {
                $participanteId = (int) $participanteCliente->id;
                $autorizado = true;
            } elseif ($esTitularCuenta) {
                $autorizado = true;
            }
        }

        if (! $autorizado) {
            if ($actor === null) {
                abort(401, 'Debes autenticarte o presentar un token válido de mesa.');
            }
            abort(403, 'No tienes autorización para consultar esta sesión de consumo.');
        }

        return $this->construirEstadoSesion($sesionId, $participanteId, $clienteId);
    }

    /**
     * Valida la sesión abierta (participante vigente con canal `qr` o personal con `comanda.crear` para `mozo`)
     * y delega el registro del pedido y sus preparaciones en {@see ComandasContrato::registrarPedidoSalon()}.
     *
     * @param  list<array{variante_id?: int, producto_id?: int, cantidad: int, observacion?: ?string, opciones?: list<array{opcion_id: int, cantidad?: int}>}>  $lineas
     * @return array{pedido_id: int, estado: string, total: string, preparaciones: int, sesion_id: int, cuenta_id: int, canal: string}
     */
    public function enviarComanda(string $tokenClaroOActor, array $lineas, string $claveIdempotencia, ?Actor $actor = null): array
    {
        if ($lineas === []) {
            abort(422, 'La comanda debe incluir al menos un producto.');
        }
        $claveLimpia = trim($claveIdempotencia);
        if ($claveLimpia === '') {
            abort(422, 'La clave de idempotencia es obligatoria.');
        }

        $referencia = trim($tokenClaroOActor);
        $esMozoAutorizado = $actor !== null && $actor->puede(Permiso::ComandaCrear);
        $participanteId = null;
        $creadoPorUsuarioId = $actor?->usuarioId;
        $canal = Canal::Qr->value;
        $sesionId = 0;

        if ($esMozoAutorizado && ($referencia === '' || ctype_digit($referencia) || str_starts_with($referencia, 'sesion:'))) {
            $idTexto = str_starts_with($referencia, 'sesion:') ? substr($referencia, 7) : $referencia;
            if (! ctype_digit($idTexto) || (int) $idTexto <= 0) {
                abort(422, 'Debes indicar la sesión de mesa para registrar la comanda del mozo.');
            }
            $sesionId = (int) $idTexto;
            $canal = Canal::Mozo->value;
        } elseif ($esMozoAutorizado && $referencia !== '') {
            $participante = $this->resolverParticipanteActivo($referencia);
            $sesionId = (int) $participante->sesion_id;
            $participanteId = (int) $participante->id;
            $canal = Canal::Mozo->value;
        } else {
            if ($referencia === '' || ctype_digit($referencia)) {
                if ($actor !== null) {
                    abort(403, 'No tienes permiso para registrar comandas de mozo.');
                }
                abort(401, 'Se requiere un token válido de participante de mesa.');
            }
            $participante = $this->resolverParticipanteActivo($referencia);
            $sesionId = (int) $participante->sesion_id;
            $participanteId = (int) $participante->id;
            $canal = Canal::Qr->value;
        }

        $sesion = DB::table('sesiones_consumo')->where('id', $sesionId)->first();
        if ($sesion === null) {
            abort(404, 'La sesión de consumo no existe.');
        }
        if ($sesion->estado !== EstadoSesionConsumo::Abierta->value) {
            abort(409, 'La sesión de la mesa no se encuentra abierta para agregar comandas.');
        }

        $ocupacionActiva = DB::table('ocupaciones_mesa')
            ->where('sesion_id', $sesionId)
            ->whereNull('fin_en')
            ->exists();
        if (! $ocupacionActiva) {
            abort(409, 'La mesa no tiene una ocupación activa.');
        }

        $cuenta = DB::table('cuentas')->where('sesion_id', $sesionId)->first();
        if ($cuenta === null || $cuenta->estado !== EstadoCuenta::Abierta->value) {
            abort(409, 'La cuenta de la sesión no admite nuevos pedidos en su estado actual.');
        }

        $resultado = app(ComandasContrato::class)->registrarPedidoSalon(
            cuentaId: (int) $cuenta->id,
            participanteId: $participanteId,
            creadoPorUsuarioId: $creadoPorUsuarioId,
            canal: $canal,
            claveIdempotencia: $claveLimpia,
            lineas: $lineas,
        );

        $this->auditoria->registrar(
            $creadoPorUsuarioId,
            'salon.comanda_enviada',
            'pedidos',
            (int) $resultado['pedido_id'],
            [
                'sesion_id' => $sesionId,
                'cuenta_id' => (int) $cuenta->id,
                'participante_id' => $participanteId,
                'canal' => $canal,
            ],
        );

        return [
            'pedido_id' => (int) $resultado['pedido_id'],
            'estado' => (string) $resultado['estado'],
            'total' => (string) $resultado['total'],
            'preparaciones' => (int) $resultado['preparaciones'],
            'sesion_id' => $sesionId,
            'cuenta_id' => (int) $cuenta->id,
            'canal' => $canal,
        ];
    }

    /**
     * Registra una solicitud de atención en una sesión activa.
     * Si el tipo es `solicitar_cuenta`, pasa sesión y cuenta a `cuenta_solicitada`.
     *
     * @return array{solicitud_id: int, sesion_id: int, tipo: string, estado: string, sesion_estado: string, cuenta_estado: string}
     */
    public function solicitarAtencion(
        int $sesionId,
        TipoSolicitudAtencion $tipo,
        ?Actor $actor = null,
        ?string $tokenClaro = null,
    ): array {
        abort_if($tipo === TipoSolicitudAtencion::LlegadaQr, 422, 'El aviso de llegada se genera automáticamente al abrir la mesa.');
        $esPersonalSalon = $actor !== null && $actor->puede(Permiso::MesaAtender);
        if (! $esPersonalSalon) {
            if ($tokenClaro !== null && trim($tokenClaro) !== '') {
                $participante = $this->resolverParticipanteActivo($tokenClaro);
                if ((int) $participante->sesion_id !== $sesionId) {
                    abort(403, 'El token de participante no corresponde a esta sesión.');
                }
            } elseif ($actor !== null && $actor->clienteId !== null) {
                $tieneParticipacion = DB::table('participantes_sesion')
                    ->where('sesion_id', $sesionId)
                    ->where('cliente_id', $actor->clienteId)
                    ->where('estado', EstadoParticipante::Activo->value)
                    ->where('expira_en', '>', $this->formatoUtc(CarbonImmutable::now('UTC')))
                    ->exists();
                if (! $tieneParticipacion) {
                    abort(403, 'No perteneces a esta sesión de consumo.');
                }
            } else {
                abort(401, 'Debes presentar un token de participante o iniciar sesión.');
            }
        }

        return DB::transaction(function () use ($sesionId, $tipo, $actor): array {
            $sesion = DB::table('sesiones_consumo')->where('id', $sesionId)->lockForUpdate()->first();
            if ($sesion === null) {
                abort(404, 'La sesión de consumo solicitada no existe.');
            }
            if ($sesion->estado === EstadoSesionConsumo::Cerrada->value) {
                abort(409, 'La sesión de consumo ya fue cerrada.');
            }

            $cuenta = DB::table('cuentas')->where('sesion_id', $sesionId)->lockForUpdate()->first();
            if ($cuenta === null) {
                abort(404, 'No se encontró la cuenta asociada a la sesión.');
            }

            $ahoraSql = $this->formatoUtc(CarbonImmutable::now('UTC'));
            $existente = DB::table('solicitudes_atencion')
                ->where('sesion_id', $sesionId)
                ->where('tipo', $tipo->value)
                ->whereIn('estado', [
                    EstadoSolicitudAtencion::Pendiente->value,
                    EstadoSolicitudAtencion::EnAtencion->value,
                ])
                ->lockForUpdate()
                ->first();

            if ($existente !== null) {
                $solicitudId = (int) $existente->id;
                $estadoSolicitud = (string) $existente->estado;
            } else {
                $solicitudId = (int) DB::table('solicitudes_atencion')->insertGetId([
                    'sesion_id' => $sesionId,
                    'tipo' => $tipo->value,
                    'estado' => EstadoSolicitudAtencion::Pendiente->value,
                    'solicitada_en' => $ahoraSql,
                    'atendida_por' => null,
                    'atendida_en' => null,
                ]);
                $estadoSolicitud = EstadoSolicitudAtencion::Pendiente->value;
            }

            $estadoSesion = (string) $sesion->estado;
            $estadoCuenta = (string) $cuenta->estado;

            if ($tipo === TipoSolicitudAtencion::SolicitarCuenta) {
                if ($estadoSesion === EstadoSesionConsumo::Abierta->value) {
                    $estadoSesion = EstadoSesionConsumo::CuentaSolicitada->value;
                    DB::table('sesiones_consumo')->where('id', $sesionId)->update([
                        'estado' => $estadoSesion,
                    ]);
                }
                if ($estadoCuenta === EstadoCuenta::Abierta->value) {
                    $estadoCuenta = EstadoCuenta::CuentaSolicitada->value;
                    DB::table('cuentas')->where('id', $cuenta->id)->update([
                        'estado' => $estadoCuenta,
                    ]);
                }
            }

            $this->auditoria->registrar(
                $actor?->usuarioId,
                'salon.atencion_solicitada',
                'solicitudes_atencion',
                $solicitudId,
                [
                    'sesion_id' => $sesionId,
                    'tipo' => $tipo->value,
                ],
            );

            return [
                'solicitud_id' => $solicitudId,
                'sesion_id' => $sesionId,
                'tipo' => $tipo->value,
                'estado' => $estadoSolicitud,
                'sesion_estado' => $estadoSesion,
                'cuenta_estado' => $estadoCuenta,
            ];
        });
    }

    /**
     * Marca una solicitud de atención como atendida por personal autorizado.
     * Si el tipo es `solicitar_cuenta`, asegura `cuenta_solicitada` en sesión y cuenta cuando estaban abiertas.
     *
     * @return array{solicitud_id: int, sesion_id: int, tipo: string, estado: string, atendida_por: int, sesion_estado: string, cuenta_estado: string}
     */
    public function atenderSolicitud(int $solicitudId, Actor $actor): array
    {
        if (! $actor->puede(Permiso::MesaAtender)) {
            abort(403, 'No tienes permiso para atender solicitudes de salón.');
        }

        return DB::transaction(function () use ($solicitudId, $actor): array {
            $solicitud = DB::table('solicitudes_atencion')->where('id', $solicitudId)->lockForUpdate()->first();
            if ($solicitud === null) {
                abort(404, 'La solicitud de atención no existe.');
            }
            if (in_array($solicitud->estado, [EstadoSolicitudAtencion::Atendida->value, EstadoSolicitudAtencion::Cancelada->value], true)) {
                abort(409, 'Esta solicitud de atención ya fue resuelta.');
            }

            $sesion = DB::table('sesiones_consumo')->where('id', $solicitud->sesion_id)->lockForUpdate()->first();
            $cuenta = DB::table('cuentas')->where('sesion_id', $solicitud->sesion_id)->lockForUpdate()->first();
            if ($sesion === null || $cuenta === null) {
                abort(404, 'No se encontró la sesión asociada a la solicitud.');
            }

            $ahoraSql = $this->formatoUtc(CarbonImmutable::now('UTC'));
            DB::table('solicitudes_atencion')->where('id', $solicitudId)->update([
                'estado' => EstadoSolicitudAtencion::Atendida->value,
                'atendida_por' => $actor->usuarioId,
                'atendida_en' => $ahoraSql,
            ]);

            $estadoSesion = (string) $sesion->estado;
            $estadoCuenta = (string) $cuenta->estado;

            if ($solicitud->tipo === TipoSolicitudAtencion::SolicitarCuenta->value) {
                if ($estadoSesion === EstadoSesionConsumo::Abierta->value) {
                    $estadoSesion = EstadoSesionConsumo::CuentaSolicitada->value;
                    DB::table('sesiones_consumo')->where('id', $sesion->id)->update([
                        'estado' => $estadoSesion,
                    ]);
                }
                if ($estadoCuenta === EstadoCuenta::Abierta->value) {
                    $estadoCuenta = EstadoCuenta::CuentaSolicitada->value;
                    DB::table('cuentas')->where('id', $cuenta->id)->update([
                        'estado' => $estadoCuenta,
                    ]);
                }
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                'salon.solicitud_atendida',
                'solicitudes_atencion',
                $solicitudId,
                [
                    'sesion_id' => (int) $sesion->id,
                    'tipo' => (string) $solicitud->tipo,
                ],
            );

            return [
                'solicitud_id' => $solicitudId,
                'sesion_id' => (int) $sesion->id,
                'tipo' => (string) $solicitud->tipo,
                'estado' => EstadoSolicitudAtencion::Atendida->value,
                'atendida_por' => $actor->usuarioId,
                'sesion_estado' => $estadoSesion,
                'cuenta_estado' => $estadoCuenta,
            ];
        });
    }

    /**
     * Reabre una sesión y cuenta en estado `cuenta_solicitada` para agregar nuevos pedidos.
     *
     * @return array{sesion_id: int, sesion_estado: string, cuenta_estado: string}
     */
    public function reabrirCuenta(int $sesionId, Actor $actor): array
    {
        if (! $actor->puede(Permiso::MesaAtender)) {
            abort(403, 'No tienes permiso para reabrir la cuenta de la mesa.');
        }

        return DB::transaction(function () use ($sesionId, $actor): array {
            $sesion = DB::table('sesiones_consumo')->where('id', $sesionId)->lockForUpdate()->first();
            $cuenta = DB::table('cuentas')->where('sesion_id', $sesionId)->lockForUpdate()->first();
            if ($sesion === null || $cuenta === null) {
                abort(404, 'La sesión de consumo no existe.');
            }
            if ($sesion->estado !== EstadoSesionConsumo::CuentaSolicitada->value) {
                abort(409, 'Solo se puede reabrir una cuenta solicitada que aún no esté cerrada.');
            }

            DB::table('sesiones_consumo')->where('id', $sesionId)->update([
                'estado' => EstadoSesionConsumo::Abierta->value,
            ]);
            if ($cuenta->estado === EstadoCuenta::CuentaSolicitada->value) {
                DB::table('cuentas')->where('id', $cuenta->id)->update([
                    'estado' => EstadoCuenta::Abierta->value,
                ]);
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                'salon.cuenta_reabierta',
                'sesiones_consumo',
                $sesionId,
                ['cuenta_id' => (int) $cuenta->id],
            );

            return [
                'sesion_id' => $sesionId,
                'sesion_estado' => EstadoSesionConsumo::Abierta->value,
                'cuenta_estado' => EstadoCuenta::Abierta->value,
            ];
        });
    }

    /**
     * Cierra la sesión de consumo verificando saldo exigible 0.00 y ausencia de preparaciones pendientes,
     * pasando la mesa obligatoriamente a `por_limpiar` (jamás a `libre` directo).
     *
     * @return array{sesion_id: int, mesa_id: int, cuenta_id: int, mesa_estado: string, sesion_estado: string, cuenta_estado: string}
     */
    public function cerrarSesion(int $sesionId, Actor $actor): array
    {
        if (! $actor->puede(Permiso::MesaAtender)) {
            abort(403, 'No tienes permiso para cerrar sesiones de mesa.');
        }

        return DB::transaction(function () use ($sesionId, $actor): array {
            $sesion = DB::table('sesiones_consumo')->where('id', $sesionId)->lockForUpdate()->first();
            if ($sesion === null) {
                abort(404, 'La sesión de consumo solicitada no existe.');
            }
            if ($sesion->estado === EstadoSesionConsumo::Cerrada->value) {
                abort(409, 'La sesión de consumo ya se encuentra cerrada.');
            }

            $ocupacion = DB::table('ocupaciones_mesa')
                ->where('sesion_id', $sesionId)
                ->whereNull('fin_en')
                ->lockForUpdate()
                ->first();

            if ($ocupacion === null) {
                abort(409, 'La sesión no registra una ocupación activa.');
            }

            $mesa = DB::table('mesas')->where('id', $ocupacion->mesa_id)->lockForUpdate()->first();
            $cuenta = DB::table('cuentas')->where('sesion_id', $sesionId)->lockForUpdate()->first();
            if ($mesa === null || $cuenta === null) {
                abort(404, 'No se encontró la mesa o la cuenta asociada a la sesión.');
            }

            $saldoExigible = $this->obtenerSaldoExigible((int) $cuenta->id);
            if ($saldoExigible !== '0.00') {
                abort(409, sprintf('No se puede cerrar la sesión mientras exista saldo pendiente por cobrar (S/ %s).', $saldoExigible));
            }

            $preparacionesSinResolver = DB::table('preparaciones')
                ->join('detalles_pedido', 'detalles_pedido.id', '=', 'preparaciones.detalle_id')
                ->join('pedidos', 'pedidos.id', '=', 'detalles_pedido.pedido_id')
                ->where('pedidos.cuenta_id', $cuenta->id)
                ->whereNotIn('pedidos.estado', [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value])
                ->whereNotIn('preparaciones.estado', [EstadoPreparacion::Servida->value, EstadoPreparacion::Cancelada->value])
                ->exists();

            if ($preparacionesSinResolver) {
                abort(409, 'No se puede cerrar la sesión mientras existan preparaciones pendientes de entrega o resolución en cocina.');
            }

            $pedidosAbiertosSinEntregar = DB::table('pedidos')
                ->where('cuenta_id', $cuenta->id)
                ->whereIn('estado', [
                    EstadoPedido::Borrador->value,
                    EstadoPedido::PendienteConfirmacion->value,
                    EstadoPedido::Confirmado->value,
                    EstadoPedido::EnPreparacion->value,
                ])
                ->exists();

            if ($pedidosAbiertosSinEntregar) {
                abort(409, 'Existen pedidos en curso sin entregar o cancelar en esta cuenta.');
            }

            $ahora = CarbonImmutable::now('UTC');
            $inicioOcupacion = CarbonImmutable::parse((string) $ocupacion->inicio_en, 'UTC');
            $finOcupacion = $ahora->lessThanOrEqualTo($inicioOcupacion)
                ? $inicioOcupacion->addMicrosecond()
                : $ahora;

            $abiertaSesion = CarbonImmutable::parse((string) $sesion->abierta_en, 'UTC');
            $cerradaSesion = $finOcupacion->lessThan($abiertaSesion) ? $abiertaSesion : $finOcupacion;

            $abiertaCuenta = CarbonImmutable::parse((string) $cuenta->abierta_en, 'UTC');
            $cerradaCuenta = $finOcupacion->lessThan($abiertaCuenta) ? $abiertaCuenta : $finOcupacion;

            DB::table('ocupaciones_mesa')->where('id', $ocupacion->id)->update([
                'fin_en' => $this->formatoUtc($finOcupacion),
            ]);

            DB::table('sesiones_consumo')->where('id', $sesionId)->update([
                'estado' => EstadoSesionConsumo::Cerrada->value,
                'cerrada_en' => $this->formatoUtc($cerradaSesion),
            ]);

            DB::table('cuentas')->where('id', $cuenta->id)->update([
                'estado' => EstadoCuenta::Cerrada->value,
                'cerrada_en' => $this->formatoUtc($cerradaCuenta),
            ]);

            DB::table('participantes_sesion')
                ->where('sesion_id', $sesionId)
                ->where('estado', EstadoParticipante::Activo->value)
                ->update(['estado' => EstadoParticipante::Revocado->value]);

            DB::table('solicitudes_atencion')
                ->where('sesion_id', $sesionId)
                ->whereIn('estado', [
                    EstadoSolicitudAtencion::Pendiente->value,
                    EstadoSolicitudAtencion::EnAtencion->value,
                ])
                ->update([
                    'estado' => EstadoSolicitudAtencion::Atendida->value,
                    'atendida_por' => $actor->usuarioId,
                    'atendida_en' => $this->formatoUtc($cerradaSesion),
                ]);

            DB::table('mesas')->where('id', $mesa->id)->update([
                'estado' => EstadoMesa::PorLimpiar->value,
            ]);

            if ($sesion->reserva_id !== null) {
                DB::table('reservas')
                    ->where('id', $sesion->reserva_id)
                    ->where('estado', 'atendida')
                    ->update(['estado' => 'finalizada']);

                DB::table('bloqueos_mesa')
                    ->where('reserva_id', $sesion->reserva_id)
                    ->whereIn('estado', ['confirmado', 'retenido'])
                    ->update(['estado' => 'liberado']);
            }

            $this->auditoria->registrar(
                $actor->usuarioId,
                'salon.sesion_cerrada',
                'sesiones_consumo',
                $sesionId,
                [
                    'mesa_id' => (int) $mesa->id,
                    'ocupacion_id' => (int) $ocupacion->id,
                    'cuenta_id' => (int) $cuenta->id,
                    'mesa_estado' => EstadoMesa::PorLimpiar->value,
                ],
            );

            return [
                'sesion_id' => $sesionId,
                'mesa_id' => (int) $mesa->id,
                'cuenta_id' => (int) $cuenta->id,
                'mesa_estado' => EstadoMesa::PorLimpiar->value,
                'sesion_estado' => EstadoSesionConsumo::Cerrada->value,
                'cuenta_estado' => EstadoCuenta::Cerrada->value,
            ];
        });
    }

    /**
     * Registra la limpieza validada de la última ocupación cerrada y habilita la mesa en estado `libre`.
     *
     * @return array{limpieza_id: int, mesa_id: int, ocupacion_id: int, mesa_estado: string, validada: bool}
     */
    public function registrarLimpieza(int $mesaId, Actor $actor): array
    {
        $autorizado = $actor->puede(Permiso::MesaLimpiar)
            || ($actor->esAdministrador() && $actor->puede(Permiso::MesaAtender));

        if (! $autorizado) {
            abort(403, 'No tienes permiso para validar la limpieza de mesas.');
        }

        return DB::transaction(function () use ($mesaId, $actor): array {
            $mesa = DB::table('mesas')->where('id', $mesaId)->lockForUpdate()->first();
            if ($mesa === null) {
                abort(404, 'La mesa solicitada no existe.');
            }

            $tieneOcupacionActiva = DB::table('ocupaciones_mesa')
                ->where('mesa_id', $mesaId)
                ->whereNull('fin_en')
                ->lockForUpdate()
                ->exists();

            if ($tieneOcupacionActiva) {
                abort(409, 'No se puede registrar limpieza sobre una mesa con ocupación activa.');
            }

            if ($mesa->estado !== EstadoMesa::PorLimpiar->value) {
                abort(409, 'Solo se puede registrar limpieza sobre una mesa en estado por_limpiar.');
            }

            $ocupacion = DB::table('ocupaciones_mesa')
                ->leftJoin('limpiezas_mesa', 'limpiezas_mesa.ocupacion_id', '=', 'ocupaciones_mesa.id')
                ->where('ocupaciones_mesa.mesa_id', $mesaId)
                ->whereNotNull('ocupaciones_mesa.fin_en')
                ->whereNull('limpiezas_mesa.id')
                ->orderByDesc('ocupaciones_mesa.fin_en')
                ->orderByDesc('ocupaciones_mesa.id')
                ->select('ocupaciones_mesa.*')
                ->lockForUpdate()
                ->first();

            if ($ocupacion === null) {
                abort(409, 'No existe una ocupación cerrada pendiente de limpieza para liberar esta mesa.');
            }

            $ahoraSql = $this->formatoUtc(CarbonImmutable::now('UTC'));
            $limpiezaId = (int) DB::table('limpiezas_mesa')->insertGetId([
                'ocupacion_id' => (int) $ocupacion->id,
                'realizada_por' => $actor->usuarioId,
                'completada_en' => $ahoraSql,
                'validada' => 1,
            ]);

            DB::table('mesas')->where('id', $mesaId)->update([
                'estado' => EstadoMesa::Libre->value,
            ]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'salon.limpieza_registrada',
                'limpiezas_mesa',
                $limpiezaId,
                [
                    'mesa_id' => $mesaId,
                    'ocupacion_id' => (int) $ocupacion->id,
                    'mesa_estado' => EstadoMesa::Libre->value,
                ],
            );

            return [
                'limpieza_id' => $limpiezaId,
                'mesa_id' => $mesaId,
                'ocupacion_id' => (int) $ocupacion->id,
                'mesa_estado' => EstadoMesa::Libre->value,
                'validada' => true,
            ];
        });
    }

    /**
     * Cambia una mesa entre `libre` e `inactiva` (mantenimiento).
     * Prohibido usar este método para saltar de `por_limpiar` u `ocupada` a `libre`.
     *
     * @return array{mesa_id: int, estado: string}
     */
    public function cambiarHabilitacionMesa(int $mesaId, Actor $actor): array
    {
        if (! $actor->puede(Permiso::MesaAtender)) {
            abort(403, 'No tienes permiso para modificar la disponibilidad operativa de la mesa.');
        }

        return DB::transaction(function () use ($mesaId, $actor): array {
            $mesa = DB::table('mesas')->where('id', $mesaId)->lockForUpdate()->first();
            if ($mesa === null) {
                abort(404, 'La mesa solicitada no existe.');
            }
            if ($mesa->estado === EstadoMesa::Ocupada->value) {
                abort(409, 'No puedes inhabilitar una mesa con ocupación activa.');
            }
            if ($mesa->estado === EstadoMesa::PorLimpiar->value) {
                abort(409, 'Debes registrar la limpieza validada antes de cambiar la mesa a libre.');
            }

            $nuevoEstado = $mesa->estado === EstadoMesa::Inactiva->value
                ? EstadoMesa::Libre->value
                : EstadoMesa::Inactiva->value;

            DB::table('mesas')->where('id', $mesaId)->update(['estado' => $nuevoEstado]);

            $this->auditoria->registrar(
                $actor->usuarioId,
                'salon.mesa_habilitacion',
                'mesas',
                $mesaId,
                ['estado' => $nuevoEstado],
            );

            return [
                'mesa_id' => $mesaId,
                'estado' => $nuevoEstado,
            ];
        });
    }

    /**
     * Mapa en vivo del salón alimentado exclusivamente por las tablas reales del dominio (cero datos simulados).
     *
     * @return array<string, mixed>
     */
    public function mapaSalonEnVivo(Actor $actor): array
    {
        $autorizado = $actor->puede(Permiso::MesaAtender)
            || $actor->puede(Permiso::MesaLimpiar)
            || $actor->puede(Permiso::PreparacionActualizar)
            || $actor->puede(Permiso::CajaCobrar)
            || $actor->puede(Permiso::ReservaVer);

        if (! $autorizado) {
            abort(403, 'No tienes permiso para consultar el plano operativo del salón.');
        }

        $mesasRows = DB::table('mesas')->orderBy('codigo')->orderBy('id')->get();
        $ocupacionesActivas = DB::table('ocupaciones_mesa')
            ->whereNull('fin_en')
            ->get()
            ->keyBy('mesa_id');

        $mesas = [];
        $libres = 0;
        $ocupadas = 0;
        $porLimpiar = 0;
        $inactivas = 0;
        $conPaseListo = 0;
        $conSolicitudActiva = 0;

        foreach ($mesasRows as $fila) {
            $mesaId = (int) $fila->id;
            $numero = $this->numeroMesa((string) $fila->codigo, $mesaId);
            $etiqueta = $this->etiquetaMesa((string) $fila->codigo);
            $ocupacion = $ocupacionesActivas->get($mesaId);
            $detalleSesion = $ocupacion !== null
                ? $this->construirEstadoSesion((int) $ocupacion->sesion_id, null, null)
                : null;

            if ($fila->estado === EstadoMesa::Libre->value) {
                $libres++;
            } elseif ($fila->estado === EstadoMesa::Ocupada->value) {
                $ocupadas++;
            } elseif ($fila->estado === EstadoMesa::PorLimpiar->value) {
                $porLimpiar++;
            } else {
                $inactivas++;
            }

            if ($detalleSesion !== null) {
                $tieneLista = collect($detalleSesion['pedidos'])->contains(
                    static fn (array $pedido): bool => $pedido['estado'] === EstadoPedido::Listo->value
                        || collect($pedido['preparaciones'])->contains(
                            static fn (array $prep): bool => $prep['estado'] === EstadoPreparacion::Lista->value,
                        ),
                );
                if ($tieneLista) {
                    $conPaseListo++;
                }

                $tieneSolicitud = collect($detalleSesion['solicitudes_atencion'])->contains(
                    static fn (array $sol): bool => in_array($sol['estado'], [
                        EstadoSolicitudAtencion::Pendiente->value,
                        EstadoSolicitudAtencion::EnAtencion->value,
                    ], true),
                );
                if ($tieneSolicitud) {
                    $conSolicitudActiva++;
                }
            }

            $qrUrl = ($fila->qr_codigo !== null && $fila->qr_codigo !== '')
                ? url('/mesa/'.$fila->qr_codigo)
                : null;

            $mesas[] = [
                'id' => $mesaId,
                'codigo' => (string) $fila->codigo,
                'numero' => $numero,
                'etiqueta' => $etiqueta,
                'capacidad' => (int) $fila->capacidad,
                'sector' => $fila->sector !== null ? (string) $fila->sector : 'Salón principal',
                'posicion_x' => $fila->posicion_x !== null ? (float) $fila->posicion_x : null,
                'posicion_y' => $fila->posicion_y !== null ? (float) $fila->posicion_y : null,
                'estado' => (string) $fila->estado,
                'qr_url' => $qrUrl,
                'ocupacion_activa' => $ocupacion !== null ? [
                    'id' => (int) $ocupacion->id,
                    'sesion_id' => (int) $ocupacion->sesion_id,
                    'validada_por' => (int) $ocupacion->validada_por,
                    'inicio_en' => ApiRespuesta::fechaIso((string) $ocupacion->inicio_en),
                ] : null,
                'sesion' => $detalleSesion,
            ];
        }

        return [
            'mesas' => $mesas,
            'resumen' => [
                'total_mesas' => count($mesas),
                'libres' => $libres,
                'ocupadas' => $ocupadas,
                'por_limpiar' => $porLimpiar,
                'inactivas' => $inactivas,
                'con_pase_listo' => $conPaseListo,
                'con_solicitud_atencion' => $conSolicitudActiva,
            ],
            'permisos' => $actor->permisos,
            'servidor_en' => ApiRespuesta::fechaIso(CarbonImmutable::now('UTC')),
        ];
    }

    /**
     * Valida y devuelve un participante activo no expirado según su token en claro.
     */
    private function resolverParticipanteActivo(string $tokenClaro): object
    {
        $limpio = trim($tokenClaro);
        if ($limpio === '') {
            abort(401, 'Token de participante de mesa requerido.');
        }

        $participante = DB::table('participantes_sesion')
            ->where('token_hash', hash('sha256', $limpio))
            ->first();

        if ($participante === null) {
            abort(401, 'El token de sesión de esta mesa no es válido.');
        }

        if ($participante->estado !== EstadoParticipante::Activo->value) {
            abort(401, 'Tu participación en esta mesa ya no se encuentra activa.');
        }

        $ahora = CarbonImmutable::now('UTC');
        $expiraEn = CarbonImmutable::parse((string) $participante->expira_en, 'UTC');
        if ($expiraEn->lessThanOrEqualTo($ahora)) {
            DB::table('participantes_sesion')
                ->where('id', $participante->id)
                ->update(['estado' => EstadoParticipante::Expirado->value]);

            abort(401, 'El token de sesión de esta mesa ha expirado.');
        }

        return $participante;
    }

    /**
     * Construye la fotografía completa y real de una sesión de consumo.
     *
     * @return array<string, mixed>
     */
    private function construirEstadoSesion(int $sesionId, ?int $participanteActualId, ?int $clienteActualId): array
    {
        $sesion = DB::table('sesiones_consumo')->where('id', $sesionId)->first();
        if ($sesion === null) {
            abort(404, 'La sesión de consumo solicitada no existe.');
        }

        $ocupacion = DB::table('ocupaciones_mesa')
            ->where('sesion_id', $sesionId)
            ->orderByDesc('id')
            ->first();

        $mesa = $ocupacion !== null
            ? DB::table('mesas')->where('id', $ocupacion->mesa_id)->first()
            : null;

        $cuenta = DB::table('cuentas')->where('sesion_id', $sesionId)->first();
        $cuentaId = $cuenta !== null ? (int) $cuenta->id : 0;

        $ahora = CarbonImmutable::now('UTC');
        $abiertaEn = CarbonImmutable::parse((string) $sesion->abierta_en, 'UTC');
        $finRef = $sesion->cerrada_en !== null
            ? CarbonImmutable::parse((string) $sesion->cerrada_en, 'UTC')
            : $ahora;
        $segundosTranscurridos = max(0, (int) $abiertaEn->diffInSeconds($finRef, false));

        $participantesRows = DB::table('participantes_sesion')
            ->leftJoin('clientes', 'clientes.id', '=', 'participantes_sesion.cliente_id')
            ->where('participantes_sesion.sesion_id', $sesionId)
            ->where('participantes_sesion.estado', EstadoParticipante::Activo->value)
            ->where('participantes_sesion.expira_en', '>', $this->formatoUtc($ahora))
            ->orderBy('participantes_sesion.id')
            ->get([
                'participantes_sesion.id',
                'participantes_sesion.cliente_id',
                'participantes_sesion.estado',
                'participantes_sesion.expira_en',
                'participantes_sesion.nombre',
                'clientes.nombre as cliente_nombre',
            ]);

        $participantes = [];
        foreach ($participantesRows as $idx => $part) {
            $participantes[] = [
                'id' => (int) $part->id,
                'cliente_id' => $part->cliente_id !== null ? (int) $part->cliente_id : null,
                'nombre' => $part->nombre ?: ($part->cliente_nombre ?: sprintf('Comensal %d', $idx + 1)),
                'estado' => (string) $part->estado,
                'expira_en' => ApiRespuesta::fechaIso((string) $part->expira_en),
            ];
        }

        $reservaInfo = null;
        if ($sesion->reserva_id !== null) {
            $reservaRow = DB::table('reservas')->where('id', $sesion->reserva_id)->first();
            if ($reservaRow !== null) {
                $reservaInfo = [
                    'id' => (int) $reservaRow->id,
                    'contacto_nombre' => (string) $reservaRow->contacto_nombre,
                    'personas' => (int) $reservaRow->personas,
                    'estado' => (string) $reservaRow->estado,
                ];
            }
        }

        $pedidos = $cuentaId > 0
            ? $this->cargarPedidosCuenta($cuentaId, $participanteActualId, $clienteActualId)
            : [];

        $solicitudesRows = DB::table('solicitudes_atencion')
            ->where('sesion_id', $sesionId)
            ->orderByDesc('id')
            ->get();

        $solicitudes = [];
        foreach ($solicitudesRows as $sol) {
            $solicitudes[] = [
                'id' => (int) $sol->id,
                'tipo' => (string) $sol->tipo,
                'estado' => (string) $sol->estado,
                'solicitada_en' => ApiRespuesta::fechaIso((string) $sol->solicitada_en),
                'atendida_por' => $sol->atendida_por !== null ? (int) $sol->atendida_por : null,
                'atendida_en' => ApiRespuesta::fechaIso($sol->atendida_en),
            ];
        }

        $totales = $cuentaId > 0
            ? $this->obtenerTotalesCuenta($cuentaId)
            : [
                'subtotal' => '0.00',
                'descuento' => '0.00',
                'despacho' => '0.00',
                'total' => '0.00',
                'pagado' => '0.00',
                'anticipo_aplicado' => '0.00',
                'reembolsado' => '0.00',
                'saldo_exigible' => '0.00',
            ];

        $miConsumo = 0.0;
        foreach ($pedidos as $ped) {
            if ($ped['es_mio'] && ! in_array($ped['estado'], [EstadoPedido::Cancelado->value, EstadoPedido::Rechazado->value], true)) {
                $miConsumo += (float) $ped['total'];
            }
        }

        $numeroMesa = $mesa !== null ? $this->numeroMesa((string) $mesa->codigo, (int) $mesa->id) : 0;
        $etiquetaMesa = $mesa !== null ? $this->etiquetaMesa((string) $mesa->codigo) : 'Mesa';

        return [
            'mesa' => $mesa !== null ? [
                'id' => (int) $mesa->id,
                'codigo' => (string) $mesa->codigo,
                'numero' => $numeroMesa,
                'etiqueta' => $etiquetaMesa,
                'capacidad' => (int) $mesa->capacidad,
                'sector' => $mesa->sector !== null ? (string) $mesa->sector : 'Salón principal',
                'estado' => (string) $mesa->estado,
            ] : null,
            'ocupacion' => $ocupacion !== null ? [
                'id' => (int) $ocupacion->id,
                'validada_por' => (int) $ocupacion->validada_por,
                'inicio_en' => ApiRespuesta::fechaIso((string) $ocupacion->inicio_en),
                'fin_en' => ApiRespuesta::fechaIso($ocupacion->fin_en),
            ] : null,
            'sesion' => [
                'id' => (int) $sesion->id,
                'reserva_id' => $sesion->reserva_id !== null ? (int) $sesion->reserva_id : null,
                'abierta_por' => (int) $sesion->abierta_por,
                'estado' => (string) $sesion->estado,
                'abierta_en' => ApiRespuesta::fechaIso((string) $sesion->abierta_en),
                'cerrada_en' => ApiRespuesta::fechaIso($sesion->cerrada_en),
                'segundos_transcurridos' => $segundosTranscurridos,
            ],
            'cuenta' => $cuenta !== null ? [
                'id' => (int) $cuenta->id,
                'cliente_id' => $cuenta->cliente_id !== null ? (int) $cuenta->cliente_id : null,
                'estado' => (string) $cuenta->estado,
                'abierta_en' => ApiRespuesta::fechaIso((string) $cuenta->abierta_en),
                'cerrada_en' => ApiRespuesta::fechaIso($cuenta->cerrada_en),
            ] : null,
            'reserva' => $reservaInfo,
            'participantes' => $participantes,
            'pedidos' => $pedidos,
            'solicitudes_atencion' => $solicitudes,
            'totales' => $totales,
            'mi_consumo' => ApiRespuesta::monto($miConsumo),
            'pasarela_disponible' => app()->bound(PagosContrato::class) ? app(PagosContrato::class)->disponiblePasarela() : false,
        ];
    }

    /**
     * Carga los pedidos de una cuenta con sus detalles, opciones y preparaciones reales en cocina.
     *
     * @return list<array<string, mixed>>
     */
    private function cargarPedidosCuenta(int $cuentaId, ?int $participanteActualId, ?int $clienteActualId): array
    {
        $pedidosRows = DB::table('pedidos')
            ->where('cuenta_id', $cuentaId)
            ->orderBy('id')
            ->get();

        if ($pedidosRows->isEmpty()) {
            return [];
        }

        $pedidoIds = $pedidosRows->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $detallesRows = DB::table('detalles_pedido')
            ->whereIn('pedido_id', $pedidoIds)
            ->orderBy('id')
            ->get();

        $detalleIds = $detallesRows->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $opcionesPorDetalle = [];
        if ($detalleIds !== []) {
            $opcionesRows = DB::table('opciones_detalle_pedido')
                ->join('opciones_producto', 'opciones_producto.id', '=', 'opciones_detalle_pedido.opcion_id')
                ->whereIn('opciones_detalle_pedido.detalle_id', $detalleIds)
                ->select([
                    'opciones_detalle_pedido.*',
                    'opciones_producto.nombre as opcion_nombre',
                ])
                ->get();

            foreach ($opcionesRows as $op) {
                $opcionesPorDetalle[(int) $op->detalle_id][] = [
                    'id' => (int) $op->id,
                    'opcion_id' => (int) $op->opcion_id,
                    'nombre' => (string) $op->opcion_nombre,
                    'cantidad' => (int) $op->cantidad,
                    'precio_unitario' => ApiRespuesta::monto((string) $op->precio_unitario),
                ];
            }
        }

        $preparacionesPorDetalle = [];
        if ($detalleIds !== []) {
            $prepRows = DB::table('preparaciones')
                ->join('estaciones_preparacion', 'estaciones_preparacion.id', '=', 'preparaciones.estacion_id')
                ->whereIn('preparaciones.detalle_id', $detalleIds)
                ->orderBy('preparaciones.id')
                ->select([
                    'preparaciones.*',
                    'estaciones_preparacion.nombre as estacion_nombre',
                ])
                ->get();

            foreach ($prepRows as $prep) {
                $preparacionesPorDetalle[(int) $prep->detalle_id][] = [
                    'id' => (int) $prep->id,
                    'detalle_id' => (int) $prep->detalle_id,
                    'estacion_id' => (int) $prep->estacion_id,
                    'estacion_nombre' => (string) $prep->estacion_nombre,
                    'cantidad' => (int) $prep->cantidad,
                    'estado' => (string) $prep->estado,
                    'inicio_en' => ApiRespuesta::fechaIso($prep->inicio_en),
                    'fin_en' => ApiRespuesta::fechaIso($prep->fin_en),
                ];
            }
        }

        $detallesPorPedido = [];
        foreach ($detallesRows as $det) {
            $detallesPorPedido[(int) $det->pedido_id][] = $det;
        }

        $resultado = [];
        foreach ($pedidosRows as $ped) {
            $pedidoId = (int) $ped->id;
            $lineas = [];
            $preparacionesPedido = [];
            $totalPedido = 0.0;

            foreach ($detallesPorPedido[$pedidoId] ?? [] as $det) {
                $detalleId = (int) $det->id;
                $cantidad = (int) $det->cantidad;
                $netoUnitario = max(0.0, (float) $det->precio_unitario - (float) $det->descuento_unitario);
                $opciones = $opcionesPorDetalle[$detalleId] ?? [];
                $extraOpcionesPorUnidad = 0.0;
                foreach ($opciones as $op) {
                    $extraOpcionesPorUnidad += (float) $op['precio_unitario'] * (int) $op['cantidad'];
                }
                $subtotalLinea = round(($netoUnitario + $extraOpcionesPorUnidad) * $cantidad, 2);
                $totalPedido += $subtotalLinea;

                $preps = $preparacionesPorDetalle[$detalleId] ?? [];
                foreach ($preps as $p) {
                    $preparacionesPedido[] = array_merge($p, [
                        'descripcion_snapshot' => (string) $det->descripcion_snapshot,
                    ]);
                }

                $lineas[] = [
                    'id' => $detalleId,
                    'variante_id' => (int) $det->variante_id,
                    'descripcion_snapshot' => (string) $det->descripcion_snapshot,
                    'cantidad' => $cantidad,
                    'precio_unitario' => ApiRespuesta::monto((string) $det->precio_unitario),
                    'descuento_unitario' => ApiRespuesta::monto((string) $det->descuento_unitario),
                    'subtotal' => ApiRespuesta::monto($subtotalLinea),
                    'observacion' => $det->observacion !== null ? (string) $det->observacion : null,
                    'opciones' => $opciones,
                    'preparaciones' => $preps,
                ];
            }

            $esMio = ($participanteActualId !== null && $ped->participante_id !== null && (int) $ped->participante_id === $participanteActualId)
                || ($clienteActualId !== null && $ped->cliente_id !== null && (int) $ped->cliente_id === $clienteActualId);

            $resultado[] = [
                'id' => $pedidoId,
                'codigo' => 'M-'.str_pad((string) $pedidoId, 6, '0', STR_PAD_LEFT),
                'canal' => (string) $ped->canal,
                'modalidad' => (string) $ped->modalidad,
                'estado' => (string) $ped->estado,
                'participante_id' => $ped->participante_id !== null ? (int) $ped->participante_id : null,
                'cliente_id' => $ped->cliente_id !== null ? (int) $ped->cliente_id : null,
                'es_mio' => $esMio,
                'total' => ApiRespuesta::monto($totalPedido),
                'creado_en' => ApiRespuesta::fechaIso((string) $ped->creado_en),
                'confirmado_en' => ApiRespuesta::fechaIso($ped->confirmado_en),
                'detalles' => $lineas,
                'preparaciones' => $preparacionesPedido,
            ];
        }

        return $resultado;
    }

    /**
     * Obtiene los totales reales de la cuenta delegando siempre en {@see PagosContrato::totalesCuenta()}.
     *
     * @return array{subtotal: string, descuento: string, despacho: string, total: string, pagado: string, anticipo_aplicado: string, reembolsado: string, saldo_exigible: string}
     */
    private function obtenerTotalesCuenta(int $cuentaId): array
    {
        if (app()->bound(PagosContrato::class)) {
            return app(PagosContrato::class)->totalesCuenta($cuentaId);
        }

        return $this->calcularTotalesRespaldo($cuentaId);
    }

    /**
     * Obtiene el saldo exigible delegando siempre en {@see PagosContrato::saldoExigible()}.
     */
    private function obtenerSaldoExigible(int $cuentaId): string
    {
        if (app()->bound(PagosContrato::class)) {
            return app(PagosContrato::class)->saldoExigible($cuentaId);
        }

        return $this->calcularTotalesRespaldo($cuentaId)['saldo_exigible'];
    }

    /**
     * Cálculo directo sobre las tablas oficiales cuando `PagosContrato` aún no ha sido enlazado en el contenedor.
     *
     * @return array{subtotal: string, descuento: string, despacho: string, total: string, pagado: string, anticipo_aplicado: string, reembolsado: string, saldo_exigible: string}
     */
    private function calcularTotalesRespaldo(int $cuentaId): array
    {
        $pedidosValidos = DB::table('pedidos')
            ->where('cuenta_id', $cuentaId)
            ->whereNotIn('estado', [
                EstadoPedido::Borrador->value,
                EstadoPedido::Cancelado->value,
                EstadoPedido::Rechazado->value,
            ])
            ->pluck('id')
            ->all();

        $subtotal = 0.0;
        $descuento = 0.0;
        $despacho = 0.0;

        if ($pedidosValidos !== []) {
            $detalles = DB::table('detalles_pedido')->whereIn('pedido_id', $pedidosValidos)->get();
            $detalleIds = $detalles->pluck('id')->all();
            $extrasPorDetalle = [];
            if ($detalleIds !== []) {
                $opciones = DB::table('opciones_detalle_pedido')->whereIn('detalle_id', $detalleIds)->get();
                foreach ($opciones as $op) {
                    $extrasPorDetalle[(int) $op->detalle_id] = ($extrasPorDetalle[(int) $op->detalle_id] ?? 0.0)
                        + ((float) $op->precio_unitario * (int) $op->cantidad);
                }
            }
            foreach ($detalles as $det) {
                $extra = $extrasPorDetalle[(int) $det->id] ?? 0.0;
                $subtotal += ((float) $det->precio_unitario + $extra) * (int) $det->cantidad;
                $descuento += (float) $det->descuento_unitario * (int) $det->cantidad;
            }
            $despacho = (float) DB::table('despachos')
                ->whereIn('pedido_id', $pedidosValidos)
                ->where('estado', '<>', 'cancelado')
                ->sum('tarifa_aplicada');
        }

        $total = max(0.0, round($subtotal - $descuento + $despacho, 2));

        $pagosRows = DB::table('pagos')
            ->where('cuenta_id', $cuentaId)
            ->where('estado', EstadoPago::Aprobado->value)
            ->get(['id', 'monto']);

        $pagado = round((float) $pagosRows->sum('monto'), 2);
        $pagoIds = $pagosRows->pluck('id')->all();
        $reembolsado = $pagoIds !== []
            ? round((float) DB::table('reembolsos')
                ->whereIn('pago_id', $pagoIds)
                ->where('estado', EstadoReembolso::Confirmado->value)
                ->sum('monto'), 2)
            : 0.0;

        $anticipoAplicado = round((float) DB::table('aplicaciones_anticipo')
            ->where('cuenta_id', $cuentaId)
            ->whereNull('revertido_en')
            ->sum('monto'), 2);

        $acreditadoNeto = max(0.0, round($pagado - $reembolsado + $anticipoAplicado, 2));
        $saldoExigible = max(0.0, round($total - $acreditadoNeto, 2));

        return [
            'subtotal' => ApiRespuesta::monto($subtotal),
            'descuento' => ApiRespuesta::monto($descuento),
            'despacho' => ApiRespuesta::monto($despacho),
            'total' => ApiRespuesta::monto($total),
            'pagado' => ApiRespuesta::monto($pagado),
            'anticipo_aplicado' => ApiRespuesta::monto($anticipoAplicado),
            'reembolsado' => ApiRespuesta::monto($reembolsado),
            'saldo_exigible' => ApiRespuesta::monto($saldoExigible),
        ];
    }

    private function generarQrUnico(): string
    {
        do {
            $candidato = Str::random(32);
        } while (DB::table('mesas')->where('qr_codigo', $candidato)->exists());

        return $candidato;
    }

    private function numeroMesa(string $codigo, int $fallbackId): int
    {
        if (preg_match('/\d+/', $codigo, $coincidencias) === 1) {
            return max(1, (int) $coincidencias[0]);
        }

        return max(1, $fallbackId);
    }

    private function etiquetaMesa(string $codigo): string
    {
        $limpio = trim($codigo);
        if (stripos($limpio, 'mesa') === 0) {
            return $limpio;
        }
        if (ctype_digit($limpio)) {
            return 'Mesa '.str_pad($limpio, 2, '0', STR_PAD_LEFT);
        }

        return 'Mesa '.$limpio;
    }

    private function formatoUtc(DateTimeInterface $instante): string
    {
        return CarbonImmutable::instance($instante)->utc()->format('Y-m-d H:i:s.u');
    }
}
