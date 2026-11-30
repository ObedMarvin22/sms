<?php

namespace App\Console\Commands;

use App\Actions\Chat\FollowUpChats;
use App\Enums\SchoolStatus;
use App\Models\School;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('chat:follow-up')]
#[Description("Email teachers about parents' messages unread for an hour, and SMS parents about unread urgent messages")]
class ChatFollowUpCommand extends Command
{
    public function handle(CurrentSchool $currentSchool, FollowUpChats $followUp): int
    {
        $emails = 0;
        $sms = 0;
        School::where('status', '!=', SchoolStatus::Suspended->value)->each(function (School $school) use ($currentSchool, $followUp, &$emails, &$sms): void {
            $done = $currentSchool->runFor($school, fn (): array => $followUp->handle());
            $emails += $done['emails'];
            $sms += $done['sms'];
        });

        $this->components->info("Emailed {$emails} teachers; sent {$sms} urgent-message SMS.");

        return self::SUCCESS;
    }
}
