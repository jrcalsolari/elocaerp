<?php

namespace App\Http\Requests\Partner\Concerns;

use App\Enums\PartnerRoleKind;
use App\Rules\BrazilianDocument;
use App\Support\Partner\PartnerRoleFieldSchema;

trait StripsHiddenPartnerRoleFields
{
    abstract protected function roleKind(): PartnerRoleKind;

    /**
     * Força o papel da rota e aceita papéis adicionais marcados no formulário.
     *
     * @return array<string, mixed>
     */
    protected function partnerRoleFlagMerge(PartnerRoleKind $role, bool $defaultMissingToFalse = true): array
    {
        $merge = [
            $role->flagColumn() => true,
        ];
        $roles = [$role->serviceRoleKey()];

        foreach (PartnerRoleKind::cases() as $kind) {
            if ($kind === $role) {
                continue;
            }

            if (! $this->exists($kind->flagColumn())) {
                if ($defaultMissingToFalse) {
                    $merge[$kind->flagColumn()] = false;
                }

                continue;
            }

            $checked = $this->boolean($kind->flagColumn());
            $merge[$kind->flagColumn()] = $checked;

            if ($checked) {
                $roles[] = $kind->serviceRoleKey();
            }
        }

        $merge['roles'] = $roles;

        return $merge;
    }

    protected function stripHiddenPartnerRoleFields(): void
    {
        $rules = PartnerRoleFieldSchema::validationRules($this->roleKind());
        $stripped = [];

        foreach ($rules as $field => $fieldRules) {
            if (! is_array($fieldRules)) {
                continue;
            }

            if (! in_array('prohibited', $fieldRules, true) || ! $this->has($field)) {
                continue;
            }

            if ($this->isEmptyProhibitedValue($this->input($field))) {
                $stripped[] = $field;
            }
        }

        if ($stripped === []) {
            return;
        }

        $payload = $this->all();

        foreach ($stripped as $field) {
            unset($payload[$field]);
        }

        $this->replace($payload);
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    protected function ensureBrazilianDocumentRule(array $rules): array
    {
        if (! isset($rules['document']) || ! is_array($rules['document'])) {
            return $rules;
        }

        if (in_array('prohibited', $rules['document'], true)) {
            return $rules;
        }

        foreach ($rules['document'] as $rule) {
            if ($rule instanceof BrazilianDocument) {
                return $rules;
            }
        }

        $rules['document'][] = new BrazilianDocument;

        return $rules;
    }

    private function isEmptyProhibitedValue(mixed $value): bool
    {
        if ($value === null || $value === '' || $value === false) {
            return true;
        }

        if ($value === 0 || $value === 0.0 || $value === '0' || $value === 'false') {
            return true;
        }

        if (is_array($value) && $value === []) {
            return true;
        }

        return false;
    }
}
