<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Length;

final class LengthShapes
{
    /** @param non-empty-string $nonEmpty */
    public function __construct(
        #[Length(min: 2, max: 4)]
        public readonly string $plain,
        #[Length(min: 2, max: 4)]
        public readonly ?string $nullable,
        #[Length(min: 2, max: 4)]
        public readonly string $nonEmpty,
        #[Length(min: 2, max: 4)]
        public readonly string $withDefault = 'ana',
    ) {}
}
