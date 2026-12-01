<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Página no encontrada · DESEGO</title>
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
            width: min(100%, 460px);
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
        }
        p {
            margin: 0 0 22px;
            font-size: 14px;
            color: #475569;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 44px;
            padding: 10px 18px;
            border-radius: 12px;
            background: #004797;
            color: #ffffff;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
        }
        .btn:hover { background: #003878; }
    </style>
</head>
<body>
<main>
    <img class="logo" src="{{ asset('assets/desego-logo.png') }}" alt="DESEGO Cevichería" onerror="this.style.display='none'">
    <span class="code">Error 404</span>
    <h1>No encontramos esta página</h1>
    <p>El enlace puede haber cambiado o el recurso solicitado ya no está disponible.</p>
    <a href="{{ url('/') }}" class="btn">Volver a la carta</a>
</main>
</body>
</html>
