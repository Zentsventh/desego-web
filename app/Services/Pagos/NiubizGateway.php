<?php

namespace App\Services\Pagos;

use App\Services\Compartido\ApiRespuesta;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Adaptador oficial hacia la pasarela de pagos Niubiz (sesiones de checkout, autorización y consulta servidor-a-servidor).
 *
 * Garantiza timeouts explícitos, prohíbe invocaciones HTTP dentro de transacciones SQL abiertas y jamás
 * almacena ni envía a logs números completos de tarjeta (PAN), códigos de seguridad (CVV) ni tokens sensibles.
 */
class NiubizGateway
{
    private const CAMPOS_SENSIBLES = [
        'pan',
        'card_number',
        'cardnumber',
        'cvv',
        'cvv2',
        'cvc',
        'securitycode',
        'security_code',
        'expirationmonth',
        'expirationyear',
        'tokenid',
        'transactiontoken',
        'password',
        'authorization',
    ];

    public function disponible(): bool
    {
        return filled($this->usuario())
            && filled($this->clave())
            && filled($this->merchantId())
            && in_array($this->entorno(), ['sandbox', 'production'], true);
    }

    public function esSandbox(): bool
    {
        return $this->entorno() !== 'production';
    }

    public function entorno(): string
    {
        return (string) (config('services.niubiz.env') ?: config('dining.niubiz.environment', 'sandbox'));
    }

    public function merchantId(): string
    {
        return trim((string) (config('services.niubiz.merchant_id') ?: config('dining.niubiz.merchant_id', '')));
    }

    public function baseUrl(): string
    {
        return $this->esSandbox()
            ? 'https://apisandbox.vnforappstest.com'
            : 'https://apiprod.vnforapps.com';
    }

    public function scriptUrl(): string
    {
        return $this->esSandbox()
            ? 'https://static-content-qas.vnforapps.com/v2/js/checkout.js?qa=true'
            : 'https://static-content.vnforapps.com/v2/js/checkout.js';
    }

    /**
     * Solicita el token de seguridad efímero de Niubiz mediante autenticación básica.
     */
    public function obtenerTokenSeguridad(): string
    {
        $this->asegurarSinTransaccionSql();
        if (! $this->disponible()) {
            throw new RuntimeException('La pasarela Niubiz no está configurada.');
        }

        $respuesta = Http::connectTimeout($this->connectTimeout())
            ->timeout($this->readTimeout())
            ->withBasicAuth($this->usuario(), $this->clave())
            ->get($this->baseUrl().'/api.security/v1/security');

        $token = trim($respuesta->body());
        if (! $respuesta->successful() || $token === '') {
            Log::warning('Niubiz no pudo emitir el token de seguridad.', [
                'entorno' => $this->entorno(),
                'http_status' => $respuesta->status(),
            ]);
            throw new RuntimeException('Niubiz no emitió un token de seguridad válido.');
        }

        return $token;
    }

    /**
     * Crea una sesión de formulario de checkout web en Niubiz.
     *
     * @param  array<string, scalar>  $datosAntifraude
     * @param  array<string, scalar>  $datosMapa
     * @return array{session_key: string, merchant_id: string, script_url: string, sandbox: bool}
     */
    public function crearSesionCheckout(
        string $monto,
        string $ipCliente = '127.0.0.1',
        array $datosAntifraude = [],
        array $datosMapa = [],
    ): array {
        $this->asegurarSinTransaccionSql();
        $this->validarDatosCheckout($datosAntifraude, $datosMapa);
        $tokenSeguridad = $this->obtenerTokenSeguridad();

        $cuerpo = [
            'channel' => 'web',
            'amount' => (float) ApiRespuesta::monto($monto),
            'antifraud' => [
                'clientIp' => $ipCliente !== '' ? $ipCliente : '127.0.0.1',
                'merchantDefineData' => $datosAntifraude,
            ],
            'dataMap' => $datosMapa,
        ];

        $respuesta = Http::connectTimeout($this->connectTimeout())
            ->timeout($this->readTimeout())
            ->withHeaders([
                'Accept' => 'application/json',
                'Authorization' => $tokenSeguridad,
                'Content-Type' => 'application/json',
            ])
            ->withoutRedirecting()
            ->post($this->baseUrl().'/api.ecommerce/v2/ecommerce/token/session/'.$this->merchantId(), $cuerpo);

        $sessionKey = $respuesta->json('sessionKey');
        if (! $respuesta->successful() || ! is_string($sessionKey) || trim($sessionKey) === '') {
            $codigoError = $respuesta->json('errorCode') ?? $respuesta->json('code');
            $mensajeError = $respuesta->json('errorMessage') ?? $respuesta->json('message');
            if (! is_string($mensajeError) || trim($mensajeError) === '') {
                $mensajeError = trim(strip_tags($respuesta->body()));
            }
            if (is_string($mensajeError)) {
                $mensajeError = preg_replace('/\b\d{13,19}\b/', '[REDACTED]', $mensajeError) ?? '';
                $mensajeError = preg_replace('/\b[A-Za-z0-9._-]{32,}\b/', '[REDACTED]', $mensajeError) ?? '';
            }
            Log::warning('Niubiz no pudo crear la sesión de checkout.', [
                'entorno' => $this->entorno(),
                'http_status' => $respuesta->status(),
                'codigo_error' => is_scalar($codigoError) ? mb_substr((string) $codigoError, 0, 80) : null,
                'mensaje_error' => is_string($mensajeError) ? mb_substr($mensajeError, 0, 160) : null,
                'redirect_location' => $respuesta->status() >= 300 && $respuesta->status() < 400
                    ? $respuesta->header('Location')
                    : null,
            ]);
            throw new RuntimeException('Niubiz no pudo crear la sesión de checkout.');
        }

        return [
            'session_key' => trim($sessionKey),
            'merchant_id' => $this->merchantId(),
            'script_url' => $this->scriptUrl(),
            'sandbox' => $this->esSandbox(),
        ];
    }

