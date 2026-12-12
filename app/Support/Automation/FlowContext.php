<?php

declare(strict_types=1);

namespace App\Support\Automation;

final class FlowContext
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(private array $data = []) {}

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return data_get($this->data, $key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->data;
    }

    /**
     * @return array<string, mixed>
     */
    public function sanitizedForPersistence(int $maxString = 4000): array
    {
        return self::truncateDeep($this->data, $maxString);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function mergeApiResult(string $actionId, array $payload): void
    {
        $this->data['api'][$actionId] = $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function truncateDeep(array $data, int $maxString): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $out[$key] = mb_strlen($value) > $maxString ? mb_substr($value, 0, $maxString).'…' : $value;

                continue;
            }
            if (is_array($value)) {
                $out[$key] = self::truncateDeep($value, $maxString);

                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }
}
