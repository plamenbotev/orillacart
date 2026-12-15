<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Container;

/** Built on a class of PHP's own, which cannot be made lazily. */
final class FailedWith extends \RuntimeException
{
    public function __construct(public readonly NeedsNothing $given)
    {
        parent::__construct('failed');
    }
}
