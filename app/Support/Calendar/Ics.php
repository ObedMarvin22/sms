<?php

namespace App\Support\Calendar;

use App\Models\CalendarEvent;
use App\Models\School;
use App\Models\Term;
use Carbon\CarbonImmutable;

/**
 * An iCalendar (.ics) file a parent opens to add school dates to their phone's calendar
 * (RFC 5545). Whole days are all-day entries; an event with a start time runs two hours.
 * Ghana is on UTC all year, so times are written in UTC.
 */
final class Ics
{
    /** @var list<string> */
    private array $lines;

    public function __construct(private School $school)
    {
        $this->lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Orange Tree Technologies//School calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($school->name),
        ];
    }

    public function event(CalendarEvent $event): self
    {
        $description = $event->kind->label().($event->note !== null ? ". {$event->note}" : '');

        if ($event->starts_at !== null) {
            $start = CarbonImmutable::parse($event->starts_on->toDateString().' '.$event->starts_at, 'UTC');

            return $this->entry("event-{$event->id}", $event->title, $description, 'DTSTART:'.$start->format('Ymd\THis\Z'), 'DTEND:'.$start->addHours(2)->format('Ymd\THis\Z'), $event->updated_at);
        }

        return $this->allDay("event-{$event->id}", $event->title, $description, $event->starts_on, $event->ends_on, $event->updated_at);
    }

    /**
     * A term as two entries, its first and last day, so the whole term does not fill the calendar.
     */
    public function term(Term $term): self
    {
        $this->allDay("term-{$term->id}-start", "{$term->name} begins", 'School term', $term->starts_on, $term->starts_on, $term->updated_at);

        return $this->allDay("term-{$term->id}-end", "{$term->name} ends", 'School term', $term->ends_on, $term->ends_on, $term->updated_at);
    }

    public function render(): string
    {
        $lines = [...$this->lines, 'END:VCALENDAR'];

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    private function allDay(string $id, string $title, string $description, CarbonImmutable $from, CarbonImmutable $to, mixed $stamp): self
    {
        // DTEND is the day after the last day, as the standard asks.
        return $this->entry($id, $title, $description, 'DTSTART;VALUE=DATE:'.$from->format('Ymd'), 'DTEND;VALUE=DATE:'.$to->addDay()->format('Ymd'), $stamp);
    }

    private function entry(string $id, string $title, string $description, string $start, string $end, mixed $stamp): self
    {
        $stamp = $stamp instanceof \DateTimeInterface ? CarbonImmutable::instance($stamp) : CarbonImmutable::now();

        array_push($this->lines,
            'BEGIN:VEVENT',
            "UID:{$id}-{$this->school->subdomain}@orangetree.school",
            'DTSTAMP:'.$stamp->utc()->format('Ymd\THis\Z'),
            $start,
            $end,
            'SUMMARY:'.self::escape($title),
            'DESCRIPTION:'.self::escape($description),
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
        );

        return $this;
    }

    private static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\\;', '\\,', '\\n', '\\n'], $text);
    }

    /**
     * Lines longer than 75 bytes continue on the next line after a space (never inside a character).
     */
    private static function fold(string $line): string
    {
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > 75) {
                $out .= $current."\r\n ";
                $current = '';
            }
            $current .= $char;
        }

        return $out.$current;
    }
}
