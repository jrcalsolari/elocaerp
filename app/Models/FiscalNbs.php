<?php

namespace App\Models;

class FiscalNbs extends Model
{
    protected $table = 'fiscal_nbs';

    protected $fillable = [
        'code',
        'description',
        'active',
    ];

    public function getConnectionName(): ?string
    {
        return 'central';
    }
}
