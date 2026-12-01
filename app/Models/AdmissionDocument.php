<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A document uploaded with an application ("Birth certificate"), kept on the private disk.
 * The file is removed (path null) 12 months after an application is declined or withdrawn.
 *
 * @property int $id
 * @property int $admission_application_id
 * @property string $label
 * @property string|null $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property-read AdmissionApplication $application
 */
class AdmissionDocument extends Model
{
    use BelongsToSchool;

    /** @var list<string> */
    protected $fillable = ['admission_application_id', 'label', 'path', 'original_name', 'mime', 'size'];

    /**
     * @return BelongsTo<AdmissionApplication, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }
}
