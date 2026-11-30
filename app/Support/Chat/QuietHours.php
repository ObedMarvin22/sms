<?php

namespace App\Support\Chat;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * A teacher's quiet hours (SPEC section 10): messages still arrive, but no push or email is sent.
 * A window such as 18:00–07:00 runs over midnight; "weekends" keeps Saturday and Sunday quiet
 * all day. Times are the school's local time (Ghana: UTC, the app's time zone).
 */
final readonly class QuietHours
{
    public const DEFAULT = ['start' => '18:00', 'end' => '07:00', 'weekends' => true];

    private function __construct(public string $start, public string $end, public bool $weekends) {}

    /**
     * @param  array<string, mixed>|null  $value  as stored; anything unusable falls back to the default
     */
    public static function from(?array $value): self
    {
        $value ??= self::DEFAULT;
        $start = self::time($value['start'] ?? null) ?? self::DEFAULT['start'];
        $end = self::time($value['end'] ?? null) ?? self::DEFAULT['end'];

        return new self($start, $end, (bool) ($value['weekends'] ?? true));
    }

    /**
     * Checked input for saving: start and end as HH:MM, and the weekend switch.
     *
     * @param  array<string, mixed>  $input
     * @return array{start: string, end: string, weekends: bool}
     */
    public static function validate(array $input): array
    {
        $start = self::time($input['start'] ?? null);
        $end = self::time($input['end'] ?? null);
        if ($start === null || $end === null) {
            throw ValidationException::withMessages(['quiet' => 'Give the start and end as times, e.g. 18:00 and 07:00.']);
        }

        return ['start' => $start, 'end' => $end, 'weekends' => (bool) ($input['weekends'] ?? false)];
    }

    public function isQuietAt(CarbonImmutable $at): bool
    {
        if ($this->weekends && $at->isWeekend()) {
            return true;
        }
        if ($this->start === $this->end) {
            return false; // no window
        }

        $now = $at->format('H:i');

        return $this->start < $this->end
            ? $now >= $this->start && $now < $this->end
            : $now >= $this->start || $now < $this->end; // over midnight
    }

    /**
     * @return array{start: string, end: string, weekends: bool}
     */
    public function toArray(): array
    {
        return ['start' => $this->start, 'end' => $this->end, 'weekends' => $this->weekends];
    }

    public function describe(): string
    {
        $window = $this->start === $this->end ? '' : "{$this->start}–{$this->end}";

        return match (true) {
            $window === '' && $this->weekends => 'weekends',
            $window === '' => 'none',
            $this->weekends => "{$window} and weekends",
            default => $window,
        };
    }

    private static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1 ? $value : null;
    }
}
