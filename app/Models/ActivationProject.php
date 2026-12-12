<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActivationFiscalReviewStatus;
use App\Enums\ActivationImplantationPhase;
use App\Enums\ActivationProjectStatus;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ActivationProject extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'objective',
        'segment',
        'responsible_name',
        'status',
        'period_start',
        'period_end',
        'rental_confirmed',
        'fiscal_analysis_report',
        'fiscal_review_status',
        'fiscal_review_completed_at',
        'fiscal_review_waived_at',
        'fiscal_review_waived_by',
        'implantation_phase',
        'long_running_task',
        'import_committed_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ActivationProjectStatus::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'rental_confirmed' => 'boolean',
            'fiscal_analysis_report' => 'array',
            'fiscal_review_status' => ActivationFiscalReviewStatus::class,
            'fiscal_review_completed_at' => 'datetime',
            'fiscal_review_waived_at' => 'datetime',
            'implantation_phase' => ActivationImplantationPhase::class,
            'long_running_task' => 'array',
            'import_committed_at' => 'datetime',
        ];
    }

    public function files(): HasMany
    {
        return $this->hasMany(ActivationFile::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(ActivationProposal::class);
    }
}
