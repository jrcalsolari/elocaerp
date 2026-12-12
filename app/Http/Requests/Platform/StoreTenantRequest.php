<?php

namespace App\Http\Requests\Platform;

use App\Enums\TenantPersonType;
use App\Http\Requests\Platform\Concerns\HasTenantFormAttributes;
use App\Models\User;
use App\Rules\BrazilianDocument;
use App\Rules\UniqueTenantDocument;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreTenantRequest extends FormRequest
{
    use HasTenantFormAttributes;

    public function authorize(): bool
    {
        return $this->user()?->isMaster() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $payload = $this->all();

        if (isset($payload['document'])) {
            $payload['document'] = BrazilianInputNormalizer::normalizeDocument(
                is_string($payload['document']) ? $payload['document'] : null,
                $payload['person_type'] ?? null,
            );
        }

        if (isset($payload['phone'])) {
            $payload['phone'] = BrazilianInputNormalizer::normalizePhone(
                is_string($payload['phone']) ? $payload['phone'] : null,
            );
        }

        if (isset($payload['address']) && is_array($payload['address'])) {
            $payload['address']['zip_code'] = BrazilianInputNormalizer::normalizeCep(
                $payload['address']['zip_code'] ?? null,
            );
        }

        if (isset($payload['id'])) {
            $payload['id'] = Str($payload['id'])->lower()->toString();
        }

        $this->merge($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $personType = $this->input('person_type');

        return [
            'id' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9-]+$/', 'unique:central.tenants,id'],
            'name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'person_type' => ['required', 'string', Rule::enum(TenantPersonType::class)],
            'document' => [
                'required',
                'string',
                'max:20',
                new BrazilianDocument($personType),
                new UniqueTenantDocument,
                Rule::when($personType === TenantPersonType::Pf->value, ['size:11']),
                Rule::when($personType === TenantPersonType::Pj->value, ['size:14']),
            ],
            'phone' => ['required', 'string', 'min:10', 'max:11'],
            'email' => ['nullable', 'email', 'max:255'],
            'address.street' => ['required', 'string', 'max:255'],
            'address.number' => ['required', 'string', 'max:20'],
            'address.complement' => ['nullable', 'string', 'max:255'],
            'address.neighborhood' => ['required', 'string', 'max:255'],
            'address.city' => ['required', 'string', 'max:255'],
            'address.state' => ['required', 'string', 'size:2'],
            'address.zip_code' => ['required', 'string', 'size:8'],
            'address.ibge_code' => ['nullable', 'string', 'max:7'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'mfa_methods' => ['nullable', 'array'],
            'mfa_methods.*' => ['string', 'in:email,totp'],
            'field_max_technician_licenses' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'admin_password' => [
                Rule::requiredIf(fn () => ! User::query()->where('email', Str::lower(trim((string) $this->input('admin_email'))))->exists()),
                'nullable',
                'string',
                Password::defaults(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id.regex' => 'O identificador deve conter apenas letras minúsculas, números e hífens.',
            'id.unique' => 'Já existe empresa com este identificador.',
            'document.size' => 'O documento informado não corresponde ao tipo de pessoa selecionado.',
            'address.zip_code.size' => 'Informe um CEP válido com 8 dígitos.',
        ];
    }
}
