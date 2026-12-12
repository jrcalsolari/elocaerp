<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class AiConversation extends Model
{
    protected $fillable = [
        'uuid',
        'user_id',
        'title',
        'status',
        'context_key',
        'context',
        'pending_approvals',
    ];

    protected function casts(): array
    {
        return [
            'context' => 'array',
            'pending_approvals' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class);
    }

    public function firstUserMessage(): HasOne
    {
        return $this->hasOne(AiMessage::class)->ofMany(
            ['created_at' => 'min', 'id' => 'min'],
            fn (Builder $query) => $query->where('role', 'user'),
        );
    }
}