    /**
     * @param  array<string, scalar>  $datosAntifraude
     * @param  array<string, scalar>  $datosMapa
     */
    private function validarDatosCheckout(array $datosAntifraude, array $datosMapa): void
    {
        foreach (['MDD4', 'MDD32', 'MDD75', 'MDD77'] as $campo) {
            if (! isset($datosAntifraude[$campo]) || trim((string) $datosAntifraude[$campo]) === '') {
                throw new LogicException('Falta un dato antifraude obligatorio para crear el checkout de Niubiz.');
            }
        }

        foreach ([
            'cardholderCity',
            'cardholderCountry',
            'cardholderAddress',
            'cardholderPostalCode',
            'cardholderState',
            'cardholderPhoneNumber',
        ] as $campo) {
            if (! isset($datosMapa[$campo]) || trim((string) $datosMapa[$campo]) === '') {
                throw new LogicException('Falta un dato de facturación obligatorio para crear el checkout de Niubiz.');
            }
        }
    }

    /**
     * Autoriza servidor-a-servidor una transacción de comercio electrónico con el token efímero devuelto por el formulario.
     *
     * @return array{resultado: string, codigo_accion: ?string, transaccion_id: ?string, monto_autorizado: ?string, moneda: ?string, referencia: ?string, merchant_id: ?string, respuesta_hash: ?string, mensaje: string}
     */
    public function autorizarTransaccion(
        string $referencia,
        string $montoEsperado,
        string $transactionToken,
        string $monedaEsperada = 'PEN',
    ): array {
        $this->asegurarSinTransaccionSql();

        try {
            $tokenSeguridad = $this->obtenerTokenSeguridad();
            $respuesta = Http::connectTimeout($this->connectTimeout())
                ->timeout($this->authorizationTimeout())
                ->withHeaders(['Authorization' => $tokenSeguridad])
                ->post($this->baseUrl().'/api.authorization/v3/authorization/ecommerce/'.$this->merchantId(), [
                    'channel' => 'web',
                    'captureType' => 'manual',
                    'countable' => true,
                    'order' => [
                        'tokenId' => $transactionToken,
                        'purchaseNumber' => $referencia,
                        'amount' => (float) ApiRespuesta::monto($montoEsperado),
                        'currency' => $monedaEsperada,
                    ],
                ]);
        } catch (Throwable $excepcion) {
            Log::warning('Tiempo de espera o error de red al autorizar pago con Niubiz.', [
                'referencia' => $referencia,
                'excepcion' => $excepcion::class,
            ]);

            return [
                'resultado' => 'pendiente',
                'codigo_accion' => null,
                'transaccion_id' => null,
                'monto_autorizado' => null,
                'moneda' => null,
                'referencia' => $referencia,
                'merchant_id' => $this->merchantId(),
                'respuesta_hash' => null,
                'mensaje' => 'Niubiz aún no confirmó el resultado de la operación. El pago permanece pendiente de verificación.',
            ];
        }

        return $this->interpretarRespuesta($respuesta, $referencia, $montoEsperado, $monedaEsperada, false);
    }

