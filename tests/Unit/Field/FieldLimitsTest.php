<?php

use App\Support\Field\FieldLimits;

test('limites Field Service conforme doc §35', function () {
    expect(FieldLimits::MAX_VISITS_PER_SERVICE_ORDER)->toBe(20);
    expect(FieldLimits::MAX_SECONDARY_TECHNICIANS)->toBe(10);
    expect(FieldLimits::CHECK_IN_RADIUS_METERS)->toBe(300);
    expect(FieldLimits::GPS_ROUTE_RETENTION_DAYS)->toBe(40);
});
