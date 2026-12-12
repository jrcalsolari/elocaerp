<?php

namespace App\Http\Requests\Platform\InboundWebhooks;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class TestInboundWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->input('payload_json');

        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $this->merge(['payload' => is_array($decoded) ? $decoded : '__invalid__']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payload_json' => ['nullable', 'string', 'max:1048576'],
            'payload' => [
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === '__invalid__' || ($value !== null && ! is_array($value))) {
                        $fail('O conteúdo colado não é um JSON válido.');
                    }
                },
            ],
            'save_as_sample' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['payload_json.max' => 'O JSON passa de 1 MB.'];
    }
}
