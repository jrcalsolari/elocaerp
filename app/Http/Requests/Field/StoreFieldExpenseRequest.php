<?php

namespace App\Http\Requests\Field;

use App\Enums\EntityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class StoreFieldExpenseRequest extends FormRequest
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
            'field_technician_id' => ['required', 'uuid', Rule::exists('field_technicians', 'id')],
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'string', 'max:30', $this->catalogStatusRule()],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.commercial_document_id' => ['required', 'uuid', Rule::exists('commercial_documents', 'id')],
            'allocations.*.field_visit_id' => ['nullable', 'uuid', Rule::exists('field_visits', 'id')],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01'],
            'allocations.*.share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * Situação precisa existir no catálogo de Status das despesas de campo.
     */
    protected function catalogStatusRule(): Exists
    {
        return Rule::exists('status_definitions', 'key')
            ->where('entity_type', EntityType::FieldExpense->value)
            ->where('is_active', true);
    }
}
