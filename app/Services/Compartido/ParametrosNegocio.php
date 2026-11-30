<?php

namespace App\Services\Compartido;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Lectura y escritura tipada de `parametros_negocio` (fuente oficial de horarios, datos del local y reglas operativas).
 */
class ParametrosNegocio
{
    public function __construct(private Auditoria $auditoria) {}

    /**
     * @param  array<string, mixed>  $porDefecto
     * @return array<string, mixed>
     */
    public function obtener(string $clave, array $porDefecto = []): array
    {
        $valor = DB::table('parametros_negocio')->where('clave', $clave)->value('valor');
        if (! is_string($valor) || $valor === '') {
            return $porDefecto;
        }
        $decodificado = json_decode($valor, true);

        return is_array($decodificado) ? array_replace_recursive($porDefecto, $decodificado) : $porDefecto;
    }

    /**
     * @param  array<string, mixed>  $valor
     */
    public function guardar(string $clave, array $valor, int $modificadoPor): void
    {
        $ahora = now()->utc();
        $existente = DB::table('parametros_negocio')->where('clave', $clave)->first(['id']);
        $json = json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if ($existente !== null) {
            DB::table('parametros_negocio')->where('id', $existente->id)->update([
                'valor' => $json,
                'modificado_por' => $modificadoPor,
                'modificado_en' => $ahora,
            ]);
            $registroId = (int) $existente->id;
        } else {
            $registroId = (int) DB::table('parametros_negocio')->insertGetId([
                'clave' => $clave,
                'valor' => $json,
                'modificado_por' => $modificadoPor,
                'modificado_en' => $ahora,
            ]);
        }

        $this->auditoria->registrar($modificadoPor, 'parametro.actualizado', 'parametros_negocio', $registroId, ['clave' => $clave]);
    }

    /**
     * @return array{nombre: string, direccion: string, distrito: string, ciudad: string, pais: string, codigo_postal: string, telefono: string, latitud: float, longitud: float, moneda: string, zona_horaria: string}
     */
    public function datosRestaurante(): array
    {
        /** @var array{nombre: string, direccion: string, distrito: string, ciudad: string, pais: string, codigo_postal: string, telefono: string, latitud: float, longitud: float, moneda: string, zona_horaria: string} */
        return $this->obtener('restaurante.datos', [
            'nombre' => 'DeSego Cevichería',
            'direccion' => 'UCV 19, Lote 13, Zona A, Huaycán, Ate',
            'distrito' => 'Ate',
            'ciudad' => 'Lima',
            'pais' => 'Perú',
            'codigo_postal' => '15479',
            'telefono' => '+51 988 262 351',
            'latitud' => -12.009536180504373,
            'longitud' => -76.82422937768825,
            'moneda' => 'PEN',
            'zona_horaria' => 'America/Lima',
        ]);
    }

    /**
     * @return array<string, array{abre: string, cierra: string, cerrado: bool}>
     */
    public function horario(): array
    {
        $defecto = [];
        foreach (range(1, 7) as $dia) {
            $defecto[(string) $dia] = ['abre' => '09:00', 'cierra' => '17:00', 'cerrado' => false];
        }

        /** @var array<string, array{abre: string, cierra: string, cerrado: bool}> */
        return $this->obtener('restaurante.horario', $defecto);
    }

    public function estaAbiertoAhora(?DateTimeInterface $instante = null): bool
    {
        $lima = CarbonImmutable::instance($instante ?? now())->setTimezone('America/Lima');
        $dia = (string) $lima->dayOfWeekIso;
        $franja = $this->horario()[$dia] ?? null;
        if ($franja === null || ! empty($franja['cerrado'])) {
            return false;
        }
        $horaActual = $lima->format('H:i');
        $abre = substr((string) ($franja['abre'] ?? '09:00'), 0, 5);
        $cierra = substr((string) ($franja['cierra'] ?? '17:00'), 0, 5);

        return $horaActual >= $abre && $horaActual <= $cierra;
    }

    public function resumenHorario(): string
    {
        $horario = $this->horario();
        $lunes = $horario['1'] ?? ['abre' => '09:00', 'cierra' => '17:00', 'cerrado' => false];

        return sprintf('Lunes a domingo · %s a %s', $lunes['abre'] ?? '09:00', $lunes['cierra'] ?? '17:00');
    }

    /**
     * @return array{habilitadas: bool, anticipo_monto: float, tolerancia_minutos: int, retencion_minutos: int, limpieza_minutos: int, max_reservas_activas_por_telefono: int, max_dias_anticipacion: int, min_minutos_anticipacion: int, plazo_cancelacion_horas: int, duraciones: array<string, int>}
     */
    public function reservas(): array
    {
        /** @var array{habilitadas: bool, anticipo_monto: float, tolerancia_minutos: int, retencion_minutos: int, limpieza_minutos: int, max_reservas_activas_por_telefono: int, max_dias_anticipacion: int, min_minutos_anticipacion: int, plazo_cancelacion_horas: int, duraciones: array<string, int>} */
        return $this->obtener('reservas.configuracion', [
            'habilitadas' => true,
            'anticipo_monto' => 10.00,
            'tolerancia_minutos' => 15,
            'retencion_minutos' => 10,
            'limpieza_minutos' => 15,
            'max_reservas_activas_por_telefono' => 2,
            'max_dias_anticipacion' => 30,
            'min_minutos_anticipacion' => 30,
            'plazo_cancelacion_horas' => 2,
            'duraciones' => ['1-2' => 60, '3-4' => 90, '5-6' => 120, '7+' => 150],
        ]);
    }

    /**
     * @return array{igv_tasa: float, precios_incluyen_igv: bool, modificacion_permitida_estados: list<string>}
     */
    public function pedidos(): array
    {
        /** @var array{igv_tasa: float, precios_incluyen_igv: bool, modificacion_permitida_estados: list<string>} */
        return $this->obtener('pedidos.configuracion', [
            'igv_tasa' => 0.18,
            'precios_incluyen_igv' => true,
            'modificacion_permitida_estados' => ['pendiente_confirmacion'],
        ]);
    }

    /**
     * @return array{participante_vigencia_minutos: int, qr_requiere_validacion_personal: bool}
     */
    public function salon(): array
    {
        /** @var array{participante_vigencia_minutos: int, qr_requiere_validacion_personal: bool} */
        return $this->obtener('salon.configuracion', [
            'participante_vigencia_minutos' => 240,
            'qr_requiere_validacion_personal' => true,
        ]);
    }
}
