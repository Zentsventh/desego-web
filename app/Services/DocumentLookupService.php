<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DocumentLookupService
{
    /**
     * Consulta un DNI (8 dígitos) o RUC (11 dígitos) en RENIEC / SUNAT con múltiples proveedores y fallback.
     *
     * @return array{success: bool, message?: string, data?: array<string, string>}
     */
    public function lookup(string $type, string $number): array
    {
        $type = strtoupper(trim($type));
        $number = trim($number);

        if (! in_array($type, ['DNI', 'RUC'], true) || ! preg_match($type === 'DNI' ? '/^\d{8}$/' : '/^\d{11}$/', $number)) {
            return [
                'success' => false,
                'message' => $type === 'DNI' ? 'El DNI debe tener exactamente 8 dígitos numéricos.' : 'El RUC debe tener exactamente 11 dígitos numéricos.',
            ];
        }

        $cacheKey = 'document_lookup:'.strtolower($type).':'.$number;
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $remoteResult = $this->queryRemoteProviders($type, $number);
        if ($remoteResult !== null) {
            Cache::put($cacheKey, $remoteResult, now()->addHours(24));

            return $remoteResult;
        }

        return [
            'success' => false,
            'message' => 'No se pudo verificar el documento. Puedes ingresar los datos manualmente.',
        ];
    }

    /**
     * Consulta proveedores HTTP para DNI o RUC.
     *
     * @return array{success: bool, message?: string, data?: array<string, string>}|null
     */
    protected function queryRemoteProviders(string $type, string $number): ?array
    {
        $token = trim((string) config('services.apiperu.token', ''));
        $configuredBaseUrl = rtrim((string) config('services.apiperu.document_url', ''), '/');
        $esTokenApiPeru = $token !== '' && (
            str_contains($configuredBaseUrl, 'apiperu.dev')
            || (! str_starts_with($token, 'apis-token-') && preg_match('/^[a-f0-9]{40,128}$/i', $token) === 1)
        );

        // Construir lista de endpoints priorizados
        $attempts = [];

        if ($esTokenApiPeru) {
            $docKey = $type === 'DNI' ? 'dni' : 'ruc';
            $attempts[] = [
                'method' => 'POST',
                'url' => 'https://apiperu.dev/api/'.$docKey,
                'body' => [$docKey => $number],
                'token' => $token,
                'version' => 'apiperu_post',
            ];
            $attempts[] = [
                'method' => 'GET',
                'url' => 'https://apiperu.dev/api/'.$docKey.'/'.$number,
                'token' => $token,
                'version' => 'apiperu_get',
            ];
        }

        // Si hay baseUrl y token configurados en services.php (ej. apis.net.pe v2)
        if ($configuredBaseUrl !== '' && $token !== '') {
            $path = $type === 'DNI' ? '/reniec/dni' : '/sunat/ruc';
            $attempts[] = [
                'method' => 'GET',
                'url' => $configuredBaseUrl.$path.'?numero='.$number,
                'token' => $token,
                'version' => 'v2',
            ];
        }

        // Endpoint alternativo apiperu.dev si no se priorizó arriba
        if ($token !== '' && ! $esTokenApiPeru) {
            $docKey = $type === 'DNI' ? 'dni' : 'ruc';
            $attempts[] = [
                'method' => 'POST',
                'url' => 'https://apiperu.dev/api/'.$docKey,
                'body' => [$docKey => $number],
                'token' => $token,
                'version' => 'apiperu_post',
            ];
            $attempts[] = [
                'method' => 'GET',
                'url' => 'https://apiperu.dev/api/'.$docKey.'/'.$number,
                'token' => $token,
                'version' => 'apiperu_get',
            ];
        }

        // Endpoint v1 abierto de apis.net.pe como respaldo
        $attempts[] = [
            'method' => 'GET',
            'url' => 'https://api.apis.net.pe/v1/'.($type === 'DNI' ? 'dni' : 'ruc').'?numero='.$number,
            'token' => null,
            'version' => 'v1',
        ];

        foreach ($attempts as $attempt) {
            try {
                $client = Http::acceptJson()->connectTimeout(4)->timeout(8);
                if (! empty($attempt['token'])) {
                    $client = $client->withToken($attempt['token']);
                }

                $response = ($attempt['method'] ?? 'GET') === 'POST'
                    ? $client->post($attempt['url'], $attempt['body'] ?? [])
                    : $client->get($attempt['url']);

                if (! $response->successful()) {
                    continue;
                }

                $payload = $response->json();
                if (! is_array($payload)) {
                    continue;
                }

                if (array_key_exists('success', $payload) && $payload['success'] === false) {
                    continue;
                }

                // Normalizar respuesta
                $data = $payload['data'] ?? $payload;
                if (! is_array($data) || empty($data)) {
                    continue;
                }

                if ($type === 'DNI') {
                    $names = trim((string) ($data['nombres'] ?? $data['nombre'] ?? ''));
                    $paterno = trim((string) ($data['apellidoPaterno'] ?? $data['apellido_paterno'] ?? ''));
                    $materno = trim((string) ($data['apellidoMaterno'] ?? $data['apellido_materno'] ?? ''));
                    $fullName = trim((string) ($data['nombre_completo'] ?? $data['nombre'] ?? "{$names} {$paterno} {$materno}"));

                    if ($names !== '' || $fullName !== '') {
                        return [
                            'success' => true,
                            'data' => [
                                'nombres' => $names ?: $fullName,
                                'apellido_paterno' => $paterno,
                                'apellido_materno' => $materno,
                                'nombre_completo' => $fullName ?: trim("{$names} {$paterno} {$materno}"),
                                'document_number' => $number,
                                'document_type' => 'DNI',
                            ],
                        ];
                    }
                } else {
                    $businessName = trim((string) ($data['razonSocial'] ?? $data['nombre'] ?? $data['nombre_o_razon_social'] ?? ''));
                    $address = trim((string) ($data['direccion'] ?? $data['direccion_completa'] ?? ''));

                    if ($businessName !== '') {
                        return [
                            'success' => true,
                            'data' => [
                                'nombre_o_razon_social' => $businessName,
                                'direccion_completa' => $address,
                                'estado' => (string) ($data['estado'] ?? 'ACTIVO'),
                                'condicion' => (string) ($data['condicion'] ?? 'HABIDO'),
                                'document_number' => $number,
                                'document_type' => 'RUC',
                            ],
                        ];
                    }
                }
            } catch (\Throwable $exception) {
                Log::debug('Fallo consulta documento en endpoint', [
                    'url' => $attempt['url'],
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return null;
    }
}
