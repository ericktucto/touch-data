<?php

namespace Touch\Data\Tests\Fixtures;

use RuntimeException;

final class BrokenDto
{
    public function __construct(public readonly string $name = '')
    {
        throw new RuntimeException('A bug in the constructor');
    }
}
