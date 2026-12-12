<?php

namespace App\Http\Controllers\Financial;

use App\Http\Controllers\Controller;
use App\Models\FinancialAccount;
use App\Services\Financial\FinancialTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FinancialTransferController extends Controller
{
    public function store(Request $request, FinancialTransferService $service): RedirectResponse
    {
        $validated = $request->validate([
            'from_account_id' => ['required', 'exists:financial_accounts,id'],
            'to_account_id' => ['required', 'exists:financial_accounts,id', 'different:from_account_id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'transfer_date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $service->create($validated);

        return back()->with('success', 'Transferência registrada com sucesso.');
    }

    /**
     * @return array<string, mixed>
     */
    public static function formProps(): array
    {
        return [
            'financialAccounts' => FinancialAccount::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
