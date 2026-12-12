<?php

namespace App\Ai\Tools\InterstateRates;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Fiscal\FiscalCatalogSyncService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SyncInterstateRatesTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly FiscalCatalogSyncService $syncService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Sincroniza tabela CONFAZ de alíquotas interestaduais no catálogo central. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.interstate_rates.update')) {
            return $error;
        }

        $count = $this->syncService->syncInterstateRates();

        return $this->json([
            'success' => true,
            'pairs_synced' => $count,
            'message' => "Tabela CONFAZ interestadual sincronizada ({$count} pares).",
            'preview' => [
                ['label' => 'Pares sincronizados', 'value' => $count, 'source' => 'sistema'],
            ],
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