    /**
     * Consulta oficial servidor-a-servidor de una operación por su referencia (purchaseNumber).
     *
     * @return array{resultado: string, codigo_accion: ?string, transaccion_id: ?string, monto_autorizado: ?string, moneda: ?string, referencia: ?string, merchant_id: ?string, respuesta_hash: ?string, mensaje: string}
     */
    public function consultarTransaccion(
        string $referencia,
        string $montoEsperado,
        string $monedaEsperada = 'PEN',
    ): array {
        $this->asegurarSinTransaccionSql();

        try {
            $tokenSeguridad = $this->obtenerTokenSeguridad();
            $respuesta = Http::connectTimeout($this->connectTimeout())
                ->timeout($this->readTimeout())
                ->withHeaders(['Authorization' => $tokenSeguridad])
                ->get($this->baseUrl().'/api.authorization/v3/retrieve/purchase/'.$this->merchantId().'/'.$referencia);
        } catch (Throwable $excepcion) {
            Log::warning('Tiempo de espera o error de red al consultar operación en Niubiz.', [
                'referencia' => $referencia,
                'excepcion' => $excepcion::class,
            ]);

            return [
                'resultado' => 'pendiente',
                'codigo_accion' => null,
                'transaccion_id' => null,
                'monto_autorizado' => null,
                'moneda' => null,
                'referencia' => $referencia,
                'merchant_id' => $this->merchantId(),
                'respuesta_hash' => null,
                'mensaje' => 'No se pudo consultar el estado en Niubiz. El pago sigue pendiente.',
            ];
        }

        return $this->interpretarRespuesta($respuesta, $referencia, $montoEsperado, $monedaEsperada, true);
    }

    /**
     * Limpia campos sensibles de tarjeta o credenciales antes de calcular huellas o registrar eventos.
     *
     * @param  array<array-key, mixed>  $datos
     * @return array<array-key, mixed>
     */
    public function sanitizarDatos(array $datos): array
    {
        $limpios = [];
        foreach ($datos as $clave => $valor) {
            $claveNormalizada = strtolower(str_replace(['-', ' '], '_', (string) $clave));
            if (in_array($claveNormalizada, self::CAMPOS_SENSIBLES, true) || in_array(str_replace('_', '', $claveNormalizada), self::CAMPOS_SENSIBLES, true)) {
                continue;
            }
            if (is_array($valor)) {
                $limpios[$clave] = $this->sanitizarDatos($valor);

                continue;
            }
            if (is_string($valor)) {
                $limpios[$clave] = preg_replace('/\b\d{13,19}\b/', '[TARJETA_REDACTADA]', $valor) ?? $valor;

                continue;
            }
            $limpios[$clave] = $valor;
        }

        return $limpios;
    }

