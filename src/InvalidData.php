<?php

namespace Touch\Data;

use CuyZ\Valinor\Mapper\Tree\Message\ErrorMessage;
use CuyZ\Valinor\Mapper\Tree\Message\HasParameters;
use Exception;

/**
 * Throw it in the constructor of a DTO, or in a rule, when the data is not valid: the client gets a 422 with the
 * message as the error of the object being built. The message is for the client, so do not put the value sent in it.
 *
 * It is a Valinor message so that Valinor collects it with the other errors instead of letting it escape.
 *
 * @api
 */
final class InvalidData extends Exception implements ErrorMessage, HasParameters
{
    // Valinor reads the body as a template: the message goes as a parameter so that its braces are left alone.
    /** @psalm-mutation-free */
    #[\Override]
    public function body(): string
    {
        return '{message}';
    }

    /** @psalm-mutation-free */
    #[\Override]
    public function parameters(): array
    {
        return ['message' => $this->getMessage()];
    }
}
