<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Models\Concerns\BelongsToSchool;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A class taking applications for an entry year (online admissions, Sprint 11).
 *
 * @property int $id
 * @property int $school_class_id
 * @property string $entry_year e.g. "2027/2028"
 * @property CarbonImmutable $opens_on
 * @property CarbonImmutable $closes_on
 * @property int|null $places null: no limit
 * @property Money $fee the application fee; zero for none
 * @property list<string> $documents what the parent uploads, e.g. "Birth certificate"
 * @property string|null $note interview or entrance test details for parents
 * @property CarbonImmutable|null $closed_at closed early by the school
 * @property int|null $created_by
 * @property-read SchoolClass $schoolClass
 */
class AdmissionIntake extends Model
{
    use BelongsToSchool;
    use LogsActivity;

    /** @var list<string> */
    protected $fillable = ['school_class_id', 'entry_year', 'opens_on', 'closes_on', 'places', 'fee', 'documents', 'note', 'created_by'];

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /**
     * Taking applications today: between its dates and not closed early.
     *
     * @param  Builder<AdmissionIntake>  $query
     */
    public function scopeOpenOn(Builder $query, CarbonImmutable $day): void
    {
        $query->whereNull('closed_at')->whereDate('opens_on', '<=', $day)->whereDate('closes_on', '>=', $day);
    }

    public function isOpen(?CarbonImmutable $day = null): bool
    {
        $day ??= CarbonImmutable::today();

        return $this->closed_at === null && $this->opens_on->lte($day) && $this->closes_on->gte($day);
    }

    /**
     * "Open until 31 Mar", "Opens 5 Jan", "Closed".
     */
    public function state(?CarbonImmutable $day = null): string
    {
        $day ??= CarbonImmutable::today();

        return match (true) {
            $this->closed_at !== null || $this->closes_on->lt($day) => 'Closed',
            $this->opens_on->gt($day) => 'Opens '.$this->opens_on->format('j M Y'),
            default => 'Open until '.$this->closes_on->format('j M Y'),
        };
    }

    protected function casts(): array
    {
        return [
            'opens_on' => 'immutable_date',
            'closes_on' => 'immutable_date',
            'places' => 'integer',
            'fee' => MoneyCast::class,
            'documents' => 'array',
            'closed_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('admissions')
            ->logOnly(['school_class_id', 'entry_year', 'opens_on', 'closes_on', 'places', 'fee', 'documents', 'closed_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
