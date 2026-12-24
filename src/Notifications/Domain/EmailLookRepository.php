<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

interface EmailLookRepository
{
    public function load(): EmailLook;

    public function save(EmailLook $look): void;
}
