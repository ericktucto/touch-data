<?php

namespace Touch\Data\Tests\Fixtures;

final class Delivery
{
    public function __construct(
        public readonly string $name,
        public readonly Address $address,
    ) {}
}
