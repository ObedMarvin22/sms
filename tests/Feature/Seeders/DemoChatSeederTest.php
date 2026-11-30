<?php

use App\Enums\ChatSide;
use App\Models\Announcement;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Staff;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoChatSeeder;

it('gives the demo teacher and parent a conversation, notes to other families and a class notice, once', function () {
    $this->seed(DatabaseSeeder::class); // includes DemoChatSeeder
    $greenhill = School::where('subdomain', 'greenhill')->sole();

    $counts = fn () => app(CurrentSchool::class)->runFor($greenhill, fn () => [ChatThread::count(), ChatMessage::count(), Announcement::count()]);

    app(CurrentSchool::class)->runFor($greenhill, function () {
        $teacher = Staff::where('user_id', User::where('email', 'teacher@greenhill.test')->sole()->id)->sole();
        $parentThread = ChatThread::where('staff_id', $teacher->id)
            ->whereIn('guardian_id', Guardian::whereNotNull('user_id')->select('id'))->sole();

        expect(ChatThread::where('staff_id', $teacher->id)->count())->toBeGreaterThanOrEqual(3) // the parent's, and notes to others
            ->and($parentThread->messages()->count())->toBe(4)
            ->and($parentThread->unreadCountFor(ChatSide::Staff))->toBe(1)    // the parent's last message
            ->and($parentThread->unreadCountFor(ChatSide::Guardian))->toBe(0)
            ->and(ChatMessage::where('created_at', '>', now())->count())->toBe(0) // all in the past
            ->and(Announcement::where('sent_by', $teacher->user_id)->count())->toBe(1);
    });

    $before = $counts();
    $this->seed(DemoChatSeeder::class);
    expect($counts())->toBe($before);
});
