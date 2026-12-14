{{-- QA2-COM-046: pré-NF-e/DANFE indisponível. Página formatada no padrão da tela; o modal de impressão lê
     data-print-unavailable e desliga Imprimir, PDF e Copiar link. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        body { margin: 0; font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f9fafb; color: #1f2937; }
        .wrap { max-width: 720px; margin: 48px auto; padding: 0 24px; }
        .card { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 12px; padding: 20px 24px; }
        h1 { margin: 0 0 8px; font-size: 18px; color: #92400e; }
        p { margin: 0 0 12px; font-size: 14px; line-height: 1.5; }
        ul { margin: 0; padding-left: 20px; font-size: 14px; line-height: 1.6; }
        .hint { margin-top: 16px; font-size: 13px; color: #6b7280; }
    </style>
</head>
<body data-print-unavailable="1">
    <div class="wrap">
        <div class="card" role="alert">
            <h1>{{ $title }}</h1>
            <p>Corrija os pontos abaixo para gerar o documento:</p>
            <ul>
                @foreach ($messages as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
            <p class="hint">Os ajustes de NCM, origem e tributação ficam no cadastro do produto (Produtos &rsaquo; editar &rsaquo; Fiscal).</p>
        </div>
    </div>
</body>
</html>
