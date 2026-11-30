<?php

use App\Enums\ReportCardStatus;
use App\Models\Guardian;
use App\Models\GuardianStudent;
use App\Models\Notification;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\TermResult;
use App\Models\User;
use App\Notifications\ReportCardPublished;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoAssessmentSeeder;
use Database\Seeders\DemoResultsSeeder;
use Illuminate\Support\Facades\Storage;

it('gives the demo parent published report cards, with notices, through the real flow, once', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class); // skips the assessment and results seeders under tests
    $this->seed(DemoAssessmentSeeder::class);
    $this->seed(DemoResultsSeeder::class);

    $greenhill = School::where('subdomain', 'greenhill')->sole();
    $counts = fn () => app(CurrentSchool::class)->runFor($greenhill, fn () => [
        TermResult::count(), ReportCard::count(), ReportCard::where('status', ReportCardStatus::Published)->count(), Notification::count(),
    ]);

    app(CurrentSchool::class)->runFor($greenhill, function () {
        expect(User::where('email', 'head@greenhill.test')->exists())->toBeTrue()
            ->and(TermResult::count())->toBeGreaterThan(20);

        foreach (DemoResultsSeeder::PUBLISHED_CLASSES as $className) {
            $stream = SchoolClass::where('name', $className)->sole()->streams()->firstOrFail();
            $cards = ReportCard::where('stream_id', $stream->id)->get();

            expect($cards)->not->toBeEmpty()
                ->and($cards->every(fn (ReportCard $c) => $c->status === ReportCardStatus::Published))->toBeTrue()
                ->and($cards->every(fn (ReportCard $c) => $c->teacher_remark !== null && $c->head_remark !== null))->toBeTrue()
                ->and(Storage::disk('local')->exists((string) $cards->first()->pdf_path))->toBeTrue();
        }

        // The demo parent has a notice for each child whose class was published.
        $comfort = Guardian::where('phone', '+233571177571')->sole();
        $published = GuardianStudent::where('guardian_id', $comfort->id)->pluck('student_id')
            ->filter(fn ($id) => ReportCard::where('student_id', $id)->where('status', ReportCardStatus::Published)->exists());
        expect($published)->not->toBeEmpty()
            ->and(Notification::where('notifiable_id', $comfort->id)->where('type', ReportCardPublished::class)->count())->toBe($published->count());
    });

    $before = $counts();
    $this->seed(DemoResultsSeeder::class);
    expect($counts())->toBe($before);
});
