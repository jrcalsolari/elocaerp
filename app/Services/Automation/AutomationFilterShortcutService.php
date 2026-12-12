<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Exceptions\DeletionBlockedException;
use App\Models\AutomationFilterShortcut;
use App\Support\Automation\FlowGraphShortcutUsage;

final class AutomationFilterShortcutService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?string $userId): AutomationFilterShortcut
    {
        return AutomationFilterShortcut::query()->create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'scope' => $data['scope'],
            'kind' => $data['kind'],
            'tql' => $data['tql'] ?? null,
            'filter' => $data['filter'] ?? null,
            'preset_match' => ($data['preset_match'] ?? 'any') === 'all' ? 'all' : 'any',
            'created_by' => $userId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(AutomationFilterShortcut $shortcut, array $data): AutomationFilterShortcut
    {
        $shortcut->update([
            'name' => $data['name'] ?? $shortcut->name,
            'description' => array_key_exists('description', $data) ? $data['description'] : $shortcut->description,
            'scope' => $data['scope'] ?? $shortcut->scope,
            'kind' => $data['kind'] ?? $shortcut->kind,
            'tql' => array_key_exists('tql', $data) ? $data['tql'] : $shortcut->tql,
            'filter' => array_key_exists('filter', $data) ? $data['filter'] : $shortcut->filter,
            'preset_match' => isset($data['preset_match'])
                ? ($data['preset_match'] === 'all' ? 'all' : 'any')
                : $shortcut->preset_match,
        ]);

        return $shortcut->fresh();
    }

    public function delete(AutomationFilterShortcut $shortcut): void
    {
        $flows = FlowGraphShortcutUsage::flowsUsingShortcut($shortcut->id);

        if ($flows !== []) {
            $labels = collect($flows)->map(fn (array $row) => "{$row['agent_name']} ({$row['name']})")->all();

            throw new DeletionBlockedException(
                $labels,
                "atalho «{$shortcut->name}»",
            );
        }

        $shortcut->delete();
    }
}
