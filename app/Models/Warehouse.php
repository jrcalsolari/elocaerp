<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Warehouse extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'branch_id',
        'name',
        'code',
        'active',
        'record_origin',
        'is_field_backpack',
        'field_technician_id',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'is_field_backpack' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Warehouse $warehouse) {
            if (empty($warehouse->uuid)) {
                $warehouse->uuid = (string) Str::uuid();
            }
        });
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Depósito padrão da filial: o primeiro depósito ativo da filial (por nome), sem contar mochilas de técnico.
     * É o mesmo critério do formulário de documento comercial ao escolher a filial.
     */
    public static function defaultIdForBranch(?string $branchId): ?string
    {
        if (! filled($branchId)) {
            return null;
        }

        $id = static::query()
            ->where('branch_id', $branchId)
            ->where('active', true)
            ->where(fn ($query) => $query->whereNull('is_field_backpack')->orWhere('is_field_backpack', false))
            ->orderBy('name')
            ->value('id');

        return $id !== null ? (string) $id : null;
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function fieldTechnician(): BelongsTo
    {
        return $this->belongsTo(FieldTechnician::class, 'field_technician_id');
    }
}
