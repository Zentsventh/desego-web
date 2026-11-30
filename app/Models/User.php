<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Cuenta de acceso (tabla usuarios). El nombre visible vive en clientes.nombre o empleados.nombre.
 */
#[Table('usuarios', timestamps: false)]
#[Fillable(['correo', 'clave_hash', 'estado', 'creado_en', 'ultimo_acceso_en'])]
#[Hidden(['clave_hash'])]
class User extends Authenticatable
{
    protected $authPasswordName = 'clave_hash';

    protected $rememberTokenName = '';

    protected function casts(): array
    {
        return ['clave_hash' => 'hashed', 'creado_en' => 'datetime', 'ultimo_acceso_en' => 'datetime'];
    }
}
