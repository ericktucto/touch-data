<?php

namespace Touch\Data\Tests\Fixtures;

final class Profile
{
    /** @param list<string> $tags */
    public function __construct(
        public readonly string $name,
        public readonly ?int $age = null,
        public readonly string $country = 'PE',
        public readonly ?Address $address = null,
        public readonly array $tags = [],
    ) {}
}
