<?php

namespace App\Reports;

readonly class ReportDefinition
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $id,
        public string $hub,
        public string $label,
        public string $engine,
        public string $description = '',
        public array $options = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }
}
