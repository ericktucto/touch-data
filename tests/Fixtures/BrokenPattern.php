<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Pattern;

final class BrokenPattern
{
    public function __construct(#[Pattern('/[a-z')] public readonly string $code) {}
}
