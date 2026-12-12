<?php

namespace App\Http\Requests\Automation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAutomationConnectionRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['required', 'url', 'max:500'],
            'auth_type' => ['required', Rule::in(['bearer', 'header', 'none'])],
            'token' => ['nullable', 'string', 'max:500'],
            'header' => ['nullable', 'string', 'max:120'],
            'header_value' => ['nullable', 'string', 'max:500'],
            'action.name' => ['required', 'string', 'max:120'],
            'action.http_method' => ['required', Rule::in(['GET', 'POST', 'PUT', 'PATCH'])],
            'action.path' => ['required', 'string', 'max:500'],
            'field_maps' => ['nullable', 'array'],
            'field_maps.*.source_field' => ['required_with:field_maps', 'string', 'max:120'],
            'field_maps.*.target_field' => ['required_with:field_maps', 'string', 'max:120'],
            'field_maps.*.mode' => ['nullable', Rule::in(['map', 'fixed', 'agent_decides'])],
            'field_maps.*.fixed_value' => ['nullable', 'string', 'max:500'],
        ];
    }
}
