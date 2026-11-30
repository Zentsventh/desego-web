<?php

namespace App\Http\Middleware;

use App\Services\Compartido\IdentidadService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $identidad = app(IdentidadService::class);

        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn (): ?array => ($actor = $identidad->actor($request)) !== null
                    ? $identidad->formatearUsuarioInertia($actor)
                    : null,
            ],
            'csrfToken' => fn (): ?string => $request->hasSession() ? $request->session()->token() : null,
            'flash' => [
                'success' => fn (): mixed => $request->hasSession() ? $request->session()->get('success') : null,
                'error' => fn (): mixed => $request->hasSession() ? $request->session()->get('error') : null,
                'result' => fn (): mixed => $request->hasSession() ? $request->session()->get('result') : null,
            ],
        ];
    }
}
