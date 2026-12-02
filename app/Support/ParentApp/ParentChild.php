<?php

namespace App\Support\ParentApp;

use App\Enums\AttendanceStatus;
use App\Models\GuardianStudent;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * One child as the parent app sees it. The balance and the next instalment due are null unless
 * the guardian has full access.
 */
final readonly class ParentChild
{
    public function __construct(
        public GuardianStudent $link,
        public ?AttendanceStatus $today,
        public ?Money $balance,
        /** @var array{due_on: CarbonImmutable, amount: Money, overdue: bool}|null */
        public ?array $nextDue = null,
        public bool $bus = false, // rides the school bus (Sprint 16)
    ) {}
}
