<?php

namespace Touch\Data\Tests\Fixtures;

final class InvokableGreeting
{
    /** @return array<string, int> */
    public function __invoke(int $id): array
    {
        return ['hello' => $id];
    }
}
