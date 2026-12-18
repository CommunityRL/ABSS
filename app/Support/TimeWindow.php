<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Half-open time interval [start, end) (SDD 8.1).
 *
 * Half-open means a window that ends at 10:30 does not collide with one that
 * starts at 10:30, so back-to-back appointments are allowed (BR-07).
 */
final readonly class TimeWindow
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {
        if ($start >= $end) {
            throw new InvalidArgumentException('A time window must start before it ends.');
        }
    }

    public static function fromMinutes(CarbonImmutable $start, int $minutes): self
    {
        return new self($start, $start->addMinutes($minutes));
    }

    /** True when the two windows share at least one instant: a.start < b.end AND a.end > b.start. */
    public function overlaps(self $other): bool
    {
        return $this->start < $other->end && $this->end > $other->start;
    }

    /** True when $other lies completely inside this window (boundaries included). */
    public function contains(self $other): bool
    {
        return $this->start <= $other->start && $other->end <= $this->end;
    }

    /** @param iterable<self> $windows */
    public function overlapsAny(iterable $windows): bool
    {
        foreach ($windows as $window) {
            if ($this->overlaps($window)) {
                return true;
            }
        }

        return false;
    }
}
