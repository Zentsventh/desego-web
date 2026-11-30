<?php

namespace Tests\Feature;

use App\Services\Atencion\AsistenteIaService;
use App\Services\Atencion\HerramientasBotService;
use App\Support\Desego\Domain\Rol;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class ChatbotOmnicanalTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_el_widget_reintenta_la_ia_si_la_derivacion_fue_por_un_fallo_del_proveedor(): void
    {
        $this->mock(AsistenteIaService::class, function ($asistente): void {
            $asistente->shouldReceive('responder')->twice()->andReturn(
                ['respuesta' => 'Proveedor temporalmente indisponible.', 'requiere_derivacion' => true, 'motivo_derivacion' => 'proveedor_no_disponible'],
                ['respuesta' => 'El ceviche clásico cuesta S/ 25.00.', 'requiere_derivacion' => false, 'motivo_derivacion' => null],
            );
        });

        $primeraRespuesta = $this->postJson('/chatbot/mensaje', ['message' => 'Quiero saber el precio del ceviche']);
        $primeraRespuesta->assertOk()->assertJsonPath('handoff_status', 'requested');
        $conversacionId = $primeraRespuesta->json('conversation_id');

        $this->postJson('/chatbot/mensaje', [
            'message' => '¿Cuánto cuesta el ceviche clásico?',
            'conversation_id' => $conversacionId,
        ])->assertOk()
            ->assertJsonPath('handoff_status', 'ai')
            ->assertJsonPath('conversation_id', $conversacionId)
            ->assertJsonPath('reply', 'El ceviche clásico cuesta S/ 25.00.');
    }

    public function test_las_funciones_de_gemini_sin_argumentos_omiten_el_esquema_de_parametros(): void
    {
        $declaraciones = array_column(app(HerramientasBotService::class)->declaraciones(), null, 'name');

        $this->assertArrayNotHasKey('parameters', $declaraciones['consultar_promociones']);
        $this->assertArrayNotHasKey('parameters', $declaraciones['consultar_informacion_restaurante']);
        $this->assertArrayHasKey('busqueda', $declaraciones['buscar_carta']['parameters']['properties']);
    }

    public function test_el_widget_publico_registra_la_conversacion_en_las_tablas_oficiales(): void
    {
        $respuesta = $this->postJson('/chatbot/mensaje', ['message' => 'Quiero hablar con una persona, por favor']);

        $respuesta->assertOk()->assertJsonPath('ok', true);
        $conversacionId = (int) $respuesta->json('conversation_id');

        $this->assertGreaterThan(0, $conversacionId);
        $this->assertDatabaseHas('conversaciones', ['id' => $conversacionId, 'canal' => 'web']);
        $this->assertDatabaseHas('mensajes', ['conversacion_id' => $conversacionId, 'autor_tipo' => 'cliente']);
        $respuesta->assertJsonPath('handoff_status', 'requested');
        $this->postJson('/chatbot/mensaje', [
            'message' => 'Sigo esperando',
            'conversation_id' => $conversacionId,
        ])->assertOk()->assertJsonPath('handoff_status', 'requested')->assertJsonPath('reply', null);
    }

    public function test_un_visitante_ajeno_no_puede_leer_la_conversacion_de_otro(): void
    {
        $respuesta = $this->postJson('/chatbot/mensaje', ['message' => 'Hola, ¿a qué hora abren?']);
        $conversacionId = (int) $respuesta->json('conversation_id');

        $this->flushSession();
        $this->getJson('/chatbot/'.$conversacionId.'/actualizaciones')->assertForbidden();
    }

    public function test_el_panel_muestra_la_bandeja_de_atencion_al_administrador(): void
    {
        $conversacionId = (int) $this->postJson('/chatbot/mensaje', ['message' => 'Necesito ayuda con mi reserva'])->json('conversation_id');
        $this->flushSession();

        $this->post('/admin', ['email' => 'admin@desego.test', 'password' => 'ClaveSegura#2026'])->assertRedirect('/admin');

        $this->get('/admin/seccion/chatbot')
            ->assertOk()
            ->assertInertia(fn ($pagina) => $pagina
                ->where('section', 'chatbot')
                ->where('data.conversations.total', 1)
                ->where('data.conversations.data.0.id', (string) $conversacionId));

        $this->getJson('/admin/chatbot/'.$conversacionId)
            ->assertOk()
            ->assertJsonPath('conversation.id', (string) $conversacionId)
            ->assertJsonStructure(['messages', 'staff_receipts', 'has_more']);
    }

    public function test_un_agente_puede_tomar_el_control_y_responder(): void
    {
        $conversacionId = (int) $this->postJson('/chatbot/mensaje', ['message' => 'Quiero hablar con un asesor'])->json('conversation_id');
        $this->crearUsuario(Rol::AgenteAtencion, 'agente@desego.test', 'Agente');
        $this->flushSession();

        $this->post('/admin', ['email' => 'agente@desego.test', 'password' => 'ClaveSegura#2026'])->assertRedirect('/admin');

        $this->postJson('/admin/chatbot/'.$conversacionId.'/tomar-control')->assertOk()->assertJsonPath('support_status', 'human');
        $this->postJson('/admin/chatbot/'.$conversacionId.'/responder', ['message' => 'Con gusto te ayudo.'])->assertOk();

        $this->assertDatabaseHas('mensajes', ['conversacion_id' => $conversacionId, 'autor_tipo' => 'agente', 'contenido' => 'Con gusto te ayudo.']);
    }

    public function test_un_mozo_no_accede_a_la_bandeja_de_atencion(): void
    {
        $this->crearUsuario(Rol::Mozo, 'mozo@desego.test', 'Mozo');
        $this->post('/admin', ['email' => 'mozo@desego.test', 'password' => 'ClaveSegura#2026'])->assertRedirect('/admin');

        $this->get('/admin/seccion/chatbot')->assertForbidden();
        $this->getJson('/admin/chatbot/1')->assertForbidden();
        $this->assertSame(0, DB::table('conversaciones')->count());
    }
}
