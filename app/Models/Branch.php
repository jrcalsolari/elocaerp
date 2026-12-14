<?php

namespace App\Models;

use App\Enums\RentalBillingMode;
use App\Models\Concerns\CascadesSoftDeleteToRelated;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Branch extends Model
{
    use CascadesSoftDeleteToRelated;
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'name',
        'trade_name',
        'document',
        'document_digits',
        'email',
        'phone',
        'is_main',
        'active',
        'record_origin',
        'address',
        'crt',
        'tax_regime',
        'state_registration',
        'municipal_registration',
        'cnae',
        'ibge_code',
        'fiscal_environment',
        'rental_iss_policy',
        'simples_hybrid',
        'simples_factor_r',
        'csc',
        'csc_id',
        'nfce_emission_enabled',
        'certificate_path',
        'certificate_password',
        'certificate_valid_until',
        'inf_resp_tec',
        'rental_billing_mode',
        'settings',
        'rental_pis_mode',
    ];

    protected $hidden = [
        'certificate_password',
        'certificate_path',
        'csc',
        'csc_id',
    ];

    protected function casts(): array
    {
        return [
            'is_main' => 'boolean',
            'active' => 'boolean',
            'address' => 'array',
            'simples_hybrid' => 'boolean',
            'nfce_emission_enabled' => 'boolean',
            'simples_factor_r' => 'decimal:4',
            'certificate_valid_until' => 'date',
            'certificate_password' => 'encrypted',
            'inf_resp_tec' => 'array',
            'settings' => 'array',
            'rental_billing_mode' => RentalBillingMode::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Branch $branch) {
            if (empty($branch->uuid)) {
                $branch->uuid = (string) Str::uuid();
            }
        });

        static::saving(function (Branch $branch) {
            if ($branch->isDirty('document')) {
                $digits = BrazilianInputNormalizer::digitsOnly($branch->document);
                $branch->document_digits = ($digits !== null && $digits !== '') ? $digits : null;
            }
        });

        static::saved(function (Branch $branch) {
            if (! $branch->is_main) {
                return;
            }

            static::query()
                ->whereKeyNot($branch->id)
                ->where('is_main', true)
                ->update(['is_main' => false]);
        });
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function taxRegimeSettings(): HasMany
    {
        return $this->hasMany(TaxRegimeSetting::class);
    }

    public function attendanceWindows(): HasMany
    {
        return $this->hasMany(BranchAttendanceWindow::class);
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(BranchHoliday::class);
    }

    public function isAttendance24x7(): bool
    {
        return (bool) ($this->settings['attendance_24x7'] ?? false);
    }

    public function attendanceTimezone(): string
    {
        return (string) ($this->settings['timezone'] ?? 'America/Sao_Paulo');
    }

    protected function cascadeSoftDeleteRelations(): array
    {
        return ['warehouses'];
    }
}
