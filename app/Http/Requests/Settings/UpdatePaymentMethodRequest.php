<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesPaymentMethodPayload;
use App\Models\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentMethodRequest extends FormRequest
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
        /** @var PaymentMethod|null $paymentMethod */
        $paymentMethod = $this->route('paymentMethod');

        return $this->paymentMethodRules($paymentMethod?->id, false);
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
