<?php

namespace App\Services\Admin\Secciones;

use App\Services\Admin\SeccionAdmin;
use App\Services\Compartido\ParametrosNegocio;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoPedido;
use App\Support\Desego\Domain\Permiso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Configuración central del restaurante (M13): edita y audita `parametros_negocio`.
 */
class ConfiguracionSeccion implements SeccionAdmin
{
    private const NOMBRES_DIA = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    public function __construct(private ParametrosNegocio $parametros) {}

    public function clave(): string
    {
        return 'configuracion';
    }

    public function titulo(): string
    {
        return 'Configuración';
    }

    public function permiso(): Permiso
    {
        return Permiso::ConfiguracionAdministrar;
    }

    public function orden(): int
    {
        return 180;
    }

    /**
     * @return array<string, mixed>
     */
    public function datos(Request $peticion, Actor $actor): array
    {
        abort_unless($actor->puede($this->permiso()), 403);

        $datosRestaurante = $this->parametros->datosRestaurante();
        $horario = $this->parametros->horario();
        $reservas = $this->parametros->reservas();
        $pedidos = $this->parametros->pedidos();
        $salon = $this->parametros->salon();

        $horasVista = [];
        foreach (range(1, 7) as $dia) {
            $franja = $horario[(string) $dia] ?? ['abre' => '09:00', 'cierra' => '17:00', 'cerrado' => false];
            $horasVista[] = [
                'day_of_week' => $dia,
                'day_name' => self::NOMBRES_DIA[$dia],
                'open_time' => substr((string) ($franja['abre'] ?? '09:00'), 0, 5),
                'close_time' => substr((string) ($franja['cierra'] ?? '17:00'), 0, 5),
                'is_closed' => (bool) ($franja['cerrado'] ?? false),
            ];
        }

        return [
            'restaurante_datos' => $datosRestaurante,
            'restaurante_horario' => $horario,
            'reservas_configuracion' => $reservas,
            'pedidos_configuracion' => $pedidos,
            'salon_configuracion' => $salon,
            'commercial' => [
                'restaurant_name' => $datosRestaurante['nombre'],
                'restaurant_specialty' => (string) ($datosRestaurante['especialidad'] ?? 'Pescados, mariscos y comida peruana'),
                'restaurant_address' => $datosRestaurante['direccion'],
                'restaurant_district' => $datosRestaurante['distrito'],
                'restaurant_city' => $datosRestaurante['ciudad'],
                'restaurant_country' => $datosRestaurante['pais'],
                'restaurant_postal_code' => $datosRestaurante['codigo_postal'],
                'restaurant_latitude' => $datosRestaurante['latitud'],
                'restaurant_longitude' => $datosRestaurante['longitud'],
                'restaurant_whatsapp' => $datosRestaurante['telefono'],
                'restaurant_email' => (string) ($datosRestaurante['correo'] ?? ''),
                'restaurant_facebook' => (string) ($datosRestaurante['facebook'] ?? ''),
                'restaurant_instagram' => (string) ($datosRestaurante['instagram'] ?? ''),
                'restaurant_tiktok' => (string) ($datosRestaurante['tiktok'] ?? ''),
                'delivery_enabled' => (bool) ($datosRestaurante['delivery_enabled'] ?? true),
                'pickup_enabled' => (bool) ($datosRestaurante['pickup_enabled'] ?? true),
                'dine_in_enabled' => (bool) ($datosRestaurante['dine_in_enabled'] ?? true),
                'reservations_enabled' => (bool) ($datosRestaurante['reservations_enabled'] ?? $reservas['habilitadas']),
                'payment_methods' => is_array($datosRestaurante['payment_methods'] ?? null)
                    ? $datosRestaurante['payment_methods']
                    : ['Efectivo', 'Yape/Plin', 'Tarjeta al recibir'],
            ],
            'business_hours' => $horasVista,
            'reservation_config' => [
                'reservations_enabled' => $reservas['habilitadas'],
                'advance_amount' => $reservas['anticipo_monto'],
                'tolerance_minutes' => $reservas['tolerancia_minutos'],
                'retention_minutes' => $reservas['retencion_minutos'],
                'hold_duration_minutes' => $reservas['retencion_minutos'],
                'cleaning_minutes' => $reservas['limpieza_minutos'],
                'max_active_per_phone' => $reservas['max_reservas_activas_por_telefono'],
                'max_advance_days' => $reservas['max_dias_anticipacion'],
                'min_advance_minutes' => $reservas['min_minutos_anticipacion'],
                'cancellation_deadline_hours' => $reservas['plazo_cancelacion_horas'],
                'durations' => $reservas['duraciones'],
            ],
            'orders_config' => $pedidos,
            'dining_config' => $salon,
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message: string, clave: string}
     */
    public function ejecutar(string $accion, array $datos, Actor $actor): array
    {
        abort_unless($actor->puede($this->permiso()), 403);

        return match ($accion) {
            'restaurante.datos', 'update_commercial_settings' => $this->guardarDatosRestaurante($datos, $actor),
            'restaurante.horario', 'update_business_hours' => $this->guardarHorario($datos, $actor),
            'reservas.configuracion', 'update_reservation_settings' => $this->guardarConfiguracionReservas($datos, $actor),
            'pedidos.configuracion', 'update_orders_settings' => $this->guardarConfiguracionPedidos($datos, $actor),
            'salon.configuracion', 'update_dining_settings' => $this->guardarConfiguracionSalon($datos, $actor),
            default => throw ValidationException::withMessages([
                'action' => 'El grupo de parámetros solicitado no es válido.',
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message: string, clave: string}
     */
    private function guardarDatosRestaurante(array $datos, Actor $actor): array
    {
        $actual = $this->parametros->datosRestaurante();
        $entrada = is_array($datos['valor'] ?? null) ? $datos['valor'] : $datos;

        $carga = [
            'nombre' => trim((string) ($entrada['nombre'] ?? $entrada['restaurant_name'] ?? $actual['nombre'])),
            'especialidad' => trim((string) ($entrada['especialidad'] ?? $entrada['restaurant_specialty'] ?? ($actual['especialidad'] ?? 'Pescados, mariscos y comida peruana'))),
            'direccion' => trim((string) ($entrada['direccion'] ?? $entrada['restaurant_address'] ?? $actual['direccion'])),
            'distrito' => trim((string) ($entrada['distrito'] ?? $entrada['restaurant_district'] ?? $actual['distrito'])),
            'ciudad' => trim((string) ($entrada['ciudad'] ?? $entrada['restaurant_city'] ?? $actual['ciudad'])),
            'pais' => trim((string) ($entrada['pais'] ?? $entrada['restaurant_country'] ?? $actual['pais'])),
            'codigo_postal' => trim((string) ($entrada['codigo_postal'] ?? $entrada['restaurant_postal_code'] ?? $actual['codigo_postal'])),
            'telefono' => trim((string) ($entrada['telefono'] ?? $entrada['restaurant_whatsapp'] ?? $actual['telefono'])),
            'correo' => trim((string) ($entrada['correo'] ?? $entrada['restaurant_email'] ?? ($actual['correo'] ?? ''))),
            'facebook' => trim((string) ($entrada['facebook'] ?? $entrada['restaurant_facebook'] ?? ($actual['facebook'] ?? ''))),
            'instagram' => trim((string) ($entrada['instagram'] ?? $entrada['restaurant_instagram'] ?? ($actual['instagram'] ?? ''))),
            'tiktok' => trim((string) ($entrada['tiktok'] ?? $entrada['restaurant_tiktok'] ?? ($actual['tiktok'] ?? ''))),
            'latitud' => $entrada['latitud'] ?? $entrada['restaurant_latitude'] ?? $actual['latitud'],
            'longitud' => $entrada['longitud'] ?? $entrada['restaurant_longitude'] ?? $actual['longitud'],
        ];

        $metodosPago = $actual['payment_methods'] ?? ['Efectivo', 'Yape/Plin', 'Tarjeta al recibir'];
        if (isset($entrada['payment_methods']) && is_array($entrada['payment_methods'])) {
            $metodosPago = array_values(array_filter(array_map(static fn (mixed $m): string => trim((string) $m), $entrada['payment_methods'])));
        } elseif (isset($entrada['payment_methods_text']) && is_string($entrada['payment_methods_text'])) {
            $metodosPago = array_values(array_filter(array_map('trim', explode(',', $entrada['payment_methods_text']))));
        }

        $banderasComerciales = [
            'delivery_enabled' => array_key_exists('delivery_enabled', $entrada)
                ? filter_var($entrada['delivery_enabled'], FILTER_VALIDATE_BOOLEAN)
                : (bool) ($actual['delivery_enabled'] ?? true),
            'pickup_enabled' => array_key_exists('pickup_enabled', $entrada)
                ? filter_var($entrada['pickup_enabled'], FILTER_VALIDATE_BOOLEAN)
                : (bool) ($actual['pickup_enabled'] ?? true),
            'dine_in_enabled' => array_key_exists('dine_in_enabled', $entrada)
                ? filter_var($entrada['dine_in_enabled'], FILTER_VALIDATE_BOOLEAN)
                : (bool) ($actual['dine_in_enabled'] ?? true),
            'reservations_enabled' => array_key_exists('reservations_enabled', $entrada)
                ? filter_var($entrada['reservations_enabled'], FILTER_VALIDATE_BOOLEAN)
                : (bool) ($actual['reservations_enabled'] ?? true),
            'payment_methods' => $metodosPago !== [] ? $metodosPago : ['Efectivo', 'Yape/Plin', 'Tarjeta al recibir'],
        ];

        $validado = Validator::make($carga, [
            'nombre' => ['required', 'string', 'min:2', 'max:160'],
            'especialidad' => ['nullable', 'string', 'max:160'],
            'direccion' => ['required', 'string', 'min:4', 'max:240'],
            'distrito' => ['required', 'string', 'min:2', 'max:90'],
            'ciudad' => ['required', 'string', 'min:2', 'max:90'],
            'pais' => ['required', 'string', 'min:2', 'max:90'],
            'codigo_postal' => ['nullable', 'string', 'max:20'],
            'telefono' => ['required', 'string', 'min:6', 'max:30'],
            'correo' => ['nullable', 'email', 'max:254'],
            'facebook' => ['nullable', 'string', 'max:255'],
            'instagram' => ['nullable', 'string', 'max:255'],
            'tiktok' => ['nullable', 'string', 'max:255'],
            'latitud' => ['required', 'numeric', 'between:-90,90'],
            'longitud' => ['required', 'numeric', 'between:-180,180'],
        ])->validate();

        $nuevoValor = [
            ...$actual,
            ...$validado,
            ...$banderasComerciales,
            'latitud' => (float) $validado['latitud'],
            'longitud' => (float) $validado['longitud'],
            'moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
        ];

        $this->parametros->guardar('restaurante.datos', $nuevoValor, $actor->usuarioId);

        return [
            'clave' => 'restaurante.datos',
            'message' => 'Datos oficiales del restaurante actualizados.',
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message: string, clave: string}
     */
    private function guardarHorario(array $datos, Actor $actor): array
    {
        $actual = $this->parametros->horario();
        $mapaEntrada = [];

        if (is_array($datos['horario'] ?? null)) {
            $mapaEntrada = $datos['horario'];
        } elseif (is_array($datos['valor'] ?? null)) {
            $mapaEntrada = $datos['valor'];
        } elseif (is_array($datos['hours'] ?? null)) {
            foreach ($datos['hours'] as $fila) {
                if (is_array($fila) && isset($fila['day_of_week'])) {
                    $diaClave = (string) (int) $fila['day_of_week'];
                    $mapaEntrada[$diaClave] = [
                        'abre' => substr((string) ($fila['open_time'] ?? '09:00'), 0, 5),
                        'cierra' => substr((string) ($fila['close_time'] ?? '17:00'), 0, 5),
                        'cerrado' => filter_var($fila['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    ];
                }
            }
        }

        $normalizado = [];
        foreach (range(1, 7) as $dia) {
            $clave = (string) $dia;
            $base = $actual[$clave] ?? ['abre' => '09:00', 'cierra' => '17:00', 'cerrado' => false];
            $item = is_array($mapaEntrada[$clave] ?? null) ? $mapaEntrada[$clave] : $base;

            $abre = substr(trim((string) ($item['abre'] ?? $base['abre'] ?? '09:00')), 0, 5);
            $cierra = substr(trim((string) ($item['cierra'] ?? $base['cierra'] ?? '17:00')), 0, 5);
            $cerrado = filter_var($item['cerrado'] ?? false, FILTER_VALIDATE_BOOLEAN);

            Validator::make(
                ['abre' => $abre, 'cierra' => $cierra, 'cerrado' => $cerrado],
                [
                    'abre' => ['required', 'date_format:H:i'],
                    'cierra' => ['required', 'date_format:H:i'],
                    'cerrado' => ['required', 'boolean'],
                ],
            )->validate();

            if (! $cerrado && $cierra <= $abre) {
                throw ValidationException::withMessages([
                    "horario.{$clave}.cierra" => sprintf('La hora de cierre de %s debe ser posterior a la apertura.', self::NOMBRES_DIA[$dia]),
                ]);
            }

            $normalizado[$clave] = [
                'abre' => $abre,
                'cierra' => $cierra,
                'cerrado' => $cerrado,
            ];
        }

        $this->parametros->guardar('restaurante.horario', $normalizado, $actor->usuarioId);

        return [
            'clave' => 'restaurante.horario',
            'message' => 'Horario semanal de atención actualizado.',
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message: string, clave: string}
     */
    private function guardarConfiguracionReservas(array $datos, Actor $actor): array
    {
        $actual = $this->parametros->reservas();
        $entrada = is_array($datos['valor'] ?? null) ? $datos['valor'] : $datos;
        $duracionesEntrada = is_array($entrada['duraciones'] ?? $entrada['durations'] ?? null)
            ? ($entrada['duraciones'] ?? $entrada['durations'])
            : $actual['duraciones'];

        $carga = [
            'habilitadas' => array_key_exists('habilitadas', $entrada)
                ? filter_var($entrada['habilitadas'], FILTER_VALIDATE_BOOLEAN)
                : (array_key_exists('reservations_enabled', $entrada) ? filter_var($entrada['reservations_enabled'], FILTER_VALIDATE_BOOLEAN) : $actual['habilitadas']),
            'anticipo_monto' => $entrada['anticipo_monto'] ?? $entrada['advance_amount'] ?? $actual['anticipo_monto'],
            'tolerancia_minutos' => $entrada['tolerancia_minutos'] ?? $entrada['tolerance_minutes'] ?? $actual['tolerancia_minutos'],
            'retencion_minutos' => $entrada['retencion_minutos'] ?? $entrada['retention_minutes'] ?? $entrada['hold_duration_minutes'] ?? $actual['retencion_minutos'],
            'limpieza_minutos' => $entrada['limpieza_minutos'] ?? $entrada['cleaning_minutes'] ?? $actual['limpieza_minutos'],
            'max_reservas_activas_por_telefono' => $entrada['max_reservas_activas_por_telefono'] ?? $entrada['max_active_per_phone'] ?? $actual['max_reservas_activas_por_telefono'],
            'max_dias_anticipacion' => $entrada['max_dias_anticipacion'] ?? $entrada['max_advance_days'] ?? $actual['max_dias_anticipacion'],
            'min_minutos_anticipacion' => $entrada['min_minutos_anticipacion'] ?? $entrada['min_advance_minutes'] ?? $actual['min_minutos_anticipacion'],
            'plazo_cancelacion_horas' => $entrada['plazo_cancelacion_horas'] ?? $entrada['cancellation_deadline_hours'] ?? $actual['plazo_cancelacion_horas'],
            'duraciones' => [
                '1-2' => (int) ($duracionesEntrada['1-2'] ?? $actual['duraciones']['1-2'] ?? 60),
                '3-4' => (int) ($duracionesEntrada['3-4'] ?? $actual['duraciones']['3-4'] ?? 90),
                '5-6' => (int) ($duracionesEntrada['5-6'] ?? $actual['duraciones']['5-6'] ?? 120),
                '7+' => (int) ($duracionesEntrada['7+'] ?? $actual['duraciones']['7+'] ?? 150),
            ],
        ];

        $validado = Validator::make($carga, [
            'habilitadas' => ['required', 'boolean'],
            'anticipo_monto' => ['required', 'numeric', 'min:0', 'max:500'],
            'tolerancia_minutos' => ['required', 'integer', 'min:0', 'max:120'],
            'retencion_minutos' => ['required', 'integer', 'min:1', 'max:120'],
            'limpieza_minutos' => ['required', 'integer', 'min:0', 'max:120'],
            'max_reservas_activas_por_telefono' => ['required', 'integer', 'min:1', 'max:20'],
            'max_dias_anticipacion' => ['required', 'integer', 'min:1', 'max:90'],
            'min_minutos_anticipacion' => ['required', 'integer', 'min:0', 'max:1440'],
            'plazo_cancelacion_horas' => ['required', 'integer', 'min:0', 'max:72'],
            'duraciones.1-2' => ['required', 'integer', 'min:30', 'max:360'],
            'duraciones.3-4' => ['required', 'integer', 'min:30', 'max:360'],
            'duraciones.5-6' => ['required', 'integer', 'min:30', 'max:360'],
            'duraciones.7+' => ['required', 'integer', 'min:30', 'max:360'],
        ])->validate();

        $nuevoValor = [
            'habilitadas' => (bool) $validado['habilitadas'],
            'anticipo_monto' => round((float) $validado['anticipo_monto'], 2),
            'tolerancia_minutos' => (int) $validado['tolerancia_minutos'],
            'retencion_minutos' => (int) $validado['retencion_minutos'],
            'limpieza_minutos' => (int) $validado['limpieza_minutos'],
            'max_reservas_activas_por_telefono' => (int) $validado['max_reservas_activas_por_telefono'],
            'max_dias_anticipacion' => (int) $validado['max_dias_anticipacion'],
            'min_minutos_anticipacion' => (int) $validado['min_minutos_anticipacion'],
            'plazo_cancelacion_horas' => (int) $validado['plazo_cancelacion_horas'],
            'duraciones' => [
                '1-2' => (int) $validado['duraciones']['1-2'],
                '3-4' => (int) $validado['duraciones']['3-4'],
                '5-6' => (int) $validado['duraciones']['5-6'],
                '7+' => (int) $validado['duraciones']['7+'],
            ],
        ];

        $this->parametros->guardar('reservas.configuracion', $nuevoValor, $actor->usuarioId);

        return [
            'clave' => 'reservas.configuracion',
            'message' => 'Políticas operativas de reservas actualizadas.',
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message: string, clave: string}
     */
    private function guardarConfiguracionPedidos(array $datos, Actor $actor): array
    {
        $actual = $this->parametros->pedidos();
        $entrada = is_array($datos['valor'] ?? null) ? $datos['valor'] : $datos;

        $estados = $entrada['modificacion_permitida_estados'] ?? $actual['modificacion_permitida_estados'];
        if (is_string($estados)) {
            $estados = array_values(array_filter(array_map('trim', explode(',', $estados))));
        }

        $carga = [
            'igv_tasa' => $entrada['igv_tasa'] ?? $actual['igv_tasa'],
            'precios_incluyen_igv' => array_key_exists('precios_incluyen_igv', $entrada)
                ? (bool) $entrada['precios_incluyen_igv']
                : $actual['precios_incluyen_igv'],
            'modificacion_permitida_estados' => is_array($estados) ? array_values($estados) : [],
        ];

        $validado = Validator::make($carga, [
            'igv_tasa' => ['required', 'numeric', 'min:0', 'max:1'],
            'precios_incluyen_igv' => ['required', 'boolean'],
            'modificacion_permitida_estados' => ['present', 'array'],
            'modificacion_permitida_estados.*' => ['required', 'string', Rule::in(EstadoPedido::valores())],
        ])->validate();

        $nuevoValor = [
            'igv_tasa' => round((float) $validado['igv_tasa'], 4),
            'precios_incluyen_igv' => (bool) $validado['precios_incluyen_igv'],
            'modificacion_permitida_estados' => array_values(array_unique($validado['modificacion_permitida_estados'])),
        ];

        $this->parametros->guardar('pedidos.configuracion', $nuevoValor, $actor->usuarioId);

        return [
            'clave' => 'pedidos.configuracion',
            'message' => 'Configuración de pedidos e impuestos actualizada.',
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{message: string, clave: string}
     */
    private function guardarConfiguracionSalon(array $datos, Actor $actor): array
    {
        $actual = $this->parametros->salon();
        $entrada = is_array($datos['valor'] ?? null) ? $datos['valor'] : $datos;

        $carga = [
            'participante_vigencia_minutos' => $entrada['participante_vigencia_minutos'] ?? $actual['participante_vigencia_minutos'],
            'qr_requiere_validacion_personal' => array_key_exists('qr_requiere_validacion_personal', $entrada)
                ? (bool) $entrada['qr_requiere_validacion_personal']
                : $actual['qr_requiere_validacion_personal'],
        ];

        $validado = Validator::make($carga, [
            'participante_vigencia_minutos' => ['required', 'integer', 'min:15', 'max:720'],
            'qr_requiere_validacion_personal' => ['required', 'boolean'],
        ])->validate();

        $nuevoValor = [
            'participante_vigencia_minutos' => (int) $validado['participante_vigencia_minutos'],
            'qr_requiere_validacion_personal' => (bool) $validado['qr_requiere_validacion_personal'],
        ];

        $this->parametros->guardar('salon.configuracion', $nuevoValor, $actor->usuarioId);

        return [
            'clave' => 'salon.configuracion',
            'message' => 'Reglas operativas de salón y sesiones QR actualizadas.',
        ];
    }
}
