<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\Desego\Domain\EstadoUsuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'correo' => fake()->unique()->safeEmail(),
            'clave_hash' => static::$password ??= Hash::make('password'),
            'estado' => EstadoUsuario::Activo->value,
            'creado_en' => now()->utc(),
        ];
    }
}
