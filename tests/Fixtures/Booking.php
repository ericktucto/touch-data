<?php

namespace Touch\Data\Tests\Fixtures;

final class Booking
{
    /** @param list<DateRange> $extras */
    public function __construct(
        public readonly ?DateRange $main = null,
        public readonly array $extras = [],
    ) {}
}
