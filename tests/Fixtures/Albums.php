<?php

namespace Touch\Data\Tests\Fixtures;

final class Albums
{
    /** @param list<Item> $items */
    public function __construct(public readonly array $items) {}
}
