<?php

namespace App\Providers;

use App\Contracts\Desego\ComandasContrato;
use App\Contracts\Desego\PagosContrato;
use App\Contracts\Desego\SalonContrato;
use App\Services\Compartido\IdentidadService;
use App\Services\Pagos\PagoService;
use App\Services\Pedidos\PedidoService;
use App\Services\Salon\SalonService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransportFactory;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(IdentidadService::class);
        $this->app->bind(ComandasContrato::class, PedidoService::class);
        $this->app->bind(PagosContrato::class, PagoService::class);
        $this->app->bind(SalonContrato::class, SalonService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->useBundledCertificateAuthorityWhenSystemOneIsBroken();
        $this->registerSmtpTransportUsingBundledCertificateAuthority();
        $rateLimitResponse = static function (Request $request, array $headers): JsonResponse|RedirectResponse {
            $message = 'Demasiados intentos. Espera un minuto antes de volver a intentarlo.';

            return $request->is('api/*') || $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $message], 429, $headers)
                : back()->withErrors(['email' => $message])->withHeaders($headers);
        };
        RateLimiter::for('restaurant-auth', function (Request $request) use ($rateLimitResponse): Limit {
            if ($request->isMethod('GET') || ($request->is('api/auth', 'api/auth.php') && ! in_array($request->query('action'), ['login', 'register'], true))) {
                return Limit::none();
            }
            $register = $request->is('registro', 'api/mobile/register') || $request->query('action') === 'register';

            return Limit::perMinute($register ? 5 : 10)->by(($register ? 'register:' : 'login:').$request->ip())
                ->response($rateLimitResponse);
        });
        RateLimiter::for('restaurant-password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by('password-reset:'.$request->ip())->response($rateLimitResponse));
        if (PHP_SAPI !== 'cli-server') {
            Vite::prefetch(concurrency: 3);
        }
    }

    /**
     * Evita errores cURL 77 cuando php.ini apunta a un cacert.pem inexistente.
     */
    private function useBundledCertificateAuthorityWhenSystemOneIsBroken(): void
    {
        $configured = (string) (ini_get('curl.cainfo') ?: ini_get('openssl.cafile'));
        $bundled = resource_path('certificates/cacert.pem');

        if ($configured !== '' && ! is_file($configured) && is_file($bundled)) {
            Http::globalOptions(['verify' => $bundled]);
        }
    }

    private function registerSmtpTransportUsingBundledCertificateAuthority(): void
    {
        $certificateAuthority = resource_path('certificates/cacert.pem');

        if (! is_file($certificateAuthority)) {
            return;
        }

        Mail::extend('smtp', static function (array $config) use ($certificateAuthority): EsmtpTransport {
            $scheme = $config['scheme'] ?? null;
            if (! $scheme) {
                $scheme = (int) ($config['port'] ?? 0) === 465 ? 'smtps' : 'smtp';
            }

            $transport = (new EsmtpTransportFactory)->create(new Dsn(
                $scheme,
                (string) ($config['host'] ?? '127.0.0.1'),
                $config['username'] ?? null,
                $config['password'] ?? null,
                isset($config['port']) ? (int) $config['port'] : null,
                $config,
            ));

            $stream = $transport->getStream();
            if ($stream instanceof SocketStream) {
                $streamOptions = $stream->getStreamOptions();
                $streamOptions['ssl']['cafile'] = $certificateAuthority;
                $streamOptions['ssl']['verify_peer'] = true;
                $streamOptions['ssl']['verify_peer_name'] = true;
                $stream->setStreamOptions($streamOptions);

                if (isset($config['timeout'])) {
                    $stream->setTimeout((float) $config['timeout']);
                }
            }

            return $transport;
        });
    }
}
