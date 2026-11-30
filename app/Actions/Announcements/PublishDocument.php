<?php

namespace App\Actions\Announcements;

use App\Actions\ParentApp\FindParentChild;
use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\SchoolDocument;
use App\Models\User;
use App\Support\Files\PrivateFile;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * School documents for parents (booklists, rules, uniform lists): heads and administrators
 * (who may announce to the whole school) publish a PDF or photo for the whole school or chosen
 * classes, and withdraw it. Parents see the documents for their children's classes.
 */
class PublishDocument
{
    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * @param  array{title?: string, description?: string|null, class_ids?: list<int|string>}  $data  no class_ids: the whole school
     */
    public function handle(User $user, array $data, ?UploadedFile $file): SchoolDocument
    {
        if (! AnnouncementRules::canSendToSchool($user)) {
            throw new AuthorizationException('Only heads and administrators publish school documents.');
        }
        $title = trim((string) ($data['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 120) {
            throw ValidationException::withMessages(['title' => 'Give the document a title, e.g. "Primary 4 booklist 2026/27".']);
        }
        $description = trim((string) ($data['description'] ?? ''));
        if (mb_strlen($description) > 500) {
            throw ValidationException::withMessages(['description' => 'Keep the description under 500 characters.']);
        }
        if ($file === null) {
            throw ValidationException::withMessages(['file' => 'Choose the PDF or photo to share.']);
        }

        $classIds = array_values(array_unique(array_map(intval(...), $data['class_ids'] ?? [])));
        if ($classIds !== [] && SchoolClass::whereIn('id', $classIds)->count() !== count($classIds)) {
            throw ValidationException::withMessages(['class_ids' => 'Choose classes from this school.']);
        }

        $stored = PrivateFile::store("documents/{$this->currentSchool->require()->id}", $file);

        return SchoolDocument::create([
            'title' => $title,
            'description' => $description === '' ? null : $description,
            'file_path' => $stored['path'], 'file_name' => $stored['name'], 'file_mime' => $stored['mime'], 'file_size' => $stored['size'],
            'school_class_ids' => $classIds === [] ? null : $classIds,
            'uploaded_by' => $user->id,
        ]);
    }

    public function withdraw(User $user, SchoolDocument $document): SchoolDocument
    {
        if (! AnnouncementRules::canSendToSchool($user)) {
            throw new AuthorizationException('Only heads and administrators withdraw school documents.');
        }
        $document->forceFill(['withdrawn_at' => now()])->save();

        return $document;
    }

    /**
     * The documents a guardian sees: live, and for the whole school or a class one of their
     * children is in now.
     *
     * @return Builder<SchoolDocument>
     */
    public static function forGuardian(Guardian $guardian): Builder
    {
        $studentIds = FindParentChild::visibleLinks($guardian)->pluck('student_id');
        $classIds = Enrolment::current()->whereIn('student_id', $studentIds)->with('stream')->get()
            ->map(fn (Enrolment $e) => $e->stream->school_class_id)->unique()->values()->all();

        $query = SchoolDocument::live()->forClasses(array_values(array_map(intval(...), $classIds)))->latest('id');

        return $studentIds->isEmpty() ? $query->whereRaw('1 = 0') : $query;
    }
}
