<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MaxSize;

final class BrokenMaxSize
{
    public function __construct(#[MaxSize('2MB')] public readonly UploadedFileInterface $file) {}
}
