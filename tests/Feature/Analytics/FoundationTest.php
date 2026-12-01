<?php

require_once __DIR__.'/../Chat/helpers.php';

use App\Actions\Roles\SeedDefaultRoles;
use App\Enums\PermissionKey;
use App\Enums\RoleKey;
use App\Models\School;
use App\Support\Analytics\AnalyticsCache;
use App\Support\Analytics\Figure;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Blade;
use Spatie\Permission\Models\Role;

/*
| Sprint 13 (analytics dashboards) step 1: the permission, the per-school cache, number formats
| and the chart components.
*/

beforeEach(function () {
    $this->school = setUpChatSchool();
    $this->onSchool($this->school);
});

it('gives whole-school analytics to the proprietor, headteacher and administrator only', function () {
    $with = array_values(array_filter(RoleKey::cases(), fn (RoleKey $r) => in_array(PermissionKey::AnalyticsView, $r->defaultPermissions(), true)));

    expect($with)->toBe([RoleKey::Proprietor, RoleKey::Headteacher, RoleKey::Administrator]);
});

describe('the cache', function () {
    it('keeps a figure for ten minutes and says when it was worked out', function () {
        $calls = 0;
        $build = function () use (&$calls) {
            $calls++;

            return ['pupils' => 600];
        };

        $first = AnalyticsCache::remember('overview', $build);
        $this->travel(5)->minutes();
        $second = AnalyticsCache::remember('overview', $build);
        $this->travel(6)->minutes();
        AnalyticsCache::remember('overview', $build);

        expect($first['data'])->toBe(['pupils' => 600])->and($second['at']->eq($first['at']))->toBeTrue()->and($calls)->toBe(2);
    });

    it('keeps each school\'s figures apart', function () {
        AnalyticsCache::remember('overview', fn () => 'greenhill');
        $other = School::factory()->active()->create(['subdomain' => 'hillview']);

        $seen = app(CurrentSchool::class)->runFor($other, fn () => AnalyticsCache::remember('overview', fn () => 'hillview')['data']);

        expect($seen)->toBe('hillview')->and(AnalyticsCache::remember('overview', fn () => 'again')['data'])->toBe('greenhill');
    });

    it('drops a school\'s figures when its data changes', function () {
        AnalyticsCache::remember('overview', fn () => 'before');
        app()->forgetInstance(AnalyticsCache::class); // a new request
        chatChild('Ama', chatStream('Primary 4')); // a student and an enrolment saved

        expect(AnalyticsCache::remember('overview', fn () => 'after')['data'])->toBe('after');
    });

    it('drops another school\'s figures only when that school changes', function () {
        AnalyticsCache::remember('overview', fn () => 'greenhill');
        $other = School::factory()->active()->create(['subdomain' => 'hillview']);
        AnalyticsCache::flush($other->id);

        expect(AnalyticsCache::remember('overview', fn () => 'again')['data'])->toBe('greenhill');
    });
});

it('writes figures the same way everywhere', function () {
    expect(Figure::format(92.444, Figure::PERCENT))->toBe('92.4%')
        ->and(Figure::format(1250000, Figure::MONEY))->toContain('12,500.00')
        ->and(Figure::format(1204))->toBe('1,204')
        ->and(Figure::format(null, Figure::PERCENT))->toBe('—')
        ->and(Figure::rate(45, 50))->toBe(90.0)
        ->and(Figure::rate(3, 0))->toBeNull()
        ->and(Figure::niceCeiling(87))->toBe(100.0)
        ->and(Figure::niceCeiling(1340))->toBe(1500.0);
});

describe('the charts', function () {
    it('draws a line with a gap for a missing week, and a table of the figures', function () {
        $html = Blade::render('<x-chart.line caption="Attendance" format="percent" :max="100" :labels="$labels" :series="$series" />', [
            'labels' => ['7 Sep', '14 Sep', '21 Sep'],
            'series' => [['name' => 'Attendance', 'values' => [95.5, null, 91.25]]],
        ]);

        expect($html)->toContain('M 0 4.5')->toContain('M 100 8.75') // two separate pieces
            ->toContain('Show as table')->toContain('<caption class="sr-only">Attendance</caption>')
            ->toContain('95.5%')->toContain('—')->toContain('91.3%')
            ->toContain('aria-label="14 Sep: Attendance —"');
    });

    it('draws bars against the largest value, with links and a status tone', function () {
        $html = Blade::render('<x-chart.bars format="percent" :max="100" :rows="$rows" />', ['rows' => [
            ['label' => 'Primary 4A', 'value' => 96.0, 'href' => '/x'],
            ['label' => 'Primary 6A', 'value' => 81.5, 'tone' => 'critical'],
        ]]);

        expect($html)->toContain('width: 96%')->toContain('width: 81.5%')->toContain('var(--critical)')
            ->toContain('href="/x"')->toContain('81.5%');
    });

    it('draws stacked shares with a legend and a table per part', function () {
        $html = Blade::render('<x-chart.stacked :keys="$keys" :rows="$rows" />', [
            'keys' => [['name' => 'A', 'tone' => 'seq-600'], ['name' => 'B', 'tone' => 'seq-400']],
            'rows' => [['label' => 'Mathematics', 'parts' => [12, 28]]],
        ]);

        expect($html)->toContain('flex: 12 0 0')->toContain('title="A: 12 (30.0%)"')->toContain('>40<');
    });

    it('draws no sparkline from a single figure', function () {
        expect(trim(Blade::render('<x-chart.spark :values="[5]" />')))->toBe('')
            ->and(Blade::render('<x-chart.spark :values="[1, 3, 2]" label="Trend" />'))->toContain('aria-label="Trend"');
    });
});

it('seeds the permission for new schools', function () {
    $school = School::factory()->active()->create(['subdomain' => 'newschool']);
    app(SeedDefaultRoles::class)->handle($school);

    expect(app(CurrentSchool::class)->runFor($school, fn () => Role::findByName(RoleKey::Headteacher->value)->hasPermissionTo(PermissionKey::AnalyticsView->value)))->toBeTrue();
});

it('writes short figures on chart axes', function () {
    expect(Figure::axis(45000000, Figure::MONEY))->toBe('GH₵450k')
        ->and(Figure::axis(120000000, Figure::MONEY))->toBe('GH₵1.2m')
        ->and(Figure::axis(50, Figure::PERCENT))->toBe('50%')
        ->and(Figure::axis(1500))->toBe('1.5k');
});

it('starts a rate axis just below the lowest value when asked', function () {
    $html = Blade::render('<x-chart.line format="percent" :max="100" min="auto" :labels="[\'a\', \'b\']" :series="[[\'name\' => \'x\', \'values\' => [92.0, 96.0]]]" />');

    expect($html)->toContain('>90%<')->toContain('>95%<')->not->toContain('>0%<');
});
