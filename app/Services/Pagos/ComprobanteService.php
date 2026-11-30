<?php

namespace App\Services\Pagos;

use App\Services\Compartido\ApiRespuesta;
use App\Services\Compartido\Auditoria;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\EstadoComprobante;
use App\Support\Desego\Domain\Permiso;
use App\Support\Desego\Domain\TipoComprobante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Emisión y anulación correlativa de comprobantes electrónicos/internos sobre cuentas (M09).
 */
class ComprobanteService
{
    public function __construct(
        private PagoService $pagos,
        private Auditoria $auditoria,
    ) {}

    /**
     * Emite un comprobante (boleta, factura o nota_credito) con correlativo único (tipo, serie, numero).
     *
     * @return array{id: int, cuenta_id: int, tipo: string, serie: string, numero: string, correlativo: string, importe: string, estado: string, emitido_en: string, referencia_externa: ?string}
     */
    public function emitir(
        int $cuentaId,
        TipoComprobante $tipo,
        Actor $actor,
        ?string $serie = null,
        ?string $importe = null,
        ?string $referenciaExterna = null,
    ): array {
        abort_unless(
            $actor->puede(Permiso::CajaCobrar) || $actor->puede(Permiso::CajaConciliar),
            403,
            'No tienes permiso para emitir comprobantes.',
        );

        $serieNormalizada = $this->normalizarSerie($tipo, $serie);

        return DB::transaction(function () use ($cuentaId, $tipo, $actor, $serieNormalizada, $importe, $referenciaExterna): array {
            $cuenta = DB::table('cuentas')->where('id', $cuentaId)->lockForUpdate()->first();
            abort_if($cuenta === null, 404, 'La cuenta solicitada no existe.');

            if ($tipo !== TipoComprobante::NotaCredito) {
                $yaEmitido = DB::table('comprobantes')
                    ->where('cuenta_id', $cuentaId)
                    ->whereIn('tipo', [TipoComprobante::Boleta->value, TipoComprobante::Factura->value])
                    ->where('estado', EstadoComprobante::Emitido->value)
                    ->lockForUpdate()
                    ->exists();
                abort_if($yaEmitido, 409, 'La cuenta ya cuenta con una boleta o factura emitida vigente.');
            }

            if ($importe !== null && trim($importe) !== '') {
                abort_unless(is_numeric($importe) && (float) $importe >= 0, 422, 'El importe del comprobante no puede ser negativo.');
                $importeFinal = ApiRespuesta::monto($importe);
            } else {
                $importeFinal = $this->pagos->totalesCuenta($cuentaId)['total'];
            }

            $numerosExistentes = DB::table('comprobantes')
                ->where('tipo', $tipo->value)
                ->where('serie', $serieNormalizada)
                ->lockForUpdate()
                ->pluck('numero');

            $maximo = 0;
            foreach ($numerosExistentes as $num) {
                $entero = (int) ltrim((string) $num, '0');
                if ($entero > $maximo) {
                    $maximo = $entero;
                }
            }
            $numero = str_pad((string) ($maximo + 1), 8, '0', STR_PAD_LEFT);

            $emitidoEn = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
            $refLimpia = ($referenciaExterna !== null && trim($referenciaExterna) !== '')
                ? mb_substr(trim($referenciaExterna), 0, 160)
                : null;

            $comprobanteId = (int) DB::table('comprobantes')->insertGetId([
                'cuenta_id' => $cuentaId,
                'tipo' => $tipo->value,
                'serie' => $serieNormalizada,
                'numero' => $numero,
                'importe' => $importeFinal,
                'emitido_en' => $emitidoEn,
                'estado' => EstadoComprobante::Emitido->value,
                'referencia_externa' => $refLimpia,
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'comprobante.emitido', 'comprobantes', $comprobanteId, [
                'cuenta_id' => $cuentaId,
                'tipo' => $tipo->value,
                'serie' => $serieNormalizada,
                'numero' => $numero,
                'importe' => $importeFinal,
            ]);

            return [
                'id' => $comprobanteId,
                'cuenta_id' => $cuentaId,
                'tipo' => $tipo->value,
                'serie' => $serieNormalizada,
                'numero' => $numero,
                'correlativo' => $serieNormalizada.'-'.$numero,
                'importe' => $importeFinal,
                'estado' => EstadoComprobante::Emitido->value,
                'emitido_en' => (string) ApiRespuesta::fechaIso($emitidoEn),
                'referencia_externa' => $refLimpia,
            ];
        });
    }

    /**
     * Anula un comprobante emitido registrando el motivo en auditoría.
     *
     * @return array{id: int, cuenta_id: int, tipo: string, serie: string, numero: string, correlativo: string, importe: string, estado: string}
     */
    public function anular(int $comprobanteId, string $motivo, Actor $actor): array
    {
        abort_unless(
            $actor->puede(Permiso::CajaConciliar) || $actor->puede(Permiso::CajaCobrar),
            403,
            'No tienes permiso para anular comprobantes.',
        );

        $motivoLimpio = mb_substr(trim($motivo), 0, 200);
        abort_if($motivoLimpio === '', 422, 'Debes indicar el motivo de anulación del comprobante.');

        return DB::transaction(function () use ($comprobanteId, $motivoLimpio, $actor): array {
            $comprobante = DB::table('comprobantes')->where('id', $comprobanteId)->lockForUpdate()->first();
            abort_if($comprobante === null, 404, 'El comprobante solicitado no existe.');
            abort_if(
                (string) $comprobante->estado === EstadoComprobante::Anulado->value,
                409,
                'El comprobante ya se encuentra anulado.',
            );

            DB::table('comprobantes')->where('id', $comprobanteId)->update([
                'estado' => EstadoComprobante::Anulado->value,
            ]);

            $this->auditoria->registrar($actor->usuarioId, 'comprobante.anulado', 'comprobantes', $comprobanteId, [
                'cuenta_id' => (int) $comprobante->cuenta_id,
                'tipo' => (string) $comprobante->tipo,
                'serie' => (string) $comprobante->serie,
                'numero' => (string) $comprobante->numero,
                'motivo' => $motivoLimpio,
            ]);

            return [
                'id' => $comprobanteId,
                'cuenta_id' => (int) $comprobante->cuenta_id,
                'tipo' => (string) $comprobante->tipo,
                'serie' => (string) $comprobante->serie,
                'numero' => (string) $comprobante->numero,
                'correlativo' => $comprobante->serie.'-'.$comprobante->numero,
                'importe' => ApiRespuesta::monto((string) $comprobante->importe),
                'estado' => EstadoComprobante::Anulado->value,
            ];
        });
    }

    private function normalizarSerie(TipoComprobante $tipo, ?string $serie): string
    {
        $limpia = strtoupper(trim((string) $serie));
        if ($limpia === '') {
            return match ($tipo) {
                TipoComprobante::Boleta => 'B001',
                TipoComprobante::Factura => 'F001',
                TipoComprobante::NotaCredito => 'BC01',
            };
        }

        abort_unless(
            preg_match('/^[A-Z0-9]{3,20}$/', $limpia) === 1,
            422,
            'La serie del comprobante debe ser alfanumérica de 3 a 20 caracteres.',
        );

        return $limpia;
    }
}
