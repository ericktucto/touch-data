<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Email;

/** A rule on a list: Valinor skips it, as the README says. */
final class ListWithRule
{
    /** @param list<string> $emails */
    public function __construct(#[Email] public readonly array $emails = []) {}
}
