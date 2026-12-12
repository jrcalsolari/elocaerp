<?php

namespace App\Http\Requests\Partner\Role;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerRoleKind;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Http\Requests\Partner\Concerns\NormalizesPartnerInput;
use App\Http\Requests\Partner\Concerns\NormalizesPartnerName;
use App\Http\Requests\Partner\Concerns\ResolvesPartnerTypeForValidation;
use App\Http\Requests\Partner\Concerns\StripsHiddenPartnerRoleFields;
use App\Http\Requests\Partner\Concerns\ValidatesPartnerPrimaryCollections;
use App\Http\Requests\Partner\StorePartnerRequest;
use App\Rules\UniquePartnerDocument;
use App\Support\Partner\PartnerRoleFieldSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class StorePartnerRoleRequest extends FormRequest
{
    use MergesTenantRequiredFields;
    use NormalizesPartnerInput;
    use NormalizesPartnerName;
    use ResolvesPartnerTypeForValidation;
    use StripsHiddenPartnerRoleFields;
    use ValidatesPartnerPrimaryCollections;

    abstract protected function roleKind(): PartnerRoleKind;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $role = $this->roleKind();
        $schema = PartnerRoleFieldSchema::for($role);

        $merge = array_merge($this->partnerRoleFlagMerge($role), [
            'type' => $this->input('type', $schema['defaultType']),
        ]);

        if (count($schema['allowedTypes']) === 1) {
            $merge['type'] = $schema['allowedTypes'][0];
        } elseif (! in_array($merge['type'], $schema['allowedTypes'], true)) {
            $merge['type'] = $schema['defaultType'];
        }

        $this->merge($merge);
        $this->stripHiddenPartnerRoleFields();
        $this->normalizePartnerInput();
        $this->normalizePartnerName();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $role = $this->roleKind();

        $rules = $this->mergeTenantRequiredFields(
            array_merge(
                (new StorePartnerRequest)->baseRules(),
                PartnerRoleFieldSchema::validationRules($role),
            ),
            EntityType::Partner,
            FormRequiredScope::forPartnerRole($role),
        );

        // Cadastro por papel: documento existente adiciona o papel (upsert), sem bloquear por unicidade.
        if (isset($rules['document']) && is_array($rules['document'])) {
            $rules['document'] = array_values(array_filter(
                $rules['document'],
                fn (mixed $rule) => ! $rule instanceof UniquePartnerDocument,
            ));
        }

        $rules = $this->ensureBrazilianDocumentRule($rules);

        $rules['birth_date'] = [
            'nullable',
            'date',
            'before_or_equal:today',
            Rule::prohibitedIf(fn () => $this->birthDateProhibitedUnlessPf()),
        ];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(
            (new StorePartnerRequest)->messages(),
            PartnerRoleFieldSchema::validationMessages($this->roleKind()),
        );
    }
}
