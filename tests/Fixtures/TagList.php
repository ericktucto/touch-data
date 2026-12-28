<?php

namespace Touch\Data\Tests\Fixtures;

final class TagList
{
    /** @param list<string> $tags */
    public function __construct(public readonly array $tags) {}
}
