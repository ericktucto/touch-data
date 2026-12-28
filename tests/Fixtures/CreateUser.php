<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Email;
use Touch\Data\Length;

final class CreateUser
{
    /**
     * @param int<18, max>|null $age
     * @param list<non-empty-string> $tags
     * @param list<Address> $previous
     */
    public function __construct(
        #[Email]
        public readonly string $email,
        public readonly Address $address,
        #[Length(min: 8)]
        public readonly string $password,
        public readonly ?int $age = null,
        public readonly Role $role = Role::User,
        public readonly array $tags = [],
        public readonly array $previous = [],
        public readonly bool $active = true,
        public readonly float $score = 0,
    ) {}
}
