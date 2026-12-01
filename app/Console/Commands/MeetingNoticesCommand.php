<?php

namespace App\Console\Commands;

use App\Actions\Meetings\SendMeetingNotices;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('meetings:notices')]
#[Description('Send PTA meeting notices: booking open, the evening before, and an hour before')]
class MeetingNoticesCommand extends Command
{
    public function handle(CurrentSchool $currentSchool, SendMeetingNotices $notices): int
    {
        $sent = 0;
        School::where('status', '!=', SchoolStatus::Suspended->value)->each(function (School $school) use ($currentSchool, $notices, &$sent): void {
            $sent += $currentSchool->runFor($school, fn (): int => $notices->handle());
        });

        $this->components->info("Sent {$sent} PTA meeting notices.");

        return self::SUCCESS;
    }
}
