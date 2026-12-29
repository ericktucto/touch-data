<?php

namespace Touch\Data\Tests\Fixtures;

use GuzzleHttp\Psr7\UploadedFile;
use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MaxSize;
use Touch\Data\MediaType;

final class OptionalFiles
{
    public function __construct(
        #[MaxSize('1')]
        #[MediaType('image/png')]
        public readonly ?UploadedFileInterface $cover = null,
        #[MaxSize('1')]
        public readonly ?UploadedFileInterface $icon = null,
        // The default: the test knows it by its name. Its path is never opened.
        public readonly UploadedFileInterface $logo = new UploadedFile('logo.png', 0, UPLOAD_ERR_OK, 'logo.png'),
    ) {}
}
