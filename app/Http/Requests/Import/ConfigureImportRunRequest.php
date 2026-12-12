<?php

namespace App\Http\Requests\Import;

use App\Enums\ImportMode;
use App\Support\Import\ForeignKeyResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfigureImportRunRequest extends FormRequest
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
            'sheet' => ['nullable', 'string', 'max:120'],
            'header_row' => ['required', 'integer', 'min:1', 'max:1000'],
            'column_map' => ['present', 'array'],
            'column_map.*' => ['nullable', 'string', 'max:120'],
            'options' => ['required', 'array'],
            'options.mode' => ['required', Rule::enum(ImportMode::class)],
            'options.match_key' => ['nullable', 'string', 'max:120'],
            'options.fk_policies' => ['nullable', 'array'],
            'options.fk_policies.*' => [Rule::in([
                ForeignKeyResolver::POLICY_CREATE,
                ForeignKeyResolver::POLICY_ERROR,
                ForeignKeyResolver::POLICY_NULL,
            ])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'header_row' => 'linha do cabeçalho',
            'column_map' => 'de/para',
            'options.mode' => 'modo',
            'options.match_key' => 'chave de correspondência',
        ];
    }
}
