<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Body;
use Touch\Http\Request;

final class UserController
{
    /** @return array<string, mixed> */
    public function show(int $id, Request $request): array
    {
        return ['id' => $id, 'page' => $request->query('page')];
    }

    /** @return array<string, string> */
    public function store(#[Body] Tag $tag): array
    {
        return ['name' => $tag->name];
    }
}
