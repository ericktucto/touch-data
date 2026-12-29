<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MaxSize;

final class SizedFiles
{
    public function __construct(
        #[MaxSize('1')]
        public readonly ?UploadedFileInterface $byte = null,
        #[MaxSize('10')]
        public readonly ?UploadedFileInterface $bytes = null,
        #[MaxSize('1K')]
        public readonly ?UploadedFileInterface $kilo = null,
        #[MaxSize('3k')]
        public readonly ?UploadedFileInterface $lowerKilo = null,
        #[MaxSize('2M')]
        public readonly ?UploadedFileInterface $mega = null,
        #[MaxSize('1m')]
        public readonly ?UploadedFileInterface $lowerMega = null,
        #[MaxSize('1G')]
        public readonly ?UploadedFileInterface $giga = null,
        #[MaxSize('2g')]
        public readonly ?UploadedFileInterface $lowerGiga = null,
    ) {}
}
