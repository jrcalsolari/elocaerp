<?php

namespace App\Http\Requests\Settings;

use App\Models\PdvRegister;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePdvRegisterRequest extends FormRequest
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
        /** @var PdvRegister|null $register */
        $register = $this->route('pdvRegister');

        return [
            'name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('pdv_registers', 'name')
                    ->where(fn ($query) => $query->where('branch_id', $this->input('branch_id')))
                    ->ignore($register),
            ],
            'code' => ['nullable', 'string', 'max:30'],
            'branch_id' => ['required', 'exists:branches,id'],
            'financial_account_id' => ['required', 'exists:financial_accounts,id'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Já existe um caixa com este nome nesta filial.',
        ];
    }
}
