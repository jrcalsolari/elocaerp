<?php

namespace App\Http\Requests\Financial;

use Illuminate\Foundation\Http\FormRequest;

class ProcessCnabReturnRequest extends FormRequest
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
            'return_file' => ['required', 'file', 'max:5120'],
        ];
    }
}
