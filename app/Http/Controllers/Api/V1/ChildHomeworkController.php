<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Homework\HomeworkRules;
use App\Actions\ParentApp\FindParentChild;
use App\Http\Resources\V1\HomeworkResource;
use App\Models\GuardianStudent;
use App\Models\Homework;
use App\Models\Term;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * A child's homework this term, newest first, for any guardian who sees the child. Items newer
 * than the guardian's last visit are marked "new"; opening the list marks them seen.
 */
class ChildHomeworkController extends ParentController
{
    public function index(Request $request, int $student, FindParentChild $find): AnonymousResourceCollection
    {
        $link = $find->handle($this->guardian($request), $student);
        $term = Term::current()->first();
        $items = $term === null ? collect() : HomeworkRules::forChild($link->student, $term)->limit(60)->get();

        $seen = (int) $link->homework_seen_id;
        $items->each(fn (Homework $h) => $h->setAttribute('is_new', $h->id > $seen));
        $newest = (int) $items->max('id');
        if ($newest > $seen) {
            $link->forceFill(['homework_seen_id' => $newest])->save();
        }

        return HomeworkResource::collection($items)->additional(['term' => $term?->name]);
    }

    public function attachment(Request $request, int $student, int $homework, FindParentChild $find): Response
    {
        $link = $find->handle($this->guardian($request), $student);
        $term = Term::current()->firstOrFail();
        $item = HomeworkRules::forChild($link->student, $term)->whereKey($homework)->firstOrFail();

        return PrivateFile::response($item->attachment_path, $item->attachment_name, $item->attachment_mime);
    }

    /**
     * How many homework items the guardian has not seen yet for the child (for the tab's badge).
     */
    public static function unseen(GuardianStudent $link): int
    {
        $term = Term::current()->first();

        return $term === null ? 0 : HomeworkRules::forChild($link->student, $term)->where('id', '>', (int) $link->homework_seen_id)->count();
    }
}
