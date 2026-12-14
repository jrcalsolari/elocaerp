<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesPaymentMethodPayload;
use Illuminate\Foundation\Http\FormRequest;

class StorePaymentMethodRequest extends FormRequest
{
    use ValidatesPaymentMethodPayload;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->paymentMethodRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->paymentMethodMessages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->paymentMethodAttributes();
    }
}
