<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Gestão Hub')</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: ui-sans-serif, system-ui, -apple-system, sans-serif;
            color: #111827;
            margin: 0;
            padding: 24px;
            font-size: 14px;
            line-height: 1.5;
        }
        .sheet {
            max-width: 800px;
            margin: 0 auto;
            border: 1px solid #e5e7eb;
            padding: 32px;
        }
        .brand-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid #e5e7eb;
        }
        .brand-logo {
            max-height: 48px;
            max-width: 160px;
            object-fit: contain;
            display: block;
        }
        .brand-name {
            margin: 0;
            font-size: 14px;
            font-weight: 600;
            color: #111827;
        }
        h1 { font-size: 22px; margin: 0 0 8px; }
        h2 { font-size: 16px; margin: 24px 0 8px; }
        .muted { color: #6b7280; font-size: 12px; }
        .row { display: flex; justify-content: space-between; gap: 16px; margin: 8px 0; }
        .label { color: #6b7280; }
        .value { font-weight: 600; text-align: right; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #e5e7eb; padding: 8px 10px; text-align: left; }
        th { background: #f9fafb; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; }
        .total { font-size: 18px; font-weight: 700; margin-top: 16px; text-align: right; }
        @media print {
            body { padding: 0; }
            .sheet { border: none; max-width: none; }
            .no-print { display: none !important; }
        }
    </style>
    @stack('styles')
</head>
<body>
    <div class="no-print" style="max-width:800px;margin:0 auto 16px;text-align:right;">
        <button type="button" onclick="window.print()" style="padding:8px 16px;cursor:pointer;">Imprimir</button>
    </div>
    <div class="sheet">
        @if (! empty($companyLogoUrl) || ! empty($companyName))
            <div class="brand-header">
                @if (! empty($companyLogoUrl))
                    <img src="{{ $companyLogoUrl }}" alt="" class="brand-logo" />
                @endif
                @if (! empty($companyName))
                    <p class="brand-name">{{ $companyName }}</p>
                @endif
            </div>
        @endif
        @yield('content')
    </div>
</body>
</html>
