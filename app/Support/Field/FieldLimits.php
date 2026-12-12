<?php

namespace App\Support\Field;

final class FieldLimits
{
    public const MAX_VISITS_PER_SERVICE_ORDER = 20;

    public const MAX_SECONDARY_TECHNICIANS = 10;

    public const MAX_PRODUCT_LINES_PER_VISIT = 150;

    public const CHECK_IN_RADIUS_METERS = 300;

    public const GPS_ROUTE_RETENTION_DAYS = 40;

    public const MAX_LABELS_PER_ENTITY = 30;

    public const SIMPLE_ROUTING_MONTHLY_QUOTA = 500;

    public const ADVANCED_ROUTING_MAX_TECHNICIANS = 50;

    public const ADVANCED_ROUTING_MAX_VISITS = 500;
}
