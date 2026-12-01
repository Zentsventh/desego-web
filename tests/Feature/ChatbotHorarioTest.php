<?php

namespace Tests\Feature;

use App\Services\Compartido\ParametrosNegocio;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class ChatbotHorarioTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_la_ia_consulta_el_horario_configurado_y_responde(): void
    {
        config(['services.gemini.api_key' => 'prueba', 'services.gemini.api_key_secondary' => null, 'services.gemini.endpoint' => 'https://example.test/gemini', 'services.groq.api_key' => null, 'services.groq.api_key_secondary' => null]);
        app(ParametrosNegocio::class)->guardar('restaurante.horario', [
            '1' => ['abre' => '10:00', 'cierra' => '16:00', 'cerrado' => false],
            '7' => ['abre' => '09:00', 'cierra' => '17:00', 'cerrado' => true],
        ], $this->administradorId);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/gemini' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'consultar_informacion_restaurante', 'args' => []]]]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'El lunes atendemos de 10:00 a 16:00 y el domingo est? cerrado.']]]]]])]);

        $this->postJson('/chatbot/mensaje', ['message' => '?Cu?l es el horario de atenci?n?'])
            ->assertOk()->assertJsonPath('handoff_status', 'ai')
            ->assertJsonPath('reply', 'El lunes atendemos de 10:00 a 16:00 y el domingo est? cerrado.');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE), '10:00'));
        Http::assertSent(fn (Request $request): bool => str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE), '"args":{}'));
    }

    public function test_deriva_cuando_no_hay_proveedor_en_vez_de_fingir_una_respuesta_de_ia(): void
    {
        config(['services.gemini.api_key' => null, 'services.gemini.api_key_secondary' => null, 'services.groq.api_key' => null, 'services.groq.api_key_secondary' => null]);
        $this->postJson('/chatbot/mensaje', ['message' => '?Cu?l es el horario de atenci?n?'])
            ->assertOk()->assertJsonPath('handoff_status', 'requested');
    }

    public function test_deriva_cuando_el_proveedor_falla(): void
    {
        config(['services.gemini.api_key' => 'prueba', 'services.gemini.api_key_secondary' => null, 'services.gemini.endpoint' => 'https://example.test/gemini', 'services.groq.api_key' => null, 'services.groq.api_key_secondary' => null]);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/gemini' => Http::response([], 503)]);
        $this->postJson('/chatbot/mensaje', ['message' => '?Cu?l es el horario de atenci?n?'])
            ->assertOk()->assertJsonPath('handoff_status', 'requested');
        Http::assertSentCount(1);
    }

    public function test_la_ia_usa_la_direccion_configurada_para_responder(): void
    {
        config(['services.gemini.api_key' => 'prueba', 'services.gemini.api_key_secondary' => null, 'services.gemini.endpoint' => 'https://example.test/gemini', 'services.groq.api_key' => null, 'services.groq.api_key_secondary' => null]);
        app(ParametrosNegocio::class)->guardar('restaurante.datos', ['direccion' => 'Av. de Prueba 123, Ate'], $this->administradorId);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/gemini' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'consultar_informacion_restaurante', 'args' => []]]]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Estamos en Av. de Prueba 123, Ate.']]]]]])]);
        $this->postJson('/chatbot/mensaje', ['message' => 'Donde est?n ubicados?'])
            ->assertOk()->assertJsonPath('handoff_status', 'ai')->assertJsonPath('reply', 'Estamos en Av. de Prueba 123, Ate.');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE), 'Av. de Prueba 123, Ate'));
    }

    public function test_reanuda_el_bot_tras_un_fallo_de_configuracion_cuando_vuelve_el_proveedor(): void
    {
        config(['services.gemini.api_key' => null, 'services.gemini.api_key_secondary' => null, 'services.groq.api_key' => null, 'services.groq.api_key_secondary' => null]);
        $primera = $this->postJson('/chatbot/mensaje', ['message' => '?Qu? me recomiendas?'])
            ->assertOk()->assertJsonPath('handoff_status', 'requested');
        config(['services.gemini.api_key' => 'prueba', 'services.gemini.endpoint' => 'https://example.test/gemini']);
        Http::preventStrayRequests();
        Http::fake(['https://example.test/gemini' => Http::sequence()
            ->push(['candidates' => [['content' => ['parts' => [['functionCall' => ['name' => 'consultar_informacion_restaurante', 'args' => []]]]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => 'Nos encontramos en Huayc?n.']]]]]])]);
        $this->postJson('/chatbot/mensaje', ['message' => 'Donde est?n ubicados?', 'conversation_id' => $primera->json('conversation_id')])
            ->assertOk()->assertJsonPath('handoff_status', 'ai')
            ->assertJsonPath('reply', 'Nos encontramos en Huayc?n.');
        Http::assertSentCount(2);
    }
}
