<?php

namespace App\Http\Requests\Settings;

use App\Http\Requests\Settings\Concerns\ValidatesSlaPolicyTargets;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSlaPolicyRequest extends FormRequest
{
    use ValidatesSlaPolicyTargets;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->slaPolicyRules();
    }

    public function withValidator($validator): void
    {
        $this->validateSlaPolicyTargets($validator);
    }
}
