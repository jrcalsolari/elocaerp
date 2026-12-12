<?php

namespace App\Services\Field;

use App\Models\FieldFormSubmission;
use App\Models\FieldFormTemplate;
use App\Models\FieldVisit;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class FieldFormService
{
    /**
     * @param  array<string, mixed>  $answers
     */
    public function submit(FieldVisit $visit, FieldFormTemplate $template, string $context, array $answers): FieldFormSubmission
    {
        $this->validateAgainstSchema($template->schema ?? [], $answers);

        return FieldFormSubmission::query()->create([
            'field_form_template_id' => $template->id,
            'field_visit_id' => $visit->id,
            'context' => $context,
            'answers' => $answers,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $schema
     * @param  array<string, mixed>  $answers
     */
    private function validateAgainstSchema(array $schema, array $answers): void
    {
        $rules = [];
        foreach ($schema as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $fieldRules = [];
            if (($field['required'] ?? false) === true) {
                $fieldRules[] = 'required';
            } else {
                $fieldRules[] = 'nullable';
            }
            $type = (string) ($field['type'] ?? 'text');
            $fieldRules[] = match ($type) {
                'number' => 'numeric',
                'boolean' => 'boolean',
                'photo', 'signature' => 'string',
                default => 'string',
            };
            $rules["answers.{$key}"] = $fieldRules;
        }

        if ($rules === []) {
            return;
        }

        $validator = Validator::make(['answers' => $answers], $rules);
        if ($validator->fails()) {
            throw ValidationException::withMessages($validator->errors()->toArray());
        }
    }
}
