<?php

namespace App\Http\Requests\Field;

class UpdateFieldExpenseRequest extends StoreFieldExpenseRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['status'] = ['required', 'string', 'max:30', $this->catalogStatusRule()];

        return $rules;
    }
}
