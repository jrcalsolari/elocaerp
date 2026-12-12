<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

class AutomationFilterShortcut extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'description',
        'scope',
        'kind',
        'tql',
        'filter',
        'preset_match',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'filter' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toFilterConfig(): array
    {
        if ($this->kind === 'fields' && filled($this->tql)) {
            return [
                'mode' => 'tql',
                'tql' => (string) $this->tql,
                'scope' => $this->scope,
                'shortcut_id' => $this->id,
            ];
        }

        $filter = is_array($this->filter) ? $this->filter : [];
        $presetMatch = $this->preset_match === 'all' ? 'all' : 'any';

        return array_merge(
            ['mode' => 'preset', 'preset_match' => $presetMatch, 'shortcut_id' => $this->id],
            $filter,
        );
    }
}
