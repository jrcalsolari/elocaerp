<?php

namespace App\Ai\Capabilities\Audit;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Audit\ApplyRentalAdjustmentTool;
use App\Ai\Tools\Audit\BillRentalCycleTool;
use App\Ai\Tools\Audit\ChargeContractPenaltyTool;
use App\Ai\Tools\Audit\MergePartnersTool;
use App\Ai\Tools\FinancialTitles\UpdateFinancialTitleTool;
use App\Ai\Tools\FiscalRejection\ProposeRetransmitFiscalDocumentTool;
use App\Models\User;
use App\Services\Financial\FinancialTitleService;
use App\Services\Fiscal\FiscalDocumentService;
use Laravel\Ai\Contracts\Tool;

/**
 * Correções que o Auditar pode preparar: cada uma é uma tool existente (ou fina sobre serviço existente)
 * que sempre passa pelo cartão de aprovação. Aqui fica a permissão exigida para oferecer o botão.
 */
final class AuditCorrections
{
    /** @var array<string, list<string>> tool => permissões (qualquer uma basta) */
    private const PERMISSIONS = [
        'BillRentalCycleTool' => ['fiscal.billing.invoice'],
        'MergePartnersTool' => ['partners.create'],
        'UpdateFinancialTitleTool' => ['financial.titles.update'],
        'ProposeRetransmitFiscalDocumentTool' => ['fiscal.documents.emit', 'commercial.sales.invoice'],
        'ApplyRentalAdjustmentTool' => [ApplyRentalAdjustmentTool::PERMISSION],
        'ChargeContractPenaltyTool' => [ChargeContractPenaltyTool::PERMISSION],
    ];

    public static function allowed(User $user, string $tool): bool
    {
        foreach (self::PERMISSIONS[$tool] ?? [] as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Instancia as tools de correção permitidas ao usuário.
     *
     * @param  list<string>  $toolNames
     * @return list<Tool>
     */
    public static function tools(User $user, AiAssistantContext $context, array $toolNames): array
    {
        $tools = [];

        foreach (array_unique($toolNames) as $name) {
            if (! self::allowed($user, $name)) {
                continue;
            }

            $tools[] = match ($name) {
                'BillRentalCycleTool' => app(BillRentalCycleTool::class),
                'MergePartnersTool' => app(MergePartnersTool::class),
                'UpdateFinancialTitleTool' => new UpdateFinancialTitleTool($context, app(FinancialTitleService::class)),
                'ApplyRentalAdjustmentTool' => app(ApplyRentalAdjustmentTool::class),
                'ChargeContractPenaltyTool' => app(ChargeContractPenaltyTool::class),
                'ProposeRetransmitFiscalDocumentTool' => new ProposeRetransmitFiscalDocumentTool($context, app(FiscalDocumentService::class)),
                default => null,
            };
        }

        return array_values(array_filter($tools));
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::PERMISSIONS);
    }
}
