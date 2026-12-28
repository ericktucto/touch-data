<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Pattern;

final class PatternShapes
{
    /** @param non-empty-string $nonEmpty */
    public function __construct(
        #[Pattern('/^[a-z]+$/')]
        public readonly string $plain,
        #[Pattern('/^[a-z]+$/')]
        public readonly ?string $nullable,
        #[Pattern('/^[a-z]+$/')]
        public readonly string $nonEmpty,
        #[Pattern('/^[a-z]+$/')]
        public readonly string $withDefault = 'ana',
    ) {}
}
