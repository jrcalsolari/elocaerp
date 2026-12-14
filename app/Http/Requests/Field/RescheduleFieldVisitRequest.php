<?php

namespace App\Http\Requests\Field;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleFieldVisitRequest extends FormRequest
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
            'scheduled_at' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'scheduled_at' => 'nova data e hora da visita',
        ];
    }
}
