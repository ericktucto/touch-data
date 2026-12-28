<?php

namespace Touch\Data\Tests\Fixtures;

final class OptionalTagList
{
    /** @param list<string> $tags */
    public function __construct(public readonly array $tags = ['general']) {}
}
