<?php

namespace App\Models;

use App\Enums\CalendarEventKind;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A date on the school calendar: a public holiday, a closure (e.g. mid-term break) or a school
 * event (e.g. sports day). Parent app 2.
 *
 * @property int $id
 * @property string $title
 * @property CalendarEventKind $kind
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property string|null $starts_at "15:00:00", for an event at a set time
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $updated_at
 */
class CalendarEvent extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['title', 'kind', 'starts_on', 'ends_on', 'starts_at', 'note', 'created_by'];

    /**
     * Holidays and closures that cover the day.
     *
     * @param  Builder<CalendarEvent>  $query
     */
    public function scopeClosing(Builder $query, CarbonImmutable $day): void
    {
        $query->whereIn('kind', [CalendarEventKind::Holiday->value, CalendarEventKind::Closure->value])
            ->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day);
    }

    /**
     * "Tue 1 Jul", "Mon 16 Feb to Fri 20 Feb", with the time for a one-day event that has one.
     */
    public function when(): string
    {
        $text = $this->starts_on->equalTo($this->ends_on)
            ? $this->starts_on->format('D j M')
            : $this->starts_on->format('D j M').' to '.$this->ends_on->format('D j M');

        return $this->starts_at === null ? $text : $text.', '.substr($this->starts_at, 0, 5);
    }

    protected function casts(): array
    {
        return [
            'kind' => CalendarEventKind::class,
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('calendar')
            ->logOnly(['title', 'kind', 'starts_on', 'ends_on', 'starts_at', 'note'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
