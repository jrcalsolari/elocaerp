<?php

namespace App\Http\Requests\Field;

use App\Services\Field\FieldLicenseService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateFieldModulesRequest extends FormRequest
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
            'modules' => ['required', 'array'],
            'modules.*' => ['boolean'],
            'max_technician_licenses' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'check_in_radius_m' => ['sometimes', 'integer', 'min:50', 'max:2000'],
            'enforce_completion_checklist' => ['sometimes', 'boolean'],
            'allow_reorder_agenda' => ['sometimes', 'boolean'],
            'allow_out_of_order_start' => ['sometimes', 'boolean'],
            'allow_photo_gallery' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! $this->filled('max_technician_licenses')) {
                return;
            }

            $master = app(FieldLicenseService::class)->masterMaxLicenses();
            if ($master === null) {
                return;
            }

            if ((int) $this->input('max_technician_licenses') > $master) {
                $validator->errors()->add(
                    'max_technician_licenses',
                    "O limite não pode exceder o teto da plataforma ({$master} licenças).",
                );
            }
        });
    }
}
