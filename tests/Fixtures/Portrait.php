<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;

final class Portrait
{
    public function __construct(
        public readonly string $nickname,
        public readonly UploadedFileInterface $avatar,
    ) {}
}
