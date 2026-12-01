<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Acceso restringido · DESEGO</title>
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('images/favicon_desego.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100dvh;
            padding: clamp(18px, 5vw, 36px) 16px;
            display: grid;
            place-items: center;
            background: radial-gradient(circle at top, #eef5ff 0%, #f8fafc 60%);
            color: #0f172a;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            line-height: 1.6;
        }
        main {
            width: min(100%, 480px);
            padding: clamp(24px, 5vw, 38px) clamp(20px, 5vw, 34px);
            border: 1px solid #e2e8f0;
            border-radius: 22px;
            background: #ffffff;
            box-shadow: 0 20px 50px -24px rgba(0, 43, 94, 0.16);
            text-align: center;
        }
        .logo {
            display: block;
            width: 120px;
            height: auto;
            margin: 0 auto 18px;
            object-fit: contain;
        }
        .code {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 999px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #004797;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }
        h1 {
            margin: 14px 0 8px;
            font-size: clamp(21px, 4.5vw, 26px);
            font-weight: 800;
            letter-spacing: -0.025em;
            color: #0f172a;
        }
        p {
            margin: 0 0 18px;
            font-size: 14px;
            color: #475569;
        }
        .hint {
            margin: 0 0 22px;
            padding: 12px 14px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            font-size: 13px;
            color: #334155;
            text-align: left;
        }
        .actions {
            display: grid;
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 44px;
            padding: 10px 18px;
            border-radius: 12px;
            font: inherit;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.18s ease, border-color 0.18s ease;
        }
        .btn-primary {
            border: 0;
            background: #004797;
            color: #ffffff;
        }
        .btn-primary:hover {
            background: #003878;
        }
        .btn-secondary {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #0f172a;
        }
        .btn-secondary:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }
    </style>
</head>
<body>
@php
    $enAdmin = request()->is('admin') || request()->is('admin/*');
    $mensaje = isset($exception) && method_exists($exception, 'getMessage') && trim((string) $exception->getMessage()) !== ''
        ? (string) $exception->getMessage()
        : 'Tu sesión actual no cuenta con permisos para acceder a esta sección.';
@endphp
<main>
    <img class="logo" src="{{ asset('assets/desego-logo.png') }}" alt="DESEGO Cevichería" onerror="this.style.display='none'">
    <span class="code">Error 403 · Acceso restringido</span>
    <h1>No tienes permiso para entrar aquí</h1>
    <p>{{ $mensaje }}</p>

    @if ($enAdmin)
        <div class="hint">
            Si iniciaste sesión previamente como <strong>cliente</strong> en otra pestaña, debes cerrar esa sesión para acceder con una cuenta del <strong>equipo DESEGO</strong>.
        </div>
    @endif

    <div class="actions">
        @if ($enAdmin)
            <form method="POST" action="{{ url('/salir') }}">
                @csrf
                <input type="hidden" name="redirect" value="/admin">
                <button type="submit" class="btn btn-primary">Cerrar sesión e ingresar al panel</button>
            </form>
            <a href="{{ url('/cuenta') }}" class="btn btn-secondary">Ir a Mi Cuenta</a>
        @else
            <a href="{{ url('/') }}" class="btn btn-primary">Volver a la carta</a>
            <a href="{{ url('/cuenta') }}" class="btn btn-secondary">Ir a Mi Cuenta</a>
        @endif
    </div>
</main>
</body>
</html>
