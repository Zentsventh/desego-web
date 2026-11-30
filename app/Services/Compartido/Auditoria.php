<?php

namespace App\Services\Compartido;

use Illuminate\Support\Facades\DB;

/**
 * Registro de auditoría comercial (tabla auditoria_eventos). No debe recibir secretos, contraseñas,
 * tokens, PAN ni CVV: solo un resumen mínimo de los datos afectados.
 */
class Auditoria
{
    /**
     * @param  array<string, mixed>  $resumen
     */
    public function registrar(?int $usuarioId, string $accion, string $entidad, ?int $registroId = null, array $resumen = []): void
    {
        DB::table('auditoria_eventos')->insert([
            'usuario_id' => $usuarioId,
            'accion' => mb_substr($accion, 0, 110),
            'entidad' => mb_substr($entidad, 0, 90),
            'registro_id' => $registroId,
            'datos_resumen' => $resumen === [] ? null : json_encode($resumen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'registrado_en' => now()->utc(),
        ]);
    }
}
