<?php

namespace App\Services\Integrations\Inbound;

use App\Services\Integrations\Inbound\Exceptions\InboundTransformException;
use InvalidArgumentException;

/**
 * Aplica o de/para: cada campo lê um caminho (ou valor fixo), passa pelas transformações e é gravado no
 * payload do serviço; grupos filhos percorrem um array do payload e geram uma linha por elemento.
 */
class InboundPayloadMapper
{
    public function __construct(
        private readonly PayloadPathResolver $paths,
        private readonly InboundValueTransformer $transformer,
    ) {}

    /**
     * @param  array<string, mixed>|null  $mapping
     */
    public function map(?array $mapping, InboundMappingContext $context): InboundMappingResult
    {
        $result = new InboundMappingResult;
        $mapping ??= [];

        foreach ((array) ($mapping['fields'] ?? []) as $field) {
            $this->mapField((array) $field, $context, $result, '');
        }

        foreach ((array) ($mapping['children'] ?? []) as $child) {
            $this->mapChild((array) $child, $context, $result);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $child
     */
    private function mapChild(array $child, InboundMappingContext $context, InboundMappingResult $result): void
    {
        $childKey = (string) ($child['child'] ?? '');
        $source = (string) ($child['source'] ?? '');

        if ($childKey === '' || $source === '') {
            return;
        }

        try {
            $elements = $this->elements($context->payload, $source);
        } catch (InvalidArgumentException $exception) {
            $result->addError($childKey, $exception->getMessage());

            return;
        }

        $rows = [];
        foreach ($elements as $index => $element) {
            $rowResult = new InboundMappingResult;
            $elementContext = $context->forElement(is_array($element) ? $element : ['value' => $element]);

            foreach ((array) ($child['fields'] ?? []) as $field) {
                $this->mapField((array) $field, $elementContext, $rowResult, "{$childKey}.{$index}.");
            }

            foreach ($rowResult->errors as $path => $messages) {
                foreach ($messages as $message) {
                    $result->addError($path, $message);
                }
            }

            foreach ($rowResult->trace as $path => $entry) {
                $result->trace[$path] = $entry;
            }

            $rows[] = $rowResult->data;
        }

        $result->data[$childKey] = $rows;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function mapField(array $field, InboundMappingContext $context, InboundMappingResult $result, string $prefix): void
    {
        $target = (string) ($field['target'] ?? '');
        if ($target === '') {
            return;
        }

        $source = isset($field['source']) && $field['source'] !== '' ? (string) $field['source'] : null;
        $hasFixed = array_key_exists('fixed', $field) && $field['fixed'] !== null && $field['fixed'] !== '';

        try {
            $raw = $hasFixed ? $field['fixed'] : $this->read($source, $context);
            $value = $this->transformer->apply($raw, (array) ($field['transforms'] ?? []), $context);
        } catch (InboundTransformException|InvalidArgumentException $exception) {
            $result->addError($prefix.$target, $exception->getMessage());
            $result->trace[$prefix.$target] = ['source' => $source, 'raw' => $raw ?? null, 'value' => null];

            return;
        }

        $result->trace[$prefix.$target] = ['source' => $hasFixed ? null : $source, 'raw' => $raw, 'value' => $value];

        if ($value === null && ! $hasFixed && ! (bool) ($field['send_null'] ?? false)) {
            return;
        }

        data_set($result->data, $target, $value);
    }

    private function read(?string $source, InboundMappingContext $context): mixed
    {
        if ($source === null) {
            return null;
        }

        if (str_starts_with($source, '$actions')) {
            return $this->paths->get($context->actions, '$'.substr($source, 8));
        }

        if (str_starts_with($source, '$root')) {
            return $this->paths->get($context->payload, '$'.substr($source, 5));
        }

        return $this->paths->get($context->scope(), $source);
    }

    /**
     * @param  array<mixed>  $payload
     * @return list<mixed>
     */
    private function elements(array $payload, string $source): array
    {
        $value = $this->paths->get($payload, $source);

        if ($value === null) {
            return [];
        }

        if (! is_array($value)) {
            return [$value];
        }

        return array_is_list($value) ? $value : [$value];
    }
}
