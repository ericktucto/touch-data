<?php

namespace Touch\Data;

use Attribute;

/**
 * The parameter of a route receives the query string, as an object of the class of the parameter.
 *
 * @api
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final class Query {}
