<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActivationProposalDecision;
use App\Enums\ActivationProposalKind;
use App\Enums\ActivationProposalMatchStatus;
use App\Enums\ActivationProposalReviewState;
use App\Enums\ActivationProposalStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivationProposal extends Model
{
    protected $fillable = [
        'activation_project_id',
        'activation_file_id',
        'kind',
        'status',
        'review_state',
        'decision',
        'match_status',
        'natural_key',
        'payload',
        'current_snapshot',
        'subject_type',
        'subject_id',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ActivationProposalKind::class,
            'status' => ActivationProposalStatus::class,
            'review_state' => ActivationProposalReviewState::class,
            'decision' => ActivationProposalDecision::class,
            'match_status' => ActivationProposalMatchStatus::class,
            'payload' => 'array',
            'current_snapshot' => 'array',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ActivationProject::class, 'activation_project_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ActivationFile::class, 'activation_file_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
