<?php

namespace App\Ai\Tools\Audit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\BillingBlockedException;
use App\Models\BillingCycle;
use App\Services\Fiscal\BillingService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Fatura um ciclo de locação pendente pelo mesmo serviço da tela de faturamento. Sempre pede confirmação.
 */
class BillRentalCycleTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    private const PERMISSION = 'fiscal.billing.invoice';

    public function __construct(private readonly BillingService $billing) {}

    public function description(): Stringable|string
    {
        return 'Gera o título a receber de UM ciclo de faturamento de locação pendente (billing_cycle_id). Exige confirmação na UI. '
            .'Para descobrir os ciclos, use as consultas do documento (billing_cycles).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission(self::PERMISSION)) {
            return $error;
        }

        $cycle = $this->cycle($request);

        if ($cycle === null) {
            return $this->json(['error' => 'Ciclo de faturamento não encontrado ou já faturado.']);
        }

        try {
            $title = $this->billing->generateFromCycle($cycle);
        } catch (BillingBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Faturamento bloqueado: '.implode(' ', $exception->validator->errors()->all())]);
        }

        return $this->json([
            'success' => true,
            'financial_title_id' => $title->id,
            'name' => "título do ciclo {$cycle->cycle_number}",
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        if ($this->checkPermission(self::PERMISSION) !== null || $this->cycle($request) === null) {
            return false;
        }

        return Approval::required('Aguardando confirmação para faturar o ciclo.');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'billing_cycle_id' => $schema->string()->description('UUID do ciclo de faturamento pendente')->required(),
        ];
    }

    private function cycle(Request $request): ?BillingCycle
    {
        $id = (string) $request->string('billing_cycle_id');

        return Str::isUuid($id)
            ? BillingCycle::query()->whereKey($id)->where('status', 'pending')->first()
            : null;
    }
}
