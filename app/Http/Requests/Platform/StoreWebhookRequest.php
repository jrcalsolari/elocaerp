<?php

namespace App\Http\Requests\Platform;

use App\Enums\WebhookEvent;
use App\Support\Security\ExternalUrlGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreWebhookRequest extends FormRequest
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
            'url' => ['required', 'url', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', 'max:50', Rule::enum(WebhookEvent::class)],
            'secret' => ['nullable', 'string', 'max:255'],
            'active' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $url = (string) $this->input('url', '');

            if ($url === '' || $validator->errors()->has('url')) {
                return;
            }

            try {
                ExternalUrlGuard::validateSafeBaseUrl($url);
            } catch (\InvalidArgumentException $exception) {
                $validator->errors()->add('url', $exception->getMessage());
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'url' => 'URL de destino',
            'events' => 'eventos',
            'events.*' => 'evento',
            'secret' => 'segredo',
            'active' => 'ativo',
        ];
    }
}
