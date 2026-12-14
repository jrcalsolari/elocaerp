<?php

namespace App\Support\Status;

use App\Enums\StatusCapability;

/**
 * Comportamento configurável por situação (gravado em status_definitions.behaviors).
 *
 * Regra: só é declarado aqui o que o sistema aplica de fato. Quando o estado base tem a
 * capacidade indicada em $lockedBy, o valor fica travado em $lockedValue (herdado, só leitura).
 */
final class StatusBehavior
{
    public const TYPE_BOOL = 'bool';

    public const TYPE_INT = 'int';

    public const TYPE_SELECT = 'select';

    public const TYPE_ROLES = 'roles';

    public const GROUP_EDITING = 'editing';

    public const GROUP_FLOW = 'flow';

    public const GROUP_NOTIFICATIONS = 'notifications';

    public const GROUP_DEADLINES = 'deadlines';

    public const GROUP_DISPLAY = 'display';

    public const GROUP_OPERATION = 'operation';

    /**
     * @param  list<string>|null  $appliesToBases  null = todos os estados base do módulo.
     * @param  array<string, string>  $options  Para TYPE_SELECT: valor => rótulo.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $description,
        public readonly string $type = self::TYPE_BOOL,
        public readonly mixed $default = false,
        public readonly string $group = self::GROUP_EDITING,
        public readonly ?array $appliesToBases = null,
        public readonly ?StatusCapability $lockedBy = null,
        public readonly mixed $lockedValue = true,
        public readonly array $options = [],
        public readonly ?int $min = null,
        public readonly ?int $max = null,
    ) {}

    public static function groupLabel(string $group): string
    {
        return match ($group) {
            self::GROUP_EDITING => 'Edição',
            self::GROUP_FLOW => 'Fluxo',
            self::GROUP_NOTIFICATIONS => 'Notificações',
            self::GROUP_DEADLINES => 'Prazos',
            self::GROUP_DISPLAY => 'Exibição',
            self::GROUP_OPERATION => 'Operação',
            default => $group,
        };
    }

    public function appliesTo(BaseState $base): bool
    {
        return $this->appliesToBases === null || in_array($base->key, $this->appliesToBases, true);
    }

    public function isLockedFor(BaseState $base): bool
    {
        return $this->lockedBy !== null && $base->has($this->lockedBy);
    }

    /**
     * Valor efetivo para a situação: travado pela base, ou o configurado, ou o padrão.
     */
    public function resolve(BaseState $base, mixed $configured): mixed
    {
        if ($this->isLockedFor($base)) {
            return $this->lockedValue;
        }

        if ($configured === null) {
            return $this->default;
        }

        return $this->cast($configured);
    }

    public function cast(mixed $value): mixed
    {
        return match ($this->type) {
            self::TYPE_BOOL => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            self::TYPE_INT => $value === '' || $value === null ? null : (int) $value,
            self::TYPE_ROLES => array_values(array_filter(array_map('strval', (array) $value))),
            default => $value === null ? null : (string) $value,
        };
    }

    /**
     * Regras de validação do valor (sem o prefixo behaviors.).
     *
     * @return list<mixed>
     */
    public function rules(): array
    {
        return match ($this->type) {
            self::TYPE_BOOL => ['nullable', 'boolean'],
            self::TYPE_INT => array_values(array_filter([
                'nullable',
                'integer',
                $this->min !== null ? 'min:'.$this->min : null,
                $this->max !== null ? 'max:'.$this->max : null,
            ])),
            self::TYPE_SELECT => ['nullable', 'string', 'in:'.implode(',', array_keys($this->options))],
            self::TYPE_ROLES => ['nullable', 'array'],
            default => ['nullable'],
        };
    }

    /**
     * @return array{key: string, label: string, description: string, type: string, default: mixed, group: string, group_label: string, applies_to_bases: list<string>|null, locked_by: string|null, locked_by_label: string|null, locked_value: mixed, options: list<array{value: string, label: string}>, min: int|null, max: int|null}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'description' => $this->description,
            'type' => $this->type,
            'default' => $this->default,
            'group' => $this->group,
            'group_label' => self::groupLabel($this->group),
            'applies_to_bases' => $this->appliesToBases,
            'locked_by' => $this->lockedBy?->value,
            'locked_by_label' => $this->lockedBy?->label(),
            'locked_value' => $this->lockedValue,
            'options' => collect($this->options)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()
                ->all(),
            'min' => $this->min,
            'max' => $this->max,
        ];
    }
}
