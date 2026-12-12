<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConstrutorSchemaTable extends Model
{
    protected $fillable = [
        'slug',
        'table_name',
        'label',
        'definition',
        'revision',
        'created_by_page_id',
        'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'revision' => 'integer',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(ConstrutorPage::class, 'created_by_page_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function columns(): array
    {
        $columns = $this->definition['columns'] ?? [];

        return is_array($columns) ? $columns : [];
    }

    /**
     * @return list<string>
     */
    public function searchableColumns(): array
    {
        return collect($this->columns())
            ->filter(fn (array $column) => in_array($column['type'] ?? '', ['string', 'text'], true))
            ->pluck('name')
            ->filter(fn ($name) => is_string($name) && $name !== '')
            ->values()
            ->all();
    }
}
