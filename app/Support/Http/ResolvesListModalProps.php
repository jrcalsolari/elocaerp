<?php

namespace App\Support\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

trait ResolvesListModalProps
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  callable(): array<string, mixed>  $createProps
     * @param  callable(Model): array<string, mixed>  $editProps
     * @param  callable(Model): array<string, mixed>|null  $showProps
     * @return array<string, mixed>|null
     */
    protected function resolveListModalProps(
        Request $request,
        string $modelClass,
        callable $createProps,
        callable $editProps,
        ?callable $showProps = null,
    ): ?array {
        return match ($request->input('_modal')) {
            'create' => $createProps(),
            'edit' => $this->resolveEditModalProps($request, $modelClass, $editProps),
            'show' => $this->resolveEditModalProps($request, $modelClass, $showProps ?? $editProps),
            default => null,
        };
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  callable(Model): array<string, mixed>  $editProps
     * @return array<string, mixed>|null
     */
    protected function resolveEditModalProps(
        Request $request,
        string $modelClass,
        callable $editProps,
    ): ?array {
        $recordId = $request->input('_record');

        if (! $recordId) {
            return null;
        }

        /** @var Model|null $record */
        $record = $modelClass::query()->find($recordId);

        if (! $record) {
            return null;
        }

        return $editProps($record);
    }
}
