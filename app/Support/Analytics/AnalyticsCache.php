<?php

namespace App\Support\Analytics;

use App\Support\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Dashboard figures, cached for ten minutes per school (Sprint 13, Obed's choice C). Each school
 * has a version number in its keys; flushing bumps it, so every cached figure for that school is
 * dropped at once without cache tags (the database cache store has none). A saved payment, a
 * register, a result or an enrolment flushes its school (AppServiceProvider), at most once a
 * request, so a register of 40 marks costs one cache write.
 */
final class AnalyticsCache
{
    public const TTL = 600;

    /** @var array<int, true> schools flushed in this request */
    private array $flushed = [];

    /**
     * The figure under $key for the current school: from the cache, or built now and kept.
     *
     * @template T
     *
     * @param  Closure(): T  $build
     * @return array{at: CarbonImmutable, data: T}
     */
    public static function remember(string $key, Closure $build): array
    {
        $schoolId = app(CurrentSchool::class)->require()->id;
        /** @var array{at: string, data: T} $stored */
        $stored = Cache::remember(self::prefix($schoolId).$key, self::TTL, fn () => ['at' => now()->toIso8601String(), 'data' => $build()]);

        return ['at' => CarbonImmutable::parse($stored['at']), 'data' => $stored['data']];
    }

    /**
     * Drops every cached figure of a school (the current one when none is given).
     */
    public static function flush(?int $schoolId = null): void
    {
        $schoolId ??= app(CurrentSchool::class)->get()?->id;
        if ($schoolId === null) {
            return;
        }
        $self = app(self::class);
        if (isset($self->flushed[$schoolId])) {
            return;
        }
        $self->flushed[$schoolId] = true;
        Cache::forever(self::versionKey($schoolId), self::version($schoolId) + 1);
    }

    private static function prefix(int $schoolId): string
    {
        return "analytics:{$schoolId}:v".self::version($schoolId).':';
    }

    private static function version(int $schoolId): int
    {
        return (int) Cache::get(self::versionKey($schoolId), 0);
    }

    private static function versionKey(int $schoolId): string
    {
        return "analytics:{$schoolId}:version";
    }
}
