<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

use OrillaCart\Shared\Domain\NotFound;

final class EmailNotFound extends NotFound
{
    public function __construct(string $name)
    {
        parent::__construct('There is no email "%s".', 'orillacart_email_not_found', values: [$name]);
    }
}
