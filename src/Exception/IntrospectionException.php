<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Exception;

/** Base type of every exception this package throws. Messages never carry collected values or credentials. */
class IntrospectionException extends \RuntimeException
{
}
