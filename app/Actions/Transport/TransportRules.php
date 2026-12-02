<?php

namespace App\Actions\Transport;

use App\Models\Bus;
use App\Models\BusRoute;
use App\Models\RouteStop;

/**
 * How many pupils ride (Sprint 16): filled in by step 2 (riders); none until then.
 */
final class TransportRules
{
    public static function busRiders(?Bus $bus): int
    {
        return 0;
    }

    public static function routeRiders(BusRoute $route): int
    {
        return 0;
    }

    public static function stopRiders(RouteStop $stop): int
    {
        return 0;
    }
}
