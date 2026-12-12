<?php

namespace App\Http\Requests\Fiscal;

use App\Models\Ncm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateNcmRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('code')) {
            $normalized = Ncm::normalizeCode((string) $this->input('code'));

            if ($normalized !== null) {
                $merge['code'] = $normalized;
            }
        }

        if ($this->has('description')) {
            $merge['description'] = Ncm::sanitizeDescription((string) $this->input('description'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Ncm $ncm */
        $ncm = $this->route('ncm');

        return [
            'code' => [
                'required',
                'string',
                'size:8',
                'regex:/^\d{8}$/',
                Rule::unique('ncms', 'code')->whereNull('deleted_at')->ignore($ncm->id),
            ],
            'description' => ['required', 'string', 'max:65535'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'act_type' => ['nullable', 'string', 'max:255'],
            'act_number' => ['nullable', 'string', 'max:50'],
            'act_year' => ['nullable', 'string', 'max:4'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return (new StoreNcmRequest)->messages();
    }
}
