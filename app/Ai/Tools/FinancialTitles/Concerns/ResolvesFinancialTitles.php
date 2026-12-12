<?php

namespace App\Ai\Tools\FinancialTitles\Concerns;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Support\Authorization\FinancialTitlePermissions;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Tools\Request;

trait ResolvesFinancialTitles
{
    use AuthorizesErpTool;

    protected function resolveFinancialTitle(Request $request, AiAssistantContext $context): FinancialTitle|string
    {
        $entity = $context->financialTitleEntity();
        $direction = $context->financialTitleDirection();

        if ($request->has('financial_title_id') && (string) $request->string('financial_title_id') !== '') {
            $title = FinancialTitle::query()->find((string) $request->string('financial_title_id'));
        } elseif (is_array($entity) && ! empty($entity['id'])) {
            $title = FinancialTitle::query()->find($entity['id']);
        } elseif ($request->has('description') && (string) $request->string('description') !== '') {
            $matches = $this->titlesMatchingDescription((string) $request->string('description'), $direction);

            if ($matches->count() > 1) {
                return $this->json([
                    'error' => 'Mais de um título corresponde a essa descrição. Informe financial_title_id.',
                ]);
            }

            $title = $matches->first();
        } else {
            $contextId = $context->context['financial_title_id'] ?? null;

            $title = is_string($contextId) && $contextId !== ''
                ? FinancialTitle::query()->find($contextId)
                : null;
        }

        if (! $title instanceof FinancialTitle) {
            return $this->json(['error' => 'Título não encontrado. Informe financial_title_id ou selecione na listagem.']);
        }

        if ($error = $this->directionMismatch($title, $direction)) {
            return $error;
        }

        if (! FinancialTitlePermissions::allows($this->user(), 'view', $title->type)) {
            return $this->json(['error' => 'Seu perfil não tem acesso a este tipo de título (contas a pagar/receber).']);
        }

        return $title;
    }

    /**
     * @return Collection<int, FinancialTitle>
     */
    private function titlesMatchingDescription(string $description, ?string $direction): Collection
    {
        $needle = addcslashes(trim($description), '%_\\');

        $query = FinancialTitle::query()
            ->where('description', 'like', '%'.$needle.'%')
            ->orderByDesc('created_at');

        if ($direction === 'receivable') {
            $query->where('type', FinancialTitleType::Receivable);
        } elseif ($direction === 'payable') {
            $query->where('type', FinancialTitleType::Payable);
        }

        return $query->limit(2)->get();
    }

    private function directionMismatch(FinancialTitle $title, ?string $direction): ?string
    {
        if ($direction === 'receivable' && $title->type !== FinancialTitleType::Receivable) {
            return $this->json(['error' => 'Este título não é de contas a receber.']);
        }

        if ($direction === 'payable' && $title->type !== FinancialTitleType::Payable) {
            return $this->json(['error' => 'Este título não é de contas a pagar.']);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeTitle(FinancialTitle $title): array
    {
        $remaining = max(0, (float) $title->amount - (float) $title->paid_amount);

        return [
            'id' => $title->id,
            'type' => $title->type->value,
            'status' => $title->status,
            'status_label' => $title->displayStatus() === 'overdue' ? 'Atrasado' : StatusDefinitionJoin::labelFor(EntityType::FinancialTitle, $title->status),
            'display_status' => $title->displayStatus(),
            'description' => $title->description,
            'amount' => (float) $title->amount,
            'paid_amount' => (float) $title->paid_amount,
            'remaining_amount' => $remaining,
            'due_date' => $title->due_date?->format('Y-m-d'),
            'issue_date' => $title->issue_date?->format('Y-m-d'),
            'partner' => $title->partner ? [
                'id' => $title->partner->id,
                'name' => $title->partner->name,
            ] : null,
            'commercial_document_id' => $title->commercial_document_id,
        ];
    }
}
