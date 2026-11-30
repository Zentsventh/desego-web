<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Services\Salon\SalonService;
use Tests\Concerns\CreatesRestaurantDatabase;
use Tests\TestCase;

class Bug02MesaQrTest extends TestCase
{
    use CreatesRestaurantDatabase;

    public function test_mesa_qr_token_valid_returns_200(): void
    {
        $salon = app(SalonService::class);
        $salon->asegurarCodigosQr();
        $mesa = Mesa::first();

        $response = $this->get('/mesa/'.$mesa->qr_codigo);

        $response->assertStatus(200);
    }

    public function test_mesa_qr_token_invalid_returns_404(): void
    {
        $response = $this->get('/mesa/token-inexistente-12345');

        $response->assertStatus(404);
    }
}
