<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesFinancialAccountPayload;
use Illuminate\Foundation\Http\FormRequest;

class StoreFinancialAccountRequest extends FormRequest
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
        return $this->financialAccountRules();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->financialAccountAttributes();
    }
}
