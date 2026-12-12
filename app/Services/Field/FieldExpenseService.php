<?php

namespace App\Services\Field;

use App\Models\FieldExpense;
use App\Models\FieldExpenseAllocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FieldExpenseService
{
    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{commercial_document_id: string, field_visit_id?: string|null, amount: float|string, share_percent?: float|string|null}>  $allocations
     */
    public function create(array $attributes, array $allocations): FieldExpense
    {
        $this->assertAllocationsMatchAmount((float) $attributes['amount'], $allocations);

        return DB::transaction(function () use ($attributes, $allocations) {
            /** @var FieldExpense $expense */
            $expense = FieldExpense::query()->create($attributes);
            $this->syncAllocations($expense, $allocations);

            return $expense->load('allocations.serviceOrder:id,number');
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{commercial_document_id: string, field_visit_id?: string|null, amount: float|string, share_percent?: float|string|null}>  $allocations
     */
    public function update(FieldExpense $expense, array $attributes, array $allocations): FieldExpense
    {
        $amount = (float) ($attributes['amount'] ?? $expense->amount);
        $this->assertAllocationsMatchAmount($amount, $allocations);

        return DB::transaction(function () use ($expense, $attributes, $allocations) {
            $expense->update($attributes);
            $this->syncAllocations($expense, $allocations);

            return $expense->load('allocations.serviceOrder:id,number');
        });
    }

    /**
     * @param  list<array{commercial_document_id: string, field_visit_id?: string|null, amount: float|string, share_percent?: float|string|null}>  $allocations
     */
    private function syncAllocations(FieldExpense $expense, array $allocations): void
    {
        $expense->allocations()->delete();

        foreach ($allocations as $row) {
            FieldExpenseAllocation::query()->create([
                'field_expense_id' => $expense->id,
                'commercial_document_id' => $row['commercial_document_id'],
                'field_visit_id' => $row['field_visit_id'] ?? null,
                'amount' => $row['amount'],
                'share_percent' => $row['share_percent'] ?? null,
            ]);
        }
    }

    /**
     * @param  list<array{amount: float|string}>  $allocations
     */
    private function assertAllocationsMatchAmount(float $totalAmount, array $allocations): void
    {
        if ($allocations === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Informe o rateio entre as ordens de serviço.',
            ]);
        }

        $sum = 0.0;
        foreach ($allocations as $row) {
            $sum += (float) $row['amount'];
        }

        if (abs($sum - $totalAmount) > 0.009) {
            throw ValidationException::withMessages([
                'allocations' => sprintf(
                    'A soma do rateio (R$ %s) deve ser igual ao valor da despesa (R$ %s).',
                    number_format($sum, 2, ',', '.'),
                    number_format($totalAmount, 2, ',', '.'),
                ),
            ]);
        }
    }
}
