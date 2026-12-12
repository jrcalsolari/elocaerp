<?php

namespace App\Http\Requests\Settings\Concerns;

use App\Enums\TicketPriority;

trait ValidatesSlaPolicyTargets
{
    /**
     * @return array<string, mixed>
     */
    protected function slaPolicyRules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'is_default' => ['boolean'],
            'pause_on_waiting' => ['boolean'],
            'use_business_hours' => ['boolean'],
            'targets' => ['required', 'array'],
            'field_targets' => ['nullable', 'array'],
        ];

        foreach (TicketPriority::cases() as $priority) {
            $key = $priority->value;
            $rules["targets.{$key}"] = ['required', 'array'];
            $rules["targets.{$key}.first_response_minutes"] = ['required', 'integer', 'min:1', 'max:525600'];
            $rules["targets.{$key}.resolution_minutes"] = ['required', 'integer', 'min:1', 'max:525600'];
            $rules["field_targets.{$key}"] = ['nullable', 'array'];
            $rules["field_targets.{$key}.dispatch_minutes"] = ['nullable', 'integer', 'min:1', 'max:525600'];
            $rules["field_targets.{$key}.on_site_minutes"] = ['nullable', 'integer', 'min:1', 'max:525600'];
        }

        return $rules;
    }

    protected function validateSlaPolicyTargets($validator): void
    {
        $validator->after(function ($validator): void {
            foreach (TicketPriority::cases() as $priority) {
                $key = $priority->value;
                $first = (int) data_get($this->input('targets'), "{$key}.first_response_minutes");
                $resolution = (int) data_get($this->input('targets'), "{$key}.resolution_minutes");

                if ($resolution < $first) {
                    $validator->errors()->add(
                        "targets.{$key}.resolution_minutes",
                        'Resolução deve ser maior ou igual à 1ª resposta.',
                    );
                }
            }
        });
    }
}
