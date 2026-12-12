<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConstrutorConversation extends Model
{
    protected $fillable = [
        'page_id',
        'user_id',
        'status',
    ];

    public function page(): BelongsTo
    {
        return $this->belongsTo(ConstrutorPage::class, 'page_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConstrutorMessage::class, 'conversation_id');
    }
}
