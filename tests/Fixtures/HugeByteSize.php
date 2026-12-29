<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MaxSize;

final class HugeByteSize
{
    public function __construct(#[MaxSize('99999999999999999999')] public readonly UploadedFileInterface $file) {}
}
