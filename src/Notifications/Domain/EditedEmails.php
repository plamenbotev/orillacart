<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

interface EditedEmails
{
    public function find(string $name): ?EditedEmail;

    /** @return list<EditedEmail> by name */
    public function all(): array;

    public function save(EditedEmail $email): void;

    public function remove(EditedEmail $email): void;
}
