<?php

use App\Enums\FieldVisitStatus;
use App\Models\FieldVisit;
use App\Support\Field\FieldVisitTransitionCatalog;

test('catálogo mobile para visita agendada permite deslocamento e impedimento', function () {
    $visit = new FieldVisit(['status' => FieldVisitStatus::Scheduled->value]);

    $catalog = FieldVisitTransitionCatalog::forVisit($visit, mobile: true);

    expect($catalog['transitions'])->toBe(['en_route', 'impeded', 'cancelled'])
        ->and($catalog['labels']['en_route'])->toBe('Em deslocamento');
});

test('catálogo mobile para visita concluída não lista transições', function () {
    $visit = new FieldVisit(['status' => FieldVisitStatus::Completed->value]);

    $catalog = FieldVisitTransitionCatalog::forVisit($visit, mobile: true);

    expect($catalog['transitions'])->toBe([]);
});

test('catálogo mobile em andamento permite pausar concluir ou impedir', function () {
    $visit = new FieldVisit(['status' => FieldVisitStatus::InProgress->value]);

    $catalog = FieldVisitTransitionCatalog::forVisit($visit, mobile: true);

    expect($catalog['transitions'])->toEqual(['paused', 'completed', 'impeded']);
});
