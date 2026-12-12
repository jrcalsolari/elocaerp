<?php

namespace App\Support\Schema;

use BackedEnum;
use UnitEnum;

final class ColumnCommentBuilder
{
    private function __construct(
        private string $purpose,
        private array $parts = [],
    ) {}

    public static function make(string $purpose): self
    {
        return new self($purpose);
    }

    /**
     * @param  class-string<UnitEnum>  $enumClass
     */
    public static function forEnum(string $purpose, string $enumClass, string $labelMethod = 'label'): string
    {
        return self::make($purpose)
            ->enum($enumClass, $labelMethod)
            ->ref($enumClass)
            ->build();
    }

    public function enum(string $enumClass, string $labelMethod = 'label'): self
    {
        if (! enum_exists($enumClass)) {
            return $this;
        }

        $pairs = [];

        foreach ($enumClass::cases() as $case) {
            $key = $case instanceof BackedEnum ? (string) $case->value : $case->name;
            $label = $labelMethod !== '' && method_exists($case, $labelMethod)
                ? (string) $case->{$labelMethod}()
                : $case->name;
            $pairs[] = "{$key}={$label}";
        }

        if ($pairs !== []) {
            $this->parts[] = 'Enum: '.implode('; ', $pairs);
        }

        return $this;
    }

    public function fk(string $table, string $column = 'id'): self
    {
        $this->parts[] = "FK: {$table}.{$column}";

        return $this;
    }

    public function logicalFk(string $table, string $column): self
    {
        $this->parts[] = "FK lógica: {$table}.{$column}";

        return $this;
    }

    public function format(string $description): self
    {
        $this->parts[] = "Formato: {$description}";

        return $this;
    }

    /**
     * @param  class-string  $class
     */
    public function ref(string $class): self
    {
        $this->parts[] = 'Ref: '.$class;

        return $this;
    }

    public function extra(string $text): self
    {
        $this->parts[] = $text;

        return $this;
    }

    public function build(): string
    {
        if ($this->parts === []) {
            return $this->purpose;
        }

        return $this->purpose.'. '.implode('. ', $this->parts);
    }
}
