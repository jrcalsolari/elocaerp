<?php

use App\Services\Commercial\RentalStateMachine;

test('locações enviáveis não incluem rascunho, chamado-like nem estados finais', function () {
    $statuses = RentalStateMachine::shippableStatuses();

    expect($statuses)->toContain('active')
        ->and($statuses)->toContain('approved')
        ->and($statuses)->toContain('in_preparation')
        ->and($statuses)->toContain('partially_shipped')
        ->and($statuses)->not->toContain('draft')
        ->and($statuses)->not->toContain('cancelled')
        ->and($statuses)->not->toContain('completed')
        ->and($statuses)->not->toContain('open');
});
