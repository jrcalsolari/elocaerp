<?php

namespace App\Http\Requests\Automation;

use App\Support\Automation\FlowGraphCycleDetector;
use App\Support\Automation\FlowGraphValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateFlowRequest extends FormRequest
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
            'enabled' => ['sometimes', 'boolean'],
            'trigger_config' => ['sometimes', 'array'],
            'trigger_config.events' => ['sometimes', 'array', 'max:1'],
            'trigger_config.events.*' => ['string', 'max:120'],
            'trigger_config.schedule.cron' => ['nullable', 'string', 'max:120'],
            'flow_graph' => ['sometimes', 'array'],
            'flow_graph.nodes' => ['required_with:flow_graph', 'array', 'min:1'],
            'flow_graph.edges' => ['sometimes', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $graph = $this->input('flow_graph');
            if (is_array($graph)) {
                FlowGraphValidator::validate($graph, $validator);

                $flow = $this->route('flow');
                $flowId = is_object($flow) ? (string) $flow->id : null;

                foreach (FlowGraphCycleDetector::detect($graph, $flowId) as $message) {
                    $validator->errors()->add('flow_graph', $message);
                }
            }

            $config = $this->input('trigger_config.schedule');
            if (is_array($config) && ($config['mode'] ?? '') === 'cron' && filled($config['cron'] ?? null)) {
                $parts = preg_split('/\s+/', trim((string) $config['cron']));
                if (! is_array($parts) || count($parts) !== 5) {
                    $validator->errors()->add('trigger_config.schedule.cron', 'Expressão cron inválida.');
                }
            }
        });
    }
}
