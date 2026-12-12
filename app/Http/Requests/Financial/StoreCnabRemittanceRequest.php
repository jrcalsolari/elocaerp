<?php

namespace App\Http\Requests\Financial;

use App\Enums\CnabRemittanceMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCnabRemittanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'financial_account_id' => ['required', 'uuid', 'exists:financial_accounts,id'],
            'bank_slip_ids' => ['required', 'array', 'min:1'],
            'bank_slip_ids.*' => ['uuid', 'exists:bank_slips,id'],
            'movement' => ['nullable', Rule::enum(CnabRemittanceMovement::class)],
        ];
    }
}
