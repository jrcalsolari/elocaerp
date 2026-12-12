<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class StorePdvScaleChannelRequest extends FormRequest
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
            'branch_id' => ['nullable', 'exists:branches,id'],
            'port' => ['nullable', 'string', 'max:50'],
            'baud_rate' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'active' => ['boolean'],
        ];
    }
}
