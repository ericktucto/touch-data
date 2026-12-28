<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\InvalidData;

final class DateRange
{
    public function __construct(
        public readonly int $from = 0,
        public readonly int $to = 0,
    ) {
        if ($from > $to) {
            throw new InvalidData('The range ends before it starts {0}.');
        }
    }
}
