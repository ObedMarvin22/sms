<?php

namespace App\Models;

use App\Enums\StaffDocumentKind;
use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A document in a staff file (Sprint 14): a contract, certificate or licence, on the private disk.
 *
 * @property int $id
 * @property int $staff_id
 * @property StaffDocumentKind $kind
 * @property string $label
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property CarbonImmutable|null $expires_on
 * @property int|null $uploaded_by
 * @property CarbonImmutable $created_at
 * @property-read Staff $staff
 */
class StaffDocument extends Model
{
    use BelongsToSchool;
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['staff_id', 'kind', 'label', 'path', 'original_name', 'mime', 'size', 'expires_on', 'uploaded_by'];

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    protected function casts(): array
    {
        return ['kind' => StaffDocumentKind::class, 'expires_on' => 'immutable_date', 'size' => 'integer'];
    }
}
