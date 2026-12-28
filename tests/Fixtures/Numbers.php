<?php

namespace Touch\Data\Tests\Fixtures;

final class Numbers
{
    public function __construct(
        public readonly float $price,
        public readonly ?float $tax = null,
        public readonly int|float $amount = 0,
    ) {}
}
