<?php

namespace App\Actions\Homework;

use App\Models\Homework;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Support\Files\PrivateFile;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Sets homework for a class and subject this term, or with $homework, changes it. A file
 * (photo or PDF) is optional; a new file replaces the old one. Parents see it at once and in
 * the 17:00 summary. Logged.
 */
class SetHomework
{
    /**
     * @param  array{title?: string, details?: string|null, due_on?: string|null}  $data
     */
    public function handle(User $user, Term $term, Stream $stream, Subject $subject, array $data, ?UploadedFile $file = null, ?Homework $homework = null): Homework
    {
        if (! HomeworkRules::canSet($user, $stream, $subject, $term->academic_year_id)) {
            throw new AuthorizationException("You do not teach {$subject->name} in {$stream->full_name}.");
        }
        if ($homework !== null && ($homework->stream_id !== $stream->id || $homework->subject_id !== $subject->id)) {
            throw new AuthorizationException('This homework is for another class or subject.');
        }

        $title = trim((string) ($data['title'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($title) > 120) {
            throw ValidationException::withMessages(['title' => 'Give the homework a title of 3 to 120 characters, e.g. "Fractions, page 24".']);
        }
        $details = trim((string) ($data['details'] ?? ''));
        if (mb_strlen($details) > 3000) {
            throw ValidationException::withMessages(['details' => 'Keep the details under 3,000 characters.']);
        }

        $due = null;
        if (($data['due_on'] ?? '') !== '' && $data['due_on'] !== null) {
            $due = CarbonImmutable::createFromFormat('!Y-m-d', (string) $data['due_on']) ?: null;
            if ($due === null) {
                throw ValidationException::withMessages(['due_on' => 'Use a date for when it is due.']);
            }
            if ($homework === null && $due->lt(today())) {
                throw ValidationException::withMessages(['due_on' => 'The due date has already passed.']);
            }
        }

        $values = ['title' => $title, 'details' => $details === '' ? null : $details, 'due_on' => $due];
        if ($file !== null) {
            $stored = PrivateFile::store("homework/{$stream->school_id}/{$stream->id}", $file);
            $values += ['attachment_path' => $stored['path'], 'attachment_name' => $stored['name'], 'attachment_mime' => $stored['mime'], 'attachment_size' => $stored['size']];
        }

        if ($homework !== null) {
            $homework->update($values);

            return $homework;
        }

        return Homework::create([...$values, 'term_id' => $term->id, 'stream_id' => $stream->id, 'subject_id' => $subject->id, 'set_by' => $user->id]);
    }

    /**
     * Removes homework set by mistake (kept as a deleted record).
     */
    public function remove(User $user, Homework $homework): void
    {
        $homework->loadMissing(['stream', 'subject', 'term']);
        if (! HomeworkRules::canSet($user, $homework->stream, $homework->subject, $homework->term->academic_year_id)) {
            throw new AuthorizationException('You cannot remove this homework.');
        }
        $homework->delete();
    }
}
