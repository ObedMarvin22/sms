<?php

namespace Database\Seeders;

use App\Actions\Grading\SetUpDefaultGradeScales;
use App\Actions\Results\ApproveReportCards;
use App\Actions\Results\CompileClassResults;
use App\Actions\Results\GenerateClassReportCards;
use App\Actions\Results\PublishReportCards;
use App\Actions\Results\RecordSheetResults;
use App\Actions\Results\SetPromotionRule;
use App\Enums\Conduct;
use App\Enums\ReportCardStatus;
use App\Enums\SheetStatus;
use App\Models\AssessmentSheet;
use App\Models\GradeScale;
use App\Models\ReportCard;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Term;
use App\Models\User;
use App\Support\Results\HeadRemarks;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Seeder;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Turns the demo term's submitted sheets into results and report cards (run by DatabaseSeeder
 * after DemoAssessmentSeeder): the standard grade scales and a pass mark of 50, each submitted
 * sheet's results, every class's averages, remarks for the demo parent's children's classes,
 * and those classes' report cards made, approved and published by the demo head, so the parent
 * app has report cards to show.
 *
 * Safe to run again: results are rewritten from the same marks and published cards are kept.
 */
class DemoResultsSeeder extends Seeder
{
    /** The demo parent's children are in these classes at Greenhill. */
    public const PUBLISHED_CLASSES = ['Primary 2', 'Primary 3'];

    private const REMARKS = [
        'A hardworking pupil who takes part well in class.',
        'Kind to classmates and always ready to help.',
        'Making steady progress; should read more at home.',
        'Bright and curious. Needs to finish work on time.',
        'Quiet but focused. Growing in confidence this term.',
    ];

    private const INTERESTS = ['Football', 'Drawing', 'Singing', 'Reading', 'Athletics', 'Dancing'];

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoResultsSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $term = Term::current()->first();
        if ($term === null) {
            return;
        }
        $random = new Randomizer(new Mt19937(crc32($school->subdomain.'-results')));

        app(SetUpDefaultGradeScales::class)->handle();
        foreach (GradeScale::whereNull('promotion_min_average')->get() as $scale) {
            app(SetPromotionRule::class)->handle($scale->level, 50);
        }

        // Every submitted marked sheet becomes results; then every class's averages.
        $sheets = AssessmentSheet::with(['stream.schoolClass', 'subject'])->where('term_id', $term->id)->where('status', SheetStatus::Submitted)->get();
        foreach ($sheets as $sheet) {
            app(RecordSheetResults::class)->handle($term, $sheet->stream, $sheet->subject);
        }
        foreach ($sheets->pluck('stream')->unique('id') as $stream) {
            app(CompileClassResults::class)->handle($term, $stream);
        }

        $head = User::where('school_id', $school->id)->where('email', "head@{$school->subdomain}.test")->first();
        if ($head === null) {
            return;
        }

        foreach (self::PUBLISHED_CLASSES as $className) {
            $stream = SchoolClass::where('name', $className)->first()?->streams()->orderBy('name')->first();
            if ($stream === null || ReportCard::where(['term_id' => $term->id, 'stream_id' => $stream->id, 'status' => ReportCardStatus::Published])->exists()) {
                continue;
            }
            // A database seeded before these classes were kept fully submitted: skip, don't fail.
            if (GenerateClassReportCards::missingSubjects($term, $stream) > 0) {
                continue;
            }
            $this->remarks($term, $stream, $random);

            // The real flow: make (the queue runs at once while seeding), approve, publish.
            config(['queue.default' => 'sync']);
            app(GenerateClassReportCards::class)->handle($head, $term, $stream);
            app(ApproveReportCards::class)->handle($head, $term, $stream);
            app(PublishReportCards::class)->handle($head, $term, $stream);
        }
    }

    private function remarks(Term $term, Stream $stream, Randomizer $random): void
    {
        app(CompileClassResults::class)->handle($term, $stream);
        $conducts = Conduct::cases();

        foreach (ReportCard::where(['term_id' => $term->id, 'stream_id' => $stream->id])->whereNull('teacher_remark')->get() as $card) {
            $card->update([
                'teacher_remark' => self::REMARKS[$random->getInt(0, count(self::REMARKS) - 1)],
                'conduct' => $conducts[$random->getInt(0, 2)]->value, // Excellent to Good
                'interest' => self::INTERESTS[$random->getInt(0, count(self::INTERESTS) - 1)],
                'head_remark' => HeadRemarks::suggest($card->average === null ? null : (float) $card->average),
            ]);
        }
    }
}
