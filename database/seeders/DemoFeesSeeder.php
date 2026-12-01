<?php

namespace Database\Seeders;

use App\Actions\Billing\StartTermBilling;
use App\Actions\Fees\CreateFeeItem;
use App\Actions\Fees\SaveFeeStructure;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReversePayment;
use App\Enums\Residence;
use App\Enums\SchoolLevel;
use App\Models\Bill;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Payment;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * A full term of fees for each demo school (Sprint 9 step 8), so the finance reports and the
 * dashboard have something to show: a fee structure for every class, the whole school billed
 * through the real billing run, and about eight weeks of payments recorded the way the bursar
 * would (mostly cash, some mobile money and bank with a proof file, one reversal).
 *
 * Roughly a quarter of students pay in full, two in five pay part, the rest nothing yet.
 * Deterministic, and safe to run again: a school whose term already has more than a handful of
 * payments is left alone.
 */
class DemoFeesSeeder extends Seeder
{
    /** Tuition per level, in cedis; PTA dues and books are the same for everyone. */
    private const TUITION = [
        'creche' => 900, 'nursery' => 900, 'kg' => 1000, 'primary' => 1200, 'jhs' => 1400, 'shs' => 1800,
    ];

    /** Boarding adds this to the day fees. */
    private const BOARDING = 2500;

    private const WEEKS = 8;

    /** A 1×1 PNG: the proof file for mobile money and bank payments. */
    private const PROOF_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function __construct(private CurrentSchool $currentSchool) {}

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoFeesSeeder must never run in production.');
        }

        foreach (School::whereIn('subdomain', ['greenhill', 'hillview'])->orderBy('subdomain')->get() as $school) {
            $this->currentSchool->runFor($school, fn () => $this->seedSchool($school));
        }
    }

    private function seedSchool(School $school): void
    {
        $term = Term::current()->first();
        $bursar = User::where('school_id', $school->id)->where('email', "admin@{$school->subdomain}.test")->first();
        if ($term === null || $bursar === null || Payment::where('paid_on', '>=', $term->starts_on->toDateString())->count() > 5) {
            return;
        }
        $random = new Randomizer(new Mt19937(crc32($school->subdomain.'-fees')));

        $this->structures($term);

        // The real billing run; the queue runs at once while seeding.
        $queue = config('queue.default');
        config(['queue.default' => 'sync']);
        app(StartTermBilling::class)->handle($bursar, $term);
        config(['queue.default' => $queue]);

        $this->payments($term, $bursar, $random);
    }

    private function structures(Term $term): void
    {
        $tuition = FeeItem::where('name', 'Tuition')->first() ?? app(CreateFeeItem::class)->handle(['name' => 'Tuition', 'category' => 'tuition']);
        $pta = FeeItem::where('name', 'PTA dues')->first() ?? app(CreateFeeItem::class)->handle(['name' => 'PTA dues', 'category' => 'levy']);
        $books = FeeItem::where('name', 'Books and stationery')->first() ?? app(CreateFeeItem::class)->handle(['name' => 'Books and stationery', 'category' => 'books']);
        $boarding = FeeItem::where('name', 'Boarding')->first() ?? app(CreateFeeItem::class)->handle(['name' => 'Boarding', 'category' => 'boarding']);

        foreach (SchoolClass::all() as $class) {
            $fee = (string) self::TUITION[$class->level->value];
            // Classes the parent demo already set up keep their fees.
            if (! FeeStructure::where(['term_id' => $term->id, 'school_class_id' => $class->id, 'residence' => Residence::Day->value])->exists()) {
                app(SaveFeeStructure::class)->handle($term, $class, Residence::Day, [$tuition->id => $fee, $pta->id => '150', $books->id => '200']);
            }
            if ($class->level === SchoolLevel::Shs && Student::where('residence', Residence::Boarding->value)->exists()) {
                app(SaveFeeStructure::class)->handle($term, $class, Residence::Boarding, [$tuition->id => $fee, $pta->id => '150', $books->id => '200', $boarding->id => (string) self::BOARDING]);
            }
        }
    }

    private function payments(Term $term, User $bursar, Randomizer $random): void
    {
        $days = [];
        $first = CarbonImmutable::today()->startOfWeek()->subWeeks(self::WEEKS - 1)->max($term->starts_on);
        for ($day = $first; $day->lte(CarbonImmutable::today()); $day = $day->addDay()) {
            if (! $day->isWeekend()) {
                $days[] = $day;
            }
        }
        if ($days === []) {
            return;
        }

        $planned = [];
        foreach (Bill::where('term_id', $term->id)->with('student')->orderBy('id')->get() as $bill) {
            if (Payment::where('student_id', $bill->student_id)->exists()) {
                continue;
            }
            $roll = $random->getInt(1, 100);
            $net = intdiv($bill->net->pesewas, 100); // whole cedis
            $amounts = match (true) {
                $roll <= 25 => [$net],
                $roll <= 45 => [intdiv($net, 2), $net - intdiv($net, 2)],
                $roll <= 65 => [(int) (round($net * $random->getInt(20, 70) / 100 / 10) * 10)],
                default => [],
            };
            foreach ($amounts as $i => $amount) {
                if ($amount > 0) {
                    // A second instalment comes later in the term.
                    $index = $i === 0 ? $random->getInt(0, intdiv(count($days) - 1, 2)) : $random->getInt(intdiv(count($days), 2), count($days) - 1);
                    $planned[] = ['day' => $days[$index], 'student' => $bill->student, 'amount' => $amount];
                }
            }
        }
        usort($planned, fn ($a, $b) => $a['day'] <=> $b['day']);

        $proofPath = tempnam(sys_get_temp_dir(), 'proof').'.png';
        file_put_contents($proofPath, base64_decode(self::PROOF_PNG));

        $last = null;
        foreach ($planned as $n => $p) {
            // Recorded on the day it was paid, as the bursar would have.
            Carbon::setTestNow($p['day']->setTime(9, 0)->addMinutes($n % 400));
            $method = match (true) {
                $random->getInt(1, 100) <= 60 => 'cash',
                $random->getInt(1, 100) <= 70 => 'momo',
                default => 'bank',
            };
            $proof = $method === 'cash' ? null : new UploadedFile($proofPath, 'proof.png', 'image/png', null, true);
            $last = app(RecordPayment::class)->handle($bursar, $p['student'], [
                'amount' => (string) $p['amount'], 'method' => $method, 'paid_on' => $p['day']->toDateString(),
                'reference' => $method === 'cash' ? null : strtoupper(bin2hex($random->getBytes(5))),
            ], $proof);
        }

        // One payment keyed against the wrong child, reversed the same day.
        if ($last !== null) {
            app(ReversePayment::class)->handle($bursar, $last, 'Recorded against the wrong child.');
        }
        Carbon::setTestNow();
        @unlink($proofPath);
    }
}
