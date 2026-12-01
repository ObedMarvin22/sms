<?php

require_once __DIR__.'/../Reports/helpers.php';
require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Fees\SaveInstalmentPlan;
use App\Actions\Fees\SendDueReminders;
use App\Actions\Fees\SendFeeReminders;
use App\Actions\Fees\SetInstalmentPlan;
use App\Actions\ParentAuth\IssueParentToken;
use App\Actions\Sms\SetSmsSettings;
use App\Enums\GuardianAccess;
use App\Enums\RoleKey;
use App\Models\BillInstalment;
use App\Models\Guardian;
use App\Models\SmsMessage;
use App\Models\User;
use App\Notifications\FeeDue;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| Parent app 2, step 3: due-date reminders. Today is Wednesday 28 Oct 2026. The plan's three
| instalments of GH₵1,100 are GH₵440 due 18 Sep (too long ago to remind), GH₵330 due yesterday
| and GH₵330 due on Friday.
*/

beforeEach(function () {
    Storage::fake('local');
    setUpFeeSchool();
    $this->onSchool($this->school);
    $this->bursar = staffWith(RoleKey::Bursar);
    reportFees($this->p1, ['Tuition' => '1000', 'PTA dues' => '100']);
    $this->plan = app(SaveInstalmentPlan::class)->handle($this->term1, null, 'Thirds', [
        ['due_on' => '2026-09-18', 'percent' => '40'], ['due_on' => '2026-10-27', 'percent' => '30'], ['due_on' => '2026-10-30', 'percent' => '30'],
    ], false);
});

function planChild(string $name, string $phone, GuardianAccess $access = GuardianAccess::Full): array
{
    $child = feeStudent($name);
    app(SetInstalmentPlan::class)->handle($child, test()->term1, test()->plan);
    reportBill($child);

    return [$child, chatParent($child, $phone, $access, "{$name}'s mother")];
}

function dueNotices(Guardian $guardian): array
{
    return $guardian->notifications()->where('type', FeeDue::class)->get()->map(fn ($n) => $n->data)->all();
}

it('reminds of the instalment missed, or the one coming up, with the amount to be up to date', function () {
    [$ama, $amaMum] = planChild('Ama', '+233244000101');   // paid nothing
    [$kofi, $kofiMum] = planChild('Kofi', '+233244000102'); // paid the first two
    reportPay($this->bursar, $kofi, '770.00');
    [$esi, $esiMum] = planChild('Esi', '+233244000103');    // paid it all
    reportPay($this->bursar, $esi, '1100.00');

    expect(app(SendDueReminders::class)->handle())->toBe(2);

    expect(dueNotices($amaMum))->toHaveCount(1)
        ->and(dueNotices($amaMum)[0])->toMatchArray(['pay' => '770.00', 'due_on' => '2026-10-27'])
        ->and(dueNotices($amaMum)[0]['message'])->toBe("Ama's school fees instalment was due on Tue 27 Oct. Pay GH₵770.00 to be up to date.")
        ->and(dueNotices($kofiMum)[0])->toMatchArray(['pay' => '330.00', 'due_on' => '2026-10-30'])
        ->and(dueNotices($kofiMum)[0]['message'])->toBe("Kofi's next school fees instalment is due on Fri 30 Oct: GH₵330.00. You can pay in the app.")
        ->and(dueNotices($esiMum))->toBe([])
        // Every instalment in the window is dealt with, so nothing is sent twice.
        ->and(BillInstalment::whereDate('due_on', '2026-10-27')->whereNull('overdue_reminded_at')->count())->toBe(0)
        ->and(BillInstalment::whereDate('due_on', '2026-10-30')->whereNull('due_reminded_at')->count())->toBe(0)
        ->and(BillInstalment::whereDate('due_on', '2026-09-18')->whereNotNull('overdue_reminded_at')->count())->toBe(0)
        ->and(app(SendDueReminders::class)->handle())->toBe(0);
});

it('catches up after a missed day, and reminds again once the next date passes', function () {
    [, $mum] = planChild('Ama', '+233244000101');
    $this->travelTo('2026-10-31 07:00:00'); // cron did not run on the 29th or 30th

    app(SendDueReminders::class)->handle();
    expect(dueNotices($mum))->toHaveCount(1)->and(dueNotices($mum)[0]['pay'])->toBe('1100.00'); // all three now due

    $this->travelTo('2026-11-10 07:00:00');
    expect(app(SendDueReminders::class)->handle())->toBe(0); // each instalment reminded once
});

it('shares the quiet period with the bursar\'s reminders, and tries again later', function () {
    [$ama, $mum] = planChild('Ama', '+233244000101');
    app(SendFeeReminders::class)->handle($this->bursar, [$ama->id]); // yesterday, in effect

    expect(app(SendDueReminders::class)->handle())->toBe(0)
        ->and(BillInstalment::whereNotNull('overdue_reminded_at')->count())->toBe(0); // not stamped

    $this->travelTo('2026-11-01 07:00:00');
    expect(app(SendDueReminders::class)->handle())->toBe(1)
        ->and(SendFeeReminders::remindedRecently($ama->id))->toBeTrue();
});

it('tells full-access guardians only, and texts only when the school turned the SMS on', function () {
    [$ama, $mum] = planChild('Ama', '+233244000101');
    $father = chatParent($ama, '+233244000199', GuardianAccess::Limited, "Ama's father");

    app(SendDueReminders::class)->handle();
    expect(dueNotices($father))->toBe([])
        ->and(SmsMessage::where('event', 'fee_due')->count())->toBe(0);

    app(SetSmsSettings::class)->handle($this->school, ['fee_due'], '50');
    planChild('Kofi', '+233244000102');
    app(SendDueReminders::class)->handle();

    expect(SmsMessage::where('event', 'fee_due')->pluck('to')->all())->toBe(['+233244000102']);
});

it('leaves bills without a plan alone', function () {
    $yaw = feeStudent('Yaw');
    reportBill($yaw);
    chatParent($yaw, '+233244000104');
    Notification::fake();

    expect(app(SendDueReminders::class)->handle())->toBe(0);
    Notification::assertNothingSent();
});

it('shows the next instalment in the parent app and opens Pay now with the amount', function () {
    [$ama, $mum] = planChild('Ama', '+233244000101');
    app(SendDueReminders::class)->handle();
    $this->withToken(app(IssueParentToken::class)->handle(User::findOrFail($mum->user_id), 'test'));

    $this->getJson("http://greenhill.localhost/api/v1/children/{$ama->id}")->assertOk()
        ->assertJsonPath('data.next_due.due_on', '2026-09-18')
        ->assertJsonPath('data.next_due.amount.pesewas', 77000) // everything due by today
        ->assertJsonPath('data.next_due.overdue', true);

    $this->getJson('http://greenhill.localhost/api/v1/notifications')->assertOk()
        ->assertJsonPath('data.0.kind', 'fee_reminder')->assertJsonPath('data.0.pay', '770.00');
});

it('runs every morning from the scheduler', function () {
    $event = collect(app(Schedule::class)->events())->first(fn (Event $e) => str_contains((string) $e->command, 'fees:due-reminders'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 7 * * *');
    $this->artisan('fees:due-reminders')->assertSuccessful();
});
