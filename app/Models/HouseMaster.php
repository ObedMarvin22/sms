<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A house master or mistress of a house (pivot model, so it gets school_id).
 *
 * @property int $id
 * @property int $house_id
 * @property int $staff_id
 */
class HouseMaster extends Pivot
{
    use BelongsToSchool;

    public $incrementing = true;

    protected $table = 'house_masters';
}
