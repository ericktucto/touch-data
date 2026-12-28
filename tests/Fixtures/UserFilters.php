<?php

namespace Touch\Data\Tests\Fixtures;

/** A single field on purpose: the query is still read as the fields of the class. */
final class UserFilters
{
    public function __construct(public readonly ?string $search = null) {}
}
