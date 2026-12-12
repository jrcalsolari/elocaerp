<?php

namespace App\Http\Requests\Automation;

class UpdateAutomationFilterShortcutRequest extends StoreAutomationFilterShortcutRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        foreach (array_keys($rules) as $key) {
            if ($key !== 'name') {
                $rules[$key] = array_merge(['sometimes'], (array) $rules[$key]);
            }
        }

        return $rules;
    }
}
