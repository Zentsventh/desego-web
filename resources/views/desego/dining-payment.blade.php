<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('images/favicon_desego.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    <title>Pago de mesa con Niubiz · DeSego</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 32px 16px;
            background: radial-gradient(circle at top, #eef5ff 0%, #f5f7fa 60%);
            color: #0f2441;
            font: 15px/1.6 system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        main {
            width: 100%;
            max-width: min(520px, 100%);
            margin: 0 auto;
            padding: clamp(20px, 5vw, 32px) clamp(16px, 5vw, 28px);
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            background: #ffffff;
            box-shadow: 0 20px 45px rgba(15, 36, 65, 0.07);
        }
        .header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 6px;
        }
        .eyebrow {
            color: #004797;
            font-size: 11px;
            letter-spacing: 1.4px;
            font-weight: 800;
            text-transform: uppercase;
        }
        .env-pill {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            padding: 3px 9px;
            border-radius: 999px;
            background: #f0f6ff;
            color: #004797;
            border: 1px solid #bfdbfe;
        }
        h1 {
            font-size: 24px;
            line-height: 1.25;
            margin: 4px 0 18px;
            color: #0f2441;
            font-weight: 800;
        }
        .summary-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 16px 18px;
            margin-bottom: 20px;
        }
        .amount-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 12px;
        }
        .amount-label {
            font-size: 12px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .amount {
            font-size: 32px;
            font-weight: 800;
            color: #004797;
            margin: 2px 0 0;
        }
        .operation-num {
            color: #475569;
            font-size: 12px;
            font-weight: 600;
            background: #ffffff;
            padding: 4px 10px;
            border-radius: 999px;
            border: 1px solid #e2e8f0;
        }
        .gateway-box {
            margin: 22px 0 18px;
            text-align: center;
        }
        .secure-note {
            background: #f8fafc;
            border-radius: 12px;
            padding: 12px 14px;
            color: #52637a;
            font-size: 12px;
            line-height: 1.45;
            margin-top: 16px;
        }
        @media (max-width: 480px) {
            main { padding: 24px 18px; }
            .amount { font-size: 28px; }
        }
    </style>
</head>
<body>
<main>
    <div class="header-row">
        <span class="eyebrow">DESEGO · NIUBIZ PAGO SEGURO</span>
        <span class="env-pill">{{ $sandbox ? 'Sandbox' : 'Seguro SSL' }}</span>
    </div>
    <h1>Un buen momento,<br>una cuenta resuelta.</h1>

    <div class="summary-card">
        <div class="amount-row">
            <div>
                <div class="amount-label">Total de mesa</div>
                <p class="amount">S/ {{ number_format($attempt->amount_cents / 100, 2) }}</p>
            </div>
            <span class="operation-num">Mesa #{{ $attempt->purchase_number }} · PEN</span>
        </div>
    </div>

    <div class="gateway-box">
        <form action="{{ $callback }}" method="post">
            @csrf
            <script
                src="{{ $script }}"
                data-sessiontoken="{{ $sessionKey }}"
                data-channel="web"
                data-merchantid="{{ $merchant }}"
                data-purchasenumber="{{ $attempt->purchase_number }}"
                data-amount="{{ number_format($attempt->amount_cents / 100, 2, '.', '') }}"
                data-expirationminutes="10"
                data-timeouturl="{{ route('store.home') }}"
                data-merchantname="DESEGO"
                data-buttonsize="LARGE"
                data-buttoncolor="NAVY"
                data-formbuttoncolor="#004797"
                data-showamount="TRUE"
            ></script>
        </form>
    </div>

    <p class="secure-note">Al completar el pago, Niubiz confirma la operación automáticamente en línea y tu cuenta queda registrada como pagada.</p>
</main>
</body>
</html>
