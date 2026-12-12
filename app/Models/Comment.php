<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;

class Comment extends Model
{
    protected $fillable = [
        'commentable_type',
        'commentable_id',
        'user_id',
        'user_name',
        'body',
    ];

    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }
}
