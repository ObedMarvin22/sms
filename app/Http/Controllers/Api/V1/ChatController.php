<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Chat\ChatRules;
use App\Actions\Chat\ListChatThreads;
use App\Actions\Chat\MarkChatThreadRead;
use App\Actions\Chat\OpenChatThread;
use App\Actions\Chat\ReportChatThread;
use App\Actions\Chat\SendChatMessage;
use App\Actions\ParentApp\FindParentChild;
use App\Enums\ChatSide;
use App\Http\Resources\V1\ChatMessageResource;
use App\Http\Resources\V1\ChatThreadResource;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Staff;
use App\Support\Chat\ChatAttachment;
use App\Support\Chat\ChatSettings;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * The parent's side of parent–teacher chat (SPEC section 10). Every thread is looked up through
 * the signed-in guardian, so another family's conversation is "not found". Teachers are shown by
 * name and role only: never a phone number or email.
 */
class ChatController extends ParentController
{
    /**
     * The guardian's conversations, newest first, with unread counts (polled every 30 s).
     */
    public function index(Request $request, ListChatThreads $list, CurrentSchool $currentSchool): AnonymousResourceCollection
    {
        $guardian = $this->guardian($request);
        $threads = $list->handle(ChatSide::Guardian, $guardian->id);

        return ChatThreadResource::collection($threads)->additional([
            'unread' => ListChatThreads::unreadTotal(ChatSide::Guardian, $guardian->id),
            'response_expectation' => ChatSettings::for($currentSchool->require())->responseExpectation(),
        ]);
    }

    /**
     * The teachers the guardian can message about a child, with the thread if there is one.
     */
    public function teachers(Request $request, int $student, FindParentChild $find): JsonResponse
    {
        $guardian = $this->guardian($request);
        $child = $find->handle($guardian, $student)->student;

        $contacts = ChatRules::teachersFor($child);
        $threads = ChatThread::where('guardian_id', $guardian->id)->where('student_id', $child->id)
            ->whereIn('staff_id', array_keys($contacts))->pluck('id', 'staff_id');

        $data = [];
        foreach ($contacts as $staffId => $contact) {
            $data[] = [
                'id' => $staffId,
                'name' => $contact['staff']->full_name,
                'role' => ChatThreadResource::role($contact['class_teacher'], $contact['subjects']),
                'thread_id' => $threads[$staffId] ?? null,
            ];
        }

        return response()->json(['data' => $data]);
    }

    /**
     * Finds or starts the conversation with one of the child's teachers.
     */
    public function open(Request $request, int $student, int $staff, FindParentChild $find, OpenChatThread $open): ChatThreadResource
    {
        $guardian = $this->guardian($request);
        $child = $find->handle($guardian, $student)->student;
        $teacher = Staff::findOrFail($staff);

        $thread = $open->handle($child, $guardian, $teacher);

        return new ChatThreadResource($thread->load(['student', 'staff']));
    }

    /**
     * A conversation's messages: the latest 50, or (with ?after=id, for polling) only newer ones.
     * Opening it marks it read.
     */
    public function show(Request $request, int $thread, MarkChatThreadRead $mark): JsonResponse
    {
        $chat = $this->thread($request, $thread);
        $mark->handle($chat, $request->user() ?? abort(403));

        $after = $request->integer('after');
        $messages = ChatMessage::where('chat_thread_id', $chat->id)
            ->when($after > 0, fn ($q) => $q->where('id', '>', $after)->orderBy('id')->limit(100),
                fn ($q) => $q->orderByDesc('id')->limit(50))
            ->get()->sortBy('id')->values();
        $chat->setAttribute('is_open', ChatRules::isOpen($chat));

        return response()->json([
            'thread' => new ChatThreadResource($chat),
            'data' => ChatMessageResource::collection($messages),
            // Your messages up to this id have been seen by the teacher.
            'seen_up_to' => $chat->readIdOf(ChatSide::Staff),
            'response_expectation' => ChatSettings::for(app(CurrentSchool::class)->require())->responseExpectation(),
            // For the Messages tab's badge, now that this one is read.
            'unread' => ListChatThreads::unreadTotal(ChatSide::Guardian, $chat->guardian_id),
        ]);
    }

    public function send(Request $request, int $thread, SendChatMessage $send): JsonResponse
    {
        $chat = $this->thread($request, $thread);
        $file = $request->file('file');
        $message = $send->handle($chat, $request->user() ?? abort(403), (string) $request->input('body', ''), $file instanceof UploadedFile ? $file : null);

        return (new ChatMessageResource($message))->response()->setStatusCode(201);
    }

    /**
     * The parent reports the conversation (safeguarding). The teacher is not told.
     */
    public function report(Request $request, int $thread, ReportChatThread $report): JsonResponse
    {
        $chat = $this->thread($request, $thread);
        $report->handle($chat, $request->user() ?? abort(403), (string) $request->input('reason', ''));

        return response()->json(['data' => ['reported' => true]], 201);
    }

    /**
     * A photo or PDF from one of the guardian's own conversations.
     */
    public function attachment(Request $request, int $thread, int $message): Response
    {
        $chat = $this->thread($request, $thread);

        return ChatAttachment::response(ChatMessage::where('chat_thread_id', $chat->id)->findOrFail($message));
    }

    private function thread(Request $request, int $id): ChatThread
    {
        $guardian = $this->guardian($request);

        return ChatThread::with(['student', 'staff', 'guardian'])
            ->where('guardian_id', $guardian->id)
            ->whereIn('student_id', FindParentChild::visibleLinks($guardian)->select('student_id'))
            ->findOrFail($id);
    }
}
