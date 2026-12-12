<?php

use App\Support\CalendarDate;
use Carbon\Carbon;

test('CalendarDate formata date-only sem deslocar fuso', function () {
    expect(CalendarDate::formatBr('2026-09-06'))->toBe('06/09/2026')
        ->and(CalendarDate::formatBr(Carbon::parse('2026-09-06 00:00:00', 'UTC')))->toBe('06/09/2026')
        ->and(CalendarDate::formatBr(null))->toBe('—');
});
