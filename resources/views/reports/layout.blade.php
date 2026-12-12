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
            line-height: 1.4;
        }
        .sheet {
            max-width: {{ ($landscape ?? false) ? '100%' : '800px' }};
            margin: 0 auto;
            border: 1px solid #e5e7eb;
            padding: 24px;
        }
        .brand-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
            padding-bottom: 12px;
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
        h1 { font-size: 20px; margin: 0 0 8px; }
        .muted { color: #6b7280; font-size: 12px; margin: 4px 0; }
        .row { display: flex; justify-content: space-between; gap: 16px; margin: 8px 0; }
        .label { color: #6b7280; }
        .value { font-weight: 600; text-align: right; }
        .report-table-wrap {
            margin-top: 16px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            font-size: {{ $tableFontSize ?? '11px' }};
        }
        .report-table th,
        .report-table td {
            border: 1px solid #e5e7eb;
            padding: 5px 6px;
            text-align: left;
            vertical-align: top;
            word-break: break-word;
            overflow-wrap: anywhere;
            hyphens: auto;
        }
        .report-table th {
            background: #f9fafb;
            font-size: {{ $tableHeaderFontSize ?? '10px' }};
            text-transform: uppercase;
            letter-spacing: .03em;
            font-weight: 600;
        }
        .report-print-hint {
            margin-top: 8px;
            font-size: 11px;
            color: #92400e;
            background: #fffbeb;
            border: 1px solid #fde68a;
            padding: 8px 10px;
            border-radius: 6px;
        }
        @if ($landscape ?? false)
        @page {
            size: A4 landscape;
            margin: 8mm;
        }
        @else
        @page {
            size: A4 portrait;
            margin: 12mm;
        }
        @endif
        @media print {
            body { padding: 0; }
            .sheet {
                border: none;
                max-width: none;
                width: 100%;
                padding: 0;
            }
            .no-print { display: none !important; }
            .report-table-wrap { overflow: visible; }
        }
    </style>
    @stack('styles')
</head>
<body>
    <div class="no-print" style="max-width:100%;margin:0 auto 16px;text-align:right;">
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
