<?php

namespace App\Http\Requests\Platform;

use App\Enums\AiUsageOperation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAiModelPricingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isMaster() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'max:64'],
            'model' => ['required', 'string', 'max:128'],
            'operation' => ['required', Rule::enum(AiUsageOperation::class)],
            'min_context_tokens' => ['nullable', 'integer', 'min:0'],
            'input_per_mtok_usd' => ['required', 'numeric', 'min:0'],
            'cached_input_per_mtok_usd' => ['nullable', 'numeric', 'min:0'],
            'cache_write_per_mtok_usd' => ['nullable', 'numeric', 'min:0'],
            'output_per_mtok_usd' => ['required', 'numeric', 'min:0'],
            'per_unit_usd' => ['nullable', 'numeric', 'min:0'],
            'unit_type' => ['nullable', 'string', 'max:32', 'required_with:per_unit_usd'],
            'effective_from' => ['required', 'date'],
            'source_url' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'provider' => 'provedor',
            'model' => 'modelo',
            'operation' => 'operação',
            'input_per_mtok_usd' => 'preço de entrada',
            'output_per_mtok_usd' => 'preço de saída',
            'effective_from' => 'início da vigência',
        ];
    }
}
