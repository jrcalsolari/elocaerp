<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesFinancialAccountPayload;
use App\Models\FinancialAccount;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFinancialAccountRequest extends FormRequest
{
    use ValidatesFinancialAccountPayload;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var FinancialAccount|null $financialAccount */
        $financialAccount = $this->route('financialAccount');

        return $this->financialAccountRules($financialAccount?->id, false);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->financialAccountAttributes();
    }
}
