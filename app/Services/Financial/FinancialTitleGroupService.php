<?php

namespace App\Services\Financial;

use App\Models\FinancialTitle;
use App\Services\Cancellation\EntityCancellationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FinancialTitleGroupService
{
    public function __construct(
        private readonly FinancialTitleStatusService $titleStatus,
    ) {}

    /**
     * @param  list<string>  $ids
     */
    public function group(array $ids): FinancialTitle
    {
        /** @var Collection<int, FinancialTitle> $titles */
        $titles = FinancialTitle::query()
            ->whereIn('id', $ids)
            ->where('status', $this->titleStatus->defaultStatusKey())
            ->get();

        if ($titles->count() < 2) {
            throw new InvalidArgumentException('Selecione ao menos dois títulos em aberto para agrupar.');
        }

        $partnerIds = $titles->pluck('partner_id')->unique()->filter();

        if ($partnerIds->count() > 1) {
            throw new InvalidArgumentException('Os títulos selecionados devem pertencer ao mesmo parceiro.');
        }

        return DB::transaction(function () use ($titles) {
            $first = $titles->first();
            $total = $titles->sum(fn (FinancialTitle $title) => (float) $title->amount);

            $grouped = FinancialTitle::query()->create([
                'type' => $first->type,
                'status' => $this->titleStatus->defaultStatusKey(),
                'partner_id' => $first->partner_id,
                'commercial_document_id' => $first->commercial_document_id,
                'cost_center_id' => $first->cost_center_id,
                'chart_of_account_id' => $first->chart_of_account_id,
                'payment_method_id' => $first->payment_method_id,
                'description' => 'Agrupamento de '.$titles->count().' títulos',
                'notes' => 'Origem: '.$titles->pluck('id')->join(', '),
                'amount' => $total,
                'gross_amount' => $total,
                'due_date' => $titles->max('due_date'),
                'issue_date' => now()->toDateString(),
            ]);

            foreach ($titles as $title) {
                app(EntityCancellationService::class)->cancel($title, function (FinancialTitle $model) use ($grouped) {
                    $model->update([
                        'notes' => trim(($model->notes ?? '')."\nAgrupado em {$grouped->uuid}"),
                    ]);
                });
            }

            return $grouped->refresh();
        });
    }
}
