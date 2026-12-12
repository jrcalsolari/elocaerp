<?php

namespace App\Support\Http;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait FlashesRelationSaved
{
    protected function backWithRelationSaved(
        Request $request,
        string $entityKey,
        Model $record,
        ?string $message = null,
    ): RedirectResponse {
        $config = config("relation_entities.{$entityKey}", []);
        $flashKeys = $config['flash_keys'] ?? ['id', 'name'];

        $response = back()->with('success', $message ?? 'Registro salvo.');

        if ($request->input('_relation_entity') === $entityKey) {
            $response->with('relation_saved', [
                'entity' => $entityKey,
                'record' => $record->only($flashKeys),
            ]);
        }

        return $response;
    }

    protected function redirectWithRelationSaved(
        Request $request,
        string $entityKey,
        Model $record,
        RedirectResponse $defaultRedirect,
        ?string $message = null,
    ): RedirectResponse {
        if ($request->input('_relation_entity') === $entityKey) {
            return $this->backWithRelationSaved($request, $entityKey, $record, $message);
        }

        return $defaultRedirect;
    }
}
