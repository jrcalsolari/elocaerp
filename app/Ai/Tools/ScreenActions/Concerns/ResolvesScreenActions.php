<?php

namespace App\Ai\Tools\ScreenActions\Concerns;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\ScreenActions\FormRequestSchemaReader;
use App\Ai\Support\ScreenActions\RecordStateResolver;
use App\Ai\Support\ScreenActions\RelativeDate;
use App\Ai\Support\ScreenActions\ScreenAction;
use App\Ai\Support\ScreenActions\ScreenActionCatalog;
use App\Ai\Support\ScreenActions\ScreenActionRunner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;

/**
 * Peças comuns às tools de ação de tela: a ação vem sempre do catálogo descoberto para a tela atual
 * (nunca de um nome livre), o registro aberto na tela vale como record_id padrão e rótulos ditos pelo
 * usuário ("Aprovada", "Aguardando peça") viram o valor técnico aceito pela tela.
 */
trait ResolvesScreenActions
{
    /** @var list<string> */
    private array $excludedActions = [];

    protected function context(): AiAssistantContext
    {
        return $this->context;
    }

    protected function catalog(): ScreenActionCatalog
    {
        return app(ScreenActionCatalog::class);
    }

    protected function runner(): ScreenActionRunner
    {
        return app(ScreenActionRunner::class);
    }

    protected function schemaReader(): FormRequestSchemaReader
    {
        return app(FormRequestSchemaReader::class);
    }

    /**
     * Ações que outras tools do mesmo agente já cobrem (ex.: cadastro genérico): ficam fora para não duplicar.
     *
     * @param  list<string>  $actions
     */
    public function withoutActions(array $actions): static
    {
        $this->excludedActions = $actions;

        return $this;
    }

    /**
     * @return array<string, ScreenAction>
     */
    protected function availableActions(): array
    {
        return array_diff_key(
            $this->catalog()->forScreen($this->context()->route),
            array_flip($this->excludedActions),
        );
    }

    protected function findAction(string $name): ?ScreenAction
    {
        return $this->availableActions()[trim($name)] ?? null;
    }

    protected function unknownActionError(string $name): string
    {
        return $this->json([
            'error' => "Ação \"{$name}\" não existe nesta tela ou seu perfil não pode executá-la.",
            'available_actions' => array_keys($this->availableActions()),
        ]);
    }

    /**
     * record_id informado ou, se a ação precisa de registro, o documento aberto na tela.
     */
    protected function recordIdFor(ScreenAction $action, Request $request): ?string
    {
        $recordId = trim((string) $request->string('record_id'));

        if ($recordId !== '' || ! $action->requiresRecord()) {
            return $recordId !== '' ? $recordId : null;
        }

        return $this->context()->currentRecord()['id'] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function payloadFrom(Request $request): array
    {
        $payload = $request['payload'] ?? [];

        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $payload = is_array($decoded) ? $decoded : [];
        }

        return is_array($payload) ? $payload : [];
    }

    /**
     * Troca rótulos pelos valores aceitos (opções in/enum do FormRequest e transições do registro).
     *
     * @param  array<string, mixed>  $payload
     * @param  list<array{value: string, label: string}>|null  $transitions
     * @return array<string, mixed>
     */
    protected function normalizePayload(ScreenAction $action, array $payload, ?HttpRequest $boundRequest, ?array $transitions): array
    {
        $options = $action->formRequest !== null ? $this->schemaReader()->options($action->formRequest, $boundRequest) : [];
        $transitionField = (string) config('ai_assistant.screen_actions.transition_field', 'status');

        if ($transitions !== null && $transitions !== []) {
            $options[$transitionField] = [...$transitions, ...($options[$transitionField] ?? [])];
        }

        foreach ($action->formRequest !== null ? $this->schemaReader()->dateFields($action->formRequest, $boundRequest) : [] as $key) {
            if (! str_contains($key, '.*.')) {
                if (array_key_exists($key, $payload)) {
                    $payload[$key] = RelativeDate::resolve($payload[$key]);
                }

                continue;
            }

            [$parent, $child] = [Str::before($key, '.*.'), Str::after($key, '.*.')];

            foreach (is_array($payload[$parent] ?? null) ? $payload[$parent] : [] as $index => $item) {
                if (is_array($item) && array_key_exists($child, $item)) {
                    $payload[$parent][$index][$child] = RelativeDate::resolve($item[$child]);
                }
            }
        }

        foreach ($options as $key => $choices) {
            if (! str_contains($key, '.*.')) {
                if (array_key_exists($key, $payload)) {
                    $payload[$key] = $this->matchOption($payload[$key], $choices);
                }

                continue;
            }

            [$parent, $child] = [Str::before($key, '.*.'), Str::after($key, '.*.')];

            if (! is_array($payload[$parent] ?? null)) {
                continue;
            }

            foreach ($payload[$parent] as $index => $item) {
                if (is_array($item) && array_key_exists($child, $item)) {
                    $payload[$parent][$index][$child] = $this->matchOption($item[$child], $choices);
                }
            }
        }

        return $payload;
    }

    /**
     * Situação atual e transições do registro, como a tela as mostra.
     *
     * @return array<string, mixed>|null
     */
    protected function recordSummary(?Model $record): ?array
    {
        if ($record === null) {
            return null;
        }

        $state = app(RecordStateResolver::class)->stateFor($record);

        return array_filter([
            'id' => (string) $record->getKey(),
            'label' => $this->recordLabel($record),
            'status' => $state['status'],
            'available_transitions' => $state['transitions'],
        ], fn ($value) => $value !== null);
    }

    protected function recordLabel(Model $record): ?string
    {
        foreach (['number', 'name', 'trade_name', 'legal_name', 'title', 'code', 'sku', 'description', 'reference'] as $attribute) {
            $value = $record->getAttribute($attribute);

            if (is_scalar($value) && (string) $value !== '') {
                return Str::limit((string) $value, 80);
            }
        }

        return null;
    }

    /**
     * @param  list<array{value: string, label: string}>  $choices
     */
    private function matchOption(mixed $value, array $choices): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        $values = array_column($choices, 'value');

        if (in_array($value, $values, true)) {
            return $value;
        }

        $needle = Str::of($value)->ascii()->lower()->trim()->toString();

        foreach ($choices as $choice) {
            foreach ([$choice['value'], $choice['label']] as $candidate) {
                if (Str::of((string) $candidate)->ascii()->lower()->trim()->toString() === $needle) {
                    return $choice['value'];
                }
            }
        }

        return $value;
    }

    protected function json(mixed $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
