<?php

namespace Touch\Data\Tests\Fixtures;

use Psr\Log\AbstractLogger;
use Stringable;

/** Keeps what is logged, to read the message of a 500. */
final class ArrayLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $messages = [];

    #[\Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $exception = $context['exception'] ?? null;
        $this->messages[] = $exception instanceof \Throwable ? $exception->getMessage() : (string) $message;
    }
}
