<?php

namespace App\Models;

use App\Enums\PickupCollector;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One handover at the gate: released to someone, or held. The record of who took which child,
 * when, and who released them; never edited or deleted.
 *
 * @property int $id
 * @property int $student_id
 * @property string $outcome "released" or "held"
 * @property PickupCollector $collector_kind
 * @property int|null $guardian_id
 * @property int|null $pickup_person_id
 * @property int|null $one_time_pickup_id
 * @property string $collector_name
 * @property string|null $collector_relationship
 * @property bool $code_checked
 * @property bool $face_checked
 * @property string|null $notes
 * @property int $handled_by
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 * @property-read User $handler
 */
class Pickup extends Model
{
    use BelongsToSchool;

    public const UPDATED_AT = null;

    public const RELEASED = 'released';

    public const HELD = 'held';

    /** @var list<string> */
    protected $fillable = ['student_id', 'outcome', 'collector_kind', 'guardian_id', 'pickup_person_id', 'one_time_pickup_id',
        'collector_name', 'collector_relationship', 'code_checked', 'face_checked', 'notes', 'handled_by'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pickup records are never changed.'));
        static::deleting(fn () => throw new LogicException('Pickup records are never deleted.'));
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'collector_kind' => PickupCollector::class,
            'code_checked' => 'boolean',
            'face_checked' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
