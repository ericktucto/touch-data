<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MediaType;

final class TypedFiles
{
    public function __construct(
        #[MediaType('image/png')]
        public readonly ?UploadedFileInterface $image = null,
        #[MediaType('image/png', 'text/plain')]
        public readonly ?UploadedFileInterface $either = null,
    ) {}
}
