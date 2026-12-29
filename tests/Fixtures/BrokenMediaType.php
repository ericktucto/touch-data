<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MediaType;

final class BrokenMediaType
{
    public function __construct(#[MediaType] public readonly UploadedFileInterface $file) {}
}
