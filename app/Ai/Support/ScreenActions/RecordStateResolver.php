<?php

namespace App\Ai\Support\ScreenActions;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Estado do registro como a tela o mostra antes de agir (situação atual e transições disponíveis), obtido do
 * mesmo serviço que monta o painel da tela (config ai_assistant.screen_actions.record_state).
 */
class RecordStateResolver
{
    /**
     * @return array{status: string|null, transitions: list<array{value: string, label: string}>|null}
     */
    public function stateFor(Model $record): array
    {
        $status = $record->getAttribute('status');

        return [
            'status' => $status instanceof BackedEnum ? (string) $status->value : (is_scalar($status) ? (string) $status : null),
            'transitions' => $this->transitions($record),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>|null
     */
    private function transitions(Model $record): ?array
    {
        foreach ((array) config('ai_assistant.screen_actions.record_state', []) as $model => $resolver) {
            if (! is_string($model) || ! $record instanceof $model || ! is_array($resolver) || count($resolver) !== 2) {
                continue;
            }

            try {
                $state = app($resolver[0])->{$resolver[1]}($record);
            } catch (Throwable) {
                return null;
            }

            $found = $this->findKey(is_array($state) ? $state : [], 'transitions');

            if (! is_array($found)) {
                return null;
            }

            return collect($found)
                ->filter(fn ($item) => is_array($item) && isset($item['value']))
                ->map(fn (array $item) => ['value' => (string) $item['value'], 'label' => (string) ($item['label'] ?? $item['value'])])
                ->values()
                ->all();
        }

        return null;
    }

    /**
     * @param  array<mixed>  $data
     */
    private function findKey(array $data, string $key, int $depth = 0): mixed
    {
        if (array_key_exists($key, $data)) {
            return $data[$key];
        }

        if ($depth >= 3) {
            return null;
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $found = $this->findKey($value, $key, $depth + 1);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }
}
