<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Homework for a class and subject in a term, with an optional photo or PDF.
 *
 * @property int $id
 * @property int $term_id
 * @property int $stream_id
 * @property int $subject_id
 * @property int $set_by
 * @property string $title
 * @property string|null $details
 * @property CarbonImmutable|null $due_on
 * @property string|null $attachment_path
 * @property string|null $attachment_name
 * @property string|null $attachment_mime
 * @property int|null $attachment_size
 * @property CarbonImmutable $created_at
 * @property-read Stream $stream
 * @property-read Subject $subject
 * @property-read Term $term
 * @property-read User $setter
 */
class Homework extends Model
{
    use BelongsToSchool;
    use LogsActivity;
    use SoftDeletes;

    protected $table = 'homework';

    /** @var list<string> */
    protected $fillable = ['term_id', 'stream_id', 'subject_id', 'set_by', 'title', 'details', 'due_on',
        'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size'];

    /**
     * @return BelongsTo<Stream, $this>
     */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function setter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by');
    }

    /**
     * "image" or "pdf" for the attachment, or null.
     */
    public function attachmentKind(): ?string
    {
        return match (true) {
            $this->attachment_path === null => null,
            str_starts_with((string) $this->attachment_mime, 'image/') => 'image',
            default => 'pdf',
        };
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('homework')
            ->logOnly(['stream_id', 'subject_id', 'title', 'due_on', 'deleted_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'attachment_size' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
