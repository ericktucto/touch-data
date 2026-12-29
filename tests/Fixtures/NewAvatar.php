<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MaxSize;
use Touch\Data\MediaType;

final class NewAvatar
{
    public function __construct(
        public readonly string $name,
        #[MaxSize('2M')]
        #[MediaType('image/png', 'image/jpeg')]
        public readonly UploadedFileInterface $photo,
    ) {}
}
