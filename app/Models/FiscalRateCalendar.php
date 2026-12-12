<?php

namespace App\Models;

class FiscalRateCalendar extends Model
{
    protected $table = 'fiscal_rate_calendar';

    protected $fillable = [
        'year', 'cbs_rate', 'ibs_state_rate', 'ibs_municipal_rate',
        'gov_reducer_percent', 'settings',
    ];

    protected function casts(): array
    {
        return [
            'cbs_rate' => 'decimal:4',
            'ibs_state_rate' => 'decimal:4',
            'ibs_municipal_rate' => 'decimal:4',
            'gov_reducer_percent' => 'decimal:4',
            'settings' => 'array',
        ];
    }

    public function getConnectionName(): ?string
    {
        return 'central';
    }
}
