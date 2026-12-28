<?php

namespace Touch\Data\Tests\Fixtures;

use Touch\Data\Email;
use Touch\Data\Length;

/** No constructor: the attributes are on the properties. */
final class PublicProperties
{
    #[Email]
    public string $email;

    /** @var non-empty-string|null */
    #[Length(max: 3)]
    public ?string $code = null;
}
