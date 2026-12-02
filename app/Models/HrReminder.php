<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One expiry reminder sent to HR staff (Sprint 14), keyed by what it was about and the date, so
 * it goes once; a new date (a renewed contract) is a new key.
 *
 * @property int $id
 * @property string $key
 * @property CarbonImmutable $sent_at
 */
class HrReminder extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['key', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime'];
    }
}
