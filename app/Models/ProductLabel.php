<?php

namespace App\Models;

use App\Support\ProductLabels\PaperPresets;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ProductLabel extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name',
        'active',
        'is_default',
        'paper_preset',
        'page_width_mm',
        'page_height_mm',
        'orientation',
        'label_width_mm',
        'label_height_mm',
        'columns',
        'rows',
        'gap_x_mm',
        'gap_y_mm',
        'margin_top_mm',
        'margin_right_mm',
        'margin_bottom_mm',
        'margin_left_mm',
        'design',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_default' => 'boolean',
            'page_width_mm' => 'decimal:2',
            'page_height_mm' => 'decimal:2',
            'label_width_mm' => 'decimal:2',
            'label_height_mm' => 'decimal:2',
            'columns' => 'integer',
            'rows' => 'integer',
            'gap_x_mm' => 'decimal:2',
            'gap_y_mm' => 'decimal:2',
            'margin_top_mm' => 'decimal:2',
            'margin_right_mm' => 'decimal:2',
            'margin_bottom_mm' => 'decimal:2',
            'margin_left_mm' => 'decimal:2',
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
        static::creating(function (ProductLabel $label) {
            if ($label->design === null) {
                $label->design = PaperPresets::defaultDesign();
            }
        });

        static::saved(function (ProductLabel $label) {
            if ($label->is_default) {
                static::query()
                    ->where('id', '!=', $label->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function cellsPerPage(): int
    {
        return max(1, (int) $this->columns * (int) $this->rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function layoutArray(): array
    {
        return [
            'page_width_mm' => (float) $this->page_width_mm,
            'page_height_mm' => (float) $this->page_height_mm,
            'orientation' => $this->orientation,
            'label_width_mm' => (float) $this->label_width_mm,
            'label_height_mm' => (float) $this->label_height_mm,
            'columns' => (int) $this->columns,
            'rows' => (int) $this->rows,
            'gap_x_mm' => (float) $this->gap_x_mm,
            'gap_y_mm' => (float) $this->gap_y_mm,
            'margin_top_mm' => (float) $this->margin_top_mm,
            'margin_right_mm' => (float) $this->margin_right_mm,
            'margin_bottom_mm' => (float) $this->margin_bottom_mm,
            'margin_left_mm' => (float) $this->margin_left_mm,
        ];
    }
}
