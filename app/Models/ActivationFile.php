<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActivationFileState;
use App\Enums\ActivationFiscalLinkMode;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActivationFile extends Model
{
    protected $fillable = [
        'activation_project_id',
        'original_name',
        'storage_path',
        'sha256',
        'byte_size',
        'state',
        'detected_model',
        'identity_strategy',
        'identity_value',
        'error_message',
        'normalized',
        'classification',
        'fiscal_document_id',
        'link_mode',
        'divergences',
    ];

    protected function casts(): array
    {
        return [
            'state' => ActivationFileState::class,
            'normalized' => 'array',
            'classification' => 'array',
            'divergences' => 'array',
            'link_mode' => ActivationFiscalLinkMode::class,
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ActivationProject::class, 'activation_project_id');
    }

    public function fiscalDocument(): BelongsTo
    {
        return $this->belongsTo(FiscalDocument::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(ActivationProposal::class);
    }
}
