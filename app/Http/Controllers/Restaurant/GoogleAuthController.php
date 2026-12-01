<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Services\Compartido\Auditoria;
use App\Services\Compartido\IdentidadService;
use App\Services\GoogleIdentityTokenVerifier;
use App\Support\Desego\Actor;
use App\Support\Desego\Domain\Canal;
use App\Support\Desego\Domain\EstadoUsuario;
use App\Support\Desego\Domain\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    public function __construct(private IdentidadService $identidad, private Auditoria $auditoria) {}

    public function mobileChallenge(Request $request): JsonResponse
    {
        $clientId = (string) config('services.google.client_id');
        abort_unless($clientId !== '', 503, 'Google no esta configurado.');

        $nonce = Str::random(64);
        $request->session()->put('google_mobile_nonce', $nonce);
        $request->session()->put('google_mobile_expires', now()->addMinutes(5)->timestamp);

        return response()->json(['ok' => true, 'clientId' => $clientId, 'nonce' => $nonce])->header('Cache-Control', 'no-store');
    }

    public function mobileLogin(Request $request, GoogleIdentityTokenVerifier $verifier): JsonResponse
    {
        $validated = $request->validate(['id_token' => ['required', 'string', 'max:10000']]);
        $nonce = $request->session()->pull('google_mobile_nonce');
        $expires = (int) $request->session()->pull('google_mobile_expires', 0);
        abort_unless(is_string($nonce) && $expires > now()->timestamp, 401, 'Vuelve a seleccionar tu cuenta de Google.');

        $profile = $verifier->verify($validated['id_token'], $nonce);
        $actor = $this->loginWithProfile($request, $profile);

        return response()->json([
            'ok' => true,
            'user' => $this->identidad->formatearUsuarioInertia($actor),
            'csrfToken' => $request->session()->token(),
        ])->header('Cache-Control', 'no-store');
    }

    public function redirect(Request $request): RedirectResponse
    {
        $clientId = (string) config('services.google.client_id');
        $redirectUri = (string) config('services.google.redirect_uri');
        if ($clientId === '' || (string) config('services.google.client_secret') === '' || $redirectUri === '') {
            return redirect()->route('restaurant.login')->with('error', 'Google no esta configurado en el servidor.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);
        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->has('error') || ! $request->filled('code')) {
            return redirect()->route('restaurant.login')->with('error', 'El inicio de sesion con Google fue cancelado.');
        }

        $state = $request->session()->pull('google_oauth_state');
        if (! is_string($state) || ! hash_equals($state, (string) $request->input('state'))) {
            return redirect()->route('restaurant.login')->with('error', 'La verificacion de Google expiro. Intenta de nuevo.');
        }

        $tokenResponse = Http::asForm()->connectTimeout(5)->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'client_id' => (string) config('services.google.client_id'),
            'client_secret' => (string) config('services.google.client_secret'),
            'code' => (string) $request->input('code'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => (string) config('services.google.redirect_uri'),
        ]);
        if (! $tokenResponse->successful() || ! is_string($tokenResponse->json('access_token'))) {
            return redirect()->route('restaurant.login')->with('error', 'Google no pudo validar el acceso.');
        }

        $profileResponse = Http::withToken($tokenResponse->json('access_token'))->connectTimeout(5)->timeout(10)->get('https://www.googleapis.com/oauth2/v3/userinfo');
        if (! $profileResponse->successful() || ! is_array($profileResponse->json())) {
            return redirect()->route('restaurant.login')->with('error', 'Google no pudo entregar el perfil.');
        }

        $actor = $this->loginWithProfile($request, $profileResponse->json());

        return redirect('/cuenta')->with('success', 'Bienvenido(a) a DESEGO, '.$actor->nombre.'.');
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function loginWithProfile(Request $request, array $profile): Actor
    {
        abort_unless(($profile['email_verified'] ?? false) === true && is_string($profile['sub'] ?? null), 401, 'La cuenta de Google no esta verificada.');
        $email = mb_strtolower(trim((string) ($profile['email'] ?? '')));
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL), 401, 'Google no entrego un correo valido.');

        $userId = $this->resolveCustomer($email, trim((string) ($profile['name'] ?? 'Cliente DESEGO')));
        DB::table('usuarios')->where('id', $userId)->update(['ultimo_acceso_en' => now()->utc()]);
        $actor = $this->identidad->establecerSesionWeb($request, $userId);
        abort_if($actor === null || ! $actor->tieneRol(Rol::Cliente), 403, 'La cuenta no tiene acceso de cliente.');
        $this->auditoria->registrar($userId, 'auth.login_google', 'usuarios', $userId);

        return $actor;
    }

    private function resolveCustomer(string $email, string $name): int
    {
        return DB::transaction(function () use ($email, $name): int {
            $existing = DB::table('usuarios')->where('correo', $email)->first(['id', 'estado']);
            if ($existing !== null) {
                abort_unless($existing->estado === EstadoUsuario::Activo->value, 403, 'La cuenta esta desactivada.');
                $hasCustomerRole = DB::table('usuarios_roles')
                    ->join('roles', 'roles.id', '=', 'usuarios_roles.rol_id')
                    ->where('usuarios_roles.usuario_id', $existing->id)
                    ->where('roles.codigo', Rol::Cliente->value)
                    ->where('roles.activo', 1)
                    ->exists();
                abort_unless($hasCustomerRole, 403, 'La cuenta pertenece al personal.');
                $userId = (int) $existing->id;
            } else {
                $roleId = DB::table('roles')->where('codigo', Rol::Cliente->value)->value('id');
                abort_if($roleId === null, 503, 'El rol de cliente no esta configurado.');
                $now = now()->utc();
                $userId = (int) DB::table('usuarios')->insertGetId([
                    'correo' => $email,
                    'clave_hash' => Hash::make(Str::random(64)),
                    'estado' => EstadoUsuario::Activo->value,
                    'creado_en' => $now,
                    'ultimo_acceso_en' => $now,
                ]);
                DB::table('usuarios_roles')->insert([
                    'usuario_id' => $userId,
                    'rol_id' => $roleId,
                    'asignado_en' => $now,
                ]);
            }

            $customer = DB::table('clientes')->where('usuario_id', $userId)->first(['id', 'estado']);
            if ($customer !== null) {
                abort_unless($customer->estado === EstadoUsuario::Activo->value, 403, 'El perfil de cliente esta desactivado.');
            } else {
                $guest = DB::table('clientes')->whereNull('usuario_id')->where('correo', $email)->first(['id']);
                if ($guest !== null) {
                    DB::table('clientes')->where('id', $guest->id)->update([
                        'usuario_id' => $userId,
                        'estado' => EstadoUsuario::Activo->value,
                    ]);
                } else {
                    DB::table('clientes')->insert([
                        'usuario_id' => $userId,
                        'nombre' => $name !== '' ? $name : 'Cliente DESEGO',
                        'telefono' => null,
                        'correo' => $email,
                        'creado_en' => now()->utc(),
                        'canal_contacto_preferido' => Canal::Web->value,
                        'preferencias_declaradas' => null,
                        'estado' => EstadoUsuario::Activo->value,
                    ]);
                }
            }

            return $userId;
        });
    }
}