    /**
     * @return array{resultado: string, codigo_accion: ?string, transaccion_id: ?string, monto_autorizado: ?string, moneda: ?string, referencia: ?string, merchant_id: ?string, respuesta_hash: ?string, mensaje: string}
     */
    private function interpretarRespuesta(
        Response $respuesta,
        string $referenciaEsperada,
        string $montoEsperado,
        string $monedaEsperada,
        bool $esConsulta,
    ): array {
        $json = $respuesta->json();
        $cuerpo = is_array($json) ? (array_is_list($json) && isset($json[0]) && is_array($json[0]) ? $json[0] : $json) : [];
        $sanitizado = $this->sanitizarDatos($cuerpo);
        $respuestaHash = $sanitizado === []
            ? hash('sha256', (string) $respuesta->status())
            : hash('sha256', json_encode($sanitizado, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');

        $orden = is_array($cuerpo['order'] ?? null) ? $cuerpo['order'] : [];
        $dataMap = is_array($cuerpo['dataMap'] ?? null) ? $cuerpo['dataMap'] : [];
        $data = is_array($cuerpo['data'] ?? null) ? $cuerpo['data'] : [];
        $fulfillment = is_array($cuerpo['fulfillment'] ?? null) ? $cuerpo['fulfillment'] : [];

        $codigoAccion = isset($dataMap['ACTION_CODE']) ? (string) $dataMap['ACTION_CODE']
            : (isset($data['ACTION_CODE']) ? (string) $data['ACTION_CODE']
                : (isset($orden['actionCode']) ? (string) $orden['actionCode'] : null));

        $estadoProveedor = isset($dataMap['STATUS']) ? (string) $dataMap['STATUS']
            : (isset($data['STATUS']) ? (string) $data['STATUS']
                : (isset($orden['status']) ? (string) $orden['status'] : null));

        $transaccionId = isset($orden['transactionId']) ? (string) $orden['transactionId']
            : (isset($dataMap['TRANSACTION_ID']) ? (string) $dataMap['TRANSACTION_ID'] : null);

        $moneda = isset($orden['currency']) ? (string) $orden['currency']
            : (isset($dataMap['CURRENCY']) ? (string) $dataMap['CURRENCY'] : null);

        $referenciaRecibida = isset($orden['purchaseNumber']) ? (string) $orden['purchaseNumber'] : $referenciaEsperada;

        $montoBruto = $orden['authorizedAmount'] ?? $orden['amount'] ?? $dataMap['AMOUNT'] ?? $data['AMOUNT'] ?? null;
        $montoAutorizado = $montoBruto !== null && is_numeric($montoBruto) ? ApiRespuesta::monto((float) $montoBruto) : null;

        $merchantRecibido = isset($fulfillment['merchantId']) && $fulfillment['merchantId'] !== ''
            ? (string) $fulfillment['merchantId']
            : $this->merchantId();

        if ($respuesta->serverError()) {
            return [
                'resultado' => 'pendiente',
                'codigo_accion' => $codigoAccion,
                'transaccion_id' => $transaccionId,
                'monto_autorizado' => $montoAutorizado,
                'moneda' => $moneda,
                'referencia' => $referenciaRecibida,
                'merchant_id' => $merchantRecibido,
                'respuesta_hash' => $respuestaHash,
                'mensaje' => 'Niubiz devolvió un error temporal. La operación queda pendiente de verificación.',
            ];
        }

        $estadoConsultaValido = ! $esConsulta
            || $estadoProveedor === null
            || in_array($estadoProveedor, ['Authorized', 'Confirmed', 'Authorized/Confirmed'], true);

        $coincide = $respuesta->successful()
            && $codigoAccion === '000'
            && $estadoConsultaValido
            && $moneda === $monedaEsperada
            && $referenciaRecibida === $referenciaEsperada
            && $merchantRecibido === $this->merchantId()
            && $montoAutorizado !== null
            && (int) round((float) $montoAutorizado * 100) === (int) round((float) $montoEsperado * 100);

        if ($coincide) {
            return [
                'resultado' => 'aprobado',
                'codigo_accion' => $codigoAccion,
                'transaccion_id' => $transaccionId ?: ('NBZ-'.$referenciaEsperada),
                'monto_autorizado' => $montoAutorizado,
                'moneda' => $moneda,
                'referencia' => $referenciaRecibida,
                'merchant_id' => $merchantRecibido,
                'respuesta_hash' => $respuestaHash,
                'mensaje' => 'Pago verificado y aprobado por Niubiz.',
            ];
        }

        $rechazadoExplicito = ($codigoAccion !== null && $codigoAccion !== '' && $codigoAccion !== '000')
            || in_array($estadoProveedor, ['Not Authorized', 'Denied', 'Rejected'], true)
            || ($respuesta->successful() && $codigoAccion === '000' && (
                $moneda !== $monedaEsperada
                || $referenciaRecibida !== $referenciaEsperada
                || $merchantRecibido !== $this->merchantId()
                || $montoAutorizado === null
                || (int) round((float) $montoAutorizado * 100) !== (int) round((float) $montoEsperado * 100)
            ))
            || ($respuesta->clientError() && $respuesta->status() !== 404 && $respuesta->status() !== 408 && $respuesta->status() !== 429);

        if ($rechazadoExplicito) {
            return [
                'resultado' => 'rechazado',
                'codigo_accion' => $codigoAccion,
                'transaccion_id' => $transaccionId,
                'monto_autorizado' => $montoAutorizado,
                'moneda' => $moneda,
                'referencia' => $referenciaRecibida,
                'merchant_id' => $merchantRecibido,
                'respuesta_hash' => $respuestaHash,
                'mensaje' => 'Niubiz rechazó la autorización de la tarjeta o detectó discrepancia en los datos.',
            ];
        }

        return [
            'resultado' => 'pendiente',
            'codigo_accion' => $codigoAccion,
            'transaccion_id' => $transaccionId,
            'monto_autorizado' => $montoAutorizado,
            'moneda' => $moneda,
            'referencia' => $referenciaRecibida,
            'merchant_id' => $merchantRecibido,
            'respuesta_hash' => $respuestaHash,
            'mensaje' => 'La operación continúa pendiente de confirmación en Niubiz.',
        ];
    }

    private function asegurarSinTransaccionSql(): void
    {
        if (DB::transactionLevel() > 0) {
            throw new LogicException('No se permite invocar NiubizGateway con una transacción SQL abierta.');
        }
    }

    private function usuario(): string
    {
        return trim((string) (config('services.niubiz.user') ?: config('dining.niubiz.user', '')));
    }

    private function clave(): string
    {
        return (string) (config('services.niubiz.password') ?: config('dining.niubiz.password', ''));
    }

    private function connectTimeout(): int
    {
        return max(1, (int) config('services.niubiz.connect_timeout', 5));
    }

    private function readTimeout(): int
    {
        return max(2, (int) config('services.niubiz.timeout', 15));
    }

    private function authorizationTimeout(): int
    {
        return max(2, (int) config('services.niubiz.authorization_timeout', 25));
    }
}
