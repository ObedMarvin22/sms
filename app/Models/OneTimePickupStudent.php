<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A child a one-time substitute may collect (pivot model, so it gets school_id).
 *
 * @property int $id
 * @property int $one_time_pickup_id
 * @property int $student_id
 */
class OneTimePickupStudent extends Pivot
{
    use BelongsToSchool;

    public $incrementing = true;

    protected $table = 'one_time_pickup_student';
}
