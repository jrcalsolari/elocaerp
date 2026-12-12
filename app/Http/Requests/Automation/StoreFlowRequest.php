<?php

namespace App\Http\Requests\Automation;

use App\Support\Automation\FlowGraphValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreFlowRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:120'],
            'enabled' => ['sometimes', 'boolean'],
            'trigger_config' => ['required', 'array'],
            'trigger_config.events' => ['sometimes', 'array', 'max:1'],
            'trigger_config.events.*' => ['string', 'max:120'],
            'flow_graph' => ['sometimes', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $graph = $this->input('flow_graph');
            if (! is_array($graph)) {
                return;
            }

            FlowGraphValidator::validate($graph, $validator);
        });
    }
}
