<?php

namespace App\Models;

use App\Enums\PrintDocumentType;
use App\Models\Concerns\HasAttachments;
use App\Support\PrintLayouts\PrintLayoutDesignNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class PrintLayout extends Model
{
    use HasAttachments;
    use LogsActivity;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'document_type',
        'paper_preset',
        'page_width_mm',
        'page_height_mm',
        'orientation',
        'active',
        'is_default',
        'is_system',
        'design',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => PrintDocumentType::class,
            'active' => 'boolean',
            'is_default' => 'boolean',
            'is_system' => 'boolean',
            'page_width_mm' => 'decimal:2',
            'page_height_mm' => 'decimal:2',
            'design' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty();
    }

    protected static function booted(): void
    {
        static::saved(function (PrintLayout $layout) {
            if ($layout->is_default) {
                static::query()
                    ->where('id', '!=', $layout->id)
                    ->where('document_type', $layout->document_type)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * @return array<string, mixed>
     */
    public function normalizedDesign(): array
    {
        return PrintLayoutDesignNormalizer::normalize($this->design ?? []);
    }

    public function syncPageFromDesign(): void
    {
        $page = $this->normalizedDesign()['page'] ?? [];

        $this->page_width_mm = $page['widthMm'] ?? 210;
        $this->page_height_mm = $page['heightMm'] ?? 297;
        $this->orientation = $page['orientation'] ?? 'portrait';
    }
}
