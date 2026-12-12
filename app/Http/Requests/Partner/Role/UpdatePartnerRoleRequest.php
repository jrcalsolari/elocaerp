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
use App\Http\Requests\Partner\UpdatePartnerRequest;
use App\Support\Partner\PartnerRoleFieldSchema;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class UpdatePartnerRoleRequest extends FormRequest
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

        $merge = $this->partnerRoleFlagMerge($role, defaultMissingToFalse: false);

        if ($this->filled('type') && ! in_array($this->input('type'), $schema['allowedTypes'], true)) {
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

        $rules = $this->ensureBrazilianDocumentRule($this->mergeTenantRequiredFields(
            array_merge(
                (new UpdatePartnerRequest)->baseRules(),
                PartnerRoleFieldSchema::validationRules($role),
            ),
            EntityType::Partner,
            FormRequiredScope::forPartnerRole($role),
        ));

        // baseRules() vem de outra instância; rebinding garante $this = request real (type + rota).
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
            (new UpdatePartnerRequest)->messages(),
            PartnerRoleFieldSchema::validationMessages($this->roleKind()),
        );
    }
}
