<?php

namespace Tests\Feature;

use App\Services\Atencion\AsistenteIaService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class ChatbotProveedoresTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_usa_las_cuatro_claves_en_orden_y_groq_consulta_la_carta(): void
    {
        $this->sembrarCatalogo();
        config([
            'services.gemini.api_key' => 'gemini-primera',
            'services.gemini.api_key_secondary' => 'gemini-segunda',
            'services.gemini.endpoint' => 'https://example.test/gemini',
            'services.groq.api_key' => 'groq-primera',
            'services.groq.api_key_secondary' => 'groq-segunda',
            'services.groq.endpoint' => 'https://example.test/groq',
        ]);
        Http::preventStrayRequests();
        $orden = [];
        Http::fake(['https://example.test/*' => function (Request $request) use (&$orden) {
            $clave = $request->header('x-goog-api-key')[0] ?? str_replace('Bearer ', '', $request->header('Authorization')[0] ?? '');
            $orden[] = $clave;
            if ($clave !== 'groq-segunda') {
                return Http::response([], 429);
            }
            if (count($orden) === 4) {
                return Http::response(['choices' => [['message' => [
                    'role' => 'assistant', 'content' => null, 'tool_calls' => [[
                        'id' => 'call-1', 'type' => 'function',
                        'function' => ['name' => 'buscar_carta', 'arguments' => '{"busqueda":"ceviche"}'],
                    ]],
                ]]]]);
            }

            return Http::response(['choices' => [['message' => ['role' => 'assistant', 'content' => 'Tenemos ceviche en la carta.']]]]);
        }]);

        $resultado = app(AsistenteIaService::class)->responder('precio de los platos de ceviche');

        $this->assertSame(['gemini-primera', 'gemini-segunda', 'groq-primera', 'groq-segunda', 'groq-segunda'], $orden);
        $this->assertFalse($resultado['requiere_derivacion']);
        $this->assertSame('groq', $resultado['fuente']);
        $this->assertContains('buscar_carta', $resultado['herramientas_usadas']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://example.test/groq'
            && collect($request['messages'])->contains(fn (array $mensaje): bool => $mensaje['role'] === 'tool' && str_contains($mensaje['content'], 'ceviche')));
    }

    public function test_no_ejecuta_herramientas_no_autorizadas_y_deriva_si_agota_los_proveedores(): void
    {
        config([
            'services.gemini.api_key' => null, 'services.gemini.api_key_secondary' => null,
            'services.groq.api_key' => 'groq-prueba', 'services.groq.api_key_secondary' => null,
            'services.groq.endpoint' => 'https://example.test/groq',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/groq' => Http::response(['choices' => [['message' => [
            'role' => 'assistant', 'tool_calls' => [['id' => '1', 'type' => 'function',
                'function' => ['name' => 'eliminar_pedidos', 'arguments' => '{}']]],
        ]]]])]);

        $resultado = app(AsistenteIaService::class)->responder('¿Qué platos ofrecen?');

        $this->assertTrue($resultado['requiere_derivacion']);
        $this->assertSame('proveedor_no_disponible', $resultado['motivo_derivacion']);
        Http::assertSentCount(1);
    }

    public function test_rechaza_una_respuesta_de_horario_sin_consultar_herramientas_y_prueba_el_respaldo(): void
    {
        config([
            'services.gemini.api_key' => 'primera', 'services.gemini.api_key_secondary' => 'segunda',
            'services.gemini.endpoint' => 'https://example.test/gemini',
            'services.groq.api_key' => null, 'services.groq.api_key_secondary' => null,
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/gemini' => function (Request $request) {
            if (($request->header('x-goog-api-key')[0] ?? '') === 'primera') {
                return Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Abrimos de 8:00 a 22:00.']]]]]]);
            }

            return Http::response([], 503);
        }]);

        $resultado = app(AsistenteIaService::class)->responder('¿Cuál es su horario de atención?');

        $this->assertSame('derivacion', $resultado['fuente']);
        $this->assertStringNotContainsString('8:00 a 22:00', $resultado['respuesta']);
        Http::assertSentCount(2);
    }

    public function test_informa_que_la_ia_no_esta_disponible_si_faltan_proveedores(): void
    {
        $this->sembrarCatalogo();
        config([
            'services.gemini.api_key' => null, 'services.gemini.api_key_secondary' => null,
            'services.groq.api_key' => null, 'services.groq.api_key_secondary' => null,
        ]);
        Http::preventStrayRequests();

        $resultado = app(AsistenteIaService::class)->responder('precio de los platos de ceviche');

        $this->assertTrue($resultado['requiere_derivacion']);
        $this->assertSame('proveedor_no_configurado', $resultado['motivo_derivacion']);
        Http::assertNothingSent();
    }
}
