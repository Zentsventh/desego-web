<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Datos de facturación · DeSego</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 32px 16px;
            display: grid;
            place-items: center;
            background: radial-gradient(circle at top, #eef5ff 0%, #f5f7fa 60%);
            color: #1e293b;
            font: 15px/1.55 system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }
        main {
            width: min(100%, 560px);
            padding: clamp(22px, 5vw, 36px);
            border: 1px solid #e2e8f0;
            border-radius: 20px;
            background: #fff;
            box-shadow: 0 20px 50px rgba(15, 36, 65, .08);
        }
        .eyebrow {
            color: #004797;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        h1 { margin: 8px 0; color: #10233d; font-size: clamp(24px, 5vw, 30px); line-height: 1.2; }
        .intro, .privacy-note { color: #64748b; }
        .intro { margin: 0 0 22px; }
        form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        label { display: grid; gap: 6px; color: #334155; font-size: 13px; font-weight: 650; }
        label.wide, .errors, .actions, .privacy-note { grid-column: 1 / -1; }
        input {
            width: 100%;
            min-height: 46px;
            padding: 10px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            color: #1e293b;
            background: #fff;
            font: inherit;
            transition: border-color .2s ease, box-shadow .2s ease;
        }
        input:focus { outline: none; border-color: #004797; box-shadow: 0 0 0 3px rgba(0, 71, 151, .12); }
        .errors {
            margin: 0;
            padding: 12px 14px;
            border: 1px solid #fecaca;
            border-radius: 10px;
            color: #991b1b;
            background: #fef2f2;
        }
        .privacy-note { margin: 2px 0 0; font-size: 12px; }
        .actions { display: grid; gap: 12px; margin-top: 4px; }
        button {
            min-height: 48px;
            border: 0;
            border-radius: 10px;
            color: #fff;
            background: #004797;
            font: inherit;
            font-weight: 750;
            cursor: pointer;
            transition: background .2s ease, transform .2s ease, box-shadow .2s ease;
        }
        button:hover { background: #003b7d; box-shadow: 0 8px 18px rgba(0, 71, 151, .18); transform: translateY(-1px); }
        .back { color: #64748b; font-size: 13px; text-align: center; text-decoration: none; }
        .back:hover { color: #004797; }
        @media (max-width: 480px) { form { grid-template-columns: 1fr; } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { transition-duration: .01ms !important; } }
    </style>
</head>
<body>
<main>
    <span class="eyebrow">DESEGO · PAGO SEGURO CON NIUBIZ</span>
    <h1>Datos de facturación</h1>
    <p class="intro">Completa estos datos para validar el pago. La tarjeta se ingresa únicamente en el formulario oficial de Niubiz.</p>

    @if ($errors->any())
        <ul class="errors" role="alert">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form action="{{ $formAction }}" method="post">
        @csrf
        <label class="wide">
            Correo electrónico
            <input name="email" type="email" autocomplete="email" maxlength="254" value="{{ old('email') }}" required>
        </label>
        <label>
            Celular
            <input name="phone" type="tel" autocomplete="tel" maxlength="20" value="{{ old('phone') }}" required>
        </label>
        <label>
            Código postal
            <input name="postal_code" inputmode="numeric" autocomplete="postal-code" pattern="[0-9]{5}" maxlength="5" value="{{ old('postal_code') }}" required>
        </label>
        <label class="wide">
            Dirección
            <input name="address" autocomplete="street-address" maxlength="200" value="{{ old('address') }}" required>
        </label>
        <label>
            Ciudad o distrito
            <input name="city" autocomplete="address-level2" maxlength="100" value="{{ old('city') }}" required>
        </label>
        <label>
            Departamento o región
            <input name="state" autocomplete="address-level1" maxlength="100" value="{{ old('state', 'Lima') }}" required>
        </label>
        <p class="privacy-note">Se usan solo para esta operación y se envían a Niubiz para validar el pago. No se guardan en tu perfil.</p>
        <div class="actions">
            <button type="submit">Continuar al pago seguro</button>
            <a class="back" href="{{ url('/') }}">Volver al inicio</a>
        </div>
    </form>
</main>
</body>
</html>
