<?php

namespace App\Http\Requests\Automation;

use App\Support\Automation\FlowGraphValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateAgentFlowRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:120'],
            'flow_graph' => ['required', 'array'],
            'flow_graph.nodes' => ['required', 'array', 'min:1'],
            'flow_graph.edges' => ['sometimes', 'array'],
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
