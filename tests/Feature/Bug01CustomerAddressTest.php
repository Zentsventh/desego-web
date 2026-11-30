<?php

namespace Tests\Feature;

use Tests\TestCase;

class Bug01CustomerAddressTest extends TestCase
{
    public function test_default_address_validation_fails_with_invalid_id(): void
    {
        $response = $this->withHeaders(['Accept' => 'application/json'])->post('/cuenta/direcciones/abc/predeterminada');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['id']);
    }

    public function test_default_address_validation_fails_with_zero_or_negative_id(): void
    {
        $response = $this->withHeaders(['Accept' => 'application/json'])->post('/cuenta/direcciones/0/predeterminada', ['id' => 0]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['id']);
    }
}
