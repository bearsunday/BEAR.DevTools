<?php

declare(strict_types=1);

namespace BEAR\Dev\Http\Exception;

use LogicException;

/**
 * The server logged a PHP warning, notice or fatal error while answering a request; deprecations are not reported
 *
 * The message is the request, then each logged error, each starting on a new line.
 */
final class PhpErrorException extends LogicException
{
}
