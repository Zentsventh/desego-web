<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('images/favicon_desego.png') }}">
    <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
    <title>Pago seguro con Niubiz · DeSego</title>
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
        .logo {
            display: block;
            width: 160px;
            height: 60px;
            object-fit: contain;
            margin: 0 auto 20px;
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
        .brands-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px dashed #e2e8f0;
            font-size: 12px;
            color: #475569;
        }
        .brand-pill {
            font-size: 11px;
            font-weight: 700;
            color: #1e3a8a;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            border-radius: 6px;
            padding: 2px 8px;
        }
        .gateway-box {
            margin: 22px 0 18px;
            text-align: center;
        }
        .secure-note {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            background: #f8fafc;
            border-radius: 12px;
            padding: 12px 14px;
            color: #52637a;
            font-size: 12px;
            line-height: 1.45;
            margin: 16px 0 0;
        }
        .secure-note svg {
            width: 16px;
            height: 16px;
            color: #004797;
            flex-shrink: 0;
            margin-top: 2px;
        }
        a { color: #004797; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .back {
            display: block;
            text-align: center;
            margin-top: 20px;
            font-size: 13px;
            font-weight: 700;
            color: #475569;
        }
        .back:hover { color: #004797; }
        @media (max-width: 480px) {
            main { padding: 24px 18px; }
            .amount { font-size: 28px; }
        }
    </style>
</head>
<body>
@if (session()->pull('niubiz_clear_cart', false))
    <script>try { localStorage.removeItem('desego.cart.v1'); } catch {}</script>
@endif
<main>
    <img class="logo" src="{{ asset('images/logodesego-1.png') }}" alt="DeSego Cevichería" width="800" height="300">
    <div class="header-row">
        <span class="eyebrow">DESEGO · PAGO SEGURO CON NIUBIZ</span>
        <span class="env-pill">{{ $sandbox ? 'Sandbox' : ' Seguro SSL' }}</span>
    </div>
    <h1>Paga tu pedido en línea con tarjeta</h1>

    <div class="summary-card">
        <div class="amount-row">
            <div>
                <div class="amount-label">Total a pagar</div>
                <p class="amount">S/ {{ number_format($attempt->amount_cents / 100, 2) }}</p>
            </div>
            <span class="operation-num">Op. #{{ $attempt->purchase_number }} · PEN</span>
        </div>
        <div class="brands-row">
            <span>Tarjetas aceptadas:</span>
            <span class="brand-pill">Visa</span>
            <span class="brand-pill">Mastercard</span>
            <span class="brand-pill">Amex</span>
            <span class="brand-pill">Diners</span>
        </div>
    </div>

    <div class="gateway-box">
        <form action="{{ $callback }}" method="post">
            <script src="{{ $script }}" data-sessiontoken="{{ $sessionKey }}" data-channel="web"
                data-merchantid="{{ $merchant }}" data-purchasenumber="{{ $attempt->purchase_number }}"
                data-amount="{{ number_format($attempt->amount_cents / 100, 2, '.', '') }}" data-expirationminutes="10"
                data-timeouturl="{{ url('/cuenta') }}" data-merchantname="DESEGO" data-buttonsize="LARGE"
                data-buttoncolor="NAVY" data-formbuttoncolor="#004797" data-showamount="TRUE"></script>
        </form>
    </div>

    <div class="secure-note">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
            <polyline points="9 12 11 14 15 10"></polyline>
        </svg>
        <span>Transacción procesada directamente por la pasarela oficial de <strong>Niubiz</strong>. Al autorizarse la operación, tu pedido queda registrado automáticamente como pagado.</span>
    </div>

    <a class="back" href="{{ url('/cuenta') }}">← Volver a mi cuenta</a>
</main>
</body>
</html>
