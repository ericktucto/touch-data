<?php

namespace Touch\Data\Tests\Fixtures;

final class Choices
{
    /**
     * @param list<Role> $roles
     * @param array<int, string> $byNumber
     */
    public function __construct(
        public readonly ?Role $kind = null,
        public readonly Priority $priority = Priority::Low,
        public readonly array $roles = [],
        public readonly array $byNumber = [],
    ) {}
}
