<?php

namespace App\Ai\Tools\Audit;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Commercial\RentalAdjustmentService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Aplica o reajuste contratual de UMA locação pelo RentalAdjustmentService. Sempre pede confirmação, e o cartão
 * mostra a prévia calculada pelo servidor (valor antes/depois e ciclos afetados).
 */
class ApplyRentalAdjustmentTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public const PERMISSION = 'commercial.rentals.update';

    public function __construct(private readonly RentalAdjustmentService $adjustments) {}

    public function description(): Stringable|string
    {
        return 'Aplica o reajuste contratual de UMA locação (rental_id). Reajuste fixo usa o percentual do contrato; '
            .'para IPCA/IGP-M/INPC envie percent com o valor oficial acumulado que o USUÁRIO informou (nunca invente nem estime o índice). '
            .'O sistema calcula os novos valores e pede confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission(self::PERMISSION)) {
            return $error;
        }

        $rental = $this->rental($request);

        if ($rental === null) {
            return $this->json(['error' => 'Locação não encontrada.']);
        }

        try {
            $result = $this->adjustments->apply($rental, $this->percent($request));
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'name' => "reajuste da locação {$result['number']}",
            'adjustment' => $result,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    protected function needsApproval(Request $request): Approval|bool
    {
        $rental = $this->rental($request);

        if ($this->checkPermission(self::PERMISSION) !== null || $rental === null) {
            return false;
        }

        try {
            $preview = $this->adjustments->preview($rental, $this->percent($request));
        } catch (InvalidArgumentException) {
            return false;
        }

        $money = fn (float $value) => 'R$ '.number_format($value, 2, ',', '.');

        return Approval::required(
            "Reajustar a locação {$preview['number']} em ".number_format($preview['percent'], 2, ',', '.')."% ({$preview['index_label']}) a partir de "
            .date('d/m/Y', strtotime($preview['effective_date'])).": valor recorrente de {$money($preview['total_before'])} para {$money($preview['total_after'])}"
            .($preview['cycles'] > 0 ? "; {$preview['cycles']} ciclo(s) ainda não faturado(s) passam de {$money($preview['cycles_amount_before'])} para {$money($preview['cycles_amount_after'])}." : '.')
            .($preview['underbilled']['difference'] > 0
                ? " {$preview['underbilled']['cycles']} ciclo(s) já faturado(s) pelo preço antigo desde a vigência geram {$money($preview['underbilled']['difference'])} de diferença, registrada para cobrança separada (\"Diferença de reajuste\")."
                : '')
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'rental_id' => $schema->string()->description('UUID da locação')->required(),
            'percent' => $schema->number()->description('Só para IPCA/IGP-M/INPC: percentual oficial acumulado informado pelo usuário (ex.: 4.62). Omitir no reajuste fixo.'),
        ];
    }

    private function percent(Request $request): ?float
    {
        $value = $request['percent'] ?? null;

        return is_numeric($value) ? (float) $value : null;
    }

    private function rental(Request $request): ?CommercialDocument
    {
        $id = (string) $request->string('rental_id');

        return Str::isUuid($id)
            ? CommercialDocument::query()->whereKey($id)->where('type', CommercialDocumentType::Rental->value)->first()
            : null;
    }
}
