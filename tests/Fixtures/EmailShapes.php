<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Email;

final class EmailShapes
{
    /** @param non-empty-string $nonEmpty */
    public function __construct(
        #[Email]
        public readonly string $plain,
        #[Email]
        public readonly ?string $nullable,
        #[Email]
        public readonly string $nonEmpty,
        #[Email]
        public readonly string $withDefault = 'ana@example.com',
    ) {}
}
