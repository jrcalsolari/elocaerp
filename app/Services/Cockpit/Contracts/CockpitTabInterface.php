<?php

namespace App\Services\Cockpit\Contracts;

interface CockpitTabInterface
{
    public function id(): string;

    public function label(): string;

    public function icon(): string;

    /**
     * @return array{
     *     tabId: string,
     *     widgets: array<int, array<string, mixed>>,
     *     charts?: array<int, array<string, mixed>>,
     *     loadedAt: string
     * }
     */
    public function metrics(): array;
}
