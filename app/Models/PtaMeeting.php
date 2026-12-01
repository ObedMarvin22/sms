<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A PTA meeting day (Sprint 12): parents book slots with their children's teachers.
 *
 * @property int $id
 * @property string $title
 * @property CarbonImmutable $meets_on
 * @property string $starts_at "14:00:00"
 * @property string $ends_at
 * @property int $slot_minutes
 * @property string|null $break_starts_at
 * @property string|null $break_ends_at
 * @property CarbonImmutable $booking_opens_at
 * @property CarbonImmutable $booking_closes_at
 * @property string $teachers "class" (class teachers only) or "all" (class and subject teachers)
 * @property list<int>|null $school_class_ids null: every class
 * @property string|null $note
 * @property int|null $calendar_event_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $open_notified_at
 * @property CarbonImmutable|null $evening_reminded_at
 * @property-read CalendarEvent|null $calendarEvent
 */
class PtaMeeting extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    public const CLASS_TEACHERS = 'class';

    public const ALL_TEACHERS = 'all';

    /** @var list<string> */
    protected $fillable = [
        'title', 'meets_on', 'starts_at', 'ends_at', 'slot_minutes', 'break_starts_at', 'break_ends_at',
        'booking_opens_at', 'booking_closes_at', 'teachers', 'school_class_ids', 'note', 'created_by',
    ];

    /**
     * @return BelongsTo<CalendarEvent, $this>
     */
    public function calendarEvent(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class);
    }

    public function bookingIsOpen(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $at->gte($this->booking_opens_at) && $at->lt($this->booking_closes_at);
    }

    /**
     * "Fri 18 Dec, 14:00–17:00".
     */
    public function when(): string
    {
        return $this->meets_on->format('D j M').', '.substr($this->starts_at, 0, 5).'–'.substr($this->ends_at, 0, 5);
    }

    protected function casts(): array
    {
        return [
            'meets_on' => 'immutable_date',
            'slot_minutes' => 'integer',
            'booking_opens_at' => 'immutable_datetime',
            'booking_closes_at' => 'immutable_datetime',
            'school_class_ids' => 'array',
            'open_notified_at' => 'immutable_datetime',
            'evening_reminded_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('meetings')
            ->logOnly(['title', 'meets_on', 'starts_at', 'ends_at', 'slot_minutes', 'booking_opens_at', 'booking_closes_at', 'teachers', 'school_class_ids'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
