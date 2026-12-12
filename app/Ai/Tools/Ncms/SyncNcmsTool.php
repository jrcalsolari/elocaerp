<?php

namespace App\Ai\Tools\Ncms;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Jobs\Fiscal\SyncNcmsJob;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SyncNcmsTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct()
    {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Sincroniza catálogo NCM com BrasilAPI (cria, atualiza, restaura e remove obsoletos). Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.ncms.update')) {
            return $error;
        }

        SyncNcmsJob::dispatch((string) tenant('id'));

        return $this->json([
            'success' => true,
            'message' => 'Sincronização de NCMs iniciada. A lista atualiza quando terminar.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
