<?php

namespace App\Ai\Tools\Audit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleChargeKind;
use App\Models\CommercialDocument;
use App\Services\Commercial\ContractPenaltyService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Cobra uma multa contratual (atraso na devolução ou rescisória) gerando o título a receber com o valor
 * calculado pelo ContractPenaltyService. Sempre pede confirmação com as premissas do cálculo.
 */
class ChargeContractPenaltyTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public const PERMISSION = 'financial.titles.create';

    public function __construct(private readonly ContractPenaltyService $penalties) {}

    public function description(): Stringable|string
    {
        return 'Cobra uma cobrança contratual de UMA locação (rental_id): kind=late_return_penalty (atraso na devolução), '
            .'early_termination_penalty (rescisória) ou adjustment_difference (diferença de reajuste já faturada pelo preço antigo). O valor é calculado pelo sistema com as condições do contrato; '
            .'termination_date só se o usuário informar a data de encerramento. Gera um título a receber após confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission(self::PERMISSION)) {
            return $error;
        }

        $rental = $this->rental($request);
        $kind = $this->kind($request);

        if ($rental === null || $kind === null) {
            return $this->json(['error' => 'Locação ou tipo de multa inválido.']);
        }

        try {
            $title = $this->penalties->charge($rental, $kind, $this->terminationDate($request));
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'financial_title_id' => $title->id,
            'name' => "{$kind->label()} da locação {$rental->number}",
            'amount' => (float) $title->amount,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        $rental = $this->rental($request);
        $kind = $this->kind($request);

        if ($this->checkPermission(self::PERMISSION) !== null || $rental === null || $kind === null) {
            return false;
        }

        $assessment = $this->penalties->assess($rental, $kind, $this->terminationDate($request));

        if ($assessment === null || $assessment['due'] <= 0) {
            return false;
        }

        return Approval::required(
            "Cobrar {$kind->label()} da locação {$rental->number}: R$ ".number_format($assessment['due'], 2, ',', '.')
            .' em um título a receber. '.implode(' ', $assessment['premises'])
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rental_id' => $schema->string()->description('UUID da locação')->required(),
            'kind' => $schema->string()->enum(['late_return_penalty', 'early_termination_penalty', 'adjustment_difference'])->description('Tipo da cobrança')->required(),
            'termination_date' => $schema->string()->description('Opcional, AAAA-MM-DD: data de encerramento antecipado informada pelo usuário. Sem ela, vale a última devolução registrada.'),
        ];
    }

    private function kind(Request $request): ?FinancialTitleChargeKind
    {
        return FinancialTitleChargeKind::tryFrom((string) $request->string('kind'));
    }

    private function terminationDate(Request $request): ?CarbonImmutable
    {
        $value = (string) $request->string('termination_date');

        if ($value === '') {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    private function rental(Request $request): ?CommercialDocument
    {
        $id = (string) $request->string('rental_id');

        return Str::isUuid($id)
            ? CommercialDocument::query()->whereKey($id)->where('type', CommercialDocumentType::Rental->value)->first()
            : null;
    }
}
