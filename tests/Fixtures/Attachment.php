<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;

final class Attachment
{
    public function __construct(public readonly UploadedFileInterface $file) {}
}
