<?php

namespace App\Livewire\Analytics\Concerns;

use App\Models\SchoolClass;
use App\Models\Term;
use App\Support\Analytics\AnalyticsCache;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * The filters every dashboard page shares (Sprint 13), in one row above the charts: the term
 * (default: the current one) and the class (default: the whole school). Both are in the URL, so
 * a filtered view can be bookmarked or sent to a colleague.
 */
trait WithAnalyticsFilters
{
    #[Url(as: 'term')]
    public string $termId = '';

    #[Url(as: 'class')]
    public string $classId = '';

    /** When the figures on screen were worked out. */
    public ?string $figuresAt = null;

    /**
     * This year's and last year's terms, latest first.
     *
     * @return Collection<int, Term>
     */
    public function terms(): Collection
    {
        return Term::with('academicYear')->orderByDesc('starts_on')->limit(6)->get()->toBase();
    }

    /**
     * The chosen term, else the current one, else the latest that has started.
     */
    public function term(): ?Term
    {
        $terms = $this->terms();

        return $terms->firstWhere('id', (int) $this->termId)
            ?? Term::current()->first()
            ?? $terms->first(fn (Term $t) => $t->starts_on->lte(today()))
            ?? $terms->first();
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    public function classes(): Collection
    {
        return SchoolClass::orderBy('sequence')->get()->toBase();
    }

    public function schoolClass(): ?SchoolClass
    {
        return $this->classId === '' ? null : $this->classes()->firstWhere('id', (int) $this->classId);
    }

    /**
     * Reads a cached figure and notes when it was worked out, for the "Updated" line.
     *
     * @template T
     *
     * @param  \Closure(): T  $build
     * @return T
     */
    protected function figure(string $key, \Closure $build): mixed
    {
        $cached = AnalyticsCache::remember($key, $build);
        if ($this->figuresAt === null || $cached['at']->lt(CarbonImmutable::parse($this->figuresAt))) {
            $this->figuresAt = $cached['at']->toIso8601String();
        }

        return $cached['data'];
    }

    /**
     * Works every figure out again now.
     */
    public function refreshFigures(): void
    {
        AnalyticsCache::flush();
        $this->figuresAt = null;
    }

    public function updatedTermId(): void
    {
        $this->figuresAt = null;
    }

    public function updatedClassId(): void
    {
        $this->figuresAt = null;
    }
}
