<?php

namespace App\Services\Financial;

use App\Models\CashFlowEntry;
use App\Models\FinancialAccount;
use App\Models\FinancialSettlement;
use App\Models\FinancialSettlementReversal;
use App\Models\FinancialTitle;
use App\Services\Cockpit\CockpitBroadcastService;
use App\Services\Notifications\DomainNotificationDispatcher;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SettlementService
{
    public function __construct(
        private readonly CashFlowService $cashFlowService,
        private readonly FinancialTitleStatusService $titleStatus,
    ) {}

    public function settle(FinancialTitle $title, array $data): FinancialSettlement
    {
        if (! $this->titleStatus->isOpenForSettlement($title->status)) {
            throw new InvalidArgumentException('Título não está aberto para baixa.');
        }

        return DB::transaction(function () use ($title, $data) {
            $payload = collect($data)->except(['from_cnab'])->all();

            $settlement = $title->settlements()->create(array_merge($payload, [
                'created_by' => Auth::id(),
            ]));

            $title->increment('paid_amount', $data['amount']);
            $title->refresh();

            if ($title->paid_amount >= $title->amount) {
                $title->update(['status' => $this->titleStatus->settledStatusKey()]);
                app(DomainNotificationDispatcher::class)
                    ->financialTitleSettled($title->fresh());
            } elseif ($title->paid_amount > 0) {
                $title->update(['status' => $this->titleStatus->partialStatusKey()]);
            }

            $this->applyAccountMovement($settlement, $title);
            $this->recordCashFlow($settlement, $title);

            app(CockpitBroadcastService::class)->dispatchTab('financeiro');

            return $settlement;
        });
    }

    public function reverse(
        FinancialSettlement $settlement,
        string $reason,
        bool $fromDocumentLifecycle = false,
    ): FinancialSettlementReversal {
        if ($settlement->reversal()->exists()) {
            throw new InvalidArgumentException('Baixa já foi estornada.');
        }

        return DB::transaction(function () use ($settlement, $reason, $fromDocumentLifecycle) {
            $title = $settlement->title()->lockForUpdate()->firstOrFail();

            if (! $fromDocumentLifecycle) {
                FinancialTitleOriginPolicy::assertAllowsSettlementReversal($title);
            }

            $reversal = FinancialSettlementReversal::query()->create([
                'financial_settlement_id' => $settlement->id,
                'reason' => $reason,
                'reversed_by' => Auth::id(),
                'reversed_at' => now(),
            ]);

            $title->decrement('paid_amount', $settlement->amount);
            $title->refresh();

            if ($title->paid_amount <= 0) {
                $title->update([
                    'status' => $this->titleStatus->defaultStatusKey(),
                    'paid_amount' => 0,
                ]);
            } else {
                $title->update(['status' => $this->titleStatus->resolveAfterReversal($title)]);
            }

            $this->reverseAccountMovement($settlement, $title);
            $this->reverseCashFlow($settlement, $title, $reversal->id);

            return $reversal;
        });
    }

    private function applyAccountMovement(FinancialSettlement $settlement, FinancialTitle $title): void
    {
        if (! $settlement->financial_account_id) {
            return;
        }

        $account = FinancialAccount::query()->lockForUpdate()->find($settlement->financial_account_id);

        if (! $account) {
            return;
        }

        $delta = $title->type->value === 'receivable'
            ? (float) $settlement->amount
            : -(float) $settlement->amount;

        $account->increment('balance', $delta);
    }

    private function reverseAccountMovement(FinancialSettlement $settlement, FinancialTitle $title): void
    {
        if (! $settlement->financial_account_id) {
            return;
        }

        $account = FinancialAccount::query()->lockForUpdate()->find($settlement->financial_account_id);

        if (! $account) {
            return;
        }

        $delta = $title->type->value === 'receivable'
            ? -(float) $settlement->amount
            : (float) $settlement->amount;

        $account->increment('balance', $delta);
    }

    private function recordCashFlow(FinancialSettlement $settlement, FinancialTitle $title): void
    {
        $this->cashFlowService->record([
            'financial_account_id' => $settlement->financial_account_id,
            'chart_of_account_id' => $title->chart_of_account_id,
            'cost_center_id' => $title->cost_center_id,
            'type' => $title->type->value === 'receivable' ? 'in' : 'out',
            'amount' => $settlement->amount,
            'entry_date' => $settlement->settled_at,
            'description' => $title->description ?? 'Baixa financeira',
            'reference_type' => FinancialSettlement::class,
            'reference_id' => $settlement->id,
        ]);
    }

    private function reverseCashFlow(FinancialSettlement $settlement, FinancialTitle $title, string $reversalId): void
    {
        $existing = CashFlowEntry::query()
            ->where('reference_type', FinancialSettlement::class)
            ->where('reference_id', $settlement->id)
            ->first();

        if (! $existing) {
            return;
        }

        $this->cashFlowService->record([
            'financial_account_id' => $existing->financial_account_id,
            'chart_of_account_id' => $existing->chart_of_account_id,
            'cost_center_id' => $existing->cost_center_id,
            'type' => $existing->type === 'in' ? 'out' : 'in',
            'amount' => $existing->amount,
            'entry_date' => now()->toDateString(),
            'description' => 'Estorno: '.($title->description ?? 'Baixa financeira'),
            'reference_type' => FinancialSettlementReversal::class,
            'reference_id' => $reversalId,
        ]);
    }
}
