<?php

namespace App\Http\Controllers;

use App\Actions\Homework\HomeworkRules;
use App\Models\Homework;
use App\Models\User;
use App\Support\Files\PrivateFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A homework file for staff who may set homework for its class and subject.
 */
class HomeworkFileController extends Controller
{
    public function __invoke(Request $request, int $homework): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $item = Homework::with(['stream', 'subject', 'term'])->findOrFail($homework);
        abort_unless(HomeworkRules::canSet($user, $item->stream, $item->subject, $item->term->academic_year_id), 404);

        return PrivateFile::response($item->attachment_path, $item->attachment_name, $item->attachment_mime);
    }
}
