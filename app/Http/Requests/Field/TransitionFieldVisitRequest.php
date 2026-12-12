<?php

namespace App\Http\Requests\Field;

use App\Enums\FieldVisitStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionFieldVisitRequest extends FormRequest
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
            'status' => ['required', Rule::enum(FieldVisitStatus::class)],
            'impediment_notes' => ['nullable', 'string', 'max:5000'],
            'schedule_return' => ['sometimes', 'boolean'],
            'return_scheduled_at' => ['nullable', 'date'],
            'latitude' => ['nullable', 'numeric'],
            'longitude' => ['nullable', 'numeric'],
            'distance_to_site_meters' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
