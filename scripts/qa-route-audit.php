<?php

/**
 * QA route smoke test - run: php scripts/qa-route-audit.php
 */
$base = getenv('QA_BASE_URL') ?: 'http://demo.localhost';
$email = getenv('QA_EMAIL') ?: 'admin@gestaohub.test';
$password = getenv('QA_PASSWORD') ?: 'password';

$cookieJar = tempnam(sys_get_temp_dir(), 'qa_cookies');

function curlRequest(string $url, string $cookieJar, array $opts = []): array
{
    $ch = curl_init($url);
    $headers = $opts['headers'] ?? [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookieJar,
        CURLOPT_COOKIEFILE => $cookieJar,
        CURLOPT_FOLLOWLOCATION => $opts['follow'] ?? false,
        CURLOPT_HEADER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CUSTOMREQUEST => $opts['method'] ?? 'GET',
        CURLOPT_POSTFIELDS => $opts['body'] ?? null,
    ]);
    $response = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $headerSize = strpos($response, "\r\n\r\n");
    $body = $headerSize !== false ? substr($response, $headerSize + 4) : $response;

    return ['code' => $code, 'body' => $body, 'headers' => substr($response, 0, $headerSize ?: 0)];
}

// Sanctum CSRF cookie
curlRequest("$base/sanctum/csrf-cookie", $cookieJar);

$xsrf = null;
if (is_readable($cookieJar)) {
    foreach (file($cookieJar) as $line) {
        if (str_contains($line, 'XSRF-TOKEN')) {
            $parts = explode("\t", trim($line));
            $xsrf = urldecode($parts[count($parts) - 1] ?? '');
            break;
        }
    }
}

if (! $xsrf) {
    fwrite(STDERR, "FAIL: XSRF-TOKEN cookie not found\n");
    exit(1);
}

// Login
$loginPost = curlRequest("$base/login", $cookieJar, [
    'method' => 'POST',
    'headers' => [
        "X-XSRF-TOKEN: $xsrf",
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: text/html',
    ],
    'body' => http_build_query(['email' => $email, 'password' => $password]),
    'follow' => true,
]);

echo "Login result: {$loginPost['code']}\n\n";

$routes = [
    '/cockpit' => 'F0 Cockpit',
    '/partners/leads' => 'F1 Leads',
    '/partners/clients' => 'F1 Clientes',
    '/partners/suppliers' => 'F1 Fornecedores',
    '/partners/carriers' => 'F1 Transportadoras',
    '/partners/employees' => 'F1 Funcionários',
    '/partners/representatives' => 'F1 Representantes',
    '/products' => 'F1 Produtos',
    '/services' => 'F1 Serviços',
    '/branches' => 'F1 Filiais',
    '/settings/warehouses' => 'F1 Depósitos',
    '/fiscal/tax-groups' => 'F1 Tributações',
    '/fiscal/ncms' => 'F1 NCM',
    '/fiscal/operation-natures' => 'F1 Naturezas',
    '/fiscal/interstate-rates' => 'F1 ICMS',
    '/fiscal/contract-templates' => 'F1 Modelos contrato',
    '/settings/chart-of-accounts' => 'F1 Plano contas',
    '/settings/payment-methods' => 'F1 Formas pagamento',
    '/settings/financial-accounts' => 'F1 Contas bancárias',
    '/settings/contact-types' => 'F1 Tipos contato',
    '/settings/address-types' => 'F1 Tipos endereço',
    '/settings/partner-origins' => 'F1 Origens',
    '/settings/partner-classifications' => 'F1 Classificações',
    '/settings/sales-channels' => 'F1 Canais venda',
    '/settings/pdv-registers' => 'F1 Caixas PDV',
    '/settings/pdv-scales' => 'F1 Balanças PDV',
    '/settings/pdv-settings' => 'F1 Config PDV',
    '/settings/custom-fields' => 'F1 Campos extras',
    '/settings/form-required-fields' => 'F1 Campos obrigatórios',
    '/settings/statuses' => 'F1 Situações',
    '/settings/product-units' => 'F1 Unidades',
    '/settings/product-labels' => 'F1 Etiquetas',
    '/settings/print-layouts' => 'F1 Layouts impressão',
    '/settings/general' => 'F1 Config gerais',
    '/settings/users' => 'F1 Usuários',
    '/settings/sla-policies' => 'F1 SLA',
    '/commercial/quotations' => 'F2 Orçamentos',
    '/commercial/rentals' => 'F2 Locações',
    '/commercial/price-tables' => 'F2 Valores venda',
    '/availability' => 'F2 Disponibilidade',
    '/availability/calendar' => 'F2 Calendário disp.',
    '/operation/sales' => 'F2/F3 Vendas',
    '/operation/returns' => 'F3 Devoluções',
    '/operation/shipments' => 'F3 Envios',
    '/operation/rental-returns' => 'F3 Retornos locação',
    '/operation/inspections' => 'F3 Vistorias',
    '/operation/service-orders' => 'F3 O.S.',
    '/operation/purchase-quotes' => 'F3 Cotações compra',
    '/operation/purchases' => 'F3 Compras',
    '/operation/tickets' => 'F3 Chamados',
    '/stock' => 'F3 Estoque posição',
    '/stock/movements' => 'F3 Movimentações',
    '/stock/transfers' => 'F3 Transferências',
    '/financial/titles/receivable' => 'F5 CR',
    '/financial/titles/payable' => 'F5 CP',
    '/financial/settlements' => 'F5 Baixas',
    '/financial/cash-flow' => 'F5 Fluxo caixa',
    '/financial/reports' => 'F5 Relat. financeiros',
    '/financial/reports/dre' => 'F5 DRE',
    '/financial/boletos' => 'F5 Boletos',
    '/fiscal/documents' => 'F4 NF',
    '/fiscal/billing' => 'F4 Faturamento',
    '/fiscal/billing/calendar' => 'F4 Calendário cobranças',
    '/fiscal/contracts' => 'F4 Contratos',
    '/fiscal/reports/withholdings' => 'F4 Retenções',
    '/fiscal/simulator' => 'F4 Simulador',
    '/platform/bank-reconciliation' => 'F6 Conciliação',
    '/platform/report-hub' => 'F6 Hub relatórios',
    '/platform/webhooks' => 'F6 Webhooks',
    '/platform/import-export' => 'F6 Import/export',
    '/platform/pdv' => 'F6 PDV',
    '/construtor' => 'F7 Construtor',
    '/construtor/connections' => 'F7 Conexões',
    '/profile' => 'F0 Perfil',
    '/forgot-password' => 'F0 Forgot password',
];

$failures = [];
$results = [];

foreach ($routes as $path => $label) {
    $r = curlRequest("$base$path", $cookieJar, ['follow' => true]);
    $hasException = str_contains($r['body'], 'Exception') && str_contains($r['body'], 'trace');
    $hasError = $r['code'] !== 200 || $hasException;
    $status = $hasError ? 'FAIL' : 'OK';
    $line = sprintf('%s %3d %s %s', $status, $r['code'], $path, $hasException ? '(EXCEPTION PAGE)' : '');
    echo "$line\n";
    $results[] = ['label' => $label, 'path' => $path, 'code' => $r['code'], 'exception' => $hasException, 'status' => $status];
    if ($hasError) {
        $failures[] = $line;
    }
}

echo "\n=== SUMMARY ===\n";
echo count($failures).' failures / '.count($routes)." routes\n";

file_put_contents(__DIR__.'/qa-route-audit-results.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
unlink($cookieJar);

exit(count($failures) > 0 ? 1 : 0);
