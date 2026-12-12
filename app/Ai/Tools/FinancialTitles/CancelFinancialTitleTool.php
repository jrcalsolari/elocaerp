<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\FinancialTitles\Concerns\ResolvesFinancialTitles;
use App\Exceptions\CancellationBlockedException;
use App\Services\Cancellation\EntityCancellationService;
use App\Services\Financial\FinancialTitleOriginPolicy;
use App\Support\Authorization\FinancialTitlePermissions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CancelFinancialTitleTool implements Approvable, Tool
{
    use InteractsWithApprovals;
    use ResolvesFinancialTitles;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cancela um título lançado manualmente. Título nascido de documento comercial não cancela por aqui. Exige confirmação na UI. Não use para consultar.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.delete')) {
            return $error;
        }

        $resolved = $this->resolveFinancialTitle($request, $this->context);

        if (is_string($resolved)) {
            return $resolved;
        }

        if (! FinancialTitlePermissions::allows($this->user(), 'delete', $resolved->type)) {
            return $this->json(['error' => 'Seu perfil não pode fazer isso neste tipo de título (contas a pagar/receber).']);
        }

        try {
            app(EntityCancellationService::class)->cancel($resolved, function ($title) {
                FinancialTitleOriginPolicy::assertAllowsDirectCancelOrReverse($title);
            });
        } catch (CancellationBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        } catch (\InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'financial_title_id' => $resolved->id,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_title_id' => $schema->string()->description('UUID do título manual a cancelar'),
            'description' => $schema->string()->description('Trecho único da descrição, se não houver id'),
        ];
    }
}
