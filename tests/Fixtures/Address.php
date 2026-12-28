<?php

namespace Touch\Data\Tests\Fixtures;

final class Address
{
    /** @param non-empty-string $city */
    public function __construct(
        public readonly string $city,
        public readonly string $zip = '',
    ) {}
}
