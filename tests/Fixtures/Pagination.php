<?php

namespace Touch\Data\Tests\Fixtures;

final class Pagination
{
    /** @param int<1, 100> $size */
    public function __construct(
        public readonly int $page = 1,
        public readonly int $size = 10,
        public readonly bool $reverse = false,
    ) {}
}
