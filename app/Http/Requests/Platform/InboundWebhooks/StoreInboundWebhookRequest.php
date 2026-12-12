<?php

namespace App\Http\Requests\Platform\InboundWebhooks;

use App\Enums\InboundPrincipalRunMode;
use App\Enums\InboundSignatureAlgorithm;
use App\Enums\InboundSignatureEncoding;
use App\Enums\InboundWebhookOperationMode;
use App\Enums\InboundWebhookStatus;
use App\Services\Integrations\Inbound\InboundFilterEvaluator;
use App\Services\Integrations\Inbound\InboundMappingValidator;
use App\Services\Integrations\Inbound\InboundTargetRegistry;
use App\Services\Integrations\Inbound\PayloadPathResolver;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpFoundation\IpUtils;

class StoreInboundWebhookRequest extends FormRequest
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
        $registry = app(InboundTargetRegistry::class);
        $pathRule = $this->pathRule();

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'source_system' => ['required', 'string', 'max:80'],
            'target_key' => ['required', 'string', Rule::in(array_keys($registry->all()))],
            'operation_mode' => ['required', Rule::enum(InboundWebhookOperationMode::class)],
            'status' => ['nullable', Rule::enum(InboundWebhookStatus::class)],
            'external_id_path' => ['nullable', 'string', 'max:255', $pathRule],
            'event_id_path' => ['nullable', 'string', 'max:255', $pathRule],
            'signature_header' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9-]+$/'],
            'signature_algorithm' => ['nullable', Rule::enum(InboundSignatureAlgorithm::class)],
            'signature_encoding' => ['nullable', Rule::enum(InboundSignatureEncoding::class)],
            'signature_prefix' => ['nullable', 'string', 'max:40'],
            'timestamp_header' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9-]+$/'],
            'timestamp_tolerance_seconds' => ['nullable', 'integer', 'min:30', 'max:86400'],
            'ip_allowlist' => ['nullable', 'array', 'max:50'],
            'ip_allowlist.*' => ['nullable', 'string', 'max:64', $this->ipRule()],
            'filter_rules' => ['nullable', 'array'],
            'filter_rules.match' => ['nullable', Rule::in(array_keys(InboundFilterEvaluator::MATCH_MODES))],
            'filter_rules.rules' => ['nullable', 'array', 'max:20'],
            'filter_rules.rules.*.path' => ['required', 'string', 'max:255', $pathRule],
            'filter_rules.rules.*.operator' => ['required', Rule::in(array_keys(InboundFilterEvaluator::OPERATORS))],
            'filter_rules.rules.*.value' => ['nullable', 'string', 'max:500'],
            'routes' => ['nullable', 'array', 'max:30'],
            'routes.*.key' => ['nullable', 'string', 'max:40'],
            'routes.*.name' => ['required', 'string', 'max:80'],
            'routes.*.enabled' => ['nullable', 'boolean'],
            'routes.*.stop_after' => ['nullable', 'boolean'],
            'routes.*.conditions' => ['nullable', 'array'],
            'routes.*.conditions.match' => ['nullable', Rule::in(array_keys(InboundFilterEvaluator::MATCH_MODES))],
            'routes.*.conditions.rules' => ['nullable', 'array', 'max:20'],
            'routes.*.conditions.rules.*.path' => ['required', 'string', 'max:255'],
            'routes.*.conditions.rules.*.operator' => ['required', Rule::in(array_keys(InboundFilterEvaluator::OPERATORS))],
            'routes.*.conditions.rules.*.value' => ['nullable', 'string', 'max:500'],
            'routes.*.target_key' => ['required', 'string'],
            'routes.*.operation_mode' => ['nullable', Rule::enum(InboundWebhookOperationMode::class)],
            'routes.*.external_id_path' => ['nullable', 'string', 'max:255'],
            'routes.*.mapping' => ['nullable', 'array'],
            'principal_mode' => ['nullable', Rule::enum(InboundPrincipalRunMode::class)],
            'mapping' => ['nullable', 'array'],
            'mapping.fields' => ['nullable', 'array', 'max:200'],
            'mapping.children' => ['nullable', 'array', 'max:20'],
            'trigger_flows' => ['boolean'],
            'acting_user_id' => ['nullable', 'uuid', 'exists:central.users,id'],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $mapping = $this->input('mapping');
                $targetKey = (string) ($this->input('target_key') ?? $this->route('inboundWebhook')?->target_key);

                if (! is_array($mapping) || $targetKey === '' || $validator->errors()->has('target_key')) {
                    return;
                }

                $validatorService = app(InboundMappingValidator::class);
                foreach ($validatorService->errors($validatorService->normalize($mapping), $targetKey) as $key => $message) {
                    $validator->errors()->add($key, $message);
                }
            },
            function (Validator $validator): void {
                $routes = $this->input('routes');

                if (! is_array($routes) || $routes === [] || $validator->errors()->has('routes*')) {
                    return;
                }

                $validatorService = app(InboundMappingValidator::class);
                foreach ($validatorService->routeErrors($validatorService->normalizeRoutes($routes)) as $key => $message) {
                    $validator->errors()->add($key, $message);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nome',
            'source_system' => 'sistema de origem',
            'target_key' => 'destino',
            'operation_mode' => 'modo de operação',
            'external_id_path' => 'caminho do ID externo',
            'event_id_path' => 'caminho do ID do evento',
        ];
    }

    private function pathRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (filled($value) && ! app(PayloadPathResolver::class)->isValid((string) $value)) {
                $fail('Caminho inválido. Use o formato $.campo.subcampo ou $.lista[0].campo.');
            }
        };
    }

    private function ipRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (blank($value)) {
                return;
            }

            [$ip] = explode('/', (string) $value, 2);
            if (filter_var($ip, FILTER_VALIDATE_IP) === false || ! IpUtils::checkIp($ip, (string) $value)) {
                $fail('Informe um IP ou faixa CIDR válida (ex.: 203.0.113.10 ou 203.0.113.0/24).');
            }
        };
    }
}
